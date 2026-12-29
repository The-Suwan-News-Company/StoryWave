<?php
/**
 * 관리자 사이드 메뉴 정렬: 테마에 통합하지 않은 플러그인의 메뉴를 모두 '설정' 아래로 옮긴다.
 * 워드프레스 기본 메뉴와 테마(통합 모듈 포함)가 등록한 메뉴는 제자리에 둔다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function sw_menu_is_core_or_theme( $slug ) {
	$core = array( 'index.php', 'edit.php', 'upload.php', 'link-manager.php', 'edit.php?post_type=page', 'edit-comments.php', 'themes.php', 'plugins.php', 'users.php', 'profile.php', 'tools.php', 'options-general.php' );
	if ( in_array( $slug, $core, true ) || 0 === strpos( $slug, 'separator' ) ) return true;

	// 메뉴 화면의 콜백이 정의된 파일 위치로 소유자를 판별한다.
	global $wp_filter;
	$hook = get_plugin_page_hookname( $slug, '' );
	if ( empty( $wp_filter[ $hook ] ) ) return false;

	$roots = array_map( 'wp_normalize_path', array( get_template_directory(), get_stylesheet_directory() ) );
	foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
		foreach ( $callbacks as $cb ) {
			$fn = $cb['function'];
			try {
				$ref = is_array( $fn ) ? new ReflectionMethod( $fn[0], $fn[1] )
					: ( is_string( $fn ) && strpos( $fn, '::' ) ? new ReflectionMethod( $fn ) : new ReflectionFunction( $fn ) );
			} catch ( ReflectionException $e ) {
				continue;
			}
			$file = wp_normalize_path( (string) $ref->getFileName() );
			foreach ( $roots as $root ) {
				if ( 0 === strpos( $file, $root . '/' ) ) return true;
			}
		}
	}
	return false;
}

add_filter( 'custom_menu_order', '__return_true' );
add_filter( 'menu_order', function ( $order ) {
	$keep = array();
	$move = array();
	foreach ( $order as $slug ) {
		if ( sw_menu_is_core_or_theme( $slug ) ) $keep[] = $slug;
		else $move[] = $slug;
	}
	$order = array_merge( $keep, $move );
	// 게시판(스토리웨이브) 메뉴와 관리자 메뉴에 추가한 게시판들은 '테마 설정' 바로 아래에 둔다.
	$boards = array_values( array_filter( $order, function ( $slug ) {
		return 'sw-board-manager' === $slug || 0 === strpos( $slug, 'sw-board-view-' );
	} ) );
	usort( $boards, function ( $a, $b ) {
		return ( 'sw-board-manager' !== $a ) <=> ( 'sw-board-manager' !== $b );
	} );
	if ( $boards && in_array( SW_SETTINGS_SLUG, $order, true ) ) {
		$order = array_values( array_diff( $order, $boards ) );
		array_splice( $order, array_search( SW_SETTINGS_SLUG, $order, true ) + 1, 0, $boards );
	}
	return $order;
}, 9999 );
