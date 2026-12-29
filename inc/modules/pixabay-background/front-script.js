jQuery(document).ready(function ($) {
    var currentBg = pbcFront.current_bg || '';
    var currentActive = null;
    var SHOW = 6; // 패널에 보여줄 이미지 수
    var ACTIVE_LABEL = '<i class="fa-solid fa-check"></i> 적용 중';
    var SET_LABEL = '배경 설정';

    // 패널 열기/닫기
    $('#pbc-float-btn').on('click', function () {
        openPanel();
    });

    $('#pbc-panel-close, #pbc-panel-overlay').on('click', function () {
        closePanel();
    });

    function openPanel() {
        $('#pbc-panel').addClass('open');
        $('#pbc-panel-overlay').addClass('open');
        if ($('#pbc-front-grid').children().length === 0) {
            loadRandom();
        }
    }

    function closePanel() {
        $('#pbc-panel').removeClass('open');
        $('#pbc-panel-overlay').removeClass('open');
    }

    // 랜덤 이미지 로드
    $('#pbc-refresh-btn').on('click', function () {
        loadRandom();
    });

    function loadRandom() {
        // 서버가 미리 캐시해 두는 키워드 중에서 고름 → 즉시 표시
        var queries = (pbcFront.random_queries && pbcFront.random_queries.length)
            ? pbcFront.random_queries
            : ['nature', 'landscape', 'sky', 'forest', 'ocean', 'mountain', 'city', 'abstract', 'flower', 'sunset'];
        var q = queries[Math.floor(Math.random() * queries.length)];
        fetchImages(q, true);
    }

    // 검색
    $('#pbc-front-search-btn').on('click', function () {
        doSearch();
    });

    $('#pbc-front-search-input').on('keypress', function (e) {
        if (e.which === 13) doSearch();
    });

    function doSearch() {
        var q = $('#pbc-front-search-input').val().trim();
        if (!q) return;
        fetchImages(q, false);
    }

    /*
     * 소스별로 따로 요청해 먼저 도착한 소스부터 바로 표시.
     * 각 소스에 칸을 나눠 주고(quota), 아직 안 온 소스 칸은 로딩 타일로 표시.
     * 실패/결과 없음인 소스의 칸은 다른 소스 이미지로 채움.
     */
    var searchSeq = 0;

    function fetchImages(query, random) {
        var seq = ++searchSeq;
        var chosen = $('#pbc-front-source').val() || 'all';
        var sources = (chosen === 'all') ? (pbcFront.sources || []) : [chosen];
        if (!sources.length) {
            showMsg('사용 가능한 이미지 소스가 없습니다.', 'error');
            return;
        }

        var state = { sources: sources, pools: {}, done: {}, errors: [] };
        $('#pbc-front-loading').hide();
        renderState(state);

        sources.forEach(function (src) {
            $.ajax({
                url: pbcFront.ajax_url,
                type: 'POST',
                data: { action: 'pbc_front_search', query: query, source: src, nonce: pbcFront.nonce },
                success: function (res) {
                    if (seq !== searchSeq) return; // 이전 검색 결과는 무시
                    if (res.success && res.data.length) {
                        var pool = res.data.slice();
                        if (random) pool.sort(function () { return Math.random() - 0.5; });
                        state.pools[src] = pool;
                    } else {
                        state.pools[src] = [];
                        if (res && res.data) state.errors.push(res.data);
                    }
                },
                error: function () {
                    if (seq !== searchSeq) return;
                    state.pools[src] = [];
                },
                complete: function () {
                    if (seq !== searchSeq) return;
                    state.done[src] = true;
                    renderState(state);
                }
            });
        });
    }

    function renderState(state) {
        var n = state.sources.length;
        var base = Math.floor(SHOW / n), extra = SHOW % n;
        var slots = [];       // 이미지 객체 또는 null(로딩 타일)
        var used = {};
        var deficit = 0;
        var allDone = true;

        state.sources.forEach(function (src, i) {
            var quota = base + (i < extra ? 1 : 0);
            if (!state.done[src]) {
                allDone = false;
                for (var k = 0; k < quota; k++) slots.push(null);
                return;
            }
            var take = (state.pools[src] || []).slice(0, quota);
            used[src] = take.length;
            slots = slots.concat(take);
            deficit += quota - take.length;
        });

        // 비어 있는 칸은 도착한 소스의 남은 이미지로 번갈아 채움
        while (deficit > 0) {
            var added = false;
            state.sources.forEach(function (src) {
                if (deficit <= 0 || !state.done[src]) return;
                var pool = state.pools[src] || [];
                if (used[src] < pool.length) {
                    slots.push(pool[used[src]++]);
                    deficit--;
                    added = true;
                }
            });
            if (!added) break;
        }

        var hasImage = slots.some(function (x) { return x; });
        if (allDone && !hasImage) {
            $('#pbc-front-grid').empty();
            showMsg(state.errors[0] || '이미지를 찾을 수 없습니다.', 'error');
            return;
        }
        renderGrid(slots);
    }

    function renderGrid(images) {
        var $grid = $('#pbc-front-grid');
        $grid.empty();

        images.forEach(function (img) {
            if (!img) {
                $grid.append('<div class="pbc-front-img-item pbc-skeleton"><i class="fa-solid fa-spinner fa-spin"></i></div>');
                return;
            }
            var bgUrl = img.full || img.thumb;
            var isActive = (bgUrl === currentBg);
            var $item = $('<div class="pbc-front-img-item' + (isActive ? ' active' : '') + '"></div>');
            var $img = $('<img loading="lazy" referrerpolicy="no-referrer">').attr('src', img.thumb).attr('alt', img.alt || '');
            var $overlay = $('<div class="pbc-img-overlay"><span>' + (isActive ? ACTIVE_LABEL : SET_LABEL) + '</span></div>');
            var $badge = $('<div class="pbc-img-source"></div>').text(img.source_label + (img.credit ? ' · ' + img.credit : ''));

            if (isActive) {
                currentActive = $item;
            }

            $item.on('click', function () {
                setBackground(bgUrl, $item, img);
            });

            $item.append($img).append($overlay).append($badge);
            $grid.append($item);
        });
    }

    // 배경 설정
    function setBackground(url, $item, img) {
        $.ajax({
            url: pbcFront.ajax_url,
            type: 'POST',
            data: {
                action: 'pbc_front_save',
                image_url: url,
                track: img.track || '',
                credit: {
                    source: img.source,
                    credit: img.credit,
                    credit_url: img.credit_url,
                    page_url: img.page_url,
                    license: img.license,
                    license_url: img.license_url
                },
                nonce: pbcFront.nonce
            },
            success: function (res) {
                if (res.success) {
                    currentBg = url;
                    // UI 업데이트
                    $('#pbc-front-grid .pbc-front-img-item').removeClass('active');
                    $('#pbc-front-grid .pbc-front-img-item .pbc-img-overlay span').html(SET_LABEL);
                    $item.addClass('active');
                    $item.find('.pbc-img-overlay span').html(ACTIVE_LABEL);
                    // 실제 배경 적용
                    applyBgToPage(url);
                    setCredit(res.data && res.data.credit_html);
                    showMsg('배경이 적용되었습니다.', 'success');
                } else {
                    showMsg(res.data || '저장 실패', 'error');
                }
            },
            error: function () {
                showMsg('오류가 발생했습니다.', 'error');
            }
        });
    }

    // 배경 제거
    $('#pbc-remove-btn').on('click', function () {
        $.ajax({
            url: pbcFront.ajax_url,
            type: 'POST',
            data: {
                action: 'pbc_front_remove',
                nonce: pbcFront.nonce
            },
            success: function (res) {
                if (res.success) {
                    currentBg = '';
                    $('#pbc-front-grid .pbc-front-img-item').removeClass('active');
                    $('#pbc-front-grid .pbc-front-img-item .pbc-img-overlay span').html(SET_LABEL);
                    removeBgFromPage();
                    setCredit('');
                    showMsg('배경이 제거되었습니다.', 'success');
                }
            }
        });
    });

    // fixed div 레이어로 배경 적용
    // z-index:-9999 div는 body 배경보다 위에 그려지므로,
    // 활성 시에만 body.pbc-bg-active(background:transparent) 클래스를 추가해
    // 테마 배경을 가리지 않도록 처리
    function applyBgToPage(url) {
        var blur = parseInt(pbcFront.blur, 10) || 0;
        var opacity = (pbcFront.opacity === undefined) ? 100 : parseInt(pbcFront.opacity, 10);
        var bg = document.getElementById('pbc-bg-layer');
        if (!bg) {
            bg = document.createElement('div');
            bg.id = 'pbc-bg-layer';
            document.body.insertBefore(bg, document.body.firstChild);
        }
        bg.style.cssText = 'position:fixed;top:0;left:0;width:100%;height:100%;z-index:-9999;pointer-events:none;'
            + 'background-size:cover;background-position:center;background-repeat:no-repeat;'
            + 'opacity:' + (opacity / 100) + ';'
            + (blur > 0 ? 'filter:blur(' + blur + 'px);transform:scale(1.1);' : '');
        bg.style.backgroundImage = 'url("' + url + '")';
        document.body.classList.add('pbc-bg-active');
    }

    // 출처 표시 갱신 (서버가 이스케이프한 HTML)
    function setCredit(html) {
        var $c = $('#pbc-bg-credit');
        if (!$c.length) return;
        if (html) {
            $c.html(html).show();
        } else {
            $c.empty().hide();
        }
    }

    function removeBgFromPage() {
        var bg = document.getElementById('pbc-bg-layer');
        if (bg) bg.remove();
        document.body.classList.remove('pbc-bg-active');
    }

    function showMsg(msg, type) {
        var $m = $('#pbc-front-msg');
        $m.removeClass('success error').addClass(type).text(msg).show();
        setTimeout(function () { $m.fadeOut(); }, 3000);
    }
});
