<?php
/**
 * TEAM OFFICE (/team-office) — a private shelf for bylaws, insurance and other board papers.
 *
 * Sign in: an @efbts.ca email address (setting) + a 6-digit code sent by wp_mail(). Administrators who are
 * logged in to wp-admin are let in too. Sessions are a random HttpOnly cookie (12 hours).
 *
 * Files: PDF, Word (.doc/.docx) or a picture (.jpg/.jpeg/.png/.webp/.gif), up to 6 MB.
 * Storage (see README): a folder OUTSIDE the website folder when the host allows it, otherwise
 * wp-content/efbts-private with deny rules for Apache/LiteSpeed (.htaccess) and IIS (web.config); nginx needs the
 * documented rule. Files are stored under random names without extensions and are only ever sent by PHP after
 * the sign-in check. The WordPress Playground preview stores files in the database instead (it has no private disk).
 */
defined( 'ABSPATH' ) || exit;

const EFBTS_TEAM_COOKIE = 'efbts_team';

function efbts_office_settings() {
	return wp_parse_args( get_option( 'efbts_office', array() ), array( 'domain' => 'efbts.ca', 'allow' => '', 'storage' => 'files' ) );
}
function efbts_office_kinds() {
	return apply_filters( 'efbts_office_kinds', array( 'Bylaws', 'Insurance', 'Other' ) );
}
function efbts_office_types() {
	return array(
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'gif'  => 'image/gif',
	);
}
function efbts_office_max_bytes() {
	return 6 * MB_IN_BYTES;
}
function efbts_office_storage() {
	return 'db' === efbts_office_settings()['storage'] ? 'db' : 'files';
}

function efbts_office_install() {
	if ( false === get_option( 'efbts_office' ) ) add_option( 'efbts_office', array( 'domain' => 'efbts.ca', 'allow' => '', 'storage' => 'files' ) );
	if ( 'files' === efbts_office_storage() ) efbts_office_dir();
}

/** Private folder. Order: EFBTS_MEMBERS_DIR constant → folder next to the WordPress folder → wp-content/efbts-private. */
function efbts_office_dir() {
	static $dir = null;
	if ( null !== $dir ) return $dir;
	if ( defined( 'EFBTS_MEMBERS_DIR' ) && EFBTS_MEMBERS_DIR ) {
		$c = rtrim( EFBTS_MEMBERS_DIR, '/\\' );
	} else {
		$parent = dirname( untrailingslashit( ABSPATH ) );
		$cand   = rtrim( $parent, '/\\' ) . '/efbts-private';
		$c = ( ( is_dir( $cand ) && is_writable( $cand ) ) || ( ! is_dir( $cand ) && @is_writable( $parent ) ) ) ? $cand : untrailingslashit( WP_CONTENT_DIR ) . '/efbts-private';
	}
	$c = apply_filters( 'efbts_office_dir', $c );
	if ( ! is_dir( $c ) ) wp_mkdir_p( $c );
	if ( is_dir( $c ) ) {
		if ( ! file_exists( $c . '/.htaccess' ) ) @file_put_contents( $c . '/.htaccess', "# EFBTS Team office: never serve directly. Files are sent by PHP after a sign-in check.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\nOptions -Indexes\n" );
		if ( ! file_exists( $c . '/web.config' ) ) @file_put_contents( $c . '/web.config', "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization><directoryBrowse enabled=\"false\" /></system.webServer></configuration>\n" );
		if ( ! file_exists( $c . '/index.php' ) ) @file_put_contents( $c . '/index.php', "<?php // Silence is golden.\n" );
	}
	return $dir = $c;
}
function efbts_office_dir_inside_web_root() {
	$d = realpath( efbts_office_dir() );
	$w = realpath( ABSPATH );
	return $d && $w && 0 === strpos( trailingslashit( $d ), trailingslashit( $w ) );
}

/* ---------- Who may sign in ---------- */
function efbts_office_email_allowed( $email ) {
	$email = strtolower( trim( $email ) );
	if ( ! is_email( $email ) ) return false;
	$s = efbts_office_settings();
	$domains = array_filter( array_map( 'trim', explode( ',', strtolower( $s['domain'] ) ) ) );
	foreach ( $domains as $d ) if ( preg_match( '/@' . preg_quote( ltrim( $d, '@' ), '/' ) . '$/', $email ) ) return true;
	$allow = array_filter( array_map( 'trim', preg_split( '/[\s,]+/', strtolower( $s['allow'] ) ) ) );
	return in_array( $email, $allow, true );
}
function efbts_office_domain_label() {
	$d = array_filter( array_map( 'trim', explode( ',', efbts_office_settings()['domain'] ) ) );
	return $d ? '@' . ltrim( $d[0], '@' ) : '@efbts.ca';
}

/* ---------- Sessions ---------- */
function efbts_office_session() {
	static $cache = false;
	if ( false !== $cache ) return $cache;
	$cache = null;
	if ( ! empty( $_COOKIE[ EFBTS_TEAM_COOKIE ] ) ) {
		$tok = preg_replace( '/[^a-f0-9]/', '', (string) $_COOKIE[ EFBTS_TEAM_COOKIE ] );
		if ( 64 === strlen( $tok ) ) {
			$s = get_transient( 'efbts_team_' . hash( 'sha256', $tok ) );
			if ( is_array( $s ) && $s['exp'] > time() && efbts_office_email_allowed( $s['email'] ) ) $cache = $s + array( 'via' => 'code' );
		}
	}
	if ( ! $cache && is_user_logged_in() && current_user_can( 'efbts_manage_office' ) ) {
		$u = wp_get_current_user();
		$cache = array( 'email' => $u->user_email, 'csrf' => wp_create_nonce( 'efbts_office' ), 'via' => 'admin', 'exp' => time() + HOUR_IN_SECONDS );
	}
	return $cache;
}
function efbts_office_is_admin_session( $s ) {
	return $s && ( 'admin' === $s['via'] || current_user_can( 'efbts_manage_office' ) );
}
function efbts_office_start_session( $email ) {
	$tok  = bin2hex( random_bytes( 32 ) );
	$sess = array( 'email' => strtolower( $email ), 'csrf' => bin2hex( random_bytes( 16 ) ), 'exp' => time() + 12 * HOUR_IN_SECONDS );
	set_transient( 'efbts_team_' . hash( 'sha256', $tok ), $sess, 12 * HOUR_IN_SECONDS );
	setcookie( EFBTS_TEAM_COOKIE, $tok, array( 'expires' => $sess['exp'], 'path' => COOKIEPATH ? COOKIEPATH : '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
	return $sess;
}
function efbts_office_end_session() {
	if ( ! empty( $_COOKIE[ EFBTS_TEAM_COOKIE ] ) ) {
		$tok = preg_replace( '/[^a-f0-9]/', '', (string) $_COOKIE[ EFBTS_TEAM_COOKIE ] );
		delete_transient( 'efbts_team_' . hash( 'sha256', $tok ) );
	}
	setcookie( EFBTS_TEAM_COOKIE, '', array( 'expires' => time() - 3600, 'path' => COOKIEPATH ? COOKIEPATH : '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
}
function efbts_office_csrf_ok( $sess, WP_REST_Request $req ) {
	$t = (string) $req->get_header( 'x_efbts_csrf' );
	if ( 'admin' === $sess['via'] ) return (bool) wp_verify_nonce( $t, 'efbts_office' );
	return $t && hash_equals( $sess['csrf'], $t );
}

/* ---------- Documents ---------- */
function efbts_office_doc_json( $p, $sess ) {
	$by = get_post_meta( $p->ID, '_efbts_by', true );
	return array(
		'id'        => (int) $p->ID,
		'title'     => html_entity_decode( $p->post_title, ENT_QUOTES, 'UTF-8' ),
		'kind'      => get_post_meta( $p->ID, '_efbts_kind', true ) ?: 'Other',
		'size'      => (int) get_post_meta( $p->ID, '_efbts_size', true ),
		'mime'      => get_post_meta( $p->ID, '_efbts_mime', true ),
		'ext'       => get_post_meta( $p->ID, '_efbts_ext', true ),
		'by'        => $by,
		'at'        => get_post_time( 'c', true, $p ),
		'canRemove' => efbts_office_is_admin_session( $sess ) || ( $sess && strtolower( $by ) === $sess['email'] ),
		'view'      => add_query_arg( array( 'efbts_office_file' => $p->ID, 'mode' => 'view' ), home_url( '/' ) ),
		'download'  => add_query_arg( array( 'efbts_office_file' => $p->ID, 'mode' => 'download' ), home_url( '/' ) ),
	);
}
function efbts_office_docs( $sess ) {
	$posts = get_posts( array( 'post_type' => 'efbts_document', 'post_status' => array( 'private', 'publish' ), 'numberposts' => 500, 'orderby' => 'date', 'order' => 'DESC' ) );
	return array_map( function ( $p ) use ( $sess ) { return efbts_office_doc_json( $p, $sess ); }, $posts );
}
function efbts_office_me( $sess ) {
	return $sess ? array( 'email' => $sess['email'], 'csrf' => $sess['csrf'], 'admin' => efbts_office_is_admin_session( $sess ) ) : null;
}

function efbts_office_delete_file( $post_id ) {
	if ( 'efbts_document' !== get_post_type( $post_id ) ) return;
	$f = get_post_meta( $post_id, '_efbts_file', true );
	if ( $f ) {
		$path = efbts_office_dir() . '/' . basename( $f );
		if ( is_file( $path ) ) @unlink( $path );
	}
}
add_action( 'before_delete_post', 'efbts_office_delete_file' );

add_action( 'rest_api_init', function () {
	$need = function () { return true; };
	register_rest_route( 'efbts/v1', '/office', array( 'methods' => 'GET', 'permission_callback' => $need, 'callback' => function () {
		$s = efbts_office_session();
		$r = rest_ensure_response( array( 'me' => efbts_office_me( $s ), 'docs' => $s ? efbts_office_docs( $s ) : array() ) );
		$r->header( 'Cache-Control', 'no-store, private' );
		return $r;
	} ) );
	register_rest_route( 'efbts/v1', '/office/code', array( 'methods' => 'POST', 'permission_callback' => $need, 'callback' => function ( WP_REST_Request $req ) {
		$email = strtolower( trim( (string) $req->get_param( 'email' ) ) );
		if ( ! efbts_office_email_allowed( $email ) ) return new WP_Error( 'domain', 'Use your ' . efbts_office_domain_label() . ' email.', array( 'status' => 403 ) );
		$r = efbts_send_code( 'office', $email, 'Your Team office code', 'Here is your code to open the Team office on ' . get_bloginfo( 'name' ) . '.' );
		if ( ! $r['ok'] ) return new WP_Error( 'code', $r['error'], array( 'status' => 429 ) );
		return array( 'mailed' => $r['mailed'], 'previewCode' => $r['preview'] );
	} ) );
	register_rest_route( 'efbts/v1', '/office/signin', array( 'methods' => 'POST', 'permission_callback' => $need, 'callback' => function ( WP_REST_Request $req ) {
		$email = strtolower( trim( (string) $req->get_param( 'email' ) ) );
		if ( ! efbts_office_email_allowed( $email ) ) return new WP_Error( 'domain', 'Use your ' . efbts_office_domain_label() . ' email.', array( 'status' => 403 ) );
		$ok = efbts_check_code( 'office', $email, $req->get_param( 'code' ) );
		if ( true !== $ok ) return new WP_Error( 'code', $ok, array( 'status' => 400 ) );
		$s = efbts_office_start_session( $email ) + array( 'via' => 'code' );
		return array( 'me' => efbts_office_me( $s ), 'docs' => efbts_office_docs( $s ) );
	} ) );
	register_rest_route( 'efbts/v1', '/office/signout', array( 'methods' => 'POST', 'permission_callback' => $need, 'callback' => function () {
		efbts_office_end_session();
		return array( 'ok' => true );
	} ) );
	register_rest_route( 'efbts/v1', '/office/upload', array( 'methods' => 'POST', 'permission_callback' => $need, 'callback' => 'efbts_office_upload' ) );
	register_rest_route( 'efbts/v1', '/office/remove', array( 'methods' => 'POST', 'permission_callback' => $need, 'callback' => function ( WP_REST_Request $req ) {
		$s = efbts_office_session();
		if ( ! $s ) return new WP_Error( 'auth', 'Sign in first.', array( 'status' => 401 ) );
		if ( ! efbts_office_csrf_ok( $s, $req ) ) return new WP_Error( 'csrf', 'Your session changed. Reload the page.', array( 'status' => 403 ) );
		$p = get_post( (int) $req->get_param( 'id' ) );
		if ( ! $p || 'efbts_document' !== $p->post_type ) return new WP_Error( 'missing', 'That file is gone.', array( 'status' => 404 ) );
		$doc = efbts_office_doc_json( $p, $s );
		if ( ! $doc['canRemove'] ) return new WP_Error( 'forbidden', 'Only the person who uploaded it, or an administrator, can remove it.', array( 'status' => 403 ) );
		wp_delete_post( $p->ID, true );
		return array( 'me' => efbts_office_me( $s ), 'docs' => efbts_office_docs( $s ) );
	} ) );
} );

function efbts_office_upload( WP_REST_Request $req ) {
	$s = efbts_office_session();
	if ( ! $s ) return new WP_Error( 'auth', 'Sign in first.', array( 'status' => 401 ) );
	if ( ! efbts_office_csrf_ok( $s, $req ) ) return new WP_Error( 'csrf', 'Your session changed. Reload the page.', array( 'status' => 403 ) );
	$files = $req->get_file_params();
	$f     = isset( $files['file'] ) ? $files['file'] : null;
	if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
		if ( $f && in_array( (int) $f['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) return new WP_Error( 'size', 'That file is over 6 MB.', array( 'status' => 413 ) );
		return new WP_Error( 'file', 'Choose a file.', array( 'status' => 400 ) );
	}
	if ( (int) $f['size'] > efbts_office_max_bytes() ) return new WP_Error( 'size', 'That file is over 6 MB.', array( 'status' => 413 ) );
	$types = efbts_office_types();
	$ext   = strtolower( pathinfo( (string) $f['name'], PATHINFO_EXTENSION ) );
	if ( ! isset( $types[ $ext ] ) ) return new WP_Error( 'type', 'Use a PDF, a Word file, or a picture (JPG, PNG, WebP or GIF).', array( 'status' => 415 ) );
	// Check the real contents, not just the name.
	$real = '';
	if ( function_exists( 'finfo_open' ) ) { $fi = finfo_open( FILEINFO_MIME_TYPE ); $real = (string) finfo_file( $fi, $f['tmp_name'] ); finfo_close( $fi ); }
	$okmime = array(
		'pdf'  => array( 'application/pdf' ),
		'doc'  => array( 'application/msword', 'application/vnd.ms-office', 'application/CDFV2', 'application/x-ole-storage', 'application/octet-stream' ),
		'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream' ),
		'jpg'  => array( 'image/jpeg' ), 'jpeg' => array( 'image/jpeg' ), 'png' => array( 'image/png' ), 'webp' => array( 'image/webp' ), 'gif' => array( 'image/gif' ),
	);
	$head = (string) file_get_contents( $f['tmp_name'], false, null, 0, 16 );
	$magic_ok = array(
		'pdf' => 0 === strpos( $head, '%PDF' ), 'doc' => 0 === strpos( $head, "\xD0\xCF\x11\xE0" ), 'docx' => 0 === strpos( $head, "PK\x03\x04" ),
		'jpg' => 0 === strpos( $head, "\xFF\xD8\xFF" ), 'jpeg' => 0 === strpos( $head, "\xFF\xD8\xFF" ), 'png' => 0 === strpos( $head, "\x89PNG" ),
		'webp' => 0 === strpos( $head, 'RIFF' ) && 'WEBP' === substr( $head, 8, 4 ), 'gif' => 0 === strpos( $head, 'GIF8' ),
	);
	if ( empty( $magic_ok[ $ext ] ) || ( $real && ! in_array( $real, $okmime[ $ext ], true ) ) ) return new WP_Error( 'type', 'That file does not look like a real ' . strtoupper( $ext ) . ' file.', array( 'status' => 415 ) );

	$title = sanitize_text_field( (string) $req->get_param( 'name' ) );
	if ( '' === $title ) $title = sanitize_text_field( pathinfo( (string) $f['name'], PATHINFO_FILENAME ) );
	$kind = (string) $req->get_param( 'kind' );
	if ( ! in_array( $kind, efbts_office_kinds(), true ) ) $kind = 'Other';

	$meta = array( '_efbts_kind' => $kind, '_efbts_size' => (int) $f['size'], '_efbts_mime' => $types[ $ext ], '_efbts_ext' => $ext, '_efbts_by' => $s['email'], '_efbts_orig' => sanitize_file_name( $f['name'] ) );
	if ( 'db' === efbts_office_storage() ) {
		$meta['_efbts_data'] = base64_encode( file_get_contents( $f['tmp_name'] ) );
	} else {
		$name = bin2hex( random_bytes( 16 ) ) . '.bin';
		if ( ! @move_uploaded_file( $f['tmp_name'], efbts_office_dir() . '/' . $name ) ) return new WP_Error( 'store', 'The file could not be saved on the server. Ask the site administrator to check the private folder.', array( 'status' => 500 ) );
		@chmod( efbts_office_dir() . '/' . $name, 0640 );
		$meta['_efbts_file'] = $name;
	}
	$id = wp_insert_post( array( 'post_type' => 'efbts_document', 'post_status' => 'private', 'post_title' => $title, 'post_author' => get_current_user_id(), 'meta_input' => $meta ), true );
	if ( is_wp_error( $id ) ) { if ( isset( $name ) ) @unlink( efbts_office_dir() . '/' . $name ); return new WP_Error( 'store', 'The file could not be saved.', array( 'status' => 500 ) ); }
	return array( 'me' => efbts_office_me( $s ), 'docs' => efbts_office_docs( $s ), 'added' => $id );
}

/* ---------- Sending a file (after the sign-in check) ---------- */
add_action( 'init', function () {
	if ( empty( $_GET['efbts_office_file'] ) ) return;
	$id   = (int) $_GET['efbts_office_file'];
	$mode = ( isset( $_GET['mode'] ) && 'view' === $_GET['mode'] ) ? 'view' : 'download';
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	$s = efbts_office_session();
	if ( ! $s ) { status_header( 403 ); wp_die( 'Sign in to the Team office first.', 'Team office', array( 'response' => 403 ) ); }
	$p = get_post( $id );
	if ( ! $p || 'efbts_document' !== $p->post_type ) { status_header( 404 ); wp_die( 'That file is gone.', 'Team office', array( 'response' => 404 ) ); }
	$ext  = get_post_meta( $id, '_efbts_ext', true );
	$mime = get_post_meta( $id, '_efbts_mime', true ) ?: 'application/octet-stream';
	$data = null; $path = null;
	if ( $b64 = get_post_meta( $id, '_efbts_data', true ) ) $data = base64_decode( $b64 );
	else {
		$path = efbts_office_dir() . '/' . basename( (string) get_post_meta( $id, '_efbts_file', true ) );
		if ( ! is_file( $path ) ) { status_header( 404 ); wp_die( 'That file is missing from the server.', 'Team office', array( 'response' => 404 ) ); }
	}
	$inline = 'view' === $mode && ( 'pdf' === $ext || 0 === strpos( $mime, 'image/' ) );
	$fname  = sanitize_file_name( $p->post_title ) . '.' . $ext;
	while ( ob_get_level() ) ob_end_clean();
	header( 'Content-Type: ' . $mime );
	header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . str_replace( array( '"', '\\' ), '', $fname ) . '"; filename*=UTF-8\'\'' . rawurlencode( $fname ) );
	header( 'Content-Length: ' . ( null !== $data ? strlen( $data ) : filesize( $path ) ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: private, no-store' );
	if ( 0 === strpos( $mime, 'image/' ) ) header( "Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'" );
	if ( null !== $data ) echo $data; else readfile( $path );
	exit;
}, 1 );

/* /members and /office (old addresses) go to /team-office. */
add_action( 'template_redirect', function () {
	if ( ! is_404() ) return;
	$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' );
	$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	if ( $home && 0 === strpos( $path, $home ) ) $path = trim( substr( $path, strlen( $home ) ), '/' );
	if ( in_array( $path, array( 'members', 'office' ), true ) ) { wp_safe_redirect( home_url( '/team-office/' ), 301 ); exit; }
} );
add_filter( 'wp_robots', function ( $r ) {
	if ( is_page( 'team-office' ) ) { $r['noindex'] = true; $r['nofollow'] = true; }
	return $r;
} );

/* ---------- Block ---------- */
function efbts_block_team_office( $attrs ) {
	wp_enqueue_script( 'efbts-office', EFBTS_CORE_URL . 'assets/office.js', array(), EFBTS_CORE_VERSION, true );
	$cfg = array(
		'api'     => esc_url_raw( rest_url( 'efbts/v1/office' ) ),
		'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
		'domain'  => efbts_office_domain_label(),
		'kinds'   => efbts_office_kinds(),
		'accept'  => '.' . implode( ',.', array_keys( efbts_office_types() ) ),
		'maxMb'   => 6,
		'preview' => efbts_preview_codes(),
	);
	return '<div class="' . esc_attr( efbts_class( $attrs, 'efbts-office' ) ) . '" id="team-office" data-config="' . esc_attr( wp_json_encode( $cfg ) ) . '"><p class="text-muted">Loading…</p><noscript><p class="text-muted">The Team office needs JavaScript turned on.</p></noscript></div>';
}

/* ---------- wp-admin list (administrators only) ---------- */
add_filter( 'manage_efbts_document_posts_columns', function ( $c ) {
	return array( 'cb' => $c['cb'], 'title' => 'Name', 'efbts_kind' => 'Kind', 'efbts_size' => 'Size', 'efbts_by' => 'Uploaded by', 'date' => 'Date', 'efbts_open' => 'File' );
} );
add_action( 'manage_efbts_document_posts_custom_column', function ( $col, $id ) {
	if ( 'efbts_kind' === $col ) echo esc_html( get_post_meta( $id, '_efbts_kind', true ) );
	if ( 'efbts_size' === $col ) echo esc_html( size_format( (int) get_post_meta( $id, '_efbts_size', true ), 1 ) );
	if ( 'efbts_by' === $col ) echo esc_html( get_post_meta( $id, '_efbts_by', true ) );
	if ( 'efbts_open' === $col ) echo '<a href="' . esc_url( add_query_arg( array( 'efbts_office_file' => $id, 'mode' => 'view' ), home_url( '/' ) ) ) . '" target="_blank">View</a> · <a href="' . esc_url( add_query_arg( array( 'efbts_office_file' => $id, 'mode' => 'download' ), home_url( '/' ) ) ) . '">Download</a>';
}, 10, 2 );
add_action( 'add_meta_boxes_efbts_document', function ( $post ) {
	add_meta_box( 'efbts_doc', 'File', function ( $post ) {
		$id = $post->ID;
		echo '<p><strong>Kind:</strong> ' . esc_html( get_post_meta( $id, '_efbts_kind', true ) ) . ' &nbsp; <strong>Size:</strong> ' . esc_html( size_format( (int) get_post_meta( $id, '_efbts_size', true ), 1 ) ) . ' &nbsp; <strong>Uploaded by:</strong> ' . esc_html( get_post_meta( $id, '_efbts_by', true ) ) . '</p>';
		echo '<p><a class="button" target="_blank" href="' . esc_url( add_query_arg( array( 'efbts_office_file' => $id, 'mode' => 'view' ), home_url( '/' ) ) ) . '">View</a> <a class="button" href="' . esc_url( add_query_arg( array( 'efbts_office_file' => $id, 'mode' => 'download' ), home_url( '/' ) ) ) . '">Download</a></p>';
		echo '<p class="description">New files are added on the <a href="' . esc_url( home_url( '/team-office/' ) ) . '">Team office page</a>. To remove a file, move it to the Trash and empty the Trash.</p>';
	}, 'efbts_document', 'normal', 'high' );
} );

/* Settings page (administrators only). */
add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=efbts_document', 'Team office settings', 'Settings', 'efbts_manage_office', 'efbts-office', function () {
		if ( ! current_user_can( 'efbts_manage_office' ) ) wp_die( 'Sorry, only administrators can open this page.' );
		$s = efbts_office_settings();
		if ( isset( $_POST['efbts_office_save'] ) && check_admin_referer( 'efbts_office_settings' ) ) {
			$s['domain'] = sanitize_text_field( wp_unslash( $_POST['domain'] ?? 'efbts.ca' ) ) ?: 'efbts.ca';
			$s['allow']  = sanitize_textarea_field( wp_unslash( $_POST['allow'] ?? '' ) );
			update_option( 'efbts_office', $s );
			echo '<div class="notice notice-success"><p>Saved.</p></div>';
		}
		echo '<div class="wrap"><h1>Team office settings</h1><form method="post">';
		wp_nonce_field( 'efbts_office_settings' );
		echo '<table class="form-table"><tr><th><label for="d">Email domain that can sign in</label></th><td><input id="d" class="regular-text" name="domain" value="' . esc_attr( $s['domain'] ) . '"><p class="description">For example efbts.ca. Separate several with commas.</p></td></tr>';
		echo '<tr><th><label for="a">Other addresses allowed</label></th><td><textarea id="a" class="large-text" rows="3" name="allow">' . esc_textarea( $s['allow'] ) . '</textarea><p class="description">Optional. One email per line, for people without an ' . esc_html( efbts_office_domain_label() ) . ' address.</p></td></tr></table>';
		echo '<p><button class="button button-primary" name="efbts_office_save" value="1">Save</button></p></form>';
		echo '<h2>Where files are kept</h2>';
		if ( 'db' === efbts_office_storage() ) echo '<p>Preview mode: files are kept in the database (WordPress Playground only).</p>';
		else {
			echo '<p><code>' . esc_html( efbts_office_dir() ) . '</code></p>';
			echo efbts_office_dir_inside_web_root() ? '<p>This folder is inside the website folder. It is protected by deny rules for Apache/LiteSpeed (.htaccess) and IIS (web.config). On nginx, add the rule from the plugin README, or set <code>EFBTS_MEMBERS_DIR</code> in wp-config.php to a folder outside the website.</p>' : '<p>This folder is outside the website folder, so it cannot be opened from the web.</p>';
		}
		echo '</div>';
	} );
} );
