<?php
/**
 * Module: SW - Pixabay Background Changer
 * Plugin URI: https://example.com
 * Description: 사용자가 Pixabay · Unsplash · Pexels · Openverse 에서 배경 이미지를 검색하고 변경할 수 있는 플러그인
 * Version: 2.1.0
 * Author: The Suwan News Company
 * License: GPL2
 */

if (!defined('ABSPATH')) {
    exit;
}

if (function_exists('sw_license_guard') && !sw_license_guard('SW - Pixabay Background Changer')) {
    return;
}

class Pixabay_Background_Changer {

    private $option_name     = 'pbc_background_settings';
    private $user_meta_key   = 'pbc_user_background';
    private $user_credit_key = 'pbc_user_background_credit';
    private $user_agent      = 'SW-Background-Changer/2.1 (WordPress plugin)';
    private $cache_ttl       = 21600; // 같은 검색어 결과 6시간 캐시 (API 호출 한도 절약 + 속도)
    private $warm_ttl        = 86400; // 랜덤 키워드는 하루 동안 캐시
    private $per_source      = 20;

    /** 패널의 '랜덤 새로고침' 키워드 — 크론이 미리 캐시해 둬서 즉시 표시됨 */
    private $random_queries  = array('nature', 'landscape', 'sky', 'forest', 'ocean', 'mountain', 'city', 'abstract', 'flower', 'sunset');

    /**
     * 이미지 소스 정의
     * key_field: 설정 배열에서 API 키를 저장하는 필드 (null 이면 키 불필요)
     */
    private function sources() {
        return array(
            'pixabay'   => array('label' => 'Pixabay',   'key_field' => 'api_key',      'signup' => 'https://pixabay.com/api/docs/'),
            'unsplash'  => array('label' => 'Unsplash',  'key_field' => 'unsplash_key', 'signup' => 'https://unsplash.com/oauth/applications'),
            'pexels'    => array('label' => 'Pexels',    'key_field' => 'pexels_key',   'signup' => 'https://www.pexels.com/api/'),
            'openverse' => array('label' => 'Openverse', 'key_field' => null,           'signup' => 'https://openverse.org/'),
        );
    }

    public function __construct() {
        // 관리자
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));

        // 관리자 AJAX (manage_options 전용)
        add_action('wp_ajax_pbc_search_images', array($this, 'search_images'));
        add_action('wp_ajax_pbc_save_background', array($this, 'save_background'));

        // 프론트엔드 - 로그인 사용자 전용
        add_action('wp_head', array($this, 'apply_user_background'));
        add_action('wp_footer', array($this, 'render_front_panel'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_front_scripts'));
        add_filter('body_class', array($this, 'add_body_class'));

        // 프론트엔드 AJAX (로그인 사용자 전용)
        add_action('wp_ajax_pbc_front_search', array($this, 'front_search_images'));
        add_action('wp_ajax_pbc_front_save',   array($this, 'front_save_background'));
        add_action('wp_ajax_pbc_front_remove', array($this, 'front_remove_background'));

        // 랜덤 키워드 캐시 미리 채우기 (Openverse 는 첫 검색에 10초 이상 걸림)
        add_action('pbc_warm_cache', array($this, 'warm_cache'));
        add_action('init', function () {
            if (!wp_next_scheduled('pbc_warm_cache')) {
                wp_schedule_event(time() + 60, 'hourly', 'pbc_warm_cache');
            }
        });
        // 설정 저장 직후에도 한 번 채우기
        add_action('update_option_' . $this->option_name, function () {
            if (!wp_next_scheduled('pbc_warm_cache_once')) {
                wp_schedule_single_event(time() + 5, 'pbc_warm_cache_once');
            }
        });
        add_action('pbc_warm_cache_once', array($this, 'warm_cache'));
    }

    /* ===================== 소스 설정 ===================== */

    private function get_settings() {
        $s = get_option($this->option_name, array());
        return is_array($s) ? $s : array();
    }

    /** 소스 사용 여부 (설정이 한 번도 저장되지 않았으면 기본 사용) */
    private function source_enabled($id, $settings) {
        if (!isset($settings['enabled_sources']) || !is_array($settings['enabled_sources'])) {
            return true;
        }
        return in_array($id, $settings['enabled_sources'], true);
    }

    /** 사용 설정 + 키가 준비된 소스 목록 [id => label] */
    private function get_active_sources($settings = null) {
        if ($settings === null) {
            $settings = $this->get_settings();
        }
        $active = array();
        foreach ($this->sources() as $id => $src) {
            if (!$this->source_enabled($id, $settings)) {
                continue;
            }
            if ($src['key_field'] && empty($settings[$src['key_field']])) {
                continue;
            }
            $active[$id] = $src['label'];
        }
        return $active;
    }

    /* ===================== 관리자 ===================== */

    public function add_admin_menu() {
        add_menu_page(
            '배경 이미지 설정',
            '배경 이미지',
            'manage_options',
            'pixabay-background-changer',
            array($this, 'admin_page'),
            'dashicons-format-image',
            100
        );
    }

    public function register_settings() {
        register_setting('pbc_settings', $this->option_name);
    }

    public function enqueue_admin_scripts($hook) {
        if ($hook !== 'toplevel_page_pixabay-background-changer') {
            return;
        }
        $dir = __DIR__ . '/';
        wp_enqueue_style('pbc-admin-style', get_template_directory_uri() . '/inc/modules/pixabay-background/admin-style.css', array(), filemtime($dir . 'admin-style.css'));
        wp_enqueue_script('pbc-admin-script', get_template_directory_uri() . '/inc/modules/pixabay-background/admin-script.js', array('jquery'), filemtime($dir . 'admin-script.js'), true);
        wp_localize_script('pbc-admin-script', 'pbcAjax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('pbc_nonce'),
        ));
    }

    public function admin_page() {
        $settings = $this->get_settings();
        $active   = $this->get_active_sources($settings);
        $credit   = isset($settings['background_credit']) ? $settings['background_credit'] : array();
        ?>
        <div class="wrap pbc-admin-wrap">
            <h1>배경 이미지 설정</h1>
            <div class="pbc-container">

                <div class="pbc-section">
                    <h2>이미지 소스</h2>
                    <p>검색에 사용할 소스를 고르고 필요한 API 키를 입력하세요. 키가 비어 있는 소스는 검색에서 빠집니다.
                       검색 결과는 소스별로 30분간 캐시됩니다.</p>
                    <table class="form-table pbc-source-table" role="presentation">
                        <tbody>
                        <?php foreach ($this->sources() as $id => $src): ?>
                            <tr>
                                <th scope="row">
                                    <label>
                                        <input type="checkbox" class="pbc-source-enabled" value="<?php echo esc_attr($id); ?>"
                                            <?php checked($this->source_enabled($id, $settings)); ?>>
                                        <?php echo esc_html($src['label']); ?>
                                    </label>
                                </th>
                                <td>
                                    <?php if ($src['key_field']): ?>
                                        <input type="text" class="regular-text pbc-source-key" autocomplete="off"
                                               data-field="<?php echo esc_attr($src['key_field']); ?>"
                                               value="<?php echo esc_attr(isset($settings[$src['key_field']]) ? $settings[$src['key_field']] : ''); ?>"
                                               placeholder="<?php echo esc_attr($src['label']); ?> API 키">
                                        <a href="<?php echo esc_url($src['signup']); ?>" target="_blank" rel="noopener">키 받기</a>
                                        <?php if ($id === 'unsplash'): ?>
                                            <p class="description">Unsplash 앱의 <strong>Access Key</strong>를 입력하세요. 승인 전(Demo) 키는 시간당 50회로 제한됩니다.</p>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="description">API 키 없이 사용합니다. 상업적 이용·변형이 허용된 CC 라이선스 이미지만 검색하며, 출처 표시가 필요할 수 있어 배경 적용 시 화면 왼쪽 아래에 출처가 표시됩니다.
                                            (<a href="<?php echo esc_url($src['signup']); ?>" target="_blank" rel="noopener">Openverse</a>)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <button id="pbc-save-sources" class="button button-primary">소스 설정 저장</button>
                </div>

                <div class="pbc-section">
                    <h2>배경 이미지 검색 (글로벌 기본값)</h2>
                    <div class="pbc-search-box">
                        <select id="pbc-search-source">
                            <option value="all">전체 소스</option>
                            <?php foreach ($active as $id => $label): ?>
                                <option value="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" id="pbc-search-input" class="regular-text" placeholder="예: nature, landscape, 바다, 하늘...">
                        <button id="pbc-search-btn" class="button button-primary">검색</button>
                    </div>
                    <?php if (empty($active)): ?>
                        <p class="description">사용 가능한 소스가 없습니다. 위에서 소스와 API 키를 설정하세요.</p>
                    <?php endif; ?>
                    <div id="pbc-loading" style="display:none;"><p>이미지를 검색 중입니다...</p></div>
                    <div id="pbc-results" class="pbc-image-grid"></div>
                </div>

                <div class="pbc-section">
                    <h2>배경 효과 설정</h2>
                    <div class="pbc-blur-settings">
                        <label for="pbc-blur-amount">배경 흐리기 (Blur):</label>
                        <input type="range" id="pbc-blur-amount" min="0" max="20" step="1"
                               value="<?php echo esc_attr(isset($settings['blur_amount']) ? $settings['blur_amount'] : 0); ?>">
                        <span id="pbc-blur-value"><?php echo intval(isset($settings['blur_amount']) ? $settings['blur_amount'] : 0); ?>px</span>

                        <label for="pbc-opacity-amount" style="margin-top:15px;display:inline-block;">배경 투명도:</label>
                        <input type="range" id="pbc-opacity-amount" min="0" max="100" step="5"
                               value="<?php echo esc_attr(isset($settings['opacity_amount']) ? $settings['opacity_amount'] : 100); ?>">
                        <span id="pbc-opacity-value"><?php echo intval(isset($settings['opacity_amount']) ? $settings['opacity_amount'] : 100); ?>%</span>

                        <button id="pbc-save-effects" class="button button-primary" style="margin-top:15px;">효과 저장</button>
                    </div>
                </div>

                <div class="pbc-section">
                    <h2>현재 배경 이미지 (글로벌)</h2>
                    <?php if (!empty($settings['background_url'])): ?>
                        <div class="pbc-current-bg">
                            <img src="<?php echo esc_url($settings['background_url']); ?>" alt="현재 배경">
                            <?php if (!empty($credit)): ?>
                                <p class="description"><?php echo $this->credit_html($credit); ?></p>
                            <?php endif; ?>
                            <button id="pbc-remove-bg" class="button button-secondary">배경 제거</button>
                        </div>
                    <?php else: ?>
                        <p>현재 설정된 배경 이미지가 없습니다.</p>
                    <?php endif; ?>
                </div>

            </div>
        </div>
        <?php
    }

    /* ===================== 관리자 AJAX ===================== */

    public function search_images() {
        check_ajax_referer('pbc_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('권한이 없습니다.');
        }
        $this->send_search_result();
    }

    public function save_background() {
        check_ajax_referer('pbc_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('권한이 없습니다.');
        }
        $action_type = isset($_POST['action_type']) ? sanitize_text_field(wp_unslash($_POST['action_type'])) : '';
        $settings    = $this->get_settings();

        if ($action_type === 'remove') {
            $settings['background_url']    = '';
            $settings['background_credit'] = array();
        } elseif ($action_type === 'set') {
            $settings['background_url']    = esc_url_raw(wp_unslash($_POST['image_url']));
            $settings['background_credit'] = $this->sanitize_credit();
            $this->track_unsplash_download();
        } elseif ($action_type === 'save_api_key') {
            // 구버전 호환
            $settings['api_key'] = sanitize_text_field(wp_unslash($_POST['api_key']));
        } elseif ($action_type === 'save_sources') {
            $enabled = isset($_POST['enabled']) ? (array) wp_unslash($_POST['enabled']) : array();
            $settings['enabled_sources'] = array_values(array_intersect(array_keys($this->sources()), $enabled));
            $keys = isset($_POST['keys']) ? (array) wp_unslash($_POST['keys']) : array();
            foreach ($this->sources() as $src) {
                if ($src['key_field'] && isset($keys[$src['key_field']])) {
                    $settings[$src['key_field']] = sanitize_text_field($keys[$src['key_field']]);
                }
            }
        } elseif ($action_type === 'save_effects') {
            $settings['blur_amount']    = intval($_POST['blur_amount']);
            $settings['opacity_amount'] = intval($_POST['opacity_amount']);
        }

        update_option($this->option_name, $settings);
        wp_send_json_success('저장되었습니다.');
    }

    /* ===================== 프론트엔드 AJAX ===================== */

    public function front_search_images() {
        check_ajax_referer('pbc_front_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error('로그인이 필요합니다.');
        }
        $this->send_search_result();
    }

    public function front_save_background() {
        check_ajax_referer('pbc_front_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error('로그인이 필요합니다.');
        }
        $image_url = esc_url_raw(wp_unslash($_POST['image_url']));
        if (empty($image_url)) {
            wp_send_json_error('이미지 URL이 올바르지 않습니다.');
        }
        $uid = get_current_user_id();
        update_user_meta($uid, $this->user_meta_key, $image_url);
        $credit = $this->sanitize_credit();
        if ($credit) {
            update_user_meta($uid, $this->user_credit_key, $credit);
        } else {
            delete_user_meta($uid, $this->user_credit_key);
        }
        $this->track_unsplash_download();
        wp_send_json_success(array('message' => '저장되었습니다.', 'credit_html' => $this->credit_html($credit)));
    }

    public function front_remove_background() {
        check_ajax_referer('pbc_front_nonce', 'nonce');
        if (!is_user_logged_in()) {
            wp_send_json_error('로그인이 필요합니다.');
        }
        delete_user_meta(get_current_user_id(), $this->user_meta_key);
        delete_user_meta(get_current_user_id(), $this->user_credit_key);
        wp_send_json_success('제거되었습니다.');
    }

    /* ===================== 검색 ===================== */

    private function send_search_result() {
        $query  = isset($_POST['query']) ? sanitize_text_field(wp_unslash($_POST['query'])) : '';
        $source = isset($_POST['source']) ? sanitize_key(wp_unslash($_POST['source'])) : 'all';
        if ($query === '') {
            wp_send_json_error('검색어를 입력해주세요.');
        }

        $active = $this->get_active_sources();
        if (empty($active)) {
            wp_send_json_error('사용 가능한 이미지 소스가 없습니다. 관리자 설정에서 API 키를 입력하세요.');
        }
        if ($source !== 'all') {
            if (!isset($active[$source])) {
                wp_send_json_error('사용할 수 없는 소스입니다.');
            }
            $active = array($source => $active[$source]);
        }

        $result = $this->search(array_keys($active), $query);
        if (!empty($result['images'])) {
            wp_send_json_success($result['images']);
        }
        $msg = '이미지를 찾을 수 없습니다.';
        if (!empty($result['errors'])) {
            $msg .= ' (' . implode(', ', $result['errors']) . ')';
        }
        wp_send_json_error($msg);
    }

    /**
     * 여러 소스를 병렬로 검색하고 결과를 소스별로 번갈아 섞어 반환
     * @return array{images: array, errors: string[]}
     */
    private function search($source_ids, $query) {
        $settings = $this->get_settings();
        $sources  = $this->sources();
        $lists    = array();
        $errors   = array();
        $pending  = array();

        foreach ($source_ids as $id) {
            $cached = get_transient($this->cache_key($id, $query));
            if (is_array($cached)) {
                $lists[$id] = $cached;
            } else {
                $pending[$id] = $this->build_request($id, $query, $settings);
            }
        }

        foreach ($this->fetch_all($pending) as $id => $res) {
            $images = $this->parse_response($id, $res);
            if (is_string($images)) {
                $errors[] = $images;
                continue;
            }
            set_transient($this->cache_key($id, $query), $images, $this->cache_ttl);
            $lists[$id] = $images;
        }

        // 소스 순서를 유지하며 하나씩 번갈아 섞기
        $merged = array();
        $ordered = array();
        foreach ($source_ids as $id) {
            if (!empty($lists[$id])) {
                $ordered[] = array_values($lists[$id]);
            }
        }
        for ($i = 0; $ordered; $i++) {
            $left = false;
            foreach ($ordered as $list) {
                if (isset($list[$i])) {
                    $merged[] = $list[$i];
                    $left = true;
                }
            }
            if (!$left) {
                break;
            }
        }

        return array('images' => $merged, 'errors' => $errors);
    }

    /** HTTP 응답 → 이미지 배열, 실패 시 오류 문자열 */
    private function parse_response($id, $res) {
        $label = $this->sources()[$id]['label'];
        if (is_wp_error($res)) {
            return $label . ': ' . $res->get_error_message();
        }
        if ($res['status'] === 401 || $res['status'] === 403) {
            return $label . ': API 키 오류';
        }
        if ($res['status'] === 429) {
            return $label . ': 호출 한도 초과';
        }
        if ($res['status'] < 200 || $res['status'] >= 300) {
            return $label . ': HTTP ' . $res['status'];
        }
        $data = json_decode($res['body'], true);
        if (!is_array($data)) {
            return $label . ': 응답 해석 실패';
        }
        return $this->normalize($id, $data);
    }

    /**
     * 크론: 랜덤 키워드 × 사용 중인 소스 중 캐시가 없는 것을 병렬로 받아 둠.
     * 소스당 한 번에 최대 4건 (Openverse 익명 호출 한도 고려), 매시간 실행
     */
    public function warm_cache() {
        $settings = $this->get_settings();
        $pending  = array();
        $pairs    = array();
        foreach (array_keys($this->get_active_sources($settings)) as $id) {
            $count = 0;
            foreach ($this->random_queries as $q) {
                if ($count >= 4) {
                    break;
                }
                if (is_array(get_transient($this->cache_key($id, $q)))) {
                    continue;
                }
                $count++;
                $key           = $id . '|' . $q;
                $pairs[$key]   = array($id, $q);
                $pending[$key] = $this->build_request($id, $q, $settings);
            }
        }
        foreach ($this->fetch_all($pending) as $key => $res) {
            list($id, $q) = $pairs[$key];
            $images = $this->parse_response($id, $res);
            if (is_array($images) && $images) {
                set_transient($this->cache_key($id, $q), $images, $this->warm_ttl);
            } elseif (is_string($images) && defined('WP_DEBUG') && WP_DEBUG) {
                error_log('[pbc warm] ' . $q . ' ' . $images);
            }
        }
    }

    private function cache_key($id, $query) {
        // large-v2: 배경용으로 큰 해상도 URL을 고르도록 바꾼 뒤 예전 저해상도 캐시를 쓰지 않음
        return 'pbc_s_' . $id . '_' . md5(mb_strtolower($query) . '|' . $this->per_source . '|large-v2');
    }

    private function has_hangul($s) {
        return (bool) preg_match('/[\x{AC00}-\x{D7A3}\x{3131}-\x{318E}]/u', $s);
    }

    /** @return array{url: string, headers: array} */
    private function build_request($id, $query, $settings) {
        $q  = rawurlencode($query);
        $ko = $this->has_hangul($query);

        switch ($id) {
            case 'pixabay':
                $url = 'https://pixabay.com/api/?' . http_build_query(array(
                    'key'         => $settings['api_key'],
                    'image_type'  => 'photo',
                    'orientation' => 'horizontal',
                    'per_page'    => $this->per_source,
                    'min_width'   => 1920,
                    'min_height'  => 1080,
                    'safesearch'  => 'true',
                    'lang'        => $ko ? 'ko' : 'en',
                )) . '&q=' . $q;
                return array('url' => $url, 'headers' => array());

            case 'unsplash':
                $url = 'https://api.unsplash.com/search/photos?' . http_build_query(array(
                    'per_page'       => $this->per_source,
                    'orientation'    => 'landscape',
                    'content_filter' => 'high',
                )) . '&query=' . $q;
                return array('url' => $url, 'headers' => array(
                    'Authorization'  => 'Client-ID ' . $settings['unsplash_key'],
                    'Accept-Version' => 'v1',
                ));

            case 'pexels':
                $params = array('per_page' => $this->per_source, 'orientation' => 'landscape');
                if ($ko) {
                    $params['locale'] = 'ko-KR';
                }
                $url = 'https://api.pexels.com/v1/search?' . http_build_query($params) . '&query=' . $q;
                return array('url' => $url, 'headers' => array('Authorization' => $settings['pexels_key']));

            case 'openverse':
            default:
                // 익명 요청은 page_size 최대 20
                $url = 'https://api.openverse.org/v1/images/?' . http_build_query(array(
                    'page_size'    => min(20, $this->per_source),
                    'license_type' => 'commercial,modification',
                    'aspect_ratio' => 'wide',
                    'size'         => 'large',
                    'mature'       => 'false',
                )) . '&q=' . $q;
                return array('url' => $url, 'headers' => array());
        }
    }

    /**
     * 요청을 병렬 실행 (WP Requests 라이브러리), 실패 시 순차 실행
     * @return array id => array{status:int, body:string} | WP_Error
     */
    private function fetch_all($requests) {
        $out = array();
        if (empty($requests)) {
            return $out;
        }

        if (count($requests) > 1 && class_exists('\WpOrg\Requests\Requests')) {
            $multi = array();
            foreach ($requests as $id => $r) {
                $multi[$id] = array(
                    'url'     => $r['url'],
                    'headers' => $r['headers'] + array('Accept' => 'application/json'),
                    'type'    => 'GET',
                );
            }
            try {
                $responses = \WpOrg\Requests\Requests::request_multiple($multi, array(
                    'timeout'         => 20, // Openverse 는 처음 검색하는 단어에 12~15초 걸리기도 함
                    'connect_timeout' => 6,
                    'useragent'       => $this->user_agent,
                    'verify'          => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
                ));
                foreach ($requests as $id => $r) {
                    $res = isset($responses[$id]) ? $responses[$id] : null;
                    if ($res instanceof \WpOrg\Requests\Response) {
                        $out[$id] = array('status' => (int) $res->status_code, 'body' => (string) $res->body);
                    } elseif ($res instanceof \Exception) {
                        $out[$id] = new WP_Error('pbc_http', $res->getMessage());
                    } else {
                        $out[$id] = new WP_Error('pbc_http', '응답 없음');
                    }
                }
                return $out;
            } catch (\Exception $e) {
                $out = array(); // 순차 실행으로 폴백
            }
        }

        foreach ($requests as $id => $r) {
            $res = wp_remote_get($r['url'], array(
                'timeout'    => 20,
                'user-agent' => $this->user_agent,
                'headers'    => $r['headers'] + array('Accept' => 'application/json'),
            ));
            $out[$id] = is_wp_error($res) ? $res : array(
                'status' => (int) wp_remote_retrieve_response_code($res),
                'body'   => (string) wp_remote_retrieve_body($res),
            );
        }
        return $out;
    }

    /**
     * 소스별 응답을 공통 형식으로 변환
     * { source, source_label, thumb, full, alt, credit, credit_url, page_url, license, license_url, track }
     */
    private function normalize($id, $data) {
        $label  = $this->sources()[$id]['label'];
        $images = array();
        $utm    = 'utm_source=' . rawurlencode(sanitize_title(get_bloginfo('name')) ?: 'sw_background') . '&utm_medium=referral';

        $add = function ($img) use (&$images, $id, $label) {
            if (empty($img['thumb']) || empty($img['full'])) {
                return;
            }
            $images[] = array_merge(array(
                'source'       => $id,
                'source_label' => $label,
                'alt'          => '',
                'credit'       => '',
                'credit_url'   => '',
                'page_url'     => '',
                'license'      => '',
                'license_url'  => '',
                'track'        => '',
            ), $img);
        };

        switch ($id) {
            case 'pixabay':
                foreach ((array) ($data['hits'] ?? array()) as $h) {
                    $add(array(
                        'thumb'       => $h['webformatURL'] ?? '',
                        'full'        => $this->pixabay_full_url($h),
                        'alt'         => $h['tags'] ?? '',
                        'credit'      => $h['user'] ?? '',
                        'credit_url'  => isset($h['user'], $h['user_id']) ? 'https://pixabay.com/users/' . rawurlencode($h['user']) . '-' . intval($h['user_id']) . '/' : '',
                        'page_url'    => $h['pageURL'] ?? '',
                        'license'     => 'Pixabay License',
                        'license_url' => 'https://pixabay.com/service/license-summary/',
                    ));
                }
                break;

            case 'unsplash':
                foreach ((array) ($data['results'] ?? array()) as $p) {
                    $raw = $p['urls']['raw'] ?? '';
                    $add(array(
                        'thumb'       => $p['urls']['small'] ?? '',
                        'full'        => $raw ? $raw . (strpos($raw, '?') === false ? '?' : '&') . 'w=2880&q=90&fit=max&auto=format' : ($p['urls']['full'] ?? ''),
                        'alt'         => $p['alt_description'] ?? ($p['description'] ?? ''),
                        'credit'      => $p['user']['name'] ?? '',
                        'credit_url'  => isset($p['user']['links']['html']) ? $p['user']['links']['html'] . '?' . $utm : '',
                        'page_url'    => isset($p['links']['html']) ? $p['links']['html'] . '?' . $utm : '',
                        'license'     => 'Unsplash License',
                        'license_url' => 'https://unsplash.com/license',
                        'track'       => $p['links']['download_location'] ?? '',
                    ));
                }
                break;

            case 'pexels':
                foreach ((array) ($data['photos'] ?? array()) as $p) {
                    $orig = $p['src']['original'] ?? '';
                    $add(array(
                        'thumb'       => $p['src']['medium'] ?? '',
                        'full'        => $orig ? $orig . '?w=2880' : ($p['src']['large2x'] ?? ''),
                        'alt'         => $p['alt'] ?? '',
                        'credit'      => $p['photographer'] ?? '',
                        'credit_url'  => $p['photographer_url'] ?? '',
                        'page_url'    => $p['url'] ?? '',
                        'license'     => 'Pexels License',
                        'license_url' => 'https://www.pexels.com/license/',
                    ));
                }
                break;

            case 'openverse':
                foreach ((array) ($data['results'] ?? array()) as $r) {
                    // 원본 호스트가 https 가 아니면 혼합 콘텐츠가 되므로 제외
                    if (empty($r['url']) || strpos($r['url'], 'https://') !== 0) {
                        continue;
                    }
                    $lic = strtolower($r['license'] ?? '');
                    if ($lic === 'cc0') {
                        $lic_label = 'CC0';
                    } elseif ($lic === 'pdm') {
                        $lic_label = 'Public Domain';
                    } else {
                        $lic_label = 'CC ' . strtoupper($lic) . (!empty($r['license_version']) ? ' ' . $r['license_version'] : '');
                    }
                    $width = isset($r['width']) ? intval($r['width']) : 0;
                    if ($width > 0 && $width < 1600) {
                        continue;
                    }
                    $add(array(
                        'thumb'       => $this->openverse_thumb($r),
                        'full'        => $this->background_image_url($r['url'], $width),
                        'alt'         => $r['title'] ?? '',
                        'credit'      => $r['creator'] ?? '',
                        'credit_url'  => $r['creator_url'] ?? '',
                        'page_url'    => $r['foreign_landing_url'] ?? '',
                        'license'     => $lic_label,
                        'license_url' => $r['license_url'] ?? '',
                    ));
                }
                break;
        }
        return $images;
    }

    /** Pixabay 는 큰 파일 URL 이 있을 때 그쪽을 배경으로 쓴다. largeImageURL 은 긴 변이 1280px 이다. */
    private function pixabay_full_url($hit) {
        foreach (array('fullHDURL', 'imageURL', 'largeImageURL', 'webformatURL') as $key) {
            if (!empty($hit[$key])) {
                return $hit[$key];
            }
        }
        return '';
    }

    /**
     * 배경으로 쓸 URL 을 화면을 채울 수 있는 해상도로 맞춘다.
     * Wikimedia 원본은 수십 MB 까지 가므로, 원본이 더 클 때만 3840px 파일로 바꾼다.
     * Flickr 의 _b(1024px) 는 같은 사진의 _k/_h 가 있으면 그쪽으로 올린다.
     */
    private function background_image_url($url, $width = 0) {
        $url = $this->wikimedia_background_url($url, $width);
        return $this->flickr_larger_url($url);
    }

    private function wikimedia_background_url($url, $width) {
        if ($width > 0 && $width <= 3840) {
            return $url;
        }
        if (!preg_match('~^https://upload\.wikimedia\.org/(wikipedia/[^/]+)/([0-9a-f])/([0-9a-f]{2})/([^/?#]+)$~', $url, $m)) {
            return $url;
        }
        // 너비를 모르면 원본이 이미 작을 수 있어 확대하지 않는다.
        if ($width <= 3840) {
            return $url;
        }
        $file = $m[4];
        return 'https://upload.wikimedia.org/' . $m[1] . '/thumb/' . $m[2] . '/' . $m[3] . '/' . $file . '/3840px-' . $file;
    }

    private function flickr_larger_url($url) {
        if (!preg_match('#^(https://live\.staticflickr\.com/\d+/\d+_[0-9a-f]+)(?:_[a-z0-9]+)?\.jpg$#i', $url, $m)) {
            return $url;
        }
        $cache_key = 'pbc_fl_' . md5($url);
        $cached    = get_transient($cache_key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        $chosen = $url;
        foreach (array('_k', '_h') as $size) {
            $try  = $m[1] . $size . '.jpg';
            $head = wp_remote_head($try, array('timeout' => 4, 'redirection' => 2, 'user-agent' => $this->user_agent));
            if (!is_wp_error($head) && (int) wp_remote_retrieve_response_code($head) === 200) {
                $chosen = $try;
                break;
            }
        }
        set_transient($cache_key, $chosen, DAY_IN_SECONDS);
        return $chosen;
    }

    /**
     * Openverse 썸네일: 기본 썸네일은 Openverse 프록시를 거쳐 1초 이상 걸리므로
     * Flickr 이미지는 Flickr 의 작은 사이즈(_n, 320px)를 직접 사용
     */
    private function openverse_thumb($r) {
        $url = $r['url'] ?? '';
        if (preg_match('#^https://live\.staticflickr\.com/\d+/\d+_[0-9a-f]+(?:_[a-z])?\.jpg$#', $url)) {
            return preg_replace('#(?:_[a-z])?\.jpg$#', '_n.jpg', $url);
        }
        return $r['thumbnail'] ?? '';
    }

    /* ===================== 출처 표시 / 다운로드 추적 ===================== */

    /** POST 의 credit 필드를 정리 (없으면 빈 배열) */
    private function sanitize_credit() {
        if (empty($_POST['credit']) || !is_array($_POST['credit'])) {
            return array();
        }
        $c   = wp_unslash($_POST['credit']);
        $ids = array_keys($this->sources());
        $out = array(
            'source'      => (isset($c['source']) && in_array($c['source'], $ids, true)) ? $c['source'] : '',
            'credit'      => isset($c['credit']) ? sanitize_text_field($c['credit']) : '',
            'credit_url'  => isset($c['credit_url']) ? esc_url_raw($c['credit_url']) : '',
            'page_url'    => isset($c['page_url']) ? esc_url_raw($c['page_url']) : '',
            'license'     => isset($c['license']) ? sanitize_text_field($c['license']) : '',
            'license_url' => isset($c['license_url']) ? esc_url_raw($c['license_url']) : '',
        );
        return $out['source'] ? $out : array();
    }

    /** 출처 표시 HTML: "Photo: 작가 / Unsplash · Unsplash License" */
    private function credit_html($c) {
        // 출처 표시가 필요한 소스만 (Openverse: CC 라이선스, Unsplash: API 가이드라인)
        if (empty($c) || empty($c['source']) || !in_array($c['source'], array('openverse', 'unsplash'), true)) {
            return '';
        }
        $label = $this->sources()[$c['source']]['label'] ?? '';
        $link  = function ($text, $url) {
            $text = esc_html($text);
            return $url ? '<a href="' . esc_url($url) . '" target="_blank" rel="noopener nofollow">' . $text . '</a>' : $text;
        };
        $parts = array();
        if (!empty($c['credit'])) {
            $parts[] = '사진: ' . $link($c['credit'], $c['credit_url']);
        }
        $parts[] = $link($label, $c['page_url']);
        $html = implode(' / ', $parts);
        if (!empty($c['license'])) {
            $html .= ' · ' . $link($c['license'], $c['license_url']);
        }
        return $html;
    }

    /** Unsplash API 가이드라인: 사진을 사용할 때 download_location 엔드포인트 호출 */
    private function track_unsplash_download() {
        if (empty($_POST['track'])) {
            return;
        }
        $url  = esc_url_raw(wp_unslash($_POST['track']));
        $host = wp_parse_url($url, PHP_URL_HOST);
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        if ($host !== 'api.unsplash.com' || strpos($path, '/photos/') !== 0) {
            return;
        }
        $settings = $this->get_settings();
        if (empty($settings['unsplash_key'])) {
            return;
        }
        wp_remote_get($url, array(
            'timeout'    => 3,
            'blocking'   => false,
            'user-agent' => $this->user_agent,
            'headers'    => array('Authorization' => 'Client-ID ' . $settings['unsplash_key'], 'Accept-Version' => 'v1'),
        ));
    }

    /* ===================== 프론트엔드 출력 ===================== */

    /**
     * 실제 적용할 배경 계산:
     * 로그인 사용자의 개인 배경 → 없으면 관리자 글로벌 배경(background_url) 폴백
     * @return array{url: string, credit: array}
     */
    private function get_effective_background() {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $bg = array('url' => '', 'credit' => array());
        if (is_user_logged_in()) {
            $uid = get_current_user_id();
            $url = get_user_meta($uid, $this->user_meta_key, true);
            if ($url) {
                $credit = get_user_meta($uid, $this->user_credit_key, true);
                $bg = array('url' => $this->background_image_url($url), 'credit' => is_array($credit) ? $credit : array());
            }
        }
        if (empty($bg['url'])) {
            $settings = $this->get_settings();
            if (!empty($settings['background_url'])) {
                $bg = array(
                    'url'    => $this->background_image_url($settings['background_url']),
                    'credit' => (isset($settings['background_credit']) && is_array($settings['background_credit'])) ? $settings['background_credit'] : array(),
                );
            }
        }
        return $cache = $bg;
    }

    public function enqueue_front_scripts() {
        // 스타일은 배경 활성 시 누구에게나 필요 (레이아웃 투명 처리 규칙 포함)
        // 버전을 파일 수정시각(filemtime)으로 지정해 수정할 때마다 캐시가 자동 무효화되도록 함
        wp_enqueue_style('pbc-front-style', get_template_directory_uri() . '/inc/modules/pixabay-background/front-style.css', array(), filemtime(__DIR__ . '/' . 'front-style.css'));

        // 검색/변경 패널은 로그인 사용자 전용
        if (!is_user_logged_in()) {
            return;
        }
        // 아이콘: Font Awesome 6 (출석부 플러그인과 같은 핸들·URL 이라 중복 로드 안 됨)
        wp_enqueue_style('sw-atc-fontawesome', 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css', array(), null);
        wp_enqueue_script('pbc-front-script', get_template_directory_uri() . '/inc/modules/pixabay-background/front-script.js', array('jquery'), filemtime(__DIR__ . '/' . 'front-script.js'), true);

        $settings   = $this->get_settings();
        $current_bg = get_user_meta(get_current_user_id(), $this->user_meta_key, true);
        wp_localize_script('pbc-front-script', 'pbcFront', array(
            'ajax_url'   => admin_url('admin-ajax.php'),
            'nonce'      => wp_create_nonce('pbc_front_nonce'),
            'current_bg' => $current_bg ?: '',
            'sources'    => array_keys($this->get_active_sources($settings)),
            'random_queries' => $this->random_queries,
            'blur'       => isset($settings['blur_amount']) ? intval($settings['blur_amount']) : 0,
            'opacity'    => isset($settings['opacity_amount']) ? intval($settings['opacity_amount']) : 100,
        ));
    }

    public function add_body_class($classes) {
        $bg = $this->get_effective_background();
        if ($bg['url']) {
            $classes[] = 'pbc-bg-active';
        }
        return $classes;
    }

    public function apply_user_background() {
        $bg = $this->get_effective_background();
        if (empty($bg['url'])) {
            return;
        }
        $settings = $this->get_settings();
        $blur     = isset($settings['blur_amount']) ? intval($settings['blur_amount']) : 0;
        $opacity  = isset($settings['opacity_amount']) ? intval($settings['opacity_amount']) : 100;
        // fixed div 방식 — html/body background 수정 없이 별도 레이어로 처리
        // background-attachment:fixed 를 html에 쓰면 admin bar 등 fixed 요소가 깜박임
        // blur 시 가장자리 번짐(halo)을 화면 밖으로 밀어내기 위해 scale(1.1) 적용
        ?>
        <style id="pbc-bg-layer-style">
        #pbc-bg-layer {
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            z-index: -9999;
            pointer-events: none;
            background-image: url("<?php echo esc_url($bg['url']); ?>");
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            opacity: <?php echo $opacity / 100; ?>;
            <?php if ($blur > 0): ?>
            filter: blur(<?php echo $blur; ?>px);
            transform: scale(1.1);
            <?php endif; ?>
        }
        </style>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (!document.getElementById('pbc-bg-layer')) {
                var el = document.createElement('div');
                el.id = 'pbc-bg-layer';
                document.body.insertBefore(el, document.body.firstChild);
            }
        });
        </script>
        <?php
    }

    public function render_front_panel() {
        // 출처 표시 (배경이 있고 출처 정보가 있을 때, 비로그인 방문자 포함)
        $bg          = $this->get_effective_background();
        $credit_html = $bg['url'] ? $this->credit_html($bg['credit']) : '';
        if ($credit_html || is_user_logged_in()) {
            echo '<div id="pbc-bg-credit"' . ($credit_html ? '' : ' style="display:none"') . '>' . $credit_html . '</div>';
        }

        if (!is_user_logged_in()) {
            return;
        }
        $active = $this->get_active_sources();
        ?>
        <div id="pbc-panel-overlay"></div>

        <button id="pbc-float-btn" title="배경 이미지 변경" aria-label="배경 이미지 변경"><i class="fa-solid fa-image"></i></button>

        <div id="pbc-panel">
            <div id="pbc-panel-header">
                <h3>배경 이미지 설정</h3>
                <button id="pbc-panel-close" title="닫기" aria-label="닫기"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div id="pbc-panel-body">
                <div id="pbc-front-msg"></div>

                <?php if (count($active) > 1): ?>
                <select id="pbc-front-source">
                    <option value="all">전체 소스</option>
                    <?php foreach ($active as $id => $label): ?>
                        <option value="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>

                <div class="pbc-front-search">
                    <input type="text" id="pbc-front-search-input" placeholder="검색어 입력 (예: nature, 바다)">
                    <button id="pbc-front-search-btn"><i class="fa-solid fa-magnifying-glass"></i> 검색</button>
                </div>

                <div class="pbc-front-actions">
                    <button id="pbc-refresh-btn" class="pbc-front-action-btn refresh"><i class="fa-solid fa-rotate"></i> 랜덤 새로고침</button>
                    <button id="pbc-remove-btn" class="pbc-front-action-btn remove"><i class="fa-solid fa-trash-can"></i> 배경 제거</button>
                </div>

                <div id="pbc-front-loading">불러오는 중</div>
                <div id="pbc-front-grid"></div>
            </div>
        </div>
        <?php
    }
}

new Pixabay_Background_Changer();

add_action('switch_theme', function () {
    wp_clear_scheduled_hook('pbc_warm_cache');
    wp_clear_scheduled_hook('pbc_warm_cache_once');
});
