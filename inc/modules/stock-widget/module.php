<?php
/*
Module: SW - Simple Stock Chart Widget
Description: 원화(KRW) 및 1g/1kg 단위 변환 기능이 포함된 주가/원자재 탭 차트 플러그인 (캐싱 포함)
Version: 1.4
Author: The Suwan News Company
*/

if (!defined('ABSPATH')) exit;

if (function_exists('sw_license_guard') && !sw_license_guard('SW - Simple Stock Chart Widget')) {
    return;
}

function load_stock_widget_scripts() {
    wp_enqueue_script('chart-js', 'https://cdn.jsdelivr.net/npm/chart.js', array(), null, true);
}
add_action('wp_enqueue_scripts', 'load_stock_widget_scripts');

// 야후 파이낸스 데이터 가져오기 (10분 캐싱)
function get_stock_data($ticker) {
    $transient_key = 'stock_data_cache_' . md5($ticker);
    $cached_data = get_transient($transient_key);
    
    if ($cached_data !== false) { return $cached_data; }

    $url = "https://query1.finance.yahoo.com/v8/finance/chart/{$ticker}?interval=1d&range=1mo";
    $response = wp_remote_get($url, array('timeout' => 10));
    
    if (is_wp_error($response)) { return false; }
    
    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);
    
    if (isset($data['chart']['result'][0])) {
        $result = $data['chart']['result'][0];
        $timestamps = $result['timestamp'];
        $closes = $result['indicators']['quote'][0]['close'];
        
        $labels = []; $prices = [];
        foreach ($timestamps as $index => $time) {
            if (isset($closes[$index]) && $closes[$index] !== null) {
                $labels[] = date('m-d', $time);
                $prices[] = round($closes[$index], 4); // 정밀도를 위해 소수점 4자리까지 임시 저장
            }
        }
        
        if (count($prices) >= 2) {
            $parsed_data = array(
                'labels' => $labels,
                'prices' => $prices,
                'current' => end($prices),
                'prev' => prev($prices)
            );
            set_transient($transient_key, $parsed_data, 10 * MINUTE_IN_SECONDS);
            return $parsed_data;
        }
    }
    return false;
}

// 수급 및 반대매매 리스크 보조 차트 — 신용거래융자 잔고율 · 공매도 비중
//
// 이 위젯은 야후 파이낸스만 조회하므로(get_stock_data) 한국 시장 전용인 이 두 지표는
// 자체적으로 가져올 수 없다. 기사를 만드는 외부 시스템이 이미 계산해 본문에 텍스트로
// 쓰고 있는 값이므로, 같은 값을 [stock_widget] 숏코드 속성으로 그대로 넘겨받는다.
// 속성이 하나도 없으면 보조 차트 섹션 자체를 렌더링하지 않는다(기존 사용처와 100% 호환).

/**
 * 숏코드 속성으로 받은 JSON 시계열 문자열을 숫자 배열로 안전하게 디코드한다.
 * 형식이 어긋나면(빈 값·JSON 오류·빈 배열) null 을 돌려줘서 호출부가 현재값/전일값
 * 2점 비교 막대 차트로 대체하게 한다.
 */
function sw_stock_widget_decode_series($raw) {
    if (!is_string($raw) || trim($raw) === '') return null;
    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || empty($decoded)) return null;
    return array_map('floatval', array_values($decoded));
}

/**
 * 수급 위험 보조 차트 카드 하나(신용거래융자 잔고율 또는 공매도 비중)를 렌더링한다.
 * 시계열(series)이 2개 이상이면 선(line) 차트로, 그렇지 않으면 전일 대비 막대(bar)
 * 1~2개로 그린다. 표시할 값이 전혀 없으면 빈 문자열을 돌려준다.
 */
function sw_stock_widget_render_risk_chart($label, $unit, $ratio, $prev, $series) {
    if ($ratio === null && (!is_array($series) || count($series) < 1)) {
        return '';
    }

    $canvas_id = 'stockRisk_' . uniqid();

    if (is_array($series) && count($series) >= 2) {
        $chart_type = 'line';
        $chart_labels = range(1, count($series));
        $chart_values = $series;
        $current = end($series);
        $before = prev($series);
    } elseif ($ratio !== null && $prev !== null) {
        $chart_type = 'bar';
        $chart_labels = array('전일', '현재');
        $chart_values = array($prev, $ratio);
        $current = $ratio;
        $before = $prev;
    } else {
        $chart_type = 'bar';
        $current = $ratio !== null ? $ratio : end($series);
        $chart_labels = array('현재');
        $chart_values = array($current);
        $before = null;
    }

    $diff = ($before !== null) ? ($current - $before) : null;
    $sign = ($diff === null) ? '' : ($diff > 0 ? sw_svg('triangle-up') : ($diff < 0 ? sw_svg('triangle-down') : '-'));
    $text_color = ($diff === null) ? '#666' : ($diff > 0 ? '#d60000' : ($diff < 0 ? '#0051af' : '#666'));
    $bar_color = ($diff === null) ? '#8e44ad' : ($diff > 0 ? '#d60000' : '#0051af');

    ob_start();
    ?>
    <div style="flex: 1; min-width: 0;">
        <div style="font-size: 0.78em; color: #666; margin-bottom: 2px;"><?php echo esc_html($label); ?></div>
        <div style="font-size: 1em; font-weight: bold;">
            <?php echo number_format($current, 2) . esc_html($unit); ?>
            <?php if ($diff !== null): ?>
            <span style="color: <?php echo $text_color; ?>; font-size: 0.75em; font-weight: 600;">
                <?php echo $sign . ' ' . number_format(abs($diff), 2) . esc_html($unit); ?>
            </span>
            <?php endif; ?>
        </div>
        <div style="position: relative; height: 50px; width: 100%; margin-top: 4px;"><canvas id="<?php echo $canvas_id; ?>"></canvas></div>
    </div>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        new Chart(document.getElementById('<?php echo $canvas_id; ?>').getContext('2d'), {
            type: '<?php echo $chart_type; ?>',
            data: { labels: <?php echo json_encode($chart_labels); ?>, datasets: [{
                label: '<?php echo esc_js($label); ?>', data: <?php echo json_encode($chart_values); ?>,
                borderColor: '<?php echo esc_js($bar_color); ?>', backgroundColor: '<?php echo esc_js($bar_color); ?>',
                borderWidth: <?php echo $chart_type === 'line' ? 2 : 0; ?>, pointRadius: 0, fill: false,
                tension: 0.3, borderRadius: <?php echo $chart_type === 'bar' ? 4 : 0; ?>
            }]},
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { display: false }, y: { display: false } } }
        });
    });
    </script>
    <?php
    return ob_get_clean();
}

/**
 * 티커가 한국거래소(KRX) 상장 종목·지수인지 확인한다(.KS/.KQ 접미사, KOSPI/KOSDAQ 지수).
 * 이런 티커는 야후 파이낸스가 이미 원화로 값을 내려주므로, currency=KRW 를 지정해도
 * (금·은처럼 달러로 표시되는 원자재를 위한) 환율 변환을 또 적용하면 안 된다 — 적용하면
 * 원화 가격에 환율을 한 번 더 곱해 수백 배 부풀려진 값이 나온다.
 */
function sw_stock_widget_is_krw_native($ticker) {
    $ticker = strtoupper(trim((string) $ticker));
    if ($ticker === '^KS11' || $ticker === '^KQ11') return true;
    return (bool) preg_match('/\.(KS|KQ)$/', $ticker);
}

// 개별 위젯 숏코드
function stock_widget_shortcode($atts) {
    $a = shortcode_atts(array(
        'ticker' => '^KS11', 'title' => 'KOSPI', 'color' => '#d60000',
        'bg_color' => 'rgba(214, 0, 0, 0.1)', 'prefix' => '', 'suffix' => '',
        'currency' => 'USD', 'multiplier' => 1, // 단위 변환 배수 (기본 1)
        // 수급 및 반대매매 리스크 분석 — 신용거래융자 잔고율(%)
        'credit_ratio' => '', 'credit_prev' => '', 'credit_data' => '',
        // 수급 및 반대매매 리스크 분석 — 공매도 비중(%)
        'short_ratio' => '', 'short_prev' => '', 'short_data' => ''
    ), $atts);

    $stock_data = get_stock_data($a['ticker']);
    if (!$stock_data) return "<p>데이터를 불러올 수 없습니다.</p>";

    $is_krw_native = sw_stock_widget_is_krw_native($a['ticker']);

    $exchange_rate = 1;
    $decimals = $is_krw_native ? 0 : 2; // 원화 종목은 소수점을 안 보여주는 관례

    if ($a['currency'] === 'KRW' && !$is_krw_native) {
        $fx_data = get_stock_data('USDKRW=X');
        if ($fx_data) {
            $exchange_rate = $fx_data['current'];
            $decimals = 0; // 원화는 보통 소수점을 안 보여주지만, 은(Silver) 1g 등은 수치가 작아 0으로 설정
        }
    }

    $multiplier = (float)$a['multiplier'];

    $current_val = $stock_data['current'] * $exchange_rate * $multiplier;
    $prev_val = $stock_data['prev'] * $exchange_rate * $multiplier;
    
    $chart_prices = array_map(function($p) use ($exchange_rate, $multiplier) {
        return $p * $exchange_rate * $multiplier;
    }, $stock_data['prices']);

    $current_price_str = number_format($current_val, $decimals);
    $change = $current_val - $prev_val;
    $percent = ($stock_data['current'] - $stock_data['prev']) / $stock_data['prev'] * 100; // 퍼센트는 원본 비율 유지
    
    $sign = $change > 0 ? sw_svg('triangle-up') : sw_svg('triangle-down');
    $text_color = $change > 0 ? '#d60000' : '#0051af';
    $canvas_id = 'stockChart_' . uniqid();

    // 수급 및 반대매매 리스크 분석 — 신용거래융자 잔고율 · 공매도 비중 보조 차트
    $credit_ratio = $a['credit_ratio'] !== '' ? (float) $a['credit_ratio'] : null;
    $credit_prev  = $a['credit_prev']  !== '' ? (float) $a['credit_prev']  : null;
    $credit_series = sw_stock_widget_decode_series($a['credit_data']);
    $credit_chart_html = sw_stock_widget_render_risk_chart('신용거래융자 잔고율', '%', $credit_ratio, $credit_prev, $credit_series);

    $short_ratio = $a['short_ratio'] !== '' ? (float) $a['short_ratio'] : null;
    $short_prev  = $a['short_prev']  !== '' ? (float) $a['short_prev']  : null;
    $short_series = sw_stock_widget_decode_series($a['short_data']);
    $short_chart_html = sw_stock_widget_render_risk_chart('공매도 비중', '%', $short_ratio, $short_prev, $short_series);

    $has_risk_charts = ($credit_chart_html !== '' || $short_chart_html !== '');

    ob_start();
    ?>
    <div style="border: 1px solid #ddd; border-radius: 10px; padding: 15px; margin: 20px 0; max-width: 400px; font-family: sans-serif; background: #fff;">
        <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 10px;">
            <h3 style="margin: 0; font-size: 1.1em;"><?php echo esc_html($a['title']); ?></h3>
            <div style="text-align: right;">
                <div style="font-size: 1.2em; font-weight: bold;"><?php echo esc_html($a['prefix']) . $current_price_str . esc_html($a['suffix']); ?></div>
                <div style="color: <?php echo $text_color; ?>; font-size: 0.9em; font-weight: 600;">
                    <?php echo $sign . ' ' . number_format(abs($change), $decimals) . ' (' . number_format($percent, 2) . '%)'; ?>
                </div>
            </div>
        </div>
        <div style="position: relative; height: 100px; width: 100%;"><canvas id="<?php echo $canvas_id; ?>"></canvas></div>
        <?php if ($has_risk_charts): ?>
        <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid #eee;">
            <div style="font-size: 0.8em; font-weight: 700; color: #555; margin-bottom: 8px;">수급 및 반대매매 리스크 분석</div>
            <div style="display: flex; gap: 14px;">
                <?php echo $credit_chart_html; ?>
                <?php echo $short_chart_html; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        new Chart(document.getElementById('<?php echo $canvas_id; ?>').getContext('2d'), {
            type: 'line',
            data: { labels: <?php echo json_encode($stock_data['labels']); ?>, datasets: [{
                label: '<?php echo esc_js($a['title']); ?>', data: <?php echo json_encode($chart_prices); ?>,
                borderColor: '<?php echo esc_js($a['color']); ?>', backgroundColor: '<?php echo esc_js($a['bg_color']); ?>',
                borderWidth: 2, pointRadius: 0, fill: true, tension: 0.3
            }]},
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { display: false }, y: { display: false } } }
        });
    });
    </script>
    <?php
    return ob_get_clean();
}
add_shortcode('stock_widget', 'stock_widget_shortcode');

// 탭 위젯 숏코드
function stock_tabs_shortcode($atts) {
    $a = shortcode_atts(array(
        'group' => 'market',
        // 개별 종목 그룹을 직접 지정할 때 사용하는 JSON 배열(속성값은 stock_widget 숏코드와 동일:
        // ticker/title/color/bg_color/prefix/suffix/currency/multiplier, 그리고 수급 및 반대매매
        // 리스크 분석용 credit_ratio/credit_prev/credit_data, short_ratio/short_prev/short_data).
        // 지정되면 group 속성 대신 이 목록으로 탭을 구성한다.
        'items' => ''
    ), $atts);

    // 단위 변환 상수 (1트로이온스 = 약 31.1035g, 1파운드 = 약 0.4536kg)
    $oz_to_g = 1 / 31.1035; // 온스당 가격을 1g당 가격으로 변환
    $lb_to_kg = 1 / 0.453592; // 파운드당 가격을 1kg당 가격으로 변환

    $groups = array(
        'market' => array(
            array('ticker' => '^KS11', 'title' => 'KOSPI', 'color' => '#d60000', 'bg_color' => 'rgba(214, 0, 0, 0.1)', 'prefix' => '', 'suffix' => '', 'currency' => 'USD', 'multiplier' => 1),
            array('ticker' => '^KQ11', 'title' => 'KOSDAQ', 'color' => '#0051af', 'bg_color' => 'rgba(0, 81, 175, 0.1)', 'prefix' => '', 'suffix' => '', 'currency' => 'USD', 'multiplier' => 1),
            array('ticker' => '^IXIC', 'title' => 'NASDAQ', 'color' => '#00a86b', 'bg_color' => 'rgba(0, 168, 107, 0.1)', 'prefix' => '', 'suffix' => '', 'currency' => 'USD', 'multiplier' => 1),
            array('ticker' => '^GSPC', 'title' => 'S&P 500', 'color' => '#8e44ad', 'bg_color' => 'rgba(142, 68, 173, 0.1)', 'prefix' => '', 'suffix' => '', 'currency' => 'USD', 'multiplier' => 1)
        ),
        'commodity' => array( // 기존 달러/온스 표시
            array('ticker' => 'GC=F', 'title' => 'Gold', 'color' => '#f39c12', 'bg_color' => 'rgba(243, 156, 18, 0.1)', 'prefix' => '$', 'suffix' => '/oz', 'currency' => 'USD', 'multiplier' => 1),
            array('ticker' => 'SI=F', 'title' => 'Silver', 'color' => '#7f8c8d', 'bg_color' => 'rgba(127, 140, 141, 0.1)', 'prefix' => '$', 'suffix' => '/oz', 'currency' => 'USD', 'multiplier' => 1),
            array('ticker' => 'HG=F', 'title' => 'Copper', 'color' => '#d35400', 'bg_color' => 'rgba(211, 84, 0, 0.1)', 'prefix' => '$', 'suffix' => '/lb', 'currency' => 'USD', 'multiplier' => 1)
        ),
        'commodity_krw' => array( // 한국형: 원화 + 1g/1kg 단위 변환 적용
            array('ticker' => 'GC=F', 'title' => '금 (Gold)', 'color' => '#f39c12', 'bg_color' => 'rgba(243, 156, 18, 0.1)', 'prefix' => '₩', 'suffix' => '/g', 'currency' => 'KRW', 'multiplier' => $oz_to_g),
            array('ticker' => 'SI=F', 'title' => '은 (Silver)', 'color' => '#7f8c8d', 'bg_color' => 'rgba(127, 140, 141, 0.1)', 'prefix' => '₩', 'suffix' => '/g', 'currency' => 'KRW', 'multiplier' => $oz_to_g),
            array('ticker' => 'HG=F', 'title' => '동 (Copper)', 'color' => '#d35400', 'bg_color' => 'rgba(211, 84, 0, 0.1)', 'prefix' => '₩', 'suffix' => '/kg', 'currency' => 'KRW', 'multiplier' => $lb_to_kg)
        )
    );

    $selected_group = array();
    if ($a['items'] !== '') {
        $custom_items = json_decode($a['items'], true);
        if (is_array($custom_items)) {
            foreach ($custom_items as $custom_item) {
                if (!is_array($custom_item) || empty($custom_item['ticker'])) continue;
                $selected_group[] = shortcode_atts(array(
                    'ticker' => '', 'title' => '', 'color' => '#d60000', 'bg_color' => 'rgba(214, 0, 0, 0.1)',
                    'prefix' => '', 'suffix' => '', 'currency' => 'USD', 'multiplier' => 1,
                    'credit_ratio' => '', 'credit_prev' => '', 'credit_data' => '',
                    'short_ratio' => '', 'short_prev' => '', 'short_data' => ''
                ), $custom_item);
            }
        }
    }
    if (empty($selected_group)) {
        $selected_group = isset($groups[$a['group']]) ? $groups[$a['group']] : $groups['market'];
    }
    $widget_id = 'tabs_' . uniqid();

    ob_start();
    ?>
    <style>
        .st-widget { border: 1px solid #ddd; border-radius: 10px; padding: 15px; margin: 20px 0; max-width: 400px; font-family: sans-serif; background: #fff; }
        .st-header { display: flex; border-bottom: 2px solid #eee; margin-bottom: 15px; }
        .st-btn { flex: 1; background: none; border: none; padding: 10px 0; cursor: pointer; font-size: 0.9em; font-weight: 600; color: #aaa; margin-bottom: -2px; border-bottom: 2px solid transparent; transition: 0.3s; }
        .st-btn.active { color: #333; border-bottom: 2px solid #333; }
        .st-pane { display: none; }
        .st-pane.active { display: block; }
    </style>

    <div class="st-widget" id="<?php echo $widget_id; ?>">
        <div class="st-header">
            <?php foreach ($selected_group as $index => $item): ?>
                <button class="st-btn <?php echo $index === 0 ? 'active' : ''; ?>" data-target="<?php echo $widget_id . '_pane_' . $index; ?>">
                    <?php echo esc_html($item['title']); ?>
                </button>
            <?php endforeach; ?>
        </div>
        <div class="st-content">
            <?php foreach ($selected_group as $index => $item): 
                $stock_data = get_stock_data($item['ticker']);
                $pane_id = $widget_id . '_pane_' . $index;
                $canvas_id = $widget_id . '_canvas_' . $index;
                
                if (!$stock_data) {
                    echo "<div class='st-pane ".($index === 0 ? 'active' : '')."' id='{$pane_id}'><p>데이터 없음</p></div>";
                    continue;
                }

                $item_is_krw_native = sw_stock_widget_is_krw_native($item['ticker']);

                $exchange_rate = 1;
                $decimals = $item_is_krw_native ? 0 : 2; // 원화 종목은 소수점 생략

                if ($item['currency'] === 'KRW' && !$item_is_krw_native) {
                    // 이미 원화인 한국 종목이 아닐 때만(금·은 등 달러 표시 원자재) 환율을 적용한다.
                    // get_stock_data() 가 10분 캐시하므로 탭마다 반복 호출해도 실제 API 호출은 1번뿐이다.
                    $fx_data = get_stock_data('USDKRW=X');
                    $exchange_rate = $fx_data ? $fx_data['current'] : 1;
                    $decimals = 0;
                }
                $multiplier = $item['multiplier'];

                $current_val = $stock_data['current'] * $exchange_rate * $multiplier;
                $prev_val = $stock_data['prev'] * $exchange_rate * $multiplier;
                $change = $current_val - $prev_val;
                $percent = ($stock_data['current'] - $stock_data['prev']) / $stock_data['prev'] * 100;
                
                $chart_prices = array_map(function($p) use ($exchange_rate, $multiplier) { 
                    return $p * $exchange_rate * $multiplier; 
                }, $stock_data['prices']);

                $sign = $change > 0 ? sw_svg('triangle-up') : sw_svg('triangle-down');
                $text_color = $change > 0 ? '#d60000' : '#0051af';

                // 수급 및 반대매매 리스크 분석 — 신용거래융자 잔고율 · 공매도 비중 보조 차트
                // (built-in group 은 지수·원자재라 이 키가 없다 — items 로 개별 종목을 넘길 때만 채워진다)
                $credit_ratio = !empty($item['credit_ratio']) ? (float) $item['credit_ratio'] : null;
                $credit_prev  = !empty($item['credit_prev'])  ? (float) $item['credit_prev']  : null;
                $credit_series = sw_stock_widget_decode_series($item['credit_data'] ?? '');
                $credit_chart_html = sw_stock_widget_render_risk_chart('신용거래융자 잔고율', '%', $credit_ratio, $credit_prev, $credit_series);

                $short_ratio = !empty($item['short_ratio']) ? (float) $item['short_ratio'] : null;
                $short_prev  = !empty($item['short_prev'])  ? (float) $item['short_prev']  : null;
                $short_series = sw_stock_widget_decode_series($item['short_data'] ?? '');
                $short_chart_html = sw_stock_widget_render_risk_chart('공매도 비중', '%', $short_ratio, $short_prev, $short_series);

                $has_risk_charts = ($credit_chart_html !== '' || $short_chart_html !== '');
            ?>
            <div class="st-pane <?php echo $index === 0 ? 'active' : ''; ?>" id="<?php echo $pane_id; ?>">
                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 10px;">
                    <h3 style="margin: 0; font-size: 1.1em;"><?php echo esc_html($item['title']); ?></h3>
                    <div style="text-align: right;">
                        <div style="font-size: 1.2em; font-weight: bold;">
                            <?php echo esc_html($item['prefix']) . number_format($current_val, $decimals) . esc_html($item['suffix']); ?>
                        </div>
                        <div style="color: <?php echo $text_color; ?>; font-size: 0.9em; font-weight: 600;">
                            <?php echo $sign . ' ' . number_format(abs($change), $decimals) . ' (' . number_format($percent, 2) . '%)'; ?>
                        </div>
                    </div>
                </div>
                <div style="position: relative; height: 100px; width: 100%;"><canvas id="<?php echo $canvas_id; ?>"></canvas></div>
                <?php if ($has_risk_charts): ?>
                <div style="margin-top: 14px; padding-top: 12px; border-top: 1px solid #eee;">
                    <div style="font-size: 0.8em; font-weight: 700; color: #555; margin-bottom: 8px;">수급 및 반대매매 리스크 분석</div>
                    <div style="display: flex; gap: 14px;">
                        <?php echo $credit_chart_html; ?>
                        <?php echo $short_chart_html; ?>
                    </div>
                </div>
                <?php endif; ?>
                <script>
                document.addEventListener("DOMContentLoaded", function() {
                    new Chart(document.getElementById('<?php echo $canvas_id; ?>').getContext('2d'), {
                        type: 'line',
                        data: { labels: <?php echo json_encode($stock_data['labels']); ?>, datasets: [{
                            label: '<?php echo esc_js($item['title']); ?>', data: <?php echo json_encode($chart_prices); ?>,
                            borderColor: '<?php echo esc_js($item['color']); ?>', backgroundColor: '<?php echo esc_js($item['bg_color']); ?>',
                            borderWidth: 2, pointRadius: 0, fill: true, tension: 0.3
                        }]},
                        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { display: false }, y: { display: false } } }
                    });
                });
                </script>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <script>
    document.addEventListener("DOMContentLoaded", function() {
        var widget = document.getElementById('<?php echo $widget_id; ?>');
        var buttons = widget.querySelectorAll('.st-btn');
        var panes = widget.querySelectorAll('.st-pane');

        buttons.forEach(function(btn) {
            btn.addEventListener('click', function() {
                var targetId = this.getAttribute('data-target');
                buttons.forEach(function(b) { b.classList.remove('active'); });
                panes.forEach(function(p) { p.classList.remove('active'); });
                this.classList.add('active');
                document.getElementById(targetId).classList.add('active');
            });
        });
    });
    </script>
    <?php
    return ob_get_clean();
}
add_shortcode('stock_tabs', 'stock_tabs_shortcode');
?>