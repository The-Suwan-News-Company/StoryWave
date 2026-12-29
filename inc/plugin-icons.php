<?php
/**
 * 아이콘이 없는 SW 플러그인의 아이콘 (assets/plugin-icons/<플러그인 slug>.svg).
 * 플러그인 목록과 업데이트 화면에 표시한다. slug 는 폴더 이름(단일 파일 플러그인은 파일 이름).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function sw_plugin_icon_url( $basename ) {
    $dir  = dirname( $basename );
    $slug = sanitize_file_name( '.' === $dir ? basename( $basename, '.php' ) : $dir );
    return is_file( get_template_directory() . "/assets/plugin-icons/$slug.svg" ) ? get_template_directory_uri() . "/assets/plugin-icons/$slug.svg" : '';
}

add_action( 'admin_head-plugins.php', function () {
    $css = '';
    foreach ( array_keys( get_plugins() ) as $basename ) {
        $url = sw_plugin_icon_url( $basename );
        if ( ! $url ) continue;
        $css .= sprintf( 'tr[data-plugin="%s"] .plugin-title > strong::before{background-image:url("%s")}', esc_attr( $basename ), esc_url( $url ) );
    }
    if ( $css ) echo '<style>.plugins tr[data-plugin] .plugin-title > strong::before{content:"";display:inline-block;width:28px;height:28px;margin-right:8px;vertical-align:middle;background-size:cover}' . $css . '</style>'; // phpcs:ignore
} );

// 업데이트 화면: 아이콘이 비어 있는 항목만 채운다.
add_filter( 'site_transient_update_plugins', function ( $value ) {
    if ( ! is_object( $value ) ) return $value;
    foreach ( array( 'response', 'no_update' ) as $list ) {
        foreach ( (array) ( $value->$list ?? array() ) as $basename => $item ) {
            if ( is_object( $item ) && empty( $item->icons ) && ( $url = sw_plugin_icon_url( $basename ) ) ) {
                $item->icons = array( 'svg' => $url, 'default' => $url );
            }
        }
    }
    return $value;
}, 20 );

/*
 * 사이드 메뉴: 플러그인이 워드프레스에 없는 dashicons 이름을 지정해 빈칸으로 보이는 메뉴에 SVG 아이콘을 넣는다.
 * 파일 이름(assets/menu-icons/<메뉴 slug>.svg)이 있는 메뉴만 바꾼다.
 */
add_action( 'admin_menu', function () {
    global $menu;
    foreach ( (array) $menu as $pos => $item ) {
        $file = get_template_directory() . '/assets/menu-icons/' . sanitize_file_name( $item[2] ) . '.svg';
        if ( ! is_file( $file ) ) continue;
        $menu[ $pos ][6] = 'data:image/svg+xml;base64,' . base64_encode( trim( file_get_contents( $file ) ) ); // phpcs:ignore
    }
}, PHP_INT_MAX );
