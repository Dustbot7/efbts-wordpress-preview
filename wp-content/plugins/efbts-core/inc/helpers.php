<?php
/** Small shared helpers. */
defined( 'ABSPATH' ) || exit;

function efbts_meta( $post_id, $key, $default = '' ) {
	$v = get_post_meta( $post_id, '_efbts_' . $key, true );
	return ( '' === $v || null === $v || false === $v ) ? $default : $v;
}

/** Site option getter that works with or without the EFBTS theme. */
function efbts_setting( $key ) {
	if ( function_exists( 'efbts_site' ) ) return efbts_site( $key );
	$s = get_option( 'efbts_site', array() );
	return isset( $s[ $key ] ) ? $s[ $key ] : '';
}

/** Turn a stored link ("/donate/", "mailto:…", "https://…") into an href. */
function efbts_href( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) return '';
	if ( preg_match( '/^[^\s@\/:]+@[^\s@]+\.[^\s@]+$/', $url ) ) return 'mailto:' . $url;
	if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) return home_url( $url );
	if ( '#' === $url[0] ) return $url;
	return $url;
}

function efbts_external_attrs( $href ) {
	if ( 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, '#' ) ) return '';
	$h = wp_parse_url( $href, PHP_URL_HOST );
	return ( $h && $h !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ? ' target="_blank" rel="noopener noreferrer"' : '';
}

function efbts_btn( $label, $url, $style = 'ember', $extra = '' ) {
	$label = trim( (string) $label );
	$href  = efbts_href( $url );
	if ( '' === $label || '' === $href ) return '';
	$style = in_array( $style, array( 'ember', 'navy', 'line', 'line-light' ), true ) ? $style : 'ember';
	return '<a class="btn btn-' . $style . ( $extra ? ' ' . esc_attr( $extra ) : '' ) . '" href="' . esc_url( $href ) . '"' . efbts_external_attrs( $href ) . '>' . esc_html( $label ) . '</a>';
}

/** Today's date in the site's time zone (Y-m-d). */
function efbts_today() {
	return wp_date( 'Y-m-d' );
}

/** Whole days from today (site time zone) until a Y-m-d date. Negative when past. Null if no/invalid date. */
function efbts_days_until( $ymd ) {
	if ( ! $ymd || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ymd ) ) return null;
	$tz = wp_timezone();
	try {
		$a = new DateTimeImmutable( efbts_today(), $tz );
		$b = new DateTimeImmutable( $ymd, $tz );
	} catch ( Exception $e ) {
		return null;
	}
	return (int) $a->diff( $b )->format( '%r%a' );
}

function efbts_date_long( $ymd ) {
	if ( ! $ymd ) return '';
	$ts = strtotime( $ymd . ' 12:00:00' );
	return $ts ? date_i18n( 'l, F j, Y', $ts ) : '';
}

/** "134 DAYS TO GO" in the prototype's style. $size: 5xl (event detail), 2xl (cards). */
function efbts_countdown_html( $ymd, $size = '5xl' ) {
	$d = efbts_days_until( $ymd );
	if ( null === $d || $d < 0 ) return '';
	$cls = '2xl' === $size ? 'text-2xl' : 'text-5xl';
	return '<p class="efbts-countdown flex items-baseline gap-2 text-ember" data-countdown="' . esc_attr( $ymd ) . '"><span class="display tabular-nums ' . $cls . '" data-countdown-days>' . (int) $d . '</span><span class="text-xs font-bold tracking-widest uppercase" data-countdown-unit data-one="day to go" data-many="days to go">' . ( 1 === $d ? 'day to go' : 'days to go' ) . '</span></p>';
}

/** Featured image tag with the prototype's classes. */
function efbts_thumb( $post_id, $class, $alt_fallback = '' ) {
	$id = get_post_thumbnail_id( $post_id );
	if ( ! $id ) return '';
	$src = wp_get_attachment_image_url( $id, 'large' );
	if ( ! $src ) $src = wp_get_attachment_url( $id );
	$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
	if ( '' === $alt ) $alt = $alt_fallback;
	$meta = wp_get_attachment_metadata( $id );
	$wh = ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) ? ' width="' . (int) $meta['width'] . '" height="' . (int) $meta['height'] . '"' : '';
	return '<img src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '" class="' . esc_attr( $class ) . '"' . $wh . ' loading="lazy" decoding="async">';
}

function efbts_class( $attrs, $base ) {
	$c = isset( $attrs['className'] ) ? trim( $attrs['className'] ) : '';
	return trim( $base . ' ' . $c );
}

function efbts_client_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? preg_replace( '/[^0-9a-f:.]/i', '', wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
}
