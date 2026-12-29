<?php
/**
 * Module: SW - 수완뉴스 공사중 페이지
 * Plugin URI: https://www.swn.kr/
 * Description: 세분화된 상태(임시조치, 점검중 등)와 커스텀 항목(작업기간, 부서 등)을 지원하는 고급 공사중 플러그인입니다.
 * Version: 2.0.0
 * Author: The Suwan News Company
 * License: GPL2
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( function_exists( 'sw_license_guard' ) && ! sw_license_guard( 'SW - 수완뉴스 공사중 페이지' ) ) {
    return;
}

/**
 * 1. 관리자 메뉴 추가
 */
add_action( 'admin_menu', 'suc_add_admin_menu' );

function suc_add_admin_menu() {
    add_options_page(
        '공사중 설정',
        '공사중 플러그인',
        'manage_options',
        'simple-under-construction',
        'suc_settings_page'
    );
}

/**
 * 관리자 스크립트 추가 (미디어 업로더용)
 */
add_action( 'admin_enqueue_scripts', 'suc_admin_scripts' );

function suc_admin_scripts( $hook ) {
    // 공사중 설정 페이지에서만 워드프레스 기본 미디어 업로더 스크립트를 로드합니다.
    if ( $hook != 'settings_page_simple-under-construction' ) {
        return;
    }
    wp_enqueue_media();
}

/**
 * 2. 플러그인 설정 등록
 */
add_action( 'admin_init', 'suc_register_settings' );

function suc_register_settings() {
    $settings = array(
        'suc_enabled',
        'suc_status_type',
        'suc_title',
        'suc_message',
        'suc_link_url',
        'suc_link_text',
        'suc_department',
        'suc_work_period',
        'suc_work_time',
        'suc_estimated_time',
        'suc_business_info',
        'suc_bg_image'
    );

    foreach ( $settings as $setting ) {
        register_setting( 'suc_settings_group', $setting );
    }
}

/**
 * 3. 관리자 설정 페이지 UI
 */
function suc_settings_page() {
    $default_title = '사이트 리뉴얼 중입니다';
    $default_message = '더 나은 서비스를 제공하기 위해 현재 사이트를 단장하고 있습니다.<br>빠른 시일 내에 새로운 모습으로 찾아뵙겠습니다. 감사합니다!';
    
    // 상태 옵션 배열
    $status_options = array(
        'temporary'  => '임시 조치',
        'permanent'  => '영구 중지',
        'terminated' => '서비스 종료',
        'emergency'  => '긴급 점검중',
        'renewal'    => '현재 리뉴얼 중'
    );
    $current_status = get_option( 'suc_status_type', 'renewal' );
    ?>
    <div class="wrap">
        <h1><?php echo sw_svg( 'wrench' ); ?> 공사중 페이지 설정</h1>
        <p>방문자에게 표시될 안내 화면을 세밀하게 커스텀할 수 있습니다. (<strong>관리자는 정상 접근 가능</strong>)</p>
        
        <form method="post" action="options.php">
            <?php settings_fields( 'suc_settings_group' ); ?>
            
            <table class="form-table">
                <!-- 활성화 및 기본 설정 -->
                <tr><th colspan="2"><h2>1. 기본 설정</h2><hr></th></tr>
                <tr valign="top">
                    <th scope="row">공사중 모드 활성화</th>
                    <td>
                        <label>
                            <input type="checkbox" name="suc_enabled" value="1" <?php checked( 1, get_option( 'suc_enabled' ), true ); ?> />
                            <strong>플러그인 켜기</strong> (일반 방문자 접근 차단)
                        </label>
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">현재 상태 분류</th>
                    <td>
                        <select name="suc_status_type">
                            <?php foreach ( $status_options as $value => $label ) : ?>
                                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current_status, $value ); ?>><?php echo esc_html( $label ); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="description">선택한 상태에 따라 화면 테마 색상과 아이콘이 변경됩니다.</p>
                    </td>
                </tr>

                <!-- 메시지 설정 -->
                <tr><th colspan="2"><h2>2. 화면 메시지</h2><hr></th></tr>
                <tr valign="top">
                    <th scope="row">메인 타이틀</th>
                    <td>
                        <input type="text" name="suc_title" value="<?php echo esc_attr( get_option( 'suc_title', $default_title ) ); ?>" class="large-text" />
                    </td>
                </tr>
                <tr valign="top">
                    <th scope="row">본문 내용 (HTML 허용)</th>
                    <td>
                        <textarea name="suc_message" rows="5" class="large-text code"><?php echo esc_textarea( get_option( 'suc_message', $default_message ) ); ?></textarea>
                        <p class="description">HTML 태그 사용이 가능합니다. 줄바꿈은 <code>&lt;br&gt;</code>, 글자색 강조는 <code>&lt;span style="color:red;"&gt;텍스트&lt;/span&gt;</code> 등을 활용하세요.</p>
                    </td>
                </tr>

                <!-- 링크 설정 -->
                <tr><th colspan="2"><h2>3. 추가 링크 버튼</h2><hr></th></tr>
                <tr valign="top">
                    <th scope="row">버튼 텍스트 & URL</th>
                    <td>
                        <input type="text" name="suc_link_text" value="<?php echo esc_attr( get_option( 'suc_link_text' ) ); ?>" class="regular-text" placeholder="예: 고객센터 바로가기" />
                        <input type="url" name="suc_link_url" value="<?php echo esc_url( get_option( 'suc_link_url' ) ); ?>" class="regular-text" placeholder="https://..." />
                        <p class="description">두 칸 모두 입력해야 화면에 링크 버튼이 나타납니다.</p>
                    </td>
                </tr>

                <!-- 작업 상세 정보 -->
                <tr><th colspan="2"><h2>4. 작업 상세 안내 (선택사항)</h2><hr></th></tr>
                <tr valign="top">
                    <th scope="row">작업 부서</th>
                    <td><input type="text" name="suc_department" value="<?php echo esc_attr( get_option( 'suc_department' ) ); ?>" class="regular-text" placeholder="예: 시스템 운영팀" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">작업 기간</th>
                    <td><input type="text" name="suc_work_period" value="<?php echo esc_attr( get_option( 'suc_work_period' ) ); ?>" class="regular-text" placeholder="예: 2026.05.01 ~ 2026.05.03" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">작업 시간</th>
                    <td><input type="text" name="suc_work_time" value="<?php echo esc_attr( get_option( 'suc_work_time' ) ); ?>" class="regular-text" placeholder="예: 새벽 02:00 ~ 06:00" /></td>
                </tr>
                <tr valign="top">
                    <th scope="row">예상 시간</th>
                    <td><input type="text" name="suc_estimated_time" value="<?php echo esc_attr( get_option( 'suc_estimated_time' ) ); ?>" class="regular-text" placeholder="예: 약 4시간 소요 예정" /></td>
                </tr>

                <!-- 사업자 정보 -->
                <tr><th colspan="2"><h2>5. 사업자 정보 (푸터)</h2><hr></th></tr>
                <tr valign="top">
                    <th scope="row">하단 사업자 정보</th>
                    <td>
                        <textarea name="suc_business_info" rows="3" class="large-text code" placeholder="상호명, 대표자, 사업자등록번호, 주소 등 연락처 정보를 입력하세요."><?php echo esc_textarea( get_option( 'suc_business_info' ) ); ?></textarea>
                        <p class="description">화면 맨 아래에 작게 표시됩니다.</p>
                    </td>
                </tr>

                <!-- 배경 이미지 설정 -->
                <tr><th colspan="2"><h2>6. 배경 이미지 설정</h2><hr></th></tr>
                <tr valign="top">
                    <th scope="row">배경 이미지 (전경)</th>
                    <td>
                        <input type="hidden" name="suc_bg_image" id="suc_bg_image" value="<?php echo esc_url( get_option( 'suc_bg_image' ) ); ?>" />
                        
                        <div id="suc_bg_preview" style="margin-bottom: 10px; max-width: 400px; border-radius: 8px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                            <?php if ( get_option( 'suc_bg_image' ) ) : ?>
                                <img src="<?php echo esc_url( get_option( 'suc_bg_image' ) ); ?>" style="max-width: 100%; height: auto; display: block;" />
                            <?php endif; ?>
                        </div>
                        
                        <button type="button" class="button button-secondary" id="suc_upload_image_btn">
                            <?php echo get_option( 'suc_bg_image' ) ? '이미지 변경' : '이미지 선택 / 업로드'; ?>
                        </button>
                        <button type="button" class="button button-link-delete" id="suc_remove_image_btn" style="color: #a00; <?php echo get_option( 'suc_bg_image' ) ? '' : 'display:none;'; ?>">
                            이미지 삭제
                        </button>
                        
                        <p class="description" style="margin-top: 8px;">
                            모니터 해상도를 고려하여 <strong>1920x1080 픽셀 (FHD)</strong> 이상의 고화질 이미지를 권장합니다.<br>
                            배경 이미지를 등록하면 기존 패턴 배경 대신 등록한 이미지가 화면 전체에 적용됩니다.
                        </p>
                    </td>
                </tr>
            </table>
            
            <p class="submit">
                <?php submit_button( '모든 설정 저장', 'primary', 'submit', false ); ?>
            </p>
        </form>
    </div>

    <script>
    jQuery(document).ready(function($){
        var mediaUploader;
        $('#suc_upload_image_btn').click(function(e) {
            e.preventDefault();
            if (mediaUploader) {
                mediaUploader.open();
                return;
            }
            mediaUploader = wp.media.frames.file_frame = wp.media({
                title: '배경 이미지 선택',
                button: { text: '이 이미지를 배경으로 사용' },
                multiple: false
            });
            mediaUploader.on('select', function() {
                var attachment = mediaUploader.state().get('selection').first().toJSON();
                $('#suc_bg_image').val(attachment.url);
                $('#suc_bg_preview').html('<img src="' + attachment.url + '" style="max-width: 100%; height: auto; display: block;" />');
                $('#suc_remove_image_btn').show();
                $('#suc_upload_image_btn').text('이미지 변경');
            });
            mediaUploader.open();
        });
        $('#suc_remove_image_btn').click(function(e){
            e.preventDefault();
            $('#suc_bg_image').val('');
            $('#suc_bg_preview').html('');
            $(this).hide();
            $('#suc_upload_image_btn').text('이미지 선택 / 업로드');
        });
    });
    </script>
    <?php
}

/**
 * 4. 프론트엔드 제어 및 화면 출력
 */
add_action( 'template_redirect', 'suc_display_under_construction' );

function suc_display_under_construction() {
    if ( get_option( 'suc_enabled' ) != '1' ) return;
    if ( current_user_can( 'manage_options' ) || is_admin() || in_array( $GLOBALS['pagenow'], array( 'wp-login.php', 'wp-register.php' ) ) ) return;

    // 데이터 불러오기
    $status_type    = get_option( 'suc_status_type', 'renewal' );
    $title          = get_option( 'suc_title', '사이트 리뉴얼 중입니다' );
    $message        = get_option( 'suc_message', '현재 사이트를 단장하고 있습니다.' );
    $link_url       = get_option( 'suc_link_url' );
    $link_text      = get_option( 'suc_link_text' );
    $department     = get_option( 'suc_department' );
    $work_period    = get_option( 'suc_work_period' );
    $work_time      = get_option( 'suc_work_time' );
    $estimated_time = get_option( 'suc_estimated_time' );
    $business_info  = get_option( 'suc_business_info' );
    $bg_image       = get_option( 'suc_bg_image' );

    // SEO를 위한 HTTP 헤더 (영구 중지/종료는 410, 나머지는 503)
    if ( in_array( $status_type, array( 'permanent', 'terminated' ) ) ) {
        header('HTTP/1.1 410 Gone');
        header('Status: 410 Gone');
    } else {
        header('HTTP/1.1 503 Service Temporarily Unavailable');
        header('Status: 503 Service Temporarily Unavailable');
        header('Retry-After: 86400'); 
    }

    // 상태에 따른 테마 설정 (색상 및 아이콘)
    $theme = array();
    switch ( $status_type ) {
        case 'temporary':
            $theme['color'] = 'blue';
            $theme['label'] = '임시 조치';
            $theme['icon']  = '<path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />';
            break;
        case 'permanent':
            $theme['color'] = 'gray';
            $theme['label'] = '영구 중지';
            $theme['icon']  = '<path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />';
            break;
        case 'terminated':
            $theme['color'] = 'slate';
            $theme['label'] = '서비스 종료';
            $theme['icon']  = '<path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />';
            break;
        case 'emergency':
            $theme['color'] = 'red';
            $theme['label'] = '긴급 점검중';
            $theme['icon']  = '<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />';
            break;
        case 'renewal':
        default:
            $theme['color'] = 'indigo';
            $theme['label'] = '현재 리뉴얼 중';
            $theme['icon']  = '<path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />';
            break;
    }
    
    $color = $theme['color'];
    ?>
    <!DOCTYPE html>
    <html lang="ko">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo strip_tags( $title ); ?> - <?php echo $theme['label']; ?></title>
        <script src="https://cdn.tailwindcss.com"></script>
        <style>
            body { font-family: 'Pretendard', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
            .bg-pattern { background-image: radial-gradient(#e5e7eb 1px, transparent 1px); background-size: 20px 20px; }
            .msg-content p { margin-bottom: 1em; }
            .msg-content p:last-child { margin-bottom: 0; }
            <?php if ( $bg_image ) : ?>
            .bg-custom {
                background-image: url('<?php echo esc_url( $bg_image ); ?>');
                background-size: cover;
                background-position: center;
                background-attachment: fixed;
                background-repeat: no-repeat;
            }
            .overlay {
                position: absolute;
                top: 0; left: 0; width: 100%; height: 100%;
                background-color: rgba(0, 0, 0, 0.4);
                backdrop-filter: blur(4px);
                z-index: 0;
            }
            <?php endif; ?>
        </style>
    </head>
    <body class="<?php echo $bg_image ? 'bg-custom' : 'bg-gray-50 bg-pattern'; ?> flex flex-col items-center justify-center min-h-screen p-4 relative">
        
        <?php if ( $bg_image ) : ?>
            <!-- 배경 이미지용 어두운 오버레이 효과 -->
            <div class="overlay"></div>
        <?php endif; ?>

        <!-- 배경 이미지가 있을 경우 콘텐츠 카드의 투명도를 높여 뒷배경이 살짝 비치게 함 -->
        <div class="max-w-3xl w-full <?php echo $bg_image ? 'bg-white/95 backdrop-blur-md' : 'bg-white'; ?> rounded-3xl shadow-2xl overflow-hidden p-8 md:p-12 border border-gray-100 relative z-10">
            
            <!-- 상단 배지 -->
            <div class="absolute top-0 left-0 w-full h-2 bg-<?php echo $color; ?>-500"></div>

            <div class="flex flex-col items-center text-center mb-8">
                <!-- 상태별 아이콘 -->
                <div class="w-20 h-20 bg-<?php echo $color; ?>-50 text-<?php echo $color; ?>-500 rounded-full flex items-center justify-center mb-6 shadow-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <?php echo $theme['icon']; ?>
                    </svg>
                </div>
                
                <span class="px-3 py-1 bg-<?php echo $color; ?>-100 text-<?php echo $color; ?>-700 text-sm font-semibold rounded-full mb-4">
                    <?php echo $theme['label']; ?>
                </span>

                <!-- 타이틀 -->
                <h1 class="text-3xl md:text-4xl font-extrabold text-gray-800 tracking-tight">
                    <?php echo wp_kses_post( $title ); ?>
                </h1>
            </div>
            
            <!-- 본문 내용 -->
            <div class="text-gray-600 text-lg leading-relaxed mb-10 text-center msg-content">
                <?php echo wpautop( wp_kses_post( $message ) ); ?>
            </div>

            <!-- 작업 상세 정보 박스 (입력된 값이 하나라도 있을 때만 표시) -->
            <?php if ( $department || $work_period || $work_time || $estimated_time ) : ?>
            <div class="bg-gray-50 rounded-2xl p-6 mb-8 border border-gray-100">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
                    <?php if ( $department ) : ?>
                    <div class="flex flex-col">
                        <span class="text-gray-500 font-medium mb-1">작업 부서</span>
                        <span class="text-gray-800 font-semibold"><?php echo esc_html( $department ); ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if ( $work_period ) : ?>
                    <div class="flex flex-col">
                        <span class="text-gray-500 font-medium mb-1">작업 기간</span>
                        <span class="text-gray-800 font-semibold"><?php echo esc_html( $work_period ); ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if ( $work_time ) : ?>
                    <div class="flex flex-col">
                        <span class="text-gray-500 font-medium mb-1">작업 시간</span>
                        <span class="text-gray-800 font-semibold"><?php echo esc_html( $work_time ); ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if ( $estimated_time ) : ?>
                    <div class="flex flex-col">
                        <span class="text-gray-500 font-medium mb-1">예상 소요 시간</span>
                        <span class="text-gray-800 font-semibold"><?php echo esc_html( $estimated_time ); ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- 하단 버튼 영역 -->
            <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
                <?php if ( $link_url && $link_text ) : ?>
                <a href="<?php echo esc_url( $link_url ); ?>" class="w-full sm:w-auto inline-flex items-center justify-center px-8 py-3 border border-transparent text-base font-medium rounded-xl text-white bg-<?php echo $color; ?>-600 hover:bg-<?php echo $color; ?>-700 shadow-md transition-all duration-200">
                    <?php echo esc_html( $link_text ); ?>
                </a>
                <?php endif; ?>
                
                <a href="<?php echo esc_url( wp_login_url() ); ?>" class="w-full sm:w-auto inline-flex items-center justify-center px-8 py-3 border border-gray-200 text-base font-medium rounded-xl text-gray-600 bg-white hover:bg-gray-50 hover:border-gray-300 transition-all duration-200">
                    관리자 로그인
                </a>
            </div>
        </div>

        <!-- 사업자 정보 푸터 -->
        <?php if ( $business_info ) : ?>
        <div class="mt-8 text-center <?php echo $bg_image ? 'text-white/80 drop-shadow-md' : 'text-gray-400'; ?> text-sm max-w-2xl px-4 leading-relaxed relative z-10">
            <?php echo nl2br( esc_html( $business_info ) ); ?>
        </div>
        <?php endif; ?>
        
    </body>
    </html>
    <?php
    exit;
}
