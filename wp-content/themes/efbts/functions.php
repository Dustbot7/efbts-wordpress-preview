<?php
/**
 * EFBTS block theme (v2). Layout and styles follow the approved prototype.
 * Copy lives in pages (block editor) and in the EFBTS Core plugin's content types — never in this file.
 */
defined( 'ABSPATH' ) || exit;

define( 'EFBTS_THEME_VERSION', '2.0.0' );

require_once __DIR__ . '/inc/chrome.php';

add_action( 'after_setup_theme', function () {
	add_theme_support( 'wp-block-styles' );
	add_theme_support( 'editor-styles' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'post-thumbnails' );
	add_editor_style( 'assets/site.css' );
	register_nav_menus( array(
		'primary' => __( 'Main menu (header)', 'efbts' ),
		'footer'  => __( 'Footer links', 'efbts' ),
	) );
	remove_theme_support( 'core-block-patterns' );
} );

add_action( 'wp_enqueue_scripts', function () {
	$ver = EFBTS_THEME_VERSION . '-' . filemtime( __DIR__ . '/assets/site.css' );
	wp_enqueue_style( 'efbts-site', get_theme_file_uri( 'assets/site.css' ), array(), $ver );
	wp_enqueue_script( 'efbts-site', get_theme_file_uri( 'assets/theme.js' ), array(), EFBTS_THEME_VERSION . '-' . filemtime( __DIR__ . '/assets/theme.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
}, 20 );

/* Preload the two fonts used above the fold. */
add_action( 'wp_head', function () {
	foreach ( array( 'fraunces-latin.woff2', 'source-sans-3-latin.woff2' ) as $f ) {
		echo '<link rel="preload" href="' . esc_url( get_theme_file_uri( 'assets/fonts/' . $f ) ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
	}
	echo '<meta name="theme-color" content="#0E1F36">' . "\n";
	echo '<link rel="icon" type="image/svg+xml" href="' . esc_url( get_theme_file_uri( 'assets/favicon.svg' ) ) . '">' . "\n";
}, 2 );

/* Button and list styles the editor can pick from the "Styles" panel. */
add_action( 'init', function () {
	$buttons = array(
		'ember'      => 'Ember (main action)',
		'navy'       => 'Navy',
		'line'       => 'Outline',
		'line-light' => 'Outline on dark',
	);
	foreach ( $buttons as $slug => $label ) {
		register_block_style( 'core/button', array( 'name' => $slug, 'label' => $label ) );
	}
	register_block_style( 'core/list', array( 'name' => 'rules', 'label' => 'Lines between items' ) );
	register_block_style( 'core/list', array( 'name' => 'chips', 'label' => 'Rounded chips' ) );
	register_block_style( 'core/list', array( 'name' => 'links', 'label' => 'Bold links' ) );
	register_block_style( 'core/list', array( 'name' => 'plain', 'label' => 'No bullets' ) );
	register_block_style( 'core/group', array( 'name' => 'copy-card', 'label' => 'Tap to copy (email card)' ) );
	register_block_style( 'core/group', array( 'name' => 'copy-inline', 'label' => 'Tap to copy (inline)' ) );
	register_block_style( 'core/group', array( 'name' => 'lightbox', 'label' => 'Photos open full screen' ) );
	register_block_style( 'core/group', array( 'name' => 'link-card', 'label' => 'Whole card is a link' ) );
} );

/* Keep core's big default margins and layout widths out of the way of the prototype layout. */
add_filter( 'should_load_separate_core_block_assets', '__return_true' );

/**
 * Links typed as "/events/" in the editor point at the site root. When WordPress lives in a sub-folder
 * (or in the Playground preview), add that folder so the link still works.
 */
add_filter( 'render_block', function ( $html, $block ) {
	static $base = null;
	if ( null === $base ) $base = untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );
	if ( '' === $base || false === strpos( $html, '="/' ) ) return $html;
	return preg_replace_callback( '/\b(href|src)="\/(?!\/)([^"]*)"/', function ( $m ) use ( $base ) {
		$path = '/' . $m[2];
		if ( 0 === strpos( $path, $base . '/' ) || $path === $base ) return $m[0];
		return $m[1] . '="' . $base . $path . '"';
	}, $html );
}, 20, 2 );
