<?php
/**
 * 카카오톡 공유 — cheongraon sw-theme 에서 가져옴 (2026-11-25)
 * 사용자 정의하기 > 카카오 SDK 설정 에 JavaScript 키를 넣으면 카카오 SDK 로 공유하고,
 * 키가 없으면 카카오톡 공유 버튼을 출력하지 않습니다. (공유 수 집계 기능은 가져오지 않음)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/** 카카오 JavaScript 키가 입력되어 있는지 — 없으면 카카오톡 공유 버튼·스크립트를 출력하지 않는다 */
function sw_kakao_enabled() {
    return trim( (string) get_theme_mod( 'sw_kakao_js_key', '' ) ) !== '';
}

/** 카카오 JavaScript SDK 버전 (CDN 무결성 해시와 짝을 이룸) */
define( 'SW_KAKAO_SDK_VERSION', '2.7.5' );
define( 'SW_KAKAO_SDK_INTEGRITY', 'sha384-dok87au0gKqJdxs7msEdBPNnKSRT+/mhTVzq+qOhcL464zXwvcrpjeWvyj1kCdq6' );

/**
 * 카카오 SDK CDN 스크립트에 무결성(SRI) 속성 부여.
 * wp_enqueue_script 는 integrity/crossorigin 을 지원하지 않으므로 태그를 직접 보정한다.
 */
function sw_kakao_sdk_script_tag( $tag, $handle ) {
    if ( $handle !== 'kakao-js-sdk' ) return $tag;
    return str_replace(
        ' src=',
        ' integrity="' . esc_attr( SW_KAKAO_SDK_INTEGRITY ) . '" crossorigin="anonymous" src=',
        $tag
    );
}
add_filter( 'script_loader_tag', 'sw_kakao_sdk_script_tag', 10, 2 );

/**
 * 카카오 공유 카드의 기본 이미지.
 * 단건 글이면 특성 이미지, 없으면 커스터마이저 로고 이미지를 사용한다.
 */
function sw_kakao_default_share_image() {
    if ( is_singular() && has_post_thumbnail() ) {
        $thumb = get_the_post_thumbnail_url( null, 'large' );
        if ( $thumb ) return sw_encode_url_path( $thumb );
    }
    return sw_encode_url_path( (string) get_theme_mod( 'sw_logo_image', '' ) );
}

/**
 * URL 경로의 비ASCII 문자(한글 파일명 등)를 퍼센트 인코딩한다.
 * 인코딩되지 않은 한글 URL은 서버(Cloudflare)가 400을 반환해
 * 카카오톡·페이스북 등 공유 카드의 대표 이미지가 깨진다.
 */
function sw_encode_url_path( $url ) {
    if ( ! is_string( $url ) || $url === '' ) return $url;
    return preg_replace_callback(
        '/[^\x00-\x7F]+/',
        static function ( $m ) { return rawurlencode( $m[0] ); },
        $url
    );
}
add_filter( 'wpseo_opengraph_image', 'sw_encode_url_path' );
add_filter( 'wpseo_twitter_image', 'sw_encode_url_path' );

function sw_enqueue_kakao_share() {
    // 커스터마이저에 JavaScript 키가 입력된 경우에만 SDK 를 불러온다.
    $kakao_key = trim( (string) get_theme_mod( 'sw_kakao_js_key', '' ) );
    if ( $kakao_key === '' ) {
        return; // 키가 없으면 공유 버튼을 출력하지 않으므로 스크립트도 불러오지 않는다
    }
    $deps      = [];
    if ( $kakao_key !== '' ) {
        wp_enqueue_script(
            'kakao-js-sdk',
            'https://t1.kakaocdn.net/kakao_js_sdk/' . SW_KAKAO_SDK_VERSION . '/kakao.min.js',
            [],
            SW_KAKAO_SDK_VERSION,
            true
        );
        $deps[] = 'kakao-js-sdk';
    }

    // 공유 헬퍼(window.swKakaoShare)는 키가 없어도 등록 — URL 복사 폴백 제공
    wp_enqueue_script(
        'sw-kakao-share',
        get_template_directory_uri() . '/assets/js/kakao-share.js',
        $deps,
        '1.1.0',
        true
    );
    wp_localize_script( 'sw-kakao-share', 'swKakaoData', [
        'jsKey'        => $kakao_key,
        'defaultImage' => sw_kakao_default_share_image(),
    ] );
}
add_action( 'wp_enqueue_scripts', 'sw_enqueue_kakao_share' );

function sw_customize_register_kakao( $wp_customize ) {
    // ── 섹션: 카카오 SDK 설정 ───────────────────────────────
    $wp_customize->add_section( 'sw_kakao_section', [
        'title'       => '카카오 SDK 설정',
        'description' => '카카오 개발자센터(developers.kakao.com)에서 발급한 JavaScript 키를 입력하면 카카오톡 공유 버튼이 활성화됩니다.',
        'priority'    => 122,
    ] );

    $wp_customize->add_setting( 'sw_kakao_js_key', [
        'default'             => '',
        'sanitize_callback'   => 'sw_sanitize_kakao_key',
        'validate_callback'   => 'sw_validate_kakao_key',
        'transport'           => 'refresh',
    ] );
    $wp_customize->add_control( 'sw_kakao_js_key', [
        'label'       => '카카오 JavaScript 키',
        'description' => '내 애플리케이션 → 앱 키 → JavaScript 키(32자리)를 붙여넣으세요. '
                       . '카카오 로그인/공유가 동작하려면 [플랫폼 → Web] 에 사이트 도메인('
                       . esc_html( home_url() ) . ')도 등록해야 합니다. '
                       . '비워두면 카카오톡 공유 버튼이 표시되지 않습니다.',
        'section'     => 'sw_kakao_section',
        'type'        => 'text',
        'input_attrs' => [ 'placeholder' => '예: 0123456789abcdef0123456789abcdef' ],
        'priority'    => 1,
    ] );
}
add_action( 'customize_register', 'sw_customize_register_kakao' );
add_action( 'sw_settings_register', 'sw_customize_register_kakao' ); // 알림판 "테마 설정" 페이지에도 등록

/** 카카오 JavaScript 키 정규화 — 영문·숫자만 허용(공백·따옴표 등 제거) */
function sw_sanitize_kakao_key( $value ) {
    return preg_replace( '/[^A-Za-z0-9]/', '', (string) $value );
}

/** 카카오 JavaScript 키 검증 — 비우거나 32자리 앱 키만 허용 */
function sw_validate_kakao_key( $validity, $value ) {
    $value = preg_replace( '/[^A-Za-z0-9]/', '', (string) $value );
    if ( $value !== '' && strlen( $value ) !== 32 ) {
        $validity->add( 'sw_kakao_key_length', '카카오 JavaScript 키는 영문·숫자 32자리입니다. 앱 키를 다시 확인해 주세요.' );
    }
    return $validity;
}
