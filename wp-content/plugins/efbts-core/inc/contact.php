<?php
/**
 * Contact form block. Each message is saved under "Messages" (administrators only) and emailed with wp_mail()
 * to the desk chosen in Topic. Only @efbts.ca desks can receive mail from the form (so it can't be used to spam others).
 */
defined( 'ABSPATH' ) || exit;

function efbts_contact_domain() {
	return apply_filters( 'efbts_contact_domain', 'efbts.ca' );
}

function efbts_contact_topics( $raw ) {
	$out = array();
	foreach ( preg_split( '/\r?\n/', (string) $raw ) as $line ) {
		$parts = array_map( 'trim', explode( '|', $line ) );
		if ( count( $parts ) >= 2 && $parts[0] && is_email( $parts[1] ) ) $out[] = array( 'label' => $parts[0], 'email' => strtolower( $parts[1] ) );
	}
	return $out;
}

function efbts_block_contact_form( $attrs ) {
	$topics = efbts_contact_topics( efbts_a( $attrs, 'topics' ) );
	$state  = isset( $_GET['efbts_sent'] ) ? sanitize_key( $_GET['efbts_sent'] ) : '';
	$o  = '<form class="' . esc_attr( efbts_class( $attrs, 'efbts-contact-form scroll-mt-24' ) ) . '" id="write" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	$o .= '<h2 class="display text-2xl">' . esc_html( efbts_a( $attrs, 'heading' ) ) . '</h2>';
	if ( 'ok' === $state ) $o .= '<p class="efbts-notice efbts-notice--ok mt-4" role="status">' . esc_html( efbts_a( $attrs, 'thanks' ) ) . '</p>';
	if ( 'err' === $state ) $o .= '<p class="efbts-notice efbts-notice--err mt-4" role="alert">Please add your name, a valid email and a message, then try again.</p>';
	if ( 'busy' === $state ) $o .= '<p class="efbts-notice efbts-notice--err mt-4" role="alert">Too many messages from this connection. Please email us directly instead.</p>';
	$o .= '<input type="hidden" name="action" value="efbts_contact"><input type="hidden" name="efbts_back" value="' . esc_url( get_permalink() ? get_permalink() : home_url( '/contact/' ) ) . '">';
	$o .= '<input type="hidden" name="efbts_t" value="' . esc_attr( time() ) . '">';
	$o .= '<div class="efbts-hp" aria-hidden="true"><label>Leave this empty<input type="text" name="efbts_website" tabindex="-1" autocomplete="off"></label></div>';
	$o .= '<div class="mt-4 grid gap-4 sm:grid-cols-2">';
	$o .= '<label class="block text-sm font-semibold">Name<input class="field mt-1" autocomplete="name" name="name" required maxlength="120"></label>';
	$o .= '<label class="block text-sm font-semibold">Email<input class="field mt-1" type="email" autocomplete="email" name="email" required maxlength="200"></label>';
	if ( $topics ) {
		$o .= '<label class="block text-sm font-semibold sm:col-span-2">Topic<select class="field mt-1" name="topic">';
		foreach ( $topics as $i => $t ) $o .= '<option value="' . esc_attr( $t['label'] . '|' . $t['email'] ) . '">' . esc_html( $t['label'] . ' — ' . $t['email'] ) . '</option>';
		$o .= '</select></label>';
	}
	$o .= '<label class="block text-sm font-semibold sm:col-span-2">Message<textarea class="field mt-1 min-h-28" name="message" required maxlength="5000"></textarea></label>';
	$o .= '<button type="submit" class="btn btn-navy sm:col-span-2 sm:w-fit">' . esc_html( efbts_a( $attrs, 'button' ) ) . '</button>';
	return $o . '</div></form>';
}

function efbts_handle_contact() {
	$back = isset( $_POST['efbts_back'] ) ? esc_url_raw( wp_unslash( $_POST['efbts_back'] ) ) : home_url( '/contact/' );
	$back = wp_validate_redirect( $back, home_url( '/contact/' ) );
	$go   = function ( $s ) use ( $back ) { wp_safe_redirect( add_query_arg( 'efbts_sent', $s, $back ) . '#write' ); exit; };

	// Quiet drop for bots: filled honeypot or submitted in under 2 seconds.
	if ( ! empty( $_POST['efbts_website'] ) || ( time() - (int) ( $_POST['efbts_t'] ?? 0 ) ) < 2 ) $go( 'ok' );
	if ( ! efbts_rate_ok( 'contact|' . efbts_client_ip(), 6, HOUR_IN_SECONDS ) ) $go( 'busy' );

	$name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
	if ( '' === $name || ! is_email( $email ) || '' === trim( $message ) ) $go( 'err' );

	$label = 'General';
	$to    = 'info@' . efbts_contact_domain();
	$topic = sanitize_text_field( wp_unslash( $_POST['topic'] ?? '' ) );
	if ( $topic && false !== strpos( $topic, '|' ) ) {
		list( $l, $e ) = array_map( 'trim', explode( '|', $topic, 2 ) );
		$e = strtolower( $e );
		if ( is_email( $e ) && preg_match( '/@' . preg_quote( efbts_contact_domain(), '/' ) . '$/', $e ) ) { $label = $l; $to = $e; }
	}

	wp_insert_post( array(
		'post_type'    => 'efbts_message',
		'post_status'  => 'private',
		'post_title'   => wp_trim_words( $label . ': ' . $name, 12, '…' ),
		'post_content' => $message,
		'meta_input'   => array( '_efbts_from_name' => $name, '_efbts_from_email' => $email, '_efbts_topic' => $label, '_efbts_to' => $to ),
	) );

	$body = "Topic: {$label}\nFrom: {$name} <{$email}>\n\n{$message}\n\n— Sent from the contact form at " . home_url( '/' );
	wp_mail( $to, '[EFBTS website] ' . $label . ' — ' . $name, $body, array( 'Reply-To: ' . $name . ' <' . $email . '>' ) );
	$go( 'ok' );
}
add_action( 'admin_post_nopriv_efbts_contact', 'efbts_handle_contact' );
add_action( 'admin_post_efbts_contact', 'efbts_handle_contact' );

/* Messages list: show who wrote and to which desk. */
add_filter( 'manage_efbts_message_posts_columns', function () {
	return array( 'cb' => '<input type="checkbox">', 'title' => 'Message', 'efbts_from' => 'From', 'efbts_to' => 'Sent to', 'date' => 'Received' );
} );
add_action( 'manage_efbts_message_posts_custom_column', function ( $col, $id ) {
	if ( 'efbts_from' === $col ) echo esc_html( get_post_meta( $id, '_efbts_from_name', true ) . ' <' . get_post_meta( $id, '_efbts_from_email', true ) . '>' );
	if ( 'efbts_to' === $col ) echo esc_html( get_post_meta( $id, '_efbts_to', true ) );
}, 10, 2 );
add_action( 'add_meta_boxes_efbts_message', function () {
	remove_meta_box( 'submitdiv', 'efbts_message', 'side' );
	add_meta_box( 'efbts_msg', 'Message', function ( $post ) {
		echo '<p><strong>From:</strong> ' . esc_html( get_post_meta( $post->ID, '_efbts_from_name', true ) ) . ' &lt;<a href="mailto:' . esc_attr( get_post_meta( $post->ID, '_efbts_from_email', true ) ) . '">' . esc_html( get_post_meta( $post->ID, '_efbts_from_email', true ) ) . '</a>&gt;</p>';
		echo '<p><strong>Sent to:</strong> ' . esc_html( get_post_meta( $post->ID, '_efbts_to', true ) ) . '</p>';
		echo '<div style="white-space:pre-wrap;border-top:1px solid #ddd;padding-top:12px">' . esc_html( $post->post_content ) . '</div>';
	}, 'efbts_message', 'normal', 'high' );
} );
