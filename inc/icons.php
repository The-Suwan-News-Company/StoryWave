<?php
/**
 * 테마 SVG 아이콘 (assets/icons/*.svg). 글자 크기(1em)와 글자색(currentColor)을 따라간다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

function sw_svg( $name ) {
    static $cache = array();
    if ( ! isset( $cache[ $name ] ) ) {
        $file = get_template_directory() . '/assets/icons/' . sanitize_file_name( $name ) . '.svg';
        $cache[ $name ] = is_readable( $file ) ? trim( file_get_contents( $file ) ) : '';
    }
    return $cache[ $name ];
}
