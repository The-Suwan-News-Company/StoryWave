<?php
/** 적용 중인 템플릿을 원래 PHP 화면에 끼워 넣는다. inc/template-editor.php 의 template_include 가 부른다. */
if ( ! defined( 'ABSPATH' ) ) exit;

$sw_tpl = $GLOBALS['sw_tpl_wrapping'];

if ( sw_tpl_is_preview() ) { // 편집기 미리보기: 구역 표시를 남긴 원본 화면
    nocache_headers();
    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    show_admin_bar( false );
    include $sw_tpl['template'];
    return;
}

$sw_tpl_header  = sw_tpl_render_blocks( $sw_tpl['ids']['header'] );
$sw_tpl_content = sw_tpl_render_blocks( $sw_tpl['ids']['content'] );

ob_start();
include $sw_tpl['template'];
echo sw_tpl_apply( ob_get_clean(), $sw_tpl_header, $sw_tpl_content ); // phpcs:ignore WordPress.Security.EscapeOutput
