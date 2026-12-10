<?php
defined( 'ABSPATH' ) || exit;

/**
 * Dynamic blocks. Each one pulls from the content types, so volunteers edit the
 * items in wp-admin and the blocks update everywhere they are placed.
 */
add_action( 'init', function () {
	wp_register_style( 'efbts-core', EFBTS_CORE_URL . 'assets/frontend.css', array(), EFBTS_CORE_VERSION );
	wp_register_script( 'efbts-ballot', EFBTS_CORE_URL . 'assets/ballot.js', array(), EFBTS_CORE_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	wp_register_script( 'efbts-blocks-editor', EFBTS_CORE_URL . 'assets/editor-blocks.js', array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor', 'wp-components', 'wp-i18n' ), EFBTS_CORE_VERSION, true );

	$blocks = array(
		'events-table'    => array( 'title' => 'Event dates table', 'render' => 'efbts_block_events_table', 'attributes' => array() ),
		'event-list'      => array( 'title' => 'Event details list', 'render' => 'efbts_block_event_list', 'attributes' => array() ),
		'upcoming-events' => array( 'title' => 'Upcoming events (cards)', 'render' => 'efbts_block_upcoming', 'attributes' => array( 'limit' => array( 'type' => 'number', 'default' => 3 ) ) ),
		'sponsor-grid'    => array( 'title' => 'Sponsor logos', 'render' => 'efbts_block_sponsors', 'attributes' => array( 'showNotes' => array( 'type' => 'boolean', 'default' => false ) ) ),
		'stats'           => array( 'title' => 'Key stats', 'render' => 'efbts_block_stats', 'attributes' => array() ),
		'timeline'        => array( 'title' => 'History timeline', 'render' => 'efbts_block_timeline', 'attributes' => array() ),
		'gala-ballot'     => array( 'title' => 'Gala ranking ballot', 'render' => 'efbts_render_ballot', 'attributes' => array() ),
		'contact-form'    => array( 'title' => 'Contact form', 'render' => 'efbts_block_contact_form', 'attributes' => array() ),
		'social-links'    => array( 'title' => 'Social media icons', 'render' => 'efbts_block_social_links', 'attributes' => array() ),
		'members-area'    => array( 'title' => 'Members area (login and documents)', 'render' => 'efbts_block_members_area', 'attributes' => array() ),
	);
	foreach ( $blocks as $slug => $b ) {
		register_block_type( 'efbts/' . $slug, array(
			'api_version'     => 3,
			'title'           => $b['title'],
			'category'        => 'efbts',
			'attributes'      => array_merge( $b['attributes'], array( 'align' => array( 'type' => 'string' ), 'className' => array( 'type' => 'string' ) ) ),
			'supports'        => array( 'align' => array( 'wide', 'full' ), 'html' => false ),
			'render_callback' => function ( $attrs ) use ( $b ) {
				wp_enqueue_style( 'efbts-core' );
				$html = call_user_func( $b['render'], $attrs );
				$cls  = 'efbts-block' . ( ! empty( $attrs['align'] ) ? ' align' . sanitize_html_class( $attrs['align'] ) : '' ) . ( ! empty( $attrs['className'] ) ? ' ' . esc_attr( $attrs['className'] ) : '' );
				return '<div class="' . esc_attr( $cls ) . '">' . $html . '</div>';
			},
			'editor_script_handles' => array( 'efbts-blocks-editor' ),
			'editor_style_handles'  => array( 'efbts-core' ),
		) );
	}
} );

add_filter( 'block_categories_all', function ( $cats ) {
	array_unshift( $cats, array( 'slug' => 'efbts', 'title' => 'EFBTS (updates from the dashboard lists)' ) );
	return $cats;
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'efbts-core' );
} );

function efbts_edit_hint( $type, $label ) {
	if ( ! current_user_can( 'edit_posts' ) || ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return '';
	}
	return '<p class="efbts-edit-hint">Edit these under <strong>' . esc_html( $label ) . '</strong> in the dashboard menu.</p>';
}

function efbts_button( $url, $label, $variant = 'ember' ) {
	if ( ! $url || ! $label ) return '';
	$ext = 0 !== strpos( $url, home_url() ) && 0 !== strpos( $url, '/' ) && 0 !== strpos( $url, 'mailto:' );
	return '<a class="efbts-btn efbts-btn--' . esc_attr( $variant ) . '" href="' . esc_url( $url ) . '"' . ( $ext ? ' rel="noopener"' : '' ) . '>' . esc_html( $label ) . '</a>';
}

function efbts_events_page_url() {
	$p = get_page_by_path( 'events' );
	return $p ? get_permalink( $p ) : home_url( '/events/' );
}

/* ---- Events: date table ---- */
function efbts_block_events_table( $attrs ) {
	$events = efbts_get_events();
	if ( ! $events ) return '<p>No events are posted right now. Check back soon.</p>' . efbts_edit_hint( 'efbts_event', 'Events' );
	$today = current_time( 'Y-m-d' );
	$h = '<div class="efbts-table-wrap"><table class="efbts-events-table"><thead><tr><th scope="col">Date</th><th scope="col">Event</th><th scope="col">Place</th></tr></thead><tbody>';
	foreach ( $events as $e ) {
		$d    = efbts_meta( $e->ID, 'efbts_event_date' );
		$past = $d && $d < $today;
		$h .= '<tr class="' . ( $past ? 'is-past' : '' ) . '"><td class="efbts-events-table__date">' . esc_html( efbts_event_date_label( $e->ID, 'D, M j, Y' ) ) . ( $past ? ' <span class="efbts-tag">Past</span>' : '' ) . '</td>'
			. '<td><a href="#event-' . esc_attr( $e->post_name ) . '">' . esc_html( get_the_title( $e ) ) . '</a></td>'
			. '<td>' . esc_html( efbts_meta( $e->ID, 'efbts_event_place', '—' ) ) . '</td></tr>';
	}
	return $h . '</tbody></table></div>' . efbts_edit_hint( 'efbts_event', 'Events' );
}

/* ---- Events: full list, gala ballot after any event that asks for it ---- */
function efbts_block_event_list( $attrs ) {
	$events = efbts_get_events();
	if ( ! $events ) return '';
	$h = '<div class="efbts-event-list">';
	foreach ( $events as $e ) {
		$poster = get_the_post_thumbnail( $e->ID, 'large', array( 'class' => 'efbts-event__poster', 'loading' => 'lazy', 'alt' => get_the_title( $e ) . ' poster' ) );
		$time   = efbts_meta( $e->ID, 'efbts_event_time' );
		$place  = efbts_meta( $e->ID, 'efbts_event_place' );
		$body   = apply_filters( 'the_content', $e->post_content );
		$h .= '<article class="efbts-event" id="event-' . esc_attr( $e->post_name ) . '">'
			. ( $poster ? '<div class="efbts-event__media">' . $poster . '</div>' : '' )
			. '<div class="efbts-event__body">'
			. '<h2 class="efbts-event__title">' . esc_html( get_the_title( $e ) ) . '</h2>'
			. '<dl class="efbts-event__facts"><div><dt>Date</dt><dd>' . esc_html( efbts_event_date_label( $e->ID ) ) . '</dd></div>'
			. ( $time ? '<div><dt>Time</dt><dd>' . esc_html( $time ) . '</dd></div>' : '' )
			. ( $place ? '<div><dt>Place</dt><dd>' . esc_html( $place ) . '</dd></div>' : '' )
			. '</dl>'
			. '<div class="efbts-event__details">' . $body . '</div>'
			. '<div class="efbts-event__actions">'
			. efbts_button( efbts_meta( $e->ID, 'efbts_event_link_url' ), efbts_meta( $e->ID, 'efbts_event_link_label', 'Learn more' ), 'ember' )
			. efbts_button( efbts_meta( $e->ID, 'efbts_event_link2_url' ), efbts_meta( $e->ID, 'efbts_event_link2_label' ), 'outline' )
			. '</div></div></article>';
		if ( efbts_meta( $e->ID, 'efbts_event_show_ballot' ) ) {
			$h .= efbts_render_ballot();
		}
	}
	return $h . '</div>' . efbts_edit_hint( 'efbts_event', 'Events' );
}

/* ---- Home: upcoming cards ---- */
function efbts_block_upcoming( $attrs ) {
	$limit  = isset( $attrs['limit'] ) ? max( 1, (int) $attrs['limit'] ) : 3;
	$events = efbts_get_events( array( 'upcoming_only' => true, 'limit' => $limit ) );
	if ( ! $events ) return '<p>New events are coming soon.</p>';
	$url = efbts_events_page_url();
	$h = '<ul class="efbts-upcoming">';
	foreach ( $events as $e ) {
		$thumb = get_the_post_thumbnail( $e->ID, 'medium_large', array( 'loading' => 'lazy', 'alt' => '' ) );
		$h .= '<li class="efbts-upcoming__card"><a href="' . esc_url( $url . '#event-' . $e->post_name ) . '">'
			. ( $thumb ? '<span class="efbts-upcoming__img">' . $thumb . '</span>' : '' )
			. '<span class="efbts-upcoming__date">' . esc_html( efbts_event_date_label( $e->ID, 'M j, Y' ) ) . '</span>'
			. '<span class="efbts-upcoming__title">' . esc_html( get_the_title( $e ) ) . '</span>'
			. '<span class="efbts-upcoming__place">' . esc_html( efbts_meta( $e->ID, 'efbts_event_place' ) ) . '</span>'
			. '</a></li>';
	}
	return $h . '</ul>' . efbts_edit_hint( 'efbts_event', 'Events' );
}

/* ---- Sponsors: 3-column logo grid ---- */
function efbts_block_sponsors( $attrs ) {
	$sponsors = efbts_ordered_posts( 'efbts_sponsor' );
	if ( ! $sponsors ) return '';
	$notes = ! empty( $attrs['showNotes'] );
	$h = '<ul class="efbts-sponsors' . ( $notes ? ' has-notes' : '' ) . '">';
	foreach ( $sponsors as $s ) {
		$name = get_the_title( $s );
		$url  = efbts_meta( $s->ID, 'efbts_sponsor_url' );
		$logo = get_the_post_thumbnail( $s->ID, 'medium', array( 'alt' => $name, 'loading' => 'lazy' ) );
		$inner = $logo ? $logo : '<span class="efbts-sponsors__name">' . esc_html( $name ) . '</span>';
		$tile  = $url ? '<a class="efbts-sponsors__tile" href="' . esc_url( $url ) . '" rel="noopener" title="' . esc_attr( $name ) . '">' . $inner . '</a>' : '<span class="efbts-sponsors__tile" title="' . esc_attr( $name ) . '">' . $inner . '</span>';
		$note  = $notes && efbts_meta( $s->ID, 'efbts_sponsor_note' ) ? '<p class="efbts-sponsors__note"><strong>' . esc_html( $name ) . '.</strong> ' . esc_html( efbts_meta( $s->ID, 'efbts_sponsor_note' ) ) . '</p>' : '';
		$h .= '<li>' . $tile . $note . '</li>';
	}
	return $h . '</ul>' . efbts_edit_hint( 'efbts_sponsor', 'Sponsors' );
}

/* ---- Stats ---- */
function efbts_block_stats( $attrs ) {
	$stats = efbts_ordered_posts( 'efbts_stat' );
	if ( ! $stats ) return '';
	$h = '<dl class="efbts-stats">';
	foreach ( $stats as $s ) {
		$h .= '<div class="efbts-stats__item"><dt>' . esc_html( efbts_meta( $s->ID, 'efbts_stat_label' ) ) . '</dt><dd>' . esc_html( get_the_title( $s ) ) . '</dd></div>';
	}
	return $h . '</dl>' . efbts_edit_hint( 'efbts_stat', 'Key stats' );
}

/* ---- Timeline ---- */
function efbts_block_timeline( $attrs ) {
	$items = efbts_ordered_posts( 'efbts_timeline' );
	if ( ! $items ) return '';
	$h = '<ol class="efbts-timeline">';
	foreach ( $items as $t ) {
		$detail = efbts_meta( $t->ID, 'efbts_timeline_detail' );
		$h .= '<li class="efbts-timeline__item"><span class="efbts-timeline__year">' . esc_html( efbts_meta( $t->ID, 'efbts_timeline_year' ) ) . '</span>'
			. '<div class="efbts-timeline__text"><p class="efbts-timeline__title">' . esc_html( get_the_title( $t ) ) . '</p>'
			. ( $detail ? '<p class="efbts-timeline__detail">' . esc_html( $detail ) . '</p>' : '' ) . '</div></li>';
	}
	return $h . '</ol>' . efbts_edit_hint( 'efbts_timeline', 'History timeline' );
}
