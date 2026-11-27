<?php
/**
 * Uninstall cleanup for ForgeHub Admin Activity & Audit Log Lite.
 *
 * @package ForgeHub_Audit_Log
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'wpfh_aal_settings' );
delete_option( 'wpfh_aal_db_version' );
delete_option( 'wpfh_aal_review_nudge' );

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpfh_aal_logs" );
