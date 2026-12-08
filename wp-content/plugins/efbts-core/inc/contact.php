<?php
defined( 'ABSPATH' ) || exit;

/**
 * Contact form block. Each message is saved under Messages in wp-admin and
 * emailed to the address in Settings → EFBTS contact (default info@efbts.ca).
 */
function efbts_block_contact_form( $attrs ) {
	$status = isset( $_GET['efbts_contact'] ) ? sanitize_key( $_GET['efbts_contact'] ) : '';
	ob_start();
	if ( 'sent' === $status ) {
		echo '<p class="efbts-notice efbts-notice--ok" role="status">Thank you. Your message was sent. We will reply as soon as a volunteer can.</p>';
	} elseif ( 'error' === $status ) {
		echo '<p class="efbts-notice efbts-notice--err" role="alert">Sorry, something was missing. Please add your name, a valid email and a message.</p>';
	}
	?>
	<form class="efbts-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="efbts_contact">
		<?php wp_nonce_field( 'efbts_contact', 'efbts_contact_nonce' ); ?>
		<input type="hidden" name="efbts_return" value="<?php echo esc_url( get_permalink() ); ?>">
		<p class="efbts-form__hp" aria-hidden="true"><label>Leave this empty <input type="text" name="efbts_website" tabindex="-1" autocomplete="off"></label></p>
		<p><label for="efbts-name">Your name</label><input id="efbts-name" type="text" name="efbts_name" required autocomplete="name"></p>
		<p><label for="efbts-email">Email</label><input id="efbts-email" type="email" name="efbts_email" required autocomplete="email"></p>
		<p><label for="efbts-topic">What is it about?</label>
			<select id="efbts-topic" name="efbts_topic">
				<option>General question</option><option>Events</option><option>Burn camp</option><option>Calendar</option><option>Fundraising or sponsorship</option><option>Media</option>
			</select></p>
		<p><label for="efbts-msg">Message</label><textarea id="efbts-msg" name="efbts_message" rows="6" required></textarea></p>
		<p><button type="submit" class="efbts-btn efbts-btn--navy">Send message</button></p>
	</form>
	<?php
	return ob_get_clean();
}

function efbts_contact_handle() {
	$back = isset( $_POST['efbts_return'] ) ? esc_url_raw( wp_unslash( $_POST['efbts_return'] ) ) : home_url( '/contact/' );
	$back = wp_validate_redirect( $back, home_url( '/contact/' ) );
	$fail = add_query_arg( 'efbts_contact', 'error', $back ) . '#contact-form';
	if ( ! isset( $_POST['efbts_contact_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['efbts_contact_nonce'] ) ), 'efbts_contact' ) ) {
		wp_safe_redirect( $fail ); exit;
	}
	if ( ! empty( $_POST['efbts_website'] ) ) { // honeypot: pretend success
		wp_safe_redirect( add_query_arg( 'efbts_contact', 'sent', $back ) ); exit;
	}
	$ipkey = 'efbts_cf_' . md5( efbts_ballot_client_ip() );
	if ( (int) get_transient( $ipkey ) >= 5 ) { wp_safe_redirect( $fail ); exit; }
	set_transient( $ipkey, (int) get_transient( $ipkey ) + 1, HOUR_IN_SECONDS );

	$name  = sanitize_text_field( wp_unslash( $_POST['efbts_name'] ?? '' ) );
	$email = sanitize_email( wp_unslash( $_POST['efbts_email'] ?? '' ) );
	$topic = sanitize_text_field( wp_unslash( $_POST['efbts_topic'] ?? '' ) );
	$msg   = sanitize_textarea_field( wp_unslash( $_POST['efbts_message'] ?? '' ) );
	if ( ! $name || ! is_email( $email ) || ! $msg ) { wp_safe_redirect( $fail ); exit; }

	wp_insert_post( array(
		'post_type'    => 'efbts_message',
		'post_status'  => 'private',
		'post_title'   => $topic . ' — ' . $name,
		'post_content' => "From: $name <$email>\nTopic: $topic\n\n$msg",
	) );
	$to = get_option( 'efbts_contact_to', 'info@efbts.ca' );
	wp_mail( $to, '[EFBTS website] ' . $topic . ' from ' . $name, "From: $name <$email>\nTopic: $topic\n\n$msg", array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );
	wp_safe_redirect( add_query_arg( 'efbts_contact', 'sent', $back ) . '#contact-form' );
	exit;
}
add_action( 'admin_post_nopriv_efbts_contact', 'efbts_contact_handle' );
add_action( 'admin_post_efbts_contact', 'efbts_contact_handle' );
