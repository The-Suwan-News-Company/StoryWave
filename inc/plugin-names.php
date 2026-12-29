<?php
/**
 * 플러그인 이름의 언어 구분. 관리자 화면 언어가 한국어면 한글 이름만, 그 밖에는 영어 이름만 보여 준다.
 * 플러그인 파일의 헤더는 고치지 않고 화면에 쓰는 이름만 바꾼다.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** 플러그인 파일 => [ 한국어, 영어 ] */
function sw_plugin_names() {
    return array(
        'akismet/akismet.php' => array( '아키스밋 스팸 방지', 'Akismet Anti-spam' ),
        'ai-editor-chief/ai-editor-chief.php' => array( '수완뉴스 인공지능 편집장', 'Suwan News AI Editor-in-Chief' ),
        'sw-ai-article-editor/ai-article-editor.php' => array( '인공지능 기사 작성 도우미', 'AI Article Assistant Pro' ),
        'sw-stock-price-trend.php' => array( '종목 주가 추이', 'Category Stock Price Trend' ),
        'sw-certificate-issuance-system/certificate-issuance-system.php' => array( '증명서 발급 시스템', 'Certificate Issuance System' ),
        'sw-Gemini-Post-Summary.php' => array( '제미나이 글 요약', 'Gemini Post Summary' ),
        'sw-gemini-profanity-filter/profanity-filer-client.php' => array( '퓨어코멘트 욕설 차단', 'PureComment' ),
        'sw-market-monitor.php' => array( '실시간 증시 모니터', 'Realtime Market Monitor' ),
        'sw-simple-bulk-delete.php' => array( '글 일괄 삭제', 'Simple Bulk Delete Posts' ),
        'sw-board/sw-board.php' => array( '스토리웨이브 게시판', 'StoryWave Board Core' ),
        'sw-wp-social-publisher/wp-social-publisher.php' => array( '소셜 자동 발행', 'WP Social Publisher' ),
        'sw-google-ads/google-ads.php' => array( '구글 광고 분석 및 예산 집행', 'Google Ads Analytics and Budget' ),
        'sw-univ-data/univ-data.php' => array( '대학 추천 및 내신 계산기', 'University Recommender and GPA Calculator' ),
        'sw-actual-apartment-sales-price-data/actual-apartment-sales-price-data.php' => array( '부동산 실거래가 조회', 'Real Estate Transaction Prices' ),
        'sw-melo-tts-reader/melo-tts-reader.php' => array( '수완뉴스 멜로 음성 변환', 'Suwan News Melo TTS Reader' ),
        'sw-coda-search-widget/sw-coda-search-widget.php' => array( '코다 인공지능 추천 검색 요약', 'CODA AI Search Summary' ),
        'sw-ksasi-sync/sw-ksasi-sync.php' => array( '일출·월출 및 기상청 관측', 'KASI Sunrise, Moonrise and Weather' ),
        'two-factor/two-factor.php' => array( '이중 인증', 'Two Factor' ),
        'wp-members/wp-members.php' => array( '회원 관리', 'WP-Members' ),
        'wp-super-cache/wp-cache.php' => array( '슈퍼 캐시', 'WP Super Cache' ),
        'sw-report-review/sw-report-review.php' => array( '오류 제보 승인', 'Error Report Review' ),
        'sw-attendance.php' => array( '수완뉴스 출석부', 'Suwan News Attendance' ),
    );
}

/** 사이드 메뉴 slug => [ 한국어, 영어 ] (최상위 메뉴와, 설정·도구 등에 붙는 플러그인 메뉴) */
function sw_plugin_menu_names() {
    return array(
        'top-banner-ad' => array( '상단 배너', 'Top Banner' ),
        'pixabay-background-changer' => array( '배경 이미지', 'Background Image' ),
        'cps-polls' => array( '설문조사', 'Polls' ),
        'aiec-workspace' => array( '인공지능 편집장', 'AI Editor' ),
        'sw-attendance-monitor' => array( '출석부', 'Attendance' ),
        'sw-board-manager' => array( '스토리웨이브', 'StoryWave' ),
        'wpsp-dashboard' => array( '소셜 발행', 'Social Publisher' ),
        'sw-google-ads' => array( '구글 광고', 'Google Ads' ),
        'arc-crawler' => array( '대학 추천 크롤러', 'University Crawler' ),
        'ai-article-pro' => array( '인공지능 기사 작성', 'AI Article Writer' ),
        'ai-article-pro-settings' => array( '인공지능 설정', 'AI Settings' ),
        'sw-license' => array( '수완 라이선스', 'SW License' ),
        'sw-sw-store' => array( '수완 스토어', 'SW Store' ),
        'akismet-key-config' => array( '아키스밋 스팸 방지', 'Akismet Anti-spam' ),
        'pure-comment-settings' => array( '퓨어코멘트 설정', 'PureComment' ),
        'wpsupercache' => array( '슈퍼 캐시', 'WP Super Cache' ),
        'aasp-settings' => array( '실거래가 조회', 'Real Estate Prices' ),
        'sw-ksasi-sync' => array( '천문·기상 관측', 'KASI and Weather' ),
        'melo-tts-settings' => array( '멜로 음성 변환', 'Melo TTS' ),
        'two-factor-settings' => array( '이중 인증', 'Two Factor' ),
        'wpmem-settings' => array( '회원 관리', 'WP-Members' ),
        'simple-bulk-delete' => array( '글 일괄 삭제', 'Bulk Delete Posts' ),
    );
}

function sw_name_index() {
    return 0 === strpos( determine_locale(), 'ko' ) ? 0 : 1;
}

add_action( 'admin_menu', function () {
    global $menu, $submenu;
    $names = sw_plugin_menu_names();
    $i     = sw_name_index();
    // 메뉴 제목 뒤의 알림 숫자(<span>)는 남긴다.
    $rename = function ( &$item ) use ( $names, $i ) {
        if ( isset( $names[ $item[2] ] ) ) {
            $item[0] = esc_html( $names[ $item[2] ][ $i ] ) . ( false !== ( $p = strpos( $item[0], '<' ) ) ? ' ' . substr( $item[0], $p ) : '' );
        }
    };
    foreach ( (array) $menu as $k => $item ) $rename( $menu[ $k ] );
    foreach ( (array) $submenu as $parent => $items ) {
        foreach ( $items as $k => $item ) {
            // 게시판의 첫 하위 메뉴는 상위 메뉴와 slug 가 같지만 이름은 '게시판 관리'로 둔다.
            if ( 'sw-board-manager' === $parent && $item[2] === $parent ) continue;
            $rename( $submenu[ $parent ][ $k ] );
        }
    }
}, PHP_INT_MAX );

function sw_rename_plugins( $plugins ) {
    $i = sw_name_index();
    foreach ( sw_plugin_names() as $file => $names ) {
        if ( isset( $plugins[ $file ] ) ) $plugins[ $file ]['Name'] = $plugins[ $file ]['Title'] = $names[ $i ];
    }
    return $plugins;
}
add_filter( 'all_plugins', 'sw_rename_plugins' );

// 업데이트 화면 등은 all_plugins 를 거치지 않으므로, 이번 요청의 플러그인 목록 캐시도 바꾼다(저장되지 않는 캐시).
add_action( 'current_screen', function () {
    if ( ! function_exists( 'get_plugins' ) ) return;
    get_plugins();
    $cache = wp_cache_get( 'plugins', 'plugins' );
    if ( isset( $cache[''] ) ) {
        $cache[''] = sw_rename_plugins( $cache[''] );
        wp_cache_set( 'plugins', $cache, 'plugins' );
    }
} );
