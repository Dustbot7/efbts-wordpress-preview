<?php
defined( 'ABSPATH' ) || exit;

/**
 * Members-only back office.
 *
 *  - "Members" role: can sign in on the website's /members page and use the document library. Nothing else.
 *  - Documents are stored in a PROTECTED folder (outside the web root when the host allows it, otherwise in
 *    wp-content/efbts-private with deny rules) and only ever sent through efbts_members_serve_download(),
 *    which checks that the visitor is signed in and allowed.
 *  - Member accounts must use an allowed email domain (default efbts.ca, editable under Members → Settings).
 */

const EFBTS_MEMBER_ROLE = 'efbts_member';
const EFBTS_MEMBERS_CAP = 'efbts_members_area';

/* ---------------------------------------------------------------------------------------------
 * Setup: role, capabilities, document type, categories
 * ------------------------------------------------------------------------------------------- */

function efbts_members_default_categories() {
	return array( 'Bylaws', 'Insurance', 'Minutes', 'Financials', 'Other' );
}

/** File types a member may upload (extension => download mime type). Filterable. */
function efbts_members_allowed_types() {
	return apply_filters( 'efbts_members_allowed_types', array(
		'pdf'  => 'application/pdf',
		'doc'  => 'application/msword',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'xls'  => 'application/vnd.ms-excel',
		'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'ppt'  => 'application/vnd.ms-powerpoint',
		'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'odt'  => 'application/vnd.oasis.opendocument.text',
		'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
		'txt'  => 'text/plain',
		'csv'  => 'text/csv',
		'rtf'  => 'application/rtf',
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'gif'  => 'image/gif',
	) );
}

function efbts_members_max_bytes() {
	$limit = (int) get_option( 'efbts_members_max_mb', 25 );
	$limit = max( 1, $limit ) * MB_IN_BYTES;
	return (int) min( $limit, wp_max_upload_size() ?: $limit );
}

function efbts_members_register_types() {
	register_post_type( 'efbts_document', array(
		'labels'             => array( 'name' => 'Member documents', 'singular_name' => 'Document', 'menu_name' => 'Documents', 'all_items' => 'All documents', 'edit_item' => 'Edit document', 'search_items' => 'Search documents', 'not_found' => 'No documents yet. Members upload them on the website Members page.' ),
		'public'             => false,
		'publicly_queryable' => false,
		'exclude_from_search' => true,
		'show_ui'            => true,
		'show_in_menu'       => 'efbts-members',
		'show_in_rest'       => false,
		'has_archive'        => false,
		'rewrite'            => false,
		'query_var'          => false,
		'supports'           => array( 'title' ),
		'capability_type'    => array( 'efbts_document', 'efbts_documents' ),
		'map_meta_cap'       => true,
		'capabilities'       => array( 'create_posts' => 'do_not_allow' ), // documents are added from the website Members page
	) );
	register_taxonomy( 'efbts_doc_cat', 'efbts_document', array(
		'labels'            => array( 'name' => 'Document categories', 'singular_name' => 'Category', 'menu_name' => 'Categories' ),
		'public'            => false,
		'publicly_queryable' => false,
		'show_ui'           => true,
		'show_in_menu'      => true,
		'show_in_rest'      => false,
		'hierarchical'      => true,
		'show_admin_column' => true,
		'rewrite'           => false,
		'query_var'         => false,
		'capabilities'      => array( 'manage_terms' => 'manage_options', 'edit_terms' => 'manage_options', 'delete_terms' => 'manage_options', 'assign_terms' => 'manage_options' ),
	) );
}
add_action( 'init', 'efbts_members_register_types', 10 );

/** Idempotent: role, caps, default categories, private folder. Called on activation and after plugin updates. */
function efbts_members_install() {
	efbts_members_register_types();
	$caps = array( 'read' => true, EFBTS_MEMBERS_CAP => true );
	$role = get_role( EFBTS_MEMBER_ROLE );
	if ( ! $role ) {
		add_role( EFBTS_MEMBER_ROLE, 'Members', $caps );
	} else {
		foreach ( $caps as $c => $g ) { $role->add_cap( $c, $g ); }
	}
	$admin = get_role( 'administrator' );
	if ( $admin ) {
		// Do NOT map these to manage_options: custom post type meta caps must have their own names.
		foreach ( array( EFBTS_MEMBERS_CAP, 'edit_efbts_documents', 'edit_others_efbts_documents', 'publish_efbts_documents', 'read_private_efbts_documents', 'delete_efbts_documents', 'delete_private_efbts_documents', 'delete_published_efbts_documents', 'delete_others_efbts_documents', 'edit_private_efbts_documents', 'edit_published_efbts_documents' ) as $c ) {
			if ( ! $admin->has_cap( $c ) ) $admin->add_cap( $c );
		}
	}
	foreach ( efbts_members_default_categories() as $name ) {
		if ( ! term_exists( $name, 'efbts_doc_cat' ) ) wp_insert_term( $name, 'efbts_doc_cat' );
	}
	efbts_members_dir();
}

function efbts_members_url() {
	return apply_filters( 'efbts_members_url', home_url( '/members/' ) );
}

/* ---------------------------------------------------------------------------------------------
 * Protected storage
 * ------------------------------------------------------------------------------------------- */

/**
 * 'files' (default, real hosting): documents live in the protected folder below.
 * 'db' is used ONLY by the throwaway WordPress Playground preview (set by seed/demo-members.php), because a
 * Playground sandbox cannot keep a private folder between requests. Never enable it on a real site.
 */
function efbts_members_storage_mode() {
	return 'db' === get_option( 'efbts_members_storage', 'files' ) ? 'db' : 'files';
}

/**
 * Folder where documents live. Order of preference:
 *   1. define( 'EFBTS_MEMBERS_DIR', '/path/outside/web/root' ) in wp-config.php
 *   2. a folder next to the WordPress folder (outside the web root on most hosts)
 *   3. wp-content/efbts-private (blocked by .htaccess on Apache/LiteSpeed; nginx needs a rule, see README)
 */
function efbts_members_dir() {
	static $dir = null;
	if ( null !== $dir ) return $dir;
	if ( defined( 'EFBTS_MEMBERS_DIR' ) && EFBTS_MEMBERS_DIR ) {
		$c = rtrim( EFBTS_MEMBERS_DIR, '/\\' );
	} else {
		$parent = dirname( untrailingslashit( ABSPATH ) );
		$cand   = rtrim( $parent, '/\\' ) . '/efbts-private';
		if ( ( is_dir( $cand ) && is_writable( $cand ) ) || ( ! is_dir( $cand ) && is_dir( $parent ) && is_writable( $parent ) ) ) {
			$c = $cand;
		} else {
			$c = untrailingslashit( WP_CONTENT_DIR ) . '/efbts-private';
		}
	}
	$c = apply_filters( 'efbts_members_dir', $c );
	if ( ! is_dir( $c ) ) wp_mkdir_p( $c );
	if ( is_dir( $c ) ) {
		$ht = $c . '/.htaccess';
		if ( ! file_exists( $ht ) ) {
			@file_put_contents( $ht, "# EFBTS member documents: never serve directly. Files are sent by PHP after a login check.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\nOptions -Indexes\n" );
		}
		if ( ! file_exists( $c . '/index.php' ) ) @file_put_contents( $c . '/index.php', "<?php // Silence is golden.\n" );
		if ( ! file_exists( $c . '/web.config' ) ) {
			@file_put_contents( $c . '/web.config', "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n" );
		}
	}
	$dir = $c;
	return $dir;
}

/** True when the storage folder sits inside the website folder (then the deny rules are what protects it). */
function efbts_members_dir_is_inside_web_root() {
	$d = realpath( efbts_members_dir() );
	$w = realpath( ABSPATH );
	return $d && $w && 0 === strpos( trailingslashit( $d ), trailingslashit( $w ) );
}

function efbts_members_file_path( $stored ) {
	return efbts_members_dir() . '/' . basename( $stored );
}

/* ---------------------------------------------------------------------------------------------
 * Who is allowed in
 * ------------------------------------------------------------------------------------------- */

function efbts_members_allowed_domains() {
	$raw = (string) get_option( 'efbts_member_domains', 'efbts.ca' );
	$out = array();
	foreach ( preg_split( '/[\s,;]+/', strtolower( $raw ) ) as $d ) {
		$d = ltrim( trim( $d ), '@' );
		if ( $d ) $out[] = $d;
	}
	return array_values( array_unique( $out ) );
}

/** An empty list in settings means "no restriction". */
function efbts_members_email_allowed( $email ) {
	$domains = efbts_members_allowed_domains();
	if ( ! $domains ) return true;
	$at = strrpos( (string) $email, '@' );
	if ( false === $at ) return false;
	return in_array( strtolower( substr( $email, $at + 1 ) ), $domains, true );
}

/** Enforce the email rule when an admin creates or edits a user with the Members role. */
add_action( 'user_profile_update_errors', function ( $errors, $update, $user ) {
	$role = isset( $user->role ) ? $user->role : '';
	if ( ! $role && ! empty( $user->ID ) ) {
		$u = get_userdata( $user->ID );
		$role = $u && in_array( EFBTS_MEMBER_ROLE, (array) $u->roles, true ) ? EFBTS_MEMBER_ROLE : '';
	}
	if ( EFBTS_MEMBER_ROLE === $role && ! empty( $user->user_email ) && ! efbts_members_email_allowed( $user->user_email ) ) {
		$errors->add( 'efbts_member_domain', 'Members must use an email address ending in ' . implode( ' or ', array_map( function ( $d ) { return '@' . $d; }, efbts_members_allowed_domains() ) ) . '. You can change this under Members → Settings.' );
	}
}, 10, 3 );

function efbts_is_member_only( $user = null ) {
	$user = $user ?: wp_get_current_user();
	return $user && $user->exists() && in_array( EFBTS_MEMBER_ROLE, (array) $user->roles, true ) && ! user_can( $user, 'edit_posts' );
}

/** Members never see the dashboard: send them to the website Members page. */
add_action( 'admin_init', function () {
	if ( wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) return;
	$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( $_SERVER['SCRIPT_NAME'] ) : '';
	if ( 'admin-post.php' === $script ) return;
	if ( efbts_is_member_only() ) { wp_safe_redirect( efbts_members_url() ); exit; }
} );
add_filter( 'show_admin_bar', function ( $show ) { return efbts_is_member_only() ? false : $show; } );
add_filter( 'login_redirect', function ( $to, $requested, $user ) {
	if ( $user && ! is_wp_error( $user ) && efbts_is_member_only( $user ) ) return efbts_members_url();
	return $to;
}, 10, 3 );

/* Sign-in failures on the Members page go back to the Members page, and repeated failures are slowed down. */
add_action( 'wp_login_failed', function () {
	$k = 'efbts_lf_' . md5( efbts_ballot_client_ip() );
	set_transient( $k, (int) get_transient( $k ) + 1, 15 * MINUTE_IN_SECONDS );
	if ( ! empty( $_POST['efbts_members_login'] ) ) {
		wp_safe_redirect( add_query_arg( 'login', 'failed', efbts_members_url() ) );
		exit;
	}
} );
add_filter( 'authenticate', function ( $user ) {
	// Priority 100 so this also overrides a correct password while the IP address is locked out.
	if ( (int) get_transient( 'efbts_lf_' . md5( efbts_ballot_client_ip() ) ) >= 10 ) {
		return new WP_Error( 'efbts_throttled', 'Too many sign-in attempts. Please wait 15 minutes and try again.' );
	}
	return $user;
}, 100 );

/* The Members page is for signed-in use: never cache it, never index it. */
add_action( 'template_redirect', function () {
	if ( is_singular() && has_block( 'efbts/members-area', get_queried_object() ) ) {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
	}
} );
add_filter( 'wp_robots', function ( $r ) {
	if ( is_singular() && has_block( 'efbts/members-area', get_queried_object() ) ) { $r['noindex'] = true; $r['nofollow'] = true; unset( $r['max-image-preview'] ); }
	return $r;
} );
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $type ) {
	if ( 'page' === $type ) {
		$p = get_page_by_path( 'members' );
		if ( $p ) $args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), array( $p->ID ) );
	}
	return $args;
}, 10, 2 );

/* ---------------------------------------------------------------------------------------------
 * Documents: store, change, delete, serve
 * ------------------------------------------------------------------------------------------- */

/**
 * Adds one document. $args: tmp (path), name (original file name), title, category (name), notes, author,
 * is_upload (true for PHP uploads, false for files created by code such as the demo seed).
 * Returns the new post ID or WP_Error.
 */
function efbts_members_add_document( $args ) {
	$name  = sanitize_file_name( wp_unslash( $args['name'] ?? '' ) );
	$ext   = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	$types = efbts_members_allowed_types();
	if ( ! $name || ! isset( $types[ $ext ] ) ) {
		return new WP_Error( 'type', 'That file type is not allowed. Use PDF, Word, Excel, PowerPoint, text, CSV or an image.' );
	}
	$tmp = $args['tmp'] ?? '';
	if ( ! $tmp || ! file_exists( $tmp ) ) return new WP_Error( 'missing', 'No file was received.' );
	$size = (int) filesize( $tmp );
	if ( $size <= 0 ) return new WP_Error( 'empty', 'That file is empty.' );
	if ( $size > efbts_members_max_bytes() ) return new WP_Error( 'size', 'That file is too large. The limit is ' . size_format( efbts_members_max_bytes() ) . '.' );

	$blob = null; $stored = ''; $dest = '';
	if ( 'db' === efbts_members_storage_mode() ) {
		$blob = base64_encode( (string) file_get_contents( $tmp ) ); // Playground preview only
	} else {
		$stored = bin2hex( random_bytes( 16 ) ) . '.dat'; // never a real extension: cannot be executed even by accident
		$dest   = efbts_members_file_path( $stored );
		$ok = ! empty( $args['is_upload'] ) ? move_uploaded_file( $tmp, $dest ) : copy( $tmp, $dest );
		if ( ! $ok ) return new WP_Error( 'move', 'The file could not be saved on the server.' );
		@chmod( $dest, 0640 );
	}

	$title = sanitize_text_field( wp_unslash( $args['title'] ?? '' ) );
	if ( '' === $title ) $title = pathinfo( $name, PATHINFO_FILENAME );
	$id = wp_insert_post( array(
		'post_type'    => 'efbts_document',
		'post_status'  => 'publish',
		'post_title'   => $title,
		'post_content' => sanitize_textarea_field( wp_unslash( $args['notes'] ?? '' ) ),
		'post_excerpt' => $name, // searchable
		'post_author'  => (int) ( $args['author'] ?? get_current_user_id() ),
	), true );
	if ( is_wp_error( $id ) ) { if ( $dest ) @unlink( $dest ); return $id; }
	if ( null !== $blob ) update_post_meta( $id, '_efbts_blob', wp_slash( $blob ) ); else update_post_meta( $id, '_efbts_file', $stored );
	update_post_meta( $id, '_efbts_name', $name );
	update_post_meta( $id, '_efbts_ext', $ext );
	update_post_meta( $id, '_efbts_size', $size );
	efbts_members_set_category( $id, $args['category'] ?? 'Other' );
	return (int) $id;
}

function efbts_members_set_category( $id, $name ) {
	$term = term_exists( (string) $name, 'efbts_doc_cat' );
	if ( ! $term ) $term = term_exists( 'Other', 'efbts_doc_cat' );
	if ( $term ) wp_set_object_terms( $id, array( (int) ( is_array( $term ) ? $term['term_id'] : $term ) ), 'efbts_doc_cat' );
}

/** Delete the stored file whenever a document goes away (from the website or from wp-admin). */
add_action( 'before_delete_post', function ( $post_id ) {
	if ( 'efbts_document' !== get_post_type( $post_id ) ) return;
	$f = get_post_meta( $post_id, '_efbts_file', true );
	if ( $f && file_exists( efbts_members_file_path( $f ) ) ) @unlink( efbts_members_file_path( $f ) );
} );

function efbts_members_can_delete( $post ) {
	return current_user_can( 'manage_options' ) || (int) $post->post_author === get_current_user_id();
}

function efbts_members_back( $msg, $extra = array() ) {
	wp_safe_redirect( add_query_arg( array_merge( array( 'efbts_msg' => $msg ), $extra ), efbts_members_url() ) . '#documents' );
	exit;
}

function efbts_members_require_member() {
	if ( ! is_user_logged_in() ) { wp_safe_redirect( add_query_arg( 'login', 'required', efbts_members_url() ) ); exit; }
	if ( ! current_user_can( EFBTS_MEMBERS_CAP ) ) wp_die( 'You do not have access to the members area.', 'Not allowed', array( 'response' => 403 ) );
}

add_action( 'admin_post_nopriv_efbts_doc_upload', 'efbts_members_require_member' );
add_action( 'admin_post_nopriv_efbts_doc_edit', 'efbts_members_require_member' );
add_action( 'admin_post_nopriv_efbts_doc_delete', 'efbts_members_require_member' );

add_action( 'admin_post_efbts_doc_upload', function () {
	efbts_members_require_member();
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'efbts_doc_upload' ) ) efbts_members_back( 'expired' );
	$f = isset( $_FILES['efbts_file'] ) ? $_FILES['efbts_file'] : null;
	if ( ! $f || UPLOAD_ERR_NO_FILE === $f['error'] ) efbts_members_back( 'nofile' );
	if ( UPLOAD_ERR_OK !== $f['error'] ) efbts_members_back( 'toolarge' );
	$r = efbts_members_add_document( array(
		'tmp' => $f['tmp_name'], 'name' => $f['name'], 'is_upload' => true,
		'title' => $_POST['efbts_title'] ?? '', 'category' => sanitize_text_field( wp_unslash( $_POST['efbts_cat'] ?? 'Other' ) ),
		'notes' => $_POST['efbts_notes'] ?? '', 'author' => get_current_user_id(),
	) );
	if ( is_wp_error( $r ) ) efbts_members_back( 'err_' . $r->get_error_code() );
	efbts_members_back( 'uploaded' );
} );

add_action( 'admin_post_efbts_doc_edit', function () {
	efbts_members_require_member();
	$id = (int) ( $_POST['doc'] ?? 0 );
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'efbts_doc_edit_' . $id ) ) efbts_members_back( 'expired' );
	$p = get_post( $id );
	if ( ! $p || 'efbts_document' !== $p->post_type ) efbts_members_back( 'missing' );
	$title = sanitize_text_field( wp_unslash( $_POST['efbts_title'] ?? '' ) );
	if ( '' !== $title ) wp_update_post( array( 'ID' => $id, 'post_title' => $title ) );
	efbts_members_set_category( $id, sanitize_text_field( wp_unslash( $_POST['efbts_cat'] ?? 'Other' ) ) );
	efbts_members_back( 'saved' );
} );

add_action( 'admin_post_efbts_doc_delete', function () {
	efbts_members_require_member();
	$id = (int) ( $_POST['doc'] ?? 0 );
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'efbts_doc_delete_' . $id ) ) efbts_members_back( 'expired' );
	$p = get_post( $id );
	if ( ! $p || 'efbts_document' !== $p->post_type ) efbts_members_back( 'missing' );
	if ( ! efbts_members_can_delete( $p ) ) wp_die( 'Only the person who uploaded a document, or an administrator, can delete it.', 'Not allowed', array( 'response' => 403 ) );
	wp_delete_post( $id, true );
	efbts_members_back( 'deleted' );
} );

/** Auth-checked download. The only way to reach a stored file. */
add_action( 'init', function () {
	if ( ! isset( $_GET['efbts_dl'] ) ) return;
	if ( ! is_user_logged_in() ) {
		nocache_headers();
		wp_safe_redirect( add_query_arg( 'login', 'required', efbts_members_url() ) );
		exit;
	}
	if ( ! current_user_can( EFBTS_MEMBERS_CAP ) ) wp_die( 'You do not have access to the members area.', 'Not allowed', array( 'response' => 403 ) );
	$id = (int) $_GET['efbts_dl'];
	$p  = get_post( $id );
	if ( ! $p || 'efbts_document' !== $p->post_type || 'publish' !== $p->post_status ) wp_die( 'That document was not found.', 'Not found', array( 'response' => 404 ) );
	$stored = get_post_meta( $id, '_efbts_file', true );
	$path   = $stored ? efbts_members_file_path( $stored ) : '';
	$blob   = $stored ? '' : (string) get_post_meta( $id, '_efbts_blob', true ); // Playground preview storage
	if ( ! $blob && ( ! $path || ! is_readable( $path ) ) ) wp_die( 'That file is no longer available.', 'Not found', array( 'response' => 404 ) );
	$data = $blob ? base64_decode( $blob ) : null;
	$name  = get_post_meta( $id, '_efbts_name', true ) ?: 'document';
	$ext   = get_post_meta( $id, '_efbts_ext', true );
	$types = efbts_members_allowed_types();
	$mime  = isset( $types[ $ext ] ) ? $types[ $ext ] : 'application/octet-stream';
	while ( ob_get_level() ) ob_end_clean();
	nocache_headers();
	header( 'Content-Type: ' . $mime );
	header( 'Content-Disposition: attachment; filename="' . str_replace( array( '"', '\\' ), '', $name ) . '"; filename*=UTF-8\'\'' . rawurlencode( $name ) );
	header( 'Content-Length: ' . ( null !== $data ? strlen( $data ) : filesize( $path ) ) );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: private, no-store, max-age=0' );
	header( 'X-Robots-Tag: noindex, nofollow' );
	if ( null !== $data ) echo $data; else readfile( $path );
	exit;
}, 5 );

/* ---------------------------------------------------------------------------------------------
 * Front end: /members (block "efbts/members-area")
 * ------------------------------------------------------------------------------------------- */

function efbts_members_messages() {
	return array(
		'uploaded'    => array( 'ok', 'Uploaded. The document is in the library below.' ),
		'saved'       => array( 'ok', 'Saved.' ),
		'deleted'     => array( 'ok', 'Document deleted.' ),
		'nofile'      => array( 'err', 'Choose a file to upload first.' ),
		'toolarge'    => array( 'err', 'That file is too large to upload. The limit is ' . size_format( efbts_members_max_bytes() ) . '.' ),
		'err_type'    => array( 'err', 'That file type is not allowed. Use PDF, Word, Excel, PowerPoint, text, CSV or an image.' ),
		'err_size'    => array( 'err', 'That file is too large. The limit is ' . size_format( efbts_members_max_bytes() ) . '.' ),
		'err_empty'   => array( 'err', 'That file is empty.' ),
		'err_missing' => array( 'err', 'No file was received. Please try again.' ),
		'err_move'    => array( 'err', 'The file could not be saved on the server. Please tell an administrator.' ),
		'expired'     => array( 'err', 'That page was open too long. Please try again.' ),
		'missing'     => array( 'err', 'That document no longer exists.' ),
	);
}

function efbts_members_demo_note( $signed_in ) {
	if ( ! get_option( 'efbts_demo_mode' ) ) return '';
	$email = get_option( 'efbts_demo_member_email', '' );
	$pass  = get_option( 'efbts_demo_member_pass', '' );
	if ( $signed_in ) {
		return '<p class="efbts-notice efbts-notice--demo" role="note"><strong>Preview demo.</strong> You are signed in as the preview administrator. To see the member experience, use <em>Log out</em> below and sign in with the demo member account shown on the sign-in screen. Everything resets when this preview is reopened.</p>';
	}
	return '<p class="efbts-notice efbts-notice--demo" role="note" data-efbts-demo="1"><strong>Preview demo account.</strong> Email <code class="efbts-demo-email">' . esc_html( $email ) . '</code> · password <code class="efbts-demo-pass">' . esc_html( $pass ) . '</code>. Anything uploaded here disappears when the preview is reopened.</p>';
}

function efbts_block_members_area( $attrs ) {
	if ( ! is_user_logged_in() ) return efbts_members_login_view();
	if ( ! current_user_can( EFBTS_MEMBERS_CAP ) ) {
		return '<div class="efbts-members efbts-members--denied"><p class="efbts-notice efbts-notice--err" role="alert">You are signed in, but this account does not have access to the members area. Please contact an administrator.</p><p><a class="efbts-btn efbts-btn--outline" href="' . esc_url( wp_logout_url( efbts_members_url() ) ) . '">Log out</a></p></div>';
	}
	return efbts_members_library_view();
}

function efbts_members_login_view() {
	$q = isset( $_GET['login'] ) ? sanitize_key( $_GET['login'] ) : '';
	$h = '<div class="efbts-members efbts-members--login">';
	$h .= efbts_members_demo_note( false );
	if ( 'failed' === $q ) $h .= '<p class="efbts-notice efbts-notice--err" role="alert">That email or password did not work. Please try again, or use “Forgot your password?”.</p>';
	elseif ( 'required' === $q ) $h .= '<p class="efbts-notice efbts-notice--err" role="alert">Please sign in to see the members documents.</p>';
	elseif ( isset( $_GET['loggedout'] ) ) $h .= '<p class="efbts-notice efbts-notice--ok" role="status">You are signed out.</p>';
	$domains = efbts_members_allowed_domains();
	$h .= '<div class="efbts-members__card"><h2 class="efbts-members__title">Members sign in</h2>';
	$h .= '<p class="efbts-members__lede">For EFBTS volunteers' . ( $domains ? ' with an @' . esc_html( implode( ' or @', $domains ) ) . ' email address' : '' ) . '. Documents here are private and are not on the public website.</p>';
	$h .= '<form class="efbts-form efbts-members__login" method="post" action="' . esc_url( wp_login_url() ) . '">';
	$h .= '<input type="hidden" name="redirect_to" value="' . esc_url( efbts_members_url() ) . '"><input type="hidden" name="efbts_members_login" value="1">';
	$h .= '<p><label for="efbts-m-email">Email</label><input id="efbts-m-email" type="text" name="log" inputmode="email" autocomplete="username" autocapitalize="off" required></p>';
	$h .= '<p><label for="efbts-m-pass">Password</label><input id="efbts-m-pass" type="password" name="pwd" autocomplete="current-password" required></p>';
	$h .= '<p class="efbts-members__remember"><label><input type="checkbox" name="rememberme" value="forever"> Keep me signed in on this device</label></p>';
	$h .= '<p><button type="submit" class="efbts-btn efbts-btn--ember efbts-members__signin">Sign in</button></p>';
	$h .= '<p class="efbts-members__forgot"><a href="' . esc_url( wp_lostpassword_url( efbts_members_url() ) ) . '">Forgot your password?</a></p>';
	$h .= '</form></div></div>';
	return $h;
}

function efbts_members_library_view() {
	$user = wp_get_current_user();
	$msgs = efbts_members_messages();
	$msg  = isset( $_GET['efbts_msg'] ) ? sanitize_key( $_GET['efbts_msg'] ) : '';
	$q    = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
	$cat  = isset( $_GET['cat'] ) ? sanitize_title( wp_unslash( $_GET['cat'] ) ) : '';
	$page = max( 1, (int) ( $_GET['dpage'] ?? 1 ) );
	$cats = get_terms( array( 'taxonomy' => 'efbts_doc_cat', 'hide_empty' => false, 'orderby' => 'term_id' ) );
	if ( is_wp_error( $cats ) ) $cats = array();
	$post_url = esc_url( admin_url( 'admin-post.php' ) );
	$base     = efbts_members_url();

	$h  = '<div class="efbts-members efbts-members--library">';
	$h .= efbts_members_demo_note( true );
	$h .= '<div class="efbts-members__bar"><p class="efbts-members__who">Signed in as <strong>' . esc_html( $user->display_name ) . '</strong></p><p class="efbts-members__bar-links">';
	if ( current_user_can( 'manage_options' ) ) $h .= '<a href="' . esc_url( admin_url( 'admin.php?page=efbts-members' ) ) . '">Manage members</a> · ';
	$h .= '<a href="' . esc_url( wp_logout_url( add_query_arg( 'loggedout', '1', $base ) ) ) . '">Log out</a></p></div>';
	if ( $msg && isset( $msgs[ $msg ] ) ) $h .= '<p class="efbts-notice efbts-notice--' . esc_attr( $msgs[ $msg ][0] ) . '" role="status">' . esc_html( $msgs[ $msg ][1] ) . '</p>';

	// Upload
	$h .= '<section class="efbts-members__card efbts-members__upload" aria-labelledby="efbts-up-h"><h2 id="efbts-up-h" class="efbts-members__title">Upload a document</h2>';
	$h .= '<form class="efbts-form" method="post" enctype="multipart/form-data" action="' . $post_url . '">';
	$h .= '<input type="hidden" name="action" value="efbts_doc_upload">' . wp_nonce_field( 'efbts_doc_upload', '_wpnonce', true, false );
	$h .= '<p><label for="efbts-up-file">File</label><input id="efbts-up-file" type="file" name="efbts_file" required></p>';
	$h .= '<p class="efbts-members__hint">PDF, Word, Excel, PowerPoint, text, CSV or image. Up to ' . esc_html( size_format( efbts_members_max_bytes() ) ) . '.</p>';
	$h .= '<p><label for="efbts-up-title">Title <span class="efbts-members__opt">(optional, the file name is used if empty)</span></label><input id="efbts-up-title" type="text" name="efbts_title" maxlength="150"></p>';
	$h .= '<p><label for="efbts-up-cat">Category</label><select id="efbts-up-cat" name="efbts_cat">';
	foreach ( $cats as $c ) $h .= '<option value="' . esc_attr( $c->name ) . '"' . selected( $c->name, 'Other', false ) . '>' . esc_html( $c->name ) . '</option>';
	$h .= '</select></p>';
	$h .= '<p><label for="efbts-up-notes">Notes <span class="efbts-members__opt">(optional)</span></label><textarea id="efbts-up-notes" name="efbts_notes" rows="2"></textarea></p>';
	$h .= '<p><button type="submit" class="efbts-btn efbts-btn--ember efbts-members__upload-btn">Upload</button></p></form></section>';

	// Library
	$qargs = array( 'post_type' => 'efbts_document', 'post_status' => 'publish', 'posts_per_page' => 25, 'paged' => $page, 'orderby' => 'date', 'order' => 'DESC' );
	if ( '' !== $q ) $qargs['s'] = $q;
	if ( $cat ) $qargs['tax_query'] = array( array( 'taxonomy' => 'efbts_doc_cat', 'field' => 'slug', 'terms' => $cat ) );
	$query = new WP_Query( $qargs );

	$h .= '<section id="documents" class="efbts-members__card" aria-labelledby="efbts-lib-h"><h2 id="efbts-lib-h" class="efbts-members__title">Document library</h2>';
	$h .= '<form class="efbts-members__search" method="get" action="' . esc_url( $base ) . '#documents" role="search"><label class="screen-reader-text" for="efbts-q">Search documents</label>';
	$h .= '<input id="efbts-q" type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Search by title or file name">';
	if ( $cat ) $h .= '<input type="hidden" name="cat" value="' . esc_attr( $cat ) . '">';
	$h .= '<button type="submit" class="efbts-btn efbts-btn--navy">Search</button></form>';
	$h .= '<ul class="efbts-members__chips" aria-label="Filter by category"><li><a class="efbts-chipfilter' . ( $cat ? '' : ' is-on' ) . '" href="' . esc_url( add_query_arg( array_filter( array( 'q' => $q ) ), $base ) . '#documents' ) . '">All</a></li>';
	foreach ( $cats as $c ) {
		$h .= '<li><a class="efbts-chipfilter' . ( $cat === $c->slug ? ' is-on' : '' ) . '" href="' . esc_url( add_query_arg( array_filter( array( 'q' => $q, 'cat' => $c->slug ) ), $base ) . '#documents' ) . '">' . esc_html( $c->name ) . ' <span class="efbts-chipfilter__n">' . (int) $c->count . '</span></a></li>';
	}
	$h .= '</ul>';

	if ( ! $query->have_posts() ) {
		$h .= '<p class="efbts-members__empty">' . ( ( '' !== $q || $cat ) ? 'No documents match. <a href="' . esc_url( $base . '#documents' ) . '">Show everything</a>.' : 'No documents yet. Use “Upload a document” above to add the first one.' ) . '</p>';
	} else {
		$h .= '<ul class="efbts-doclist">';
		foreach ( $query->posts as $p ) {
			$terms = wp_get_object_terms( $p->ID, 'efbts_doc_cat' );
			$tname = $terms && ! is_wp_error( $terms ) ? $terms[0]->name : 'Other';
			$ext   = strtoupper( (string) get_post_meta( $p->ID, '_efbts_ext', true ) );
			$by    = get_userdata( $p->post_author );
			$h .= '<li class="efbts-doc" data-doc="' . (int) $p->ID . '"><span class="efbts-doc__badge" aria-hidden="true">' . esc_html( $ext ?: 'FILE' ) . '</span><div class="efbts-doc__main">';
			$h .= '<p class="efbts-doc__title">' . esc_html( get_the_title( $p ) ) . ' <span class="efbts-tag">' . esc_html( $tname ) . '</span></p>';
			$h .= '<p class="efbts-doc__meta">' . esc_html( get_post_meta( $p->ID, '_efbts_name', true ) ) . ' · ' . esc_html( size_format( (int) get_post_meta( $p->ID, '_efbts_size', true ) ) ) . ' · uploaded by ' . esc_html( $by ? $by->display_name : 'a member' ) . ' on ' . esc_html( get_the_date( 'M j, Y', $p ) ) . '</p>';
			if ( $p->post_content ) $h .= '<p class="efbts-doc__notes">' . esc_html( $p->post_content ) . '</p>';
			$h .= '<div class="efbts-doc__actions"><a class="efbts-btn efbts-btn--navy efbts-btn--sm efbts-doc__download" href="' . esc_url( add_query_arg( 'efbts_dl', $p->ID, $base ) ) . '">Download</a>';
			$h .= '<details class="efbts-doc__edit"><summary class="efbts-btn efbts-btn--outline efbts-btn--sm">Edit</summary>';
			$h .= '<form class="efbts-form efbts-doc__editform" method="post" action="' . $post_url . '"><input type="hidden" name="action" value="efbts_doc_edit"><input type="hidden" name="doc" value="' . (int) $p->ID . '">' . wp_nonce_field( 'efbts_doc_edit_' . $p->ID, '_wpnonce', true, false );
			$h .= '<p><label for="efbts-et-' . (int) $p->ID . '">Title</label><input id="efbts-et-' . (int) $p->ID . '" type="text" name="efbts_title" value="' . esc_attr( get_the_title( $p ) ) . '" maxlength="150"></p>';
			$h .= '<p><label for="efbts-ec-' . (int) $p->ID . '">Category</label><select id="efbts-ec-' . (int) $p->ID . '" name="efbts_cat">';
			foreach ( $cats as $c ) $h .= '<option value="' . esc_attr( $c->name ) . '"' . selected( $c->name, $tname, false ) . '>' . esc_html( $c->name ) . '</option>';
			$h .= '</select></p><p><button type="submit" class="efbts-btn efbts-btn--navy efbts-btn--sm">Save</button></p></form></details>';
			if ( efbts_members_can_delete( $p ) ) {
				$h .= '<form class="efbts-doc__delete" method="post" action="' . $post_url . '" onsubmit="return confirm(\'Delete this document for everyone? This cannot be undone.\');"><input type="hidden" name="action" value="efbts_doc_delete"><input type="hidden" name="doc" value="' . (int) $p->ID . '">' . wp_nonce_field( 'efbts_doc_delete_' . $p->ID, '_wpnonce', true, false ) . '<button type="submit" class="efbts-btn efbts-btn--ghost efbts-btn--sm efbts-doc__delete-btn">Delete</button></form>';
			}
			$h .= '</div></div></li>';
		}
		$h .= '</ul>';
		if ( $query->max_num_pages > 1 ) {
			$h .= '<nav class="efbts-members__pages" aria-label="Pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'dpage', '%#%', $base ) . '#documents', 'format' => '', 'current' => $page, 'total' => $query->max_num_pages ) ) ) . '</nav>';
		}
	}
	wp_reset_postdata();
	$h .= '</section></div>';
	return $h;
}

/* ---------------------------------------------------------------------------------------------
 * wp-admin: Members menu (add members, list, settings, storage status)
 * ------------------------------------------------------------------------------------------- */

add_action( 'admin_menu', function () {
	add_menu_page( 'Members', 'Members', 'manage_options', 'efbts-members', 'efbts_members_admin_page', 'dashicons-lock', 30 );
	add_submenu_page( 'efbts-members', 'Members', 'Members & settings', 'manage_options', 'efbts-members', 'efbts_members_admin_page' );
}, 9 );

add_action( 'admin_post_efbts_member_add', function () {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.', 'Not allowed', array( 'response' => 403 ) );
	check_admin_referer( 'efbts_member_add' );
	$back = admin_url( 'admin.php?page=efbts-members' );
	$name  = sanitize_text_field( wp_unslash( $_POST['m_name'] ?? '' ) );
	$email = sanitize_email( wp_unslash( $_POST['m_email'] ?? '' ) );
	if ( ! is_email( $email ) ) { wp_safe_redirect( add_query_arg( 'efbts_n', 'bademail', $back ) ); exit; }
	if ( ! efbts_members_email_allowed( $email ) ) { wp_safe_redirect( add_query_arg( 'efbts_n', 'domain', $back ) ); exit; }
	if ( email_exists( $email ) || username_exists( $email ) ) { wp_safe_redirect( add_query_arg( 'efbts_n', 'exists', $back ) ); exit; }
	$parts = preg_split( '/\s+/', $name, 2 );
	$id = wp_insert_user( array(
		'user_login' => $email, 'user_email' => $email, 'user_pass' => wp_generate_password( 24 ),
		'display_name' => $name ?: $email, 'first_name' => $parts[0] ?? '', 'last_name' => $parts[1] ?? '', 'role' => EFBTS_MEMBER_ROLE,
	) );
	if ( is_wp_error( $id ) ) { wp_safe_redirect( add_query_arg( 'efbts_n', 'failed', $back ) ); exit; }
	$sent = false;
	if ( ! empty( $_POST['m_invite'] ) ) { wp_new_user_notification( $id, null, 'user' ); $sent = true; }
	wp_safe_redirect( add_query_arg( 'efbts_n', $sent ? 'added_invited' : 'added', $back ) );
	exit;
} );

add_action( 'admin_post_efbts_members_save', function () {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.', 'Not allowed', array( 'response' => 403 ) );
	check_admin_referer( 'efbts_members_save' );
	$raw = sanitize_text_field( wp_unslash( $_POST['efbts_member_domains'] ?? '' ) );
	$list = array();
	foreach ( preg_split( '/[\s,;]+/', strtolower( $raw ) ) as $d ) {
		$d = ltrim( trim( $d ), '@' );
		if ( $d && preg_match( '/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)+$/', $d ) ) $list[] = $d;
	}
	update_option( 'efbts_member_domains', implode( ', ', array_unique( $list ) ) );
	update_option( 'efbts_members_max_mb', max( 1, min( 200, (int) ( $_POST['efbts_members_max_mb'] ?? 25 ) ) ) );
	wp_safe_redirect( add_query_arg( 'efbts_n', 'saved', admin_url( 'admin.php?page=efbts-members' ) ) );
	exit;
} );

function efbts_members_admin_page() {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Not allowed.' );
	$notes = array(
		'added' => array( 'success', 'Member added. They have no password yet: use “Send a set-password email” from the Users screen, or tick the invite box next time.' ),
		'added_invited' => array( 'success', 'Member added and an email was sent with a link to choose a password.' ),
		'saved' => array( 'success', 'Settings saved.' ),
		'bademail' => array( 'error', 'That does not look like a valid email address.' ),
		'domain' => array( 'error', 'That email address is not on the allowed list below. Change the allowed domains first if this is intended.' ),
		'exists' => array( 'error', 'Someone with that email address already has an account.' ),
		'failed' => array( 'error', 'The account could not be created.' ),
	);
	$n = isset( $_GET['efbts_n'] ) ? sanitize_key( $_GET['efbts_n'] ) : '';
	$members = get_users( array( 'role' => EFBTS_MEMBER_ROLE, 'orderby' => 'display_name' ) );
	$domains = efbts_members_allowed_domains();
	$inside  = efbts_members_dir_is_inside_web_root();
	?>
	<div class="wrap"><h1>Members</h1>
	<?php if ( $n && isset( $notes[ $n ] ) ) echo '<div class="notice notice-' . esc_attr( $notes[ $n ][0] ) . '"><p>' . esc_html( $notes[ $n ][1] ) . '</p></div>'; ?>
	<p>Members sign in on the website at <a href="<?php echo esc_url( efbts_members_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( efbts_members_url() ); ?></a> and can upload, organize and download documents. They cannot see or change anything else on the site. Documents are listed under <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=efbts_document' ) ); ?>">Members → Documents</a>.</p>

	<h2>Add a member</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'efbts_member_add' ); ?>
		<input type="hidden" name="action" value="efbts_member_add">
		<table class="form-table" role="presentation">
			<tr><th><label for="m_name">Name</label></th><td><input type="text" id="m_name" name="m_name" class="regular-text" required></td></tr>
			<tr><th><label for="m_email">Email</label></th><td><input type="email" id="m_email" name="m_email" class="regular-text" required placeholder="name@<?php echo esc_attr( $domains ? $domains[0] : 'efbts.ca' ); ?>">
				<p class="description"><?php echo $domains ? 'Must end in @' . esc_html( implode( ' or @', $domains ) ) . '.' : 'Any email address is accepted (no domain restriction is set).'; ?></p></td></tr>
			<tr><th>Invitation</th><td><label><input type="checkbox" name="m_invite" value="1" checked> Email them a link to choose their own password</label></td></tr>
		</table>
		<?php submit_button( 'Add member' ); ?>
	</form>

	<h2>Current members (<?php echo count( $members ); ?>)</h2>
	<table class="widefat striped" style="max-width:900px"><thead><tr><th>Name</th><th>Email</th><th>Documents uploaded</th><th></th></tr></thead><tbody>
	<?php if ( ! $members ) echo '<tr><td colspan="4">No members yet.</td></tr>'; foreach ( $members as $m ) :
		$count = (int) count_user_posts( $m->ID, 'efbts_document' ); ?>
		<tr><td><?php echo esc_html( $m->display_name ); ?></td><td><?php echo esc_html( $m->user_email ); ?></td><td><?php echo (int) $count; ?></td>
		<td><a href="<?php echo esc_url( get_edit_user_link( $m->ID ) ); ?>">Edit / reset password / remove</a></td></tr>
	<?php endforeach; ?>
	</tbody></table>

	<h2>Settings</h2>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'efbts_members_save' ); ?>
		<input type="hidden" name="action" value="efbts_members_save">
		<table class="form-table" role="presentation">
			<tr><th><label for="efbts_member_domains">Allowed email domains</label></th><td>
				<input type="text" id="efbts_member_domains" name="efbts_member_domains" class="regular-text" value="<?php echo esc_attr( implode( ', ', $domains ) ); ?>" placeholder="efbts.ca">
				<p class="description">Member accounts must use one of these (separate with commas). Default: efbts.ca. Leave empty to allow any email address.</p></td></tr>
			<tr><th><label for="efbts_members_max_mb">Largest file (MB)</label></th><td>
				<input type="number" min="1" max="200" id="efbts_members_max_mb" name="efbts_members_max_mb" value="<?php echo (int) get_option( 'efbts_members_max_mb', 25 ); ?>" class="small-text">
				<p class="description">Your host may set a lower limit (currently <?php echo esc_html( size_format( wp_max_upload_size() ) ); ?>).</p></td></tr>
		</table>
		<?php submit_button( 'Save settings' ); ?>
	</form>

	<h2>Where files are stored</h2>
	<?php if ( 'db' === efbts_members_storage_mode() ) : ?>
		<div class="notice notice-info inline"><p><strong>Preview demo storage:</strong> in this throwaway preview, uploaded files are kept inside the preview's database and are never available as web addresses. A real site stores them in a protected folder (shown here when it is not a preview).</p></div>
	<?php else : ?>
	<p><code><?php echo esc_html( efbts_members_dir() ); ?></code></p>
	<?php endif; ?>
	<?php if ( 'db' === efbts_members_storage_mode() ) : elseif ( $inside ) : ?>
		<div class="notice notice-warning inline"><p><strong>This folder is inside the website folder.</strong> Apache and LiteSpeed hosts are protected by the <code>.htaccess</code> file placed in it. <strong>nginx hosts need this rule</strong> in the site config: <code>location ^~ /wp-content/efbts-private/ { deny all; return 404; }</code>. Better still, store files outside the website folder by adding <code>define( 'EFBTS_MEMBERS_DIR', '/home/youraccount/efbts-private' );</code> to <code>wp-config.php</code>.</p></div>
	<?php else : ?>
		<div class="notice notice-success inline"><p>This folder is <strong>outside the website folder</strong>, so files cannot be reached by a web address at all. They are only sent after the sign-in check.</p></div>
	<?php endif; ?>
	</div>
	<?php
}

/* Admin list columns for the documents screen */
add_filter( 'manage_efbts_document_posts_columns', function ( $c ) {
	return array( 'cb' => $c['cb'], 'title' => 'Title', 'taxonomy-efbts_doc_cat' => 'Category', 'efbts_file' => 'File', 'author' => 'Uploaded by', 'date' => 'Date' );
} );
add_action( 'manage_efbts_document_posts_custom_column', function ( $col, $id ) {
	if ( 'efbts_file' === $col ) {
		echo esc_html( get_post_meta( $id, '_efbts_name', true ) . ' (' . size_format( (int) get_post_meta( $id, '_efbts_size', true ) ) . ')' );
		$st = get_post_meta( $id, '_efbts_file', true );
		echo '<br><small class="efbts-stored" style="color:#777">' . ( $st ? 'stored as ' . esc_html( $st ) : 'stored in the preview database' ) . '</small>'; // for server troubleshooting (admins only)
	}
}, 10, 2 );
