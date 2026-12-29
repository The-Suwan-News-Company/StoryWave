<?php
/**
 * Module: SW CODA 3줄 요약
 * Plugin URI:  https://coda-api.swn.kr
 * Description: CODA AI API(coda-api.swn.kr)를 연동해 포스트 상단에 "1. 2. 3." 형식의 3줄 요약을 자동 노출한다. (현재 관리자 레벨에게만 표시)
 * Version:     1.0.0
 * Author:      수완뉴스
 * Text Domain: sw-coda-summary
 *
 * ── 동작 개요 ────────────────────────────────────────────────────────────────
 *  - 단일 포스트를 자동 인식(`the_content`)해 본문 맨 위에 3줄 요약 박스를 붙인다.
 *  - 요약은 CODA `/v1/summarize`(KoNLPy 추출요약, hallucination 없음) 결과를
 *    문장 단위로 쪼개 최대 3줄(1./2./3.)로 렌더한다.
 *  - 한 번 만든 요약은 포스트 메타(`_sw_coda_summary`)에 캐시 → 매 조회마다
 *    API를 호출하지 않는다. 포스트 수정 시 캐시를 비워 다음 조회에서 갱신.
 *  - 노출 대상은 현재 **관리자(manage_options)** 로 한정(요구사항). 확장하려면
 *    `sw_coda_summary_can_view` 필터로 조건을 바꾼다.
 *
 * ── 설정 ─────────────────────────────────────────────────────────────────────
 *  - Base/Key는 `wp-config.php` 상수(`CODA_API_BASE`/`CODA_API_KEY`)가 있으면 그것을,
 *    없으면 [설정 > CODA 요약] 페이지의 옵션을 쓴다. 같은 서버라 기본 Base는
 *    내부 주소 `http://127.0.0.1:8510`(nginx/TLS 왕복 생략).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( function_exists( 'sw_license_guard' ) && ! sw_license_guard( 'SW CODA 3줄 요약' ) ) {
	return;
}

define( 'SW_CODA_META_LINES', '_sw_coda_summary' );      // array<string> 요약 줄
define( 'SW_CODA_META_AT', '_sw_coda_summary_at' );      // int 생성 시각(timestamp)
define( 'SW_CODA_DEFAULT_BASE', 'http://127.0.0.1:8510' );

/* ────────────────────────────────────────────────────────────────────────────
 * 1. 설정 값 (상수 우선 → 옵션 폴백)
 * ──────────────────────────────────────────────────────────────────────────── */
function sw_coda_cfg() {
	$base = defined( 'CODA_API_BASE' ) ? CODA_API_BASE : get_option( 'sw_coda_base', SW_CODA_DEFAULT_BASE );
	$key  = defined( 'CODA_API_KEY' )  ? CODA_API_KEY  : get_option( 'sw_coda_key', '' );
	return array(
		'base' => rtrim( (string) $base, '/' ),
		'key'  => trim( (string) $key ),
	);
}

/**
 * 요약 '표시' 대상. 전체 공개(비로그인 포함). 제한하려면 이 필터로 조건 교체.
 */
function sw_coda_can_view() {
	return (bool) apply_filters( 'sw_coda_summary_can_view', true );
}

/**
 * 관리 도구(재생성 링크·편집화면 메타박스·AJAX) 노출/실행 권한. 관리자 전용.
 */
function sw_coda_is_manager() {
	return current_user_can( 'manage_options' );
}

/* ────────────────────────────────────────────────────────────────────────────
 * 2. CODA API 호출 + 문장 분리
 * ──────────────────────────────────────────────────────────────────────────── */
/**
 * CODA /v1/summarize 호출 → 요약 문자열(성공) 또는 WP_Error(실패).
 */
function sw_coda_summarize( $text, $max_sentences = 3 ) {
	$cfg = sw_coda_cfg();
	if ( '' === $cfg['key'] ) {
		return new WP_Error( 'sw_coda_no_key', 'CODA API 키가 설정되지 않았습니다. [설정 > CODA 요약]에서 입력하세요.' );
	}

	$res = wp_remote_post(
		$cfg['base'] . '/v1/summarize',
		array(
			'timeout' => 12, // 비로그인 공개 노출: 첫 조회가 생성을 트리거하므로 공개 페이지가 오래 안 막히게 상한을 낮춤(로컬 API라 실제론 즉시)

			'headers' => array(
				'Content-Type'  => 'application/json; charset=utf-8',
				'Authorization' => 'Bearer ' . $cfg['key'],
			),
			'body'    => wp_json_encode(
				array(
					'text'          => $text,
					'max_sentences' => (int) $max_sentences,
				)
			),
		)
	);

	if ( is_wp_error( $res ) ) {
		return $res;
	}

	$json = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $json ) || empty( $json['ok'] ) ) {
		$msg = isset( $json['error']['message'] ) ? $json['error']['message'] : 'CODA API 응답 오류';
		return new WP_Error( 'sw_coda_api', $msg );
	}
	return isset( $json['data']['summary'] ) ? (string) $json['data']['summary'] : '';
}

/**
 * 요약 문자열을 문장 단위 배열(최대 3)로 분리.
 * CODA 요약은 "…다. …이다." 처럼 마침표+공백으로 문장이 이어진다.
 */
function sw_coda_split_lines( $summary ) {
	$summary = trim( wp_strip_all_tags( (string) $summary ) );
	if ( '' === $summary ) {
		return array();
	}
	$parts = preg_split( '/(?<=[.!?。])\s+/u', $summary );
	$lines = array();
	foreach ( (array) $parts as $p ) {
		$p = trim( $p );
		if ( '' !== $p ) {
			$lines[] = $p;
		}
	}
	return array_slice( $lines, 0, 3 );
}

/* ────────────────────────────────────────────────────────────────────────────
 * 3. 포스트 요약 취득(캐시) + 생성
 * ──────────────────────────────────────────────────────────────────────────── */
/**
 * 포스트의 3줄 요약을 반환. 캐시가 있으면 그대로, 없으면 API로 생성해 캐시.
 * 실패 시 빈 배열(캐시하지 않음) + 짧은 재시도 잠금(10분)으로 과호출 방지.
 *
 * @return array<string>
 */
function sw_coda_get_summary( $post_id, $force = false ) {
	$post_id = (int) $post_id;

	if ( ! $force ) {
		$cached = get_post_meta( $post_id, SW_CODA_META_LINES, true );
		if ( is_array( $cached ) ) {
			return $cached; // 빈 배열도 "생성 시도했으나 요약 없음"의 유효한 캐시.
		}
	}

	// 실패 직후 재시도 폭주 방지 잠금(강제 재생성 시엔 무시).
	$lock = 'sw_coda_fail_' . $post_id;
	if ( ! $force && get_transient( $lock ) ) {
		return array();
	}

	$post = get_post( $post_id );
	if ( ! $post || 'post' !== $post->post_type ) {
		return array();
	}

	$text = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
	$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	$text = trim( preg_replace( '/\s+/u', ' ', $text ) );

	if ( mb_strlen( $text ) < 200 ) {
		update_post_meta( $post_id, SW_CODA_META_LINES, array() ); // 너무 짧음 → 캐시(재시도 안 함)
		return array();
	}
	if ( mb_strlen( $text ) > 4000 ) {
		$text = mb_substr( $text, 0, 4000 );
	}

	$summary = sw_coda_summarize( $text, 3 );
	if ( is_wp_error( $summary ) ) {
		set_transient( $lock, 1, 10 * MINUTE_IN_SECONDS );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[sw-coda-summary] ' . $summary->get_error_code() . ': ' . $summary->get_error_message() );
		}
		return array();
	}

	$lines = sw_coda_split_lines( $summary );
	update_post_meta( $post_id, SW_CODA_META_LINES, $lines );
	update_post_meta( $post_id, SW_CODA_META_AT, time() );
	delete_transient( $lock );
	return $lines;
}

/**
 * 포스트 수정 시 캐시 무효화 → 다음 관리자 조회에서 재생성.
 */
add_action(
	'save_post_post',
	function ( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		delete_post_meta( $post_id, SW_CODA_META_LINES );
		delete_post_meta( $post_id, SW_CODA_META_AT );
		delete_transient( 'sw_coda_fail_' . $post_id );
	},
	20,
	2
);

/* ────────────────────────────────────────────────────────────────────────────
 * 4. 프런트엔드 노출 (본문 상단, 관리자만)
 * ──────────────────────────────────────────────────────────────────────────── */
add_filter( 'the_content', 'sw_coda_prepend_summary', 8 );
function sw_coda_prepend_summary( $content ) {
	if ( is_admin() || is_feed() || ! is_singular( 'post' ) ) {
		return $content;
	}
	if ( ! in_the_loop() || ! is_main_query() ) {
		return $content;
	}
	if ( ! sw_coda_can_view() ) {
		return $content;
	}

	$post_id = get_the_ID();

	// 관리자 강제 재생성: ?sw_coda_regen=1 (nonce 검증)
	$force = false;
	if ( isset( $_GET['sw_coda_regen'], $_GET['_swcn'] )
		&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_swcn'] ) ), 'sw_coda_regen_' . $post_id ) ) {
		$force = true;
	}

	$lines = sw_coda_get_summary( $post_id, $force );
	if ( empty( $lines ) ) {
		return $content;
	}
	return sw_coda_render_box( $lines ) . $content;
}

/**
 * 3줄 요약 박스 HTML. 번호(1/2/3)를 마크업에 직접 넣어 테마 CSS와 무관하게 표시.
 */
function sw_coda_render_box( $lines ) {
	static $style_done = false;

	$items = '';
	$i     = 0;
	foreach ( $lines as $line ) {
		$i++;
		$items .= sprintf(
			'<li class="sw-coda__item"><span class="sw-coda__num">%d</span><span class="sw-coda__txt">%s</span></li>',
			$i,
			esc_html( $line )
		);
	}

	$regen = '';
	if ( is_singular( 'post' ) && sw_coda_is_manager() ) {
		$pid   = get_the_ID();
		$url   = add_query_arg(
			array(
				'sw_coda_regen' => 1,
				'_swcn'         => wp_create_nonce( 'sw_coda_regen_' . $pid ),
			),
			get_permalink( $pid )
		);
		$regen = sprintf(
			' <a class="sw-coda__regen" href="%s" title="요약을 다시 생성합니다">↻ 재생성</a>',
			esc_url( $url )
		);
	}

	$style = '';
	if ( ! $style_done ) {
		$style_done = true;
		$style      = sw_coda_inline_css();
	}

	return $style
		. '<div class="sw-coda" role="complementary" aria-label="AI 3줄 요약">'
		. '<div class="sw-coda__head"><span class="sw-coda__badge">AI 3줄 요약</span>'
		. $regen . '</div>'
		. '<ol class="sw-coda__list">' . $items . '</ol>'
		. '<div class="sw-coda__foot"><span class="sw-coda__powered">POWERED BY CODA AI</span></div>'
		. '</div>';
}

function sw_coda_inline_css() {
	return '<style id="sw-coda-css">'
		. '.sw-coda{border:1px solid #e2e5ea;border-left:4px solid #2f6fed;background:#f7f9fc;'
		. 'border-radius:8px;padding:16px 18px;margin:0 0 22px;font-family:inherit;line-height:1.65;}'
		. '.sw-coda__head{display:flex;align-items:center;gap:8px;margin-bottom:10px;flex-wrap:wrap;}'
		. '.sw-coda__badge{font-size:13px;font-weight:700;color:#fff;background:#2f6fed;'
		. 'padding:3px 10px;border-radius:999px;letter-spacing:.02em;}'
		. '.sw-coda__note{font-size:12px;color:#8a90a0;}'
		. '.sw-coda__regen{font-size:12px;color:#2f6fed;text-decoration:none;margin-left:auto;}'
		. '.sw-coda__regen:hover{text-decoration:underline;}'
		. '.sw-coda__list{list-style:none;margin:0;padding:0;counter-reset:none;}'
		. '.sw-coda__item{display:flex;gap:10px;align-items:flex-start;padding:4px 0;}'
		. '.sw-coda__item + .sw-coda__item{border-top:1px dashed #e2e5ea;}'
		. '.sw-coda__num{flex:0 0 auto;width:22px;height:22px;margin-top:2px;border-radius:50%;'
		. 'background:#2f6fed;color:#fff;font-size:12px;font-weight:700;display:flex;'
		. 'align-items:center;justify-content:center;}'
		. '.sw-coda__txt{flex:1 1 auto;color:#20242c;font-size:15px;}'
		. '.sw-coda__foot{display:flex;justify-content:flex-end;margin-top:10px;}'
		. '.sw-coda__powered{font-size:11px;font-weight:700;letter-spacing:.08em;color:#9aa0b0;'
		. 'text-transform:uppercase;display:inline-flex;align-items:center;gap:5px;}'
		. '.sw-coda__powered::before{content:"";width:7px;height:7px;border-radius:50%;'
		. 'background:#2f6fed;display:inline-block;}'
		// 다크모드는 OS(prefers-color-scheme)가 아니라 사이트 다크모드 플러그인
		// (sw-simple-dark-mode, body.dark-mode)에만 반응한다. 그 플러그인이 !important 를
		// 광범위하게 쓰므로 우리 규칙도 !important 로 확실히 이긴다. (§39)
		. 'body.dark-mode .sw-coda{background:#1c1f26 !important;border-color:#2c313c !important;}'
		. 'body.dark-mode .sw-coda__item + .sw-coda__item{border-top-color:#2c313c !important;}'
		. 'body.dark-mode .sw-coda__txt{color:#e6e8ee !important;}'
		. 'body.dark-mode .sw-coda__note,body.dark-mode .sw-coda__powered{color:#8a90a0 !important;}'
		. 'body.dark-mode .sw-coda__badge,body.dark-mode .sw-coda__num{color:#fff !important;}'
		. '</style>';
}

/* ────────────────────────────────────────────────────────────────────────────
 * 5. 편집 화면 메타박스 (요약 미리보기 + 재생성)
 * ──────────────────────────────────────────────────────────────────────────── */
add_action( 'add_meta_boxes_post', function () {
	if ( ! sw_coda_is_manager() ) {
		return;
	}
	add_meta_box( 'sw_coda_box', 'AI 3줄 요약 (CODA)', 'sw_coda_metabox_html', 'post', 'side', 'default' );
} );

function sw_coda_metabox_html( $post ) {
	$lines = get_post_meta( $post->ID, SW_CODA_META_LINES, true );
	echo '<div id="sw-coda-mb">';
	if ( is_array( $lines ) && $lines ) {
		echo '<ol style="margin:0 0 10px 18px;padding:0;">';
		foreach ( $lines as $l ) {
			echo '<li style="margin-bottom:6px;">' . esc_html( $l ) . '</li>';
		}
		echo '</ol>';
	} else {
		echo '<p style="color:#888;margin:0 0 10px;">아직 생성된 요약이 없습니다. (관리자가 글을 열람하면 자동 생성됩니다)</p>';
	}
	wp_nonce_field( 'sw_coda_mb', 'sw_coda_mb_nonce' );
	printf(
		'<button type="button" class="button" id="sw-coda-regen-btn" data-post="%d">요약 재생성</button> <span id="sw-coda-mb-msg" style="margin-left:6px;color:#888;"></span>',
		(int) $post->ID
	);
	?>
	<script>
	(function(){
		var btn = document.getElementById('sw-coda-regen-btn');
		if(!btn) return;
		btn.addEventListener('click', function(){
			var msg = document.getElementById('sw-coda-mb-msg');
			btn.disabled = true; msg.textContent = '생성 중…';
			var body = new URLSearchParams({
				action: 'sw_coda_regen',
				post_id: btn.dataset.post,
				nonce: document.getElementById('sw_coda_mb_nonce').value
			});
			fetch(ajaxurl, {method:'POST', credentials:'same-origin', body:body})
			.then(function(r){return r.json();})
			.then(function(j){
				btn.disabled = false;
				if(!j.success){ msg.textContent = '실패: ' + (j.data||''); return; }
				msg.textContent = '완료';
				var mb = document.getElementById('sw-coda-mb');
				var ol = mb.querySelector('ol') || document.createElement('ol');
				ol.style.cssText='margin:0 0 10px 18px;padding:0;'; ol.innerHTML='';
				(j.data.lines||[]).forEach(function(t){
					var li=document.createElement('li'); li.style.marginBottom='6px'; li.textContent=t; ol.appendChild(li);
				});
				var p = mb.querySelector('p'); if(p) p.remove();
				mb.insertBefore(ol, mb.firstChild);
				if(!(j.data.lines||[]).length) msg.textContent='요약 대상 아님(본문이 너무 짧거나 API 오류)';
			})
			.catch(function(){ btn.disabled=false; msg.textContent='요청 오류'; });
		});
	})();
	</script>
	<?php
}

add_action( 'wp_ajax_sw_coda_regen', function () {
	if ( ! sw_coda_is_manager() ) {
		wp_send_json_error( '권한 없음', 403 );
	}
	$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
	$nonce   = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( ! $post_id || ! wp_verify_nonce( $nonce, 'sw_coda_mb' ) ) {
		wp_send_json_error( '유효하지 않은 요청', 400 );
	}
	$lines = sw_coda_get_summary( $post_id, true );
	wp_send_json_success( array( 'lines' => array_values( $lines ) ) );
} );

/* ────────────────────────────────────────────────────────────────────────────
 * 6. 설정 페이지 (설정 > CODA 요약)
 * ──────────────────────────────────────────────────────────────────────────── */
add_action( 'admin_menu', function () {
	add_options_page( 'CODA 요약 설정', 'CODA 요약', 'manage_options', 'sw-coda-summary', 'sw_coda_settings_page' );
} );

add_action( 'admin_init', function () {
	register_setting( 'sw_coda_settings', 'sw_coda_base', array( 'sanitize_callback' => 'esc_url_raw' ) );
	register_setting( 'sw_coda_settings', 'sw_coda_key', array( 'sanitize_callback' => 'sanitize_text_field' ) );
} );

function sw_coda_settings_page() {
	$cfg          = sw_coda_cfg();
	$base_locked  = defined( 'CODA_API_BASE' );
	$key_locked   = defined( 'CODA_API_KEY' );
	$health       = '';
	if ( isset( $_GET['sw_coda_test'] ) && check_admin_referer( 'sw_coda_test' ) ) {
		$health = sw_coda_health_check();
	}
	?>
	<div class="wrap">
		<h1>코다 3줄 요약 설정</h1>
		<p>CODA AI API를 연동해 단일 포스트 상단에 3줄 요약을 노출합니다. <strong>전체 방문자(비로그인 포함)에게 표시</strong>되며, 재생성 등 관리 도구는 관리자에게만 보입니다.</p>

		<?php if ( $health ) : ?>
			<div class="notice notice-<?php echo esc_attr( $health['ok'] ? 'success' : 'error' ); ?>"><p><?php echo esc_html( $health['msg'] ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'sw_coda_settings' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="sw_coda_base">API Base URL</label></th>
					<td>
						<input type="text" id="sw_coda_base" name="sw_coda_base" class="regular-text"
							value="<?php echo esc_attr( get_option( 'sw_coda_base', SW_CODA_DEFAULT_BASE ) ); ?>"
							<?php disabled( $base_locked ); ?> />
						<p class="description">같은 서버라 기본값 <code><?php echo esc_html( SW_CODA_DEFAULT_BASE ); ?></code> 권장(내부 호출).
							<?php echo $base_locked ? '<strong>wp-config.php 상수(CODA_API_BASE)로 고정됨.</strong>' : '외부라면 <code>https://coda-api.swn.kr</code>.'; ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="sw_coda_key">API Key</label></th>
					<td>
						<input type="password" id="sw_coda_key" name="sw_coda_key" class="regular-text" autocomplete="off"
							value="<?php echo esc_attr( get_option( 'sw_coda_key', '' ) ); ?>"
							<?php disabled( $key_locked ); ?> />
						<p class="description"><?php echo $key_locked ? '<strong>wp-config.php 상수(CODA_API_KEY)로 고정됨.</strong>' : '서버 <code>data/swnews_model_data/.coda_api_key</code> 값. 보안상 wp-config.php 상수 사용을 권장.'; ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<hr />
		<h2>연결 점검</h2>
		<p>현재 Base: <code><?php echo esc_html( $cfg['base'] ); ?></code> / 키: <code><?php echo $cfg['key'] ? '설정됨' : '없음'; ?></code></p>
		<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'sw_coda_test', 1 ), 'sw_coda_test' ) ); ?>">/v1/health 점검</a>
	</div>
	<?php
}

/**
 * 헬스체크: GET /v1/health (인증 불필요).
 */
function sw_coda_health_check() {
	$cfg = sw_coda_cfg();
	$res = wp_remote_get( $cfg['base'] . '/v1/health', array( 'timeout' => 10 ) );
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'msg' => '연결 실패: ' . $res->get_error_message() );
	}
	$json = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( is_array( $json ) && ! empty( $json['ok'] ) && ! empty( $json['data']['model_loaded'] ) ) {
		$d = $json['data'];
		return array(
			'ok'  => true,
			'msg' => sprintf( '정상 · 엔진 로드됨 · 코퍼스 %s문장 (v%s)', number_format( (int) $d['corpus_size'] ), $d['version'] ),
		);
	}
	return array( 'ok' => false, 'msg' => 'API가 응답했으나 상태가 비정상입니다.' );
}
