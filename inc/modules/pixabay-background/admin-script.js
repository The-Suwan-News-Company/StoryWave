jQuery(document).ready(function($) {
    
    // 소스 설정 저장 (사용 여부 + API 키)
    $('#pbc-save-sources').on('click', function() {
        const enabled = [];
        $('.pbc-source-enabled:checked').each(function() { enabled.push($(this).val()); });
        const keys = {};
        $('.pbc-source-key').each(function() { keys[$(this).data('field')] = $(this).val().trim(); });

        $.ajax({
            url: pbcAjax.ajax_url,
            type: 'POST',
            data: {
                action: 'pbc_save_background',
                action_type: 'save_sources',
                enabled: enabled,
                keys: keys,
                nonce: pbcAjax.nonce
            },
            success: function(response) {
                if (response.success) {
                    showNotice('소스 설정이 저장되었습니다.', 'success');
                    setTimeout(function() { location.reload(); }, 1000);
                } else {
                    showNotice('저장 실패: ' + response.data, 'error');
                }
            },
            error: function() {
                showNotice('서버 오류가 발생했습니다.', 'error');
            }
        });
    });
    
    // 이미지 검색
    $('#pbc-search-btn').on('click', function() {
        const query = $('#pbc-search-input').val().trim();
        
        if (!query) {
            alert('검색어를 입력해주세요.');
            return;
        }
        
        searchImages(query);
    });
    
    // Enter 키로 검색
    $('#pbc-search-input').on('keypress', function(e) {
        if (e.which === 13) {
            $('#pbc-search-btn').click();
        }
    });
    
    // 배경 흐리기 슬라이더
    $('#pbc-blur-amount').on('input', function() {
        $('#pbc-blur-value').text($(this).val() + 'px');
    });
    
    // 투명도 슬라이더
    $('#pbc-opacity-amount').on('input', function() {
        $('#pbc-opacity-value').text($(this).val() + '%');
    });
    
    // 효과 저장
    $('#pbc-save-effects').on('click', function() {
        const blurAmount = $('#pbc-blur-amount').val();
        const opacityAmount = $('#pbc-opacity-amount').val();
        
        $.ajax({
            url: pbcAjax.ajax_url,
            type: 'POST',
            data: {
                action: 'pbc_save_background',
                action_type: 'save_effects',
                blur_amount: blurAmount,
                opacity_amount: opacityAmount,
                nonce: pbcAjax.nonce
            },
            success: function(response) {
                if (response.success) {
                    showNotice('효과가 저장되었습니다!', 'success');
                    setTimeout(function() {
                        location.reload();
                    }, 1000);
                } else {
                    showNotice('저장 실패: ' + response.data, 'error');
                }
            },
            error: function() {
                showNotice('서버 오류가 발생했습니다.', 'error');
            }
        });
    });
    
    // 배경 제거
    $('#pbc-remove-bg').on('click', function() {
        if (!confirm('배경 이미지를 제거하시겠습니까?')) {
            return;
        }
        
        $.ajax({
            url: pbcAjax.ajax_url,
            type: 'POST',
            data: {
                action: 'pbc_save_background',
                action_type: 'remove',
                nonce: pbcAjax.nonce
            },
            success: function(response) {
                if (response.success) {
                    showNotice('배경 이미지가 제거되었습니다.', 'success');
                    setTimeout(function() {
                        location.reload();
                    }, 1000);
                }
            }
        });
    });
    
    // 이미지 검색 함수 — 소스별로 따로 요청해 도착하는 대로 추가
    let searchSeq = 0;
    function searchImages(query) {
        const seq = ++searchSeq;
        const chosen = $('#pbc-search-source').val() || 'all';
        const sources = chosen === 'all'
            ? $('#pbc-search-source option').map(function() { return this.value; }).get().filter(function(v) { return v !== 'all'; })
            : [chosen];
        if (!sources.length) {
            showNotice('사용 가능한 이미지 소스가 없습니다.', 'error');
            return;
        }

        let pending = sources.length;
        let found = 0;
        const errors = [];
        $('#pbc-loading').show();
        $('#pbc-results').empty();

        sources.forEach(function(src) {
            $.ajax({
                url: pbcAjax.ajax_url,
                type: 'POST',
                data: { action: 'pbc_search_images', query: query, source: src, nonce: pbcAjax.nonce },
                success: function(response) {
                    if (seq !== searchSeq) return;
                    if (response.success && response.data.length) {
                        found += response.data.length;
                        displayImages(response.data);
                    } else if (response.data) {
                        errors.push(response.data);
                    }
                },
                error: function() {
                    if (seq !== searchSeq) return;
                    errors.push(src + ': 요청 실패');
                },
                complete: function() {
                    if (seq !== searchSeq) return;
                    if (--pending === 0) {
                        $('#pbc-loading').hide();
                        if (!found) {
                            $('#pbc-results').html('<p>검색 결과가 없습니다.</p>');
                        }
                        if (errors.length) {
                            showNotice(errors.join(' / '), found ? 'info' : 'error');
                        }
                    }
                }
            });
        });
    }
    
    // 이미지 표시 함수
    function displayImages(images) {
        const $results = $('#pbc-results');
        
        images.forEach(function(img) {
            const $item = $('<div class="pbc-image-item"></div>');
            const $img = $('<img loading="lazy" referrerpolicy="no-referrer">').attr('src', img.thumb).attr('alt', img.alt || '');
            const $overlay = $('<div class="pbc-image-overlay"></div>');
            const $btn = $('<button>배경으로 설정</button>');
            const $badge = $('<div class="pbc-img-source"></div>')
                .text(img.source_label + (img.credit ? ' · ' + img.credit : '') + (img.license ? ' · ' + img.license : ''));
            
            $btn.on('click', function() {
                setBackground(img);
            });
            
            $overlay.append($btn);
            $item.append($img).append($badge).append($overlay);
            $results.append($item);
        });
    }
    
    // 배경 설정 함수
    function setBackground(img) {
        $.ajax({
            url: pbcAjax.ajax_url,
            type: 'POST',
            data: {
                action: 'pbc_save_background',
                action_type: 'set',
                image_url: img.full || img.thumb,
                track: img.track || '',
                credit: {
                    source: img.source,
                    credit: img.credit,
                    credit_url: img.credit_url,
                    page_url: img.page_url,
                    license: img.license,
                    license_url: img.license_url
                },
                nonce: pbcAjax.nonce
            },
            success: function(response) {
                if (response.success) {
                    showNotice('배경 이미지가 설정되었습니다!', 'success');
                    setTimeout(function() {
                        location.reload();
                    }, 1000);
                } else {
                    showNotice('설정 실패: ' + response.data, 'error');
                }
            },
            error: function() {
                showNotice('서버 오류가 발생했습니다.', 'error');
            }
        });
    }
    
    // 알림 표시 함수
    function showNotice(message, type) {
        const $notice = $('<div class="pbc-notice ' + type + '"></div>').text(message);
        $('.pbc-container').prepend($notice);
        
        setTimeout(function() {
            $notice.fadeOut(function() {
                $(this).remove();
            });
        }, 3000);
    }
    
});