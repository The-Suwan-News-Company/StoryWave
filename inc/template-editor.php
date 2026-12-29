<?php
/**
 * 템플릿 편집 (테마 설정 → 템플릿 편집)
 *
 * - 템플릿은 sw_template 글 유형에 블록으로 저장하고, 레이아웃 스킨별로 관리한다.
 * - 종류(메인·헤더·싱글·검색)마다 하나만 '적용'할 수 있다. 적용한 템플릿이 없으면 기존 PHP 화면이 그대로 나온다.
 * - sw/original 블록은 "기존 화면의 해당 구역" 자리다. 그 앞뒤에 블록을 넣거나 순서를 바꾸고 뺄 수 있다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const SW_TPL_TYPE   = 'sw_template';
const SW_TPL_ACTIVE = 'sw_tpl_active';     // [ 스킨 ][ 종류 ] => 글 ID
const SW_TPL_PAGE   = 'sw-templates';

function sw_tpl_types() {
    return array( 'main' => '메인 템플릿', 'header' => '헤더 템플릿', 'single' => '싱글 템플릿', 'search' => '검색 템플릿' );
}

/** 템플릿에 넣을 수 있는 기존 화면 구역 */
function sw_tpl_parts( $type, $skin ) {
    if ( 'header' === $type ) return array( 'header' => '기존 헤더 전체' );
    if ( 'main' === $type && 'ailab' === $skin ) {
        return array(
            'latest' => '최신 뉴스', 'viewed' => '지금 많이 읽는 뉴스', 'reacted' => '독자 반응 뉴스', 'interest' => '내 관심사 뉴스',
            'ad' => '상단 광고', 'hot' => '인터넷 핫이슈', 'most' => '많이 본 뉴스', 'ai' => 'AI 요약 뉴스', 'cats' => '분야별 뉴스', 'bottom' => '공지사항·오류 제보',
        );
    }
    return array( 'content' => '기존 본문 전체' );
}

function sw_tpl_skin() {
    return (string) get_theme_mod( 'sw_layout_style', 'swn-style' );
}

function sw_tpl_active_id( $type, $skin = null ) {
    $map  = (array) get_option( SW_TPL_ACTIVE, array() );
    $skin = $skin ?? sw_tpl_skin();
    $id   = (int) ( $map[ $skin ][ $type ] ?? 0 );
    return $id && 'publish' === get_post_status( $id ) && SW_TPL_TYPE === get_post_type( $id ) ? $id : 0;
}

function sw_tpl_set_active( $type, $id, $skin ) {
    $map = (array) get_option( SW_TPL_ACTIVE, array() );
    if ( $id ) $map[ $skin ][ $type ] = (int) $id;
    else unset( $map[ $skin ][ $type ] );
    update_option( SW_TPL_ACTIVE, $map );
    sw_tpl_purge();
}

function sw_tpl_purge() {
    if ( function_exists( 'wp_cache_clear_cache' ) ) wp_cache_clear_cache();
}
add_action( 'save_post_' . SW_TPL_TYPE, 'sw_tpl_purge' );

function sw_tpl_create( $type, $skin ) {
    $blocks = '';
    foreach ( array_keys( sw_tpl_parts( $type, $skin ) ) as $part ) {
        $blocks .= '<!-- wp:sw/original ' . wp_json_encode( array( 'part' => $part ) ) . " /-->\n\n";
    }
    return wp_insert_post( array(
        'post_type'    => SW_TPL_TYPE,
        'post_status'  => 'publish',
        'post_title'   => sw_tpl_types()[ $type ] . ' ' . wp_date( 'Y-m-d H:i' ),
        'post_content' => $blocks,
        'meta_input'   => array( '_sw_tpl_type' => $type, '_sw_tpl_skin' => $skin ),
    ) );
}

/* ── 글 유형 · 블록 ───────────────────────────────────────── */

add_action( 'init', function () {
    $cap = 'manage_options';
    register_post_type( SW_TPL_TYPE, array(
        'labels'       => array( 'name' => '템플릿', 'singular_name' => '템플릿', 'edit_item' => '템플릿 편집' ),
        'public'       => false,
        'show_ui'      => true,
        'show_in_menu' => false,
        'show_in_rest' => true,
        'supports'     => array( 'title', 'editor', 'revisions' ),
        'map_meta_cap' => true,
        'capabilities' => array_fill_keys( array( 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ), $cap ),
    ) );
    register_block_type( 'sw/original', array(
        'api_version'     => 3,
        'attributes'      => array( 'part' => array( 'type' => 'string', 'default' => 'content' ) ),
        'render_callback' => function ( $attr ) {
            return '<!--sw-original:' . sanitize_key( $attr['part'] ) . '-->';
        },
    ) );
} );

add_action( 'enqueue_block_editor_assets', function () {
    $post = get_post();
    if ( ! $post || SW_TPL_TYPE !== $post->post_type ) return;
    $type = get_post_meta( $post->ID, '_sw_tpl_type', true ) ?: 'main';
    $skin = get_post_meta( $post->ID, '_sw_tpl_skin', true ) ?: sw_tpl_skin();
    $url  = home_url( '/' );
    if ( 'single' === $type ) {
        $latest = get_posts( array( 'numberposts' => 1 ) );
        if ( $latest ) $url = get_permalink( $latest[0] );
    } elseif ( 'search' === $type ) {
        $url = add_query_arg( 's', '뉴스', $url );
    }
    $file = get_template_directory() . '/assets/js/template-block.js';
    wp_enqueue_script( 'sw-template-block', get_template_directory_uri() . '/assets/js/template-block.js', array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components' ), filemtime( $file ), true );
    wp_localize_script( 'sw-template-block', 'swTpl', array(
        'parts'   => sw_tpl_parts( $type, $skin ),
        'preview' => add_query_arg( 'sw_tpl_preview', 1, $url ),
        'back'    => add_query_arg( array( 'page' => SW_TPL_PAGE ), admin_url( 'admin.php' ) ),
    ) );
} );

/* ── 화면 적용 ────────────────────────────────────────────── */

// 헤더 구역: wp_body_open ~ header.php 끝(sw_header_end). 본문 구역: 그 뒤 ~ get_footer().
add_action( 'get_header', function () { $GLOBALS['sw_tpl_marking'] = ! empty( $GLOBALS['sw_tpl_wrapping'] ); } );
function sw_tpl_mark( $mark ) {
    if ( ! empty( $GLOBALS['sw_tpl_marking'] ) ) echo '<!--' . $mark . '-->';
}
add_action( 'wp_body_open', function () { sw_tpl_mark( 'sw-part:header' ); }, PHP_INT_MAX );
add_action( 'sw_header_end', function () { sw_tpl_mark( '/sw-part:header' ); sw_tpl_mark( 'sw-part:content' ); } );
add_action( 'get_footer', function () { sw_tpl_mark( '/sw-part:content' ); } );
add_action( 'sw_tpl_section', function ( $key ) { sw_tpl_mark( 'sw-sec:' . $key ); } );

function sw_tpl_is_preview() {
    return isset( $_GET['sw_tpl_preview'] ) && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification
}

function sw_tpl_content_type() {
    if ( is_search() ) return 'search';
    if ( is_singular( 'post' ) ) return 'single';
    if ( ( is_home() || is_front_page() ) && ! is_paged() ) return 'main';
    return '';
}

add_filter( 'template_include', function ( $template ) {
    if ( is_feed() || is_embed() ) return $template;
    $type = sw_tpl_content_type();
    $ids  = array( 'header' => sw_tpl_active_id( 'header' ), 'content' => $type ? sw_tpl_active_id( $type ) : 0 );
    if ( ! sw_tpl_is_preview() && ! array_filter( $ids ) ) return $template; // 적용한 템플릿이 없으면 손대지 않는다.

    $GLOBALS['sw_tpl_wrapping'] = array( 'template' => $template, 'ids' => $ids );
    return get_template_directory() . '/inc/template-render.php';
}, PHP_INT_MAX );

/** 블록을 HTML 로. wp_head 보다 먼저 불러야 블록 스타일이 함께 실린다. */
function sw_tpl_render_blocks( $id ) {
    return $id ? do_shortcode( do_blocks( get_post_field( 'post_content', $id ) ) ) : null;
}

/** <!--open--> 와 <!--close--> 사이(표시 포함)를 찾아 [시작, 길이, 안쪽] 반환 */
function sw_tpl_region( $html, $open, $close ) {
    $a = strpos( $html, "<!--$open-->" );
    if ( false === $a ) return null;
    $from = $a + strlen( "<!--$open-->" );
    $b    = strpos( $html, "<!--$close-->", $from );
    if ( false === $b ) return null;
    return array( $a, $b + strlen( "<!--$close-->" ) - $a, substr( $html, $from, $b - $from ) );
}

function sw_tpl_fill( $rendered, array $originals ) {
    return preg_replace_callback( '/<!--sw-original:([a-z0-9_-]+)-->/', function ( $m ) use ( $originals ) {
        return $originals[ $m[1] ] ?? '';
    }, $rendered );
}

function sw_tpl_apply( $html, $header, $content ) {
    if ( null !== $content ) {
        $secs = sw_tpl_region( $html, 'sw-sec:begin', 'sw-sec:end' );
        if ( $secs ) {
            // 구역 표시가 있는 스킨(AI랩 메인): 컨테이너는 두고 안쪽만 템플릿으로 바꾼다.
            $bits      = preg_split( '/<!--sw-sec:([a-z]+)-->/', $secs[2], -1, PREG_SPLIT_DELIM_CAPTURE );
            $originals = array( 'content' => $secs[2] );
            for ( $i = 1; $i < count( $bits ); $i += 2 ) $originals[ $bits[ $i ] ] = $bits[ $i + 1 ];
            $html = substr_replace( $html, sw_tpl_fill( $content, $originals ), $secs[0], $secs[1] );
        } elseif ( $region = sw_tpl_region( $html, 'sw-part:content', '/sw-part:content' ) ) {
            $html = substr_replace( $html, sw_tpl_fill( $content, array( 'content' => $region[2] ) ), $region[0], $region[1] );
        }
    }
    if ( null !== $header && ( $region = sw_tpl_region( $html, 'sw-part:header', '/sw-part:header' ) ) ) {
        $html = substr_replace( $html, sw_tpl_fill( $header, array( 'header' => $region[2] ) ), $region[0], $region[1] );
    }
    return preg_replace( '#<!--/?sw-(?:part|sec):[a-z]+-->#', '', $html );
}

/* ── 메인 화면의 '밀어서 편집' 버튼 (관리자 전용) ──────────── */

add_action( 'wp_body_open', function () {
    if ( ! current_user_can( 'manage_options' ) || 'main' !== sw_tpl_content_type() || sw_tpl_is_preview() || sw_preview_in_frame() ) return;
    $url = wp_nonce_url( admin_url( 'admin-post.php?action=sw_tpl_edit_main' ), 'sw_tpl_edit_main' );
    ?>
    <div class="sw-swipe-edit" data-url="<?php echo esc_url( $url ); ?>">
        <div class="sw-swipe-edit__track">
            <span class="sw-swipe-edit__label">밀어서 편집</span>
            <button type="button" class="sw-swipe-edit__knob" aria-label="메인 템플릿 편집 (오른쪽으로 밀거나 Enter)"><?php echo sw_svg( 'edit' ); ?></button>
        </div>
    </div>
    <style>
        .sw-swipe-edit{position:fixed;left:16px;bottom:48px;z-index:9990;line-height:1}
        .sw-swipe-edit__track{position:relative;width:150px;height:30px;border-radius:999px;background:#1e293b;box-shadow:0 4px 14px rgba(0,0,0,.3);overflow:hidden;user-select:none}
        .sw-swipe-edit__label{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;padding-left:24px;font-size:11px;color:#cbd5e1;pointer-events:none}
        .sw-swipe-edit__knob{position:absolute;top:3px;left:3px;width:24px;height:24px;border:0;border-radius:50%;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;cursor:grab;touch-action:none;padding:0;font-size:12px}
    </style>
    <script>
    (function () {
        var box = document.querySelector('.sw-swipe-edit'), track = box.firstElementChild, knob = box.querySelector('.sw-swipe-edit__knob');
        var start = null, x = 0;
        function max() { return track.clientWidth - knob.offsetWidth - 6; }
        function set(v) { x = Math.max(0, Math.min(max(), v)); knob.style.transform = 'translateX(' + x + 'px)'; }
        function go() { set(max()); location.href = box.dataset.url; }
        knob.addEventListener('pointerdown', function (e) { start = e.clientX - x; knob.setPointerCapture(e.pointerId); knob.style.transition = ''; });
        knob.addEventListener('pointermove', function (e) { if (start !== null) set(e.clientX - start); });
        function end() { if (start === null) return; start = null; if (x >= max() * 0.85) go(); else { knob.style.transition = 'transform .2s'; set(0); } }
        knob.addEventListener('pointerup', end);
        knob.addEventListener('pointercancel', end);
        knob.addEventListener('click', function (e) { if (e.detail === 0) go(); }); // 키보드
        window.addEventListener('pageshow', function () { set(0); });
    })();
    </script>
    <?php
}, 0 );

add_action( 'admin_post_sw_tpl_edit_main', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( '권한이 없습니다.', '', array( 'response' => 403 ) );
    check_admin_referer( 'sw_tpl_edit_main' );
    $skin = sw_tpl_skin();
    $id   = sw_tpl_active_id( 'main' );
    if ( ! $id ) { // 기존 화면과 같은 구성으로 만들어 바로 적용한다.
        $id = sw_tpl_create( 'main', $skin );
        sw_tpl_set_active( 'main', $id, $skin );
    }
    wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . (int) $id ) );
    exit;
} );

/* ── 관리 화면 ────────────────────────────────────────────── */

add_action( 'admin_menu', function () {
    add_submenu_page( SW_SETTINGS_SLUG, '템플릿 편집', '템플릿 편집', 'manage_options', SW_TPL_PAGE, 'sw_tpl_admin_page' );
}, 11 );

function sw_tpl_action_url( $do, array $args = array() ) {
    return wp_nonce_url( add_query_arg( array( 'action' => 'sw_tpl', 'do' => $do ) + $args, admin_url( 'admin-post.php' ) ), 'sw_tpl' );
}

add_action( 'admin_post_sw_tpl', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( '권한이 없습니다.', '', array( 'response' => 403 ) );
    check_admin_referer( 'sw_tpl' );
    $do   = sanitize_key( $_GET['do'] ?? '' );
    $id   = absint( $_GET['id'] ?? 0 );
    $skin = sw_tpl_skin();
    $view = '';
    if ( 'new' === $do ) {
        $type = sanitize_key( $_GET['type'] ?? '' );
        if ( isset( sw_tpl_types()[ $type ] ) ) {
            wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . (int) sw_tpl_create( $type, $skin ) ) );
            exit;
        }
    } elseif ( 'empty' === $do ) {
        foreach ( sw_tpl_query( $skin, 'trash' ) as $p ) wp_delete_post( $p->ID, true );
        $view = 'trash';
    } elseif ( $id && SW_TPL_TYPE === get_post_type( $id ) ) {
        $type  = get_post_meta( $id, '_sw_tpl_type', true );
        $pskin = get_post_meta( $id, '_sw_tpl_skin', true );
        if ( 'activate' === $do && 'publish' === get_post_status( $id ) ) {
            sw_tpl_set_active( $type, $id, $pskin );
        } elseif ( 'deactivate' === $do ) {
            sw_tpl_set_active( $type, 0, $pskin );
        } elseif ( 'trash' === $do ) {
            if ( sw_tpl_active_id( $type, $pskin ) === $id ) sw_tpl_set_active( $type, 0, $pskin );
            wp_trash_post( $id );
        } elseif ( 'restore' === $do ) {
            wp_untrash_post( $id );
            $view = 'trash';
        } elseif ( 'delete' === $do && 'trash' === get_post_status( $id ) ) {
            wp_delete_post( $id, true );
            $view = 'trash';
        }
    }
    wp_safe_redirect( add_query_arg( array( 'page' => SW_TPL_PAGE, 'view' => $view ?: false ), admin_url( 'admin.php' ) ) );
    exit;
} );

// 휴지통에서 복원하면 (초안이 아니라) 원래 상태로 되돌린다.
add_filter( 'wp_untrash_post_status', function ( $status, $post_id, $previous ) {
    return SW_TPL_TYPE === get_post_type( $post_id ) ? $previous : $status;
}, 10, 3 );

function sw_tpl_query( $skin, $status ) {
    return get_posts( array( 'post_type' => SW_TPL_TYPE, 'post_status' => $status, 'numberposts' => -1, 'orderby' => 'modified', 'meta_key' => '_sw_tpl_skin', 'meta_value' => $skin ) );
}

function sw_tpl_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $skin  = sw_tpl_skin();
    $trash = sw_tpl_query( $skin, 'trash' );
    $view  = 'trash' === ( $_GET['view'] ?? '' ) ? 'trash' : 'list'; // phpcs:ignore WordPress.Security.NonceVerification
    $base  = admin_url( 'admin.php?page=' . SW_TPL_PAGE );
    $link  = function ( $url, $text, $confirm = '' ) {
        return '<a href="' . esc_url( $url ) . '"' . ( $confirm ? ' onclick="return confirm(\'' . esc_js( $confirm ) . '\')"' : '' ) . '>' . esc_html( $text ) . '</a>';
    };
    ?>
    <div class="wrap">
        <h1>템플릿 편집</h1>
        <p>현재 레이아웃 스킨 <code><?php echo esc_html( $skin ); ?></code> 의 템플릿입니다. '적용 중'인 템플릿을 저장하면 사이트에 바로 반영됩니다.</p>
        <nav class="nav-tab-wrapper">
            <a class="nav-tab<?php echo 'list' === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( $base ); ?>">템플릿 목록</a>
            <a class="nav-tab<?php echo 'trash' === $view ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( $base . '&view=trash' ); ?>">휴지통 (<?php echo count( $trash ); ?>)</a>
        </nav>
        <?php if ( 'trash' === $view ) : ?>
            <p>휴지통의 템플릿은 <?php echo (int) EMPTY_TRASH_DAYS; ?>일이 지나면 워드프레스가 자동으로 영구 삭제합니다.</p>
            <table class="widefat striped">
                <thead><tr><th>이름</th><th>종류</th><th>삭제 시각</th><th>작업</th></tr></thead>
                <tbody>
                <?php if ( ! $trash ) : ?><tr><td colspan="4">휴지통이 비어 있습니다.</td></tr><?php endif; ?>
                <?php foreach ( $trash as $p ) : ?>
                    <tr>
                        <td><?php echo esc_html( $p->post_title ?: '(제목 없음)' ); ?></td>
                        <td><?php echo esc_html( sw_tpl_types()[ get_post_meta( $p->ID, '_sw_tpl_type', true ) ] ?? '' ); ?></td>
                        <td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) get_post_meta( $p->ID, '_wp_trash_meta_time', true ) ) ); ?></td>
                        <td><?php echo $link( sw_tpl_action_url( 'restore', array( 'id' => $p->ID ) ), '복원' ) . ' | ' . $link( sw_tpl_action_url( 'delete', array( 'id' => $p->ID ) ), '영구 삭제', '영구 삭제하면 되돌릴 수 없습니다. 삭제할까요?' ); // phpcs:ignore ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ( $trash ) : ?><p><?php echo $link( sw_tpl_action_url( 'empty' ), '휴지통 비우기', '휴지통의 템플릿을 모두 영구 삭제할까요?' ); // phpcs:ignore ?></p><?php endif; ?>
        <?php else :
            $all = sw_tpl_query( $skin, array( 'publish', 'draft', 'pending', 'private', 'future' ) );
            foreach ( sw_tpl_types() as $type => $label ) :
                $active = sw_tpl_active_id( $type, $skin );
                $rows   = array_filter( $all, function ( $p ) use ( $type ) { return get_post_meta( $p->ID, '_sw_tpl_type', true ) === $type; } );
                ?>
                <h2><?php echo esc_html( $label ); ?> <a class="page-title-action" href="<?php echo esc_url( sw_tpl_action_url( 'new', array( 'type' => $type ) ) ); ?>">새 템플릿</a></h2>
                <table class="widefat striped">
                    <thead><tr><th style="width:40%">이름</th><th>상태</th><th>수정 시각</th><th>작업</th></tr></thead>
                    <tbody>
                    <?php if ( ! $rows ) : ?><tr><td colspan="4">템플릿이 없습니다. 기존 화면이 그대로 표시됩니다.</td></tr><?php endif; ?>
                    <?php foreach ( $rows as $p ) : $edit = admin_url( 'post.php?action=edit&post=' . $p->ID ); ?>
                        <tr>
                            <td><strong><?php echo $link( $edit, $p->post_title ?: '(제목 없음)' ); // phpcs:ignore ?></strong></td>
                            <td><?php echo $active === $p->ID ? '<strong>적용 중</strong>' : ( 'publish' === $p->post_status ? '대기' : '임시글' ); ?></td>
                            <td><?php echo esc_html( get_the_modified_date( 'Y-m-d H:i', $p ) ); ?></td>
                            <td><?php
                                $acts = array( $link( $edit, '편집' ) );
                                if ( $active === $p->ID ) $acts[] = $link( sw_tpl_action_url( 'deactivate', array( 'id' => $p->ID ) ), '적용 해제' );
                                elseif ( 'publish' === $p->post_status ) $acts[] = $link( sw_tpl_action_url( 'activate', array( 'id' => $p->ID ) ), '적용' );
                                $acts[] = $link( sw_tpl_action_url( 'trash', array( 'id' => $p->ID ) ), '휴지통으로', $active === $p->ID ? '적용 중인 템플릿입니다. 휴지통으로 옮기면 기존 화면으로 돌아갑니다.' : '' );
                                echo implode( ' | ', $acts ); // phpcs:ignore
                            ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endforeach;
        endif; ?>
    </div>
    <?php
}
