<?php
/**
 * Uninstall handler. Data is only removed when the site owner explicitly
 * enabled "purge on uninstall" in settings; otherwise tables are kept.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$settings = get_option( 'wztai_settings', array() );
$purge    = is_array( $settings ) && ! empty( $settings['purge_on_uninstall'] );

if ( ! $purge ) {
	return;
}

global $wpdb;

// Remove uploaded document files so no orphans remain in the uploads directory.
$doc_paths = $wpdb->get_col( "SELECT file_path FROM {$wpdb->prefix}wztai_docs WHERE file_path <> ''" ); // phpcs:ignore
foreach ( (array) $doc_paths as $path ) {
	if ( $path && file_exists( $path ) ) {
		@unlink( $path );
	}
}

// Remove the custom floating button icon if one was uploaded.
$icon_path = isset( $settings['fab_icon_path'] ) ? $settings['fab_icon_path'] : '';
if ( $icon_path && file_exists( $icon_path ) ) {
	@unlink( $icon_path );
}

foreach ( array( 'chunks', 'logs', 'docs' ) as $t ) {
	$table = $wpdb->prefix . 'wztai_' . $t;
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore
}

delete_option( 'wztai_settings' );
delete_option( 'wztai_index_state' );
delete_option( 'wztai_pending_queue' );
delete_option( 'wztai_chat_total' );

wp_clear_scheduled_hook( 'wztai_cron_tick' );
wp_clear_scheduled_hook( 'wztai_telemetry_daily' );