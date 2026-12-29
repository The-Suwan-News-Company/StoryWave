<?php
/**
 * 사이트 아이콘 스플래시 화면 — cheongraon sw-theme 에서 가져옴 (2026-11-25)
 * - 사용자 정의하기 > 스플래시 화면 설정 에서 켜야 표시됩니다(기본 꺼짐).
 * - "외모 > 사용자 정의하기 > 사이트 아이덴티티"의 사이트 아이콘을 씁니다.
 *   배경이 투명한 전용 이미지가 필요하면 assets/images/splash-logo.png 로 넣으면 우선 사용합니다.
 * - 브라우저 세션당 첫 접속 때 한 번만 보입니다.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// ── Customizer: 스플래시 화면 설정 섹션 ─────────────────────────
function sw_customize_register_splash( $wp_customize ) {
    $wp_customize->add_section( 'sw_splash_section', [
        'title'       => '스플래시 화면 설정',
        'description' => '사이트 아이콘(파비콘)이 등록되어 있을 때, 브라우저 세션당 첫 접속 시 한 번만 잠깐 표시되는 로딩 스플래시 화면입니다. 배경색은 현재 테마 스킨의 대표 색상으로 자동 지정됩니다.',
        'priority'    => 26,
    ] );

    $wp_customize->add_setting( 'sw_splash_enable', [
        'default'           => '0',
        'sanitize_callback' => 'sw_sanitize_checkbox',
        'transport'         => 'refresh',
    ] );
    $wp_customize->add_control( 'sw_splash_enable', [
        'label'       => '스플래시 화면 사용',
        'description' => '사이트 아이콘이 등록된 경우에만 표시됩니다. 아이콘이 없으면 이 옵션을 켜도 표시되지 않습니다.',
        'section'     => 'sw_splash_section',
        'type'        => 'checkbox',
        'priority'    => 1,
    ] );

    $wp_customize->add_setting( 'sw_splash_animation', [
        'default'           => 'gather',
        'sanitize_callback' => 'sw_sanitize_splash_animation',
        'transport'         => 'refresh',
    ] );
    $wp_customize->add_control( 'sw_splash_animation', [
        'label'       => '스플래시 애니메이션 스타일',
        'description' => '아이콘과 배경이 나타나고 사라지는 방식을 선택하세요.',
        'section'     => 'sw_splash_section',
        'type'        => 'radio',
        'choices'     => [
            'horizontal' => '가로 — 화면이 좌우로 갈라지며 나타났다 사라짐',
            'vertical'   => '세로 — 화면이 상하로 갈라지며 나타났다 사라짐',
            'diagonal'   => '⤡ 대각선 — 화면이 대각선으로 갈라지며 나타났다 사라짐',
            'gather'     => '모으기·흩어지기 — 조각이 모여 아이콘을 이루고 다시 흩어짐',
        ],
        'priority'    => 2,
    ] );

    $wp_customize->add_setting( 'sw_splash_duration', [
        'default'           => '1200',
        'sanitize_callback' => 'absint',
        'transport'         => 'refresh',
    ] );
    $wp_customize->add_control( 'sw_splash_duration', [
        'label'       => '표시 유지 시간 (ms)',
        'description' => '아이콘이 나타난 뒤, 사라지는 애니메이션이 시작되기까지의 대기 시간입니다. (500~4000)',
        'section'     => 'sw_splash_section',
        'type'        => 'number',
        'input_attrs' => [ 'min' => 500, 'max' => 4000, 'step' => 100 ],
        'priority'    => 3,
    ] );
}
add_action( 'customize_register', 'sw_customize_register_splash' );

/** 스플래시 애니메이션 값 sanitize — 허용된 4종만 통과 */
function sw_sanitize_splash_animation( $value ) {
    $allowed = [ 'horizontal', 'vertical', 'diagonal', 'gather' ];
    return in_array( $value, $allowed, true ) ? $value : 'gather';
}

/** 현재 레이아웃 스킨의 대표(primary) 색상을 스플래시 배경색으로 반환 */
function sw_get_splash_bg_color() {
    $colors = [
        'swn-style'          => '#2563eb', // 프레시 대표 청색
        'amber-journal'      => '#D97706', // --aj-amber
        'newyorktimes-style' => '#121212',
        'basic'              => '#0d6efd',
        'ailab'              => '#5645cf', // --alb-accent
    ];
    $skin = sw_skin_vars()['current_theme_style'];
    return apply_filters( 'sw_splash_bg_color', $colors[ $skin ] ?? '#2563eb', $skin );
}

/** 현재 요청에서 스플래시 화면을 표시해야 하는지 판단 */
function sw_splash_should_render() {
    if ( is_admin() || is_feed() || wp_doing_ajax() ) {
        return false;
    }
    if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
        return false;
    }
    if ( ! has_site_icon() ) {
        return false; // 사이트 아이콘이 없으면 표시하지 않음
    }
    if ( get_theme_mod( 'sw_splash_enable', '0' ) !== '1' ) {
        return false;
    }
    return true;
}

/** <head> — 스플래시 화면 스타일 (FOUC 방지를 위해 body 콘텐츠보다 먼저 출력) */
function sw_splash_head_styles() {
    if ( ! sw_splash_should_render() ) {
        return;
    }
    ?>
    <script>
    // 이번 브라우저 세션에서 이미 스플래시를 본 경우, 첫 페인트 전에 숨긴다.
    try { if (sessionStorage.getItem('sw-splash-seen')) document.documentElement.classList.add('sw-splash-seen'); } catch (e) {}
    </script>
    <style id="sw-splash-style">
        html.sw-splash-seen #sw-splash { display: none !important; }
        html.sw-splash-lock,
        html.sw-splash-lock body { overflow: hidden !important; height: 100%; }
        .sw-splash {
            position: fixed; inset: 0; z-index: 999999;
            display: flex; align-items: center; justify-content: center;
            overflow: hidden; pointer-events: none;
        }
        .sw-splash__panel { position: absolute; inset: 0; background: var(--sw-splash-bg, #1a1a1a); }
        .sw-splash__stage { position: relative; z-index: 2; width: 120px; height: 120px; }
        .sw-splash__icon {
            position: absolute; inset: 0; margin: auto; width: 100px; height: 100px; object-fit: contain;
            opacity: 0; transform: scale(.55);
            animation: swSplashIconIn .5s cubic-bezier(.34,1.56,.64,1) forwards .2s;
            filter: drop-shadow(0 6px 20px rgba(0,0,0,.3));
        }
        @keyframes swSplashIconIn { to { opacity: 1; transform: scale(1); } }
        .sw-splash.is-hiding .sw-splash__icon { animation: swSplashIconOut .35s ease forwards; }
        @keyframes swSplashIconOut { to { opacity: 0; transform: scale(.6); } }

        /* 가로 — 좌우 패널이 갈라지며 사라짐 */
        .sw-splash--horizontal .sw-splash__panel--a { clip-path: inset(0 50% 0 0); }
        .sw-splash--horizontal .sw-splash__panel--b { clip-path: inset(0 0 0 50%); }
        .sw-splash--horizontal.is-hiding .sw-splash__panel--a { transform: translateX(-100%); transition: transform .6s cubic-bezier(.65,0,.35,1); }
        .sw-splash--horizontal.is-hiding .sw-splash__panel--b { transform: translateX(100%); transition: transform .6s cubic-bezier(.65,0,.35,1); }

        /* 세로 — 상하 패널이 갈라지며 사라짐 */
        .sw-splash--vertical .sw-splash__panel--a { clip-path: inset(0 0 50% 0); }
        .sw-splash--vertical .sw-splash__panel--b { clip-path: inset(50% 0 0 0); }
        .sw-splash--vertical.is-hiding .sw-splash__panel--a { transform: translateY(-100%); transition: transform .6s cubic-bezier(.65,0,.35,1); }
        .sw-splash--vertical.is-hiding .sw-splash__panel--b { transform: translateY(100%); transition: transform .6s cubic-bezier(.65,0,.35,1); }

        /* ⤡ 대각선 — 대각선으로 나뉜 패널이 반대 모서리로 사라짐 */
        .sw-splash--diagonal .sw-splash__panel--a { clip-path: polygon(0 0, 100% 0, 0 100%); }
        .sw-splash--diagonal .sw-splash__panel--b { clip-path: polygon(100% 0, 100% 100%, 0 100%); }
        .sw-splash--diagonal.is-hiding .sw-splash__panel--a { transform: translate(-100%,-100%); transition: transform .65s cubic-bezier(.65,0,.35,1); }
        .sw-splash--diagonal.is-hiding .sw-splash__panel--b { transform: translate(100%,100%); transition: transform .65s cubic-bezier(.65,0,.35,1); }

        /* 모으기·흩어지기 — 조각(dot)이 모여 아이콘을 이루고 다시 흩어짐 */
        .sw-splash--gather .sw-splash__panel--b { display: none; }
        .sw-splash--gather.is-hiding .sw-splash__panel--a { opacity: 0; transition: opacity .6s ease .2s; }
        .sw-splash__dot {
            position: absolute; top: 50%; left: 50%; width: 8px; height: 8px; border-radius: 50%;
            background: #fff; opacity: 1; transform: translate(-50%,-50%);
            animation: swDotGather .5s cubic-bezier(.34,1.56,.64,1) forwards;
            display: none;
        }
        .sw-splash--gather .sw-splash__dot { display: block; }
        @keyframes swDotGather {
            0%   { opacity: .9; transform: translate(calc(-50% + var(--tx)), calc(-50% + var(--ty))) scale(1); }
            100% { opacity: 0;  transform: translate(-50%, -50%) scale(.3); }
        }
        .sw-splash.is-hiding .sw-splash__dot { animation: swDotScatter .5s cubic-bezier(.34,1.56,.64,1) forwards; }
        @keyframes swDotScatter {
            0%   { opacity: 0; transform: translate(-50%, -50%) scale(.3); }
            100% { opacity: .9; transform: translate(calc(-50% + var(--tx)), calc(-50% + var(--ty))) scale(1); }
        }

        @media (prefers-reduced-motion: reduce) {
            .sw-splash__icon, .sw-splash__dot, .sw-splash__panel { animation: none !important; transition: none !important; }
            .sw-splash { transition: opacity .3s ease !important; }
            .sw-splash.is-hiding { opacity: 0; }
        }
    </style>
    <?php
}
add_action( 'wp_head', 'sw_splash_head_styles', 1 );

/** <body> 시작 직후 — 스플래시 마크업 + 표시/제거 스크립트 출력 */
function sw_splash_markup() {
    if ( ! sw_splash_should_render() ) {
        return;
    }

    $animation = get_theme_mod( 'sw_splash_animation', 'gather' );
    $animation = sw_sanitize_splash_animation( $animation );

    $duration = (int) get_theme_mod( 'sw_splash_duration', 1200 );
    $duration = max( 500, min( 4000, $duration ) );

    $bg_color = sw_get_splash_bg_color();
    // 배경이 투명한 스플래시 전용 로고가 있으면 우선 사용 (사이트 아이콘은 흰 배경이 포함된 RGB 이미지)
    $icon_url = file_exists( get_template_directory() . '/assets/images/splash-logo.png' )
        ? get_template_directory_uri() . '/assets/images/splash-logo.png'
        : get_site_icon_url( 192 );
    if ( ! $icon_url ) {
        return;
    }
    ?>
    <div id="sw-splash" class="sw-splash sw-splash--<?php echo esc_attr( $animation ); ?>" style="--sw-splash-bg: <?php echo esc_attr( $bg_color ); ?>;" role="presentation" aria-hidden="true">
        <div class="sw-splash__panel sw-splash__panel--a"></div>
        <div class="sw-splash__panel sw-splash__panel--b"></div>
        <div class="sw-splash__stage">
            <?php for ( $i = 0; $i < 8; $i++ ) :
                $angle = $i * 45;
                $tx    = round( cos( deg2rad( $angle ) ) * 70 );
                $ty    = round( sin( deg2rad( $angle ) ) * 70 );
            ?>
                <span class="sw-splash__dot" style="--tx: <?php echo esc_attr( $tx ); ?>px; --ty: <?php echo esc_attr( $ty ); ?>px;"></span>
            <?php endfor; ?>
            <img class="sw-splash__icon" src="<?php echo esc_url( $icon_url ); ?>" width="100" height="100" alt="" />
        </div>
    </div>
    <noscript><style>#sw-splash{display:none!important;} html.sw-splash-lock{overflow:auto!important;}</style></noscript>
    <script>
    (function(){
        var el = document.getElementById('sw-splash');
        if (!el) return;
        if (document.documentElement.classList.contains('sw-splash-seen')) {
            el.parentNode.removeChild(el);
            return;
        }
        try { sessionStorage.setItem('sw-splash-seen', '1'); } catch (e) {}
        document.documentElement.classList.add('sw-splash-lock');
        var DURATION = <?php echo (int) $duration; ?>;
        var done = false;
        function hide(){
            if (done) return;
            done = true;
            el.classList.add('is-hiding');
            document.documentElement.classList.remove('sw-splash-lock');
            setTimeout(function(){
                if (el && el.parentNode) { el.parentNode.removeChild(el); }
            }, 750);
        }
        // 페이지 로드 완료를 기다리지 않고, 표시 시점부터 DURATION 뒤에 사라진다.
        setTimeout(hide, DURATION);
    })();
    </script>
    <?php
}
add_action( 'wp_body_open', 'sw_splash_markup' );
