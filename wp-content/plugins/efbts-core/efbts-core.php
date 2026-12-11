<?php
/**
 * Plugin Name: EFBTS Core
 * Description: Editable content for the Edmonton Firefighters Burn Treatment Society site: Events, Sponsors, Milestones, News, the Turn Up the Heat ranking vote (admin-only participant list, one ranking per verified email), the private Team office (sign in with an @efbts.ca email and a code), the contact form, site button settings and a "How to edit" guide in wp-admin.
 * Version: 2.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: EFBTS
 * Text Domain: efbts-core
 */

defined( 'ABSPATH' ) || exit;

define( 'EFBTS_CORE_VERSION', '2.0.0' );
define( 'EFBTS_CORE_FILE', __FILE__ );
define( 'EFBTS_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'EFBTS_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once EFBTS_CORE_DIR . 'inc/helpers.php';
require_once EFBTS_CORE_DIR . 'inc/post-types.php';
require_once EFBTS_CORE_DIR . 'inc/fields.php';
require_once EFBTS_CORE_DIR . 'inc/codes.php';
require_once EFBTS_CORE_DIR . 'inc/blocks.php';
require_once EFBTS_CORE_DIR . 'inc/contact.php';
require_once EFBTS_CORE_DIR . 'inc/vote.php';
require_once EFBTS_CORE_DIR . 'inc/office.php';
require_once EFBTS_CORE_DIR . 'inc/admin.php';

register_activation_hook( __FILE__, 'efbts_core_install' );

function efbts_core_install() {
	efbts_register_post_types();
	efbts_grant_caps();
	efbts_vote_install_tables();
	efbts_office_install();
	flush_rewrite_rules();
}

/* Keep tables and capabilities current even when the plugin was copied in without activation. */
add_action( 'init', function () {
	if ( get_option( 'efbts_core_version' ) !== EFBTS_CORE_VERSION ) {
		efbts_grant_caps();
		efbts_vote_install_tables();
		efbts_office_install();
		update_option( 'efbts_core_version', EFBTS_CORE_VERSION );
		update_option( 'efbts_flush_rewrites', 1 );
	}
	if ( get_option( 'efbts_flush_rewrites' ) ) {
		delete_option( 'efbts_flush_rewrites' );
		flush_rewrite_rules( false );
	}
}, 99 );
