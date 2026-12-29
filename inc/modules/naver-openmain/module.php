<?php
/**
 * Module: SW - Naver Openmain Connector
 * Description: 네이버 메인에 내 사이트를 추가하는 버튼을 생성하고 네이버앱 호환성을 개선합니다.
 * Version: 1.0
 * Author: The Suwan News Company
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( function_exists( 'sw_license_guard' ) && ! sw_license_guard( 'SW - Naver Openmain Connector' ) ) {
	return;
}

// 1. 관리자 메뉴 추가
add_action('admin_menu', 'nom_add_admin_menu');
function nom_add_admin_menu() {
    add_options_page('네이버 오픈메인 설정', '네이버 오픈메인', 'manage_options', 'naver-openmain', 'nom_settings_page');
}

// 2. 설정 페이지 UI
function nom_settings_page() {
    ?>
    <div class="wrap">
        <h1>네이버 오픈메인 설정</h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('nom_settings_group');
            do_settings_sections('naver-openmain');
            submit_button();
            ?>
        </form>
    </div>
    <?php
}

// 3. 설정 등록
add_action('admin_init', 'nom_register_settings');
function nom_register_settings() {
    register_setting('nom_settings_group', 'nom_title');
    register_setting('nom_settings_group', 'nom_btn_type');

    add_settings_section('nom_main_section', '기본 설정', null, 'naver-openmain');

    add_settings_field('nom_title', '버튼 타이틀 (6자 이내)', function() {
        $val = get_option('nom_title', get_bloginfo('name'));
        echo "<input type='text' name='nom_title' value='".esc_attr($val)."' maxlength='6' />";
        echo "<p class='description'>미입력 시 사이트 제목이 사용됩니다.</p>";
    }, 'naver-openmain', 'nom_main_section');

    add_settings_field('nom_btn_type', '버튼 스타일', function() {
        $val = get_option('nom_btn_type', 'W1');
        ?>
        <select name="nom_btn_type">
            <option value="W1" <?php selected($val, 'W1'); ?>>W1 (화이트 가로형)</option>
            <option value="W2" <?php selected($val, 'W2'); ?>>W2 (화이트 세로형)</option>
            <option value="T1" <?php selected($val, 'T1'); ?>>T1 (테두리형)</option>
        </select>
        <?php
    }, 'naver-openmain', 'nom_main_section');
}

// 4. 스크립트 및 버튼 출력 (숏코드: [naver_openmain])
add_shortcode('naver_openmain', 'nom_render_button');
function nom_render_button() {
    // 오픈메인 유입 시 버튼 자동 숨김 처리를 위해 query param 체크
    if (isset($_GET['napp']) && $_GET['napp'] === 'mysection') {
        return ''; 
    }

    $title = get_option('nom_title', get_bloginfo('name'));
    $type = get_option('nom_btn_type', 'W1');
    $url = home_url();

    $output = '';
    $output .= '<script type="text/javascript" src="https://openmain.pstatic.net/js/openmain.js"></script>';
    $output .= '<div class="nv-openmain" data-type="'.$type.'" data-title="'.$title.'" data-url="'.$url.'"></div>';
    
    return $output;
}

// 5. 안드로이드 Swipe 보완 및 네이버앱 대응 스크립트
add_action('wp_footer', 'nom_compatibility_script');
function nom_compatibility_script() {
    ?>
    <script type="text/javascript">
    (function() {
        var ua = navigator.userAgent;
        var isNaverApp = /NAVER\(inapp|NAVER\(higgs/.test(ua);
        var isAndroid = /Android/.test(ua);

        // 안드로이드 네이버앱에서 가로 스와이프 보완
        if (isNaverApp && isAndroid && window.TEvent !== undefined) {
            // 스와이프가 필요한 요소(예: .swipe-area)가 있다면 여기에 추가
            var swipeElements = document.querySelectorAll('.has-swipe'); 
            swipeElements.forEach(function(el) {
                el.addEventListener('touchstart', function(e) {
                    window.TEvent.touchStartEvent();
                }, false);
            });
        }
    })();
    </script>
    <?php
}