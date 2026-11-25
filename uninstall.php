<?php
/**
 * Uninstall handler for ForgeHub Blog Related Products AI (Free distribution).
 *
 * @package ForgeHub_Blog_Related_Products_AI
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wpfh_brp_settings' );
delete_option( 'wpfh_brp_analytics' );
delete_transient( 'wpfh_brp_catalog_v1' );
