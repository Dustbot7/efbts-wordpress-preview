<?php
defined( 'ABSPATH' ) || exit;

/*
 * Gala ranking ballot.
 * - Guests rank every participant 1..N. 1st gets N points, last gets 1.
 * - Votes live in two custom tables. Each vote row stores participant ID *and* a
 *   name snapshot, so totals survive a participant being deleted later.
 * - One ranking per browser per voting round, enforced server-side by a unique
 *   (round, token_hash) index. The token lives in a cookie + localStorage.
 */

function efbts_votes_table() { global $wpdb; return $wpdb->prefix . 'efbts_votes'; }
function efbts_vote_items_table() { global $wpdb; return $wpdb->prefix . 'efbts_vote_items'; }

function efbts_ballot_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$votes   = efbts_votes_table();
	$items   = efbts_vote_items_table();
	dbDelta( "CREATE TABLE $votes (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		round varchar(64) NOT NULL,
		token_hash char(64) NOT NULL,
		ip_hash char(64) NOT NULL DEFAULT '',
		ballot_size int(11) NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY round_token (round,token_hash)
	) $charset;" );
	dbDelta( "CREATE TABLE $items (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		vote_id bigint(20) unsigned NOT NULL,
		participant_id bigint(20) unsigned NOT NULL,
		participant_name varchar(200) NOT NULL DEFAULT '',
		rank_position int(11) NOT NULL,
		points int(11) NOT NULL,
		PRIMARY KEY  (id),
		KEY vote_id (vote_id),
		KEY participant_id (participant_id)
	) $charset;" );
}

function efbts_ballot_settings() {
	$defaults = array(
		'open'          => '1',
		'show_results'  => '1',
		'heading'       => 'Rank the Turn Up The Heat firefighters',
		'intro'         => 'Tap people in the order you would rank them. Your first tap is 1st. Use Up, Down and Remove to fix the order, then save your ranking. One ranking per phone or browser.',
		'round'         => 'round-1',
	);
	return wp_parse_args( (array) get_option( 'efbts_ballot', array() ), $defaults );
}

function efbts_ballot_participants() {
	$out = array();
	foreach ( efbts_ordered_posts( 'efbts_participant' ) as $p ) {
		$img = get_the_post_thumbnail_url( $p->ID, 'thumbnail' );
		$out[] = array(
			'id'    => $p->ID,
			'name'  => get_the_title( $p ),
			'note'  => efbts_meta( $p->ID, 'efbts_participant_note' ),
			'photo' => $img ? $img : '',
		);
	}
	return $out;
}

/** Live standings for a round. Deleted participants keep their points under their saved name. */
function efbts_ballot_standings( $round = null ) {
	global $wpdb;
	$settings = efbts_ballot_settings();
	$round    = $round ? $round : $settings['round'];
	$votes    = efbts_votes_table();
	$items    = efbts_vote_items_table();
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT i.participant_id AS pid, MAX(i.participant_name) AS snap, SUM(i.points) AS points, COUNT(i.id) AS ballots,
		        SUM(CASE WHEN i.rank_position = 1 THEN 1 ELSE 0 END) AS firsts
		 FROM $items i INNER JOIN $votes v ON v.id = i.vote_id
		 WHERE v.round = %s GROUP BY i.participant_id",
		$round
	), ARRAY_A );
	$by_id = array();
	foreach ( (array) $rows as $r ) {
		$by_id[ (int) $r['pid'] ] = $r;
	}
	$list = array();
	$pos  = 0;
	foreach ( efbts_ballot_participants() as $p ) {
		$r = isset( $by_id[ $p['id'] ] ) ? $by_id[ $p['id'] ] : null;
		$list[] = array( 'id' => $p['id'], 'name' => $p['name'], 'points' => $r ? (int) $r['points'] : 0, 'firsts' => $r ? (int) $r['firsts'] : 0, 'removed' => false, 'pos' => $pos++ );
		unset( $by_id[ $p['id'] ] );
	}
	foreach ( $by_id as $pid => $r ) { // participants no longer on the ballot
		$list[] = array( 'id' => $pid, 'name' => $r['snap'], 'points' => (int) $r['points'], 'firsts' => (int) $r['firsts'], 'removed' => true, 'pos' => 100000 + $pid );
	}
	usort( $list, function ( $a, $b ) {
		if ( $a['points'] !== $b['points'] ) return $b['points'] - $a['points'];
		if ( $a['firsts'] !== $b['firsts'] ) return $b['firsts'] - $a['firsts'];
		return $a['pos'] - $b['pos']; // ties keep ballot order
	} );
	foreach ( $list as &$row ) { unset( $row['pos'] ); }
	unset( $row );
	$total_votes = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $votes WHERE round = %s", $round ) );
	return array( 'round' => $round, 'votes' => $total_votes, 'standings' => $list );
}

/* ---------------- REST API ---------------- */

add_action( 'rest_api_init', function () {
	register_rest_route( 'efbts/v1', '/ballot', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function () {
			$s = efbts_ballot_settings();
			$st = efbts_ballot_standings();
			return array(
				'open'         => '1' === $s['open'],
				'participants' => efbts_ballot_participants(),
				'standings'    => '1' === $s['show_results'] ? $st['standings'] : array(),
				'votes'        => $st['votes'],
				'hasVoted'     => efbts_ballot_token_has_voted( efbts_ballot_request_token( null ) ),
			);
		},
	) );
	register_rest_route( 'efbts/v1', '/ballot/vote', array(
		'methods'             => 'POST',
		'callback'            => 'efbts_ballot_rest_vote',
		'permission_callback' => function ( WP_REST_Request $req ) {
			$nonce = (string) $req->get_param( 'nonce' );
			if ( ! $nonce || ! wp_verify_nonce( $nonce, 'efbts_vote' ) ) {
				return new WP_Error( 'efbts_bad_nonce', 'This page has expired. Please refresh and try again.', array( 'status' => 403 ) );
			}
			return true;
		},
		'args' => array(
			'ranking' => array( 'required' => true, 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
			'token'   => array( 'required' => false, 'type' => 'string' ),
			'nonce'   => array( 'required' => true, 'type' => 'string' ),
		),
	) );
} );

function efbts_ballot_client_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
}

/** Prefer the cookie token (set by the server on first vote / by JS), fall back to the posted one. */
function efbts_ballot_request_token( $posted ) {
	$cookie = isset( $_COOKIE['efbts_ballot_token'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['efbts_ballot_token'] ) ) : '';
	$token  = $cookie ? $cookie : (string) $posted;
	return preg_match( '/^[A-Za-z0-9\-]{16,64}$/', $token ) ? $token : '';
}

function efbts_ballot_token_hash( $token ) {
	return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
}

function efbts_ballot_token_has_voted( $token ) {
	global $wpdb;
	if ( ! $token ) return false;
	$s = efbts_ballot_settings();
	$t = efbts_votes_table();
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE round = %s AND token_hash = %s", $s['round'], efbts_ballot_token_hash( $token ) ) );
}

/**
 * Fixed-window rate limits. Gala guests often share one venue Wi-Fi address, so the
 * per-IP limit is generous; the per-browser-token limit stops one device hammering.
 */
function efbts_ballot_rate_limited( $token ) {
	$checks = array(
		'efbts_rl_ip_' . md5( efbts_ballot_client_ip() ) => (int) apply_filters( 'efbts_ballot_rate_limit_ip', 120 ),
	);
	if ( $token ) {
		$checks[ 'efbts_rl_tk_' . md5( $token ) ] = (int) apply_filters( 'efbts_ballot_rate_limit_token', 6 );
	}
	foreach ( $checks as $key => $limit ) {
		if ( (int) get_transient( $key ) >= $limit ) {
			return true;
		}
	}
	foreach ( $checks as $key => $limit ) {
		set_transient( $key, (int) get_transient( $key ) + 1, 5 * MINUTE_IN_SECONDS );
	}
	return false;
}

function efbts_ballot_rest_vote( WP_REST_Request $req ) {
	global $wpdb;
	$s = efbts_ballot_settings();
	if ( '1' !== $s['open'] ) {
		return new WP_Error( 'efbts_closed', 'Voting is closed.', array( 'status' => 403 ) );
	}
	$token = efbts_ballot_request_token( $req->get_param( 'token' ) );
	if ( efbts_ballot_rate_limited( $token ) ) {
		return new WP_Error( 'efbts_rate_limited', 'Too many tries. Please wait a few minutes and try again.', array( 'status' => 429 ) );
	}
	if ( ! $token ) {
		return new WP_Error( 'efbts_no_token', 'Your browser blocked the voting cookie. Please allow cookies and try again.', array( 'status' => 400 ) );
	}
	$hash = efbts_ballot_token_hash( $token );

	$ranking = array_map( 'intval', (array) $req->get_param( 'ranking' ) );
	$current = efbts_ballot_participants();
	$ids     = wp_list_pluck( $current, 'id' );
	$names   = wp_list_pluck( $current, 'name', 'id' );
	$sorted_r = $ranking; sort( $sorted_r );
	$sorted_i = $ids;     sort( $sorted_i );
	if ( count( $ranking ) !== count( array_unique( $ranking ) ) || $sorted_r !== $sorted_i ) {
		return new WP_Error( 'efbts_incomplete', 'Please rank every person on the ballot exactly once. The ballot may have changed; refresh and try again.', array( 'status' => 400, 'expected' => count( $ids ) ) );
	}

	$votes = efbts_votes_table();
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $votes WHERE round = %s AND token_hash = %s", $s['round'], $hash ) ) ) {
		$st = efbts_ballot_standings();
		return new WP_REST_Response( array( 'code' => 'already_voted', 'message' => 'This browser has already sent a ranking.', 'standings' => $st['standings'], 'votes' => $st['votes'] ), 409 );
	}

	$n  = count( $ranking );
	$ok = $wpdb->insert( $votes, array(
		'round'       => $s['round'],
		'token_hash'  => $hash,
		'ip_hash'     => hash_hmac( 'sha256', efbts_ballot_client_ip(), wp_salt( 'nonce' ) ),
		'ballot_size' => $n,
		'created_at'  => current_time( 'mysql', true ),
	) );
	if ( ! $ok ) { // unique index caught a race
		$st = efbts_ballot_standings();
		return new WP_REST_Response( array( 'code' => 'already_voted', 'message' => 'This browser has already sent a ranking.', 'standings' => $st['standings'], 'votes' => $st['votes'] ), 409 );
	}
	$vote_id = (int) $wpdb->insert_id;
	foreach ( $ranking as $i => $pid ) {
		$wpdb->insert( efbts_vote_items_table(), array(
			'vote_id'          => $vote_id,
			'participant_id'   => $pid,
			'participant_name' => $names[ $pid ],
			'rank_position'    => $i + 1,
			'points'           => $n - $i, // 1st = N points ... last = 1
		) );
	}
	if ( ! headers_sent() ) {
		setcookie( 'efbts_ballot_token', $token, array( 'expires' => time() + YEAR_IN_SECONDS, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'samesite' => 'Lax', 'secure' => is_ssl(), 'httponly' => false ) );
	}
	$st = efbts_ballot_standings();
	return new WP_REST_Response( array( 'code' => 'saved', 'message' => 'Vote saved!', 'ballotSize' => $n, 'standings' => $st['standings'], 'votes' => $st['votes'] ), 201 );
}

/* ---------------- Front-end rendering ---------------- */

function efbts_render_standings_html( $standings, $votes ) {
	$max = 0;
	foreach ( $standings as $r ) $max = max( $max, $r['points'] );
	$h = '<ol class="efbts-standings__list">';
	foreach ( $standings as $i => $r ) {
		$pct = $max > 0 ? round( 100 * $r['points'] / $max ) : 0;
		$h .= '<li class="efbts-standings__row' . ( $r['removed'] ? ' is-removed' : '' ) . '">'
			. '<span class="efbts-standings__place">' . ( $i + 1 ) . '</span>'
			. '<span class="efbts-standings__name">' . esc_html( $r['name'] ) . ( $r['removed'] ? ' <em>(no longer on ballot)</em>' : '' ) . '</span>'
			. '<span class="efbts-standings__bar" aria-hidden="true"><span style="width:' . (int) $pct . '%"></span></span>'
			. '<span class="efbts-standings__pts">' . (int) $r['points'] . ' pts</span></li>';
	}
	$h .= '</ol><p class="efbts-standings__count">' . sprintf( _n( '%s ranking received', '%s rankings received', $votes, 'efbts-core' ), number_format_i18n( $votes ) ) . '</p>';
	return $h;
}

function efbts_render_ballot( $attrs = array() ) {
	$s    = efbts_ballot_settings();
	$ppl  = efbts_ballot_participants();
	$st   = efbts_ballot_standings();
	$show = '1' === $s['show_results'];
	wp_enqueue_script( 'efbts-ballot' );

	$config = array(
		'endpoint' => esc_url_raw( rest_url( 'efbts/v1/ballot/vote' ) ),
		'nonce'    => wp_create_nonce( 'efbts_vote' ),
		'restNonce'=> wp_create_nonce( 'wp_rest' ),
		'round'    => $s['round'],
		'open'     => '1' === $s['open'],
		'showResults' => $show,
		'participants' => $ppl,
	);
	ob_start();
	?>
	<section class="efbts-ballot" id="gala-ballot" aria-labelledby="efbts-ballot-h" data-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
		<div class="efbts-ballot__head">
			<p class="efbts-kicker">Gala ranking</p>
			<h3 id="efbts-ballot-h" class="efbts-ballot__title"><?php echo esc_html( $s['heading'] ); ?></h3>
			<p class="efbts-ballot__intro"><?php echo esc_html( $s['intro'] ); ?></p>
		</div>
		<?php if ( empty( $ppl ) ) : ?>
			<p class="efbts-ballot__empty">The ballot will open once participants are added.</p>
		<?php elseif ( '1' !== $s['open'] ) : ?>
			<p class="efbts-ballot__empty">Voting is closed.</p>
		<?php else : ?>
		<div class="efbts-ballot__app" data-state="ranking">
			<div class="efbts-ballot__ranked">
				<h4 class="efbts-ballot__sub">Your ranking <span class="efbts-ballot__progress" aria-live="polite">0 of <?php echo count( $ppl ); ?> ranked</span></h4>
				<ol class="efbts-ballot__ranklist" aria-label="Your ranking"></ol>
				<p class="efbts-ballot__hint efbts-ballot__hint--empty">Nobody ranked yet. Tap a name below to make them 1st.</p>
			</div>
			<div class="efbts-ballot__pool">
				<h4 class="efbts-ballot__sub">Tap to add next</h4>
				<ul class="efbts-ballot__poollist" aria-label="Not ranked yet">
				<?php foreach ( $ppl as $p ) : ?>
					<li><button type="button" class="efbts-chip" data-id="<?php echo (int) $p['id']; ?>">
						<?php if ( $p['photo'] ) : ?><img src="<?php echo esc_url( $p['photo'] ); ?>" alt="" loading="lazy"><?php else : ?><span class="efbts-chip__initial" aria-hidden="true"><?php echo esc_html( mb_substr( $p['name'], 0, 1 ) ); ?></span><?php endif; ?>
						<span class="efbts-chip__text"><span class="efbts-chip__name"><?php echo esc_html( $p['name'] ); ?></span><?php if ( $p['note'] ) : ?><span class="efbts-chip__note"><?php echo esc_html( $p['note'] ); ?></span><?php endif; ?></span>
						<span class="efbts-chip__add" aria-hidden="true">+</span>
					</button></li>
				<?php endforeach; ?>
				</ul>
			</div>
			<div class="efbts-ballot__submitbar">
				<button type="button" class="efbts-btn efbts-btn--ember efbts-ballot__submit" disabled>Rank everyone to save</button>
				<button type="button" class="efbts-btn efbts-btn--ghost efbts-ballot__reset">Start over</button>
				<p class="efbts-ballot__error" role="alert" hidden></p>
			</div>
		</div>
		<div class="efbts-ballot__done" hidden>
			<p class="efbts-ballot__thanks"><strong>Thanks, your ranking is saved.</strong> One ranking per browser.</p>
		</div>
		<?php endif; ?>
		<?php if ( $show && ! empty( $ppl ) ) : ?>
		<div class="efbts-standings" aria-live="polite">
			<h4 class="efbts-ballot__sub">Live standings</h4>
			<div class="efbts-standings__body"><?php echo efbts_render_standings_html( $st['standings'], $st['votes'] ); // phpcs:ignore ?></div>
			<p class="efbts-standings__how">Points: 1st place on a ranking earns <?php echo count( $ppl ); ?> points, 2nd earns <?php echo max( 0, count( $ppl ) - 1 ); ?>, and so on down to 1 point for last.</p>
		</div>
		<?php endif; ?>
		<dialog class="efbts-modal" aria-labelledby="efbts-modal-h">
			<div class="efbts-modal__inner">
				<p class="efbts-modal__icon" aria-hidden="true">✓</p>
				<h3 id="efbts-modal-h" class="efbts-modal__title">Vote saved!</h3>
				<p class="efbts-modal__lede">Here are the live standings.</p>
				<div class="efbts-modal__standings"></div>
				<button type="button" class="efbts-btn efbts-btn--ember efbts-modal__close">Close</button>
			</div>
		</dialog>
	</section>
	<?php
	return ob_get_clean();
}
