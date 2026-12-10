<?php
/**
 * Playground-only demo data for the Members area: a demo member account and a few clearly-labelled
 * sample documents. NOT used on a real site (run it only for the throwaway preview).
 * The demo password is generated at seed time and shown on the preview's Members sign-in screen.
 */
if ( ! defined( 'ABSPATH' ) ) { exit( "Load WordPress first.\n" ); }

if ( ! function_exists( 'efbts_members_install' ) ) { return; }
efbts_members_install();
update_option( 'efbts_demo_mode', 1 );
update_option( 'efbts_members_storage', 'db' ); // Playground cannot keep a private folder between requests

$email = 'demo.member@efbts.ca';
$uid   = email_exists( $email );
if ( ! $uid ) {
	$pass = wp_generate_password( 14, false );
	$uid  = wp_insert_user( array(
		'user_login' => $email, 'user_email' => $email, 'user_pass' => $pass,
		'display_name' => 'Demo Member', 'first_name' => 'Demo', 'last_name' => 'Member', 'role' => EFBTS_MEMBER_ROLE,
	) );
	if ( ! is_wp_error( $uid ) ) {
		update_option( 'efbts_demo_member_email', $email );
		update_option( 'efbts_demo_member_pass', $pass );
	}
}

/** Smallest useful valid PDF with a title and a few lines of text. */
function efbts_demo_pdf( $title, array $lines ) {
	$esc = function ( $t ) { return str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $t ); };
	$stream = "BT /F1 20 Tf 60 740 Td (" . $esc( $title ) . ") Tj ET\n";
	$y = 700;
	foreach ( $lines as $l ) { $stream .= "BT /F1 12 Tf 60 $y Td (" . $esc( $l ) . ") Tj ET\n"; $y -= 20; }
	$objs = array(
		'<< /Type /Catalog /Pages 2 0 R >>',
		'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
		'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
		'<< /Length ' . strlen( $stream ) . " >>\nstream\n" . $stream . 'endstream',
		'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
	);
	$pdf = "%PDF-1.4\n"; $off = array();
	foreach ( $objs as $i => $o ) { $off[] = strlen( $pdf ); $pdf .= ( $i + 1 ) . " 0 obj\n" . $o . "\nendobj\n"; }
	$x = strlen( $pdf );
	$pdf .= "xref\n0 " . ( count( $objs ) + 1 ) . "\n0000000000 65535 f \n";
	foreach ( $off as $o ) { $pdf .= sprintf( "%010d 00000 n \n", $o ); }
	$pdf .= "trailer\n<< /Size " . ( count( $objs ) + 1 ) . " /Root 1 0 R >>\nstartxref\n$x\n%%EOF\n";
	return $pdf;
}

$samples = array(
	array( 'Society bylaws (sample)', 'Bylaws', 'sample-bylaws.pdf', 'Placeholder so you can see how the library looks. Replace with the real bylaws.', array( 'SAMPLE DOCUMENT', 'Edmonton Firefighters Burn Treatment Society', 'This is a placeholder, not the real bylaws.' ) ),
	array( 'Liability insurance summary (sample)', 'Insurance', 'sample-insurance-summary.pdf', 'Example insurance document.', array( 'SAMPLE DOCUMENT', 'Policy number: 000-000-000 (example)', 'Renewal date: example only' ) ),
	array( 'Board meeting minutes, January (sample)', 'Minutes', 'sample-board-minutes.pdf', '', array( 'SAMPLE DOCUMENT', 'Attendees, motions and action items would be listed here.' ) ),
);
$existing = get_posts( array( 'post_type' => 'efbts_document', 'post_status' => 'any', 'posts_per_page' => 1, 'fields' => 'ids' ) );
if ( ! $existing && $uid && ! is_wp_error( $uid ) ) {
	foreach ( $samples as $s ) {
		$tmp = wp_tempnam( $s[2] );
		file_put_contents( $tmp, efbts_demo_pdf( $s[0], $s[4] ) );
		$r = efbts_members_add_document( array( 'tmp' => $tmp, 'name' => $s[2], 'title' => $s[0], 'category' => $s[1], 'notes' => $s[3], 'author' => $uid, 'is_upload' => false ) );
		@unlink( $tmp );
		if ( is_wp_error( $r ) ) { error_log( '[efbts-seed] demo doc failed: ' . $r->get_error_message() ); }
	}
}
error_log( '[efbts-seed] Demo members ready.' );
