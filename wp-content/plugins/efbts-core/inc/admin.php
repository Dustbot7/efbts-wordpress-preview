<?php
/**
 * wp-admin for a volunteer: "Site buttons & links", "Change order" screens, the "How to edit" guide,
 * a Dashboard box pointing to it, and hiding things this site does not use (Posts, Comments).
 */
defined( 'ABSPATH' ) || exit;

/* ---------- Hide what the site does not use ---------- */
add_action( 'admin_menu', function () {
	remove_menu_page( 'edit.php' );
	remove_menu_page( 'edit-comments.php' );
}, 999 );
add_action( 'admin_bar_menu', function ( $bar ) {
	$bar->remove_node( 'new-post' );
	$bar->remove_node( 'comments' );
}, 999 );
add_filter( 'comments_open', '__return_false', 20 );
add_filter( 'pings_open', '__return_false', 20 );

/* ---------- Site buttons & links ---------- */
function efbts_site_fields() {
	return array(
		'brand_name'       => array( 'Site name (large, in the header)', '' ),
		'brand_tagline'    => array( 'Line under the name', '' ),
		'footer_brand'     => array( 'Short name in the footer', '' ),
		'donate_label'     => array( 'Header donate button: text', '' ),
		'donate_url'       => array( 'Donate link (header, footer, phone bar)', 'The online donation form. Used everywhere a Donate button appears in the header and footer.' ),
		'donate_bar_label' => array( 'Phone donate bar: text', 'The bar fixed to the bottom of the screen on phones.' ),
		'give_label'       => array( 'Phone menu button: text', '' ),
		'give_url'         => array( 'Phone menu button: link', '' ),
		'facebook_url'     => array( 'Facebook link', '' ),
		'instagram_url'    => array( 'Instagram link', '' ),
		'copyright'        => array( 'Footer copyright line', '{year} becomes the current year.' ),
	);
}

add_action( 'admin_menu', function () {
	add_menu_page( 'Site buttons & links', 'Site buttons & links', 'efbts_edit_site_links', 'efbts-site', 'efbts_site_page', 'dashicons-admin-links', 3 );
	add_menu_page( 'How to edit this site', 'How to edit', 'edit_pages', 'efbts-how-to', 'efbts_how_to_page', 'dashicons-sos', 2 );
	foreach ( array(
		'efbts_event'       => array( 'edit_efbts_events', 'events' ),
		'efbts_sponsor'     => array( 'edit_efbts_sponsors', 'sponsors' ),
		'efbts_milestone'   => array( 'edit_efbts_milestones', 'milestones' ),
		'efbts_participant' => array( 'efbts_manage_vote', 'participants' ),
	) as $type => $c ) {
		add_submenu_page( 'edit.php?post_type=' . $type, 'Change order', 'Change order', $c[0], 'efbts-order-' . $type, function () use ( $type, $c ) { efbts_order_page( $type, $c[0], $c[1] ); } );
	}
} );

function efbts_site_page() {
	if ( ! current_user_can( 'efbts_edit_site_links' ) ) wp_die( 'Sorry, you are not allowed to open this page.' );
	$fields = efbts_site_fields();
	$saved  = get_option( 'efbts_site', array() );
	$saved  = is_array( $saved ) ? $saved : array();
	if ( isset( $_POST['efbts_site_save'] ) && check_admin_referer( 'efbts_site' ) ) {
		foreach ( $fields as $k => $f ) {
			$v = isset( $_POST[ $k ] ) ? trim( wp_unslash( $_POST[ $k ] ) ) : '';
			$saved[ $k ] = ( false !== strpos( $k, '_url' ) ) ? ( 0 === strpos( $v, '/' ) ? sanitize_text_field( $v ) : esc_url_raw( $v ) ) : sanitize_text_field( $v );
		}
		update_option( 'efbts_site', $saved );
		echo '<div class="notice notice-success"><p>Saved. Changes show on every page straight away.</p></div>';
	}
	$defaults = function_exists( 'efbts_site_defaults' ) ? efbts_site_defaults() : array();
	echo '<div class="wrap"><h1>Site buttons &amp; links</h1><p>These appear on every page (header, phone menu, phone donate bar, footer). Leave a box empty to use the original wording shown in grey.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'efbts_site' );
	echo '<table class="form-table" role="presentation">';
	foreach ( $fields as $k => $f ) {
		$v = isset( $saved[ $k ] ) ? $saved[ $k ] : '';
		echo '<tr><th scope="row"><label for="efbts-' . esc_attr( $k ) . '">' . esc_html( $f[0] ) . '</label></th><td><input class="large-text" id="efbts-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '" placeholder="' . esc_attr( isset( $defaults[ $k ] ) ? $defaults[ $k ] : '' ) . '">';
		if ( $f[1] ) echo '<p class="description">' . esc_html( $f[1] ) . '</p>';
		echo '</td></tr>';
	}
	echo '</table><p class="description">The menu items themselves are under Appearance → Menus (administrators). Buttons inside a page (for example the calendar order buttons) are edited on that page: click the button, change the text, and use the link icon to change where it goes.</p>';
	echo '<p><button class="button button-primary" name="efbts_site_save" value="1">Save changes</button></p></form></div>';
}

/* ---------- Drag-and-drop order ---------- */
function efbts_order_page( $type, $cap, $noun ) {
	if ( ! current_user_can( $cap ) ) wp_die( 'Sorry, you are not allowed to open this page.' );
	if ( isset( $_POST['efbts_order'] ) && check_admin_referer( 'efbts_order_' . $type ) ) {
		$ids = array_filter( array_map( 'intval', explode( ',', sanitize_text_field( wp_unslash( $_POST['efbts_order'] ) ) ) ) );
		foreach ( array_values( $ids ) as $i => $id ) {
			if ( get_post_type( $id ) === $type && current_user_can( 'edit_post', $id ) ) wp_update_post( array( 'ID' => $id, 'menu_order' => $i + 1 ) );
		}
		echo '<div class="notice notice-success"><p>Order saved.</p></div>';
	}
	$items = efbts_ordered( $type, array( 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ) ) );
	$obj   = get_post_type_object( $type );
	echo '<div class="wrap"><h1>Change the order of ' . esc_html( strtolower( $obj->labels->name ) ) . '</h1>';
	if ( 'efbts_event' === $type ) echo '<p>Events with a date are always listed by date. This order is used for events without a date (like the calendar and the truck pull), which come after the dated ones.</p>';
	echo '<p>Drag the rows, or use the ↑ ↓ buttons, then press <strong>Save order</strong>.</p>';
	if ( ! $items ) echo '<p>No ' . esc_html( $noun ) . ' yet.</p>';
	echo '<form method="post" id="efbts-order-form">';
	wp_nonce_field( 'efbts_order_' . $type );
	echo '<ol id="efbts-order" style="max-width:40rem;padding:0;margin:1rem 0;list-style:none">';
	foreach ( $items as $p ) {
		$thumb = get_the_post_thumbnail( $p, array( 60, 40 ), array( 'style' => 'max-height:40px;width:auto;vertical-align:middle;margin-right:8px' ) );
		echo '<li data-id="' . (int) $p->ID . '" style="display:flex;align-items:center;gap:8px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;padding:8px 10px;margin-bottom:6px;cursor:move"><span class="dashicons dashicons-menu" aria-hidden="true"></span>' . $thumb . '<span style="flex:1">' . esc_html( get_the_title( $p ) ) . ( 'publish' !== $p->post_status ? ' <em>(' . esc_html( $p->post_status ) . ')</em>' : '' ) . '</span><button type="button" class="button button-small efbts-up" aria-label="Move up">↑</button><button type="button" class="button button-small efbts-down" aria-label="Move down">↓</button></li>';
	}
	echo '</ol><input type="hidden" name="efbts_order" id="efbts-order-input"><p><button class="button button-primary">Save order</button></p></form></div>';
	?>
<script>
jQuery(function ($) {
	var $l = $('#efbts-order');
	if ($.fn.sortable) $l.sortable({ axis: 'y' });
	$l.on('click', '.efbts-up', function () { var li = $(this).closest('li'); li.prev().before(li); });
	$l.on('click', '.efbts-down', function () { var li = $(this).closest('li'); li.next().after(li); });
	$('#efbts-order-form').on('submit', function () { $('#efbts-order-input').val($l.children().map(function () { return $(this).data('id'); }).get().join(',')); });
});
</script>
	<?php
}
add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( false !== strpos( $hook, 'efbts-order-' ) ) wp_enqueue_script( 'jquery-ui-sortable' );
} );

/* ---------- How to edit ---------- */
function efbts_how_to_page() {
	$admin = current_user_can( 'efbts_manage_vote' );
	$home  = get_page_by_path( 'home' );
	$home_id = (int) get_option( 'page_on_front' );
	$link = function ( $url, $text ) { return '<a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a>'; };
	echo '<div class="wrap efbts-howto" style="max-width:52rem"><h1>How to edit this site</h1>';
	echo '<p style="font-size:15px">Everything you see on the website is edited here. Words and pictures on a page are changed in the page itself. Repeating things — events, sponsor logos, milestones and news — each have their own list in the menu on the left.</p>';

	echo '<h2>1. Change the line on the home page</h2><ol>';
	echo '<li>Go to ' . $link( $home_id ? admin_url( 'post.php?post=' . $home_id . '&action=edit' ) : admin_url( 'edit.php?post_type=page' ), 'Pages → Home' ) . '.</li>';
	echo '<li>Click the big heading (“Burn care, funded by the generous donations.”) or the sentence under it and type.</li>';
	echo '<li>To change a button, click it and type the new words. Click the link icon in the small toolbar to change where it goes.</li>';
	echo '<li>Press <strong>Save</strong> (top right). The site updates straight away.</li></ol>';

	echo '<h2>2. Add an event</h2><ol>';
	echo '<li>Go to ' . $link( admin_url( 'post-new.php?post_type=efbts_event' ), 'Events → Add event' ) . '.</li>';
	echo '<li>Type the name. Fill in <em>Date</em> (the “days to go” countdown is automatic), <em>Where</em>, a short description and the details (one per line).</li>';
	echo '<li>Buttons: type the button text, the link (a web address, a page like /vote/, or an email address), and pick a colour. Leave a button empty to hide it.</li>';
	echo '<li>Set the poster or photo with <strong>Featured image</strong> on the right. Tick “Show a card on the home page” if it belongs there.</li>';
	echo '<li>Press <strong>Publish</strong>. It appears on the Events page and, if ticked, the home page. Past events stay listed as “Past”; move them to the Trash when you no longer want them.</li></ol>';

	echo '<h2>3. Swap a sponsor logo</h2><ol>';
	echo '<li>Go to ' . $link( admin_url( 'edit.php?post_type=efbts_sponsor' ), 'Sponsors' ) . '.</li>';
	echo '<li>To replace a logo, open the sponsor, click the logo on the right, pick or upload the new one, and press <strong>Update</strong>. Change the link in the “Sponsor link” box.</li>';
	echo '<li>To add one, press <strong>Add sponsor</strong>. To remove one, hover over it in the list and click <strong>Trash</strong>.</li>';
	echo '<li>To move logos around, use ' . $link( admin_url( 'edit.php?post_type=efbts_sponsor&page=efbts-order-efbts_sponsor' ), 'Sponsors → Change order' ) . '. Logos show 3 across on a computer and 2 across on a phone.</li></ol>';

	echo '<h2>4. Post news</h2><ol>';
	echo '<li>Go to ' . $link( admin_url( 'post-new.php?post_type=efbts_news' ), 'News → Add news' ) . '.</li>';
	echo '<li>Type the headline and the story. On the right, pick a <em>Topic</em> (Care, Events or Community), write a one-line <em>Excerpt</em> for the News list, and set a <em>Featured image</em> if you have one.</li>';
	echo '<li>Optional: in “News list settings” at the bottom, type the date to show (for example “2026 season”).</li>';
	echo '<li>Press <strong>Publish</strong>. The newest note is first on the News page.</li></ol>';

	echo '<h2>5. Add a vote participant <span style="font-weight:400;font-size:13px">(administrators only)</span></h2>';
	if ( $admin ) {
		echo '<ol><li>Go to ' . $link( admin_url( 'post-new.php?post_type=efbts_participant' ), 'Vote → Add participant' ) . '.</li>';
		echo '<li>Type the name as it should be read out. Add a photo with <strong>Set photo</strong> (optional — the first letter is shown without one).</li>';
		echo '<li>Press <strong>Publish</strong>. The person appears on ' . $link( home_url( '/vote/' ), 'the Vote page' ) . ' straight away.</li>';
		echo '<li>Order: ' . $link( admin_url( 'edit.php?post_type=efbts_participant&page=efbts-order-efbts_participant' ), 'Vote → Change order' ) . '. Results, opening/closing the vote and starting a new year: ' . $link( admin_url( 'edit.php?post_type=efbts_participant&page=efbts-vote' ), 'Vote → Results & settings' ) . '.</li></ol>';
		echo '<p>Guests tap their 1st to 10th (or fewer if there are fewer than 10 people). 1st gets 10 points, 10th gets 1. Each email address can save one ranking; it is checked with a code sent to that address.</p>';
	} else {
		echo '<p>Only an administrator can add or remove people on the ballot. Ask an administrator if someone needs to be added.</p>';
	}

	echo '<h2>Other things</h2><ul style="list-style:disc;padding-left:1.5rem">';
	echo '<li><strong>Donate button, Facebook and Instagram links, footer line:</strong> ' . $link( admin_url( 'admin.php?page=efbts-site' ), 'Site buttons & links' ) . '.</li>';
	echo '<li><strong>Calendar page buttons</strong> (“Order the calendar”, “Order the ABC’s book”, “Shop”): open ' . $link( admin_url( 'edit.php?post_type=page' ), 'Pages → Calendar' ) . ', click a button to change its words, and use the link icon to change where it goes. Use the “Open in new tab” switch in the link box if needed.</li>';
	echo '<li><strong>Milestones:</strong> ' . $link( admin_url( 'edit.php?post_type=efbts_milestone' ), 'Milestones' ) . ' — the year is the title; reorder with Change order.</li>';
	echo '<li><strong>Contact email boxes:</strong> on Pages → Contact, click a box to change the label or address. Tapping a box on the website copies the address.</li>';
	if ( current_user_can( 'efbts_manage_office' ) ) echo '<li><strong>Team office files</strong> (administrators): ' . $link( admin_url( 'edit.php?post_type=efbts_document' ), 'Team office' ) . '. Board members add files on the ' . $link( home_url( '/team-office/' ), 'Team office page' ) . ' after signing in with their @efbts.ca email.</li>';
	echo '<li><strong>Undo a mistake:</strong> in a page, press Ctrl+Z (Cmd+Z on a Mac), or open <em>Revisions</em> in the right-hand panel to go back to an earlier version.</li>';
	echo '</ul></div>';
}

add_action( 'wp_dashboard_setup', function () {
	if ( ! current_user_can( 'edit_pages' ) ) return;
	wp_add_dashboard_widget( 'efbts_howto', 'Editing the EFBTS site', function () {
		echo '<p>New to this? Start with the short guide.</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=efbts-how-to' ) ) . '">How to edit</a></p>';
		echo '<ul style="list-style:disc;padding-left:1.2rem"><li><a href="' . esc_url( admin_url( 'post-new.php?post_type=efbts_event' ) ) . '">Add an event</a></li><li><a href="' . esc_url( admin_url( 'post-new.php?post_type=efbts_news' ) ) . '">Post news</a></li><li><a href="' . esc_url( admin_url( 'edit.php?post_type=efbts_sponsor' ) ) . '">Sponsors</a></li></ul>';
	} );
	global $wp_meta_boxes;
	$w = $wp_meta_boxes['dashboard']['normal']['core']['efbts_howto'] ?? null;
	if ( $w ) {
		unset( $wp_meta_boxes['dashboard']['normal']['core']['efbts_howto'] );
		$wp_meta_boxes['dashboard']['normal']['high']['efbts_howto'] = $w;
	}
} );

/* Hard block: even typing an admin-only URL does not open those screens for editors. */
add_action( 'admin_init', function () {
	global $pagenow;
	$type = isset( $_GET['post_type'] ) ? sanitize_key( $_GET['post_type'] ) : '';
	if ( ! $type && isset( $_GET['post'] ) ) $type = get_post_type( (int) $_GET['post'] );
	$admin_only = array( 'efbts_participant' => 'efbts_manage_vote', 'efbts_document' => 'efbts_manage_office', 'efbts_message' => 'efbts_manage_office' );
	if ( isset( $admin_only[ $type ] ) && in_array( $pagenow, array( 'edit.php', 'post.php', 'post-new.php' ), true ) && ! current_user_can( $admin_only[ $type ] ) ) {
		wp_die( 'Sorry, only administrators can open this page.', 'Not allowed', array( 'response' => 403, 'back_link' => true ) );
	}
} );
