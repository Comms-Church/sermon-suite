<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Extract YouTube video ID from a URL or bare ID string.
 */
function ss_get_youtube_id( $value ) {
    if ( empty($value) ) return '';
    // Already a bare ID (11 chars, alphanumeric + _ -)
    if ( preg_match('/^[a-zA-Z0-9_\-]{11}$/', trim($value)) ) {
        return trim($value);
    }
    // youtu.be/ID
    if ( preg_match('/youtu\.be\/([a-zA-Z0-9_\-]{11})/', $value, $m) ) return $m[1];
    // youtube.com/watch?v=ID or /embed/ID
    if ( preg_match('/[?&\/](?:v=|embed\/)([a-zA-Z0-9_\-]{11})/', $value, $m) ) return $m[1];
    return '';
}

/**
 * Return YouTube thumbnail URL for a given video ID.
 */
function ss_youtube_thumb( $video_id, $size = 'hqdefault' ) {
    if ( ! $video_id ) return '';
    return "https://img.youtube.com/vi/{$video_id}/{$size}.jpg";
}

/**
 * Parse a Spotify episode or show reference out of whatever was pasted in.
 *
 * Mirrors ss_get_youtube_id(): the raw value is stored as-is and normalised on
 * read, so an editor can paste a share link, an app URI, or a bare id.
 * Accepts:
 *   https://open.spotify.com/episode/{id}      (with any query string)
 *   https://open.spotify.com/intl-de/show/{id} (locale-prefixed share links)
 *   spotify:episode:{id}
 *   {id}                                       (bare, assumed to be an episode)
 *
 * Returns [ 'type' => 'episode'|'show', 'id' => '...' ], or null if there is
 * nothing usable. Spotify ids are 22 base62 characters.
 */
function ss_get_spotify_ref( $value ) {
    $value = trim( (string) $value );
    if ( $value === '' ) return null;

    // spotify:episode:ID / spotify:show:ID
    if ( preg_match('~^spotify:(episode|show):([A-Za-z0-9]{22})$~', $value, $m) ) {
        return [ 'type' => $m[1], 'id' => $m[2] ];
    }
    // open.spotify.com/episode/ID, optionally locale-prefixed (/intl-de/)
    if ( preg_match('~open\.spotify\.com/(?:[a-z-]+/)?(episode|show)/([A-Za-z0-9]{22})~', $value, $m) ) {
        return [ 'type' => $m[1], 'id' => $m[2] ];
    }
    // Bare id — no way to tell episode from show, and a sermon is an episode.
    if ( preg_match('~^[A-Za-z0-9]{22}$~', $value) ) {
        return [ 'type' => 'episode', 'id' => $value ];
    }
    return null;
}

/**
 * Embed URL for a reference from ss_get_spotify_ref().
 */
function ss_spotify_embed_url( $ref ) {
    if ( ! is_array($ref) || empty($ref['id']) ) return '';
    $type = ( $ref['type'] ?? 'episode' ) === 'show' ? 'show' : 'episode';
    return 'https://open.spotify.com/embed/' . $type . '/' . $ref['id'];
}

/**
 * Public (non-embed) Spotify URL, for a plain "listen on Spotify" link.
 */
function ss_spotify_public_url( $ref ) {
    if ( ! is_array($ref) || empty($ref['id']) ) return '';
    $type = ( $ref['type'] ?? 'episode' ) === 'show' ? 'show' : 'episode';
    return 'https://open.spotify.com/' . $type . '/' . $ref['id'];
}

/**
 * Render the Spotify player for a sermon. Returns '' when the sermon has none,
 * so callers can drop it in unconditionally.
 */
function ss_spotify_embed_html( $sermon_id, $class = 'ss-spotify-wrap' ) {
    $ref = ss_get_spotify_ref( get_post_meta( $sermon_id, '_ss_spotify_url', true ) );
    if ( ! $ref ) return '';
    $src = ss_spotify_embed_url( $ref );
    // Spotify's own embed is a fixed-height audio player (152px), not a 16:9
    // video, so it gets its own wrapper rather than the video aspect box.
    return '<div class="' . esc_attr($class) . '">'
         . '<iframe src="' . esc_url($src) . '" height="152" frameborder="0" '
         . 'allow="autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture" '
         . 'loading="lazy" title="' . esc_attr__( 'Spotify player', 'sermon-suite' ) . '"></iframe>'
         . '</div>';
}

/**
 * Build a Bible Gateway URL for a scripture reference.
 */
function ss_bible_gateway_url( $ref, $version = 'NIV' ) {
    if ( ! $ref ) return '';
    return 'https://www.biblegateway.com/passage/?search=' . urlencode($ref) . '&version=' . $version;
}

/**
 * Get all sermons belonging to a series, sorted by series order then date.
 *
 * With $campus_id, only that campus's sermons plus those with no campus (the
 * editor's "All Campuses"): a series shared by several campuses then reads as
 * one campus's run of messages instead of every campus's versions interleaved.
 */
function ss_get_series_sermons( $series_id, $campus_id = 0 ) {
    $args = [
        'post_type'      => 'ss_sermon',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
        'meta_query'     => [
            [
                'key'   => '_ss_series_id',
                'value' => $series_id,
            ],
        ],
        'meta_key' => '_ss_series_order',
        'orderby'  => 'meta_value_num',
        'order'    => 'ASC',
    ];
    $sermons = get_posts($args);
    if ( ! $campus_id ) return $sermons;
    return array_values( array_filter( $sermons, function ( $s ) use ( $campus_id ) {
        $campus = ss_sermon_campus( $s->ID );
        return ! $campus || $campus->term_id === (int) $campus_id;
    } ) );
}

/**
 * A sermon's campus, or null when it is for all campuses.
 */
function ss_sermon_campus( $sermon_id ) {
    $terms = get_the_terms( $sermon_id, 'ss_campus' );
    return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
}

/**
 * The distinct campuses among a series' sermons, by name.
 */
function ss_series_campuses( $series_id ) {
    static $cache = [];
    if ( isset( $cache[ $series_id ] ) ) return $cache[ $series_id ];
    $campuses = [];
    foreach ( ss_get_series_sermons( $series_id ) as $s ) {
        $c = ss_sermon_campus( $s->ID );
        if ( $c ) $campuses[ $c->term_id ] = $c;
    }
    uasort( $campuses, function ( $a, $b ) { return strcasecmp( $a->name, $b->name ); } );
    return $cache[ $series_id ] = array_values( $campuses );
}

/**
 * A series' URL, filtered to a campus when the series is shared by several, so
 * "Back to the series" lands on the visitor's own campus's messages.
 */
function ss_series_url( $series_id, $campus = null ) {
    $url = get_permalink( $series_id );
    if ( $campus && count( ss_series_campuses( $series_id ) ) > 1 ) {
        $url = add_query_arg( 'campus', $campus->slug, $url );
    }
    return $url;
}

/**
 * The campus a visitor picked (?campus=) for a series several campuses share,
 * or null: when campuses are off, the series has one campus, or no match.
 */
function ss_requested_campus( $series_id ) {
    if ( ! ss_campuses_enabled() || ! isset( $_GET['campus'] ) ) return null;
    $campuses = ss_series_campuses( $series_id );
    if ( count( $campuses ) < 2 ) return null;
    $want = sanitize_title( wp_unslash( $_GET['campus'] ) );
    foreach ( $campuses as $c ) {
        if ( $c->slug === $want ) return $c;
    }
    return null;
}

/**
 * Campuses with sermons, by name, for a visitor to choose between: empty
 * unless campuses are switched on and there are at least two.
 */
function ss_site_campuses() {
    static $list = null;
    if ( $list === null ) {
        $terms = ss_campuses_enabled() ? get_terms( [ 'taxonomy' => 'ss_campus', 'hide_empty' => true, 'orderby' => 'name' ] ) : [];
        $list  = ( is_wp_error( $terms ) || count( $terms ) < 2 ) ? [] : $terms;
    }
    return $list;
}

/**
 * The campus a visitor picked (?campus=) on the sermons page, or null for all
 * campuses. Unlike ss_requested_campus() it isn't tied to one series.
 */
function ss_visitor_campus() {
    if ( ! isset( $_GET['campus'] ) ) return null;
    $want = sanitize_title( wp_unslash( $_GET['campus'] ) );
    foreach ( ss_site_campuses() as $c ) {
        if ( $c->slug === $want ) return $c;
    }
    return null;
}

/**
 * A series' sermons as one campus sees them: its own and those for all
 * campuses. A series assigned to other campuses only keeps the sermons that
 * are explicitly at this one, so "Who Do You Say Jesus Is? – Q" doesn't turn
 * up under Willow Street on the strength of an all-campus week.
 */
function ss_series_sermons_at( $series_id, $campus ) {
    $sermons = ss_get_series_sermons( $series_id, $campus->term_id );
    $own     = wp_get_post_terms( $series_id, 'ss_campus', [ 'fields' => 'ids' ] );
    if ( $own && ! is_wp_error( $own ) && ! in_array( $campus->term_id, array_map( 'intval', $own ), true ) ) {
        $sermons = array_values( array_filter( $sermons, function ( $s ) use ( $campus ) {
            $c = ss_sermon_campus( $s->ID );
            return $c && $c->term_id === $campus->term_id;
        } ) );
    }
    return $sermons;
}

/**
 * The All / campus switch for the sermons page. [ss_latest_hero] and
 * [ss_sermon_archive] each show it unless one already has on this page, so a
 * page with both gets one row, above whichever comes first;
 * [ss_campus_switch] places it by hand and always shows. Empty until there
 * are two campuses to choose between.
 */
function ss_campus_switch( $always = false ) {
    $campuses = ss_site_campuses();
    if ( ! $campuses || ( ! $always && ! empty( $GLOBALS['ss_campus_switch_shown'] ) ) ) return '';
    $GLOBALS['ss_campus_switch_shown'] = true;
    $current = ss_visitor_campus();
    ob_start(); ?>
    <nav class="gcc-filter-bar ss-campus-tabs" aria-label="Campus">
        <div class="gcc-filter-label">Campus:</div>
        <div class="gcc-filter-tags">
            <a href="<?php echo esc_url( remove_query_arg( 'campus' ) ); ?>"
               class="gcc-tag <?php echo $current ? '' : 'active'; ?>"<?php echo $current ? '' : ' aria-current="true"'; ?>>All</a>
            <?php foreach ( $campuses as $c ) : $on = $current && $current->term_id === $c->term_id; ?>
            <a href="<?php echo esc_url( add_query_arg( 'campus', $c->slug ) ); ?>"
               class="gcc-tag <?php echo $on ? 'active' : ''; ?>"<?php echo $on ? ' aria-current="true"' : ''; ?>><?php echo esc_html( $c->name ); ?></a>
            <?php endforeach; ?>
        </div>
    </nav>
    <?php
    return ob_get_clean();
}
// Anything rendered for the <head> (an SEO plugin building a description from
// the content, say) mustn't use up the page's one switch.
add_action( 'wp_head', function () { unset( $GLOBALS['ss_campus_switch_shown'] ); }, PHP_INT_MAX );
add_action( 'wp_body_open', function () { unset( $GLOBALS['ss_campus_switch_shown'] ); }, PHP_INT_MAX );

/**
 * While one campus's view of a shared series is on screen, links to sermons
 * for all campuses (no campus of their own) carry ?campus=, so their page keeps
 * that campus's run of the series: its position, previous and next. Pass null
 * to stop.
 */
function ss_link_campus( $campus ) {
    $GLOBALS['ss_link_campus'] = $campus;
}
add_filter( 'post_type_link', function ( $url, $post ) {
    $campus = $GLOBALS['ss_link_campus'] ?? null;
    if ( ! $campus || $post->post_type !== 'ss_sermon' || ss_sermon_campus( $post->ID ) ) return $url;
    return add_query_arg( 'campus', $campus->slug, $url );
}, 10, 2 );

/**
 * Whether campuses are switched on (Settings → "This church has more than one
 * campus"). Off hides every campus option, filter and label, so a one-campus
 * church never trips over them; campus data already stored is kept. Until the
 * setting is saved it follows the content: on once sermons sit at 2+ campuses.
 */
function ss_campuses_enabled() {
    $opt = get_option( 'sermon_suite_campuses', '' );
    return $opt === '' ? ss_site_has_campuses() : $opt === '1';
}

/**
 * Whether the site has sermons at more than one campus, i.e. whether a
 * sermon's campus is worth showing to visitors at all.
 */
function ss_site_has_campuses() {
    static $has = null;
    if ( $has === null ) {
        $has = (int) wp_count_terms( [ 'taxonomy' => 'ss_campus', 'hide_empty' => true ] ) > 1;
    }
    return $has;
}

/**
 * A title reduced to what identifies the message: "The Glory of God (Part 2)"
 * and "glory of god – part 2" are the same message preached at two campuses.
 */
function ss_title_key( $title ) {
    $t = remove_accents( wp_strip_all_tags( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) ) );
    // Letters and digits in any script, so a Korean or Chinese title keys too.
    $t = trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $t, 'UTF-8' ) : strtolower( $t ) ) ) );
    return preg_replace( '/^the /', '', $t );
}

/**
 * The same message preached at other campuses: published sermons within two
 * days of this one (so a Saturday campus and a Sunday campus pair up) whose
 * titles match by ss_title_key, or that sit in the same series, which covers
 * a campus that names the week's message its own way. A title match wins over
 * a series-only match; between equals, the nearer date wins. One per campus,
 * by campus name. Computed on each request rather than stored, so fixing a
 * title, date or series fixes the links.
 *
 * @return array[] Each [ 'campus' => WP_Term, 'post' => WP_Post ].
 */
function ss_get_other_campus_versions( $sermon_id ) {
    static $cache = [];
    if ( isset( $cache[ $sermon_id ] ) ) return $cache[ $sermon_id ];

    $campus = ss_sermon_campus( $sermon_id );
    $when   = strtotime( (string) get_post_meta( $sermon_id, '_ss_sermon_date', true ) );
    $key    = ss_title_key( get_post_field( 'post_title', $sermon_id ) );
    $series = (int) get_post_meta( $sermon_id, '_ss_series_id', true );
    if ( ! $campus || ! $when || ( $key === '' && ! $series ) ) return $cache[ $sermon_id ] = [];

    $candidates = get_posts([
        'post_type'      => 'ss_sermon',
        'post_status'    => 'publish',
        'posts_per_page' => 50,
        'post__not_in'   => [ $sermon_id ],
        'meta_query'     => [[
            'key'     => '_ss_sermon_date',
            'value'   => [ gmdate( 'Y-m-d', $when - 2 * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $when + 2 * DAY_IN_SECONDS ) ],
            'compare' => 'BETWEEN',
            'type'    => 'DATE',
        ]],
        'tax_query'      => [[ 'taxonomy' => 'ss_campus', 'operator' => 'EXISTS' ]],
    ]);

    $found = $rank = [];
    foreach ( $candidates as $c ) {
        $cc = ss_sermon_campus( $c->ID );
        if ( ! $cc || $cc->term_id === $campus->term_id ) continue;
        $by_title  = $key !== '' && ss_title_key( $c->post_title ) === $key;
        $by_series = $series && (int) get_post_meta( $c->ID, '_ss_series_id', true ) === $series;
        if ( ! $by_title && ! $by_series ) continue;
        // Lower is better: a title match first, then the nearer date.
        $r = [ $by_title ? 0 : 1, abs( strtotime( (string) get_post_meta( $c->ID, '_ss_sermon_date', true ) ) - $when ) ];
        if ( isset( $rank[ $cc->term_id ] ) && $rank[ $cc->term_id ] <= $r ) continue;
        $rank[ $cc->term_id ]  = $r;
        $found[ $cc->term_id ] = [ 'campus' => $cc, 'post' => $c ];
    }
    uasort( $found, function ( $a, $b ) { return strcasecmp( $a['campus']->name, $b['campus']->name ); } );
    return $cache[ $sermon_id ] = array_values( $found );
}

/**
 * Query args that order series by start date, newest first, while keeping
 * series that have none yet. A plain meta_key orderby joins on the key and
 * silently drops them, which hid every series the publish API created before
 * it started recording a start date. Merges with a meta_query already in $args.
 */
function ss_series_by_start_date( $args = [] ) {
    $start = [
        'relation' => 'OR',
        'ss_start' => [ 'key' => '_ss_series_start_date', 'compare' => 'EXISTS' ],
        [ 'key' => '_ss_series_start_date', 'compare' => 'NOT EXISTS' ],
    ];
    $args['meta_query'] = empty( $args['meta_query'] ) ? $start : [ 'relation' => 'AND', $start, $args['meta_query'] ];
    $args['orderby']    = [ 'ss_start' => 'DESC', 'date' => 'DESC' ];
    return $args;
}

/**
 * Get all series ordered by start date descending.
 */
function ss_get_all_series( $args = [] ) {
    $defaults = [
        'post_type'      => 'ss_series',
        'posts_per_page' => -1,
        'post_status'    => 'publish',
    ];
    return get_posts( ss_series_by_start_date( wp_parse_args($args, $defaults) ) );
}

/**
 * Format a sermon date for display.
 */
function ss_format_sermon_date( $date_str ) {
    if ( ! $date_str || $date_str === '0000-00-00' ) return '';
    $ts = strtotime($date_str);
    if ( ! $ts ) return '';
    return date_i18n( get_option('date_format'), $ts );
}

/**
 * Get the display image URL for a series (falls back to featured image).
 */
function ss_get_series_image( $series_id, $size = 'lg' ) {
    $meta_key = $size === 'sm' ? '_ss_series_image_sm' : '_ss_series_image_lg';
    $url = get_post_meta( $series_id, $meta_key, true );
    if ( $url ) return esc_url($url);
    // Fallback to WP featured image
    if ( has_post_thumbnail($series_id) ) {
        $img = wp_get_attachment_image_src( get_post_thumbnail_id($series_id), 'large' );
        if ( $img ) return esc_url($img[0]);
    }
    return '';
}

/**
 * Get resources for a sermon post.
 */
function ss_get_sermon_resources( $sermon_id ) {
    $r = get_post_meta( $sermon_id, '_ss_resources', true );
    return is_array($r) ? $r : [];
}

/**
 * Inline SVG icon, hidden from screen readers. One drawn icon set so the
 * front end never mixes SVGs with OS-dependent emoji.
 */
function ss_icon( $name, $size = 14 ) {
    $paths = [
        'pdf'         => '<path d="M3 2h6l3 3v9H3V2z M9 2v3h3"/>',
        'devotional'  => '<path d="M7 1v8M4 6l3 3 3-3M2 11h10"/>',
        'notes'       => '<path d="M2 2h10v10H2z M5 5h4M5 8h2"/>',
        'link'        => '<path d="M5.5 8.5L8.5 5.5M7 4l1.5-1.5a2.1 2.1 0 013 3L10 7M7 10l-1.5 1.5a2.1 2.1 0 01-3-3L4 7"/>',
        'book'        => '<path d="M1.5 2.5h3.5A2 2 0 017 4.5v7a1.5 1.5 0 00-1.5-1.5h-4z M12.5 2.5H9A2 2 0 007 4.5v7a1.5 1.5 0 011.5-1.5h4z"/>',
        'play'        => '<path d="M4 2.5v9l7.5-4.5z" fill="currentColor"/>',
        'arrow-right' => '<path d="M2.5 7h9M8 3.5L11.5 7 8 10.5"/>',
        'arrow-left'  => '<path d="M11.5 7h-9M6 3.5L2.5 7 6 10.5"/>',
        'share'       => '<path d="M7 1.5V9M4.25 4.25L7 1.5l2.75 2.75M3.5 6.5h-1v6h9v-6h-1"/>',
        'guide'       => '<path d="M2.5 2.5h9a1 1 0 011 1v5.5a1 1 0 01-1 1H7l-2.75 2.5V10H2.5a1 1 0 01-1-1V3.5a1 1 0 011-1z"/>',
    ];
    $p = $paths[ $name ] ?? $paths['link'];
    return '<svg class="ss-icon" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
}

/**
 * Icon for a resource type.
 */
function ss_resource_icon( $type ) {
    return ss_icon( in_array( $type, [ 'pdf', 'devotional', 'notes', 'link' ], true ) ? $type : 'link' );
}

/**
 * Link straight to the discussion guide (or, failing that, the notes) on a
 * sermon's own page, so "where's the guide?" has a visible answer wherever the
 * sermon is listed. Null when the sermon has neither.
 */
function ss_sermon_study_link( $sermon_id, $guide_label = 'Discussion Guide', $notes_label = 'Sermon Notes' ) {
    $permalink = get_permalink( $sermon_id );
    if ( get_post_meta( $sermon_id, '_ss_discussion_guide', true ) ) {
        return [ 'href' => $permalink . '#discussion-guide', 'label' => $guide_label, 'icon' => 'guide' ];
    }
    if ( get_post_meta( $sermon_id, '_ss_sermon_notes', true ) ) {
        return [ 'href' => $permalink . '#sermon-notes', 'label' => $notes_label, 'icon' => 'notes' ];
    }
    return null;
}

/**
 * Resources minus any that repeat the study link's label: a church that also
 * attached its guide as a document shouldn't get two "Discussion Guide" chips.
 */
function ss_resources_without_study( $resources, $study ) {
    if ( ! $study ) return $resources;
    return array_values( array_filter( $resources, function ( $r ) use ( $study ) {
        return strcasecmp( trim( $r['label'] ), $study['label'] ) !== 0;
    } ) );
}

/**
 * Returns the URL of the designated Sermons page.
 * Falls back to /sermons if no page is set.
 */
function sermon_suite_archive_url() {
    $page_id = (int) get_option('sermon_suite_page_id', 0);
    if ( $page_id ) {
        $url = get_permalink($page_id);
        if ( $url ) return $url;
    }
    // Fallback: look for a page with slug 'sermons'
    $page = get_page_by_path('sermons');
    if ( $page ) return get_permalink($page->ID);
    return home_url('/sermons/');
}

/**
 * Render a rich-text sermon field (notes, discussion guide, transcript).
 *
 * Sermon Shots returns these as Markdown, and staff often paste Markdown in
 * by hand, but older guides were written as HTML. Markdown is converted;
 * anything that already contains block-level HTML is passed through as-is.
 */
function ss_render_rich_text( $text ) {
    $text = (string) $text;
    if ( trim($text) === '' ) return '';

    // Markdown that has only been wrapped in <p>/<br> tags — what the
    // publish endpoint stored for Sermon Shots guides in 2.4.1–3.0.0. Unwrap
    // it and render it as the Markdown it is, so those guides repair
    // themselves without anyone re-importing them. Real HTML guides use
    // structural tags (headings, lists) and never take this path.
    if ( ! preg_match('/<(div|ul|ol|li|h[1-6]|blockquote|table|strong|em|a)\b/i', $text)
         && preg_match('/<(p|br)\b/i', $text) ) {
        $unwrapped = Sermon_Suite_Shots_API::html_to_text( $text );
        if ( preg_match('/^\s*(#{1,6}\s|[-*+]\s|\d+[.)]\s|>\s)/m', $unwrapped) ) {
            return wp_kses_post( ss_markdown_to_html( $unwrapped ) );
        }
    }

    // Already HTML (older guides, or pasted from a rich editor) — leave it be.
    if ( preg_match('/<(p|div|ul|ol|li|h[1-6]|blockquote|table|br)\b[^>]*>/i', $text) ) {
        return wp_kses_post( wpautop( $text ) );
    }

    return wp_kses_post( ss_markdown_to_html( $text ) );
}

/**
 * Inline Markdown: links, bold, italic, code.
 */
function ss_markdown_inline( $text ) {
    // [label](url) — before emphasis, so underscores in URLs survive.
    $text = preg_replace_callback(
        '/\[([^\]]+)\]\(([^)\s]+)\)/',
        function( $m ) {
            return '<a href="' . esc_url($m[2]) . '" rel="noopener">' . $m[1] . '</a>';
        },
        $text
    );
    $text = preg_replace('/`([^`]+)`/',                            '<code>$1</code>',   $text);
    $text = preg_replace('/\*\*(.+?)\*\*/s',                       '<strong>$1</strong>', $text);
    $text = preg_replace('/__(.+?)__/s',                           '<strong>$1</strong>', $text);
    // Single * or _ emphasis, but not mid-word (snake_case) or stray asterisks.
    $text = preg_replace('/(?<!\*)\*(?!\s)([^*\n]+?)(?<!\s)\*(?!\*)/', '<em>$1</em>',   $text);
    $text = preg_replace('/(?<![\w_])_(?!\s)([^_\n]+?)(?<!\s)_(?![\w_])/', '<em>$1</em>', $text);
    return $text;
}

/**
 * Block-level Markdown → HTML. Covers the subset Sermon Shots emits:
 * headings, ordered/unordered lists, blockquotes, rules, paragraphs.
 */
function ss_markdown_to_html( $text ) {
    $lines = explode( "\n", str_replace( ["\r\n", "\r"], "\n", $text ) );

    $html  = '';
    $list  = '';   // 'ul' | 'ol' while inside a list
    $para  = [];   // buffered paragraph lines
    $quote = [];   // buffered blockquote lines

    $close_list = function() use ( &$html, &$list ) {
        if ( $list ) { $html .= "</{$list}>"; $list = ''; }
    };
    $flush_para = function() use ( &$html, &$para ) {
        if ( $para ) {
            $html .= '<p>' . ss_markdown_inline( implode(' ', $para) ) . '</p>';
            $para = [];
        }
    };
    $flush_quote = function() use ( &$html, &$quote ) {
        if ( $quote ) {
            $html .= '<blockquote><p>' . ss_markdown_inline( implode(' ', $quote) ) . '</p></blockquote>';
            $quote = [];
        }
    };

    foreach ( $lines as $line ) {
        $trimmed = trim( $line );

        // Blank line ends any open paragraph or quote (but not a list —
        // Markdown allows a blank line between list items).
        if ( $trimmed === '' ) {
            $flush_para(); $flush_quote();
            continue;
        }

        // Heading: # → h2 … #### → h5, capped at h6.
        if ( preg_match('/^(#{1,6})\s+(.*)$/', $trimmed, $m) ) {
            $flush_para(); $flush_quote(); $close_list();
            $tag   = 'h' . min( 6, strlen($m[1]) + 1 );
            $html .= "<{$tag}>" . ss_markdown_inline( trim($m[2], " #") ) . "</{$tag}>";
            continue;
        }

        // Horizontal rule
        if ( preg_match('/^(-{3,}|\*{3,}|_{3,})$/', $trimmed) ) {
            $flush_para(); $flush_quote(); $close_list();
            $html .= '<hr>';
            continue;
        }

        // Blockquote
        if ( preg_match('/^>\s?(.*)$/', $trimmed, $m) ) {
            $flush_para(); $close_list();
            $quote[] = $m[1];
            continue;
        }

        // Unordered list item
        if ( preg_match('/^[-*+]\s+(.*)$/', $trimmed, $m) ) {
            $flush_para(); $flush_quote();
            if ( $list !== 'ul' ) { $close_list(); $html .= '<ul>'; $list = 'ul'; }
            $html .= '<li>' . ss_markdown_inline( $m[1] ) . '</li>';
            continue;
        }

        // Ordered list item
        if ( preg_match('/^\d+[.)]\s+(.*)$/', $trimmed, $m) ) {
            $flush_para(); $flush_quote();
            if ( $list !== 'ol' ) { $close_list(); $html .= '<ol>'; $list = 'ol'; }
            $html .= '<li>' . ss_markdown_inline( $m[1] ) . '</li>';
            continue;
        }

        // Continuation of a list item wraps into that item; otherwise prose.
        $flush_quote();
        if ( $list ) {
            $html = preg_replace('/<\/li>$/', ' ' . ss_markdown_inline($trimmed) . '</li>', $html, 1);
            continue;
        }
        $para[] = $trimmed;
    }

    $flush_para(); $flush_quote(); $close_list();
    return $html;
}
