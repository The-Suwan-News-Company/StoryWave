/* StoryWave 홈 화면 레이아웃 빌더 — 커스터마이저 · 알림판 "테마 설정" 페이지 공용
 * 의존: jQuery, jQuery UI Sortable (커스터마이저에서는 wp.customize 도 사용)
 * 저장소: 커스터마이저에서는 wp.customize 설정, 테마 설정 페이지에서는 숨은 입력란(#sw_home_widgets)
 * View 1 (main): 전체 항목 목록
 * View 2 (section): 특정 섹션 그룹 상세
 */
(function ($) {
    'use strict';

    /* 테마 SVG 아이콘 (assets/icons) */
    var ICONS = {
        folder: '<svg xmlns="http://www.w3.org/2000/svg" class="sw-icon sw-icon-folder" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-0.125em" aria-hidden="true" focusable="false"><path d="M3 6a2 2 0 0 1 2-2h4l2 3h8a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>',
        image: '<svg xmlns="http://www.w3.org/2000/svg" class="sw-icon sw-icon-image" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-0.125em" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.500" cy="8.500" r="1.500"/><path d="m21 15-5-5L5 21"/></svg>',
        list: '<svg xmlns="http://www.w3.org/2000/svg" class="sw-icon sw-icon-list" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-0.125em" aria-hidden="true" focusable="false"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg>',
        settings: '<svg xmlns="http://www.w3.org/2000/svg" class="sw-icon sw-icon-settings" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-0.125em" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.900 4.900 7 7M17 17l2.100 2.100M4.900 19.100 7 17M17 7l2.100-2.100"/></svg>',
        close: '<svg xmlns="http://www.w3.org/2000/svg" class="sw-icon sw-icon-close" width="1em" height="1em" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-0.125em" aria-hidden="true" focusable="false"><path d="M18 6 6 18M6 6l12 12"/></svg>',
    };
    var SETTING_ID = 'sw_home_widgets';
    var isUpdating = false;
    var widgets    = [];
    var activeSectionIdx = null; // null=main, number=section detail

    // 커스터마이저 여부 (customize-controls 가 로드되면 wp.customize.Control 이 있다)
    var inCustomizer = !!(window.wp && wp.customize && wp.customize.Control);

    /* ── 유틸 ───────────────────────────────��────────── */

    function getCategories() {
        return (window.swWidgetData && Array.isArray(window.swWidgetData.categories))
            ? window.swWidgetData.categories
            : [{ id: '0', name: '전체 (모든 카테고리)' }];
    }
    function readValue() {
        return inCustomizer ? wp.customize(SETTING_ID).get() : $('#' + SETTING_ID).val();
    }
    function writeValue(json) {
        if (inCustomizer) {
            wp.customize(SETTING_ID).set(json);
        } else {
            $('#' + SETTING_ID).val(json).trigger('change');
        }
    }
    function saveWidgets() {
        isUpdating = true;
        writeValue(JSON.stringify(widgets));
        isUpdating = false;
    }
    function reloadWidgets() {
        try {
            var p = JSON.parse(readValue());
            widgets = Array.isArray(p) ? p : defaultState();
        } catch (e) {
            widgets = defaultState();
        }
    }
    function defaultState() {
        return [{ type: 'list', cat: '0', cols: '2', title: '' }];
    }

    /* ── 위젯 설정 패널 (타이틀·카테고리·열수·너비) ─── */

    function buildWidgetPanel(w, getRef, showWidth) {
        var $p = $('<div>', { class: 'sw-wi-panel' });

        // 타이틀
        $p.append($('<label>', { class: 'sw-panel-label', text: '타이틀' }));
        $p.append(
            $('<input>', {
                class: 'sw-wi-title', type: 'text',
                placeholder: '위젯 타이틀 (선택)', value: w.title || '',
            }).on('input', function () {
                var ref = getRef(); if (ref) { ref.title = $(this).val(); saveWidgets(); }
            })
        );

        // 카테고리 + 열 수
        var $row = $('<div>', { class: 'sw-wi-panel-row' });

        var $cat = $('<select>', { class: 'sw-wi-cat', title: '카테고리' });
        getCategories().forEach(function (c) {
            $('<option>', { value: c.id, text: c.name })
                .prop('selected', String(w.cat || '0') === String(c.id))
                .appendTo($cat);
        });
        $cat.on('change', function () {
            var ref = getRef(); if (ref) { ref.cat = $(this).val(); saveWidgets(); }
        });

        var $cols = $('<select>', { class: 'sw-wi-cols', title: '열 수' });
        [['1', '1열'], ['2', '2열'], ['3', '3열']].forEach(function (opt) {
            $('<option>', { value: opt[0], text: opt[1] })
                .prop('selected', String(w.cols || '2') === opt[0])
                .appendTo($cols);
        });
        $cols.on('change', function () {
            var ref = getRef(); if (ref) { ref.cols = $(this).val(); saveWidgets(); }
        });

        $row.append($cat, $cols);
        $p.append($row);

        // 너비 (섹션 내 위젯에만 표시) — 자유 텍스트 입력
        if (showWidth) {
            var $wrow = $('<div>', { class: 'sw-wi-panel-row sw-wi-panel-row--width' });
            $wrow.append($('<span>', { class: 'sw-panel-row-label', text: '너비' }));
            $wrow.append(
                $('<input>', {
                    class: 'sw-wi-width-input', type: 'text',
                    placeholder: '예: 1/2, 2/3, 100%',
                    value: w.width || '',
                }).on('input', function () {
                    var ref = getRef(); if (ref) { ref.width = $(this).val(); saveWidgets(); }
                })
            );
            $p.append($wrow);
        }

        return $p;
    }

    /* ══════════════════════════��═══════════════════════
       View 1 — 메인 목록
       ══════════════════════════════════════════════════ */

    function buildMainItem(w, i) {
        var isSection = (w.type === 'section');
        var $el = $('<div>', {
            class: 'sw-main-item ' + (isSection ? 'sw-main-section-card' : 'sw-main-widget-row'),
            'data-top': i,
        });
        var $row = $('<div>', { class: 'sw-main-row' });

        $row.append($('<span>', {
            class: 'sw-wi-handle sw-sort-outer dashicons dashicons-menu',
            title: '드래그하여 순서 변경',
        }));

        if (isSection) {
            /* 섹션 카드 — 클릭 시 View 2로 이동 */
            var secLabel = w.title || ('섹션 그룹 ' + (i + 1));
            $row.append($('<span>', { class: 'sw-main-icon', html: ICONS.folder }));
            $row.append($('<span>', { class: 'sw-main-label', text: secLabel }));
            $row.append(
                $('<button>', { class: 'sw-main-nav', type: 'button', title: '섹션 설정' })
                    .append($('<span>', { class: 'dashicons dashicons-arrow-right-alt2' }))
                    .on('click', function (e) { e.preventDefault(); navigateToSection(i); })
            );
        } else {
            /* 독립 위젯 행 — 설정 아이콘으로 인라인 설정 패널 토글 */
            var wLabel = (w.type === 'gallery' ? '갤러리형' : '목록형');
            if (w.title) wLabel += ' — ' + w.title;
            $row.append($('<span>', { class: 'sw-main-label', text: wLabel }).prepend(w.type === 'gallery' ? ICONS.image : ICONS.list, ' '));

            var $panel = buildWidgetPanel(w, function () { return widgets[i] || null; }, false);
            $panel.hide();

            $row.append(
                $('<button>', { class: 'button sw-wi-cfg', type: 'button', title: '설정', html: ICONS.settings })
                    .on('click', function (e) {
                        e.preventDefault(); e.stopPropagation();
                        $panel.slideToggle(180);
                        $el.toggleClass('is-open');
                    })
            );
            $el.append($row, $panel);
        }

        $row.append(
            $('<button>', { class: 'button sw-wi-del', type: 'button', title: '삭제', html: ICONS.close })
                .on('click', function (e) {
                    e.preventDefault(); e.stopPropagation();
                    widgets.splice(i, 1);
                    saveWidgets();
                    renderMainView();
                })
        );

        if (isSection) $el.append($row);
        return $el;
    }

    function renderMainView() {
        var $list = $('#sw-main-list');
        if (!$list.length) return;
        if ($list.hasClass('ui-sortable')) $list.sortable('destroy');
        $list.empty();

        if (widgets.length === 0) {
            $list.append($('<p>', { class: 'sw-wi-empty', text: '항목이 없습니다. 아래 버튼으로 추가하세요.' }));
        } else {
            widgets.forEach(function (w, i) { $list.append(buildMainItem(w, i)); });
        }

        $list.sortable({
            handle: '.sw-sort-outer',
            items: '> .sw-main-item',
            placeholder: 'sw-wi-placeholder',
            axis: 'y',
            tolerance: 'pointer',
            update: function () {
                var snap = widgets.slice(), nw = [];
                $list.children('.sw-main-item').each(function () {
                    var i = parseInt($(this).data('top'), 10);
                    if (!isNaN(i) && snap[i]) nw.push(snap[i]);
                });
                widgets = nw;
                saveWidgets();
                renderMainView();
            },
        });
    }

    /* ══════════════════════════════════════════════════
       View 2 — 섹션 상세
       ══════════════════════════════════════════════════ */

    function buildSubWidgetRow(w, topIdx, subIdx) {
        var label = (w.type === 'gallery' ? '갤러리형' : '목록형');
        if (w.title) label += ' — ' + w.title;

        var $el = $('<div>', { class: 'sw-sub-item', 'data-top': topIdx, 'data-sub': subIdx });
        var $row = $('<div>', { class: 'sw-main-row' });

        $row.append($('<span>', {
            class: 'sw-wi-handle sw-sort-inner dashicons dashicons-menu',
            title: '드래그',
        }));
        $row.append($('<span>', { class: 'sw-main-label', text: label }));

        var $panel = buildWidgetPanel(w, function () {
            return (widgets[topIdx] && Array.isArray(widgets[topIdx].items))
                ? widgets[topIdx].items[subIdx] : null;
        }, true); // showWidth = true
        $panel.hide();

        $row.append(
            $('<button>', { class: 'button sw-wi-cfg', type: 'button', title: '설정', html: ICONS.settings })
                .on('click', function (e) {
                    e.preventDefault(); e.stopPropagation();
                    $panel.slideToggle(180);
                    $el.toggleClass('is-open');
                })
        );
        $row.append(
            $('<button>', { class: 'button sw-wi-del', type: 'button', title: '삭제', html: ICONS.close })
                .on('click', function (e) {
                    e.preventDefault(); e.stopPropagation();
                    widgets[topIdx].items.splice(subIdx, 1);
                    saveWidgets();
                    renderSectionView(topIdx);
                })
        );
        $el.append($row, $panel);
        return $el;
    }

    function renderSectionView(idx) {
        activeSectionIdx = idx;
        var sec = widgets[idx];
        if (!sec) { navigateBack(); return; }

        $('#sw-section-view-title').text(sec.title || ('섹션 그룹 ' + (idx + 1)));

        var $detail = $('#sw-section-detail').empty();

        /* 섹션 기본 설정 */
        var $form = $('<div>', { class: 'sw-section-form' });

        $form.append($('<label>', { class: 'sw-panel-label', text: '섹션 제목' }));
        $form.append(
            $('<input>', {
                class: 'sw-wi-title', type: 'text',
                placeholder: '섹션 제목 (선택)', value: sec.title || '',
            }).on('input', function () {
                if (widgets[idx]) {
                    widgets[idx].title = $(this).val();
                    var display = $(this).val() || ('섹션 그룹 ' + (idx + 1));
                    $('#sw-section-view-title').text(display);
                    // 메인 뷰 카드 레이블도 업데이트
                    $('#sw-main-list .sw-main-section-card[data-top="' + idx + '"] .sw-main-label').text(display);
                    saveWidgets();
                }
            })
        );

        var $colsRow = $('<div>', { class: 'sw-wi-panel-row', style: 'margin-top:6px' });
        $colsRow.append($('<span>', { class: 'sw-panel-row-label', text: '열 수' }));
        var $sCols = $('<select>', { class: 'sw-wi-cols' });
        [['1', '1열'], ['2', '2열'], ['3', '3열']].forEach(function (opt) {
            $('<option>', { value: opt[0], text: opt[1] })
                .prop('selected', String(sec.cols || '2') === opt[0])
                .appendTo($sCols);
        });
        $sCols.on('change', function () {
            if (widgets[idx]) { widgets[idx].cols = $(this).val(); saveWidgets(); }
        });
        $colsRow.append($sCols);
        $form.append($colsRow);
        $detail.append($form);

        /* 위젯 목록 */
        $detail.append($('<div>', { class: 'sw-section-divider', text: '위젯 목록' }));

        var $subList = $('<div>', { id: 'sw-sub-list' });
        var items = Array.isArray(sec.items) ? sec.items : [];

        if (items.length === 0) {
            $subList.append($('<p>', { class: 'sw-wi-empty', text: '위젯을 추가하세요.' }));
        } else {
            items.forEach(function (subW, j) {
                $subList.append(buildSubWidgetRow(subW, idx, j));
            });
        }
        $detail.append($subList);

        $subList.sortable({
            handle: '.sw-sort-inner',
            items: '> .sw-sub-item',
            placeholder: 'sw-wi-placeholder',
            axis: 'y',
            tolerance: 'pointer',
            update: function () {
                var snap = (widgets[idx].items || []).slice(), newItems = [];
                $subList.children('.sw-sub-item').each(function () {
                    var j = parseInt($(this).data('sub'), 10);
                    if (!isNaN(j) && snap[j]) newItems.push(snap[j]);
                });
                widgets[idx].items = newItems;
                saveWidgets();
                renderSectionView(idx);
            },
        });

        /* 위젯 추가 버튼 */
        var $addRow = $('<div>', { class: 'sw-section-add-row' });
        var $addBtn = $('<button>', { class: 'button button-secondary sw-section-add-btn', type: 'button', text: '＋ 위젯 추가' });
        var $picker = $('<div>', { class: 'sw-section-picker' }).hide();
        $('<button>', { type: 'button', class: 'button', 'data-type': 'list',    text: ' 목록형' }).prepend(ICONS.list).appendTo($picker);
        $('<button>', { type: 'button', class: 'button', 'data-type': 'gallery', text: ' 갤러리형' }).prepend(ICONS.image).appendTo($picker);

        $addBtn.on('click', function (e) { e.preventDefault(); $picker.slideToggle(150); });
        $picker.find('[data-type]').on('click', function (e) {
            e.preventDefault();
            if (!Array.isArray(widgets[idx].items)) widgets[idx].items = [];
            widgets[idx].items.push({ type: $(this).data('type'), cat: '0', cols: '1', title: '', width: '' });
            saveWidgets();
            renderSectionView(idx);
        });
        $addRow.append($addBtn, $picker);
        $detail.append($addRow);
    }

    /* ══════════════════════════════════════════════════
       네비게이션
       ══════════════════════════════════════════════════ */

    function navigateToSection(idx) {
        renderSectionView(idx);
        $('#sw-layout-builder').addClass('sw-in-section');
    }

    function navigateBack() {
        activeSectionIdx = null;
        $('#sw-layout-builder').removeClass('sw-in-section');
    }

    /* ── 진입점 ───────────────────────────────────────── */

    $(function () {
        if (inCustomizer) {
            wp.customize(SETTING_ID, function (setting) {
                reloadWidgets();
                renderMainView();
                setting.bind(function () {
                    if (!isUpdating) {
                        reloadWidgets();
                        // 외부 변경(undo 등)시 메인으로 복귀
                        navigateBack();
                        renderMainView();
                    }
                });
            });
        } else if ($('#sw-layout-builder').length) {
            reloadWidgets();
            renderMainView();
        }

        /* 뒤로 버튼 */
        $(document).on('click', '#sw-back-btn', function (e) {
            e.preventDefault();
            navigateBack();
        });

        /* 외부 추가 버튼 */
        $(document).on('click', '#sw-add-item', function (e) {
            e.preventDefault();
            $('#sw-item-picker').slideToggle(150);
        });

        $(document).on('click', '#sw-item-picker [data-type]', function (e) {
            e.preventDefault();
            var type = $(this).data('type');
            if (type === 'section') {
                widgets.push({ type: 'section', cols: '2', title: '', items: [] });
            } else {
                widgets.push({ type: type, cat: '0', cols: '2', title: '' });
            }
            saveWidgets();
            renderMainView();
            $('#sw-item-picker').slideUp(150);
        });
    });

})(jQuery);
