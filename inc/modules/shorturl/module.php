<?php
/**
 * Module: SW - ShortURL (YOURLS)
 * Plugin URI: https://lab.swnest.net/
 * Description: 이 폴더에 포함된 YOURLS URL 단축기를 워드프레스에 연결합니다. [sw_shorturl] 숏코드로 URL 단축 폼을 삽입할 수 있습니다.
 * Version: 1.2.0
 * Author: The Suwan News Company
 * License: GPL2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'sw_license_guard' ) && ! sw_license_guard( 'SW - ShortURL (YOURLS)' ) ) {
	return;
}

// YOURLS API 접속 정보. user/config.php의 $yourls_user_passwords에 등록된 계정과 일치해야 합니다.
define( 'SW_SHORTURL_API_URL', plugins_url( 'sw-shorturl/yourls-api.php' ) );
define( 'SW_SHORTURL_API_USER', 'username' );
define( 'SW_SHORTURL_API_PASS', 'password' );

// 브라우저 쿠키에 "내가 생성한 링크" 목록을 저장할 때 쓰는 이름
define( 'SW_SHORTURL_COOKIE_NAME', 'sw_shorturl_mylinks' );

add_shortcode( 'sw_shorturl', 'sw_shorturl_render_form' );

/**
 * 외부 API 없이 URL의 위험 신호를 규칙 기반으로 점검한다.
 * 위험하다고 판단되면 사유 문자열을, 안전하면 true를 반환한다.
 */
function sw_shorturl_check_url_safety( $url ) {
	$parts = wp_parse_url( $url );

	if ( empty( $parts['host'] ) ) {
		return '유효하지 않은 URL입니다.';
	}

	$host = strtolower( $parts['host'] );

	// "http://real-site.com@evil.com/" 처럼 @ 앞의 문자열로 실제 목적지를 위장하는 수법
	if ( ! empty( $parts['user'] ) ) {
		return '주소에 "@" 기호로 실제 목적지를 숨기는 형태가 감지되었습니다.';
	}

	// 도메인이 아닌 IP 주소를 직접 목적지로 사용하는 경우
	if ( filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
		return '목적지가 도메인이 아닌 IP 주소입니다. 안전을 위해 도메인 주소만 단축할 수 있습니다.';
	}

	// 퓨니코드(국제화 도메인) — 브랜드를 흉내낸 위장 도메인(homograph)에 자주 쓰임
	if ( strpos( $host, 'xn--' ) === 0 || strpos( $host, '.xn--' ) !== false ) {
		return '국제화 도메인(퓨니코드)이 포함되어 있어 위장 도메인일 가능성이 있습니다.';
	}

	// 스팸/피싱에 악용 사례가 많은 것으로 알려진 최상위 도메인
	$risky_tlds = [ 'zip', 'mov', 'top', 'gq', 'tk', 'ml', 'cf', 'ga', 'xin', 'work', 'click', 'country', 'kim', 'men', 'loan', 'rest' ];
	$tld        = strtolower( substr( strrchr( $host, '.' ), 1 ) );
	if ( $tld && in_array( $tld, $risky_tlds, true ) ) {
		return '악용 사례가 많은 최상위 도메인(.' . $tld . ')이 감지되었습니다.';
	}

	// 이미 다른 서비스로 단축된 URL의 재단축 — 실제 목적지를 이중으로 숨길 수 있음
	$known_shorteners = [ 'bit.ly', 'tinyurl.com', 't.co', 'is.gd', 'goo.gl', 'ow.ly', 'buff.ly', 'shorte.st', 'adf.ly', 'rebrand.ly', 'cutt.ly' ];
	if ( in_array( $host, $known_shorteners, true ) ) {
		return '이미 단축된 URL은 목적지를 숨길 수 있어 재단축이 제한됩니다.';
	}

	return true;
}

function sw_shorturl_call_api( $args ) {
	$response = wp_remote_post(
		SW_SHORTURL_API_URL,
		[
			'timeout' => 15,
			'body'    => array_merge(
				[
					'format'   => 'json',
					'username' => SW_SHORTURL_API_USER,
					'password' => SW_SHORTURL_API_PASS,
				],
				$args
			),
		]
	);

	if ( is_wp_error( $response ) ) {
		return $response;
	}

	return json_decode( wp_remote_retrieve_body( $response ), true );
}

/**
 * "QR코드 보기" 토글 버튼 + QR 렌더링 컨테이너를 출력한다.
 * 실제 QR 생성은 브라우저에서 vendor/qrcode.min.js 로 이루어진다 (외부 서비스 호출 없음).
 */
function sw_shorturl_render_qr_block( $id, $url ) {
	?>
	<div class="mt-3">
		<button
			type="button"
			class="sw-shorturl-qr-toggle rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50"
			data-target="<?php echo esc_attr( $id ); ?>-qr"
			data-url="<?php echo esc_attr( $url ); ?>"
		>
			QR코드 보기
		</button>
		<div id="<?php echo esc_attr( $id ); ?>-qr" class="mt-3 hidden flex-col items-center gap-2">
			<div class="sw-shorturl-qr-canvas inline-block rounded-lg border border-gray-200 bg-white p-3"></div>
			<a href="#" download="qrcode.png" class="sw-shorturl-qr-download hidden text-xs text-blue-600 hover:underline">QR코드 다운로드</a>
		</div>
	</div>
	<?php
}

/**
 * 쿠키(SW_SHORTURL_COOKIE_NAME)에 저장된, 이 브라우저에서 생성한 단축 URL 목록을 읽어와
 * 각각의 최신 클릭수를 YOURLS API로 조회한 배열을 반환한다.
 */
function sw_shorturl_get_my_links() {
	$links = [];

	if ( empty( $_COOKIE[ SW_SHORTURL_COOKIE_NAME ] ) ) {
		return $links;
	}

	$decoded = json_decode( wp_unslash( $_COOKIE[ SW_SHORTURL_COOKIE_NAME ] ), true );
	if ( ! is_array( $decoded ) ) {
		return $links;
	}

	$shorturls = array_slice( array_filter( array_map( 'esc_url_raw', $decoded ) ), 0, 20 );

	foreach ( $shorturls as $shorturl ) {
		$body = sw_shorturl_call_api(
			[
				'action'   => 'url-stats',
				'shorturl' => $shorturl,
			]
		);

		if ( ! is_wp_error( $body ) && ! empty( $body['link'] ) ) {
			$links[] = $body['link'];
		}
	}

	return $links;
}

function sw_shorturl_render_form( $atts ) {
	$result        = null;
	$result_clicks = null;
	$error         = null;
	$new_link      = null; // 방금 생성한 링크를 목록에도 즉시 반영하기 위한 값

	// URL 단축 처리
	if ( isset( $_POST['sw_shorturl_url'] ) && check_admin_referer( 'sw_shorturl_action', 'sw_shorturl_nonce' ) ) {
		$long_url = esc_url_raw( trim( wp_unslash( $_POST['sw_shorturl_url'] ) ) );

		if ( empty( $long_url ) || ! filter_var( $long_url, FILTER_VALIDATE_URL ) ) {
			$error = '올바른 URL을 입력해 주세요.';
		} else {
			$safety = sw_shorturl_check_url_safety( $long_url );

			if ( true !== $safety ) {
				$error = '안전하지 않은 URL로 판단되어 단축이 거부되었습니다: ' . $safety;
			} else {
				$body = sw_shorturl_call_api(
					[
						'action' => 'shorturl',
						'url'    => $long_url,
					]
				);

				if ( is_wp_error( $body ) ) {
					$error = '단축 URL 생성에 실패했습니다: ' . esc_html( $body->get_error_message() );
				} elseif ( ! empty( $body['shorturl'] ) ) {
					$result        = $body['shorturl'];
					$result_clicks = 0; // 새로 생성된 링크이므로 클릭수는 항상 0에서 시작
					$new_link      = [
						'shorturl'  => $result,
						'url'       => $long_url,
						'clicks'    => 0,
						'timestamp' => current_time( 'mysql' ),
					];
				} else {
					$error = ! empty( $body['message'] ) ? esc_html( $body['message'] ) : '단축 URL 생성에 실패했습니다.';
				}
			}
		}
	}

	// 내가 생성한 링크 목록 (쿠키 기반) + 방금 생성한 링크를 맨 앞에 즉시 반영
	$my_links = sw_shorturl_get_my_links();
	if ( $new_link ) {
		array_unshift( $my_links, $new_link );
	}

	$uid = wp_unique_id( 'sw-shorturl-' );

	ob_start();
	?>
	<div class="sw-shorturl-form not-prose w-full max-w-3xl mx-auto my-6">
		<h2 class="mb-5 text-center text-xl font-bold text-gray-900 sm:text-2xl">복잡하고 긴 URL을 짧게 줄이세요</h2>

		<div class="mx-auto max-w-lg rounded-2xl border border-gray-200 bg-white p-6 shadow-sm">
		<form method="post" action="" class="flex flex-col gap-3 sm:flex-row">
			<?php wp_nonce_field( 'sw_shorturl_action', 'sw_shorturl_nonce' ); ?>
			<input
				type="url"
				name="sw_shorturl_url"
				placeholder="https://example.com/very/long/url"
				value="<?php echo isset( $_POST['sw_shorturl_url'] ) ? esc_attr( wp_unslash( $_POST['sw_shorturl_url'] ) ) : ''; ?>"
				required
				class="w-full flex-1 rounded-lg border border-gray-300 px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-500/30"
			/>
			<button
				type="submit"
				class="inline-flex shrink-0 items-center justify-center rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-medium text-white transition hover:bg-blue-700 active:bg-blue-800"
			>
				단축하기
			</button>
		</form>

		<?php if ( $result ) : ?>
			<div class="mt-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3">
				<div class="flex items-center gap-2">
					<a
						href="<?php echo esc_url( $result ); ?>"
						target="_blank"
						rel="noopener noreferrer"
						id="<?php echo esc_attr( $uid ); ?>-link"
						class="flex-1 truncate text-sm font-medium text-green-800 hover:underline"
					><?php echo esc_html( $result ); ?></a>
					<button
						type="button"
						data-copy-target="<?php echo esc_attr( $uid ); ?>-link"
						class="sw-shorturl-copy-btn shrink-0 rounded-md border border-green-300 bg-white px-3 py-1.5 text-xs font-medium text-green-700 transition hover:bg-green-100"
					>
						복사
					</button>
				</div>
				<p class="mt-2 text-xs text-green-700"><?php echo sw_svg( 'check' ); ?> 안전 URL 체크 통과 · 클릭수 <?php echo esc_html( $result_clicks ); ?>회</p>
				<?php sw_shorturl_render_qr_block( $uid . '-result', $result ); ?>
			</div>
			<script>document.addEventListener( 'DOMContentLoaded', function () { sw_shorturl_remember_link( <?php echo wp_json_encode( $result ); ?> ); } );</script>
		<?php elseif ( $error ) : ?>
			<div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
				<?php echo esc_html( $error ); ?>
			</div>
		<?php endif; ?>
		</div>

		<div class="mx-auto mt-4 max-w-lg overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
			<button
				type="button"
				class="sw-shorturl-accordion-toggle flex w-full items-center justify-between px-6 py-4 text-left text-sm font-semibold text-gray-900 transition hover:bg-gray-50"
				data-target="<?php echo esc_attr( $uid ); ?>-mylinks"
			>
				내 링크 클릭수 조회
				<span class="sw-shorturl-accordion-icon text-gray-400 transition-transform"><?php echo sw_svg( 'chevron-down' ); ?></span>
			</button>
			<div id="<?php echo esc_attr( $uid ); ?>-mylinks" class="hidden border-t border-gray-100 px-6 py-4">
				<?php if ( empty( $my_links ) ) : ?>
					<p class="text-sm text-gray-500">아직 이 브라우저에서 생성한 단축 URL이 없습니다.</p>
				<?php else : ?>
					<ul class="divide-y divide-gray-100">
						<?php foreach ( $my_links as $i => $link ) : ?>
							<li class="py-3 first:pt-0 last:pb-0">
								<div class="flex items-center justify-between gap-2">
									<a
										href="<?php echo esc_url( $link['shorturl'] ); ?>"
										target="_blank"
										rel="noopener noreferrer"
										class="truncate text-sm font-medium text-blue-700 hover:underline"
									><?php echo esc_html( $link['shorturl'] ); ?></a>
									<span class="shrink-0 rounded-full bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
										<?php echo esc_html( $link['clicks'] ); ?>회 클릭
									</span>
								</div>
								<p class="mt-1 truncate text-xs text-gray-500"><?php echo esc_html( $link['url'] ); ?></p>
								<?php sw_shorturl_render_qr_block( $uid . '-mylinks-' . $i, $link['shorturl'] ); ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>

		<div class="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div class="rounded-xl border border-gray-200 bg-gray-50 p-5 text-center">
				<div class="mb-2 text-2xl"><?php echo sw_svg( 'scissors' ); ?></div>
				<p class="text-sm font-medium text-gray-800">글자수 제한이 있을 때<br />편리하게 바로 단축</p>
			</div>
			<div class="rounded-xl border border-gray-200 bg-gray-50 p-5 text-center">
				<div class="mb-2 text-2xl"><?php echo sw_svg( 'shield' ); ?></div>
				<p class="text-sm font-medium text-gray-800">악성 URL 체크로<br />걱정 없이 안전하게 단축</p>
			</div>
			<div class="rounded-xl border border-gray-200 bg-gray-50 p-5 text-center">
				<div class="mb-2 text-2xl"><?php echo sw_svg( 'bar-chart' ); ?></div>
				<p class="text-sm font-medium text-gray-800">클릭수를 확인하고<br />QR코드를 다양하게 활용</p>
			</div>
		</div>
	</div>
	<script src="<?php echo esc_url( get_template_directory_uri() . '/inc/modules/shorturl/js/vendor/qrcode.min.js' ); ?>"></script>
	<script>
	// 방금 생성한 단축 URL을 쿠키(180일 보관, 최대 20개)에 기록해 "내 링크" 목록에서 다음 방문에도 보이게 한다.
	function sw_shorturl_remember_link( shorturl ) {
		try {
			var cookieName = '<?php echo esc_js( SW_SHORTURL_COOKIE_NAME ); ?>';
			var match = document.cookie.match( new RegExp( '(?:^|; )' + cookieName + '=([^;]*)' ) );
			var list = [];
			if ( match ) {
				try {
					list = JSON.parse( decodeURIComponent( match[1] ) );
				} catch ( e ) {
					list = [];
				}
			}
			if ( ! Array.isArray( list ) ) {
				list = [];
			}
			list = list.filter( function ( u ) { return u !== shorturl; } );
			list.unshift( shorturl );
			list = list.slice( 0, 20 );

			var expires = new Date();
			expires.setDate( expires.getDate() + 180 );
			document.cookie = cookieName + '=' + encodeURIComponent( JSON.stringify( list ) ) + '; expires=' + expires.toUTCString() + '; path=/';
		} catch ( e ) {}
	}

	(function () {
		document.querySelectorAll( '.sw-shorturl-copy-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var link = document.getElementById( btn.getAttribute( 'data-copy-target' ) );
				if ( ! link ) {
					return;
				}
				navigator.clipboard.writeText( link.href ).then( function () {
					var original = btn.textContent;
					btn.textContent = '복사됨';
					setTimeout( function () {
						btn.textContent = original;
					}, 1500 );
				} );
			} );
		} );

		document.querySelectorAll( '.sw-shorturl-qr-toggle' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var target = document.getElementById( btn.getAttribute( 'data-target' ) );
				if ( ! target ) {
					return;
				}

				var hidden = target.classList.contains( 'hidden' );

				if ( hidden ) {
					target.classList.remove( 'hidden' );
					target.classList.add( 'flex' );
					btn.textContent = 'QR코드 숨기기';

					if ( ! target.dataset.rendered ) {
						var canvasHolder = target.querySelector( '.sw-shorturl-qr-canvas' );
						new QRCode( canvasHolder, {
							text: btn.getAttribute( 'data-url' ),
							width: 160,
							height: 160,
							correctLevel: QRCode.CorrectLevel.M
						} );
						target.dataset.rendered = '1';

						setTimeout( function () {
							var img = canvasHolder.querySelector( 'img' );
							var canvas = canvasHolder.querySelector( 'canvas' );
							var dataUrl = img ? img.src : ( canvas ? canvas.toDataURL( 'image/png' ) : null );
							var download = target.querySelector( '.sw-shorturl-qr-download' );
							if ( dataUrl && download ) {
								download.href = dataUrl;
								download.classList.remove( 'hidden' );
							}
						}, 50 );
					}
				} else {
					target.classList.add( 'hidden' );
					target.classList.remove( 'flex' );
					btn.textContent = 'QR코드 보기';
				}
			} );
		} );

		document.querySelectorAll( '.sw-shorturl-accordion-toggle' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var target = document.getElementById( btn.getAttribute( 'data-target' ) );
				var icon = btn.querySelector( '.sw-shorturl-accordion-icon' );
				if ( ! target ) {
					return;
				}
				target.classList.toggle( 'hidden' );
				if ( icon ) {
					icon.classList.toggle( 'rotate-180' );
				}
			} );
		} );
	})();
	</script>
	<?php
	return ob_get_clean();
}
