<?php
/**
 * 레이아웃 미리보기 (테마 설정 → 레이아웃 미리보기)
 *
 * - 관리자가 ?sw_skin=<스킨> 으로 접속하면 저장값은 그대로 두고 그 요청만 해당 스킨으로 그린다.
 * - 'sw_preview_public' 필터가 true 면 방문자도 미리볼 수 있다(자식 테마의 레이아웃 체험 버튼).
 * - 관리 화면은 그 주소를 iframe 에 담아 화면 종류·기기 너비별로 보여 준다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const SW_PREVIEW_PARAM = 'sw_skin';
const SW_PREVIEW_PAGE  = 'sw-layout-preview';

function sw_preview_skins() {
    return array( 'swn-style' => '프레시', 'newyorktimes-style' => '클래식', 'basic' => '미니멀', 'amber-journal' => '엠버 저널', 'ailab' => 'AI랩' );
}

/** 이번 요청에서 미리보는 스킨. 미리보기가 아니면 '' */
function sw_preview_skin() {
    if ( is_admin() || empty( $_GET[ SW_PREVIEW_PARAM ] ) || ! is_string( $_GET[ SW_PREVIEW_PARAM ] ) ) return ''; // phpcs:ignore WordPress.Security.NonceVerification
    if ( ! apply_filters( 'sw_preview_public', false ) && ! current_user_can( 'edit_theme_options' ) ) return '';
    $skin = sanitize_key( wp_unslash( $_GET[ SW_PREVIEW_PARAM ] ) ); // phpcs:ignore WordPress.Security.NonceVerification
    return isset( sw_preview_skins()[ $skin ] ) ? $skin : '';
}

/** 관리 화면 '레이아웃 미리보기'의 iframe 안인지. 새 탭·일반 방문에서는 알림바와 편집 버튼을 그대로 둔다. */
function sw_preview_in_frame() {
    return sw_preview_skin() && 'iframe' === ( $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
}

// PRO 잠금 필터(10)보다 뒤 — 사용자 정의하기 미리보기처럼 관리자는 모든 스킨을 볼 수 있다.
add_filter( 'theme_mod_sw_layout_style', function ( $v ) {
    return sw_preview_skin() ?: $v;
}, 20 );

add_action( 'template_redirect', function () {
    if ( ! sw_preview_skin() ) return;
    nocache_headers();
    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    if ( sw_preview_in_frame() ) add_filter( 'show_admin_bar', '__return_false' );
    add_filter( 'theme_mod_sw_splash_enable', '__return_zero' );
} );

add_filter( 'wp_robots', function ( $robots ) {
    if ( sw_preview_skin() ) $robots['noindex'] = true;
    return $robots;
} );

// 미리보기 안에서 링크·검색을 눌러도 같은 스킨이 유지되게 한다.
add_action( 'wp_footer', function () {
    $skin = sw_preview_skin();
    if ( ! $skin ) return;
    ?>
    <script>
    (function (key, skin) {
        function keep(url) {
            var u = new URL(url, location.href);
            if (u.origin !== location.origin || /\/wp-(admin|login)/.test(u.pathname)) return null;
            u.searchParams.set(key, skin);
            return u.href;
        }
        document.addEventListener('click', function (e) {
            var a = e.target.closest && e.target.closest('a[href]');
            if (!a || a.hasAttribute('data-sw-preview-switch') || a.getAttribute('href').charAt(0) === '#') return;
            var href = keep(a.href);
            if (href) a.href = href;
        }, true);
        document.addEventListener('submit', function (e) {
            var f = e.target;
            if (f.method !== 'get' || !keep(f.action)) return;
            var i = document.createElement('input');
            i.type = 'hidden'; i.name = key; i.value = skin;
            f.appendChild(i);
        }, true);
    })(<?php echo wp_json_encode( SW_PREVIEW_PARAM ); ?>, <?php echo wp_json_encode( $skin ); ?>);
    </script>
    <?php
}, 100 );

add_action( 'admin_menu', function () {
    add_submenu_page( SW_SETTINGS_SLUG, '레이아웃 미리보기', '레이아웃 미리보기', 'edit_theme_options', SW_PREVIEW_PAGE, 'sw_preview_admin_page' );
}, 11 );

/** 미리볼 수 있는 화면: 이름 => 주소 */
function sw_preview_screens() {
    $screens = array( '메인' => home_url( '/' ) );
    $posts   = get_posts( array( 'numberposts' => 1 ) );
    if ( $posts ) $screens['기사'] = get_permalink( $posts[0] );
    $cats = get_categories( array( 'orderby' => 'count', 'order' => 'DESC', 'number' => 1 ) );
    if ( $cats ) $screens['분류 목록'] = get_category_link( $cats[0] );
    $screens['검색'] = add_query_arg( 's', '뉴스', home_url( '/' ) );
    return $screens;
}

function sw_preview_admin_page() {
    if ( ! current_user_can( 'edit_theme_options' ) ) return;
    $skins   = sw_preview_skins();
    $current = sw_skin_vars()['current_theme_style'];
    $devices = array( 1440 => 'PC', 820 => '태블릿', 390 => '모바일' );
    ?>
    <div class="wrap">
        <h1>레이아웃 미리보기</h1>
        <p>사이트에 적용 중인 스킨은 <strong><?php echo esc_html( $skins[ $current ] ); ?></strong> 입니다. 여기서 고른 스킨은 미리보기에만 쓰이고 저장되지 않습니다.
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . SW_SETTINGS_SLUG . '&tab=layout' ) ); ?>">적용할 스킨 바꾸기</a></p>
        <p style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
            <label>스킨 <select id="sw-preview-skin">
                <?php foreach ( $skins as $key => $name ) : ?>
                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, $current ); ?>><?php echo esc_html( $name . ( $key === $current ? ' (적용 중)' : '' ) ); ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>화면 <select id="sw-preview-screen">
                <?php foreach ( sw_preview_screens() as $name => $url ) : ?>
                    <option value="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>기기 <select id="sw-preview-width">
                <?php foreach ( $devices as $w => $name ) : ?>
                    <option value="<?php echo (int) $w; ?>"><?php echo esc_html( $name . ' (' . $w . 'px)' ); ?></option>
                <?php endforeach; ?>
            </select></label>
            <a id="sw-preview-open" class="button" target="_blank" rel="noopener">새 탭에서 열기</a>
        </p>
        <div id="sw-preview-stage" style="position:relative;overflow:hidden;height:calc(100vh - 230px);min-height:480px">
            <iframe id="sw-preview-frame" title="레이아웃 미리보기" style="position:absolute;top:0;border:1px solid #c3c4c7;background:#fff;transform-origin:0 0"></iframe>
        </div>
    </div>
    <script>
    (function () {
        function el(id) { return document.getElementById('sw-preview-' + id); }
        var frame = el('frame'), stage = el('stage');
        // 창보다 넓은 기기는 실제 너비로 그린 뒤 축소해서 보여 준다.
        function fit() {
            var w = +el('width').value, scale = Math.min(1, (stage.clientWidth - 2) / w);
            frame.style.width = w + 'px';
            frame.style.height = (stage.clientHeight / scale - 2) + 'px';
            frame.style.transform = 'scale(' + scale + ')';
            frame.style.left = Math.max(0, (stage.clientWidth - w * scale) / 2) + 'px';
        }
        function load() {
            var u = new URL(el('screen').value, location.href);
            u.protocol = location.protocol;
            u.searchParams.set(<?php echo wp_json_encode( SW_PREVIEW_PARAM ); ?>, el('skin').value);
            frame.src = el('open').href = u.href;
        }
        el('skin').addEventListener('change', load);
        el('screen').addEventListener('change', load);
        el('width').addEventListener('change', fit);
        window.addEventListener('resize', fit);
        fit();
        load();
    })();
    </script>
    <?php
}
