<?php
defined( 'ABSPATH' ) || exit;

/**
 * Social media icon links (Facebook + Instagram). The URLs are options, editable
 * under Settings → EFBTS social links. Leave a field empty to hide that icon.
 * Both defaults below were checked against the live profiles (see README notes).
 */
function efbts_social_networks() {
	return array(
		'facebook'  => array(
			'label'   => 'Facebook',
			'default' => 'https://www.facebook.com/burntreatment',
			'hosts'   => array( 'facebook.com', 'fb.com' ),
			'icon'    => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>',
		),
		'instagram' => array(
			'label'   => 'Instagram',
			'default' => 'https://www.instagram.com/efbts.ca/',
			'hosts'   => array( 'instagram.com' ),
			'icon'    => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="2" y="2" width="20" height="20" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" y1="6.5" x2="17.51" y2="6.5"/></svg>',
		),
	);
}

function efbts_social_url( $key ) {
	$nets = efbts_social_networks();
	if ( ! isset( $nets[ $key ] ) ) return '';
	// get_option returns '' when the admin cleared the field on purpose, the default only when never saved.
	return (string) get_option( 'efbts_social_' . $key, $nets[ $key ]['default'] );
}

/** Block: <!-- wp:efbts/social-links /--> */
function efbts_block_social_links( $attrs ) {
	$items = '';
	foreach ( efbts_social_networks() as $key => $n ) {
		$url = efbts_social_url( $key );
		if ( ! $url ) continue;
		$items .= sprintf(
			'<li><a class="efbts-social__link efbts-social__link--%1$s" href="%2$s" target="_blank" rel="noopener noreferrer" aria-label="%3$s (opens in a new tab)" title="%3$s">%4$s<span class="screen-reader-text">%3$s</span></a></li>',
			esc_attr( $key ), esc_url( $url ), esc_attr( $n['label'] ), $n['icon']
		);
	}
	if ( ! $items ) return '';
	return '<ul class="efbts-social" aria-label="Follow us on social media">' . $items . '</ul>';
}

add_action( 'admin_menu', function () {
	add_options_page( 'EFBTS social links', 'EFBTS social links', 'manage_options', 'efbts-social', 'efbts_render_social_settings' );
} );

function efbts_social_url_valid( $key, $url ) {
	$nets = efbts_social_networks();
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$host = preg_replace( '/^(www|m)\./', '', $host );
	return 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && in_array( $host, $nets[ $key ]['hosts'], true );
}

function efbts_render_social_settings() {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
	$errors = array();
	if ( isset( $_POST['efbts_social_save'] ) && check_admin_referer( 'efbts_social_settings' ) ) {
		foreach ( efbts_social_networks() as $key => $n ) {
			$raw = trim( (string) wp_unslash( $_POST[ 'efbts_social_' . $key ] ?? '' ) );
			if ( '' === $raw ) { update_option( 'efbts_social_' . $key, '' ); continue; }
			$url = esc_url_raw( $raw, array( 'https' ) );
			if ( $url && efbts_social_url_valid( $key, $url ) ) {
				update_option( 'efbts_social_' . $key, $url );
			} else {
				$errors[] = $n['label'] . ': that does not look like a ' . $n['label'] . ' web address (it should start with https://). It was not saved.';
			}
		}
		if ( ! $errors ) echo '<div class="notice notice-success"><p>Saved. The icons in the website footer are updated.</p></div>';
	}
	foreach ( $errors as $e ) echo '<div class="notice notice-error"><p>' . esc_html( $e ) . '</p></div>';
	?>
	<div class="wrap"><h1>EFBTS social links</h1>
	<p>These addresses power the Facebook and Instagram icons in the footer of every page. Leave one empty to hide its icon.</p>
	<form method="post"><?php wp_nonce_field( 'efbts_social_settings' ); ?>
	<table class="form-table" role="presentation">
	<?php foreach ( efbts_social_networks() as $key => $n ) : ?>
		<tr><th scope="row"><label for="efbts_social_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $n['label'] ); ?> address</label></th>
		<td><input type="url" class="regular-text" style="width:min(100%,460px)" id="efbts_social_<?php echo esc_attr( $key ); ?>" name="efbts_social_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( efbts_social_url( $key ) ); ?>" placeholder="<?php echo esc_attr( $n['default'] ); ?>">
		<p class="description">Open your <?php echo esc_html( $n['label'] ); ?> page, copy the address from the browser bar and paste it here.</p></td></tr>
	<?php endforeach; ?>
	</table>
	<input type="hidden" name="efbts_social_save" value="1">
	<?php submit_button(); ?></form></div>
	<?php
}
