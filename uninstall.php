<?php
/**
 * Uninstall: removes plugin data only when the site owner turned on
 * "Delete all data when the plugin is deleted" in the settings.
 *
 * @package Magna_Review_Booster
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$magna_rb_settings = get_option( 'magna_rb_settings', array() );

if ( is_array( $magna_rb_settings ) && ! empty( $magna_rb_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own tables on uninstall.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}magna_rb_feedback, {$wpdb->prefix}magna_rb_events" );
	delete_option( 'magna_rb_settings' );
	delete_option( 'magna_rb_db_version' );
	delete_option( 'magna_rb_page_id' );
}
