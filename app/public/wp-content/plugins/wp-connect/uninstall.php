<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wpc_settings = get_option( 'wpc_settings', array() );
if ( empty( $wpc_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'runs', 'backups', 'tokens', 'custom', 'tasks', 'lessons' ) as $wpc_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'wpc_' . $wpc_table ); // phpcs:ignore
}
delete_option( 'wpc_settings' );
delete_option( 'wpc_db_version' );
delete_option( 'wpc_oauth_clients' );
