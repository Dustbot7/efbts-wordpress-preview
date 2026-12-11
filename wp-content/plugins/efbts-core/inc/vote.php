<?php
/**
 * VOTE — a ranking ballot at /vote.
 *
 * - Participants are the "Vote" items in wp-admin (administrators only): a name and an optional photo.
 * - Guests tap their 1st, 2nd … up to 10th (or up to the number of participants if fewer than 10).
 * - Points: 1st = 10, 2nd = 9 … 10th = 1.
 * - One ranking per email address, per round. The email is proved with a 6-digit code, and the database
 *   enforces it with a UNIQUE key on (round, email hash). Email addresses are stored only as a keyed hash.
 */
defined( 'ABSPATH' ) || exit;

function efbts_ballots_table() {
	global $wpdb;
	return $wpdb->prefix . 'efbts_ballots';
}

function efbts_vote_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$t = efbts_ballots_table();
	$c = $wpdb->get_charset_collate();
	dbDelta( "CREATE TABLE {$t} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		round varchar(40) NOT NULL DEFAULT '1',
		email_hash char(64) NOT NULL,
		ranking text NOT NULL,
		created datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY round_email (round,email_hash)
	) {$c};" );
	if ( false === get_option( 'efbts_vote' ) ) add_option( 'efbts_vote', array( 'round' => '1', 'open' => 1, 'closed_text' => 'Voting is closed. Thank you to everyone who voted.' ) );
}

function efbts_vote_settings() {
	return wp_parse_args( get_option( 'efbts_vote', array() ), array( 'round' => '1', 'open' => 1, 'closed_text' => 'Voting is closed. Thank you to everyone who voted.' ) );
}

function efbts_email_hash( $email ) {
	return hash_hmac( 'sha256', strtolower( trim( $email ) ), wp_salt( 'auth' ) . '|efbts-vote' );
}

function efbts_vote_participants() {
	$out  = array();
	$seen = array();
	foreach ( efbts_ordered( 'efbts_participant' ) as $p ) {
		$label = trim( get_the_title( $p ) );
		$key   = strtolower( $label );
		if ( '' === $label || isset( $seen[ $key ] ) ) continue;
		$seen[ $key ] = 1;
		$img = get_the_post_thumbnail_url( $p, 'medium_large' );
		$out[] = array( 'id' => (int) $p->ID, 'label' => html_entity_decode( $label, ENT_QUOTES, 'UTF-8' ), 'image' => $img ? $img : '' );
	}
	return $out;
}

function efbts_vote_places( $n ) {
	return min( 10, (int) $n );
}

/** Live standings for the current round. */
function efbts_vote_results( $participants = null ) {
	global $wpdb;
	$participants = null === $participants ? efbts_vote_participants() : $participants;
	$s     = efbts_vote_settings();
	$rows  = $wpdb->get_col( $wpdb->prepare( 'SELECT ranking FROM ' . efbts_ballots_table() . ' WHERE round = %s', $s['round'] ) );
	$score = array();
	foreach ( $participants as $p ) $score[ $p['id'] ] = 0;
	foreach ( (array) $rows as $r ) {
		$order = json_decode( $r, true );
		if ( ! is_array( $order ) ) continue;
		foreach ( array_values( $order ) as $i => $id ) {
			if ( $i < 10 && isset( $score[ (int) $id ] ) ) $score[ (int) $id ] += 10 - $i;
		}
	}
	$res = array();
	foreach ( $participants as $idx => $p ) $res[] = $p + array( 'points' => $score[ $p['id'] ], '_i' => $idx );
	usort( $res, function ( $a, $b ) { return $b['points'] - $a['points'] ?: $a['_i'] - $b['_i']; } );
	foreach ( $res as &$r ) unset( $r['_i'] );
	return array( 'results' => $res, 'ballots' => count( (array) $rows ) );
}

function efbts_vote_state() {
	$p = efbts_vote_participants();
	$r = efbts_vote_results( $p );
	$s = efbts_vote_settings();
	return array(
		'participants' => $p,
		'places'       => efbts_vote_places( count( $p ) ),
		'results'      => $r['results'],
		'ballots'      => $r['ballots'],
		'open'         => (bool) $s['open'],
		'closedText'   => $s['closed_text'],
	);
}

function efbts_vote_has_voted( $email ) {
	global $wpdb;
	$s = efbts_vote_settings();
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . efbts_ballots_table() . ' WHERE round = %s AND email_hash = %s', $s['round'], efbts_email_hash( $email ) ) );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'efbts/v1', '/vote', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function () {
			$r = rest_ensure_response( efbts_vote_state() );
			$r->header( 'Cache-Control', 'no-store' );
			return $r;
		},
	) );
	register_rest_route( 'efbts/v1', '/vote/code', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( WP_REST_Request $req ) {
			$s = efbts_vote_settings();
			if ( ! $s['open'] ) return new WP_Error( 'closed', $s['closed_text'], array( 'status' => 403 ) );
			$email = strtolower( trim( (string) $req->get_param( 'email' ) ) );
			if ( ! is_email( $email ) ) return new WP_Error( 'email', 'Enter a valid email address.', array( 'status' => 400 ) );
			if ( efbts_vote_has_voted( $email ) ) return new WP_Error( 'voted', 'That email has already voted. One vote per email.', array( 'status' => 409 ) );
			$r = efbts_send_code( 'vote', $email, 'Your voting code', 'Here is the code to save your ranking on ' . get_bloginfo( 'name' ) . '.' );
			if ( ! $r['ok'] ) return new WP_Error( 'code', $r['error'], array( 'status' => 429 ) );
			return array( 'mailed' => $r['mailed'], 'previewCode' => $r['preview'] );
		},
	) );
	register_rest_route( 'efbts/v1', '/vote/submit', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => 'efbts_vote_submit',
	) );
} );

function efbts_vote_submit( WP_REST_Request $req ) {
	global $wpdb;
	$s = efbts_vote_settings();
	if ( ! $s['open'] ) return new WP_Error( 'closed', $s['closed_text'], array( 'status' => 403 ) );
	if ( ! efbts_rate_ok( 'votesubmit|' . efbts_client_ip(), 60, HOUR_IN_SECONDS ) ) return new WP_Error( 'busy', 'Too many tries. Wait a few minutes.', array( 'status' => 429 ) );

	$email = strtolower( trim( (string) $req->get_param( 'email' ) ) );
	$order = array_map( 'intval', (array) $req->get_param( 'order' ) );
	$parts = efbts_vote_participants();
	$ids   = wp_list_pluck( $parts, 'id' );
	$k     = efbts_vote_places( count( $parts ) );
	if ( ! $k ) return new WP_Error( 'empty', 'No one is on the ballot yet.', array( 'status' => 400 ) );
	if ( count( $order ) !== $k || count( array_unique( $order ) ) !== $k || array_diff( $order, $ids ) ) {
		return new WP_Error( 'order', 'Pick your 1st to ' . efbts_ordinal( $k ) . ' before saving. The ballot may have changed — reload the page.', array( 'status' => 400 ) );
	}
	if ( ! is_email( $email ) ) return new WP_Error( 'email', 'Enter a valid email address.', array( 'status' => 400 ) );
	if ( efbts_vote_has_voted( $email ) ) return new WP_Error( 'voted', 'That email has already voted. One vote per email.', array( 'status' => 409 ) );
	$ok = efbts_check_code( 'vote', $email, $req->get_param( 'code' ) );
	if ( true !== $ok ) return new WP_Error( 'code', $ok, array( 'status' => 400 ) );

	$suppress = $wpdb->suppress_errors( true );
	$ins = $wpdb->insert( efbts_ballots_table(), array(
		'round'      => $s['round'],
		'email_hash' => efbts_email_hash( $email ),
		'ranking'    => wp_json_encode( array_values( $order ) ),
		'created'    => current_time( 'mysql', true ),
	), array( '%s', '%s', '%s', '%s' ) );
	$wpdb->suppress_errors( $suppress );
	if ( ! $ins ) return new WP_Error( 'voted', 'That email has already voted. One vote per email.', array( 'status' => 409 ) );

	return array_merge( efbts_vote_state(), array( 'saved' => true, 'mine' => array_values( $order ) ) );
}

function efbts_ordinal( $n ) {
	$t = $n % 10; $h = $n % 100;
	if ( 1 === $t && 11 !== $h ) return $n . 'st';
	if ( 2 === $t && 12 !== $h ) return $n . 'nd';
	if ( 3 === $t && 13 !== $h ) return $n . 'rd';
	return $n . 'th';
}

/** The /vote block. Server renders the empty state; assets/vote.js builds the ballot. */
function efbts_block_vote( $attrs ) {
	$state = efbts_vote_state();
	wp_enqueue_script( 'efbts-vote', EFBTS_CORE_URL . 'assets/vote.js', array(), EFBTS_CORE_VERSION, true );
	$cfg = array(
		'api'     => esc_url_raw( rest_url( 'efbts/v1/vote' ) ),
		'empty'   => efbts_a( $attrs, 'empty' ),
		'eyebrow' => efbts_a( $attrs, 'eyebrow' ),
		'preview' => efbts_preview_codes(),
	);
	$o  = '<section id="gala-vote" class="' . esc_attr( efbts_class( $attrs, 'efbts-vote scroll-mt-24' ) ) . '" data-config="' . esc_attr( wp_json_encode( $cfg ) ) . '" data-state="' . esc_attr( wp_json_encode( $state ) ) . '">';
	if ( ! $state['participants'] ) $o .= '<p class="text-muted" data-vote-empty>' . esc_html( $cfg['empty'] ) . '</p>';
	else $o .= '<p class="text-muted" data-vote-loading>Loading the board…</p><noscript><p class="text-muted">Voting needs JavaScript turned on.</p></noscript>';
	$o .= '</section>';
	if ( current_user_can( 'efbts_manage_vote' ) && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		$o .= '<div class="mt-8 border-t border-line pt-4"><a class="text-sm font-semibold text-muted underline decoration-line underline-offset-4" href="' . esc_url( admin_url( 'edit.php?post_type=efbts_participant' ) ) . '">Manage the ballot (administrators)</a></div>';
	}
	return $o;
}

/* ---------- Admin: results and settings (administrators only) ---------- */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=efbts_participant', 'Vote results and settings', 'Results & settings', 'efbts_manage_vote', 'efbts-vote', 'efbts_vote_admin_page' );
} );

function efbts_vote_admin_page() {
	if ( ! current_user_can( 'efbts_manage_vote' ) ) wp_die( 'Sorry, only administrators can open this page.' );
	global $wpdb;
	$s   = efbts_vote_settings();
	$msg = '';
	if ( isset( $_POST['efbts_vote_action'] ) && check_admin_referer( 'efbts_vote_admin' ) ) {
		$a = sanitize_key( $_POST['efbts_vote_action'] );
		if ( 'save' === $a ) {
			$s['open']        = empty( $_POST['open'] ) ? 0 : 1;
			$s['closed_text'] = sanitize_text_field( wp_unslash( $_POST['closed_text'] ?? '' ) );
			$msg = 'Settings saved.';
		}
		if ( 'new_round' === $a ) {
			$s['round'] = (string) time();
			$msg = 'A new round has started. Standings are back to zero; earlier ballots are kept but no longer counted.';
		}
		if ( 'clear' === $a && ! empty( $_POST['confirm'] ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . efbts_ballots_table() . ' WHERE round = %s', $s['round'] ) );
			$msg = 'All ballots in this round were deleted.';
		}
		update_option( 'efbts_vote', $s );
	}
	$state = efbts_vote_state();
	echo '<div class="wrap"><h1>Vote results and settings</h1>';
	if ( $msg ) echo '<div class="notice notice-success"><p>' . esc_html( $msg ) . '</p></div>';
	echo '<p>The ballot is at <a href="' . esc_url( home_url( '/vote/' ) ) . '" target="_blank">' . esc_html( home_url( '/vote/' ) ) . '</a>. Guests rank their top ' . (int) max( 1, $state['places'] ) . '. 1st = 10 points, 2nd = 9 … 10th = 1. One ranking per verified email.</p>';
	echo '<h2>Standings (' . (int) $state['ballots'] . ' ' . ( 1 === $state['ballots'] ? 'ballot' : 'ballots' ) . ')</h2>';
	if ( ! $state['results'] ) echo '<p>No one is on the ballot yet. <a href="' . esc_url( admin_url( 'post-new.php?post_type=efbts_participant' ) ) . '">Add a participant</a>.</p>';
	else {
		echo '<table class="widefat striped" style="max-width:40rem"><thead><tr><th>#</th><th>Name</th><th>Points</th></tr></thead><tbody>';
		foreach ( $state['results'] as $i => $r ) echo '<tr><td>' . ( $i + 1 ) . '</td><td>' . esc_html( $r['label'] ) . '</td><td>' . (int) $r['points'] . '</td></tr>';
		echo '</tbody></table>';
	}
	echo '<form method="post" style="margin-top:2rem">';
	wp_nonce_field( 'efbts_vote_admin' );
	echo '<h2>Settings</h2><p><label><input type="checkbox" name="open" value="1"' . checked( $s['open'], 1, false ) . '> Voting is open</label></p>';
	echo '<p><label>Message when voting is closed<br><input type="text" class="large-text" name="closed_text" value="' . esc_attr( $s['closed_text'] ) . '"></label></p>';
	echo '<p><button class="button button-primary" name="efbts_vote_action" value="save">Save settings</button></p></form>';
	echo '<form method="post" style="margin-top:2rem">';
	wp_nonce_field( 'efbts_vote_admin' );
	echo '<h2>Start over</h2><p>Start a new round (for a new year) — standings go back to zero and everyone can vote again. Earlier ballots stay in the database but are not counted.</p>';
	echo '<p><button class="button" name="efbts_vote_action" value="new_round" onclick="return confirm(\'Start a new round? Standings go back to zero.\')">Start a new round</button></p></form>';
	echo '<form method="post">';
	wp_nonce_field( 'efbts_vote_admin' );
	echo '<p><label><input type="checkbox" name="confirm" value="1"> I understand this cannot be undone</label> <button class="button button-link-delete" name="efbts_vote_action" value="clear">Delete all ballots in this round</button></p></form></div>';
}
