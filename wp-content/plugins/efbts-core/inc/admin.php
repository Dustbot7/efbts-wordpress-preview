<?php
defined( 'ABSPATH' ) || exit;

/* ---------- "Change order" screens (drag or Up/Down, then Save) ---------- */

function efbts_reorder_types() {
	return array(
		'efbts_sponsor'     => array( 'label' => 'Sponsors', 'cap' => 'edit_others_posts' ),
		'efbts_participant' => array( 'label' => 'Gala participants', 'cap' => 'edit_others_efbts_participants' ),
		'efbts_stat'        => array( 'label' => 'Key stats', 'cap' => 'edit_others_posts' ),
		'efbts_timeline'    => array( 'label' => 'History timeline', 'cap' => 'edit_others_posts' ),
	);
}

add_action( 'admin_menu', function () {
	foreach ( efbts_reorder_types() as $type => $t ) {
		add_submenu_page( 'edit.php?post_type=' . $type, 'Change order: ' . $t['label'], 'Change order', $t['cap'], 'efbts-order-' . $type, function () use ( $type, $t ) {
			efbts_render_reorder_page( $type, $t );
		} );
	}
	add_submenu_page( 'edit.php?post_type=efbts_participant', 'Gala ballot settings and results', 'Settings & results', 'manage_efbts_ballot', 'efbts-ballot', 'efbts_render_ballot_admin' );
	add_options_page( 'EFBTS contact form', 'EFBTS contact form', 'manage_options', 'efbts-contact', 'efbts_render_contact_settings' );
} );

function efbts_render_reorder_page( $type, $t ) {
	if ( ! current_user_can( $t['cap'] ) ) wp_die( 'Not allowed.' );
	$saved = false;
	if ( isset( $_POST['efbts_order'] ) && check_admin_referer( 'efbts_reorder_' . $type ) ) {
		$ids = array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['efbts_order'] ) ) ) );
		foreach ( $ids as $i => $id ) {
			if ( $id && get_post_type( $id ) === $type ) {
				wp_update_post( array( 'ID' => $id, 'menu_order' => $i + 1 ) );
			}
		}
		$saved = true;
	}
	wp_enqueue_script( 'jquery-ui-sortable' );
	$items = get_posts( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'pending', 'private' ), 'posts_per_page' => -1, 'orderby' => array( 'menu_order' => 'ASC', 'date' => 'ASC' ) ) );
	?>
	<div class="wrap">
		<h1>Change order: <?php echo esc_html( $t['label'] ); ?></h1>
		<?php if ( $saved ) : ?><div class="notice notice-success"><p>Order saved. The website now shows them in this order.</p></div><?php endif; ?>
		<p>Drag a row, or use the Up and Down buttons. Then click <strong>Save order</strong>. The first row shows first on the website.</p>
		<ul id="efbts-sortable" style="max-width:640px">
			<?php foreach ( $items as $p ) : ?>
			<li data-id="<?php echo (int) $p->ID; ?>" style="display:flex;align-items:center;gap:10px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:8px 10px;margin:0 0 6px;cursor:move">
				<span class="dashicons dashicons-menu" aria-hidden="true"></span>
				<?php echo get_the_post_thumbnail( $p->ID, array( 40, 40 ), array( 'style' => 'max-height:36px;width:auto' ) ); ?>
				<strong style="flex:1"><?php echo esc_html( get_the_title( $p ) ); ?><?php echo 'publish' !== $p->post_status ? ' <em>(' . esc_html( $p->post_status ) . ')</em>' : ''; ?></strong>
				<button type="button" class="button efbts-up">Up</button>
				<button type="button" class="button efbts-down">Down</button>
			</li>
			<?php endforeach; ?>
		</ul>
		<form method="post">
			<?php wp_nonce_field( 'efbts_reorder_' . $type ); ?>
			<input type="hidden" name="efbts_order" id="efbts-order-field" value="">
			<?php submit_button( 'Save order' ); ?>
		</form>
	</div>
	<script>
	jQuery( function ( $ ) {
		var $list = $( '#efbts-sortable' );
		function sync() { $( '#efbts-order-field' ).val( $list.children().map( function () { return $( this ).data( 'id' ); } ).get().join( ',' ) ); }
		$list.sortable( { update: sync } );
		$list.on( 'click', '.efbts-up', function () { var li = $( this ).closest( 'li' ); li.prev().before( li ); sync(); } );
		$list.on( 'click', '.efbts-down', function () { var li = $( this ).closest( 'li' ); li.next().after( li ); sync(); } );
		sync();
	} );
	</script>
	<?php
}

/* ---------- Ballot settings & results ---------- */

function efbts_render_ballot_admin() {
	if ( ! current_user_can( 'manage_efbts_ballot' ) ) wp_die( 'Not allowed.' );
	$s = efbts_ballot_settings();
	$msg = '';
	if ( isset( $_POST['efbts_ballot_save'] ) && check_admin_referer( 'efbts_ballot_admin' ) ) {
		$s['open']         = empty( $_POST['open'] ) ? '0' : '1';
		$s['show_results'] = empty( $_POST['show_results'] ) ? '0' : '1';
		$s['heading']      = sanitize_text_field( wp_unslash( $_POST['heading'] ?? '' ) );
		$s['intro']        = sanitize_textarea_field( wp_unslash( $_POST['intro'] ?? '' ) );
		update_option( 'efbts_ballot', $s );
		$msg = 'Settings saved.';
	}
	if ( isset( $_POST['efbts_ballot_newround'] ) && check_admin_referer( 'efbts_ballot_admin' ) ) {
		$s['round'] = 'round-' . gmdate( 'Ymd-His' );
		update_option( 'efbts_ballot', $s );
		$msg = 'A new voting round has started. Earlier votes are kept in the database but no longer count.';
	}
	$st = efbts_ballot_standings();
	?>
	<div class="wrap">
		<h1>Gala ballot: settings and results</h1>
		<?php if ( $msg ) : ?><div class="notice notice-success"><p><?php echo esc_html( $msg ); ?></p></div><?php endif; ?>
		<p>To add a person: <a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=efbts_participant' ) ); ?>">Gala ballot → Add participant</a>. To remove one, move them to the Trash. Their points already received stay in the results below, marked "no longer on ballot".</p>
		<form method="post">
			<?php wp_nonce_field( 'efbts_ballot_admin' ); ?>
			<table class="form-table" role="presentation">
				<tr><th>Voting open</th><td><label><input type="checkbox" name="open" value="1" <?php checked( $s['open'], '1' ); ?>> Guests can send a ranking</label></td></tr>
				<tr><th>Show standings on the website</th><td><label><input type="checkbox" name="show_results" value="1" <?php checked( $s['show_results'], '1' ); ?>> Yes</label></td></tr>
				<tr><th><label for="heading">Ballot heading</label></th><td><input class="large-text" id="heading" name="heading" value="<?php echo esc_attr( $s['heading'] ); ?>"></td></tr>
				<tr><th><label for="intro">Instructions</label></th><td><textarea class="large-text" rows="3" id="intro" name="intro"><?php echo esc_textarea( $s['intro'] ); ?></textarea></td></tr>
			</table>
			<?php submit_button( 'Save settings', 'primary', 'efbts_ballot_save' ); ?>
			<h2>Results (round: <?php echo esc_html( $st['round'] ); ?>, <?php echo (int) $st['votes']; ?> rankings)</h2>
			<table class="widefat striped" style="max-width:720px">
				<thead><tr><th>Place</th><th>Name</th><th>Points</th><th>1st-place votes</th></tr></thead>
				<tbody>
				<?php foreach ( $st['standings'] as $i => $r ) : ?>
					<tr><td><?php echo (int) $i + 1; ?></td><td><?php echo esc_html( $r['name'] ); ?><?php echo $r['removed'] ? ' <em>(no longer on ballot)</em>' : ''; ?></td><td><?php echo (int) $r['points']; ?></td><td><?php echo (int) $r['firsts']; ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<h2>Next year</h2>
			<p>Start a fresh count for a new gala. Old votes are not deleted.</p>
			<?php submit_button( 'Start a new voting round', 'secondary', 'efbts_ballot_newround', true, array( 'onclick' => "return confirm('Start a new round? Current standings will reset to zero on the website.');" ) ); ?>
		</form>
	</div>
	<?php
}

function efbts_render_contact_settings() {
	if ( isset( $_POST['efbts_contact_to'] ) && check_admin_referer( 'efbts_contact_settings' ) ) {
		update_option( 'efbts_contact_to', sanitize_email( wp_unslash( $_POST['efbts_contact_to'] ) ) );
		echo '<div class="notice notice-success"><p>Saved.</p></div>';
	}
	?>
	<div class="wrap"><h1>EFBTS contact form</h1>
	<form method="post"><?php wp_nonce_field( 'efbts_contact_settings' ); ?>
	<p><label>Send contact form messages to <input type="email" class="regular-text" name="efbts_contact_to" value="<?php echo esc_attr( get_option( 'efbts_contact_to', 'info@efbts.ca' ) ); ?>"></label></p>
	<p class="description">Every message is also saved under <strong>Messages</strong> in the dashboard menu.</p>
	<?php submit_button(); ?></form></div>
	<?php
}

/* ---------- Dashboard "How do I…" panel for volunteers ---------- */

add_action( 'wp_dashboard_setup', function () {
	wp_add_dashboard_widget( 'efbts_help', 'EFBTS website: how do I…', function () {
		$l = function ( $path, $text ) { return '<a href="' . esc_url( admin_url( $path ) ) . '">' . esc_html( $text ) . '</a>'; };
		echo '<ul style="list-style:disc;padding-left:18px;line-height:1.7">';
		echo '<li>Change an event date: ' . $l( 'edit.php?post_type=efbts_event', 'Events' ) . ' → click the event → <em>Event details → Date</em> → Update.</li>';
		echo '<li>Post news: ' . $l( 'post-new.php', 'Posts → Add New Post' ) . ' → write → Publish.</li>';
		echo '<li>Swap a sponsor: ' . $l( 'edit.php?post_type=efbts_sponsor', 'Sponsors' ) . ' → click the sponsor → change name, logo or link → Update. Order: ' . $l( 'edit.php?post_type=efbts_sponsor&page=efbts-order-efbts_sponsor', 'Sponsors → Change order' ) . '.</li>';
		if ( current_user_can( 'create_efbts_participants' ) ) {
			echo '<li>Add a gala participant: ' . $l( 'post-new.php?post_type=efbts_participant', 'Gala ballot → Add participant' ) . ' → name, note, photo → Publish.</li>';
		}
		echo '<li>Change page words (Home, About, Camp…): ' . $l( 'edit.php?post_type=page', 'Pages' ) . ' → click the page → click the text and type → Save.</li>';
		echo '<li>Numbers on the home page: ' . $l( 'edit.php?post_type=efbts_stat', 'Key stats' ) . '. History: ' . $l( 'edit.php?post_type=efbts_timeline', 'History timeline' ) . '.</li>';
		echo '<li>Donate buttons used on many pages: ' . $l( 'edit.php?post_type=wp_block', 'Patterns' ) . ' → "Donate call to action".</li>';
		echo '<li>Change the Facebook or Instagram icon links: ' . $l( 'options-general.php?page=efbts-social', 'Settings → EFBTS social links' ) . '.</li>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<li>Add a team member who can upload documents: ' . $l( 'admin.php?page=efbts-members', 'Members' ) . ' → Add a member. They sign in at the website’s <a href="' . esc_url( efbts_members_url() ) . '">Members page</a>.</li>';
		}
		echo '</ul>';
	} );
} );

/* Keep the dashboard calm for volunteers: Comments are not used on this site. */
add_action( 'admin_menu', function () { remove_menu_page( 'edit-comments.php' ); }, 99 );
add_filter( 'comments_open', '__return_false', 20 );
add_filter( 'pings_open', '__return_false', 20 );
