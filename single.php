<?php
/**
 * StoryWave 기사 상세 페이지 (single.php)
 *
 * - amber-journal : 전용 레이아웃 (스티키 바 + 공유·프린트·글자크기 + 댓글)
 * - 그 외 스킨    : Fresh(SWN) 스타일 차용 (동일 기능 포함)
 */

extract( sw_skin_vars() );

// amber-journal 이외 스킨 레이아웃 변수
if ( $current_theme_style === 'newyorktimes-style' ) {
    $sw_main_class    = 'py-6 bg-white';
    $sw_sidebar_class = 'nyt-sidebar lg:border-l lg:border-gray-200 lg:pl-6';
} elseif ( $current_theme_style === 'basic' ) {
    $sw_main_class    = 'py-8';
    $sw_sidebar_class = 'basic-sidebar-area';
} elseif ( $current_theme_style !== 'amber-journal' ) {
    $sw_main_class    = 'py-10 bg-slate-50';
    $sw_sidebar_class = '';
}

get_header();

/* ════════════════════════════════════════════════════
   엠버 저널 전용 단독 처리
   ════════════════════════════════════════════════════ */
if ( $current_theme_style === 'amber-journal' ) :
    if ( have_posts() ) : the_post();

    $aj_post_url   = esc_url( get_permalink() );
    $aj_post_title = esc_js( get_the_title() );
    $aj_post_id    = get_the_ID();
?>

<!-- ① 스티키 기사 정보 바 + 열독률 진행바 -->
<div id="sw-sticky-bar" aria-hidden="true">
    <div class="sw-sb-inner <?php echo $container_class; ?>">
        <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="sw-sb-logo hidden sm:block">
            <?php echo esc_html( get_bloginfo( 'name' ) ); ?>
        </a>
        <span class="sw-sb-sep hidden sm:block"></span>
        <div class="flex-1 min-w-0">
            <p class="sw-sb-title"><?php the_title(); ?></p>
            <p class="sw-sb-author"><?php
                $aj_sb_authors = sw_get_post_authors( get_the_ID() );
                $aj_sb_parts   = [];
                foreach ( $aj_sb_authors as $_a ) {
                    $aj_sb_parts[] = $_a['url']
                        ? '<a href="' . esc_url( $_a['url'] ) . '" class="aj-author-link">' . esc_html( $_a['name'] ) . '</a>'
                        : esc_html( $_a['name'] );
                }
                echo implode( ', ', $aj_sb_parts );
            ?> 기자 · <?php echo get_the_date( 'Y.m.d' ); ?></p>
        </div>
        <!-- 글자 크기 (sm 이상) -->
        <?php // AJ sticky bar author ?>
        <div class="aj-fz-ctrl hidden sm:flex" title="글자 크기 조절">
            <button class="aj-fz-btn" onclick="ajFontSize(-1)" id="aj-sb-fz-sm"  title="글자 작게">가<sup style="font-size:.55em;vertical-align:super">−</sup></button>
            <button class="aj-fz-btn" onclick="ajFontSize(0)"  id="aj-sb-fz-md"  title="기본 크기">가</button>
            <button class="aj-fz-btn" onclick="ajFontSize(1)"  id="aj-sb-fz-lg"  title="글자 크게">가<sup style="font-size:.55em;vertical-align:super">+</sup></button>
        </div>
        <span class="sw-sb-share-sep hidden sm:block"></span>
        <!-- 공유 -->
        <div class="flex items-center gap-1">
            <button onclick="ajCopyUrl(this)" class="aj-util-btn" title="URL 복사">
                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
            </button>
            <button onclick="ajShare('facebook')" style="background:#1877F2;border:none;color:#fff;" class="aj-util-btn" title="페이스북">
                <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.469h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.469h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
            </button>
            <button onclick="ajShare('x')" style="background:#000;border:none;color:#fff;" class="aj-util-btn" title="X (Twitter)">
                <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.744l7.73-8.835L1.254 2.25H8.08l4.261 5.638 5.903-5.638zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
            </button>
            <?php if ( function_exists( 'sw_kakao_enabled' ) && sw_kakao_enabled() ) : // 카카오 키가 있을 때만 ?>
            <button onclick="ajShare('kakao')" style="background:#FEE500;border:none;color:#000;" class="aj-util-btn" title="카카오톡">
                <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M12 3C6.477 3 2 6.477 2 10.778c0 2.753 1.81 5.15 4.534 6.516-.178.617-.574 2.23-.657 2.576-.1.428.157.422.33.308.136-.09 2.157-1.454 3.027-2.04.25.035.504.053.766.053 5.52 0 10-3.477 10-7.778C20 6.477 17.52 3 12 3z"/></svg>
            </button>
            <?php endif; ?>
        </div>
    </div>
    <div id="sw-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div>
</div>

<main class="aj-main flex-grow">
    <div class="<?php echo $container_class; ?>">
        <div class="aj-single-layout">

            <!-- ═══ 기사 본문 ═══ -->
            <article class="aj-single-article" id="aj-article" itemscope itemtype="https://schema.org/NewsArticle">

                <?php if ( has_post_thumbnail() ) : ?>
                <?php the_post_thumbnail( 'large', [ 'class' => 'aj-single-hero', 'itemprop' => 'image' ] ); ?>
                <?php else : ?>
                <div class="aj-single-hero aspect-[21/9] bg-slate-100"><?php echo sw_nothumb(); ?></div>
                <?php endif; ?>

                <div class="aj-single-body">

                    <!-- 카테고리 태그 -->
                    <div class="aj-single-kicker">
                        <?php foreach ( get_the_category() as $aj_sc ) : ?>
                        <a href="<?php echo esc_url( get_category_link( $aj_sc->term_id ) ); ?>" class="aj-cat-tag">
                            <?php echo esc_html( $aj_sc->name ); ?>
                        </a>
                        <?php endforeach; ?>
                    </div>

                    <!-- 제목 -->
                    <h1 class="aj-single-title" itemprop="headline"><?php the_title(); ?></h1>

                    <!-- 메타 + 유틸 툴바 -->
                    <div class="aj-single-meta">
                        <span><strong>기자</strong>
                        <?php
                        $aj_byline_authors = sw_get_post_authors( get_the_ID() );
                        $aj_byline_parts   = [];
                        foreach ( $aj_byline_authors as $_a ) {
                            $aj_byline_parts[] = $_a['url']
                                ? '<a href="' . esc_url( $_a['url'] ) . '" class="aj-author-link">' . esc_html( $_a['name'] ) . '</a>'
                                : esc_html( $_a['name'] );
                        }
                        echo implode( ', ', $aj_byline_parts );
                        ?></span>
                        <span aria-hidden="true">·</span>
                        <span itemprop="datePublished" content="<?php echo esc_attr( get_the_date( 'c' ) ); ?>">
                            <?php echo get_the_date( 'Y년 n월 j일 H:i' ); ?>
                        </span>
                        <?php if ( get_the_modified_date( 'U' ) !== get_the_date( 'U' ) ) : ?>
                        <span aria-hidden="true">·</span>
                        <span style="color:var(--aj-amber);" itemprop="dateModified" content="<?php echo esc_attr( get_the_modified_date( 'c' ) ); ?>">
                            <?php echo get_the_modified_date( 'Y.m.d H:i' ); ?> 수정
                        </span>
                        <?php endif; ?>

                        <!-- 유틸 툴바: 글자 크기 / 프린트 / 공유 -->
                        <div class="aj-util-toolbar" style="margin-left:auto;">
                            <!-- 글자 크기 -->
                            <div class="aj-fz-ctrl" title="글자 크기 조절">
                                <button class="aj-fz-btn" onclick="ajFontSize(-1)" id="aj-hdr-fz-sm"  title="글자 작게">가<sup style="font-size:.55em;vertical-align:super">−</sup></button>
                                <button class="aj-fz-btn" onclick="ajFontSize(0)"  id="aj-hdr-fz-md"  title="기본 크기">가</button>
                                <button class="aj-fz-btn" onclick="ajFontSize(1)"  id="aj-hdr-fz-lg"  title="글자 크게">가<sup style="font-size:.55em;vertical-align:super">+</sup></button>
                            </div>
                            <span class="aj-util-sep"></span>
                            <!-- 프린트 -->
                            <button onclick="window.print()" class="aj-util-btn" title="프린트">
                                <svg width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            </button>
                            <!-- URL 복사 -->
                            <button onclick="ajCopyUrl(this)" class="aj-util-btn" title="URL 복사">
                                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                            </button>
                            <span class="aj-util-sep"></span>
                            <!-- SNS 공유 -->
                            <button onclick="ajShare('facebook')" style="background:#1877F2;border:none;color:#fff;" class="aj-util-btn" title="페이스북">
                                <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.469h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.469h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                            </button>
                            <button onclick="ajShare('x')" style="background:#000;border:none;color:#fff;" class="aj-util-btn" title="X (Twitter)">
                                <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.744l7.73-8.835L1.254 2.25H8.08l4.261 5.638 5.903-5.638zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                            </button>
                            <?php if ( function_exists( 'sw_kakao_enabled' ) && sw_kakao_enabled() ) : // 카카오 키가 있을 때만 ?>
                            <button onclick="ajShare('kakao')" style="background:#FEE500;border:none;color:#000;" class="aj-util-btn" title="카카오톡">
                                <svg width="14" height="14" fill="currentColor" viewBox="0 0 24 24"><path d="M12 3C6.477 3 2 6.477 2 10.778c0 2.753 1.81 5.15 4.534 6.516-.178.617-.574 2.23-.657 2.576-.1.428.157.422.33.308.136-.09 2.157-1.454 3.027-2.04.25.035.504.053.766.053 5.52 0 10-3.477 10-7.778C20 6.477 17.52 3 12 3z"/></svg>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- 본문 -->
                    <div class="aj-article-content" id="aj-article-body" itemprop="articleBody">
                        <?php the_content(); ?>
                    </div>

                    <!-- 태그 -->
                    <?php $aj_tags = get_the_tags(); ?>
                    <?php if ( $aj_tags ) : ?>
                    <div style="margin-top:2rem;padding-top:1rem;border-top:1px solid var(--aj-border);display:flex;flex-wrap:wrap;gap:0.4rem;">
                        <?php foreach ( $aj_tags as $aj_tag ) : ?>
                        <a href="<?php echo esc_url( get_tag_link( $aj_tag->term_id ) ); ?>"
                           style="font-size:0.75rem;padding:0.25rem 0.7rem;border:1px solid var(--aj-border);border-radius:9999px;color:var(--aj-muted);text-decoration:none;transition:border-color 0.15s,color 0.15s;"
                           onmouseover="this.style.borderColor='var(--aj-amber)';this.style.color='var(--aj-amber)';"
                           onmouseout="this.style.borderColor='var(--aj-border)';this.style.color='var(--aj-muted)';">
                            #<?php echo esc_html( $aj_tag->name ); ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- 기사 반응 버튼 (AJ) -->
                    <?php
                    $aj_rx_types = sw_reaction_types();
                    $aj_rx_data  = get_post_meta( get_the_ID(), 'sw_reactions', true );
                    $aj_rx_data  = is_array( $aj_rx_data ) ? $aj_rx_data : [];
                    $aj_rx_mine  = sw_get_user_reactions( get_the_ID() );
                    $aj_rx_nonce = wp_create_nonce( 'sw_reaction_nonce' );
                    ?>
                    <div class="aj-reactions sw-reactions"
                         id="sw-reactions"
                         data-post-id="<?php echo get_the_ID(); ?>"
                         data-nonce="<?php echo esc_attr( $aj_rx_nonce ); ?>"
                         data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
                        <p class="sw-rx-label">이 기사에 반응을 남겨주세요</p>
                        <div class="sw-rx-btns">
                        <?php foreach ( $aj_rx_types as $rtype => $rinfo ) :
                            $rcount  = (int) ( $aj_rx_data[ $rtype ] ?? 0 );
                            $ractive = in_array( $rtype, $aj_rx_mine, true );
                        ?>
                        <button class="sw-rx-btn<?php echo $ractive ? ' is-reacted' : ''; ?>"
                                data-type="<?php echo esc_attr( $rtype ); ?>"
                                aria-label="<?php echo esc_attr( $rinfo['label'] ); ?>"
                                aria-pressed="<?php echo $ractive ? 'true' : 'false'; ?>">
                            <span class="sw-rx-emoji" aria-hidden="true"><?php echo $rinfo['icon']; ?></span>
                            <span class="sw-rx-name"><?php echo esc_html( $rinfo['label'] ); ?></span>
                            <span class="sw-rx-count" id="sw-rx-count-<?php echo esc_attr( $rtype ); ?>"><?php echo $rcount > 0 ? number_format( $rcount ) : ''; ?></span>
                        </button>
                        <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 기자 프로필 서명 (복수 저자 지원) -->
                    <?php
                    $aj_bio_authors = sw_get_post_authors( get_the_ID(), 64, 'aj-author-avatar' );
                    if ( $aj_bio_authors ) :
                        foreach ( $aj_bio_authors as $_ba ) :
                            if ( ! $_ba['name'] ) continue;
                    ?>
                    <div class="aj-author-bio">
                        <?php if ( $_ba['url'] ) : ?>
                        <a href="<?php echo esc_url( $_ba['url'] ); ?>" class="aj-author-bio-link" aria-label="<?php echo esc_attr( $_ba['name'] ); ?> 기자 페이지">
                            <?php echo $_ba['avatar_html']; ?>
                        </a>
                        <?php else : ?>
                        <span class="aj-author-bio-link"><?php echo $_ba['avatar_html']; ?></span>
                        <?php endif; ?>
                        <div class="aj-author-bio-body">
                            <p class="aj-author-bio-label">기자 프로필</p>
                            <?php if ( $_ba['url'] ) : ?>
                            <a href="<?php echo esc_url( $_ba['url'] ); ?>" class="aj-author-bio-name"><?php echo esc_html( $_ba['name'] ); ?></a>
                            <?php else : ?>
                            <span class="aj-author-bio-name"><?php echo esc_html( $_ba['name'] ); ?></span>
                            <?php endif; ?>
                            <?php if ( $_ba['description'] ) : ?>
                            <p class="aj-author-bio-desc"><?php echo esc_html( $_ba['description'] ); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; endif; ?>

                    <!-- 이전 / 다음 기사 네비 -->
                    <?php
                    $aj_prev = get_previous_post();
                    $aj_next = get_next_post();
                    if ( $aj_prev || $aj_next ) :
                    ?>
                    <nav class="aj-single-nav" aria-label="이전 다음 기사">
                        <?php if ( $aj_prev ) : ?>
                        <a href="<?php echo esc_url( get_permalink( $aj_prev ) ); ?>" class="aj-nav-btn aj-nav-prev">
                            <span class="aj-nav-label">← 이전 기사</span>
                            <span class="aj-nav-title"><?php echo esc_html( get_the_title( $aj_prev ) ); ?></span>
                        </a>
                        <?php else : ?><span></span><?php endif; ?>
                        <?php if ( $aj_next ) : ?>
                        <a href="<?php echo esc_url( get_permalink( $aj_next ) ); ?>" class="aj-nav-btn aj-nav-next">
                            <span class="aj-nav-label">다음 기사 →</span>
                            <span class="aj-nav-title"><?php echo esc_html( get_the_title( $aj_next ) ); ?></span>
                        </a>
                        <?php endif; ?>
                    </nav>
                    <?php endif; ?>

                    <!-- ── 댓글 영역 ── -->
                    <?php if ( comments_open() || get_comments_number() ) : ?>
                    <section class="aj-comments" id="comments">
                        <h2 class="aj-comments-title">
                            <span class="aj-widget-mark"></span>
                            댓글
                            <span style="color:var(--aj-amber);font-size:0.9em;"><?php echo get_comments_number( '0', '1', '%' ); ?></span>
                        </h2>

                        <?php if ( have_comments() ) : ?>
                        <div style="margin-bottom:1.25rem;">
                            <?php
                            wp_list_comments( [
                                'style'       => 'ol',
                                'type'        => 'comment',
                                'short_ping'  => true,
                                'avatar_size' => 32,
                                'callback'    => 'sw_aj_comment_cb',
                            ] );
                            ?>
                        </div>
                        <?php if ( get_comment_pages_count() > 1 && get_option( 'page_comments' ) ) : ?>
                        <nav style="margin-bottom:1rem;font-size:0.8rem;display:flex;gap:0.5rem;">
                            <?php previous_comments_link( '← 이전 댓글' ); ?>
                            <?php next_comments_link( '다음 댓글 →' ); ?>
                        </nav>
                        <?php endif; ?>
                        <?php endif; ?>

                        <div class="aj-comment-form-wrap">
                        <?php
                        comment_form( [
                            'id_form'              => 'aj-comment-form',
                            'class_form'           => 'aj-comment-form-inner',
                            'title_reply'          => '댓글 작성',
                            'title_reply_to'       => '%s에게 댓글 작성',
                            'cancel_reply_link'    => '취소',
                            'label_submit'         => '댓글 등록',
                            'submit_button'        => '<input name="%1$s" type="submit" id="%2$s" class="aj-comment-submit" value="%4$s">',
                            'comment_field'        => '<p class="comment-form-comment"><label for="comment">댓글 <span class="required">*</span></label><textarea id="comment" name="comment" rows="5" required></textarea></p>',
                            'fields'               => [
                                'author' => '<div id="comment-form-meta"><p class="comment-form-author"><label for="author">이름 <span class="required">*</span></label><input id="author" name="author" type="text" value="' . esc_attr( isset( $_COOKIE['comment_author_' . COOKIEHASH] ) ? $_COOKIE['comment_author_' . COOKIEHASH] : '' ) . '" size="30" maxlength="245" required></p>',
                                'email'  => '<p class="comment-form-email"><label for="email">이메일 <span class="required">*</span></label><input id="email" name="email" type="email" value="' . esc_attr( isset( $_COOKIE['comment_author_email_' . COOKIEHASH] ) ? $_COOKIE['comment_author_email_' . COOKIEHASH] : '' ) . '" size="30" maxlength="100" required></p></div>',
                                'url'    => '',
                            ],
                            'comment_notes_before' => '',
                            'comment_notes_after'  => '',
                        ] );
                        ?>
                        </div><!-- /.aj-comment-form-wrap -->
                    </section>
                    <?php endif; ?>

                </div><!-- /.aj-single-body -->
            </article>

            <!-- ═══ 사이드바 ═══ -->
            <aside class="aj-sidebar">

                <!-- 많이 본 기사 위젯 -->
                <div class="aj-widget">
                    <div class="aj-widget-head">
                        <span class="aj-widget-mark"></span>
                        <h2 class="aj-widget-title">많이 본 기사</h2>
                        <span style="margin-left:auto;font-size:0.68rem;color:var(--aj-amber);font-weight:700;">HOT</span>
                    </div>
                    <?php echo sw_aj_hot_news_html(); ?>
                </div>

                <!-- 인기 검색어 위젯 -->
                <div class="aj-widget">
                    <div class="aj-widget-head">
                        <span class="aj-widget-mark"></span>
                        <h2 class="aj-widget-title">인기 검색어</h2>
                        <span style="margin-left:auto;font-size:0.68rem;color:#9ca3af;">최근 7일</span>
                    </div>
                    <?php echo sw_aj_popular_keywords_html(); ?>
                </div>

                <!-- 기자 순위 위젯 -->
                <?php echo sw_reporter_rank_widget_html( 'aj' ); ?>

                <!-- 추천 기사 위젯 -->
                <?php
                $aj_s_picks_custom = get_theme_mod( 'sw_aj_picks_title', '' );
                $aj_s_picks_cat    = get_theme_mod( 'sw_aj_picks_cat', '' );
                $aj_s_cat_obj      = $aj_s_picks_cat ? get_category_by_slug( $aj_s_picks_cat ) : null;
                $aj_s_title        = $aj_s_picks_custom
                    ? esc_html( $aj_s_picks_custom )
                    : ( $aj_s_cat_obj ? esc_html( $aj_s_cat_obj->name ) . ' 추천' : '추천 기사' );
                ?>
                <div class="aj-widget">
                    <div class="aj-widget-head">
                        <span class="aj-widget-mark"></span>
                        <h2 class="aj-widget-title"><?php echo $aj_s_title; ?></h2>
                    </div>
                    <?php echo sw_aj_picks_html(); ?>
                </div>

                <!-- 사이드 배너 -->
                <?php $aj_s_banner = get_theme_mod( 'sw_banner_side', '' ); ?>
                <?php if ( $aj_s_banner ) : ?>
                <div style="overflow:hidden;"><?php echo $aj_s_banner; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
                <?php endif; ?>

            </aside>

        </div><!-- /.aj-single-layout -->
    </div><!-- /.container -->
</main>

<script>
(function () {
    var progressBar = document.getElementById('sw-progress-bar');
    var stickyBar   = document.getElementById('sw-sticky-bar');
    var article     = document.getElementById('aj-article');
    var articleBody = document.getElementById('aj-article-body');
    var articleHdr  = article ? article.querySelector('.aj-single-title') : null;
    var gnav        = document.getElementById('aj-gnav');

    if (!stickyBar || !article) return;

    function getAdminBarH() {
        var ab = document.getElementById('wpadminbar');
        return ab ? ab.getBoundingClientRect().height : 0;
    }
    function getNavH() {
        return gnav ? getAdminBarH() + gnav.offsetHeight : getAdminBarH();
    }
    function positionStickyBar() {
        stickyBar.style.top = stickyBar.classList.contains('is-visible')
            ? getAdminBarH() + 'px' : getNavH() + 'px';
    }
    positionStickyBar();
    window.addEventListener('resize', positionStickyBar, { passive: true });

    function onScroll() {
        var scrollY = window.scrollY || document.documentElement.scrollTop;
        var winH    = window.innerHeight;

        if (progressBar && articleBody) {
            var bodyTop = articleBody.getBoundingClientRect().top + scrollY;
            var bodyEnd = bodyTop + articleBody.offsetHeight - winH;
            var pct = bodyEnd > bodyTop
                ? Math.min(100, Math.max(0, (scrollY - bodyTop) / (bodyEnd - bodyTop) * 100)) : 0;
            progressBar.style.width = pct + '%';
            progressBar.setAttribute('aria-valuenow', Math.round(pct));
        }

        if (articleHdr) {
            var show = articleHdr.getBoundingClientRect().bottom < getNavH();
            stickyBar.classList.toggle('is-visible', show);
            stickyBar.setAttribute('aria-hidden', show ? 'false' : 'true');
            positionStickyBar();
        }
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    /* ── 글자 크기 조절 ── */
    var FS_KEY    = 'aj_font_size';
    var FS_LEVELS = [
        { size: '0.9375rem', lh: '1.75' },
        { size: '1.0rem',    lh: '1.9'  },
        { size: '1.1875rem', lh: '2.0'  }
    ];
    var fsIdx = 1;
    try {
        var saved = parseInt(localStorage.getItem(FS_KEY), 10);
        if (!isNaN(saved) && saved >= 0 && saved <= 2) fsIdx = saved;
    } catch (e) {}

    function applyFontSize(idx) {
        fsIdx = Math.max(0, Math.min(2, idx));
        if (articleBody) {
            articleBody.style.fontSize   = FS_LEVELS[fsIdx].size;
            articleBody.style.lineHeight = FS_LEVELS[fsIdx].lh;
        }
        var btnSets = [
            ['aj-sb-fz-sm',  'aj-sb-fz-md',  'aj-sb-fz-lg'],
            ['aj-hdr-fz-sm', 'aj-hdr-fz-md', 'aj-hdr-fz-lg']
        ];
        btnSets.forEach(function (set) {
            set.forEach(function (id, i) {
                var btn = document.getElementById(id);
                if (btn) btn.classList.toggle('aj-fz-active', i === fsIdx);
            });
        });
        try { localStorage.setItem(FS_KEY, String(fsIdx)); } catch (e) {}
    }
    window.ajFontSize = function (dir) { applyFontSize(dir === 0 ? 1 : fsIdx + dir); };
    applyFontSize(fsIdx);

    /* ── SNS 공유 ── */
    window.ajShare = function (platform) {
        if (window.swTrackShare) window.swTrackShare(platform);
        var url   = encodeURIComponent(location.href);
        var title = encodeURIComponent(document.title);
        if (platform === 'facebook') {
            window.open('https://www.facebook.com/sharer/sharer.php?u=' + url, '_blank', 'width=620,height=440,noopener,noreferrer');
        } else if (platform === 'x') {
            window.open('https://twitter.com/intent/tweet?url=' + url + '&text=' + title, '_blank', 'width=620,height=440,noopener,noreferrer');
        } else if (platform === 'kakao') {
            /* 카카오 SDK 헬퍼 (assets/js/kakao-share.js) — 키 미설정 시 URL 복사로 폴백 */
            if (window.swKakaoShare) window.swKakaoShare();
            else navigator.clipboard.writeText(location.href)
                    .then(function () { alert('URL이 클립보드에 복사되었습니다.'); })
                    .catch(function () { alert(location.href); });
        }
    };

    /* ── URL 복사 ── */
    window.ajCopyUrl = function (btn) {
        var orig = btn ? btn.title : '';
        function done() {
            if (btn) { btn.title = '복사 완료!'; setTimeout(function () { btn.title = orig; }, 1500); }
            alert('URL이 클립보드에 복사되었습니다.');
        }
        if (navigator.clipboard) {
            navigator.clipboard.writeText(location.href).then(done).catch(function () {
                var ta = document.createElement('textarea');
                ta.value = location.href; document.body.appendChild(ta);
                ta.select(); document.execCommand('copy'); document.body.removeChild(ta); done();
            });
        } else {
            var ta = document.createElement('textarea');
            ta.value = location.href; document.body.appendChild(ta);
            ta.select(); document.execCommand('copy'); document.body.removeChild(ta); done();
        }
    };

    /* ── 기사 반응 버튼 ── */
    (function () {
        var rxBar = document.getElementById('sw-reactions');
        if (!rxBar) return;

        var postId   = rxBar.dataset.postId;
        var nonce    = rxBar.dataset.nonce;
        var ajaxUrl  = rxBar.dataset.ajax;
        var LS_KEY   = 'sw_rx_' + postId;
        var loggedIn = <?php echo is_user_logged_in() ? 'true' : 'false'; ?>;

        /* 비로그인: localStorage 에서 기존 반응 복원 */
        if (!loggedIn) {
            try {
                var saved = localStorage.getItem(LS_KEY);
                if (saved) {
                    var b = rxBar.querySelector('[data-type="' + saved + '"]');
                    if (b) { b.classList.add('is-reacted'); b.setAttribute('aria-pressed', 'true'); }
                }
            } catch (e) {}
        }

        rxBar.addEventListener('click', function (e) {
            var btn = e.target.closest('.sw-rx-btn');
            if (!btn || btn.disabled) return;

            var type      = btn.dataset.type;
            var isReacted = btn.classList.contains('is-reacted');
            var prevBtn   = rxBar.querySelector('.sw-rx-btn.is-reacted');

            /* Optimistic UI */
            rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) {
                b.classList.remove('is-reacted');
                b.setAttribute('aria-pressed', 'false');
            });
            if (!isReacted) {
                btn.classList.add('is-reacted');
                btn.setAttribute('aria-pressed', 'true');
            }

            /* AJAX */
            var fd = new FormData();
            fd.append('action',  'sw_react');
            fd.append('nonce',   nonce);
            fd.append('post_id', postId);
            fd.append('type',    type);

            /* 응답 전에는 다시 누를 수 없게 해 중복 집계를 막는다 */
            rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) { b.disabled = true; });
            fetch(ajaxUrl, { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success) return;
                    var d = res.data;

                    /* 카운트 갱신 */
                    var cEl = document.getElementById('sw-rx-count-' + d.type);
                    if (cEl) cEl.textContent = d.count > 0 ? Number(d.count).toLocaleString() : '';

                    if (d.prev_type !== undefined) {
                        var pEl = document.getElementById('sw-rx-count-' + d.prev_type);
                        if (pEl) pEl.textContent = d.prev_count > 0 ? Number(d.prev_count).toLocaleString() : '';
                    }

                    /* 버튼 상태 서버 응답 기준으로 재조정 */
                    rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) {
                        b.classList.remove('is-reacted');
                        b.setAttribute('aria-pressed', 'false');
                    });
                    if (d.active) {
                        var ab = rxBar.querySelector('[data-type="' + d.type + '"]');
                        if (ab) { ab.classList.add('is-reacted'); ab.setAttribute('aria-pressed', 'true'); }
                    }

                    /* localStorage (비로그인 중복 방지) */
                    if (!loggedIn) {
                        try {
                            if (d.active) { localStorage.setItem(LS_KEY, d.type); }
                            else          { localStorage.removeItem(LS_KEY); }
                        } catch (e) {}
                    }
                })
                .catch(function () {
                    /* 실패 시 Optimistic UI 되돌리기 */
                    rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) {
                        b.classList.remove('is-reacted');
                        b.setAttribute('aria-pressed', 'false');
                    });
                    if (prevBtn) { prevBtn.classList.add('is-reacted'); prevBtn.setAttribute('aria-pressed', 'true'); }
                })
                .finally(function () {
                    rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) { b.disabled = false; });
                });
        });
    })();
})();
</script>

    <?php endif; /* have_posts */
    get_footer();
    return;
endif; /* amber-journal */

/* ════════════════════════════════════════════════════
   나머지 스킨 — Fresh(SWN) 스타일 차용
   ════════════════════════════════════════════════════ */
if ( have_posts() ) : the_post();
    $sw_s_url   = esc_url( get_permalink() );
    $sw_s_title = esc_js( get_the_title() );
?>
<!-- 스티키 기사 정보 바 + 열독률 진행바 -->
<div id="sw-sticky-bar" aria-hidden="true">
    <div class="sw-sb-inner <?php echo esc_attr( $container_class ); ?>">
        <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="sw-sb-logo hidden sm:block">
            <?php echo esc_html( get_bloginfo( 'name' ) ); ?>
        </a>
        <span class="sw-sb-sep hidden sm:block"></span>
        <div class="flex-1 min-w-0">
            <p class="sw-sb-title"><?php the_title(); ?></p>
            <p class="sw-sb-author"><?php
                $sw_sb_authors = sw_get_post_authors( get_the_ID() );
                $sw_sb_parts   = [];
                foreach ( $sw_sb_authors as $_a ) {
                    $sw_sb_parts[] = $_a['url']
                        ? '<a href="' . esc_url( $_a['url'] ) . '" style="color:inherit;text-decoration:none;font-weight:600;">' . esc_html( $_a['name'] ) . '</a>'
                        : '<span style="font-weight:600;">' . esc_html( $_a['name'] ) . '</span>';
                }
                echo implode( ', ', $sw_sb_parts );
            ?> 기자 · <?php echo get_the_date( 'Y.m.d' ); ?></p>
        </div>
        <div class="sw-font-ctrl hidden sm:flex" title="글자 크기 조절">
            <button class="sw-fz-sm" onclick="swFontSize(-1)" id="sw-fz-small" title="글자 작게">가<sup style="font-size:.55em;vertical-align:super">−</sup></button>
            <button class="sw-fz-md" onclick="swFontSize(0)"  id="sw-fz-mid"   title="기본 크기">가</button>
            <button class="sw-fz-lg" onclick="swFontSize(1)"  id="sw-fz-large" title="글자 크게">가<sup style="font-size:.55em;vertical-align:super">+</sup></button>
        </div>
        <span class="sw-sb-share-sep hidden sm:block"></span>
        <div class="flex items-center gap-1">
            <button onclick="swCopyUrl(this)" class="p-1.5 border border-slate-200 rounded hover:bg-slate-50 transition" title="URL 복사"><svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg></button>
            <button onclick="swShare('facebook')" class="p-1.5 bg-[#1877F2] rounded text-white hover:opacity-90 transition" title="페이스북"><svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.469h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.469h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg></button>
            <button onclick="swShare('twitter')" class="p-1.5 bg-[#000] rounded text-white hover:opacity-90 transition" title="X"><svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.744l7.73-8.835L1.254 2.25H8.08l4.261 5.638 5.903-5.638zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg></button>
            <?php if ( function_exists( 'sw_kakao_enabled' ) && sw_kakao_enabled() ) : // 카카오 키가 있을 때만 ?>
            <button onclick="swShare('kakao')" class="p-1.5 bg-[#FEE500] rounded text-[#000] hover:opacity-90 transition" title="카카오톡"><svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M12 3C6.477 3 2 6.477 2 10.778c0 2.753 1.81 5.15 4.534 6.516-.178.617-.574 2.23-.657 2.576-.1.428.157.422.33.308.136-.09 2.157-1.454 3.027-2.04.25.035.504.053.766.053 5.52 0 10-3.477 10-7.778C20 6.477 17.52 3 12 3z"/></svg></button>
            <?php endif; ?>
        </div>
    </div>
    <div id="sw-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"></div>
</div>

<main class="flex-grow <?php echo isset( $sw_main_class ) ? $sw_main_class : 'py-10 bg-slate-50'; ?>">
    <div class="<?php echo $container_class; ?> grid grid-cols-1 lg:grid-cols-4 gap-8">

        <!-- 본문 -->
        <div class="lg:col-span-3" id="sw-article">
            <article class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">

                <?php if ( has_post_thumbnail() ) : ?>
                <?php the_post_thumbnail( 'large', [ 'class' => 'w-full max-h-[420px] object-cover block' ] ); ?>
                <?php else : ?>
                <div class="w-full aspect-[21/9] max-h-[420px] bg-slate-100"><?php echo sw_nothumb(); ?></div>
                <?php endif; ?>

                <div class="p-6 md:p-8">
                    <div class="flex flex-wrap gap-2 mb-3">
                        <?php foreach ( get_the_category() as $sw_sc ) : ?>
                        <a href="<?php echo esc_url( get_category_link( $sw_sc->term_id ) ); ?>"
                           class="text-xs font-bold bg-blue-50 text-blue-700 px-2 py-0.5 rounded hover:bg-blue-100 transition">
                            <?php echo esc_html( $sw_sc->name ); ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <h1 class="text-2xl md:text-3xl font-black text-slate-900 leading-tight tracking-tight mb-4">
                        <?php the_title(); ?>
                    </h1>
                    <header class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-500 pb-4 mb-6 border-b-2 border-slate-900" id="sw-article-hdr">
                        <div class="flex flex-wrap items-center gap-3">
                        <?php
                        $sw_byline_authors = sw_get_post_authors( get_the_ID() );
                        $sw_byline_parts   = [];
                        foreach ( $sw_byline_authors as $_a ) {
                            $sw_byline_parts[] = $_a['url']
                                ? '<a href="' . esc_url( $_a['url'] ) . '" class="font-medium text-slate-700 hover:text-blue-600 transition">' . esc_html( $_a['name'] ) . '</a>'
                                : '<span class="font-medium text-slate-700">' . esc_html( $_a['name'] ) . '</span>';
                        }
                        echo implode( '<span class="text-slate-300">, </span>', $sw_byline_parts );
                        ?><span class="text-slate-500 text-sm">기자</span>
                            <span>·</span>
                            <span><?php echo get_the_date( 'Y.m.d H:i' ); ?></span>
                            <?php if ( get_the_modified_date( 'U' ) !== get_the_date( 'U' ) ) : ?>
                            <span>·</span>
                            <span class="text-blue-500"><?php echo get_the_modified_date( 'Y.m.d H:i' ); ?> 수정</span>
                            <?php endif; ?>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <div class="sw-font-ctrl" title="글자 크기 조절">
                                <button class="sw-fz-sm" onclick="swFontSize(-1)" id="sw-hdr-fz-small" title="글자 작게">가<sup style="font-size:.55em;vertical-align:super">−</sup></button>
                                <button class="sw-fz-md" onclick="swFontSize(0)"  id="sw-hdr-fz-mid"   title="기본 크기">가</button>
                                <button class="sw-fz-lg" onclick="swFontSize(1)"  id="sw-hdr-fz-large" title="글자 크게">가<sup style="font-size:.55em;vertical-align:super">+</sup></button>
                            </div>
                            <span class="w-px h-5 bg-slate-200"></span>
                            <button onclick="window.print()" class="p-1.5 border border-slate-200 rounded hover:bg-slate-50 transition" title="프린트"><svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"></path></svg></button>
                            <button onclick="swCopyUrl(this)" class="p-1.5 border border-slate-200 rounded hover:bg-slate-50 transition" title="URL 복사"><svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg></button>
                            <button onclick="swShare('facebook')" class="p-1.5 bg-[#1877F2] rounded text-white hover:opacity-90 transition" title="페이스북"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.469h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.469h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg></button>
                            <button onclick="swShare('twitter')" class="p-1.5 bg-[#000] rounded text-white hover:opacity-90 transition" title="X"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-4.714-6.231-5.401 6.231H2.744l7.73-8.835L1.254 2.25H8.08l4.261 5.638 5.903-5.638zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg></button>
                            <?php if ( function_exists( 'sw_kakao_enabled' ) && sw_kakao_enabled() ) : // 카카오 키가 있을 때만 ?>
                            <button onclick="swShare('kakao')" class="p-1.5 bg-[#FEE500] rounded text-[#000] hover:opacity-90 transition" title="카카오톡"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12 3C6.477 3 2 6.477 2 10.778c0 2.753 1.81 5.15 4.534 6.516-.178.617-.574 2.23-.657 2.576-.1.428.157.422.33.308.136-.09 2.157-1.454 3.027-2.04.25.035.504.053.766.053 5.52 0 10-3.477 10-7.824S17.523 3 12 3z"/></svg></button>
                            <?php endif; ?>
                        </div>
                    </header>

                    <div id="sw-article-body" class="text-slate-700 text-[1.0625rem] leading-[1.85] mb-8 break-words
                        [&_h1]:text-2xl [&_h1]:font-black [&_h1]:text-slate-900 [&_h1]:mt-8
                        [&_h2]:text-xl [&_h2]:font-black [&_h2]:text-slate-900 [&_h2]:mt-8
                        [&_h3]:text-lg [&_h3]:font-bold [&_h3]:mt-6
                        [&_h4]:text-base [&_h4]:font-bold [&_h4]:text-slate-900 [&_h4]:mt-6
                        [&_h5]:text-sm [&_h5]:font-bold [&_h5]:text-slate-800 [&_h5]:mt-5
                        [&_h6]:text-sm [&_h6]:font-semibold [&_h6]:text-slate-600 [&_h6]:uppercase [&_h6]:tracking-wide [&_h6]:mt-5
                        [&_img]:rounded-lg [&_img]:my-4 [&_img]:max-w-full
                        [&_a]:text-blue-600 [&_a]:underline
                        [&_blockquote]:border-l-4 [&_blockquote]:border-blue-500
                        [&_blockquote]:pl-4 [&_blockquote]:italic [&_blockquote]:text-slate-500
                        [&_ul]:list-disc [&_ul]:pl-5 [&_ul]:my-3
                        [&_ol]:list-decimal [&_ol]:pl-5 [&_ol]:my-3
                        [&_li]:mb-1
                        [&_table]:w-full [&_table]:border-collapse [&_table]:my-4 [&_table]:text-sm
                        [&_th]:border [&_th]:border-slate-200 [&_th]:bg-slate-50 [&_th]:p-2 [&_th]:text-left [&_th]:font-bold
                        [&_td]:border [&_td]:border-slate-200 [&_td]:p-2
                        [&_hr]:my-8 [&_hr]:border-slate-200
                        [&_pre]:bg-slate-50 [&_pre]:border [&_pre]:border-slate-200 [&_pre]:rounded-lg [&_pre]:p-4 [&_pre]:overflow-x-auto [&_pre]:text-sm
                        [&_code]:bg-slate-100 [&_code]:rounded [&_code]:px-1 [&_code]:text-[0.9em]
                        [&_figcaption]:text-xs [&_figcaption]:text-slate-500 [&_figcaption]:text-center [&_figcaption]:mt-1">
                        <?php the_content(); ?>
                    </div>

                    <!-- 태그 -->
                    <?php $sw_tags = get_the_tags(); ?>
                    <?php if ( $sw_tags ) : ?>
                    <div class="flex flex-wrap gap-2 mt-4 pt-4 border-t border-slate-100">
                        <?php foreach ( $sw_tags as $sw_t ) : ?>
                        <a href="<?php echo esc_url( get_tag_link( $sw_t->term_id ) ); ?>"
                           class="text-xs px-3 py-1 rounded-full border border-slate-200 text-slate-500
                                  hover:border-blue-400 hover:text-blue-600 transition">
                            #<?php echo esc_html( $sw_t->name ); ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <!-- 기사 반응 버튼 -->
                    <?php
                    $sw_rx_types = sw_reaction_types();
                    $sw_rx_data  = get_post_meta( get_the_ID(), 'sw_reactions', true );
                    $sw_rx_data  = is_array( $sw_rx_data ) ? $sw_rx_data : [];
                    $sw_rx_mine  = sw_get_user_reactions( get_the_ID() );
                    $sw_rx_nonce = wp_create_nonce( 'sw_reaction_nonce' );
                    ?>
                    <div class="sw-reactions"
                         id="sw-reactions"
                         data-post-id="<?php echo get_the_ID(); ?>"
                         data-nonce="<?php echo esc_attr( $sw_rx_nonce ); ?>"
                         data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
                        <p class="sw-rx-label">이 기사에 반응을 남겨주세요</p>
                        <div class="sw-rx-btns">
                        <?php foreach ( $sw_rx_types as $rtype => $rinfo ) :
                            $rcount  = (int) ( $sw_rx_data[ $rtype ] ?? 0 );
                            $ractive = in_array( $rtype, $sw_rx_mine, true );
                        ?>
                        <button class="sw-rx-btn<?php echo $ractive ? ' is-reacted' : ''; ?>"
                                data-type="<?php echo esc_attr( $rtype ); ?>"
                                aria-label="<?php echo esc_attr( $rinfo['label'] ); ?>"
                                aria-pressed="<?php echo $ractive ? 'true' : 'false'; ?>">
                            <span class="sw-rx-emoji" aria-hidden="true"><?php echo $rinfo['icon']; ?></span>
                            <span class="sw-rx-name"><?php echo esc_html( $rinfo['label'] ); ?></span>
                            <span class="sw-rx-count" id="sw-rx-count-<?php echo esc_attr( $rtype ); ?>"><?php echo $rcount > 0 ? number_format( $rcount ) : ''; ?></span>
                        </button>
                        <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- 기자 프로필 서명 (복수 저자 지원) -->
                    <?php
                    $sw_bio_authors = sw_get_post_authors( get_the_ID(), 64, 'rounded-full border-2 border-slate-200 block' );
                    if ( $sw_bio_authors ) :
                        foreach ( $sw_bio_authors as $_ba ) :
                            if ( ! $_ba['name'] ) continue;
                    ?>
                    <div class="flex items-start gap-4 p-5 mt-8 mb-2 bg-slate-50 border border-slate-200 rounded-xl sw-author-bio">
                        <?php if ( $_ba['url'] ) : ?>
                        <a href="<?php echo esc_url( $_ba['url'] ); ?>" class="flex-shrink-0" aria-label="<?php echo esc_attr( $_ba['name'] ); ?> 기자 페이지">
                            <?php echo $_ba['avatar_html']; ?>
                        </a>
                        <?php else : ?>
                        <span class="flex-shrink-0"><?php echo $_ba['avatar_html']; ?></span>
                        <?php endif; ?>
                        <div class="flex-1 min-w-0">
                            <p class="text-[0.65rem] font-bold text-blue-600 uppercase tracking-wider mb-0.5">기자 프로필</p>
                            <?php if ( $_ba['url'] ) : ?>
                            <a href="<?php echo esc_url( $_ba['url'] ); ?>" class="font-bold text-slate-800 hover:text-blue-600 transition text-base block leading-tight"><?php echo esc_html( $_ba['name'] ); ?></a>
                            <?php else : ?>
                            <span class="font-bold text-slate-800 text-base block leading-tight"><?php echo esc_html( $_ba['name'] ); ?></span>
                            <?php endif; ?>
                            <?php if ( $_ba['description'] ) : ?>
                            <p class="text-sm text-slate-500 mt-1 leading-relaxed"><?php echo esc_html( $_ba['description'] ); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; endif; ?>

                    <!-- 이전 / 다음 -->
                    <?php
                    $sw_prev = get_previous_post();
                    $sw_next = get_next_post();
                    if ( $sw_prev || $sw_next ) :
                    ?>
                    <nav class="grid grid-cols-2 gap-3 mt-8 pt-6 border-t border-slate-200">
                        <?php if ( $sw_prev ) : ?>
                        <a href="<?php echo esc_url( get_permalink( $sw_prev ) ); ?>"
                           class="flex flex-col gap-1 p-4 border border-slate-200 rounded-xl
                                  hover:border-blue-400 hover:bg-blue-50 transition group">
                            <span class="text-[0.68rem] text-blue-600 font-bold tracking-wide">← 이전 기사</span>
                            <span class="text-sm font-semibold text-slate-700 line-clamp-2 group-hover:text-blue-700">
                                <?php echo esc_html( get_the_title( $sw_prev ) ); ?>
                            </span>
                        </a>
                        <?php else : ?><span></span><?php endif; ?>
                        <?php if ( $sw_next ) : ?>
                        <a href="<?php echo esc_url( get_permalink( $sw_next ) ); ?>"
                           class="flex flex-col gap-1 p-4 border border-slate-200 rounded-xl text-right
                                  hover:border-blue-400 hover:bg-blue-50 transition group">
                            <span class="text-[0.68rem] text-blue-600 font-bold tracking-wide">다음 기사 →</span>
                            <span class="text-sm font-semibold text-slate-700 line-clamp-2 group-hover:text-blue-700">
                                <?php echo esc_html( get_the_title( $sw_next ) ); ?>
                            </span>
                        </a>
                        <?php endif; ?>
                    </nav>
                    <?php endif; ?>

                    <!-- 댓글 -->
                    <?php if ( comments_open() || get_comments_number() ) : ?>
                    <div class="mt-10 pt-6 border-t border-slate-200">
                        <?php comments_template(); ?>
                    </div>
                    <?php endif; ?>

                </div><!-- /card body -->
            </article>
        </div>

        <!-- 사이드바 -->
        <aside class="<?php echo isset( $sw_sidebar_class ) ? $sw_sidebar_class : ''; ?>">
            <!-- 많이 본 뉴스 -->
            <div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm mb-6">
                <h3 class="font-bold text-slate-800 border-b border-slate-900 pb-2 mb-4 flex items-center gap-2">
                    많이 본 뉴스
                    <span class="ml-auto text-[10px] font-normal text-slate-400 tracking-wide">HOT</span>
                </h3>
                <?php
                $sw_hot_list = sw_hot_news_list(); // 조회 40% · 반응 50% · 공유 10%
                ?>
                <?php if ( $sw_hot_list ) : ?>
                <ol class="space-y-3 text-sm text-slate-600">
                    <?php foreach ( $sw_hot_list as $r => $item ) : ?>
                    <li class="flex items-start gap-2.5">
                        <span class="font-black text-base leading-none mt-0.5 w-4 flex-shrink-0 <?php echo $r===0?'text-blue-600':($r===1?'text-slate-500':'text-slate-400'); ?>"><?php echo $r+1; ?></span>
                        <div class="min-w-0">
                            <a href="<?php echo esc_url( $item['url'] ); ?>" class="font-medium text-slate-700 hover:text-blue-600 hover:underline line-clamp-2 leading-snug transition block"><?php echo esc_html( $item['title'] ); ?></a>
                            <span class="text-[11px] text-slate-400 mt-0.5 block">조회 <?php echo esc_html( $item['views'] ); ?>회</span>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ol>
                <?php else : ?><p class="text-sm text-slate-400 text-center py-4">아직 데이터가 없습니다.</p><?php endif; ?>
            </div>

            <!-- 인기 검색어 -->
            <?php echo sw_popular_keywords_widget_html( 'mb-6' ); ?>

            <!-- 카테고리 -->
            <div class="bg-white p-6 rounded-xl border border-slate-200 shadow-sm mb-6">
                <h3 class="font-bold text-slate-800 border-b border-slate-900 pb-2 mb-4">카테고리</h3>
                <?php $s_cats = get_categories( [ 'hide_empty' => true, 'orderby' => 'name' ] ); ?>
                <?php if ( $s_cats ) : ?>
                <ul class="space-y-1.5 text-sm">
                    <?php foreach ( $s_cats as $sc ) : ?>
                    <li class="flex items-center justify-between gap-2">
                        <a href="<?php echo esc_url( get_category_link( $sc->term_id ) ); ?>" class="text-slate-600 hover:text-blue-600 transition truncate"><?php echo esc_html( $sc->name ); ?></a>
                        <span class="text-xs text-slate-400"><?php echo (int) $sc->count; ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>

            <!-- 배너 -->
            <?php $sw_s_banner = get_theme_mod( 'sw_banner_side', '' ); ?>
            <?php if ( ! empty( $sw_s_banner ) ) : ?>
            <div class="overflow-hidden flex items-center justify-center"><?php echo $sw_s_banner; // phpcs:ignore ?></div>
            <?php else : ?>
            <div class="w-full h-[250px] bg-slate-100 border border-slate-200 flex items-center justify-center text-slate-400 text-sm rounded">우측 배너 (300×250)</div>
            <?php endif; ?>
        </aside>

    </div>
</main>

<script>
(function () {
    var progressBar = document.getElementById('sw-progress-bar');
    var stickyBar   = document.getElementById('sw-sticky-bar');
    var article     = document.getElementById('sw-article');
    var articleBody = document.getElementById('sw-article-body');
    var articleHdr  = document.getElementById('sw-article-hdr');
    var gnav        = document.querySelector('nav');

    if (!stickyBar || !article) return;

    function getAdminBarH() { var ab = document.getElementById('wpadminbar'); return ab ? ab.getBoundingClientRect().height : 0; }
    function getNavH()      { return gnav ? getAdminBarH() + gnav.offsetHeight : getAdminBarH(); }
    function positionStickyBar() {
        stickyBar.style.top = stickyBar.classList.contains('is-visible') ? getAdminBarH() + 'px' : getNavH() + 'px';
    }
    positionStickyBar();
    window.addEventListener('resize', positionStickyBar, { passive: true });

    function onScroll() {
        var scrollY = window.scrollY || document.documentElement.scrollTop;
        var winH    = window.innerHeight;
        if (progressBar && articleBody) {
            var bodyTop = articleBody.getBoundingClientRect().top + scrollY;
            var bodyEnd = bodyTop + articleBody.offsetHeight - winH;
            var pct = bodyEnd > bodyTop ? Math.min(100, Math.max(0, (scrollY - bodyTop) / (bodyEnd - bodyTop) * 100)) : 0;
            progressBar.style.width = pct + '%';
            progressBar.setAttribute('aria-valuenow', Math.round(pct));
        }
        if (articleHdr) {
            var show = articleHdr.getBoundingClientRect().bottom < getNavH();
            stickyBar.classList.toggle('is-visible', show);
            stickyBar.setAttribute('aria-hidden', show ? 'false' : 'true');
            if (gnav) gnav.classList.toggle('sw-gnav-hidden', show);
            positionStickyBar();
        }
    }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    var FS_KEY = 'sw_font_size';
    var FS_LEVELS = [{ size: '0.9375rem', lh: '1.75' }, { size: '1.0625rem', lh: '1.85' }, { size: '1.25rem', lh: '1.9' }];
    var fsIdx = 1;
    try { var sv = parseInt(localStorage.getItem(FS_KEY), 10); if (!isNaN(sv) && sv >= 0 && sv <= 2) fsIdx = sv; } catch(e) {}

    function applyFontSize(idx) {
        fsIdx = Math.max(0, Math.min(2, idx));
        if (articleBody) { articleBody.style.fontSize = FS_LEVELS[fsIdx].size; articleBody.style.lineHeight = FS_LEVELS[fsIdx].lh; }
        ['sw-fz-small','sw-fz-mid','sw-fz-large','sw-hdr-fz-small','sw-hdr-fz-mid','sw-hdr-fz-large'].forEach(function(id, i) {
            var btn = document.getElementById(id); if (btn) btn.classList.toggle('sw-fz-active', (i % 3) === fsIdx);
        });
        try { localStorage.setItem(FS_KEY, String(fsIdx)); } catch(e) {}
    }
    window.swFontSize = function(dir) { applyFontSize(dir === 0 ? 1 : fsIdx + dir); };
    applyFontSize(fsIdx);

    window.swShare = function(platform) {
        if (window.swTrackShare) window.swTrackShare(platform);
        var url = encodeURIComponent(location.href);
        var title = encodeURIComponent(document.title);
        if (platform === 'facebook') window.open('https://www.facebook.com/sharer/sharer.php?u=' + url, '_blank', 'width=620,height=440,noopener,noreferrer');
        else if (platform === 'twitter') window.open('https://twitter.com/intent/tweet?url=' + url + '&text=' + title, '_blank', 'width=620,height=440,noopener,noreferrer');
        else if (platform === 'kakao') {
            /* 카카오 SDK 헬퍼 (assets/js/kakao-share.js) — 키 미설정 시 URL 복사로 폴백 */
            if (window.swKakaoShare) window.swKakaoShare();
            else navigator.clipboard.writeText(location.href).then(function(){ alert('URL이 복사되었습니다.'); });
        }
    };
    window.swCopyUrl = function(btn) {
        var orig = btn ? btn.title : '';
        function done(){ if(btn){ btn.title='복사 완료!'; setTimeout(function(){ btn.title=orig; },1500); } alert('URL이 복사되었습니다.'); }
        if (navigator.clipboard) navigator.clipboard.writeText(location.href).then(done).catch(function(){ var ta=document.createElement('textarea'); ta.value=location.href; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); done(); });
        else { var ta=document.createElement('textarea'); ta.value=location.href; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); document.body.removeChild(ta); done(); }
    };

    /* ── 기사 반응 버튼 ── */
    (function () {
        var rxBar = document.getElementById('sw-reactions');
        if (!rxBar) return;

        var postId   = rxBar.dataset.postId;
        var nonce    = rxBar.dataset.nonce;
        var ajaxUrl  = rxBar.dataset.ajax;
        var LS_KEY   = 'sw_rx_' + postId;
        var loggedIn = <?php echo is_user_logged_in() ? 'true' : 'false'; ?>;

        if (!loggedIn) {
            try {
                var saved = localStorage.getItem(LS_KEY);
                if (saved) {
                    var b = rxBar.querySelector('[data-type="' + saved + '"]');
                    if (b) { b.classList.add('is-reacted'); b.setAttribute('aria-pressed', 'true'); }
                }
            } catch (e) {}
        }

        rxBar.addEventListener('click', function (e) {
            var btn = e.target.closest('.sw-rx-btn');
            if (!btn || btn.disabled) return;

            var type      = btn.dataset.type;
            var isReacted = btn.classList.contains('is-reacted');
            var prevBtn   = rxBar.querySelector('.sw-rx-btn.is-reacted');

            rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) {
                b.classList.remove('is-reacted'); b.setAttribute('aria-pressed', 'false');
            });
            if (!isReacted) { btn.classList.add('is-reacted'); btn.setAttribute('aria-pressed', 'true'); }

            var fd = new FormData();
            fd.append('action',  'sw_react');
            fd.append('nonce',   nonce);
            fd.append('post_id', postId);
            fd.append('type',    type);

            /* 응답 전에는 다시 누를 수 없게 해 중복 집계를 막는다 */
            rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) { b.disabled = true; });
            fetch(ajaxUrl, { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.success) return;
                    var d = res.data;
                    var cEl = document.getElementById('sw-rx-count-' + d.type);
                    if (cEl) cEl.textContent = d.count > 0 ? Number(d.count).toLocaleString() : '';
                    if (d.prev_type !== undefined) {
                        var pEl = document.getElementById('sw-rx-count-' + d.prev_type);
                        if (pEl) pEl.textContent = d.prev_count > 0 ? Number(d.prev_count).toLocaleString() : '';
                    }
                    rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) {
                        b.classList.remove('is-reacted'); b.setAttribute('aria-pressed', 'false');
                    });
                    if (d.active) {
                        var ab = rxBar.querySelector('[data-type="' + d.type + '"]');
                        if (ab) { ab.classList.add('is-reacted'); ab.setAttribute('aria-pressed', 'true'); }
                    }
                    if (!loggedIn) {
                        try {
                            if (d.active) { localStorage.setItem(LS_KEY, d.type); }
                            else          { localStorage.removeItem(LS_KEY); }
                        } catch (e) {}
                    }
                })
                .catch(function () {
                    rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) {
                        b.classList.remove('is-reacted'); b.setAttribute('aria-pressed', 'false');
                    });
                    if (prevBtn) { prevBtn.classList.add('is-reacted'); prevBtn.setAttribute('aria-pressed', 'true'); }
                })
                .finally(function () {
                    rxBar.querySelectorAll('.sw-rx-btn').forEach(function (b) { b.disabled = false; });
                });
        });
    })();
})();
</script>

<?php endif; /* have_posts */

get_footer();
