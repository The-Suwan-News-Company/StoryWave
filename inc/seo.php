<?php
/**
 * SEO: 페이지별 메타태그 · 로봇 접근 · 오픈그래프 · RSS/사이트맵.
 * 설정 화면은 테마 설정 → SEO, 글·페이지·카테고리·태그별 값은 각 편집 화면에서 입력한다.
 * 사이트맵(/wp-sitemap.xml)과 RSS(/feed/)는 워드프레스 기본 기능을 쓰고 여기서는 범위만 조절한다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const SW_SEO_OPTION = 'sw_seo';
const SW_SEO_AI_BOTS = array( 'GPTBot', 'ClaudeBot', 'CCBot', 'Google-Extended', 'PerplexityBot', 'Bytespider', 'Applebot-Extended', 'meta-externalagent' );

function sw_seo( $key ) {
    static $defaults = array(
        'home_title' => '', 'home_desc' => '',
        'noindex_tag' => 0, 'noindex_author' => 0, 'noindex_date' => 0, 'noindex_paged' => 0, 'block_ai' => 0, 'robots_extra' => '',
        'og_enable' => 1, 'og_site_name' => '', 'og_image' => '', 'twitter_site' => '', 'fb_app_id' => '',
        'rss_image' => 1, 'sm_enable' => 1, 'sm_page' => 1, 'sm_category' => 1, 'sm_post_tag' => 1, 'sm_users' => 1,
    );
    $saved = (array) get_option( SW_SEO_OPTION, array() );
    return $saved[ $key ] ?? $defaults[ $key ] ?? '';
}

/** 다른 SEO 플러그인이 켜져 있으면 태그가 중복되지 않도록 메타 출력을 멈춘다. */
function sw_seo_external() {
    return defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' );
}

/** 현재 화면의 개별 SEO 값 */
function sw_seo_object_meta( $key ) {
    if ( is_singular() ) return (string) get_post_meta( get_queried_object_id(), '_sw_seo_' . $key, true );
    if ( is_category() || is_tag() ) return (string) get_term_meta( get_queried_object_id(), '_sw_seo_' . $key, true );
    return '';
}

function sw_seo_trim( $text ) {
    $text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $text ) ) ) );
    $text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
    return mb_strlen( $text ) > 155 ? rtrim( mb_substr( $text, 0, 154 ) ) . '…' : $text;
}

function sw_seo_description() {
    $custom = sw_seo_object_meta( 'desc' );
    if ( '' !== $custom ) return sw_seo_trim( $custom );
    if ( is_front_page() || is_home() ) return sw_seo_trim( sw_seo( 'home_desc' ) ?: get_bloginfo( 'description' ) );
    if ( is_singular() ) {
        $post = get_queried_object();
        if ( post_password_required( $post ) ) return '';
        return sw_seo_trim( $post->post_excerpt ?: $post->post_content );
    }
    if ( is_category() || is_tag() || is_tax() ) return sw_seo_trim( term_description() ?: single_term_title( '', false ) . ' 관련 기사 모음' );
    return '';
}

add_filter( 'pre_get_document_title', function ( $title ) {
    if ( sw_seo_external() || is_feed() ) return $title;
    $custom = sw_seo_object_meta( 'title' );
    if ( '' === $custom && ( is_front_page() || is_home() ) && ! is_paged() ) $custom = sw_seo( 'home_title' );
    return '' !== $custom ? $custom : $title;
}, 20 );

/* ── 메타태그 · 오픈그래프 ─────────────────────────────────── */

function sw_seo_url() {
    if ( is_singular() ) return (string) wp_get_canonical_url( get_queried_object_id() );
    $paged = max( 1, (int) get_query_var( 'paged' ) );
    if ( is_front_page() || is_home() ) return $paged > 1 ? get_pagenum_link( $paged, false ) : home_url( '/' );
    if ( is_category() || is_tag() || is_tax() ) {
        if ( $paged > 1 ) return get_pagenum_link( $paged, false );
        $link = get_term_link( get_queried_object() );
        return is_wp_error( $link ) ? '' : $link;
    }
    return '';
}

function sw_seo_image() {
    if ( is_singular() ) {
        $img = sw_seo_object_meta( 'image' );
        if ( $img ) return $img;
        if ( ! post_password_required() ) {
            $img = get_the_post_thumbnail_url( get_queried_object_id(), 'large' );
            if ( $img ) return $img;
        }
    }
    return sw_seo( 'og_image' ) ?: get_site_icon_url( 512 );
}

add_action( 'wp_head', function () {
    if ( sw_seo_external() ) return;
    $desc = sw_seo_description();
    $url  = sw_seo_url();
    if ( $desc ) printf( '<meta name="description" content="%s">' . "\n", esc_attr( $desc ) );
    // 글·페이지의 canonical 은 워드프레스가 출력한다.
    if ( $url && ! is_singular() ) printf( '<link rel="canonical" href="%s">' . "\n", esc_url( $url ) );
    if ( ! sw_seo( 'og_enable' ) || is_404() ) return;

    $article = is_singular( 'post' );
    $og      = array(
        'og:type'        => $article ? 'article' : 'website',
        'og:locale'      => get_locale(),
        'og:site_name'   => sw_seo( 'og_site_name' ) ?: get_bloginfo( 'name' ),
        'og:title'       => wp_get_document_title(),
        'og:description' => $desc,
        'og:url'         => $url,
        'og:image'       => sw_seo_image(),
        'fb:app_id'      => sw_seo( 'fb_app_id' ),
    );
    if ( $article ) {
        $id = get_queried_object_id();
        $og['article:published_time'] = get_post_time( 'c', false, $id );
        $og['article:modified_time']  = get_post_modified_time( 'c', false, $id );
        $cats = get_the_category( $id );
        if ( $cats ) $og['article:section'] = $cats[0]->name;
    }
    foreach ( array_filter( $og ) as $property => $content ) {
        $content = in_array( $property, array( 'og:url', 'og:image' ), true ) ? esc_url( $content ) : esc_attr( html_entity_decode( $content, ENT_QUOTES, 'UTF-8' ) );
        printf( '<meta property="%s" content="%s">' . "\n", esc_attr( $property ), $content ); // phpcs:ignore WordPress.Security.EscapeOutput
    }
    $tw = array( 'twitter:card' => $og['og:image'] ? 'summary_large_image' : 'summary', 'twitter:site' => sw_seo( 'twitter_site' ) );
    foreach ( array_filter( $tw ) as $name => $content ) printf( '<meta name="%s" content="%s">' . "\n", esc_attr( $name ), esc_attr( $content ) );
}, 5 );

/* ── 로봇 접근 ────────────────────────────────────────────── */

function sw_seo_is_noindex() {
    return sw_seo_object_meta( 'noindex' )
        || ( sw_seo( 'noindex_tag' ) && is_tag() )
        || ( sw_seo( 'noindex_author' ) && is_author() )
        || ( sw_seo( 'noindex_date' ) && is_date() )
        || ( sw_seo( 'noindex_paged' ) && is_paged() );
}

add_filter( 'wp_robots', function ( $robots ) {
    if ( sw_seo_is_noindex() ) {
        $robots['noindex'] = true;
        $robots['follow']  = true;
        unset( $robots['max-image-preview'] );
    }
    return $robots;
} );

add_filter( 'robots_txt', function ( $output, $public ) {
    if ( ! $public ) return $output;
    $extra = trim( sw_seo( 'robots_extra' ) );
    if ( $extra ) $output .= "\n" . $extra . "\n";
    if ( sw_seo( 'block_ai' ) ) {
        $output .= "\n";
        foreach ( SW_SEO_AI_BOTS as $bot ) $output .= "User-agent: $bot\n";
        $output .= "Disallow: /\n";
    }
    return $output;
}, 20, 2 );

/* ── RSS ──────────────────────────────────────────────────── */

add_action( 'after_setup_theme', function () { add_theme_support( 'automatic-feed-links' ); } );

add_action( 'rss2_ns', function () {
    if ( sw_seo( 'rss_image' ) ) echo 'xmlns:media="http://search.yahoo.com/mrss/"' . "\n";
} );
add_action( 'rss2_item', function () {
    if ( ! sw_seo( 'rss_image' ) || post_password_required() ) return;
    $img = get_the_post_thumbnail_url( get_the_ID(), 'large' );
    if ( $img ) printf( '<media:content url="%s" medium="image" />' . "\n", esc_url( $img ) );
} );

/* ── 사이트맵 ─────────────────────────────────────────────── */

add_filter( 'wp_sitemaps_enabled', function ( $on ) { return $on && sw_seo( 'sm_enable' ); } );
add_filter( 'wp_sitemaps_add_provider', function ( $provider, $name ) {
    return 'users' === $name && ! sw_seo( 'sm_users' ) ? false : $provider;
}, 10, 2 );
add_filter( 'wp_sitemaps_post_types', function ( $types ) {
    if ( ! sw_seo( 'sm_page' ) ) unset( $types['page'] );
    return $types;
} );
add_filter( 'wp_sitemaps_taxonomies', function ( $taxes ) {
    if ( ! sw_seo( 'sm_category' ) ) unset( $taxes['category'] );
    if ( ! sw_seo( 'sm_post_tag' ) || sw_seo( 'noindex_tag' ) ) unset( $taxes['post_tag'] );
    return $taxes;
} );
// '검색 제외'로 표시한 글·분류는 사이트맵에서도 뺀다.
function sw_seo_sitemap_exclude( $args ) {
    static $any = null;
    if ( null === $any ) {
        global $wpdb;
        $any = (bool) $wpdb->get_var( "SELECT 1 FROM $wpdb->postmeta WHERE meta_key = '_sw_seo_noindex' LIMIT 1" )
            || (bool) $wpdb->get_var( "SELECT 1 FROM $wpdb->termmeta WHERE meta_key = '_sw_seo_noindex' LIMIT 1" );
    }
    if ( ! $any ) return $args;
    $meta   = (array) ( $args['meta_query'] ?? array() );
    $meta[] = array( 'key' => '_sw_seo_noindex', 'compare' => 'NOT EXISTS' );
    $args['meta_query'] = $meta;
    return $args;
}
add_filter( 'wp_sitemaps_posts_query_args', 'sw_seo_sitemap_exclude' );
add_filter( 'wp_sitemaps_taxonomies_query_args', 'sw_seo_sitemap_exclude' );

/* ── 글·페이지·분류별 입력란 ──────────────────────────────── */

function sw_seo_object_fields( callable $get ) {
    wp_nonce_field( 'sw_seo_object', 'sw_seo_nonce' );
    ?>
    <p><label><strong>검색 제목</strong><br><input type="text" class="widefat" name="sw_seo_obj[title]" value="<?php echo esc_attr( $get( 'title' ) ); ?>" placeholder="비우면 기본 제목"></label></p>
    <p><label><strong>설명</strong> (155자 안팎)<br><textarea class="widefat" rows="3" name="sw_seo_obj[desc]" placeholder="비우면 요약문·본문에서 자동 생성"><?php echo esc_textarea( $get( 'desc' ) ); ?></textarea></label></p>
    <p><label><strong>공유 이미지 URL</strong><br><input type="url" class="widefat" name="sw_seo_obj[image]" value="<?php echo esc_attr( $get( 'image' ) ); ?>" placeholder="비우면 대표 이미지"></label></p>
    <p><label><input type="checkbox" name="sw_seo_obj[noindex]" value="1" <?php checked( $get( 'noindex' ), '1' ); ?>> 검색엔진에서 제외 (noindex, 사이트맵에서도 제외)</label></p>
    <?php
}

function sw_seo_object_save( $kind, $id ) {
    if ( ! isset( $_POST['sw_seo_nonce'], $_POST['sw_seo_obj'] ) || ! wp_verify_nonce( sanitize_key( $_POST['sw_seo_nonce'] ), 'sw_seo_object' ) ) return;
    $in     = (array) wp_unslash( $_POST['sw_seo_obj'] ); // phpcs:ignore — 아래에서 sanitize
    $values = array(
        'title'   => sanitize_text_field( $in['title'] ?? '' ),
        'desc'    => sanitize_textarea_field( $in['desc'] ?? '' ),
        'image'   => esc_url_raw( $in['image'] ?? '' ),
        'noindex' => empty( $in['noindex'] ) ? '' : '1',
    );
    foreach ( $values as $key => $value ) {
        if ( '' === $value ) delete_metadata( $kind, $id, '_sw_seo_' . $key );
        else update_metadata( $kind, $id, '_sw_seo_' . $key, wp_slash( $value ) );
    }
}

add_action( 'add_meta_boxes', function () {
    add_meta_box( 'sw-seo', 'SEO', function ( $post ) {
        sw_seo_object_fields( function ( $key ) use ( $post ) { return (string) get_post_meta( $post->ID, '_sw_seo_' . $key, true ); } );
    }, array( 'post', 'page' ), 'normal' );
} );
add_action( 'save_post', function ( $post_id ) {
    // 글을 저장하면서 다른 글을 함께 저장하는 경우에 값이 옮겨 붙지 않도록 편집 중인 글만 처리한다.
    if ( (int) ( $_POST['post_ID'] ?? 0 ) !== $post_id || ! current_user_can( 'edit_post', $post_id ) ) return; // phpcs:ignore
    sw_seo_object_save( 'post', $post_id );
} );

foreach ( array( 'category', 'post_tag' ) as $sw_seo_tax ) {
    add_action( $sw_seo_tax . '_edit_form_fields', function ( $term ) {
        echo '<tr class="form-field"><th scope="row">SEO</th><td>';
        sw_seo_object_fields( function ( $key ) use ( $term ) { return (string) get_term_meta( $term->term_id, '_sw_seo_' . $key, true ); } );
        echo '</td></tr>';
    } );
    add_action( 'edited_' . $sw_seo_tax, function ( $term_id ) {
        if ( (int) ( $_POST['tag_ID'] ?? 0 ) !== $term_id || ! current_user_can( 'edit_term', $term_id ) ) return; // phpcs:ignore
        sw_seo_object_save( 'term', $term_id );
    } );
}

/* ── 설정 화면 (테마 설정 → SEO) ──────────────────────────── */

/** 페이지 => [ 제목, 안내, 필드 ] */
function sw_seo_pages() {
    return array(
        'meta'   => array( '메타태그', '홈 화면의 값입니다. 글·페이지는 편집 화면의 SEO 상자에서, 카테고리·태그는 각 편집 화면에서 따로 정합니다.', array(
            'home_title' => array( 'text', '홈 검색 제목' ),
            'home_desc'  => array( 'textarea', '홈 설명', '비우면 사이트 태그라인을 씁니다.' ),
        ) ),
        'robots' => array( '로봇 접근', '검색 결과 화면은 워드프레스가 이미 색인에서 제외합니다.', array(
            'blog_public'    => array( 'check', '검색엔진 공개', '검색엔진의 색인을 허용', 'core' ),
            'noindex_tag'    => array( 'check', '태그 목록', '색인에서 제외' ),
            'noindex_author' => array( 'check', '작성자 목록', '색인에서 제외' ),
            'noindex_date'   => array( 'check', '날짜별 목록', '색인에서 제외' ),
            'noindex_paged'  => array( 'check', '2페이지 이후 목록', '색인에서 제외' ),
            'block_ai'       => array( 'check', 'AI 수집 로봇', 'robots.txt 에서 차단 (' . implode( ', ', SW_SEO_AI_BOTS ) . ')' ),
            'robots_extra'   => array( 'textarea', 'robots.txt 추가 규칙', '기본 규칙 뒤에 그대로 붙입니다.' ),
        ) ),
        'og'     => array( '오픈그래프', '카카오톡·페이스북·X 등에 공유될 때의 정보입니다.', array(
            'og_enable'    => array( 'check', '오픈그래프', '태그 출력' ),
            'og_site_name' => array( 'text', '사이트 이름', '비우면 사이트 제목을 씁니다.' ),
            'og_image'     => array( 'image', '기본 공유 이미지', '대표 이미지가 없을 때 씁니다. 1200×630 권장. 비우면 사이트 아이콘.' ),
            'twitter_site' => array( 'text', 'X(트위터) 계정', '@ 를 포함해 입력합니다.' ),
            'fb_app_id'    => array( 'text', '페이스북 앱 ID' ),
        ) ),
        'feeds'  => array( 'RSS·사이트맵', '', array(
            'rss_use_excerpt' => array( 'select', 'RSS 본문', '', 'core', array( '1' => '요약만', '0' => '전문' ) ),
            'posts_per_rss'   => array( 'number', 'RSS 글 수', '1~100', 'core' ),
            'rss_image'       => array( 'check', 'RSS 대표 이미지', '항목에 이미지 포함' ),
            'sm_enable'       => array( 'check', '사이트맵', 'XML 사이트맵 제공' ),
            'sm_page'         => array( 'check', '페이지', '사이트맵에 포함' ),
            'sm_category'     => array( 'check', '카테고리', '사이트맵에 포함' ),
            'sm_post_tag'     => array( 'check', '태그', '사이트맵에 포함' ),
            'sm_users'        => array( 'check', '작성자', '사이트맵에 포함 (작성자 주소에 계정 이름이 드러납니다)' ),
        ) ),
    );
}

function sw_seo_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $pages   = sw_seo_pages();
    $current = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'meta'; // phpcs:ignore
    if ( ! isset( $pages[ $current ] ) ) $current = 'meta';
    list( $title, $desc, $fields ) = $pages[ $current ];
    $base = admin_url( 'admin.php?page=' . SW_SETTINGS_SLUG . '&tab=seo' );
    ?>
    <p><?php foreach ( $pages as $id => $page ) : ?>
        <a class="button<?php echo $id === $current ? ' button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'section', $id, $base ) ); ?>"><?php echo esc_html( $page[0] ); ?></a>
    <?php endforeach; ?></p>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sw-settings-form">
        <input type="hidden" name="action" value="sw_save_seo">
        <input type="hidden" name="section" value="<?php echo esc_attr( $current ); ?>">
        <?php wp_nonce_field( 'sw_save_seo' ); ?>
        <div class="sw-card">
            <h2><?php echo esc_html( $title ); ?></h2>
            <p class="sw-card__desc"><?php echo esc_html( $desc ); ?>
                <?php if ( 'robots' === $current ) : ?><a href="<?php echo esc_url( home_url( '/robots.txt' ) ); ?>" target="_blank">robots.txt 보기</a><?php endif; ?>
                <?php if ( 'feeds' === $current ) : ?><a href="<?php echo esc_url( get_feed_link() ); ?>" target="_blank">RSS 보기</a> · <a href="<?php echo esc_url( home_url( '/wp-sitemap.xml' ) ); ?>" target="_blank">사이트맵 보기</a><?php endif; ?>
            </p>
            <table class="form-table" role="presentation">
            <?php foreach ( $fields as $key => $f ) :
                $type  = $f[0];
                $help  = $f[2] ?? '';
                $value = 'core' === ( $f[3] ?? '' ) ? get_option( $key ) : sw_seo( $key );
                $name  = 'sw_seo[' . $key . ']';
                ?>
                <tr><th scope="row"><?php echo esc_html( $f[1] ); ?></th><td>
                <?php if ( 'check' === $type ) : ?>
                    <input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0">
                    <label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( (int) $value, 1 ); ?>> <?php echo esc_html( $help ); ?></label>
                <?php else : ?>
                    <?php if ( 'textarea' === $type ) : ?>
                        <textarea name="<?php echo esc_attr( $name ); ?>" rows="4" class="large-text"><?php echo esc_textarea( $value ); ?></textarea>
                    <?php elseif ( 'select' === $type ) : ?>
                        <select name="<?php echo esc_attr( $name ); ?>"><?php foreach ( $f[4] as $k => $label ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( (string) $value, (string) $k ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
                    <?php elseif ( 'image' === $type ) : sw_settings_image_field( $name, 'sw-seo-' . $key, (string) $value ); ?>
                    <?php else : ?>
                        <input type="<?php echo 'number' === $type ? 'number' : 'text'; ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" class="<?php echo 'number' === $type ? 'small-text' : 'regular-text'; ?>">
                    <?php endif; ?>
                    <?php if ( $help ) : ?><p class="description"><?php echo esc_html( $help ); ?></p><?php endif; ?>
                <?php endif; ?>
                </td></tr>
            <?php endforeach; ?>
            </table>
        </div>
        <?php submit_button( '설정 저장' ); ?>
    </form>
    <?php
}

add_action( 'admin_post_sw_save_seo', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( '권한이 없습니다.', '', array( 'response' => 403 ) );
    check_admin_referer( 'sw_save_seo' );
    $pages   = sw_seo_pages();
    $section = sanitize_key( $_POST['section'] ?? '' );
    if ( ! isset( $pages[ $section ] ) ) wp_die( '잘못된 요청입니다.' );
    $input = (array) wp_unslash( $_POST['sw_seo'] ?? array() ); // phpcs:ignore — 아래에서 sanitize
    $saved = (array) get_option( SW_SEO_OPTION, array() );
    foreach ( $pages[ $section ][2] as $key => $f ) {
        if ( ! isset( $input[ $key ] ) ) continue;
        $raw = $input[ $key ];
        switch ( $f[0] ) {
            case 'check':    $value = $raw ? 1 : 0; break;
            case 'number':   $value = min( 100, max( 1, (int) $raw ) ); break;
            case 'select':   $value = isset( $f[4][ $raw ] ) ? $raw : array_key_first( $f[4] ); break;
            case 'image':    $value = esc_url_raw( $raw ); break;
            case 'textarea': $value = sanitize_textarea_field( $raw ); break;
            default:         $value = sanitize_text_field( $raw );
        }
        if ( 'core' === ( $f[3] ?? '' ) ) update_option( $key, $value );
        else $saved[ $key ] = $value;
    }
    update_option( SW_SEO_OPTION, $saved );
    if ( function_exists( 'wp_cache_clear_cache' ) ) wp_cache_clear_cache();
    set_transient( 'sw_settings_notice_' . get_current_user_id(), array( 'errors' => array() ), MINUTE_IN_SECONDS );
    wp_safe_redirect( admin_url( 'admin.php?page=' . SW_SETTINGS_SLUG . '&tab=seo&section=' . $section ) );
    exit;
} );
