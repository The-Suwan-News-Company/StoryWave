<?php
/*
Module: SW - Newsrankey-Press-Feed-for-WP-Plugin
Plugin URI: https://github.com/tongjookim/Newsrankey-press-feed-for-WP
Description: NewsRanky News Affiliate WordPress Feed Plugin 
Version: 1.1
Author: The Suwan News Company
Author URI: https://www.swn.kr/
License: GPL v2.
*/

if (!defined('ABSPATH')) exit;

if (function_exists('sw_license_guard') && !sw_license_guard('SW - Newsrankey-Press-Feed-for-WP-Plugin')) {
    return;
}

function the_new_feed() {
	add_feed('newsrankey', 'rss_newsrankey');
}
add_action('init', 'the_new_feed');
function rss_newsrankey() {
	add_filter('pre_option_rss_use_excerpt', '__return_zero');
	load_template( __DIR__ . '/feeds/rss-newsrankey-template.php' );
}
?>