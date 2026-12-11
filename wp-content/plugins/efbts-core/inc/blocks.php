<?php
/**
 * EFBTS blocks. Each one pulls its items from wp-admin (Events, Sponsors, Milestones, News, Vote participants)
 * and has its headings and button text as block settings (right-hand panel in the editor).
 */
defined( 'ABSPATH' ) || exit;

function efbts_block_defs() {
	return array(
		'home-events'   => array( 'title' => 'Upcoming events (home cards)', 'icon' => 'calendar-alt', 'render' => 'efbts_block_home_events', 'help' => 'Shows events marked "Show a card on the home page". Edit them under Events.', 'attrs' => array(
			'eyebrow'   => array( 'label' => 'Small heading', 'default' => 'On the calendar' ),
			'linkLabel' => array( 'label' => 'Link text', 'default' => 'All events' ),
			'linkUrl'   => array( 'label' => 'Link goes to', 'default' => '/events/' ),
			'cardLink'  => array( 'label' => 'Link on each card', 'default' => 'Details and how to join' ),
		) ),
		'events-table'  => array( 'title' => 'Event dates table', 'icon' => 'list-view', 'render' => 'efbts_block_events_table', 'help' => 'Lists every event. Edit them under Events.', 'attrs' => array(
			'colWhen' => array( 'label' => 'Column 1', 'default' => 'When' ),
			'colWhat' => array( 'label' => 'Column 2', 'default' => 'What' ),
			'colStatus' => array( 'label' => 'Column 3', 'default' => 'Status' ),
		) ),
		'events-list'   => array( 'title' => 'Event details (full list)', 'icon' => 'excerpt-view', 'render' => 'efbts_block_events_list', 'help' => 'Every event with its picture, countdown, details and buttons. Edit them under Events.', 'attrs' => array() ),
		'events-brief'  => array( 'title' => 'Events (short list)', 'icon' => 'editor-ul', 'render' => 'efbts_block_events_brief', 'help' => 'Names and dates of upcoming events.', 'attrs' => array(
			'heading' => array( 'label' => 'Heading', 'default' => 'Coming to something instead' ),
		) ),
		'milestones'    => array( 'title' => 'Milestones', 'icon' => 'flag', 'render' => 'efbts_block_milestones', 'help' => 'Edit, add or reorder them under Milestones.', 'attrs' => array(
			'variant' => array( 'label' => 'Look', 'default' => 'compact', 'options' => array( 'compact' => 'Compact (home page)', 'timeline' => 'Timeline (About page)' ) ),
		) ),
		'sponsors'      => array( 'title' => 'Sponsor logos', 'icon' => 'heart', 'render' => 'efbts_block_sponsors', 'help' => 'Add, remove or reorder logos under Sponsors.', 'attrs' => array() ),
		'news-list'     => array( 'title' => 'News list', 'icon' => 'megaphone', 'render' => 'efbts_block_news_list', 'help' => 'Shows published News notes with topic filters.', 'attrs' => array(
			'allLabel'  => array( 'label' => 'First filter button', 'default' => 'All' ),
			'readLabel' => array( 'label' => 'Link under each note', 'default' => 'Read the note' ),
		) ),
		'news-meta'     => array( 'title' => 'News topic and date', 'icon' => 'tag', 'render' => 'efbts_block_news_meta', 'help' => 'Topic · date of the current news note.', 'attrs' => array() ),
		'countdown'     => array( 'title' => 'Days to go', 'icon' => 'clock', 'render' => 'efbts_block_countdown', 'help' => 'A live "days to go" number for any date.', 'attrs' => array(
			'date' => array( 'label' => 'Date (YYYY-MM-DD)', 'default' => '2027-02-07' ),
		) ),
		'contact-form'  => array( 'title' => 'Contact form', 'icon' => 'email', 'render' => 'efbts_block_contact_form', 'help' => 'Messages are emailed to the desk picked in Topic and saved under Messages (administrators).', 'attrs' => array(
			'heading' => array( 'label' => 'Heading', 'default' => 'Write a note' ),
			'button'  => array( 'label' => 'Button text', 'default' => 'Send message' ),
			'topics'  => array( 'label' => 'Topics (one per line: Name | email)', 'type' => 'textarea', 'default' => "General | info@efbts.ca\nBurn camp | camp@efbts.ca\nGala or events | gala@efbts.ca\nCalendar order | calendar@efbts.ca\nGolf classic | scott.elkow@efbts.ca\nMedia | media@efbts.ca" ),
			'thanks'  => array( 'label' => 'Message after sending', 'default' => 'Thank you. Your note was sent.' ),
		) ),
		'vote'          => array( 'title' => 'Vote (ranking ballot)', 'icon' => 'awards', 'render' => 'efbts_block_vote', 'help' => 'Participants are managed by administrators under Vote in wp-admin.', 'attrs' => array(
			'empty'   => array( 'label' => 'Text when nobody is on the ballot', 'default' => 'No one is on the ballot yet.' ),
			'eyebrow' => array( 'label' => 'Small heading on the "Vote saved" message', 'default' => 'Turn Up the Heat' ),
		) ),
		'team-office'   => array( 'title' => 'Team office', 'icon' => 'lock', 'render' => 'efbts_block_team_office', 'help' => 'Private document area. Sign-in and uploads are handled by the plugin.', 'attrs' => array() ),
	);
}

add_action( 'init', function () {
	wp_register_script( 'efbts-blocks-editor', EFBTS_CORE_URL . 'assets/editor-blocks.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ), EFBTS_CORE_VERSION, true );
	$client = array();
	foreach ( efbts_block_defs() as $slug => $b ) {
		$attributes = array();
		foreach ( $b['attrs'] as $k => $a ) $attributes[ $k ] = array( 'type' => 'string', 'default' => $a['default'] );
		register_block_type( 'efbts/' . $slug, array(
			'api_version'     => 3,
			'title'           => $b['title'],
			'category'        => 'efbts',
			'icon'            => $b['icon'],
			'attributes'      => $attributes,
			'supports'        => array( 'html' => false, 'customClassName' => true ),
			'editor_script'   => 'efbts-blocks-editor',
			'render_callback' => function ( $attrs, $content = '', $block = null ) use ( $b ) {
				return call_user_func( $b['render'], $attrs, $block );
			},
		) );
		$client[] = array( 'name' => 'efbts/' . $slug, 'title' => $b['title'], 'icon' => $b['icon'], 'help' => $b['help'], 'attrs' => $b['attrs'] );
	}
	wp_add_inline_script( 'efbts-blocks-editor', 'window.efbtsBlocks = ' . wp_json_encode( $client ) . ';', 'before' );
} );

add_filter( 'block_categories_all', function ( $cats ) {
	array_unshift( $cats, array( 'slug' => 'efbts', 'title' => 'EFBTS' ) );
	return $cats;
} );

function efbts_a( $attrs, $key ) {
	$defs = efbts_block_defs();
	foreach ( $defs as $b ) if ( isset( $b['attrs'][ $key ] ) && ( ! isset( $attrs[ $key ] ) || '' === $attrs[ $key ] ) ) return $b['attrs'][ $key ]['default'];
	return isset( $attrs[ $key ] ) ? $attrs[ $key ] : '';
}

function efbts_empty_hint( $text ) {
	return ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ? '<p class="efbts-edit-hint">' . esc_html( $text ) . '</p>' : '';
}

/* ---------- Home page event cards ---------- */
function efbts_block_home_events( $attrs ) {
	$events = array_filter( efbts_get_events( true ), function ( $p ) { return null !== efbts_days_until( efbts_meta( $p->ID, 'date' ) ); } );
	if ( ! $events ) return efbts_empty_hint( 'No upcoming events are marked for the home page.' );
	$events_url = efbts_href( efbts_a( $attrs, 'linkUrl' ) );
	$o  = '<section class="' . esc_attr( efbts_class( $attrs, 'wrap py-6 md:py-8' ) ) . '">';
	$o .= '<div class="flex flex-wrap items-end justify-between gap-4"><p class="eyebrow">' . esc_html( efbts_a( $attrs, 'eyebrow' ) ) . '</p>';
	$o .= '<a class="font-semibold text-ember underline decoration-line underline-offset-4" href="' . esc_url( $events_url ) . '">' . esc_html( efbts_a( $attrs, 'linkLabel' ) ) . '</a></div>';
	$o .= '<div class="mt-8 grid gap-6 md:grid-cols-2">';
	foreach ( $events as $p ) {
		$fit = efbts_meta( $p->ID, 'fit', 'contain' );
		$o .= '<article class="overflow-hidden rounded-lg border border-line bg-card">';
		$o .= efbts_thumb( $p->ID, 'h-56 w-full bg-paper ' . ( 'cover' === $fit ? 'object-cover' : 'object-contain' ), get_the_title( $p ) );
		$o .= '<div class="p-6">' . efbts_countdown_html( efbts_meta( $p->ID, 'date' ), '2xl' );
		$o .= '<h3 class="display mt-2 text-2xl">' . esc_html( get_the_title( $p ) ) . '</h3>';
		if ( $s = efbts_meta( $p->ID, 'summary' ) ) $o .= '<p class="mt-2 text-muted">' . esc_html( $s ) . '</p>';
		if ( $v = efbts_meta( $p->ID, 'venue' ) ) $o .= '<p class="mt-3 text-sm font-semibold text-ink">' . esc_html( $v ) . '</p>';
		$o .= '<a class="mt-5 inline-flex font-semibold text-ember" href="' . esc_url( strtok( $events_url, '#' ) . '#' . efbts_event_anchor( $p ) ) . '">' . esc_html( efbts_a( $attrs, 'cardLink' ) ) . '</a>';
		$o .= '</div></article>';
	}
	return $o . '</div></section>';
}

/* ---------- Events page: at-a-glance table ---------- */
function efbts_block_events_table( $attrs ) {
	$events = efbts_get_events();
	if ( ! $events ) return efbts_empty_hint( 'No events yet. Add them under Events.' );
	$o  = '<section class="' . esc_attr( efbts_class( $attrs, 'wrap py-10' ) ) . '" aria-label="At a glance"><div class="overflow-hidden rounded-lg border border-line bg-card">';
	$o .= '<table class="w-full table-fixed text-left text-sm"><caption class="sr-only">Event dates</caption><thead class="bg-foam text-ink"><tr>';
	$o .= '<th class="px-3 py-3 font-semibold sm:px-4">' . esc_html( efbts_a( $attrs, 'colWhen' ) ) . '</th><th class="px-3 py-3 font-semibold sm:px-4">' . esc_html( efbts_a( $attrs, 'colWhat' ) ) . '</th><th class="hidden px-4 py-3 font-semibold sm:table-cell">' . esc_html( efbts_a( $attrs, 'colStatus' ) ) . '</th></tr></thead><tbody>';
	foreach ( $events as $p ) {
		$d = efbts_meta( $p->ID, 'date' );
		$o .= '<tr class="border-t border-line"><td class="px-3 py-3 align-top break-words text-muted sm:px-4"><span class="block">' . esc_html( efbts_event_when( $p ) ) . '</span>';
		$n = efbts_days_until( $d );
		if ( null !== $n && $n >= 0 ) $o .= '<span class="mt-1 block"><span class="text-sm font-bold text-ember" data-countdown="' . esc_attr( $d ) . '"><span data-countdown-days>' . (int) $n . '</span> <span data-countdown-unit data-one="day to go" data-many="days to go">' . ( 1 === $n ? 'day to go' : 'days to go' ) . '</span></span></span>';
		$o .= '</td><td class="px-3 py-3 align-top font-semibold break-words sm:px-4"><a class="underline decoration-line underline-offset-4" href="#' . esc_attr( efbts_event_anchor( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></td>';
		$o .= '<td class="hidden px-4 py-3 align-top text-muted sm:table-cell">' . esc_html( efbts_event_status( $p ) ) . '</td></tr>';
	}
	return $o . '</tbody></table></div></section>';
}

/* ---------- Events page: full details ---------- */
function efbts_block_events_list( $attrs ) {
	$events = efbts_get_events();
	if ( ! $events ) return efbts_empty_hint( 'No events yet. Add them under Events.' );
	$o = '<div class="' . esc_attr( efbts_class( $attrs, 'wrap space-y-8 pb-10' ) ) . '">';
	$i = 0;
	foreach ( $events as $p ) {
		$fit  = efbts_meta( $p->ID, 'fit', 'contain' );
		$flip = ( $i++ % 2 ) ? ' md:order-2' : '';
		$d    = efbts_meta( $p->ID, 'date' );
		$o .= '<div class="space-y-6"><article class="scroll-mt-24 grid items-start gap-8 md:grid-cols-2" id="' . esc_attr( efbts_event_anchor( $p ) ) . '">';
		$o .= efbts_thumb( $p->ID, 'h-56 w-full rounded-lg bg-paper ' . ( 'cover' === $fit ? 'object-cover' : 'object-contain' ) . $flip, get_the_title( $p ) );
		$o .= '<div><p class="eyebrow">' . esc_html( efbts_event_status( $p ) ) . '</p>';
		$o .= '<h2 class="display mt-2 text-2xl sm:text-3xl md:text-4xl">' . esc_html( get_the_title( $p ) ) . '</h2>';
		if ( $cd = efbts_countdown_html( $d, '5xl' ) ) $o .= '<div class="mt-3">' . $cd . '</div>';
		$o .= '<p class="mt-3 font-semibold text-ink">' . esc_html( efbts_event_when( $p ) ) . '</p>';
		if ( $v = efbts_meta( $p->ID, 'venue' ) ) $o .= '<p class="text-muted">' . esc_html( $v ) . '</p>';
		if ( $s = efbts_meta( $p->ID, 'summary' ) ) $o .= '<p class="mt-4 text-lg text-muted">' . esc_html( $s ) . '</p>';
		$lines = array_filter( array_map( 'trim', preg_split( '/\r?\n/', (string) efbts_meta( $p->ID, 'details' ) ) ) );
		if ( $lines ) {
			$o .= '<ul class="mt-4 space-y-2 text-ink">';
			foreach ( $lines as $l ) $o .= '<li class="border-t border-line pt-2">' . esc_html( $l ) . '</li>';
			$o .= '</ul>';
		}
		$btns = '';
		for ( $b = 1; $b <= 3; $b++ ) $btns .= efbts_btn( efbts_meta( $p->ID, "btn{$b}_label" ), efbts_meta( $p->ID, "btn{$b}_url" ), efbts_meta( $p->ID, "btn{$b}_style", 'ember' ) );
		if ( $btns ) $o .= '<div class="mt-6 flex flex-wrap gap-3">' . $btns . '</div>';
		$o .= '</div></article></div>';
	}
	return $o . '</div>';
}

/* ---------- Donate page: short list ---------- */
function efbts_block_events_brief( $attrs ) {
	$events = array_filter( efbts_get_events(), function ( $p ) { return ! efbts_event_is_past( $p ); } );
	if ( ! $events ) return efbts_empty_hint( 'No events yet.' );
	$o  = '<section class="' . esc_attr( efbts_class( $attrs, 'wrap py-10' ) ) . '"><h2 class="display text-2xl sm:text-3xl">' . esc_html( efbts_a( $attrs, 'heading' ) ) . '</h2>';
	$o .= '<ul class="mt-6 divide-y divide-line border-y border-line">';
	$events_url = home_url( '/events/' );
	foreach ( $events as $p ) {
		$o .= '<li class="flex flex-col gap-1 py-4 sm:flex-row sm:items-baseline sm:justify-between"><a class="font-semibold hover:text-ember" href="' . esc_url( $events_url . '#' . efbts_event_anchor( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a><span class="text-sm text-muted">' . esc_html( efbts_event_when( $p ) ) . '</span></li>';
	}
	return $o . '</ul></section>';
}

/* ---------- Milestones ---------- */
function efbts_block_milestones( $attrs ) {
	$items = efbts_ordered( 'efbts_milestone' );
	if ( ! $items ) return efbts_empty_hint( 'No milestones yet. Add them under Milestones.' );
	$timeline = 'timeline' === efbts_a( $attrs, 'variant' );
	$o = '<ol class="' . esc_attr( efbts_class( $attrs, $timeline ? '' : 'mt-3 border-t border-line' ) ) . '">';
	foreach ( $items as $m ) {
		if ( $timeline ) {
			$o .= '<li class="grid grid-cols-[5.25rem_1fr] items-baseline gap-3 border-t border-line py-1.5"><span class="text-sm font-bold text-ember">' . esc_html( get_the_title( $m ) ) . '</span><p class="text-sm leading-snug text-ink">' . esc_html( efbts_meta( $m->ID, 'text' ) ) . '</p></li>';
		} else {
			$o .= '<li class="grid grid-cols-[5.25rem_1fr] items-baseline gap-3 border-b border-line py-1.5"><p class="text-sm font-bold text-ember">' . esc_html( get_the_title( $m ) ) . '</p><p class="text-sm leading-snug">' . esc_html( efbts_meta( $m->ID, 'text' ) ) . '</p></li>';
		}
	}
	return $o . '</ol>';
}

/* ---------- Sponsor logos: 2 across on a phone, 3 across from tablet up ---------- */
function efbts_block_sponsors( $attrs ) {
	$items = efbts_ordered( 'efbts_sponsor' );
	if ( ! $items ) return efbts_empty_hint( 'No sponsors yet. Add them under Sponsors.' );
	$o = '<div class="' . esc_attr( efbts_class( $attrs, 'mt-6' ) ) . '"><ul class="efbts-sponsors grid grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-3">';
	foreach ( $items as $s ) {
		$img = efbts_thumb( $s->ID, 'max-h-16 w-full object-contain', get_the_title( $s ) );
		if ( ! $img ) $img = '<span class="text-sm font-semibold text-center">' . esc_html( get_the_title( $s ) ) . '</span>';
		$url = efbts_meta( $s->ID, 'url' );
		$o .= '<li class="flex h-24 min-w-0 items-center justify-center rounded-lg border border-line bg-paper px-2 sm:px-4">';
		$o .= $url ? '<a class="flex h-full w-full items-center justify-center rounded-md" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . $img . '</a>' : $img;
		$o .= '</li>';
	}
	return $o . '</ul></div>';
}

/* ---------- News ---------- */
function efbts_news_date_label( $p ) {
	$l = efbts_meta( $p->ID, 'date_label' );
	return $l ? $l : get_the_date( 'F Y', $p );
}
function efbts_news_topic( $p ) {
	$t = get_the_terms( $p, 'efbts_news_topic' );
	return ( $t && ! is_wp_error( $t ) ) ? $t[0] : null;
}

function efbts_block_news_list( $attrs ) {
	$items = get_posts( array( 'post_type' => 'efbts_news', 'post_status' => 'publish', 'numberposts' => 50, 'orderby' => 'date', 'order' => 'DESC' ) );
	if ( ! $items ) return efbts_empty_hint( 'No news yet. Add a note under News.' );
	$topics = get_terms( array( 'taxonomy' => 'efbts_news_topic', 'hide_empty' => true, 'orderby' => 'term_id' ) );
	$o  = '<section class="' . esc_attr( efbts_class( $attrs, 'wrap py-12' ) ) . '" data-efbts-news>';
	$o .= '<div class="flex flex-wrap gap-2" aria-label="Filter updates"><button type="button" class="btn btn-navy" data-topic="" aria-pressed="true">' . esc_html( efbts_a( $attrs, 'allLabel' ) ) . '</button>';
	if ( ! is_wp_error( $topics ) ) foreach ( $topics as $t ) $o .= '<button type="button" class="btn btn-line" data-topic="' . esc_attr( $t->slug ) . '" aria-pressed="false">' . esc_html( $t->name ) . '</button>';
	$o .= '</div><div class="mt-6 grid gap-6">';
	foreach ( $items as $p ) {
		$t    = efbts_news_topic( $p );
		$url  = get_permalink( $p );
		$fit  = efbts_meta( $p->ID, 'fit', 'contain' );
		$img  = efbts_thumb( $p->ID, 'h-40 w-full rounded-lg md:col-span-4 md:h-full ' . ( 'cover' === $fit ? 'object-cover' : 'bg-paper object-contain' ), get_the_title( $p ) );
		$o .= '<article class="grid gap-5 border-t border-line pt-8 md:grid-cols-12" data-topic="' . esc_attr( $t ? $t->slug : '' ) . '">' . $img;
		$o .= '<div class="' . ( $img ? 'md:col-span-8' : 'md:col-span-12' ) . '"><p class="text-sm font-semibold text-ember">' . esc_html( $t ? $t->name : '' ) . ( $t ? ' · ' : '' ) . esc_html( efbts_news_date_label( $p ) ) . '</p>';
		$o .= '<h2 class="display mt-2 text-3xl"><a class="hover:text-ember" href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $p ) ) . '</a></h2>';
		if ( has_excerpt( $p ) ) $o .= '<p class="mt-3 text-muted">' . esc_html( get_the_excerpt( $p ) ) . '</p>';
		$o .= '<a class="mt-4 inline-flex font-semibold text-ink underline decoration-line underline-offset-4" href="' . esc_url( $url ) . '">' . esc_html( efbts_a( $attrs, 'readLabel' ) ) . '</a></div></article>';
	}
	$o .= '</div></section>';
	$o .= '<script>(function(){var s=document.currentScript.previousElementSibling;if(!s||!s.matches("[data-efbts-news]"))return;var b=s.querySelectorAll("button[data-topic]"),a=s.querySelectorAll("article[data-topic]");b.forEach(function(x){x.addEventListener("click",function(){var t=x.getAttribute("data-topic");b.forEach(function(y){var on=y===x;y.className="btn "+(on?"btn-navy":"btn-line");y.setAttribute("aria-pressed",on?"true":"false");});a.forEach(function(r){r.hidden=!!t&&r.getAttribute("data-topic")!==t;});});});})();</script>';
	return $o;
}

function efbts_block_news_meta( $attrs, $block = null ) {
	$id = ( $block && isset( $block->context['postId'] ) ) ? (int) $block->context['postId'] : get_the_ID();
	$p  = get_post( $id );
	if ( ! $p || 'efbts_news' !== $p->post_type ) return '<p class="eyebrow">News</p>';
	$t = efbts_news_topic( $p );
	return '<p class="eyebrow">' . esc_html( 'News' . ( $t ? ' · ' . $t->name : '' ) . ' · ' . efbts_news_date_label( $p ) ) . '</p>';
}

/* ---------- Countdown ---------- */
function efbts_block_countdown( $attrs ) {
	$html = efbts_countdown_html( efbts_a( $attrs, 'date' ), '5xl' );
	if ( ! $html ) return efbts_empty_hint( 'The date has passed or is not set (use YYYY-MM-DD).' );
	return '<div class="' . esc_attr( efbts_class( $attrs, 'mt-3' ) ) . '">' . $html . '</div>';
}
