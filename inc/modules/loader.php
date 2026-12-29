<?php
/**
 * 기존 SW 플러그인을 테마에 통합한 모듈 로더.
 * 원본 플러그인이 다시 활성화되면 함수 중복 선언을 막기 위해 해당 모듈은 건너뛴다.
 * 원본 플러그인 파일은 삭제했다. 단, ShortUrl 의 YOURLS 본체는 wp-content/plugins/sw-shorturl 에 있으므로 지우면 안 된다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

( function () {
	$modules = array(
		'shorturl' => 'sw-shorturl/sw-shorturl.php',
		'poll' => 'sw-Simple-Poll-Survey-Builder/Simple-Poll-Survey-Builder.php',
		'stock-widget' => 'sw-stock-widget.php',
		'top-banner' => 'sw-top-banner-ad/top-banner-ad.php',
		'under-construction' => 'sw-simple-under-construction/simple-under-construction.php',
		'coda-summary' => 'sw-coda-summary/sw-coda-summary.php',
		'pixabay-background' => 'sw-pixabay-background-changer/pixabay-background-changer.php',
		'naver-openmain' => 'sw-naver_openmain/naver_openmain.php',
		'newsrankey-feed' => 'sw-Newsrankey-press-feed-for-WP-Plugin/Newsrankey-Press-Feed-for-WP-Plugin.php',
	);
	$active = (array) get_option( 'active_plugins', array() );
	// 플러그인 화면에서 지금 막 활성화하는 요청에서도 중복 선언이 나지 않게 한다.
	$activating = array();
	if ( is_admin() && isset( $_REQUEST['action'] ) ) {
		$activating = array_merge( (array) ( $_REQUEST['plugin'] ?? array() ), (array) ( $_REQUEST['checked'] ?? array() ) );
	}
	foreach ( $modules as $dir => $plugin ) {
		if ( in_array( $plugin, $active, true ) || in_array( $plugin, $activating, true ) ) continue;
		require_once __DIR__ . '/' . $dir . '/module.php';
	}
} )();
