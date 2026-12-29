<?php
/**
 * Module: SW - Top Banner Ad
 * Plugin URI: https://www.swn.kr
 * Description: 웹사이트 최상단에 여러 개의 광고 배너를 표시하는 플러그인 (개선판)
 * Version: 1.1.0
 * Author: The Suwan News Company
 * Text Domain: top-banner-ad
 */

if (!defined('ABSPATH')) {
    exit;
}

if (function_exists('sw_license_guard') && !sw_license_guard('SW - Top Banner Ad')) {
    return;
}

class SWN_Top_Banner_Ad {
    
    private $option_name = 'top_banner_ads';
    private $settings_name = 'top_banner_settings';
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'handle_admin_actions'));
        add_action('wp_head', array($this, 'add_banner_styles'), 1);
        add_action('wp_body_open', array($this, 'display_banners'), 1);
        add_action('wp_footer', array($this, 'add_banner_script'), 20);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        
        // 숏코드 등록
        add_shortcode('top_banner', array($this, 'banner_shortcode'));
    }
    
    public function add_admin_menu() {
        add_menu_page(
            '상단 배너 광고',
            '상단 배너',
            'manage_options',
            'top-banner-ad',
            array($this, 'admin_page'),
            'dashicons-megaphone',
            30
        );
        
        add_submenu_page(
            'top-banner-ad',
            '배너 관리',
            '배너 관리',
            'manage_options',
            'top-banner-ad',
            array($this, 'admin_page')
        );
        
        add_submenu_page(
            'top-banner-ad',
            '설정',
            '설정',
            'manage_options',
            'top-banner-settings',
            array($this, 'settings_page')
        );
    }
    
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'top-banner') === false) {
            return;
        }
        ?>
        <style>
            .banner-list { margin-top: 20px; }
            .banner-item { background: #fff; border: 1px solid #ccd0d4; padding: 20px; margin-bottom: 15px; border-radius: 4px; position: relative; }
            .banner-item h3 { margin-top: 0; padding-right: 100px; }
            .banner-actions { position: absolute; top: 20px; right: 20px; }
            .banner-actions a { margin-left: 10px; }
            .banner-preview { padding: 15px; text-align: center; margin-top: 10px; border-radius: 3px; position: relative; }
            .banner-info { display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px; margin-top: 15px; }
            .banner-info-item { font-size: 13px; }
            .banner-info-item strong { display: block; margin-bottom: 5px; }
            .status-badge { display: inline-block; padding: 3px 8px; border-radius: 3px; font-size: 12px; font-weight: 600; }
            .status-active { background: #00a32a; color: #fff; }
            .status-inactive { background: #dba617; color: #fff; }
            .status-scheduled { background: #2271b1; color: #fff; }
            .status-expired { background: #d63638; color: #fff; }
            .add-new-banner { margin: 20px 0; }
            .banner-form { background: #fff; border: 1px solid #ccd0d4; padding: 20px; border-radius: 4px; margin-top: 20px; }
            .form-row { margin-bottom: 20px; }
            .form-row label { display: block; font-weight: 600; margin-bottom: 8px; }
            .form-row input[type="text"], .form-row input[type="url"], .form-row input[type="number"], .form-row input[type="datetime-local"], .form-row textarea { width: 100%; max-width: 500px; }
            .form-row textarea { height: 100px; }
            .form-row-inline { display: flex; gap: 20px; align-items: center; }
            .color-picker-group { display: flex; gap: 30px; flex-wrap: wrap; }
            .color-picker-item { display: flex; align-items: center; gap: 10px; }
            .font-settings-group { display: flex; gap: 30px; align-items: flex-end; }
            .font-settings-item { display: flex; flex-direction: column; gap: 5px; }
            .font-settings-item label { font-size: 13px; font-weight: 500; }
            .font-settings-item input[type="number"], .font-settings-item select { width: 120px; }
            .no-banners { text-align: center; padding: 40px; background: #f0f0f1; border-radius: 4px; }
            .settings-section { background: #fff; border: 1px solid #ccd0d4; padding: 20px; margin-bottom: 20px; border-radius: 4px; }
            .settings-section h2 { margin-top: 0; padding-bottom: 10px; border-bottom: 1px solid #e0e0e0; }
            .code-box { background: #f5f5f5; border: 1px solid #ddd; padding: 15px; border-radius: 4px; font-family: monospace; margin: 10px 0; }
            .info-box { background: #e7f3ff; border-left: 4px solid #2271b1; padding: 12px 15px; margin: 15px 0; }
            .warning-box { background: #fff8e5; border-left: 4px solid #dba617; padding: 12px 15px; margin: 15px 0; }
        </style>
        <?php
    }
    
    public function handle_admin_actions() {
        if (!current_user_can('manage_options')) return;
        
        if (isset($_POST['add_banner']) && check_admin_referer('add_banner_action', 'banner_nonce')) {
            $this->add_banner($_POST);
            wp_redirect(admin_url('admin.php?page=top-banner-ad&message=added'));
            exit;
        }
        
        if (isset($_POST['update_banner']) && check_admin_referer('update_banner_action', 'banner_nonce')) {
            $this->update_banner($_POST);
            wp_redirect(admin_url('admin.php?page=top-banner-ad&message=updated'));
            exit;
        }
        
        if (isset($_GET['action']) && $_GET['action'] === 'delete' && isset($_GET['id']) && check_admin_referer('delete_banner_' . $_GET['id'])) {
            $this->delete_banner($_GET['id']);
            wp_redirect(admin_url('admin.php?page=top-banner-ad&message=deleted'));
            exit;
        }
        
        if (isset($_GET['action']) && $_GET['action'] === 'toggle' && isset($_GET['id']) && check_admin_referer('toggle_banner_' . $_GET['id'])) {
            $this->toggle_banner($_GET['id']);
            wp_redirect(admin_url('admin.php?page=top-banner-ad&message=toggled'));
            exit;
        }
        
        if (isset($_POST['save_settings']) && check_admin_referer('save_settings_action', 'settings_nonce')) {
            $this->save_settings($_POST);
            wp_redirect(admin_url('admin.php?page=top-banner-settings&message=saved'));
            exit;
        }
    }
    
    private function add_banner($data) {
        $banners = get_option($this->option_name, array());
        $new_banner = array(
            'id' => uniqid('banner_'),
            'enabled' => isset($data['enabled']) ? 1 : 0,
            'text' => sanitize_text_field($data['text']),
            'url' => esc_url_raw($data['url']),
            'text_color' => sanitize_hex_color($data['text_color']),
            'bg_color' => sanitize_hex_color($data['bg_color']),
            'font_size' => intval($data['font_size']),
            'font_weight' => sanitize_text_field($data['font_weight']),
            'start_date' => sanitize_text_field($data['start_date']),
            'end_date' => sanitize_text_field($data['end_date']),
            'hide_duration' => intval($data['hide_duration']),
            'created_at' => current_time('mysql')
        );
        $banners[] = $new_banner;
        update_option($this->option_name, $banners);
    }
    
    private function update_banner($data) {
        $banners = get_option($this->option_name, array());
        $banner_id = sanitize_text_field($data['banner_id']);
        foreach ($banners as &$banner) {
            if ($banner['id'] === $banner_id) {
                $banner['enabled'] = isset($data['enabled']) ? 1 : 0;
                $banner['text'] = sanitize_text_field($data['text']);
                $banner['url'] = esc_url_raw($data['url']);
                $banner['text_color'] = sanitize_hex_color($data['text_color']);
                $banner['bg_color'] = sanitize_hex_color($data['bg_color']);
                $banner['font_size'] = intval($data['font_size']);
                $banner['font_weight'] = sanitize_text_field($data['font_weight']);
                $banner['start_date'] = sanitize_text_field($data['start_date']);
                $banner['end_date'] = sanitize_text_field($data['end_date']);
                $banner['hide_duration'] = intval($data['hide_duration']);
                break;
            }
        }
        update_option($this->option_name, $banners);
    }
    
    private function delete_banner($id) {
        $banners = get_option($this->option_name, array());
        $banners = array_filter($banners, function($banner) use ($id) { return $banner['id'] !== $id; });
        update_option($this->option_name, array_values($banners));
    }
    
    private function toggle_banner($id) {
        $banners = get_option($this->option_name, array());
        foreach ($banners as &$banner) {
            if ($banner['id'] === $id) {
                $banner['enabled'] = $banner['enabled'] ? 0 : 1;
                break;
            }
        }
        update_option($this->option_name, $banners);
    }
    
    private function save_settings($data) {
        $settings = array(
            'auto_display' => isset($data['auto_display']) ? 1 : 0,
            'exclude_pages' => sanitize_textarea_field($data['exclude_pages']),
            'exclude_posts' => isset($data['exclude_posts']) ? 1 : 0,
            'exclude_home' => isset($data['exclude_home']) ? 1 : 0,
            'exclude_archive' => isset($data['exclude_archive']) ? 1 : 0,
        );
        update_option($this->settings_name, $settings);
    }
    
    private function get_settings() {
        return get_option($this->settings_name, array(
            'auto_display' => 1, 'exclude_pages' => '', 'exclude_posts' => 0, 'exclude_home' => 0, 'exclude_archive' => 0,
        ));
    }
    
    private function should_display_banner() {
        $settings = $this->get_settings();
        if (!$settings['auto_display']) return false;
        if ($settings['exclude_home'] && is_front_page()) return false;
        if ($settings['exclude_posts'] && is_single()) return false;
        if ($settings['exclude_archive'] && is_archive()) return false;
        if (!empty($settings['exclude_pages']) && is_page()) {
            $exclude_ids = array_map('trim', explode(',', $settings['exclude_pages']));
            if (in_array(get_the_ID(), $exclude_ids)) return false;
        }
        return true;
    }
    
    private function get_banner_status($banner) {
        if (!$banner['enabled']) return array('status' => 'inactive', 'label' => '비활성');
        $now = current_time('timestamp');
        if (!empty($banner['start_date']) && $now < strtotime($banner['start_date'])) return array('status' => 'scheduled', 'label' => '예약됨');
        if (!empty($banner['end_date']) && $now > strtotime($banner['end_date'])) return array('status' => 'expired', 'label' => '만료됨');
        return array('status' => 'active', 'label' => '활성');
    }
    
    public function settings_page() {
        $settings = $this->get_settings();
        ?>
        <div class="wrap">
            <h1>배너 표시 설정</h1>
            
            <?php if (isset($_GET['message']) && $_GET['message'] === 'saved'): ?>
                <div class="notice notice-success is-dismissible">
                    <p>설정이 저장되었습니다.</p>
                </div>
            <?php endif; ?>
            
            <div class="settings-section">
                <h2><?php echo sw_svg( 'wrench' ); ?> 자동 표시 설정</h2>
                <form method="post" action="">
                    <?php wp_nonce_field('save_settings_action', 'settings_nonce'); ?>
                    <table class="form-table">
                        <tr>
                            <th scope="row">자동 표시</th>
                            <td>
                                <label>
                                    <input type="checkbox" name="auto_display" value="1" <?php checked($settings['auto_display'], 1); ?>>
                                    배너를 자동으로 표시 (wp_body_open 훅 사용)
                                </label>
                                <p class="description">체크 해제 시 숏코드나 테마 파일에서 수동으로 배너를 삽입해야 합니다.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">제외할 페이지</th>
                            <td>
                                <textarea name="exclude_pages" rows="3" class="large-text"><?php echo esc_textarea($settings['exclude_pages']); ?></textarea>
                                <p class="description">배너를 표시하지 않을 페이지 ID를 쉼표로 구분하여 입력 (예: 12, 34, 56)</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">페이지 타입 제외</th>
                            <td>
                                <label style="display: block; margin-bottom: 8px;">
                                    <input type="checkbox" name="exclude_home" value="1" <?php checked($settings['exclude_home'], 1); ?>>
                                    홈페이지에서 배너 숨기기
                                </label>
                                <label style="display: block; margin-bottom: 8px;">
                                    <input type="checkbox" name="exclude_posts" value="1" <?php checked($settings['exclude_posts'], 1); ?>>
                                    포스트(글)에서 배너 숨기기
                                </label>
                                <label style="display: block;">
                                    <input type="checkbox" name="exclude_archive" value="1" <?php checked($settings['exclude_archive'], 1); ?>>
                                    아카이브 페이지에서 배너 숨기기
                                </label>
                            </td>
                        </tr>
                    </table>
                    <p class="submit">
                        <button type="submit" name="save_settings" class="button button-primary">설정 저장</button>
                    </p>
                </form>
            </div>
            
            <div class="settings-section">
                <h2><?php echo sw_svg( 'edit' ); ?> 숏코드 사용법</h2>
                <div class="info-box">
                    <strong><?php echo sw_svg( 'lightbulb' ); ?> 숏코드가 필요한 경우:</strong>
                    <ul style="margin: 10px 0 0 20px;">
                        <li>일부 유료 테마에서 wp_body_open 훅이 작동하지 않는 경우</li>
                        <li>배너 위치를 원하는 곳에 정확히 지정하고 싶은 경우</li>
                        <li>페이지 빌더(Elementor, WPBakery 등)를 사용하는 경우</li>
                    </ul>
                </div>
                <h3>방법 1: 페이지/포스트 편집기에서 사용</h3>
                <p>페이지나 포스트 내용에 다음 숏코드를 붙여넣으세요:</p>
                <div class="code-box">[top_banner]</div>
                
                <h3>방법 2: 위젯에서 사용</h3>
                <p>외모 → 위젯에서 "텍스트" 위젯을 추가하고 위 숏코드를 입력하세요.</p>
                
                <h3>방법 3: 테마 파일에서 사용</h3>
                <p>테마의 header.php 파일에 다음 코드를 추가하세요:</p>
                <div class="code-box">&lt;?php echo do_shortcode('[top_banner]'); ?&gt;</div>
                <p class="description">일반적으로 &lt;body&gt; 태그 바로 다음에 추가하는 것이 좋습니다.</p>
                
                <div class="warning-box">
                    <strong><?php echo sw_svg( 'alert' ); ?> 주의사항:</strong><br>
                    자동 표시가 활성화된 상태에서 숏코드를 사용하면 배너가 중복으로 표시될 수 있습니다.<br>
                    숏코드를 사용할 경우 위의 "자동 표시" 옵션을 해제하세요.
                </div>
            </div>
            
            <div class="settings-section">
                <h2><?php echo sw_svg( 'shield' ); ?> 광고 차단 프로그램 문제 해결</h2>
                <div class="info-box">
                    <strong><?php echo sw_svg( 'lightbulb' ); ?> 배너가 보이지 않는다면?</strong>
                    <p>이 플러그인은 AdBlock, uBlock Origin 등의 광고 차단 프로그램을 우회하도록 설계되었습니다.</p>
                    <p>클래스명에서 'ad', 'banner' 단어를 제거하여 차단을 방지합니다.</p>
                </div>
            </div>
            
            <div class="settings-section">
                <h2><?php echo sw_svg( 'search' ); ?> 페이지 ID 찾는 방법</h2>
                <ol style="margin-left: 20px;">
                    <li>워드프레스 관리자 → 페이지 메뉴로 이동</li>
                    <li>해당 페이지 위에 마우스를 올리면 브라우저 하단에 URL이 표시됩니다</li>
                    <li>URL에서 "post=" 다음에 나오는 숫자가 페이지 ID입니다</li>
                    <li>예: ...post.php?post=<strong>123</strong>&action=edit → ID는 123</li>
                </ol>
            </div>
        </div>
        <?php
    }
    
    public function admin_page() {
        $banners = get_option($this->option_name, array());
        $edit_banner = null;
        
        if (isset($_GET['edit']) && isset($_GET['id'])) {
            foreach ($banners as $banner) {
                if ($banner['id'] === $_GET['id']) {
                    $edit_banner = $banner;
                    break;
                }
            }
        }
        ?>
        <div class="wrap">
            <h1>상단 배너 광고 관리</h1>
            
            <?php if (isset($_GET['message'])): ?>
                <div class="notice notice-success is-dismissible">
                    <p>
                        <?php
                        switch ($_GET['message']) {
                            case 'added': echo '배너가 추가되었습니다.'; break;
                            case 'updated': echo '배너가 수정되었습니다.'; break;
                            case 'deleted': echo '배너가 삭제되었습니다.'; break;
                            case 'toggled': echo '배너 상태가 변경되었습니다.'; break;
                        }
                        ?>
                    </p>
                </div>
            <?php endif; ?>
            
            <?php if ($edit_banner): ?>
                <div class="banner-form">
                    <h2>배너 수정</h2>
                    <?php $this->render_banner_form($edit_banner); ?>
                </div>
            <?php else: ?>
                <a href="#add-new" class="button button-primary add-new-banner">새 배너 추가</a>
            <?php endif; ?>
            
            <div class="banner-list">
                <h2>등록된 배너 목록 (<?php echo count($banners); ?>개)</h2>
                
                <?php if (empty($banners)): ?>
                    <div class="no-banners">
                        <p>등록된 배너가 없습니다. 새 배너를 추가해주세요.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($banners as $banner): ?>
                        <?php $status = $this->get_banner_status($banner); ?>
                        <div class="banner-item">
                            <h3>
                                <?php echo esc_html($banner['text']); ?>
                                <span class="status-badge status-<?php echo $status['status']; ?>">
                                    <?php echo $status['label']; ?>
                                </span>
                            </h3>
                            
                            <div class="banner-actions">
                                <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=top-banner-ad&action=toggle&id=' . $banner['id']), 'toggle_banner_' . $banner['id']); ?>" class="button">
                                    <?php echo $banner['enabled'] ? '비활성화' : '활성화'; ?>
                                </a>
                                <a href="<?php echo admin_url('admin.php?page=top-banner-ad&edit=1&id=' . $banner['id']); ?>" class="button">수정</a>
                                <a href="<?php echo wp_nonce_url(admin_url('admin.php?page=top-banner-ad&action=delete&id=' . $banner['id']), 'delete_banner_' . $banner['id']); ?>" class="button" onclick="return confirm('정말 삭제하시겠습니까?');">삭제</a>
                            </div>
                            
                            <div class="banner-preview" style="background-color: <?php echo esc_attr($banner['bg_color']); ?>; color: <?php echo esc_attr($banner['text_color']); ?>; font-size: <?php echo esc_attr($banner['font_size']); ?>px; font-weight: <?php echo esc_attr($banner['font_weight']); ?>;">
                                <?php echo esc_html($banner['text']); ?>
                            </div>
                            
                            <div class="banner-info">
                                <div class="banner-info-item">
                                    <strong>링크 URL</strong>
                                    <?php echo $banner['url'] ? esc_html($banner['url']) : '없음'; ?>
                                </div>
                                <div class="banner-info-item">
                                    <strong>닫기 후 재표시</strong>
                                    <?php echo esc_html($banner['hide_duration']); ?>시간
                                </div>
                                <div class="banner-info-item">
                                    <strong>폰트 설정</strong>
                                    크기: <?php echo esc_html($banner['font_size']); ?>px / 굵기: <?php echo esc_html($banner['font_weight']); ?>
                                </div>
                                <div class="banner-info-item">
                                    <strong>노출 시작일</strong>
                                    <?php echo $banner['start_date'] ? esc_html($banner['start_date']) : '즉시'; ?>
                                </div>
                                <div class="banner-info-item">
                                    <strong>노출 종료일</strong>
                                    <?php echo $banner['end_date'] ? esc_html($banner['end_date']) : '무제한'; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <?php if (!$edit_banner): ?>
                <div class="banner-form" id="add-new">
                    <h2>새 배너 추가</h2>
                    <?php $this->render_banner_form(); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
    
    private function render_banner_form($banner = null) {
        $is_edit = $banner !== null;
        $default = array(
            'id' => '', 'enabled' => 1, 'text' => '', 'url' => '', 'text_color' => '#ffffff',
            'bg_color' => '#ff6b4a', 'font_size' => 14, 'font_weight' => '500',
            'start_date' => '', 'end_date' => '', 'hide_duration' => 24
        );
        $data = $is_edit ? $banner : $default;
        
        if (!isset($data['font_size'])) $data['font_size'] = 14;
        if (!isset($data['font_weight'])) $data['font_weight'] = '500';
        ?>
        <form method="post" action="">
            <?php wp_nonce_field($is_edit ? 'update_banner_action' : 'add_banner_action', 'banner_nonce'); ?>
            <?php if ($is_edit): ?>
                <input type="hidden" name="banner_id" value="<?php echo esc_attr($data['id']); ?>">
            <?php endif; ?>
            
            <div class="form-row">
                <label>
                    <input type="checkbox" name="enabled" value="1" <?php checked($data['enabled'], 1); ?>>
                    배너 활성화
                </label>
            </div>
            
            <div class="form-row">
                <label>배너 텍스트 *</label>
                <input type="text" name="text" value="<?php echo esc_attr($data['text']); ?>" required>
            </div>
            
            <div class="form-row">
                <label>링크 URL</label>
                <input type="url" name="url" value="<?php echo esc_attr($data['url']); ?>" placeholder="https://example.com">
                <p class="description">클릭 시 이동할 URL (선택사항)</p>
            </div>
            
            <div class="form-row">
                <label>색상 설정</label>
                <div class="color-picker-group">
                    <div class="color-picker-item">
                        <label>텍스트 색상</label>
                        <input type="color" name="text_color" value="<?php echo esc_attr($data['text_color']); ?>">
                    </div>
                    <div class="color-picker-item">
                        <label>배경 색상</label>
                        <input type="color" name="bg_color" value="<?php echo esc_attr($data['bg_color']); ?>">
                    </div>
                </div>
            </div>
            
            <div class="form-row">
                <label>폰트 설정</label>
                <div class="font-settings-group">
                    <div class="font-settings-item">
                        <label>텍스트 크기</label>
                        <input type="number" name="font_size" value="<?php echo esc_attr($data['font_size']); ?>" min="10" max="30" step="1">
                        <span style="font-size: 12px; color: #666;">픽셀(px)</span>
                    </div>
                    <div class="font-settings-item">
                        <label>텍스트 굵기</label>
                        <select name="font_weight">
                            <option value="300" <?php selected($data['font_weight'], '300'); ?>>가늘게 (300)</option>
                            <option value="400" <?php selected($data['font_weight'], '400'); ?>>보통 (400)</option>
                            <option value="500" <?php selected($data['font_weight'], '500'); ?>>중간 (500)</option>
                            <option value="600" <?php selected($data['font_weight'], '600'); ?>>세미볼드 (600)</option>
                            <option value="700" <?php selected($data['font_weight'], '700'); ?>>볼드 (700)</option>
                            <option value="800" <?php selected($data['font_weight'], '800'); ?>>엑스트라볼드 (800)</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <div class="form-row">
                <label>노출 기간</label>
                <div class="form-row-inline">
                    <div>
                        <label>시작일</label>
                        <input type="datetime-local" name="start_date" value="<?php echo esc_attr($data['start_date']); ?>">
                    </div>
                    <div>
                        <label>종료일</label>
                        <input type="datetime-local" name="end_date" value="<?php echo esc_attr($data['end_date']); ?>">
                    </div>
                </div>
                <p class="description">비워두면 즉시 시작 / 무제한 노출됩니다.</p>
            </div>
            
            <div class="form-row">
                <label>닫기 후 재표시 시간</label>
                <input type="number" name="hide_duration" value="<?php echo esc_attr($data['hide_duration']); ?>" min="1" max="168" style="width: 100px;">
                <span>시간</span>
                <p class="description">사용자가 배너를 닫은 후 다시 표시되기까지의 시간</p>
            </div>
            
            <p>
                <button type="submit" name="<?php echo $is_edit ? 'update_banner' : 'add_banner'; ?>" class="button button-primary">
                    <?php echo $is_edit ? '배너 수정' : '배너 추가'; ?>
                </button>
                <?php if ($is_edit): ?>
                    <a href="<?php echo admin_url('admin.php?page=top-banner-ad'); ?>" class="button">취소</a>
                <?php endif; ?>
            </p>
        </form>
        <?php
    }
    
    public function banner_shortcode($atts) {
        ob_start();
        $this->render_banners_html();
        return ob_get_clean();
    }
    
    private function render_banners_html() {
        $banners = get_option($this->option_name, array());
        $now = current_time('timestamp');
        $output = '';
        
        foreach ($banners as $banner) {
            if (empty($banner['enabled'])) continue;
            if (isset($_COOKIE['notice_hidden_' . $banner['id']])) continue;
            if (!empty($banner['start_date']) && $now < strtotime($banner['start_date'])) continue;
            if (!empty($banner['end_date']) && $now > strtotime($banner['end_date'])) continue;
            
            $font_size = isset($banner['font_size']) ? $banner['font_size'] : 14;
            $font_weight = isset($banner['font_weight']) ? $banner['font_weight'] : '500';
            $url = esc_url($banner['url']);
            $text = esc_html($banner['text']);
            $bg_color = esc_attr($banner['bg_color']);
            $text_color = esc_attr($banner['text_color']);
            $banner_id = esc_attr($banner['id']);
            $hide_duration = esc_attr($banner['hide_duration']);
            
            $content = $url ? "<a href='{$url}' class='notice-content' style='color:inherit; text-decoration:none;'>{$text}</a>" : "<span class='notice-content'>{$text}</span>";
            
            $output .= "
            <div class='notice-item' id='ntc-{$banner_id}' 
                 style='background-color:{$bg_color}; color:{$text_color}; font-size:{$font_size}px; font-weight:{$font_weight};'>
                {$content}
                <button class='notice-close' data-id='{$banner_id}' data-duration='{$hide_duration}' aria-label='닫기'>" . sw_svg('close') . "</button>
            </div>";
        }
        
        if ($output) {
            echo '<div id="site-notice-bar" class="site-notice-bar">' . $output . '</div>';
        }
    }
    
    public function display_banners() {
        if (!$this->should_display_banner()) return;
        $this->render_banners_html();
    }
    
    public function add_banner_styles() {
        $banners = get_option($this->option_name, array());
        $has_active = false;
        foreach ($banners as $banner) {
            if ($banner['enabled']) { $has_active = true; break; }
        }
        if (!$has_active) return;
        ?>
        <style>
            .site-notice-bar {
                position: absolute !important;
                top: 0 !important;
                left: 0 !important;
                width: 100% !important;
                z-index: 99999 !important;
                margin: 0 !important;
                padding: 0 !important;
                display: block !important;
            }

            body.admin-bar .site-notice-bar {
                top: 32px !important;
            }

            @media screen and (max-width: 782px) {
                body.admin-bar .site-notice-bar { top: 46px !important; }
            }

            /* 닫기 버튼(X) 위치 문제를 해결하는 핵심 코드 */
            .notice-item {
                position: relative !important; 
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
                min-height: 50px !important;
                width: 100% !important;
                padding: 12px 50px !important;
                box-sizing: border-box !important;
                border-bottom: 1px solid rgba(0,0,0,0.1);
            }

            .notice-close {
                position: absolute !important;
                right: 15px !important;
                top: 50% !important;
                transform: translateY(-50%) !important;
                background: none !important;
                border: none !important;
                cursor: pointer !important;
                color: inherit !important;
                font-size: 20px !important;
                opacity: 0.7;
                transition: opacity 0.2s;
            }
            .notice-close:hover { opacity: 1; }
        </style>
        <?php
    }
    
    public function add_banner_script() {
        $banners = get_option($this->option_name, array());
        $has_active = false;
        foreach ($banners as $banner) {
            if ($banner['enabled']) { $has_active = true; break; }
        }
        if (!$has_active) return;
        ?>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            const bar = document.getElementById('site-notice-bar');
            if (!bar) return;

            // 본문을 배너 높이만큼 밀어내는 함수
            function adjustBodyPadding() {
                if (bar.style.display !== 'none') {
                    const barHeight = bar.offsetHeight;
                    document.body.style.paddingTop = barHeight + 'px';
                } else {
                    document.body.style.paddingTop = '0px';
                }
            }

            adjustBodyPadding();
            window.addEventListener('resize', adjustBodyPadding);
            
            bar.addEventListener('click', function(e) {
                const btn = e.target.closest('.notice-close');
                if (!btn) return;
                
                e.preventDefault();
                e.stopPropagation();
                
                const id = btn.getAttribute('data-id');
                const duration = parseInt(btn.getAttribute('data-duration')) || 24;
                const item = document.getElementById('ntc-' + id);
                
                if (item) {
                    item.style.setProperty('display', 'none', 'important');
                    
                    const date = new Date();
                    date.setTime(date.getTime() + (duration * 60 * 60 * 1000));
                    document.cookie = 'notice_hidden_' + id + '=1; expires=' + date.toUTCString() + '; path=/';
                }
                
                const remaining = Array.from(bar.querySelectorAll('.notice-item')).filter(function(el) {
                    return el.style.display !== 'none';
                });
                
                if (remaining.length === 0) {
                    bar.style.setProperty('display', 'none', 'important');
                }

                adjustBodyPadding();
            });
        });
        </script>
        <?php
    }
}

new SWN_Top_Banner_Ad();

add_action('after_switch_theme', function() {
    if (!get_option('top_banner_ads')) add_option('top_banner_ads', array());
    if (!get_option('top_banner_settings')) {
        add_option('top_banner_settings', array(
            'auto_display' => 1, 'exclude_pages' => '', 'exclude_posts' => 0, 'exclude_home' => 0, 'exclude_archive' => 0,
        ));
    }
});