<?php
/**
 * WordPress Playground only (the throwaway browser preview). NOT for a real site.
 * - Marks the site as a preview, so sign-in and voting codes are also shown on screen.
 * - Keeps Team office files in the database, because Playground has no private disk between requests.
 */
if ( ! defined( 'ABSPATH' ) ) { exit( "Load WordPress first.\n" ); }
update_option( 'efbts_is_playground', 1 );
$o = get_option( 'efbts_office', array() );
$o = is_array( $o ) ? $o : array();
$o['storage'] = 'db';
update_option( 'efbts_office', $o );
