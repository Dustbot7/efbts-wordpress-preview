<?php
/**
 * EFBTS block theme. Layout and copy live in blocks (templates, parts and page
 * content); this file only loads styles and registers a few block styles.
 */
defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', function () {
	add_theme_support( 'editor-styles' );
	add_editor_style( 'assets/theme.css' );
	add_theme_support( 'responsive-embeds' );
} );

add_action( 'wp_enqueue_scripts', function () {
	$ver = wp_get_theme()->get( 'Version' );
	wp_enqueue_style( 'efbts-theme', get_theme_file_uri( 'assets/theme.css' ), array(), $ver );
} );

add_action( 'wp_head', function () {
	// Preload the two variable fonts so headings don't flash.
	foreach ( array( 'fraunces.woff2', 'source-sans-3.woff2' ) as $f ) {
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( get_theme_file_uri( 'assets/fonts/' . $f ) ) );
	}
}, 1 );

add_action( 'init', function () {
	register_block_style( 'core/group', array( 'name' => 'card', 'label' => 'Card' ) );
	register_block_style( 'core/group', array( 'name' => 'band', 'label' => 'Navy band' ) );
	register_block_style( 'core/column', array( 'name' => 'card', 'label' => 'Card' ) );
	register_block_style( 'core/button', array( 'name' => 'navy', 'label' => 'Navy' ) );
	register_block_style( 'core/button', array( 'name' => 'big', 'label' => 'Big' ) );
	register_block_style( 'core/paragraph', array( 'name' => 'kicker', 'label' => 'Small label' ) );
	register_block_style( 'core/paragraph', array( 'name' => 'lede', 'label' => 'Intro text' ) );
	register_block_style( 'core/image', array( 'name' => 'framed', 'label' => 'Framed' ) );

	register_block_pattern_category( 'efbts', array( 'label' => 'EFBTS' ) );
} );
