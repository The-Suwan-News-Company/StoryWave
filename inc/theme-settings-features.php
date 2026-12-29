<?php
/**
 * 테마 설정 → "추가 기능" 탭: 통합 모듈(구 SW 플러그인)의 주요 설정을 한 화면에서 같은 형식으로 관리한다.
 * 값은 각 모듈이 원래 쓰던 옵션에 그대로 저장하므로, 모듈의 개별 설정 화면과 항상 같은 값을 본다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * 카드 정의. 모듈이 로드되지 않았으면(라이선스 차단, 원본 플러그인 재활성화 등) 카드를 만들지 않는다.
 * 필드 키: '옵션명' 또는 '옵션명.배열키'.
 */
function sw_features_cards() {
    $cards = array();

    if ( class_exists( 'SWN_Top_Banner_Ad' ) ) {
        $cards['top_banner'] = array(
            'title'  => '상단 배너',
            'desc'   => '사이트 최상단 광고 배너의 표시 조건입니다. 숏코드: [top_banner]',
            'links'  => array( '배너 등록·관리' => 'admin.php?page=top-banner-ad', '표시 설정 안내' => 'admin.php?page=top-banner-settings' ),
            'fields' => array(
                'top_banner_settings.auto_display'    => array( 'label' => '자동 표시', 'type' => 'check', 'text' => '모든 화면 상단에 자동으로 표시', 'default' => 1 ),
                'top_banner_settings.exclude_home'    => array( 'label' => '홈 제외', 'type' => 'check', 'text' => '홈 화면에서는 숨김', 'default' => 0 ),
                'top_banner_settings.exclude_posts'   => array( 'label' => '글 제외', 'type' => 'check', 'text' => '개별 글에서는 숨김', 'default' => 0 ),
                'top_banner_settings.exclude_archive' => array( 'label' => '목록 제외', 'type' => 'check', 'text' => '아카이브 화면에서는 숨김', 'default' => 0 ),
                'top_banner_settings.exclude_pages'   => array( 'label' => '제외할 페이지 ID', 'type' => 'textarea', 'help' => '쉼표로 구분합니다.' ),
            ),
        );
    }

    if ( function_exists( 'suc_display_under_construction' ) ) {
        $cards['under_construction'] = array(
            'title'  => '공사중 페이지',
            'desc'   => '켜면 관리자를 제외한 방문자에게 안내 화면만 보입니다.',
            'links'  => array( '전체 설정 화면' => 'options-general.php?page=simple-under-construction' ),
            'fields' => array(
                'suc_enabled'        => array( 'label' => '공사중 모드', 'type' => 'check', 'text' => '일반 방문자 접근 차단', 'default' => 0 ),
                'suc_status_type'    => array( 'label' => '상태 분류', 'type' => 'select', 'default' => 'renewal', 'choices' => array( 'temporary' => '임시 조치', 'permanent' => '영구 중지', 'terminated' => '서비스 종료', 'emergency' => '긴급 점검중', 'renewal' => '현재 리뉴얼 중' ) ),
                'suc_title'          => array( 'label' => '제목', 'type' => 'html', 'default' => '사이트 리뉴얼 중입니다' ),
                'suc_message'        => array( 'label' => '안내 문구', 'type' => 'htmlarea', 'default' => '현재 사이트를 단장하고 있습니다.' ),
                'suc_department'     => array( 'label' => '담당 부서', 'type' => 'text' ),
                'suc_work_period'    => array( 'label' => '작업 기간', 'type' => 'text' ),
                'suc_work_time'      => array( 'label' => '작업 시간', 'type' => 'text' ),
                'suc_estimated_time' => array( 'label' => '예상 소요', 'type' => 'text' ),
                'suc_link_text'      => array( 'label' => '링크 문구', 'type' => 'text' ),
                'suc_link_url'       => array( 'label' => '링크 주소', 'type' => 'url' ),
                'suc_business_info'  => array( 'label' => '사업자 정보', 'type' => 'htmlarea' ),
                'suc_bg_image'       => array( 'label' => '배경 이미지', 'type' => 'image' ),
            ),
        );
    }

    if ( function_exists( 'sw_coda_cfg' ) ) {
        $cards['coda'] = array(
            'title'  => '코다 3줄 요약',
            'desc'   => '글 상단 3줄 요약에 쓰는 코다 인공지능 API 연결 정보입니다.',
            'links'  => array( '연결 점검' => 'options-general.php?page=sw-coda-summary' ),
            'fields' => array(
                'sw_coda_base' => array( 'label' => 'API 주소', 'type' => 'url', 'default' => SW_CODA_DEFAULT_BASE, 'locked' => defined( 'CODA_API_BASE' ) ),
                'sw_coda_key'  => array( 'label' => 'API 키', 'type' => 'password', 'locked' => defined( 'CODA_API_KEY' ) ),
            ),
        );
    }

    if ( function_exists( 'cps_render_poll' ) ) {
        $cards['poll'] = array(
            'title'  => '설문조사',
            'desc'   => '숏코드: [my_poll id="번호"]',
            'links'  => array( '설문 목록' => 'admin.php?page=cps-polls', '새 설문' => 'admin.php?page=cps-poll-add', '참여 기록' => 'admin.php?page=cps-poll-logs', '도움말' => 'admin.php?page=cps-help' ),
            'fields' => array(
                'cps_only_member' => array( 'label' => '참여 대상', 'type' => 'select', 'default' => 'no', 'choices' => array( 'no' => '모든 방문자', 'yes' => '로그인 회원만' ) ),
                'cps_ip_check'    => array( 'label' => '중복 참여', 'type' => 'check', 'text' => 'IP 기준으로 중복 참여 제한', 'default' => 'yes', 'on' => 'yes', 'off' => 'no' ),
            ),
        );
    }

    if ( function_exists( 'nom_render_button' ) ) {
        $cards['naver'] = array(
            'title'  => '네이버 오픈메인',
            'desc'   => '숏코드: [naver_openmain]',
            'fields' => array(
                'nom_title'    => array( 'label' => '버튼 타이틀', 'type' => 'text', 'help' => '6자 이내 권장. 비우면 사이트 제목을 씁니다.' ),
                'nom_btn_type' => array( 'label' => '버튼 스타일', 'type' => 'select', 'default' => 'W1', 'choices' => array( 'W1' => 'W1 (화이트 가로형)', 'W2' => 'W2 (화이트 세로형)', 'T1' => 'T1 (테두리형)' ) ),
            ),
        );
    }

    if ( class_exists( 'Pixabay_Background_Changer' ) ) {
        $sources = array( 'pixabay' => 'Pixabay', 'unsplash' => 'Unsplash', 'pexels' => 'Pexels', 'openverse' => 'Openverse' );
        $cards['pixabay'] = array(
            'title'  => '배경 이미지',
            'desc'   => '이미지 검색 소스와 배경 효과입니다. 키가 필요한 소스는 키가 비어 있으면 검색에서 빠집니다.',
            'links'  => array( '배경 이미지 선택' => 'admin.php?page=pixabay-background-changer' ),
            'fields' => array(
                'pbc_background_settings.enabled_sources' => array( 'label' => '사용할 소스', 'type' => 'multi', 'default' => array_keys( $sources ), 'choices' => $sources ),
                'pbc_background_settings.api_key'         => array( 'label' => 'Pixabay API 키', 'type' => 'password' ),
                'pbc_background_settings.unsplash_key'    => array( 'label' => 'Unsplash API 키', 'type' => 'password' ),
                'pbc_background_settings.pexels_key'      => array( 'label' => 'Pexels API 키', 'type' => 'password' ),
                'pbc_background_settings.blur_amount'     => array( 'label' => '흐림 (px)', 'type' => 'number', 'default' => 0, 'min' => 0, 'max' => 20 ),
                'pbc_background_settings.opacity_amount'  => array( 'label' => '투명도 (%)', 'type' => 'number', 'default' => 100, 'min' => 0, 'max' => 100 ),
            ),
        );
    }

    if ( function_exists( 'sw_social_feature_card' ) ) {
        $cards['social'] = sw_social_feature_card();
    }

    return $cards;
}

/** 저장할 값이 없는 기능은 사용법만 안내한다. */
function sw_features_usage() {
    $rows = array();
    if ( function_exists( 'sw_shorturl_render_form' ) ) $rows['주소 단축'] = '숏코드 [sw_shorturl]';
    if ( function_exists( 'stock_widget_shortcode' ) )  $rows['주식 차트'] = '숏코드 [stock_widget], [stock_tabs] (종목 등은 숏코드 속성으로 지정)';
    if ( function_exists( 'rss_newsrankey' ) )          $rows['뉴스랭키 피드'] = add_query_arg( 'feed', 'newsrankey', home_url( '/' ) );
    return $rows;
}

function sw_features_get( $key, $field ) {
    list( $option, $sub ) = array_pad( explode( '.', $key, 2 ), 2, null );
    $default = $field['default'] ?? '';
    if ( null === $sub ) return get_option( $option, $default );
    $all = get_option( $option, array() );
    return is_array( $all ) && isset( $all[ $sub ] ) ? $all[ $sub ] : $default;
}

function sw_features_render_field( $key, $field ) {
    $type   = $field['type'];
    $value  = sw_features_get( $key, $field );
    $id     = 'sw-feat-' . sanitize_html_class( str_replace( '.', '-', $key ) );
    $name   = 'sw_feat[' . $key . ']';
    $locked = ! empty( $field['locked'] );
    ?>
    <tr>
        <th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
        <td>
        <?php if ( 'check' === $type ) : $on = (string) ( $field['on'] ?? '1' ); ?>
            <input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="">
            <label><input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( (string) $value, $on ); ?>> <?php echo esc_html( $field['text'] ); ?></label>
        <?php elseif ( 'select' === $type ) : ?>
            <select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
                <?php foreach ( $field['choices'] as $k => $label ) : ?>
                    <option value="<?php echo esc_attr( $k ); ?>" <?php selected( (string) $value, (string) $k ); ?>><?php echo esc_html( $label ); ?></option>
                <?php endforeach; ?>
            </select>
        <?php elseif ( 'multi' === $type ) : ?>
            <input type="hidden" name="<?php echo esc_attr( $name ); ?>[]" value="">
            <?php foreach ( $field['choices'] as $k => $label ) : ?>
                <label style="margin-right:14px"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $value, true ) ); ?>> <?php echo esc_html( $label ); ?></label>
            <?php endforeach; ?>
        <?php elseif ( 'textarea' === $type || 'htmlarea' === $type ) : ?>
            <textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="large-text" rows="3"><?php echo esc_textarea( (string) $value ); ?></textarea>
        <?php elseif ( 'image' === $type ) : ?>
            <?php sw_settings_image_field( $name, $id, (string) $value ); ?>
        <?php else : $input = in_array( $type, array( 'url', 'number', 'password' ), true ) ? $type : 'text'; ?>
            <input type="<?php echo esc_attr( $input ); ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>"
                class="<?php echo 'number' === $input ? 'small-text' : 'regular-text'; ?>" autocomplete="<?php echo 'password' === $input ? 'new-password' : 'off'; ?>"
                <?php if ( isset( $field['min'] ) ) echo 'min="' . (int) $field['min'] . '" max="' . (int) $field['max'] . '"'; ?>
                <?php disabled( $locked ); ?>>
        <?php endif; ?>
        <?php if ( $locked ) : ?><p class="description">wp-config.php 상수로 고정되어 있습니다.</p><?php endif; ?>
        <?php if ( ! empty( $field['help'] ) ) : ?><p class="description"><?php echo esc_html( $field['help'] ); ?></p><?php endif; ?>
        </td>
    </tr>
    <?php
}

/** 현재 기능 페이지 ID. 'usage' 는 저장할 값이 없는 기능 안내 페이지다. */
function sw_features_current( array $pages ) {
    $id = isset( $_GET['feature'] ) ? sanitize_key( wp_unslash( $_GET['feature'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
    return isset( $pages[ $id ] ) ? $id : (string) array_key_first( $pages );
}

function sw_features_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $cards = sw_features_cards();
    $usage = sw_features_usage();
    $pages = wp_list_pluck( $cards, 'title' );
    if ( $usage ) $pages['usage'] = '기타 기능';
    if ( ! $pages ) return;
    $current = sw_features_current( $pages );
    $base    = admin_url( 'admin.php?page=' . SW_SETTINGS_SLUG . '&tab=features' );
    ?>
    <p>
        <?php foreach ( $pages as $id => $title ) : ?>
            <a class="button<?php echo $id === $current ? ' button-primary' : ''; ?>"<?php echo $id === $current ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url( add_query_arg( 'feature', $id, $base ) ); ?>"><?php echo esc_html( $title ); ?></a>
        <?php endforeach; ?>
    </p>
    <?php if ( 'usage' === $current ) : ?>
        <div class="sw-card">
            <h2>설정값이 없는 기능</h2>
            <table class="form-table" role="presentation">
                <?php foreach ( $usage as $label => $text ) : ?>
                    <tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo esc_html( $text ); ?></td></tr>
                <?php endforeach; ?>
            </table>
        </div>
        <?php return; ?>
    <?php endif; $card = $cards[ $current ]; ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sw-settings-form">
        <input type="hidden" name="action" value="sw_save_features">
        <input type="hidden" name="feature" value="<?php echo esc_attr( $current ); ?>">
        <?php wp_nonce_field( 'sw_save_features' ); ?>
        <div class="sw-card">
            <h2><?php echo esc_html( $card['title'] ); ?></h2>
            <p class="sw-card__desc">
                <?php echo esc_html( $card['desc'] ); ?>
            </p>
            <?php if ( ! empty( $card['links'] ) ) : ?>
                <p><?php foreach ( $card['links'] as $label => $path ) : ?>
                    <a class="button" href="<?php echo esc_url( admin_url( $path ) ); ?>"><?php echo esc_html( $label ); ?></a>
                <?php endforeach; ?></p>
            <?php endif; ?>
            <table class="form-table" role="presentation">
                <?php foreach ( $card['fields'] as $key => $field ) sw_features_render_field( $key, $field ); ?>
            </table>
        </div>
        <?php submit_button( '설정 저장' ); ?>
    </form>
    <?php
}

function sw_features_sanitize( $raw, $field ) {
    switch ( $field['type'] ) {
        case 'check':
            return $raw ? ( $field['on'] ?? 1 ) : ( $field['off'] ?? 0 );
        case 'select':
            return isset( $field['choices'][ $raw ] ) ? $raw : $field['default'];
        case 'multi':
            return array_values( array_intersect( array_keys( $field['choices'] ), (array) $raw ) );
        case 'number':
            return min( $field['max'], max( $field['min'], (int) $raw ) );
        case 'url':
        case 'image':
            return esc_url_raw( $raw );
        case 'textarea':
            return sanitize_textarea_field( $raw );
        case 'html':
        case 'htmlarea':
            return wp_kses_post( $raw );
        default:
            return sanitize_text_field( $raw );
    }
}

function sw_features_save() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( '추가 기능 설정을 바꿀 권한이 없습니다.', '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'sw_save_features' );

    $input  = isset( $_POST['sw_feat'] ) && is_array( $_POST['sw_feat'] ) ? wp_unslash( $_POST['sw_feat'] ) : array(); // phpcs:ignore — 아래에서 필드별 sanitize
    $arrays = array(); // 배열 옵션은 기존 값에 병합해, 이 화면에 없는 키(배경 URL 등)를 보존한다.

    foreach ( sw_features_cards() as $card ) {
        foreach ( $card['fields'] as $key => $field ) {
            if ( ! empty( $field['locked'] ) || ! isset( $input[ $key ] ) ) continue;
            $value = sw_features_sanitize( $input[ $key ], $field );
            list( $option, $sub ) = array_pad( explode( '.', $key, 2 ), 2, null );
            if ( null !== $sub ) {
                if ( ! isset( $arrays[ $option ] ) ) $arrays[ $option ] = (array) get_option( $option, array() );
                $arrays[ $option ][ $sub ] = $value;
            } elseif ( '' === $value && 'check' !== $field['type'] && ( 'nom_title' === $option || '' !== (string) ( $field['default'] ?? '' ) ) ) {
                delete_option( $option ); // 비우면 모듈의 기본값으로 돌아간다.
            } elseif ( false !== get_option( $option ) || (string) $value !== (string) ( $field['default'] ?? '' ) ) {
                update_option( $option, $value ); // 저장한 적 없는 기본값은 굳이 고정하지 않는다.
            }
        }
    }
    foreach ( $arrays as $option => $value ) {
        update_option( $option, $value );
    }

    set_transient( 'sw_settings_notice_' . get_current_user_id(), array( 'errors' => array() ), MINUTE_IN_SECONDS );
    $feature = isset( $_POST['feature'] ) ? sanitize_key( wp_unslash( $_POST['feature'] ) ) : false;
    wp_safe_redirect( add_query_arg( array( 'page' => SW_SETTINGS_SLUG, 'tab' => 'features', 'feature' => $feature ), admin_url( 'admin.php' ) ) );
    exit;
}
add_action( 'admin_post_sw_save_features', 'sw_features_save' );

/* ── 통합 모듈의 관리 화면: 사이드 메뉴에서 숨기고 '추가 기능'에서만 들어간다 ── */

/** 화면 slug => 소속 기능 카드 ID */
function sw_features_hidden_pages() {
    return array(
        'top-banner-ad' => 'top_banner', 'top-banner-settings' => 'top_banner',
        'cps-polls' => 'poll', 'cps-poll-add' => 'poll', 'cps-poll-logs' => 'poll', 'cps-settings' => 'poll', 'cps-help' => 'poll',
        'pixabay-background-changer' => 'pixabay',
        'sw-coda-summary' => 'coda', 'naver-openmain' => 'naver', 'simple-under-construction' => 'under_construction',
    );
}

function sw_features_current_hidden() {
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
    return sw_features_hidden_pages()[ $page ] ?? '';
}

// admin_menu 에서 지우면 접근 권한 검사에 걸리므로, 검사가 끝나고 메뉴를 그리기 직전(admin_head)에 뺀다.
add_action( 'admin_head', function () {
    foreach ( array_keys( sw_features_hidden_pages() ) as $slug ) {
        remove_menu_page( $slug );
        remove_submenu_page( 'options-general.php', $slug );
    }
} );

add_filter( 'parent_file', function ( $parent ) {
    if ( ! sw_features_current_hidden() ) return $parent;
    $GLOBALS['submenu_file'] = SW_SETTINGS_SLUG;
    return SW_SETTINGS_SLUG;
} );

add_action( 'all_admin_notices', function () {
    $card = sw_features_current_hidden();
    if ( ! $card || ! current_user_can( 'manage_options' ) ) return;
    $url = admin_url( 'admin.php?page=' . SW_SETTINGS_SLUG . '&tab=features&feature=' . $card );
    echo '<p style="margin:12px 0 0"><a href="' . esc_url( $url ) . '">&larr; 테마 설정 &rsaquo; 추가 기능</a></p>';
} );
