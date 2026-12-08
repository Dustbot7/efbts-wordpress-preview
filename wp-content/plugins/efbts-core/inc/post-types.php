<?php
defined( 'ABSPATH' ) || exit;

/**
 * Custom post types. Simple types use the classic form screen (labelled fields)
 * so a volunteer sees plain boxes instead of the full block editor.
 */
function efbts_register_post_types() {
	$common = array(
		'public'             => false,
		'show_ui'            => true,
		'show_in_menu'       => true,
		'show_in_rest'       => false,
		'publicly_queryable' => false,
		'exclude_from_search'=> true,
		'has_archive'        => false,
		'rewrite'            => false,
	);

	register_post_type( 'efbts_event', array_merge( $common, array(
		'labels' => array(
			'name'               => 'Events',
			'singular_name'      => 'Event',
			'add_new'            => 'Add event',
			'add_new_item'       => 'Add a new event',
			'edit_item'          => 'Edit event',
			'all_items'          => 'All events',
			'featured_image'     => 'Poster image',
			'set_featured_image' => 'Choose poster image',
			'remove_featured_image' => 'Remove poster image',
			'use_featured_image' => 'Use as poster',
			'not_found'          => 'No events yet.',
		),
		'menu_icon'     => 'dashicons-calendar-alt',
		'menu_position' => 5,
		'supports'      => array( 'title', 'editor', 'thumbnail', 'revisions' ),
	) ) );

	register_post_type( 'efbts_sponsor', array_merge( $common, array(
		'labels' => array(
			'name'               => 'Sponsors',
			'singular_name'      => 'Sponsor',
			'add_new'            => 'Add sponsor',
			'add_new_item'       => 'Add a new sponsor',
			'edit_item'          => 'Edit sponsor',
			'all_items'          => 'All sponsors',
			'featured_image'     => 'Sponsor logo',
			'set_featured_image' => 'Choose logo',
			'remove_featured_image' => 'Remove logo',
			'use_featured_image' => 'Use as logo',
		),
		'menu_icon'     => 'dashicons-heart',
		'menu_position' => 6,
		'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
	) ) );

	register_post_type( 'efbts_stat', array_merge( $common, array(
		'labels' => array(
			'name'          => 'Key stats',
			'singular_name' => 'Stat',
			'add_new'       => 'Add stat',
			'add_new_item'  => 'Add a new stat',
			'edit_item'     => 'Edit stat',
			'all_items'     => 'All stats',
		),
		'menu_icon'     => 'dashicons-chart-bar',
		'menu_position' => 7,
		'supports'      => array( 'title', 'page-attributes' ),
	) ) );

	register_post_type( 'efbts_timeline', array_merge( $common, array(
		'labels' => array(
			'name'          => 'History timeline',
			'menu_name'     => 'History timeline',
			'singular_name' => 'Timeline entry',
			'add_new'       => 'Add entry',
			'add_new_item'  => 'Add a timeline entry',
			'edit_item'     => 'Edit timeline entry',
			'all_items'     => 'All entries',
		),
		'menu_icon'     => 'dashicons-backup',
		'menu_position' => 8,
		'supports'      => array( 'title', 'page-attributes' ),
	) ) );

	register_post_type( 'efbts_participant', array_merge( $common, array(
		'labels' => array(
			'name'               => 'Gala ballot',
			'menu_name'          => 'Gala ballot',
			'singular_name'      => 'Gala participant',
			'add_new'            => 'Add participant',
			'add_new_item'       => 'Add a gala participant',
			'edit_item'          => 'Edit participant',
			'all_items'          => 'Participants',
			'featured_image'     => 'Photo',
			'set_featured_image' => 'Choose photo',
			'remove_featured_image' => 'Remove photo',
			'use_featured_image' => 'Use as photo',
		),
		'menu_icon'       => 'dashicons-awards',
		'menu_position'   => 9,
		'supports'        => array( 'title', 'thumbnail', 'page-attributes' ),
		// Only Editors and Administrators get these capabilities (see efbts_grant_caps).
		'capability_type' => array( 'efbts_participant', 'efbts_participants' ),
		'map_meta_cap'    => true,
	) ) );

	register_post_type( 'efbts_message', array(
		'labels' => array(
			'name'          => 'Contact messages',
			'menu_name'     => 'Messages',
			'singular_name' => 'Message',
			'edit_item'     => 'Message',
			'all_items'     => 'All messages',
		),
		'public'        => false,
		'show_ui'       => true,
		'show_in_rest'  => false,
		'menu_icon'     => 'dashicons-email-alt',
		'menu_position' => 26,
		'supports'      => array( 'title', 'editor' ),
		'capability_type' => 'post',
		'capabilities'  => array( 'create_posts' => 'do_not_allow' ),
		'map_meta_cap'  => true,
	) );
}
add_action( 'init', 'efbts_register_post_types' );

/** Editors and Administrators manage the ballot; nobody else can. */
function efbts_grant_caps() {
	$caps = array(
		'edit_efbts_participant', 'read_efbts_participant', 'delete_efbts_participant',
		'edit_efbts_participants', 'edit_others_efbts_participants', 'publish_efbts_participants',
		'read_private_efbts_participants', 'delete_efbts_participants', 'delete_private_efbts_participants',
		'delete_published_efbts_participants', 'delete_others_efbts_participants',
		'edit_private_efbts_participants', 'edit_published_efbts_participants', 'create_efbts_participants',
		'manage_efbts_ballot',
	);
	foreach ( array( 'administrator', 'editor' ) as $role_name ) {
		$role = get_role( $role_name );
		if ( ! $role ) {
			continue;
		}
		foreach ( $caps as $cap ) {
			if ( ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
	}
}

/** Placeholder text in the title box so the form explains itself. */
add_filter( 'enter_title_here', function ( $text, $post ) {
	switch ( $post->post_type ) {
		case 'efbts_event':       return 'Event name, e.g. Turn Up The Heat Gala';
		case 'efbts_sponsor':     return 'Sponsor name';
		case 'efbts_stat':        return 'The big number, e.g. 10,000+';
		case 'efbts_timeline':    return 'What happened, e.g. First Alberta Burn Camp';
		case 'efbts_participant': return 'Participant name';
	}
	return $text;
}, 10, 2 );

/** Helpers used by blocks. */
function efbts_meta( $post_id, $key, $default = '' ) {
	$v = get_post_meta( $post_id, $key, true );
	return ( '' === $v || null === $v ) ? $default : $v;
}

/** Published events, dated ones first (soonest first), undated ones last in menu order. */
function efbts_get_events( $args = array() ) {
	$args = wp_parse_args( $args, array( 'upcoming_only' => false, 'limit' => -1 ) );
	$posts = get_posts( array(
		'post_type'      => 'efbts_event',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => array( 'menu_order' => 'ASC', 'title' => 'ASC' ),
	) );
	$today = current_time( 'Y-m-d' );
	$dated = array();
	$undated = array();
	foreach ( $posts as $p ) {
		$d = efbts_meta( $p->ID, 'efbts_event_date' );
		if ( $d ) {
			if ( $args['upcoming_only'] && $d < $today ) {
				continue;
			}
			$dated[] = $p;
		} else {
			$undated[] = $p;
		}
	}
	usort( $dated, function ( $a, $b ) {
		return strcmp( efbts_meta( $a->ID, 'efbts_event_date' ), efbts_meta( $b->ID, 'efbts_event_date' ) );
	} );
	$all = array_merge( $dated, $undated );
	if ( $args['limit'] > 0 ) {
		$all = array_slice( $all, 0, $args['limit'] );
	}
	return $all;
}

function efbts_event_date_label( $post_id, $format = 'l, F j, Y' ) {
	$d    = efbts_meta( $post_id, 'efbts_event_date' );
	$note = efbts_meta( $post_id, 'efbts_event_date_note' );
	if ( $d ) {
		$ts = strtotime( $d . ' 12:00:00' );
		return $ts ? date_i18n( $format, $ts ) : $d;
	}
	return $note ? $note : 'Date to be announced';
}

function efbts_ordered_posts( $type ) {
	return get_posts( array(
		'post_type'      => $type,
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'ASC' ),
	) );
}
