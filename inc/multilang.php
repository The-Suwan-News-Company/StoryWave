<?php
/**
 * 다국어 콘텐츠 — 글·페이지마다 언어별 제목·요약·본문을 올리고 ?lang=<코드> 주소로 보여 준다.
 *
 * - 원문(사이트 언어)은 평소처럼 편집기에 쓴다. 번역은 post meta '_sw_i18n_<코드>' 에 저장한다.
 * - 번역이 없는 글은 원문이 그대로 나온다. 쿠키를 쓰지 않고 주소로만 구분한다(페이지 캐시와 충돌 없음).
 * - 쓸 언어는 테마 설정 → 다국어 에서 고른다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const SW_I18N_PARAM = 'lang';

function sw_i18n_all_languages() {
    return array( 'ko' => '한국어', 'en' => 'English', 'ja' => '日本語', 'zh-CN' => '简体中文', 'zh-TW' => '繁體中文', 'es' => 'Español', 'fr' => 'Français', 'de' => 'Deutsch', 'ru' => 'Русский', 'vi' => 'Tiếng Việt', 'th' => 'ไทย', 'id' => 'Bahasa Indonesia' );
}

function sw_i18n_default() {
    $code = substr( get_locale(), 0, 2 );
    return isset( sw_i18n_all_languages()[ $code ] ) ? $code : 'en';
}

/** 번역을 올릴 수 있는 언어 (원문 언어 제외) */
function sw_i18n_languages() {
    $on = (array) get_option( 'sw_i18n_langs', array( 'en', 'ja', 'zh-CN' ) );
    $on = array_diff( $on, array( sw_i18n_default() ) );
    return array_intersect_key( sw_i18n_all_languages(), array_flip( $on ) );
}

/** 이번 요청의 번역 언어. 원문이면 '' */
function sw_i18n_current() {
    if ( is_admin() || empty( $_GET[ SW_I18N_PARAM ] ) || ! is_string( $_GET[ SW_I18N_PARAM ] ) ) return ''; // phpcs:ignore WordPress.Security.NonceVerification
    $lang = wp_unslash( $_GET[ SW_I18N_PARAM ] ); // phpcs:ignore
    return isset( sw_i18n_languages()[ $lang ] ) ? $lang : '';
}

function sw_i18n_get( $post_id, $lang ) {
    if ( ! $lang ) return null;
    $t = get_post_meta( $post_id, '_sw_i18n_' . $lang, true );
    return is_array( $t ) ? $t : null;
}

/** 이 글에 올라와 있는 번역 언어 */
function sw_i18n_available( $post_id ) {
    $out = array();
    foreach ( sw_i18n_languages() as $code => $name ) {
        if ( sw_i18n_get( $post_id, $code ) ) $out[ $code ] = $name;
    }
    return $out;
}

function sw_i18n_field( $post_id, $key ) {
    $t = sw_i18n_get( $post_id, sw_i18n_current() );
    return $t && '' !== ( $t[ $key ] ?? '' ) ? $t[ $key ] : null;
}

/* ── 화면 출력 ─────────────────────────────────────────── */

add_filter( 'the_title', function ( $title, $id = 0 ) {
    if ( ! sw_i18n_current() || ! $id ) return $title;
    $v = sw_i18n_field( $id, 'title' );
    return null === $v ? $title : esc_html( $v );
}, 5, 2 );

add_filter( 'single_post_title', function ( $title, $post ) {
    $v = $post && sw_i18n_current() ? sw_i18n_field( $post->ID, 'title' ) : null;
    return null === $v ? $title : $v;
}, 10, 2 );

// 블록·자동 문단 처리(9, 10)보다 앞에서 본문을 바꾼다. 암호 글은 건드리지 않는다.
add_filter( 'the_content', function ( $content ) {
    $id = get_the_ID();
    if ( ! $id || ! sw_i18n_current() || post_password_required( $id ) ) return $content;
    $v = sw_i18n_field( $id, 'content' );
    return null === $v ? $content : $v;
}, 1 );

add_filter( 'get_the_excerpt', function ( $excerpt, $post = null ) {
    if ( ! $post || ! sw_i18n_current() || post_password_required( $post ) ) return $excerpt;
    $v = sw_i18n_field( $post->ID, 'excerpt' );
    if ( null !== $v ) return $v;
    $body = sw_i18n_field( $post->ID, 'content' );
    return null === $body ? $excerpt : wp_trim_words( wp_strip_all_tags( strip_shortcodes( $body ) ), 55 );
}, 20, 2 );

// 번역이 있는 글로 가는 링크는 같은 언어를 유지한다.
function sw_i18n_link( $url, $post ) {
    $lang = sw_i18n_current();
    $id   = is_object( $post ) ? $post->ID : (int) $post;
    return $lang && sw_i18n_get( $id, $lang ) ? add_query_arg( SW_I18N_PARAM, $lang, $url ) : $url;
}
add_filter( 'post_link', 'sw_i18n_link', 10, 2 );
add_filter( 'page_link', 'sw_i18n_link', 10, 2 );

add_filter( 'language_attributes', function ( $out ) {
    $lang = sw_i18n_current();
    if ( ! $lang || ! is_singular() || ! sw_i18n_get( get_queried_object_id(), $lang ) ) return $out;
    return preg_replace( '/lang="[^"]*"/', 'lang="' . esc_attr( $lang ) . '"', $out );
} );

add_action( 'wp_head', function () {
    if ( ! is_singular() ) return;
    $id    = get_queried_object_id();
    $langs = sw_i18n_available( $id );
    if ( ! $langs ) return;
    $base = remove_query_arg( SW_I18N_PARAM, get_permalink( $id ) );
    foreach ( array( sw_i18n_default() => '' ) + $langs as $code => $unused ) {
        $url = $code === sw_i18n_default() ? $base : add_query_arg( SW_I18N_PARAM, $code, $base );
        echo '<link rel="alternate" hreflang="' . esc_attr( $code ) . '" href="' . esc_url( $url ) . '">' . "\n";
    }
} );

// 본문 위의 언어 선택
add_filter( 'the_content', function ( $content ) {
    if ( ! is_singular() || ! in_the_loop() || get_the_ID() !== get_queried_object_id() || doing_filter( 'get_the_excerpt' ) ) return $content;
    $id    = get_the_ID();
    $langs = sw_i18n_available( $id );
    if ( ! $langs ) return $content;
    $base    = remove_query_arg( SW_I18N_PARAM, get_permalink( $id ) );
    $current = sw_i18n_current();
    $current = isset( $langs[ $current ] ) ? $current : sw_i18n_default();
    $links   = '';
    foreach ( array( sw_i18n_default() => sw_i18n_all_languages()[ sw_i18n_default() ] ) + $langs as $code => $name ) {
        $url    = $code === sw_i18n_default() ? $base : add_query_arg( SW_I18N_PARAM, $code, $base );
        $style  = 'display:inline-block;padding:3px 12px;border:1px solid #cbd5e1;border-radius:999px;font-size:13px;text-decoration:none;' . ( $code === $current ? 'background:#0f172a;color:#fff' : 'color:inherit' );
        $links .= '<a href="' . esc_url( $url ) . '" hreflang="' . esc_attr( $code ) . '" lang="' . esc_attr( $code ) . '" style="' . $style . '">' . esc_html( $name ) . '</a> ';
    }
    return '<nav class="sw-lang" aria-label="Language" style="display:flex;flex-wrap:wrap;gap:6px;margin:0 0 1.25rem">' . $links . '</nav>' . $content;
}, 100 );

/* ── 편집 화면 ─────────────────────────────────────────── */

add_action( 'post_edit_form_tag', function ( $post ) {
    if ( in_array( $post->post_type, array( 'post', 'page' ), true ) ) echo ' enctype="multipart/form-data"';
} );

add_action( 'add_meta_boxes', function () {
    if ( ! sw_i18n_languages() ) return;
    add_meta_box( 'sw-i18n', '다국어 콘텐츠', 'sw_i18n_metabox', array( 'post', 'page' ), 'normal', 'default' );
} );

function sw_i18n_metabox( $post ) {
    wp_nonce_field( 'sw_i18n_save', 'sw_i18n_nonce' );
    echo '<p class="description">언어를 펼쳐 번역을 입력하거나 파일(.html, .txt / UTF-8)을 올린 뒤 글을 저장하세요. 파일을 올리면 본문이 파일 내용으로 바뀝니다. 비워 둔 항목은 원문이 나옵니다.</p>';
    foreach ( sw_i18n_languages() as $code => $name ) {
        $t = sw_i18n_get( $post->ID, $code ) ?: array();
        $n = 'sw_i18n[' . $code . ']';
        echo '<details style="border:1px solid #dcdcde;padding:8px 12px;margin-bottom:8px"><summary style="cursor:pointer;font-weight:600">' . esc_html( $name ) . ' (' . esc_html( $code ) . ')' . ( $t ? ' ✓' : '' ) . '</summary>';
        echo '<p><label>제목<br><input type="text" class="widefat" name="' . esc_attr( $n ) . '[title]" value="' . esc_attr( $t['title'] ?? '' ) . '"></label></p>';
        echo '<p><label>요약<br><textarea class="widefat" rows="2" name="' . esc_attr( $n ) . '[excerpt]">' . esc_textarea( $t['excerpt'] ?? '' ) . '</textarea></label></p>';
        echo '<p><label>본문 (HTML 가능)<br><textarea class="widefat" rows="12" name="' . esc_attr( $n ) . '[content]">' . esc_textarea( $t['content'] ?? '' ) . '</textarea></label></p>';
        echo '<p><label>본문 파일 올리기 <input type="file" name="sw_i18n_file_' . esc_attr( $code ) . '" accept=".html,.htm,.txt"></label></p>';
        if ( $t && 'publish' === $post->post_status ) echo '<p><a href="' . esc_url( add_query_arg( SW_I18N_PARAM, $code, get_permalink( $post ) ) ) . '" target="_blank" rel="noopener">번역 화면 보기</a></p>';
        echo '</details>';
    }
}

add_action( 'save_post', function ( $post_id ) {
    if ( ! isset( $_POST['sw_i18n_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sw_i18n_nonce'] ) ), 'sw_i18n_save' ) ) return;
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) return;
    $in  = (array) wp_unslash( $_POST['sw_i18n'] ?? array() );
    $raw = current_user_can( 'unfiltered_html' );
    foreach ( sw_i18n_languages() as $code => $name ) {
        if ( ! isset( $in[ $code ] ) ) continue;
        $content = (string) ( $in[ $code ]['content'] ?? '' );
        $file    = $_FILES[ 'sw_i18n_file_' . $code ] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        if ( $file && UPLOAD_ERR_OK === $file['error'] && preg_match( '/\.(html?|txt)$/i', $file['name'] ) && $file['size'] <= MB_IN_BYTES && is_uploaded_file( $file['tmp_name'] ) ) {
            $text = preg_replace( '/^\xEF\xBB\xBF/', '', (string) file_get_contents( $file['tmp_name'] ) );
            if ( preg_match( '/<body[^>]*>(.*)<\/body>/is', $text, $m ) ) $text = $m[1];
            if ( '' !== wp_check_invalid_utf8( $text ) ) $content = trim( $text );
        }
        $t = array(
            'title'   => sanitize_text_field( $in[ $code ]['title'] ?? '' ),
            'excerpt' => sanitize_textarea_field( $in[ $code ]['excerpt'] ?? '' ),
            'content' => $raw ? $content : wp_kses_post( $content ),
        );
        if ( '' === implode( '', $t ) ) delete_post_meta( $post_id, '_sw_i18n_' . $code );
        else update_post_meta( $post_id, '_sw_i18n_' . $code, wp_slash( $t ) );
    }
} );

/* ── 설정 화면 ─────────────────────────────────────────── */

add_action( 'admin_menu', function () {
    add_submenu_page( SW_SETTINGS_SLUG, '다국어', '다국어', 'manage_options', 'sw-i18n', 'sw_i18n_settings_page' );
}, 12 );

add_action( 'admin_init', function () {
    register_setting( 'sw_i18n', 'sw_i18n_langs', array(
        'sanitize_callback' => function ( $v ) {
            return array_values( array_intersect( array_keys( sw_i18n_all_languages() ), (array) $v ) );
        },
    ) );
} );

function sw_i18n_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $on = array_keys( sw_i18n_languages() );
    echo '<div class="wrap"><h1>다국어</h1><p>원문 언어: <strong>' . esc_html( sw_i18n_all_languages()[ sw_i18n_default() ] ) . '</strong>. 번역을 올릴 언어를 고르면 글·페이지 편집 화면에 "다국어 콘텐츠" 상자가 나옵니다.</p>';
    echo '<form method="post" action="options.php">';
    settings_fields( 'sw_i18n' );
    echo '<input type="hidden" name="sw_i18n_langs[]" value="">';
    foreach ( sw_i18n_all_languages() as $code => $name ) {
        if ( $code === sw_i18n_default() ) continue;
        echo '<p><label><input type="checkbox" name="sw_i18n_langs[]" value="' . esc_attr( $code ) . '"' . checked( in_array( $code, $on, true ), true, false ) . '> ' . esc_html( $name ) . ' (' . esc_html( $code ) . ')</label></p>';
    }
    submit_button();
    echo '</form></div>';
}
