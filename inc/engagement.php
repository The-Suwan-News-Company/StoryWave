<?php
/**
 * 독자 반응 기능: 많이 본 뉴스 랭킹(조회·반응·공유) · 인기 검색어 · 기자 순위 · 공유 수 집계.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** 많이 본 뉴스 가중치 — 조회수 · 기사 반응 · 공유 (합계 1) */
define( 'SW_HOT_WEIGHT_VIEWS',     0.4 );
define( 'SW_HOT_WEIGHT_REACTIONS', 0.5 );
define( 'SW_HOT_WEIGHT_SHARES',    0.1 );

/**
 * 많이 본 뉴스 목록 (상위 5개) — 모든 스킨의 "많이 본 뉴스/기사" 위젯 공용
 *
 *  engagement = 0.4 × 조회수/최대조회수 + 0.5 × 반응수/최대반응수 + 0.1 × 공유수/최대공유수
 *  score      = engagement / (t + 2)^g
 *    각 지표는 후보군(최근 90일) 내 최댓값으로 나눠 0~1로 정규화 — 단위가 다른 지표를 비율대로 합산
 *    t : 발행 후 경과 시간(시간 단위), g : gravity 1.8 (해커뉴스 랭킹 공식의 시간 감쇠)
 *  결과는 10분 Transient 캐시에 저장해 DB 부하를 최소화.
 *
 * @return array[] [ 'title', 'url', 'views' ] 목록
 */
function sw_hot_news_list() {
    $cache_key = 'sw_hot_news_v3';
    $list      = get_transient( $cache_key );
    if ( $list !== false ) {
        return $list;
    }

    $gravity = 1.8;
    $now     = time();
    $pool    = new WP_Query( [
        'post_type'              => 'post', /* StoryWave 게시판(sw_post) 제외, WP 기사만 */
        'post_status'            => 'publish',
        'posts_per_page'         => 200,
        'date_query'             => [ [ 'after' => '90 days ago' ] ],
        'no_found_rows'          => true,   // COUNT(*) 생략으로 속도 향상
        'update_post_meta_cache' => true,   // 메타 일괄 로드 (쿼리 1회)
        'update_post_term_cache' => false,
    ] );

    $metrics = [];
    $max     = [ 'views' => 0, 'reactions' => 0, 'shares' => 0 ];
    foreach ( $pool->posts as $p ) {
        $rx = get_post_meta( $p->ID, 'sw_reactions', true );
        $m  = [
            'views'     => (int) get_post_meta( $p->ID, 'sw_post_views', true ),
            'reactions' => is_array( $rx ) ? (int) array_sum( $rx ) : 0,
            'shares'    => (int) get_post_meta( $p->ID, 'sw_shares', true ),
            'hours'     => max( 0, ( $now - strtotime( $p->post_date_gmt ) ) / 3600 ),
        ];
        foreach ( $max as $k => $v ) {
            $max[ $k ] = max( $v, $m[ $k ] );
        }
        $metrics[ $p->ID ] = $m;
    }
    wp_reset_postdata();

    $scored = [];
    foreach ( $metrics as $id => $m ) {
        $engagement = ( $max['views']     ? SW_HOT_WEIGHT_VIEWS     * $m['views']     / $max['views']     : 0 )
                    + ( $max['reactions'] ? SW_HOT_WEIGHT_REACTIONS * $m['reactions'] / $max['reactions'] : 0 )
                    + ( $max['shares']    ? SW_HOT_WEIGHT_SHARES    * $m['shares']    / $max['shares']    : 0 );
        $scored[ $id ] = $engagement / pow( $m['hours'] + 2, $gravity );
    }
    arsort( $scored );

    $list = [];
    foreach ( array_slice( array_keys( $scored ), 0, 5 ) as $id ) {
        $list[] = [
            'title' => get_the_title( $id ),
            'url'   => get_permalink( $id ),
            'views' => number_format( $metrics[ $id ]['views'] ),
        ];
    }
    set_transient( $cache_key, $list, 10 * MINUTE_IN_SECONDS );
    return $list;
}

// 인기 검색어 — option 'sw_search_log' : [ 'Y-m-d' => [ '키워드' => 횟수 ] ]
// 페이지 캐시(WP Super Cache)로 검색 결과 페이지가 PHP를 거치지 않을 수 있어
// 결과가 있는 검색 페이지에서 admin-ajax.php로 집계 요청을 보낸다.
// 같은 브라우저의 같은 키워드는 하루 1회만 집계, 최근 7일 합산으로 순위 산정.
// ─────────────────────────────────────────────────────────────
define( 'SW_SEARCH_LOG_DAYS', 7 );
define( 'SW_SEARCH_LOG_MAX_PER_DAY', 300 ); // 하루 저장 키워드 상한 (스팸성 키워드 폭주 방지)

/** 검색어 정규화 — 공백 정리 · 소문자화 · 길이 제한. 부적합하면 '' */
function sw_normalize_search_keyword( $kw ) {
    $kw = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $kw ) ) );
    $kw = mb_strtolower( $kw, 'UTF-8' );
    $len = mb_strlen( $kw, 'UTF-8' );
    if ( $len < 2 || $len > 30 ) return '';
    if ( preg_match( '#https?://|www\.|[<>{}\[\]@]#i', $kw ) ) return '';
    return $kw;
}

function sw_track_search() {
    $kw = sw_normalize_search_keyword( wp_unslash( $_POST['keyword'] ?? '' ) );
    if ( $kw === '' ) {
        wp_send_json_error( [ 'message' => 'invalid' ] );
    }

    $cookie_name = 'sw_kw_' . md5( $kw );
    if ( isset( $_COOKIE[ $cookie_name ] ) ) {
        wp_send_json_success( [ 'counted' => false ] );
    }

    // 실제로 결과가 있는 검색어만 집계 (임의 문자열 주입 방지)
    $hit = new WP_Query( [
        's'                      => $kw,
        'post_type'              => 'post',
        'post_status'            => 'publish',
        'posts_per_page'         => 1,
        'fields'                 => 'ids',
        'no_found_rows'          => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ] );
    if ( ! $hit->posts ) {
        wp_send_json_success( [ 'counted' => false ] );
    }

    setcookie( $cookie_name, '1', time() + DAY_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN );

    $log   = get_option( 'sw_search_log', [] );
    $log   = is_array( $log ) ? $log : [];
    $today = current_time( 'Y-m-d' );
    $day   = $log[ $today ] ?? [];

    if ( isset( $day[ $kw ] ) || count( $day ) < SW_SEARCH_LOG_MAX_PER_DAY ) {
        $day[ $kw ]    = (int) ( $day[ $kw ] ?? 0 ) + 1;
        $log[ $today ] = $day;
    }

    // 보관 기간이 지난 날짜 정리
    $cutoff = wp_date( 'Y-m-d', time() - ( SW_SEARCH_LOG_DAYS - 1 ) * DAY_IN_SECONDS );
    foreach ( array_keys( $log ) as $d ) {
        if ( $d < $cutoff ) unset( $log[ $d ] );
    }
    update_option( 'sw_search_log', $log, false );

    wp_send_json_success( [ 'counted' => true ] );
}
add_action( 'wp_ajax_sw_track_search', 'sw_track_search' );
add_action( 'wp_ajax_nopriv_sw_track_search', 'sw_track_search' );

/** 결과가 있는 검색 페이지 첫 페이지에서 집계 요청 전송 (편집자 이상 제외) */
add_action( 'wp_footer', function () {
    if ( ! is_search() || is_paged() || ! have_posts() ) return;
    if ( current_user_can( 'edit_posts' ) ) return;
    $kw = sw_normalize_search_keyword( get_search_query( false ) );
    if ( $kw === '' ) return;
    ?>
<script>
(function () {
    var body = new FormData();
    body.append('action', 'sw_track_search');
    body.append('keyword', <?php echo wp_json_encode( $kw ); ?>);
    fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: body, credentials: 'same-origin' }).catch(function () {});
})();
</script>
    <?php
} );

/**
 * 인기 검색어 목록 (상위 10개) — 최근 7일 집계, 10분 Transient 캐시
 *
 * @return array[] [ 'keyword', 'url', 'count' ] 목록
 */
function sw_popular_keywords_list() {
    $cache_key = 'sw_popular_keywords_v1';
    $list      = get_transient( $cache_key );
    if ( $list !== false ) {
        return $list;
    }

    $log    = get_option( 'sw_search_log', [] );
    $cutoff = wp_date( 'Y-m-d', time() - ( SW_SEARCH_LOG_DAYS - 1 ) * DAY_IN_SECONDS );
    $totals = [];
    foreach ( (array) $log as $d => $day ) {
        if ( $d < $cutoff || ! is_array( $day ) ) continue;
        foreach ( $day as $kw => $cnt ) {
            $totals[ $kw ] = ( $totals[ $kw ] ?? 0 ) + (int) $cnt;
        }
    }
    arsort( $totals );

    $list = [];
    foreach ( array_slice( $totals, 0, 10, true ) as $kw => $cnt ) {
        $kw     = (string) $kw; // 숫자 키워드는 정수 키로 저장됨
        $list[] = [
            'keyword' => $kw,
            'url'     => home_url( '/?s=' . rawurlencode( $kw ) ),
            'count'   => (int) $cnt,
        ];
    }
    set_transient( $cache_key, $list, 10 * MINUTE_IN_SECONDS );
    return $list;
}

/**
 * 인기 검색어 위젯 HTML (기본/SWN/NYT 스킨 — Tailwind 카드)
 *
 * @param string $extra_class 카드에 추가할 클래스 (예: 'mb-6')
 * @return string
 */
function sw_popular_keywords_widget_html( $extra_class = '' ) {
    $list = sw_popular_keywords_list();

    $html  = '<div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm ' . esc_attr( $extra_class ) . '">';
    $html .= '<h3 class="font-bold text-slate-800 border-b border-slate-900 pb-2 mb-4 flex items-center gap-2">인기 검색어';
    $html .= '<span class="ml-auto text-[10px] font-normal text-slate-400 tracking-wide">최근 7일</span></h3>';

    if ( ! $list ) {
        $html .= '<p class="text-sm text-slate-400 text-center py-4">아직 데이터가 없습니다.</p></div>';
        return $html;
    }

    $html .= '<ol class="grid grid-cols-2 gap-x-4 gap-y-2.5 text-sm">';
    foreach ( $list as $i => $item ) {
        $num_class = $i === 0 ? 'text-blue-600' : ( $i < 3 ? 'text-slate-500' : 'text-slate-400' );
        $html .= '<li class="flex items-center gap-2 min-w-0">';
        $html .= '<span class="font-black w-4 flex-shrink-0 text-right ' . $num_class . '">' . ( $i + 1 ) . '</span>';
        $html .= '<a href="' . esc_url( $item['url'] ) . '" class="text-slate-700 hover:text-blue-600 hover:underline truncate transition">' . esc_html( $item['keyword'] ) . '</a>';
        $html .= '</li>';
    }
    $html .= '</ol></div>';
    return $html;
}

/**
 * 엠버 저널 — 인기 검색어 위젯 본문 HTML
 *
 * @return string
 */
function sw_aj_popular_keywords_html() {
    $list = sw_popular_keywords_list();

    if ( ! $list ) {
        return '<p style="padding:0.75rem 1rem;font-size:0.8rem;color:#9ca3af;">아직 검색 데이터가 없습니다.</p>';
    }

    $html = '<ol class="aj-opinion-list">';
    foreach ( $list as $i => $item ) {
        $num_color = $i === 0 ? 'color:var(--aj-amber)' : ( $i === 1 ? 'color:#9ca3af' : 'color:#d1d5db' );
        $html .= '<li class="aj-opinion-item">';
        $html .= '<span class="aj-opinion-num" style="' . $num_color . '">' . ( $i + 1 ) . '</span>';
        $html .= '<div class="aj-opinion-text">';
        $html .= '<a href="' . esc_url( $item['url'] ) . '" class="aj-opinion-link">' . esc_html( $item['keyword'] ) . '</a>';
        $html .= '</div></li>';
    }
    $html .= '</ol>';
    return $html;
}

// 기자 순위 — 월(지난달 1일~말일) · 주(지난주 월~일) · 일(어제) 기간별
//  기간 내 발행한 기사를 기자별로 묶어 아래 지표를 합산 → 기자 간 최댓값으로 0~1 정규화 → 가중 합
//  공동 저자 기사는 각 저자에게 모두 반영.
// ─────────────────────────────────────────────────────────────
define( 'SW_RANK_WEIGHTS', [
    'posts'     => 0.4, // 작성 기사 수
    'views'     => 0.3, // 조회수
    'reactions' => 0.1, // 기사 반응
    'comments'  => 0.1, // 댓글
    'shares'    => 0.1, // 공유
] );

/**
 * 기자 순위 기간 정의 — 키 => [ 버튼 라벨, 시작 timestamp, 끝 timestamp(미포함), 집계기준 문구 ]
 * 모두 사이트 시간대 기준으로 직전에 끝난 기간
 *   월 : 지난달 1일 00:00 ~ 이번 달 1일 00:00
 *   주 : 지난주 월요일 00:00 ~ 이번 주 월요일 00:00
 *   일 : 어제 00:00 ~ 오늘 00:00
 */
function sw_reporter_rank_periods() {
    $tz         = wp_timezone();
    $this_month = new DateTimeImmutable( 'first day of this month midnight', $tz );
    $last_month = $this_month->modify( '-1 month' );
    $this_week  = new DateTimeImmutable( 'monday this week midnight', $tz );
    $last_week  = $this_week->modify( '-1 week' );
    $today      = new DateTimeImmutable( 'today', $tz );
    $yesterday  = $today->modify( '-1 day' );
    return [
        'month' => [ '월', $last_month->getTimestamp(), $this_month->getTimestamp(),
                     $last_month->format( 'Y.m.d' ) . ' ~ ' . $this_month->modify( '-1 day' )->format( 'Y.m.d' ) . ' (지난달)' ],
        'week'  => [ '주', $last_week->getTimestamp(), $this_week->getTimestamp(),
                     $last_week->format( 'Y.m.d' ) . ' ~ ' . $this_week->modify( '-1 day' )->format( 'Y.m.d' ) . ' (지난주)' ],
        'day'   => [ '일', $yesterday->getTimestamp(), $today->getTimestamp(),
                     $yesterday->format( 'Y.m.d' ) . ' (어제)' ],
    ];
}

/** 글 단위 합산 (공동 저자 지원, 기간 내 최신 2,000건) */
function sw_reporter_stats_by_post( array $periods ) {
    $since   = min( array_column( $periods, 1 ) );
    $pool    = new WP_Query( [
        'post_type'              => 'post', /* StoryWave 게시판(sw_post) 제외, WP 기사만 */
        'post_status'            => 'publish',
        'posts_per_page'         => 2000,
        'date_query'             => [ [ 'column' => 'post_date_gmt', 'after' => gmdate( 'Y-m-d H:i:s', $since ), 'inclusive' => true ] ],
        'no_found_rows'          => true,
        'update_post_meta_cache' => true,
        'update_post_term_cache' => false,
    ] );

    $profiles = []; // 기자 키 => [ name, url, avatar_html ]
    $stats    = array_fill_keys( array_keys( $periods ), [] );
    foreach ( $pool->posts as $p ) {
        $ts  = strtotime( $p->post_date_gmt . ' UTC' );
        $rx  = get_post_meta( $p->ID, 'sw_reactions', true );
        $m   = [
            'posts'     => 1,
            'views'     => (int) get_post_meta( $p->ID, 'sw_post_views', true ),
            'reactions' => is_array( $rx ) ? (int) array_sum( $rx ) : 0,
            'comments'  => (int) $p->comment_count,
            'shares'    => (int) get_post_meta( $p->ID, 'sw_shares', true ),
        ];
        foreach ( sw_get_post_authors( $p->ID, 64, 'sw-rk-avatar' ) as $a ) {
            $key = md5( $a['id'] . '|' . $a['name'] );
            if ( ! isset( $profiles[ $key ] ) ) {
                $profiles[ $key ] = [ 'name' => $a['name'], 'url' => $a['url'], 'avatar_html' => $a['avatar_html'] ];
            }
            foreach ( $periods as $pk => $pd ) {
                if ( $ts < $pd[1] || $ts >= $pd[2] ) continue;
                foreach ( $m as $k => $v ) {
                    $stats[ $pk ][ $key ][ $k ] = ( $stats[ $pk ][ $key ][ $k ] ?? 0 ) + $v;
                }
            }
        }
    }
    wp_reset_postdata();

    return [ $profiles, $stats ];
}

/** 작성자 단위 DB 합산 */
function sw_reporter_stats_by_sql( array $periods ) {
    global $wpdb;
    $profiles = [];
    $stats    = array_fill_keys( array_keys( $periods ), [] );
    foreach ( $periods as $pk => $pd ) {
        $range = [ gmdate( 'Y-m-d H:i:s', $pd[1] ), gmdate( 'Y-m-d H:i:s', $pd[2] ) ];
        $where = "p.post_type = 'post' AND p.post_status = 'publish' AND p.post_date_gmt >= %s AND p.post_date_gmt < %s";
        $rows  = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.post_author AS author, COUNT(*) AS posts, SUM(p.comment_count) AS comments,
                    SUM(COALESCE(v.meta_value, 0)) AS views, SUM(COALESCE(s.meta_value, 0)) AS shares
               FROM {$wpdb->posts} p
               LEFT JOIN (SELECT post_id, MAX(meta_value + 0) AS meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'sw_post_views' GROUP BY post_id) v ON v.post_id = p.ID
               LEFT JOIN (SELECT post_id, MAX(meta_value + 0) AS meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'sw_shares' GROUP BY post_id) s ON s.post_id = p.ID
              WHERE $where GROUP BY p.post_author",
            $range
        ) );
        foreach ( $rows as $r ) {
            $uid = (int) $r->author;
            $key = 'u' . $uid;
            $stats[ $pk ][ $key ] = [ 'posts' => (int) $r->posts, 'views' => (int) $r->views, 'reactions' => 0, 'comments' => (int) $r->comments, 'shares' => (int) $r->shares ];
            if ( ! isset( $profiles[ $key ] ) ) {
                $profiles[ $key ] = [
                    'name'        => (string) get_the_author_meta( 'display_name', $uid ),
                    'url'         => get_author_posts_url( $uid ),
                    'avatar_html' => get_avatar( $uid, 64, '', '', [ 'class' => 'sw-rk-avatar' ] ),
                ];
            }
        }
        $reactions = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.post_author AS author, m.meta_value AS rx FROM {$wpdb->posts} p
               JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'sw_reactions' WHERE $where",
            $range
        ) );
        foreach ( $reactions as $r ) {
            $key = 'u' . (int) $r->author;
            $rx  = maybe_unserialize( $r->rx );
            if ( isset( $stats[ $pk ][ $key ] ) && is_array( $rx ) ) $stats[ $pk ][ $key ]['reactions'] += (int) array_sum( $rx );
        }
    }
    return [ $profiles, $stats ];
}

/**
 * 기자 순위 (기간별 상위 5명) — 30분 Transient 캐시
 *
 * @return array [ 'month' => [...], 'week' => [...], 'day' => [...] ]
 *               각 항목: [ 'name', 'url', 'avatar_html', 'posts', 'views' ]
 */
function sw_reporter_rank_list() {
    $lang      = function_exists( 'pll_current_language' ) ? (string) pll_current_language() : '';
    $cache_key = 'sw_reporter_rank_v5_' . $lang . '_' . wp_date( 'Ymd' ); // 날짜가 바뀌면 즉시 새로 집계
    $ranks     = get_transient( $cache_key );
    if ( $ranks !== false ) {
        return $ranks;
    }

    $periods = sw_reporter_rank_periods();
    // 공동 저자 플러그인이 있으면 글마다 저자를 확인하고, 없으면 글이 많아도 빠짐없이 DB 에서 합산한다.
    if ( function_exists( 'get_coauthors' ) || class_exists( '\\Molongui\\Authorship\\Post' ) ) {
        list( $profiles, $stats ) = sw_reporter_stats_by_post( $periods );
    } else {
        list( $profiles, $stats ) = sw_reporter_stats_by_sql( $periods );
    }

    $ranks = [];
    foreach ( $stats as $pk => $rows ) {
        $max = array_fill_keys( array_keys( SW_RANK_WEIGHTS ), 0 );
        foreach ( $rows as $row ) {
            foreach ( $max as $k => $v ) $max[ $k ] = max( $v, $row[ $k ] );
        }
        $scored = [];
        foreach ( $rows as $key => $row ) {
            $s = 0;
            foreach ( SW_RANK_WEIGHTS as $k => $w ) {
                $s += $max[ $k ] ? $w * $row[ $k ] / $max[ $k ] : 0;
            }
            $scored[ $key ] = $s;
        }
        arsort( $scored );

        $ranks[ $pk ] = [];
        foreach ( array_slice( array_keys( $scored ), 0, 5 ) as $key ) {
            $ranks[ $pk ][] = $profiles[ $key ] + [
                'posts' => number_format( $rows[ $key ]['posts'] ),
                'views' => number_format( $rows[ $key ]['views'] ),
            ];
        }
    }
    set_transient( $cache_key, $ranks, 30 * MINUTE_IN_SECONDS );
    return $ranks;
}

/**
 * 기자 순위 위젯 HTML — 우측 상단 월/주/일 버튼으로 패널 전환
 * 세 기간을 모두 렌더링해 두고 JS로 보이기만 전환 (페이지 캐시 환경에서도 동작)
 *
 * @param string $skin        'aj'(엠버 저널) | 'default'(기본/SWN/NYT — Tailwind 카드)
 * @param string $extra_class 카드에 추가할 클래스 (예: 'mb-6')
 * @return string
 */
function sw_reporter_rank_widget_html( $skin = 'default', $extra_class = '' ) {
    static $printed_assets = false;
    $ranks   = sw_reporter_rank_list();
    $periods = sw_reporter_rank_periods();
    $is_aj   = $skin === 'aj';
    $first   = array_key_first( $periods );

    $html = '';
    if ( ! $printed_assets ) {
        $printed_assets = true;
        $html .= '<style>
            .sw-rk-tabs { margin-left:auto; display:flex; gap:2px; background:#f1f5f9; border-radius:9999px; padding:2px; }
            .sw-rk-tab { font-size:11px; font-weight:600; line-height:1; padding:4px 9px; border-radius:9999px; color:#64748b; cursor:pointer; background:transparent; border:0; }
            .sw-rk-tab[aria-selected="true"] { background:#0f172a; color:#fff; }
            .amber-skin .sw-rk-tab[aria-selected="true"] { background:var(--aj-amber); }
            .sw-rk-item { display:flex; align-items:center; gap:0.6rem; }
            .sw-rk-num { width:1rem; flex-shrink:0; text-align:center; font-weight:900; }
            .sw-rk-avatar { width:2rem !important; height:2rem !important; border-radius:9999px; object-fit:cover; flex-shrink:0; }
            .sw-rk-name { display:block; font-weight:600; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
            .sw-rk-meta { display:block; font-size:11px; color:#94a3b8; margin-top:1px; }
            .sw-rk-basis { font-size:11px; line-height:1.5; color:#94a3b8; margin-top:0.9rem; padding-top:0.6rem; border-top:1px dashed #e2e8f0; }
        </style>
        <script>
        document.addEventListener("click", function (e) {
            var tab = e.target.closest(".sw-rk-tab");
            if (!tab) return;
            var box = tab.closest(".sw-rk-widget");
            box.querySelectorAll(".sw-rk-tab").forEach(function (t) { t.setAttribute("aria-selected", t === tab ? "true" : "false"); });
            box.querySelectorAll(".sw-rk-panel").forEach(function (p) { p.hidden = p.getAttribute("data-period") !== tab.getAttribute("data-period"); });
        });
        </script>';
    }

    $tabs = '<div class="sw-rk-tabs" role="tablist">';
    foreach ( $periods as $pk => $pd ) {
        $tabs .= '<button type="button" class="sw-rk-tab" role="tab" data-period="' . esc_attr( $pk ) . '" aria-selected="' . ( $pk === $first ? 'true' : 'false' ) . '">' . esc_html( $pd[0] ) . '</button>';
    }
    $tabs .= '</div>';

    if ( $is_aj ) {
        $html .= '<div class="aj-widget sw-rk-widget">';
        $html .= '<div class="aj-widget-head"><span class="aj-widget-mark"></span><h2 class="aj-widget-title">기자 순위</h2>' . $tabs . '</div>';
        $html .= '<div style="padding:0.75rem 1rem;">';
    } else {
        $html .= '<div class="sw-rk-widget bg-white p-6 rounded-xl border border-slate-200 shadow-sm ' . esc_attr( $extra_class ) . '">';
        $html .= '<h3 class="font-bold text-slate-800 border-b border-slate-900 pb-2 mb-4 flex items-center gap-2">기자 순위' . $tabs . '</h3>';
    }

    foreach ( $periods as $pk => $pd ) {
        $list   = $ranks[ $pk ] ?? [];
        $html  .= '<div class="sw-rk-panel" role="tabpanel" data-period="' . esc_attr( $pk ) . '"' . ( $pk === $first ? '' : ' hidden' ) . '>';
        if ( ! $list ) {
            $html .= '<p class="text-sm text-slate-400 text-center py-4" style="font-size:0.8rem;color:#9ca3af;">해당 기간에 작성된 기사가 없습니다.</p>';
            $html .= '<p class="sw-rk-basis">집계기간: ' . esc_html( $pd[3] ) . '</p></div>';
            continue;
        }
        $html .= '<ol class="space-y-3 text-sm" style="display:flex;flex-direction:column;gap:0.75rem;">';
        foreach ( $list as $i => $item ) {
            $num_color = $i === 0
                ? ( $is_aj ? 'var(--aj-amber)' : '#2563eb' )
                : ( $i === 1 ? '#64748b' : '#94a3b8' );
            $name = esc_html( $item['name'] );
            $html .= '<li class="sw-rk-item">';
            $html .= '<span class="sw-rk-num" style="color:' . $num_color . ';">' . ( $i + 1 ) . '</span>';
            $html .= $item['avatar_html']; // get_avatar / Molongui 출력 (이미 이스케이프됨)
            $html .= '<div style="min-width:0;flex:1;">';
            $html .= $item['url']
                ? '<a href="' . esc_url( $item['url'] ) . '" class="sw-rk-name text-slate-700 hover:text-blue-600 hover:underline transition">' . $name . '</a>'
                : '<span class="sw-rk-name text-slate-700">' . $name . '</span>';
            $html .= '<span class="sw-rk-meta">기사 ' . esc_html( $item['posts'] ) . '건 · 조회 ' . esc_html( $item['views'] ) . '회</span>';
            $html .= '</div></li>';
        }
        $html .= '</ol>';
        $html .= '<p class="sw-rk-basis">집계기간: ' . esc_html( $pd[3] ) . '</p></div>';
    }

    // 집계기준 — 가중치 (SW_RANK_WEIGHTS와 자동 동기화)
    $labels = [ 'posts' => '기사 수', 'views' => '조회수', 'reactions' => '반응', 'comments' => '댓글', 'shares' => '공유' ];
    $basis  = [];
    foreach ( SW_RANK_WEIGHTS as $k => $w ) {
        $basis[] = $labels[ $k ] . ' ' . round( $w * 100 ) . '%';
    }
    $html .= '<p class="sw-rk-basis" style="margin-top:0.25rem;border-top:0;padding-top:0;">집계기준: ' . esc_html( implode( ' · ', $basis ) ) . '</p>';

    $html .= $is_aj ? '</div></div>' : '</div>';
    return $html;
}

// 기사 공유 수 집계 — post_meta 'sw_shares' ("많이 본 뉴스" 랭킹에 사용)
// 페이지 캐시(WP Super Cache) 환경이라 nonce 대신 쿠키로 같은 브라우저의
// 같은 글 공유는 하루 1회만 집계한다.
// ─────────────────────────────────────────────────────────────
function sw_track_share() {
    $post_id  = intval( $_POST['post_id'] ?? 0 );
    $platform = sanitize_key( $_POST['platform'] ?? '' );

    if ( ! $post_id || ! in_array( $platform, [ 'facebook', 'x', 'twitter', 'kakao' ], true ) ) {
        wp_send_json_error( [ 'message' => 'invalid' ] );
    }
    $post = get_post( $post_id );
    if ( ! $post || $post->post_type !== 'post' || $post->post_status !== 'publish' ) {
        wp_send_json_error( [ 'message' => 'not_found' ] );
    }

    $cookie_name = 'sw_sh_' . $post_id;
    if ( isset( $_COOKIE[ $cookie_name ] ) ) {
        wp_send_json_success( [ 'counted' => false ] );
    }
    setcookie( $cookie_name, '1', time() + DAY_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN );

    $shares = (int) get_post_meta( $post_id, 'sw_shares', true ) + 1;
    update_post_meta( $post_id, 'sw_shares', $shares );
    wp_send_json_success( [ 'counted' => true ] );
}
add_action( 'wp_ajax_sw_track_share', 'sw_track_share' );
add_action( 'wp_ajax_nopriv_sw_track_share', 'sw_track_share' );

// 글 화면의 공유 버튼이 부르는 window.swTrackShare
add_action( 'wp_footer', function () {
    if ( ! is_singular( 'post' ) ) return;
    ?>
<script>
window.swTrackShare = function (platform) {
    var body = new FormData();
    body.append('action', 'sw_track_share');
    body.append('post_id', <?php echo (int) get_queried_object_id(); ?>);
    body.append('platform', platform);
    fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).catch(function () {});
};
</script>
    <?php
} );
