<?php
/**
 * Content types.
 *   Editors + administrators: Events, Sponsors, Milestones, News (+ News topics).
 *   Administrators only:      Vote participants, Team office uploads, Contact messages.
 * Each type has its own capability names, so an Editor cannot open the admin-only screens even by typing the URL.
 */
defined( 'ABSPATH' ) || exit;

function efbts_type_caps() {
	return array(
		'efbts_event'       => array( 'efbts_event', 'efbts_events', array( 'administrator', 'editor' ) ),
		'efbts_sponsor'     => array( 'efbts_sponsor', 'efbts_sponsors', array( 'administrator', 'editor' ) ),
		'efbts_milestone'   => array( 'efbts_milestone', 'efbts_milestones', array( 'administrator', 'editor' ) ),
		'efbts_news'        => array( 'efbts_news_item', 'efbts_news_items', array( 'administrator', 'editor' ) ),
		'efbts_participant' => array( 'efbts_participant', 'efbts_participants', array( 'administrator' ) ),
		'efbts_document'    => array( 'efbts_document', 'efbts_documents', array( 'administrator' ) ),
		'efbts_message'     => array( 'efbts_message', 'efbts_messages', array( 'administrator' ) ),
	);
}

function efbts_register_post_types() {
	$caps = efbts_type_caps();
	$base = function ( $type, $args ) use ( $caps ) {
		$defaults = array(
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => true,
			'show_in_rest'        => false,
			'exclude_from_search' => true,
			'publicly_queryable'  => false,
			'has_archive'         => false,
			'rewrite'             => false,
			'map_meta_cap'        => true,
			'capability_type'     => array( $caps[ $type ][0], $caps[ $type ][1] ),
			'hierarchical'        => false,
		);
		register_post_type( $type, array_merge( $defaults, $args ) );
	};

	$base( 'efbts_event', array(
		'labels'        => array( 'name' => 'Events', 'singular_name' => 'Event', 'add_new' => 'Add event', 'add_new_item' => 'Add an event', 'edit_item' => 'Edit event', 'all_items' => 'All events', 'menu_name' => 'Events' ),
		'menu_icon'     => 'dashicons-calendar-alt',
		'menu_position' => 21,
		'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
	) );
	$base( 'efbts_sponsor', array(
		'labels'        => array( 'name' => 'Sponsors', 'singular_name' => 'Sponsor', 'add_new' => 'Add sponsor', 'add_new_item' => 'Add a sponsor', 'edit_item' => 'Edit sponsor', 'all_items' => 'All sponsors', 'featured_image' => 'Logo', 'set_featured_image' => 'Set logo', 'remove_featured_image' => 'Remove logo', 'use_featured_image' => 'Use as logo' ),
		'menu_icon'     => 'dashicons-heart',
		'menu_position' => 22,
		'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
	) );
	$base( 'efbts_milestone', array(
		'labels'        => array( 'name' => 'Milestones', 'singular_name' => 'Milestone', 'add_new' => 'Add milestone', 'add_new_item' => 'Add a milestone', 'edit_item' => 'Edit milestone', 'all_items' => 'All milestones' ),
		'menu_icon'     => 'dashicons-flag',
		'menu_position' => 23,
		'supports'      => array( 'title', 'page-attributes' ),
	) );
	$base( 'efbts_news', array(
		'labels'             => array( 'name' => 'News', 'singular_name' => 'News note', 'add_new' => 'Add news', 'add_new_item' => 'Add a news note', 'edit_item' => 'Edit news note', 'all_items' => 'All news', 'menu_name' => 'News' ),
		'public'             => true,
		'publicly_queryable' => true,
		'exclude_from_search'=> false,
		'show_in_rest'       => true,
		'rewrite'            => array( 'slug' => 'news', 'with_front' => false ),
		'menu_icon'          => 'dashicons-megaphone',
		'menu_position'      => 24,
		'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ),
		'taxonomies'         => array( 'efbts_news_topic' ),
	) );
	$base( 'efbts_participant', array(
		'labels'        => array( 'name' => 'Vote participants', 'singular_name' => 'Vote participant', 'add_new' => 'Add participant', 'add_new_item' => 'Add a vote participant', 'edit_item' => 'Edit participant', 'all_items' => 'Participants', 'menu_name' => 'Vote', 'featured_image' => 'Photo (optional)', 'set_featured_image' => 'Set photo', 'remove_featured_image' => 'Remove photo', 'use_featured_image' => 'Use as photo' ),
		'menu_icon'     => 'dashicons-awards',
		'menu_position' => 26,
		'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
	) );
	$base( 'efbts_document', array(
		'labels'        => array( 'name' => 'Team office uploads', 'singular_name' => 'Team office upload', 'all_items' => 'Uploads', 'menu_name' => 'Team office', 'edit_item' => 'Edit upload' ),
		'menu_icon'     => 'dashicons-lock',
		'menu_position' => 27,
		'supports'      => array( 'title' ),
		'capabilities'  => array( 'create_posts' => 'do_not_allow' ),
	) );
	$base( 'efbts_message', array(
		'labels'        => array( 'name' => 'Contact messages', 'singular_name' => 'Contact message', 'all_items' => 'Messages', 'menu_name' => 'Messages', 'edit_item' => 'Message' ),
		'menu_icon'     => 'dashicons-email',
		'menu_position' => 28,
		'supports'      => array( 'title' ),
		'capabilities'  => array( 'create_posts' => 'do_not_allow' ),
	) );

	register_taxonomy( 'efbts_news_topic', 'efbts_news', array(
		'labels'            => array( 'name' => 'News topics', 'singular_name' => 'Topic', 'menu_name' => 'Topics' ),
		'public'            => false,
		'show_ui'           => true,
		'show_in_rest'      => true,
		'show_admin_column' => true,
		'hierarchical'      => true,
		'rewrite'           => false,
		'capabilities'      => array( 'manage_terms' => 'edit_efbts_news_items', 'edit_terms' => 'edit_efbts_news_items', 'delete_terms' => 'edit_efbts_news_items', 'assign_terms' => 'edit_efbts_news_items' ),
	) );

	register_post_meta( 'efbts_news', '_efbts_date_label', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'auth_callback' => function () { return current_user_can( 'edit_efbts_news_items' ); } ) );
}
add_action( 'init', 'efbts_register_post_types', 5 );

/** Grant the per-type capabilities to the right roles. */
function efbts_grant_caps() {
	$verbs = array( 'edit_%s', 'edit_others_%s', 'publish_%s', 'read_private_%s', 'delete_%s', 'delete_private_%s', 'delete_published_%s', 'delete_others_%s', 'edit_private_%s', 'edit_published_%s' );
	foreach ( efbts_type_caps() as $type => $def ) {
		list( , $plural, $roles ) = $def;
		foreach ( array( 'administrator', 'editor', 'author', 'contributor' ) as $rname ) {
			$role = get_role( $rname );
			if ( ! $role ) continue;
			$allowed = in_array( $rname, $roles, true );
			foreach ( $verbs as $v ) {
				$cap = sprintf( $v, $plural );
				if ( $allowed && ! $role->has_cap( $cap ) ) $role->add_cap( $cap );
				if ( ! $allowed && $role->has_cap( $cap ) ) $role->remove_cap( $cap );
			}
		}
	}
	// Site buttons & links + calendar/page buttons: editors and admins.
	foreach ( array( 'administrator', 'editor' ) as $rname ) {
		$role = get_role( $rname );
		if ( $role && ! $role->has_cap( 'efbts_edit_site_links' ) ) $role->add_cap( 'efbts_edit_site_links' );
	}
	// Team office + vote management: administrators only.
	$admin = get_role( 'administrator' );
	foreach ( array( 'efbts_manage_vote', 'efbts_manage_office' ) as $cap ) {
		if ( $admin && ! $admin->has_cap( $cap ) ) $admin->add_cap( $cap );
		$ed = get_role( 'editor' );
		if ( $ed && $ed->has_cap( $cap ) ) $ed->remove_cap( $cap );
	}
}

add_filter( 'enter_title_here', function ( $text, $post ) {
	$map = array(
		'efbts_event'       => 'Event name, e.g. Turn Up the Heat Gala',
		'efbts_sponsor'     => 'Sponsor name (also used as the logo’s description)',
		'efbts_milestone'   => 'Year or years, e.g. 1977 or 1977–1983',
		'efbts_participant' => 'Name as it should be read out',
		'efbts_news'        => 'Headline',
	);
	return isset( $map[ $post->post_type ] ) ? $map[ $post->post_type ] : $text;
}, 10, 2 );

/** Ordered list helpers. */
function efbts_ordered( $type, $extra = array() ) {
	return get_posts( array_merge( array(
		'post_type'        => $type,
		'post_status'      => 'publish',
		'numberposts'      => -1,
		'orderby'          => array( 'menu_order' => 'ASC', 'date' => 'ASC' ),
		'suppress_filters' => false,
	), $extra ) );
}

/**
 * Events in display order: upcoming dated events (soonest first), then events without a date (by "Order"),
 * then past dated events (most recent first).
 */
function efbts_get_events( $only_home = false ) {
	$all = efbts_ordered( 'efbts_event' );
	$up = $undated = $past = array();
	foreach ( $all as $p ) {
		if ( $only_home && ! efbts_meta( $p->ID, 'on_home' ) ) continue;
		$d = efbts_meta( $p->ID, 'date' );
		$n = efbts_days_until( $d );
		if ( null === $n ) $undated[] = $p;
		elseif ( $n >= 0 ) $up[] = $p;
		else $past[] = $p;
	}
	usort( $up, function ( $a, $b ) { return strcmp( efbts_meta( $a->ID, 'date' ), efbts_meta( $b->ID, 'date' ) ); } );
	usort( $past, function ( $a, $b ) { return strcmp( efbts_meta( $b->ID, 'date' ), efbts_meta( $a->ID, 'date' ) ); } );
	if ( $only_home ) return array_merge( $up, $undated );
	return array_merge( $up, $undated, $past );
}

function efbts_event_anchor( $p ) {
	$a = efbts_meta( $p->ID, 'anchor' );
	return $a ? sanitize_title( $a ) : $p->post_name;
}

function efbts_event_is_past( $p ) {
	$n = efbts_days_until( efbts_meta( $p->ID, 'date' ) );
	return null !== $n && $n < 0;
}

function efbts_event_status( $p ) {
	if ( efbts_event_is_past( $p ) ) return 'Past';
	return efbts_meta( $p->ID, 'kind', efbts_meta( $p->ID, 'date' ) ? 'Upcoming' : 'Ongoing' );
}

function efbts_event_when( $p ) {
	$d = efbts_meta( $p->ID, 'date' );
	return $d ? efbts_date_long( $d ) : efbts_meta( $p->ID, 'when' );
}
