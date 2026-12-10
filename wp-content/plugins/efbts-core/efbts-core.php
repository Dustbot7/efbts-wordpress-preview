<?php
/**
 * Plugin Name: EFBTS Core
 * Description: Content types, blocks, gala ranking ballot, contact form, social links and the members-only document library for the Edmonton Firefighters Burn Treatment Society site. Keeps all editable content in wp-admin.
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: EFBTS
 * Text Domain: efbts-core
 */

defined( 'ABSPATH' ) || exit;

define( 'EFBTS_CORE_VERSION', '1.1.0' );
define( 'EFBTS_CORE_FILE', __FILE__ );
define( 'EFBTS_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'EFBTS_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once EFBTS_CORE_DIR . 'inc/post-types.php';
require_once EFBTS_CORE_DIR . 'inc/meta-boxes.php';
require_once EFBTS_CORE_DIR . 'inc/ballot.php';
require_once EFBTS_CORE_DIR . 'inc/blocks.php';
require_once EFBTS_CORE_DIR . 'inc/contact.php';
require_once EFBTS_CORE_DIR . 'inc/social.php';
require_once EFBTS_CORE_DIR . 'inc/members.php';
require_once EFBTS_CORE_DIR . 'inc/admin.php';

register_activation_hook( __FILE__, 'efbts_core_activate' );

function efbts_core_activate() {
	efbts_register_post_types();
	efbts_grant_caps();
	efbts_ballot_install_tables();
	efbts_members_install();
	flush_rewrite_rules();
}

/** Keep schema + capabilities current even if the plugin was copied in without activation hooks firing. */
add_action( 'init', function () {
	if ( get_option( 'efbts_core_version' ) !== EFBTS_CORE_VERSION ) {
		efbts_grant_caps();
		efbts_ballot_install_tables();
		efbts_members_install();
		update_option( 'efbts_core_version', EFBTS_CORE_VERSION );
	}
}, 20 );
