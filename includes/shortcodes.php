<?php
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'ss_sermon_archive', 'ss_sc_sermon_archive' );

/**
 * [ss_campus_switch] — the All / campus row for the sermons page, placed by
 * hand (the hero and archive show it on their own otherwise). Picking a
 * campus reloads the page with ?campus=, which the hero and archive follow.
 */
add_shortcode( 'ss_campus_switch', function () { return ss_campus_switch( true ); } );

/**
 * [ss_sermon_archive] — Series archive with optional topic filter.
 *
 * Atts:
 *   layout         = grid | list      (grid = card grid; list = full-width series blocks with sermon rows)
 *   columns        = 3                (grid mode only)
 *   show_filter    = true | false
 *   featured_first = true | false
 *   count          = -1               (max series to show)
 *   sermons_per_series = 5            (list mode: sermon rows shown per series before "View all" link)
 *   campus_switch  = true | false     (All / campus row, with two or more campuses; ?campus= filters either way)
 */
function ss_sc_sermon_archive( $atts ) {
    $atts = shortcode_atts([
        'layout'             => 'grid',
        'columns'            => 3,
        'show_filter'        => 'true',
        'featured_first'     => 'true',
        'count'              => -1,
        'sermons_per_series' => 5,
        'category'           => '',   // ss_series_category slug — filter to one category
        'campus'             => '',   // ss_campus slug
        'campus_switch'      => 'true',
    ], $atts);

    // The visitor's campus (?campus=): only series that campus preached in,
    // counted and listed as that campus heard them.
    $view_campus = ss_visitor_campus();

    $topics        = get_terms(['taxonomy'=>'ss_topic','hide_empty'=>true,'orderby'=>'name']);
    $current_topic = isset($_GET['topic']) ? sanitize_text_field($_GET['topic']) : '';

    // Build series query
    $query_args = [
        'posts_per_page' => (int)$atts['count'],
        'post_status'    => 'publish',
    ];
    $tax_query = [];
    if ( $current_topic ) {
        $tax_query[] = [
            'taxonomy' => 'ss_topic',
            'field'    => 'slug',
            'terms'    => $current_topic,
        ];
    }
    if ( !empty($atts['category']) ) {
        $tax_query[] = [
            'taxonomy' => 'ss_series_category',
            'field'    => 'slug',
            'terms'    => sanitize_text_field($atts['category']),
        ];
    }
    if ( !empty($atts['campus']) ) {
        $tax_query[] = [
            'taxonomy' => 'ss_campus',
            'field'    => 'slug',
            'terms'    => sanitize_text_field($atts['campus']),
        ];
    }
    if ( $tax_query ) {
        $query_args['tax_query'] = array_merge(['relation'=>'AND'], $tax_query);
    }
    $series_list = ss_get_all_series($query_args);

    $series_sermons = [];
    foreach ( $series_list as $s ) {
        $series_sermons[ $s->ID ] = $view_campus ? ss_series_sermons_at( $s->ID, $view_campus ) : ss_get_series_sermons( $s->ID );
    }
    if ( $view_campus ) {
        $series_list = array_values( array_filter( $series_list, function ( $s ) use ( $series_sermons ) {
            return ! empty( $series_sermons[ $s->ID ] );
        } ) );
    }
    // Series links keep the campus, so the series page and its way back follow it.
    $series_link = function ( $series_id ) use ( $view_campus ) {
        $url = get_permalink( $series_id );
        return $view_campus ? add_query_arg( 'campus', $view_campus->slug, $url ) : $url;
    };
    ss_link_campus( $view_campus );

    // Featured first
    if ( $atts['featured_first'] !== 'false' ) {
        usort($series_list, function($a, $b) {
            $af = get_post_meta($a->ID, '_ss_series_featured', true) ? 1 : 0;
            $bf = get_post_meta($b->ID, '_ss_series_featured', true) ? 1 : 0;
            return $bf - $af;
        });
    }

    $cols    = max(1, min(4, (int)$atts['columns']));
    $layout  = in_array($atts['layout'], ['grid','list']) ? $atts['layout'] : 'grid';
    $sps     = max(1, (int)$atts['sermons_per_series']);

    ob_start();
    ?>
    <div class="gcc-archive-wrap gcc-archive-<?php echo $layout; ?>">

        <?php if ( $atts['campus_switch'] !== 'false' ) echo ss_campus_switch(); ?>

        <?php if ( $atts['show_filter'] !== 'false' && !empty($topics) ) : ?>
        <div class="gcc-filter-bar">
            <div class="gcc-filter-label">Filter by Topic:</div>
            <div class="gcc-filter-tags">
                <a href="<?php echo esc_url(remove_query_arg('topic')); ?>"
                   class="gcc-tag <?php echo !$current_topic ? 'active' : ''; ?>">All</a>
                <?php foreach ($topics as $t) : ?>
                <a href="<?php echo esc_url(add_query_arg('topic', $t->slug)); ?>"
                   class="gcc-tag <?php echo $current_topic === $t->slug ? 'active' : ''; ?>">
                    <?php echo esc_html($t->name); ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if ( empty($series_list) ) : ?>
        <p class="gcc-no-results">No series found<?php echo $current_topic ? ' for this topic' : ''; ?><?php echo $view_campus ? ' at ' . esc_html( $view_campus->name ) : ''; ?>.</p>

        <?php elseif ( $layout === 'grid' ) : ?>
        <!-- ── GRID LAYOUT ── -->
        <div class="gcc-series-grid gcc-cols-<?php echo $cols; ?>">
            <?php foreach ($series_list as $series) :
                $img      = ss_get_series_image($series->ID, 'sm') ?: ss_get_series_image($series->ID, 'lg');
                $start    = get_post_meta($series->ID, '_ss_series_start_date', true);
                $end      = get_post_meta($series->ID, '_ss_series_end_date',   true);
                $count    = count($series_sermons[ $series->ID ]);
                $featured = get_post_meta($series->ID, '_ss_series_featured',   true);
                $desc     = get_the_excerpt($series) ?: wp_trim_words(strip_tags($series->post_content), 18);
            ?>
            <a href="<?php echo esc_url($series_link($series->ID)); ?>"
               class="gcc-series-card <?php echo $featured ? 'gcc-series-card--featured' : ''; ?>">
                <div class="gcc-series-card-img">
                    <?php if ($img) : ?>
                    <img src="<?php echo esc_url($img); ?>"
                         alt="<?php echo esc_attr(get_the_title($series)); ?>"
                         loading="lazy" />
                    <?php else : ?>
                    <div class="gcc-series-card-placeholder"></div>
                    <?php endif; ?>
                    <?php if ($featured) : ?>
                    <span class="gcc-series-card-badge">Featured</span>
                    <?php endif; ?>
                </div>
                <div class="gcc-series-card-body">
                    <h3 class="gcc-series-card-title"><?php echo esc_html(get_the_title($series)); ?></h3>
                    <?php if ($start) : ?>
                    <span class="gcc-series-card-date">
                        <?php echo ss_format_sermon_date($start);
                        if ($end) echo ' – ' . ss_format_sermon_date($end); ?>
                    </span>
                    <?php endif; ?>
                    <?php if ($desc) : ?>
                    <p class="gcc-series-card-desc"><?php echo esc_html($desc); ?></p>
                    <?php endif; ?>
                    <span class="gcc-series-card-count"><?php echo $count; ?> message<?php echo $count !== 1 ? 's' : ''; ?></span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <?php else : ?>
        <!-- ── LIST LAYOUT ── -->
        <div class="gcc-series-list-archive">
            <?php foreach ($series_list as $series) :
                $img      = ss_get_series_image($series->ID, 'lg') ?: ss_get_series_image($series->ID, 'sm');
                $start    = get_post_meta($series->ID, '_ss_series_start_date', true);
                $end      = get_post_meta($series->ID, '_ss_series_end_date',   true);
                $sermons  = $series_sermons[ $series->ID ];
                $total    = count($sermons);
                $featured = get_post_meta($series->ID, '_ss_series_featured', true);
                $desc     = get_the_excerpt($series) ?: wp_trim_words(strip_tags($series->post_content), 30);
                $shown    = array_slice($sermons, 0, $sps);
            ?>
            <div class="gcc-series-block-list <?php echo $featured ? 'gcc-series-block-list--featured' : ''; ?>">

                <!-- Series header row -->
                <div class="gcc-series-block-header">
                    <?php if ($img) : ?>
                    <a href="<?php echo esc_url($series_link($series->ID)); ?>" class="gcc-series-block-img-wrap">
                        <img src="<?php echo esc_url($img); ?>"
                             alt="<?php echo esc_attr(get_the_title($series)); ?>"
                             loading="lazy" class="gcc-series-block-img" />
                    </a>
                    <?php endif; ?>
                    <div class="gcc-series-block-meta">
                        <?php if ($featured) : ?>
                        <span class="gcc-series-inline-badge">Featured</span>
                        <?php endif; ?>
                        <h2 class="gcc-series-block-title">
                            <a href="<?php echo esc_url($series_link($series->ID)); ?>">
                                <?php echo esc_html(get_the_title($series)); ?>
                            </a>
                        </h2>
                        <div class="gcc-series-block-dates">
                            <?php if ($start) echo ss_format_sermon_date($start) . ($end ? ' – ' . ss_format_sermon_date($end) : ''); ?>
                            <span class="gcc-series-block-count"><?php echo $total; ?> message<?php echo $total !== 1 ? 's' : ''; ?></span>
                        </div>
                        <?php if ($desc) : ?>
                        <p class="gcc-series-block-desc"><?php echo esc_html($desc); ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Sermon rows -->
                <?php if (!empty($shown)) : ?>
                <div class="gcc-series-sermon-rows">
                    <?php foreach ($shown as $sermon) :
                        $yt_id    = ss_get_youtube_id(get_post_meta($sermon->ID, '_ss_youtube_id', true));
                        $thumb    = $yt_id ? ss_youtube_thumb($yt_id, 'mqdefault') : ss_spotify_thumb($sermon->ID);
                        $s_date   = ss_format_sermon_date(get_post_meta($sermon->ID, '_ss_sermon_date', true));
                        $speakers = implode(', ', wp_get_post_terms($sermon->ID, 'ss_speaker', ['fields'=>'names']));
                        $scr      = get_post_meta($sermon->ID, '_ss_scripture_ref', true);
                        $scr_url  = get_post_meta($sermon->ID, '_ss_scripture_url', true);
                    ?>
                    <a href="<?php echo esc_url(get_permalink($sermon->ID)); ?>" class="gcc-sermon-row-item">
                        <?php if ($thumb) : ?>
                        <div class="gcc-sermon-row-thumb">
                            <img src="<?php echo esc_url($thumb); ?>" alt="" loading="lazy" />
                            <span class="gcc-sermon-row-play"><?php echo ss_icon( 'play', 18 ); ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="gcc-sermon-row-info">
                            <span class="gcc-sermon-row-title"><?php echo esc_html(get_the_title($sermon)); ?></span>
                            <span class="gcc-sermon-row-meta">
                                <?php if ($speakers) echo esc_html($speakers) . ' · '; ?>
                                <?php if ($s_date)   echo esc_html($s_date); ?>
                                <?php if ($scr)      echo ' · ' . ss_icon( 'book', 12 ) . ' ' . esc_html($scr); ?>
                            </span>
                        </div>
                        <span class="gcc-sermon-row-arrow"><?php echo ss_icon( 'arrow-right' ); ?></span>
                    </a>
                    <?php endforeach; ?>

                    <?php if ($total > $sps) : ?>
                    <a href="<?php echo esc_url($series_link($series->ID)); ?>" class="gcc-series-view-all">
                        View all <?php echo $total; ?> messages in this series <?php echo ss_icon( 'arrow-right', 12 ); ?>
                    </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

            </div><!-- .gcc-series-block-list -->
            <?php endforeach; ?>
        </div><!-- .gcc-series-list-archive -->
        <?php endif; ?>

    </div>
    <?php
    ss_link_campus( null );
    return ob_get_clean();
}

/**
 * [ss_series_grid] — Grid of series cards only.
 *
 * Attributes:
 *   count     = -1
 *   featured  = false
 *   columns   = 3
 */
add_shortcode( 'ss_series_grid', 'ss_sc_series_grid' );
function ss_sc_series_grid( $atts ) {
    $atts = shortcode_atts([
        'count'    => -1,
        'featured' => 'false',
        'columns'  => 3,
        'category' => '',
        'campus'   => '',
    ], $atts);

    $query_args = [
        'posts_per_page' => (int)$atts['count'],
    ];
    $grid_tax = [];
    if ( !empty($atts['category']) ) {
        $grid_tax[] = [ 'taxonomy' => 'ss_series_category', 'field' => 'slug', 'terms' => sanitize_text_field($atts['category']) ];
    }
    if ( !empty($atts['campus']) ) {
        $grid_tax[] = [ 'taxonomy' => 'ss_campus', 'field' => 'slug', 'terms' => sanitize_text_field($atts['campus']) ];
    }
    if ( $grid_tax ) {
        $query_args['tax_query'] = array_merge(['relation'=>'AND'], $grid_tax);
    }
    if ( $atts['featured'] === 'true' ) {
        $query_args['meta_query'] = [[
            'key'   => '_ss_series_featured',
            'value' => '1',
        ]];
    }
    $series_list = ss_get_all_series($query_args);

    ob_start();
    echo '<div class="gcc-series-grid gcc-cols-' . (int)$atts['columns'] . '">';
    foreach ($series_list as $series) {
        $img   = ss_get_series_image($series->ID, 'sm');
        $start = get_post_meta($series->ID, '_ss_series_start_date', true);
        $count = count(ss_get_series_sermons($series->ID));
        ?>
        <a href="<?php echo get_permalink($series->ID); ?>" class="gcc-series-card">
            <?php if ($img) : ?>
                <div class="gcc-series-card-img">
                    <img src="<?php echo esc_url($img); ?>"
                         alt="<?php echo esc_attr(get_the_title($series)); ?>"
                         loading="lazy" />
                </div>
            <?php endif; ?>
            <div class="gcc-series-card-body">
                <h3 class="gcc-series-card-title"><?php echo get_the_title($series); ?></h3>
                <?php if ($start) : ?>
                    <span class="gcc-series-card-date"><?php echo ss_format_sermon_date($start); ?></span>
                <?php endif; ?>
                <span class="gcc-series-card-count"><?php echo $count; ?> messages</span>
            </div>
        </a>
        <?php
    }
    echo '</div>';
    return ob_get_clean();
}

/**
 * [ss_sermon_player id="123"] — Embed a single sermon player.
 */
add_shortcode( 'ss_sermon_player', 'ss_sc_sermon_player' );
function ss_sc_sermon_player( $atts ) {
    $atts = shortcode_atts(['id' => 0], $atts);
    $id   = (int)$atts['id'];
    if ( !$id ) $id = get_the_ID();
    // A player placed on another page shouldn't show a sermon visitors can't open.
    if ( ( 'publish' !== get_post_status($id) && ! current_user_can('read_post', $id) ) || post_password_required($id) ) return '';

    $youtube_id  = ss_get_youtube_id(get_post_meta($id, '_ss_youtube_id', true));
    $scripture   = get_post_meta($id, '_ss_scripture_ref', true);
    $scrip_url   = get_post_meta($id, '_ss_scripture_url', true);
    $resources   = ss_get_sermon_resources($id);

    ob_start();
    ?>
    <div class="gcc-sermon-player">
        <?php if ($youtube_id) : ?>
        <div class="gcc-video-wrap">
            <iframe src="https://www.youtube.com/embed/<?php echo esc_attr($youtube_id); ?>?rel=0"
                    title="<?php echo esc_attr( get_the_title($id) ); ?> — video"
                    frameborder="0"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                    allowfullscreen loading="lazy"></iframe>
        </div>
        <?php endif; ?>

        <?php echo ss_spotify_embed_html( $id, 'gcc-spotify-wrap' ); ?>

        <?php if ($scripture) : ?>
        <div class="gcc-sermon-scripture">
            <?php if ($scrip_url) : ?>
                <a href="<?php echo esc_url($scrip_url); ?>" target="_blank" rel="noopener" class="gcc-scripture-link">
                    <?php echo ss_icon( 'book' ); ?> <?php echo esc_html($scripture); ?>
                </a>
            <?php else : ?>
                <span class="gcc-scripture-text"><?php echo ss_icon( 'book' ); ?> <?php echo esc_html($scripture); ?></span>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($resources)) : ?>
        <div class="gcc-sermon-resources">
            <h4 class="gcc-resources-heading">Resources</h4>
            <div class="gcc-resources-list">
                <?php foreach ($resources as $r) : ?>
                <a href="<?php echo esc_url($r['url']); ?>" class="gcc-resource-item gcc-resource-<?php echo esc_attr($r['type']); ?>"
                   target="_blank" rel="noopener">
                    <?php echo ss_resource_icon($r['type']); ?>
                    <?php echo esc_html($r['label']); ?>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

// ── [ss_message_list] ─────────────────────────────────────────────────────────
/**
 * Flat list of individual messages — no series grouping.
 * Perfect for churches that don't use series.
 *
 * Atts:
 *   per_page    = 12
 *   layout      = list | grid
 *   columns     = 3          (grid only)
 *   show_filter = true        topic filter bar
 *   speaker     =             filter by speaker slug
 *   series_id   = 0           filter to one series (0 = all)
 *   campus      =             filter by campus slug
 *   topic       =             filter by topic slug
 *   orderby     = date | title
 *   order       = DESC | ASC
 *   show_paging = true
 */
add_shortcode( 'ss_message_list', 'ss_sc_message_list' );
function ss_sc_message_list( $atts ) {
    $atts = shortcode_atts([
        'per_page'    => 12,
        'layout'      => 'list',
        'columns'     => 3,
        'show_filter' => 'true',
        'speaker'     => '',
        'series_id'   => 0,
        'campus'      => '',
        'topic'       => '',
        'orderby'     => 'date',
        'order'       => 'DESC',
        'show_paging' => 'true',
    ], $atts);

    $paged    = max(1, get_query_var('paged') ?: (get_query_var('page') ?: 1));
    $per_page = (int)$atts['per_page'];
    $layout   = in_array($atts['layout'], ['list','grid']) ? $atts['layout'] : 'list';
    $cols     = max(1, min(4, (int)$atts['columns']));

    // Current filter from URL (allows topic filter bar to work)
    $current_topic   = !empty($atts['topic'])   ? $atts['topic']   : (isset($_GET['topic'])   ? sanitize_text_field($_GET['topic'])   : '');
    $current_speaker = !empty($atts['speaker']) ? $atts['speaker'] : (isset($_GET['speaker']) ? sanitize_text_field($_GET['speaker']) : '');
    // A campus= attribute is the site's own setup and always applies; the visitor-
    // facing ?campus= filter only while campuses are switched on.
    $current_campus  = !empty($atts['campus'])  ? $atts['campus']  : (isset($_GET['campus']) && ss_campuses_enabled() ? sanitize_text_field($_GET['campus']) : '');

    $args = [
        'post_type'      => 'ss_sermon',
        'post_status'    => 'publish',
        'posts_per_page' => $per_page,
        'paged'          => $paged,
    ];

    // Ordering
    if ( $atts['orderby'] === 'title' ) {
        $args['orderby'] = 'title';
        $args['order']   = strtoupper($atts['order']);
    } else {
        $args['meta_key'] = '_ss_sermon_date';
        $args['orderby']  = 'meta_value';
        $args['order']    = strtoupper($atts['order']);
    }

    // Series filter
    if ( (int)$atts['series_id'] > 0 ) {
        $args['meta_query'] = [[
            'key'   => '_ss_series_id',
            'value' => (int)$atts['series_id'],
        ]];
    }

    // Taxonomy filters
    $tax_query = [];
    if ( $current_topic ) {
        $tax_query[] = [ 'taxonomy' => 'ss_topic',   'field' => 'slug', 'terms' => $current_topic ];
    }
    if ( $current_speaker ) {
        $tax_query[] = [ 'taxonomy' => 'ss_speaker', 'field' => 'slug', 'terms' => $current_speaker ];
    }
    if ( $current_campus ) {
        $tax_query[] = [ 'taxonomy' => 'ss_campus',  'field' => 'slug', 'terms' => $current_campus ];
    }
    if ( $tax_query ) {
        $args['tax_query'] = array_merge(['relation'=>'AND'], $tax_query);
    }

    $query = new WP_Query($args);

    // Filter bar data
    $topics   = get_terms(['taxonomy'=>'ss_topic',   'hide_empty'=>true, 'orderby'=>'name']);
    $speakers = get_terms(['taxonomy'=>'ss_speaker', 'hide_empty'=>true, 'orderby'=>'name']);
    $campuses = ss_campuses_enabled() ? get_terms(['taxonomy'=>'ss_campus',  'hide_empty'=>true, 'orderby'=>'name']) : [];
    if ( is_wp_error($campuses) || count($campuses) < 2 ) $campuses = []; // nothing to choose between

    ob_start();
    ?>
    <div class="ss-message-list-wrap">

        <?php if ( $atts['show_filter'] !== 'false' && (!empty($topics) || !empty($campuses) || !empty($speakers)) ) : ?>
        <div class="ss-message-filters">

            <?php if ( !empty($campuses) ) : ?>
            <div class="ss-filter-group">
                <span class="ss-filter-group-label">Campus:</span>
                <a href="<?php echo esc_url(remove_query_arg('campus')); ?>"
                   class="gcc-tag <?php echo !$current_campus ? 'active' : ''; ?>">All</a>
                <?php foreach ($campuses as $c) : ?>
                <a href="<?php echo esc_url(add_query_arg('campus', $c->slug)); ?>"
                   class="gcc-tag <?php echo $current_campus === $c->slug ? 'active' : ''; ?>">
                    <?php echo esc_html($c->name); ?>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ( !empty($speakers) ) : ?>
            <div class="ss-filter-group">
                <span class="ss-filter-group-label">Speaker:</span>
                <a href="<?php echo esc_url(remove_query_arg('speaker')); ?>"
                   class="gcc-tag <?php echo !$current_speaker ? 'active' : ''; ?>">All</a>
                <?php foreach ($speakers as $sp) : ?>
                <a href="<?php echo esc_url(add_query_arg('speaker', $sp->slug)); ?>"
                   class="gcc-tag <?php echo $current_speaker === $sp->slug ? 'active' : ''; ?>">
                    <?php echo esc_html($sp->name); ?>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if ( !empty($topics) ) : ?>
            <div class="ss-filter-group">
                <span class="ss-filter-group-label">Topic:</span>
                <a href="<?php echo esc_url(remove_query_arg('topic')); ?>"
                   class="gcc-tag <?php echo !$current_topic ? 'active' : ''; ?>">All</a>
                <?php foreach ($topics as $t) : ?>
                <a href="<?php echo esc_url(add_query_arg('topic', $t->slug)); ?>"
                   class="gcc-tag <?php echo $current_topic === $t->slug ? 'active' : ''; ?>">
                    <?php echo esc_html($t->name); ?>
                </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

        </div><!-- .ss-message-filters -->
        <?php endif; ?>

        <?php if ( ! $query->have_posts() ) : ?>
        <p class="gcc-no-results">No messages found.</p>
        <?php elseif ( $layout === 'grid' ) : ?>

        <div class="gcc-series-grid gcc-cols-<?php echo $cols; ?>">
            <?php while ($query->have_posts()) : $query->the_post();
                ss_render_sermon_card(get_the_ID(), 'grid');
            endwhile; wp_reset_postdata(); ?>
        </div>

        <?php else : ?>

        <div class="gcc-sermon-list">
            <?php while ($query->have_posts()) : $query->the_post();
                ss_render_sermon_card(get_the_ID(), 'list');
            endwhile; wp_reset_postdata(); ?>
        </div>

        <?php endif; ?>

        <?php if ( $atts['show_paging'] !== 'false' && $query->max_num_pages > 1 ) :
            $big = 999999;
            echo '<div class="ss-pagination">';
            echo paginate_links([
                'base'      => str_replace($big, '%#%', esc_url(get_pagenum_link($big))),
                'format'    => '?paged=%#%',
                'current'   => $paged,
                'total'     => $query->max_num_pages,
                'prev_text' => ss_icon( 'arrow-left' ) . ' Previous',
                'next_text' => 'Next ' . ss_icon( 'arrow-right' ),
            ]);
            echo '</div>';
        endif; ?>

    </div><!-- .ss-message-list-wrap -->
    <?php
    return ob_get_clean();
}

// ── [ss_topics] — Browse-by-topic directory ──────────────────────────────────
/**
 * A grid of all topics. Clicking one goes to that topic's landing page
 * (all sermons on that topic, across every series).
 *
 * Atts:
 *   columns   = 4         grid columns
 *   min_count = 1         only show topics with at least this many sermons
 *   show_count= true      show the sermon count on each topic
 *   orderby   = count     count | name
 */
add_shortcode( 'ss_topics', 'ss_sc_topics' );
function ss_sc_topics( $atts ) {
    $atts = shortcode_atts([
        'columns'    => 4,
        'min_count'  => 1,
        'show_count' => 'true',
        'orderby'    => 'count',
    ], $atts);

    $orderby = $atts['orderby'] === 'name' ? 'name' : 'count';
    $terms = get_terms([
        'taxonomy'   => 'ss_topic',
        'hide_empty' => true,
        'orderby'    => $orderby,
        'order'      => $orderby === 'count' ? 'DESC' : 'ASC',
    ]);

    if ( is_wp_error($terms) || empty($terms) ) {
        return '<p class="gcc-no-results">No topics yet.</p>';
    }

    $min  = max(1, (int)$atts['min_count']);
    $cols = max(1, min(6, (int)$atts['columns']));
    $show_count = $atts['show_count'] !== 'false';

    ob_start();
    ?>
    <div class="ss-topics-directory ss-topics-cols-<?php echo $cols; ?>">
        <?php foreach ($terms as $t) :
            if ( $t->count < $min ) continue;
        ?>
        <a href="<?php echo esc_url(get_term_link($t)); ?>" class="ss-topic-tile">
            <span class="ss-topic-tile-name"><?php echo esc_html($t->name); ?></span>
            <?php if ($show_count) : ?>
            <span class="ss-topic-tile-count"><?php echo (int)$t->count; ?></span>
            <?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
}

// ── Shared card renderer ───────────────────────────────────────────────────────

function ss_render_sermon_card( $sermon_id, $style = 'list' ) {
    $youtube_id  = ss_get_youtube_id(get_post_meta($sermon_id, '_ss_youtube_id', true));
    $thumb       = $youtube_id ? ss_youtube_thumb($youtube_id) : ss_spotify_thumb($sermon_id);
    $date        = ss_format_sermon_date(get_post_meta($sermon_id, '_ss_sermon_date', true));
    $speakers    = wp_get_post_terms($sermon_id, 'ss_speaker', ['fields' => 'names']);
    $scripture   = get_post_meta($sermon_id, '_ss_scripture_ref', true);
    $scrip_url   = get_post_meta($sermon_id, '_ss_scripture_url', true);
    $study       = ss_sermon_study_link($sermon_id);
    $resources   = ss_resources_without_study(ss_get_sermon_resources($sermon_id), $study);
    $topics      = wp_get_post_terms($sermon_id, 'ss_topic', ['fields' => 'all']);
    $desc        = get_the_excerpt($sermon_id) ?: wp_trim_words(strip_tags(get_post_field('post_content', $sermon_id)), 30);
    ?>
    <div class="gcc-sermon-card gcc-card-<?php echo esc_attr($style); ?>">
        <?php if ($thumb) : ?>
        <?php /* Same destination as the title link: keep it out of the tab order. */ ?>
        <a href="<?php echo get_permalink($sermon_id); ?>" class="gcc-card-thumb-wrap" tabindex="-1" aria-hidden="true">
            <img src="<?php echo esc_url($thumb); ?>"
                 alt=""
                 class="gcc-card-thumb" loading="lazy" />
            <span class="gcc-play-btn"><?php echo ss_icon( 'play', 40 ); ?></span>
        </a>
        <?php endif; ?>
        <div class="gcc-card-body">
            <h3 class="gcc-card-title">
                <a href="<?php echo get_permalink($sermon_id); ?>"><?php echo get_the_title($sermon_id); ?></a>
            </h3>
            <div class="gcc-card-byline">
                <?php if (!empty($speakers)) : ?>
                    <span class="gcc-card-speaker"><?php echo esc_html(implode(', ', $speakers)); ?></span>
                <?php endif; ?>
                <?php if ($date) : ?>
                    <span class="gcc-card-date"><?php echo esc_html($date); ?></span>
                <?php endif; ?>
                <?php if (ss_campuses_enabled() && ss_site_has_campuses() && ($campus = ss_sermon_campus($sermon_id))) : ?>
                    <span class="gcc-card-campus"><?php echo esc_html($campus->name); ?></span>
                <?php endif; ?>
            </div>
            <?php if ($desc && $style === 'list') : ?>
                <p class="gcc-card-desc"><?php echo esc_html($desc); ?></p>
            <?php endif; ?>
            <?php if ($scripture) : ?>
            <div class="gcc-card-scripture">
                <?php if ($scrip_url) : ?>
                    <a href="<?php echo esc_url($scrip_url); ?>" target="_blank" rel="noopener" class="gcc-scripture-inline">
                        <?php echo ss_icon( 'book' ); ?> <?php echo esc_html($scripture); ?>
                    </a>
                <?php else : ?>
                    <span><?php echo ss_icon( 'book' ); ?> <?php echo esc_html($scripture); ?></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if (!empty($topics) && $style === 'list') : ?>
            <div class="gcc-card-topics">
                <?php foreach ($topics as $t) : ?>
                    <a href="<?php echo add_query_arg('topic', $t->slug, get_post_type_archive_link('ss_sermon')); ?>"
                       class="gcc-topic-badge"><?php echo esc_html($t->name); ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($study || !empty($resources)) : ?>
            <div class="gcc-card-resources">
                <?php if ($study) : ?>
                    <a href="<?php echo esc_url($study['href']); ?>" class="gcc-resource-link gcc-resource-study">
                        <?php echo ss_icon( $study['icon'] ); ?> <?php echo esc_html($study['label']); ?>
                    </a>
                <?php endif; ?>
                <?php foreach ($resources as $r) : ?>
                    <a href="<?php echo esc_url($r['url']); ?>" class="gcc-resource-link gcc-resource-<?php echo esc_attr($r['type']); ?>"
                       target="_blank" rel="noopener">
                        <?php echo ss_resource_icon($r['type']); ?> <?php echo esc_html($r['label']); ?>
                    </a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php /* Same destination as the title link: keep it out of the tab order too. */ ?>
            <a href="<?php echo get_permalink($sermon_id); ?>" class="gcc-watch-btn" tabindex="-1" aria-hidden="true">Watch</a>
        </div>
    </div>
    <?php
}

// ── [ss_latest_hero] ─────────────────────────────────────────────────────────
/**
 * Displays the most recent published sermon as a large hero banner.
 *
 * [ss_latest_hero]
 */
add_shortcode( 'ss_latest_hero', 'ss_sc_latest_hero' );
function ss_sc_latest_hero( $atts ) {
    $atts = shortcode_atts([
        'label'       => 'Latest Message',
        'watch_label' => 'Watch the Message',
        'guide_label' => 'Discussion Guide',
        'notes_label' => 'Sermon Notes',
        'campus_switch' => 'true',
    ], $atts);

    // With a campus picked (?campus=), that campus's latest: its own message or
    // one for all campuses.
    $view_campus = ss_visitor_campus();
    $sermons = get_posts([
        'post_type'      => 'ss_sermon',
        'post_status'    => 'publish',
        'posts_per_page' => 1,
        'meta_key'       => '_ss_sermon_date',
        'orderby'        => 'meta_value',
        'order'          => 'DESC',
        'tax_query'      => $view_campus ? [ [
            'relation' => 'OR',
            [ 'taxonomy' => 'ss_campus', 'field' => 'term_id', 'terms' => $view_campus->term_id ],
            [ 'taxonomy' => 'ss_campus', 'operator' => 'NOT EXISTS' ],
        ] ] : [],
    ]);

    $switch = $atts['campus_switch'] !== 'false' ? ss_campus_switch() : '';
    if ( empty($sermons) ) return $switch;
    ss_link_campus( $view_campus );

    $sermon     = $sermons[0];
    $sermon_id  = $sermon->ID;
    $youtube_id = ss_get_youtube_id( get_post_meta($sermon_id, '_ss_youtube_id', true) );
    $thumb      = $youtube_id ? ss_youtube_thumb($youtube_id, 'maxresdefault')
                : ( ss_spotify_thumb($sermon_id) ?: ss_get_series_image( (int)get_post_meta($sermon_id, '_ss_series_id', true) ) );
    $series_id  = (int) get_post_meta($sermon_id, '_ss_series_id', true);
    $series     = $series_id ? get_post($series_id) : null;
    $date       = ss_format_sermon_date( get_post_meta($sermon_id, '_ss_sermon_date', true) );
    $speakers   = wp_get_post_terms($sermon_id, 'ss_speaker', ['fields' => 'names']);
    $scripture  = get_post_meta($sermon_id, '_ss_scripture_ref', true);
    $desc       = get_the_excerpt($sermon_id) ?: wp_trim_words(strip_tags($sermon->post_content), 35);
    $resources  = ss_get_sermon_resources($sermon_id);
    $permalink  = get_permalink($sermon_id);
    $series_url = $series_id ? ss_series_url($series_id, $view_campus) : '';
    ss_link_campus( null );

    $study          = ss_sermon_study_link($sermon_id, $atts['guide_label'], $atts['notes_label']);
    $resources      = ss_resources_without_study($resources, $study);
    $resource_slots = $study ? 1 : 2;

    ob_start();
    echo $switch;
    ?>
    <?php /* The thumbnail sits in its own frame, never behind the text: custom
             YouTube thumbnails carry their own titles, and overlaid text clashes
             with them. Text gets a solid panel so it reads on any artwork. */ ?>
    <div class="gcc-hero-wrap">
        <div class="gcc-hero-card<?php echo $thumb ? '' : ' gcc-hero-card--no-media'; ?>">
            <?php if ($thumb) : ?>
            <a href="<?php echo esc_url($permalink); ?>" class="gcc-hero-media" tabindex="-1" aria-hidden="true">
                <img src="<?php echo esc_url($thumb); ?>" alt="" loading="eager" decoding="async" />
                <span class="gcc-hero-play"><?php echo ss_icon( 'play', 18 ); ?></span>
            </a>
            <?php endif; ?>
            <div class="gcc-hero-body">
                <div class="gcc-hero-badge"><?php echo esc_html($atts['label']); ?></div>

                <?php if ($series) : ?>
                <div class="gcc-hero-series">
                    <a href="<?php echo esc_url($series_url); ?>">
                        <?php echo esc_html($series->post_title); ?>
                    </a>
                </div>
                <?php endif; ?>

                <h2 class="gcc-hero-title">
                    <a href="<?php echo esc_url($permalink); ?>">
                        <?php echo get_the_title($sermon_id); ?>
                    </a>
                </h2>

                <div class="gcc-hero-meta">
                    <?php if (!empty($speakers)) echo '<span>' . esc_html(implode(', ', $speakers)) . '</span>'; ?>
                    <?php if ($date) echo '<span>' . esc_html($date) . '</span>'; ?>
                    <?php if ($scripture) echo '<span>' . ss_icon( 'book' ) . ' ' . esc_html($scripture) . '</span>'; ?>
                </div>

                <?php if ($desc) : ?>
                <p class="gcc-hero-desc"><?php echo esc_html($desc); ?></p>
                <?php endif; ?>

                <div class="gcc-hero-actions">
                    <a href="<?php echo esc_url($permalink); ?>" class="gcc-hero-watch-btn">
                        <?php echo ss_icon( 'play', 12 ); ?> <?php echo esc_html($atts['watch_label']); ?>
                    </a>
                    <?php if ($study) : ?>
                    <a href="<?php echo esc_url($study['href']); ?>" class="gcc-hero-resource-btn gcc-hero-study-btn">
                        <?php echo ss_icon( $study['icon'] ); ?> <?php echo esc_html($study['label']); ?>
                    </a>
                    <?php endif; ?>
                    <?php foreach ( array_slice($resources, 0, $resource_slots) as $r ) : ?>
                    <a href="<?php echo esc_url($r['url']); ?>" class="gcc-hero-resource-btn"
                       target="_blank" rel="noopener">
                        <?php echo ss_resource_icon($r['type']); ?> <?php echo esc_html($r['label']); ?>
                    </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

// ── [ss_related_sermons] ─────────────────────────────────────────────────────
/**
 * Shows related sermons: more from same series + more on same topic.
 * Designed to sit at the bottom of a single sermon page.
 *
 * [ss_related_sermons id="123" count="4"]
 */
add_shortcode( 'ss_related_sermons', 'ss_sc_related_sermons' );
function ss_sc_related_sermons( $atts ) {
    $atts = shortcode_atts([
        'id'    => get_the_ID(),
        'count' => 4,
    ], $atts);

    $sermon_id = (int) $atts['id'];
    $count     = (int) $atts['count'];
    $series_id = (int) get_post_meta($sermon_id, '_ss_series_id', true);
    $topics    = wp_get_post_terms($sermon_id, 'ss_topic', ['fields' => 'ids']);

    $shown_ids = [$sermon_id];
    ob_start();

    // ── More from this series ──
    if ( $series_id ) {
        $series_sermons = ss_get_series_sermons($series_id);
        $series_others  = array_filter($series_sermons, fn($s) => $s->ID !== $sermon_id);

        if ( ! empty($series_others) ) :
            $series_others = array_slice(array_values($series_others), 0, $count);
            $shown_ids     = array_merge($shown_ids, array_column($series_others, 'ID'));
            ?>
            <div class="gcc-related-block">
                <h3 class="gcc-related-heading">
                    More from
                    <a href="<?php echo get_permalink($series_id); ?>">
                        <?php echo get_the_title($series_id); ?>
                    </a>
                </h3>
                <div class="gcc-sermon-grid">
                    <?php foreach ($series_others as $s) ss_render_sermon_card($s->ID, 'grid'); ?>
                </div>
            </div>
        <?php
        endif;
    }

    // ── More on this topic ──
    if ( ! empty($topics) ) {
        $topic_sermons = get_posts([
            'post_type'      => 'ss_sermon',
            'post_status'    => 'publish',
            'posts_per_page' => $count + count($shown_ids),
            'post__not_in'   => $shown_ids,
            'tax_query'      => [[
                'taxonomy' => 'ss_topic',
                'field'    => 'term_id',
                'terms'    => $topics,
            ]],
            'meta_key'       => '_ss_sermon_date',
            'orderby'        => 'meta_value',
            'order'          => 'DESC',
        ]);

        $topic_sermons = array_slice($topic_sermons, 0, $count);

        if ( ! empty($topic_sermons) ) :
            $topic_names = wp_get_post_terms($sermon_id, 'ss_topic', ['fields' => 'names']);
            ?>
            <div class="gcc-related-block">
                <h3 class="gcc-related-heading">
                    More on <?php echo esc_html(implode(', ', array_slice($topic_names, 0, 2))); ?>
                </h3>
                <div class="gcc-sermon-grid">
                    <?php foreach ($topic_sermons as $s) ss_render_sermon_card($s->ID, 'grid'); ?>
                </div>
            </div>
        <?php
        endif;
    }

    $output = ob_get_clean();
    if ( ! trim($output) ) return '';

    return '<div class="gcc-related-sermons">' . $output . '</div>';
}
