<?php
/**
 * Template: Single Sermon — Two-column layout
 */
if ( ! defined( 'ABSPATH' ) ) exit;
get_header();

while ( have_posts() ) : the_post();
    $sermon_id   = get_the_ID();
    $youtube_id  = ss_get_youtube_id( get_post_meta($sermon_id, '_ss_youtube_id', true) );
    $series_id   = (int) get_post_meta($sermon_id, '_ss_series_id', true);
    $scripture   = get_post_meta($sermon_id, '_ss_scripture_ref', true);
    $scrip_url   = get_post_meta($sermon_id, '_ss_scripture_url', true);
    $resources   = ss_get_sermon_resources($sermon_id);
    $date        = ss_format_sermon_date( get_post_meta($sermon_id, '_ss_sermon_date', true) );
    $speakers    = wp_get_post_terms($sermon_id, 'ss_speaker', ['fields' => 'names']);
    $topics      = wp_get_post_terms($sermon_id, 'ss_topic',   ['fields' => 'all']);
    $notes       = get_post_meta($sermon_id, '_ss_sermon_notes', true);
    $guide       = get_post_meta($sermon_id, '_ss_discussion_guide', true);
    $transcript  = get_post_meta($sermon_id, '_ss_transcript', true);

    // Campus: the same message at other campuses, and this campus's view of a
    // series that several campuses share. Nothing campus-related when campuses
    // are switched off in Settings.
    $campus         = ss_campuses_enabled() ? ss_sermon_campus($sermon_id) : null;
    $other_campuses = $campus ? ss_get_other_campus_versions($sermon_id) : [];
    // A sermon for all campuses takes the visitor's campus from ?campus=, which
    // links from that campus's series view carry, so its place in the series
    // and its previous / next stay on that campus.
    $view_campus    = $campus ?: ( $series_id ? ss_requested_campus($series_id) : null );
    if ( $view_campus && count( ss_series_campuses($series_id) ) > 1 ) ss_link_campus($view_campus);

    // Series data
    $series       = $series_id ? get_post($series_id) : null;
    $series_title = $series ? get_the_title($series) : '';
    $series_url   = $series_id ? ss_series_url($series_id, $view_campus) : '';
    $siblings     = $series_id ? ss_get_series_sermons($series_id, $view_campus ? $view_campus->term_id : 0) : [];
    $series_count = count($siblings);

    // Position, prev and next by place in this campus's list rather than raw
    // series order, which interleaves every campus's versions.
    $pos = 0; $prev = null; $next = null;
    foreach ( $siblings as $i => $sib ) {
        if ( (int) $sib->ID !== (int) $sermon_id ) continue;
        $pos  = $i + 1;
        $prev = $siblings[ $i - 1 ] ?? null;
        $next = $siblings[ $i + 1 ] ?? null;
        break;
    }
    ?>
    <main class="ss-sermon-page" id="ss-main">
        <div class="ss-sermon-wrap">

            <!-- Back link -->
            <a href="<?php echo $series_id ? esc_url($series_url) : esc_url(sermon_suite_archive_url()); ?>"
               class="ss-back-link">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M10 3L5 8l5 5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <?php echo $series_id ? 'Back to ' . esc_html($series_title) : 'All Messages'; ?>
            </a>

            <!-- Two-column layout -->
            <div class="ss-sermon-layout">

                <!-- ── MAIN COLUMN ── -->
                <div class="ss-sermon-main">

                    <!-- Title first, then the video (wayfinding: what am I watching?) -->
                    <?php if ($series) : ?>
                    <p class="ss-sermon-kicker">
                        <a href="<?php echo esc_url($series_url); ?>"><?php echo esc_html($series_title); ?></a><?php if ($pos) : ?> <span class="ss-byline-sep">·</span> Message <?php echo (int) $pos; ?> of <?php echo (int) $series_count; ?><?php endif; ?>
                    </p>
                    <?php endif; ?>
                    <!-- Title + byline -->
                    <h1 class="ss-sermon-title"><?php the_title(); ?></h1>
                    <div class="ss-sermon-byline">
                        <?php if (!empty($speakers)) : ?>
                            <span class="ss-byline-speaker"><?php echo esc_html(implode(', ', $speakers)); ?></span>
                        <?php endif; ?>
                        <?php if ($date) : ?>
                            <?php if (!empty($speakers)) echo '<span class="ss-byline-sep">·</span>'; ?>
                            <span class="ss-byline-date"><?php echo esc_html($date); ?></span>
                        <?php endif; ?>
                    </div>

                    <?php /* Each campus's version is its own sermon (its own notes and
                             description), so these are links, not tabs. */ ?>
                    <?php if ($campus && ($other_campuses || ss_site_has_campuses())) :
                        $versions = array_merge([[ 'campus' => $campus, 'post' => null ]], $other_campuses);
                        usort($versions, function ($a, $b) { return strcasecmp($a['campus']->name, $b['campus']->name); });
                    ?>
                    <nav class="ss-campus-switch" aria-label="This message by campus">
                        <span class="ss-campus-switch-label">Campus</span>
                        <?php foreach ($versions as $v) : ?>
                            <?php if ($v['post']) : ?>
                            <a href="<?php echo esc_url(get_permalink($v['post'])); ?>" class="ss-campus-pill"><?php echo esc_html($v['campus']->name); ?></a>
                            <?php else : ?>
                            <span class="ss-campus-pill is-current" aria-current="page"><?php echo esc_html($v['campus']->name); ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </nav>
                    <?php endif; ?>

                    <!-- Video -->
                    <?php if ($youtube_id) : ?>
                    <div class="ss-video-wrap">
                        <iframe src="https://www.youtube.com/embed/<?php echo esc_attr($youtube_id); ?>?rel=0"
                                title="<?php echo esc_attr( get_the_title($sermon_id) ); ?> — video"
                                frameborder="0"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                                allowfullscreen></iframe>
                    </div>
                    <?php endif; ?>

                    <!-- Spotify -->
                    <?php echo ss_spotify_embed_html( $sermon_id ); ?>

                    <!-- Description -->
                    <?php if (get_the_content()) : ?>
                    <h2 class="ss-section-label">About This Message</h2>
                    <div class="ss-sermon-desc">
                        <?php the_content(); ?>
                    </div>
                    <?php endif; ?>

                    <div class="ss-sermon-actions">
                        <button type="button" class="ss-share-btn"
                                data-title="<?php echo esc_attr( get_the_title() ); ?>"
                                data-url="<?php echo esc_url( get_permalink() ); ?>">
                            <?php echo ss_icon( 'share' ); ?> Share
                        </button>
                        <span class="ss-share-status" role="status" aria-live="polite"></span>
                    </div>

                    <!-- Sermon Notes toggle -->
                    <?php if ($notes) : ?>
                    <div class="ss-notes-block" id="sermon-notes">
                        <button class="ss-notes-toggle" aria-expanded="false">
                            <span class="ss-notes-toggle-label">
                                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><rect x="2" y="2" width="12" height="12" rx="2" stroke="currentColor" stroke-width="1.4"/><path d="M5 6h6M5 9h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                                Sermon Notes
                            </span>
                            <svg class="ss-notes-chevron" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <div class="ss-notes-body" hidden>
                            <?php echo ss_render_rich_text( $notes ); ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Discussion Guide -->
                    <?php if ($guide) : ?>
                    <div class="ss-notes-block" id="discussion-guide">
                        <button class="ss-notes-toggle" aria-expanded="false">
                            <span class="ss-notes-toggle-label">
                                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3 3h10a1 1 0 011 1v6a1 1 0 01-1 1H8l-3 3v-3H3a1 1 0 01-1-1V4a1 1 0 011-1z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round"/></svg>
                                Discussion Guide
                            </span>
                            <svg class="ss-notes-chevron" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <div class="ss-notes-body" hidden>
                            <?php echo ss_render_rich_text( $guide ); ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Transcript -->
                    <?php if ($transcript) : ?>
                    <div class="ss-notes-block" id="transcript">
                        <button class="ss-notes-toggle" aria-expanded="false">
                            <span class="ss-notes-toggle-label">
                                <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><rect x="2.5" y="2" width="11" height="12" rx="1.5" stroke="currentColor" stroke-width="1.4"/><path d="M5 5.5h6M5 8h6M5 10.5h4" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                                Transcript
                            </span>
                            <svg class="ss-notes-chevron" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <div class="ss-notes-body ss-transcript-body" hidden>
                            <?php echo ss_render_rich_text( $transcript ); ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Prev / Next in series -->
                    <?php if ($prev || $next) : ?>
                    <nav class="ss-series-nav" aria-label="Series navigation">
                        <?php if ($prev) : ?>
                        <a href="<?php echo esc_url(get_permalink($prev->ID)); ?>" class="ss-nav-card ss-nav-prev">
                            <span class="ss-nav-label">
                                <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M9 2.5L4.5 7 9 11.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                Previous
                            </span>
                            <span class="ss-nav-title"><?php echo esc_html(get_the_title($prev->ID)); ?></span>
                        </a>
                        <?php else : ?>
                        <div></div>
                        <?php endif; ?>
                        <?php if ($next) : ?>
                        <a href="<?php echo esc_url(get_permalink($next->ID)); ?>" class="ss-nav-card ss-nav-next">
                            <span class="ss-nav-label">
                                Next
                                <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M5 2.5L9.5 7 5 11.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                            <span class="ss-nav-title"><?php echo esc_html(get_the_title($next->ID)); ?></span>
                        </a>
                        <?php endif; ?>
                    </nav>
                    <?php endif; ?>


                </div><!-- .ss-sermon-main -->

                <!-- ── SIDEBAR ── -->
                <div class="ss-sermon-sidebar">

                    <!-- Messages in this series -->
                    <?php if ($series && $siblings) : ?>
                    <nav class="ss-sidebar-card ss-series-card" aria-labelledby="ss-series-list-head">
                        <div class="ss-sidebar-card-head" id="ss-series-list-head">
                            Messages in This Series
                            <?php if ($pos) : ?><span class="ss-series-pos"><?php echo (int) $pos; ?>/<?php echo count($siblings); ?></span><?php endif; ?>
                        </div>
                        <ol class="ss-series-list">
                            <?php foreach ($siblings as $i => $sib) :
                                $is_current = (int) $sib->ID === (int) $sermon_id;
                                $sib_speakers = wp_get_post_terms($sib->ID, 'ss_speaker', ['fields' => 'names']);
                            ?>
                            <li>
                                <a href="<?php echo esc_url(get_permalink($sib->ID)); ?>"
                                   class="ss-series-item<?php echo $is_current ? ' is-current' : ''; ?>"
                                   <?php if ($is_current) echo 'aria-current="page"'; ?>>
                                    <span class="ss-series-num" aria-hidden="true"><?php echo $is_current ? ss_icon( 'play', 10 ) : (int) ($i + 1); ?></span>
                                    <span class="ss-series-item-text">
                                        <span class="ss-series-item-title"><?php echo esc_html(get_the_title($sib->ID)); ?></span>
                                        <?php if (!empty($sib_speakers) && !is_wp_error($sib_speakers)) : ?>
                                        <span class="ss-series-item-meta"><?php echo esc_html(implode(', ', $sib_speakers)); ?></span>
                                        <?php endif; ?>
                                    </span>
                                </a>
                            </li>
                            <?php endforeach; ?>
                        </ol>
                        <a href="<?php echo esc_url($series_url); ?>" class="ss-view-series-link">View full series</a>
                    </nav>
                    <?php endif; ?>


                    <!-- Scripture -->
                    <?php if ($scripture) : ?>
                    <div class="ss-sidebar-card">
                        <div class="ss-sidebar-card-head">
                            <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><rect x="2" y="1" width="10" height="12" rx="1.5" stroke="currentColor" stroke-width="1.3"/><path d="M5 4.5h4M5 7h4M5 9.5h2" stroke="currentColor" stroke-width="1.3" stroke-linecap="round"/></svg>
                            Scripture
                        </div>
                        <div class="ss-sidebar-card-body">
                            <?php if ($scrip_url) : ?>
                            <a href="<?php echo esc_url($scrip_url); ?>" target="_blank" rel="noopener" class="ss-scripture-link">
                                <?php echo esc_html($scripture); ?>
                                <svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true"><path d="M2 10L10 2M10 2H5M10 2v5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </a>
                            <?php else : ?>
                            <span class="ss-scripture-plain"><?php echo esc_html($scripture); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Resources -->
                    <?php if (!empty($resources)) : ?>
                    <div class="ss-sidebar-card" id="resources">
                        <div class="ss-sidebar-card-head">
                            <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M7 1v8M4 6l3 3 3-3" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/><path d="M2 11h10" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/></svg>
                            Resources
                        </div>
                        <div class="ss-sidebar-card-body ss-sidebar-card-body--flush">
                            <?php foreach ($resources as $r) :
                                $icons = ['pdf'=>'M3 2h6l3 3v9H3V2z M9 2v3h3', 'devotional'=>'M7 1v8M4 6l3 3 3-3M2 11h10', 'notes'=>'M2 2h10v10H2z M5 5h4M5 8h2', 'link'=>'M5.5 8.5L8.5 5.5M7 4l1.5-1.5a2.1 2.1 0 013 3L10 7M7 10l-1.5 1.5a2.1 2.1 0 01-3-3L4 7'];
                                $path  = $icons[$r['type']] ?? $icons['link'];
                            ?>
                            <a href="<?php echo esc_url($r['url']); ?>" target="_blank" rel="noopener" class="ss-resource-row">
                                <span class="ss-resource-icon">
                                    <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="<?php echo esc_attr($path); ?>" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span class="ss-resource-info">
                                    <span class="ss-resource-name"><?php echo esc_html($r['label']); ?></span>
                                    <span class="ss-resource-type"><?php echo esc_html(ucfirst($r['type'])); ?></span>
                                </span>
                                <svg class="ss-resource-arrow" width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M5 2.5L9.5 7 5 11.5" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Topics -->
                    <?php if (!empty($topics)) : ?>
                    <div class="ss-sidebar-card">
                        <div class="ss-sidebar-card-head">
                            <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M2 7a5 5 0 1010 0A5 5 0 002 7zM7 4v3l2 2" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            Topics
                        </div>
                        <div class="ss-sidebar-card-body">
                            <div class="ss-topic-chips">
                                <?php foreach ($topics as $t) : ?>
                                <a href="<?php echo esc_url(get_term_link($t)); ?>" class="ss-topic-chip">
                                    <?php echo esc_html($t->name); ?>
                                </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                </div><!-- .ss-sermon-sidebar -->

            </div><!-- .ss-sermon-layout -->

            <!-- Related sermons: full width below both columns, so on phones the
                 series list and resources come before them, not after. -->
            <?php
            $related = ss_sc_related_sermons(['id' => $sermon_id, 'count' => 4]);
            if ($related) echo $related;
            ?>
        </div><!-- .ss-sermon-wrap -->
    </main>
    <?php
    ss_link_campus(null);
endwhile;

get_footer();
