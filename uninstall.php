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

$wztai_settings = get_option( 'wztai_settings', array() );
$wztai_purge    = is_array( $wztai_settings ) && ! empty( $wztai_settings['purge_on_uninstall'] );

if ( ! $wztai_purge ) {
	return;
}

global $wpdb;

// Remove uploaded document files so no orphans remain in the uploads directory.
$wztai_doc_paths = $wpdb->get_col( "SELECT file_path FROM {$wpdb->prefix}wztai_docs WHERE file_path <> ''" ); // phpcs:ignore
foreach ( (array) $wztai_doc_paths as $wztai_path ) {
	if ( $wztai_path && file_exists( $wztai_path ) ) {
		wp_delete_file( $wztai_path );
	}
}

// Remove the custom floating button icon if one was uploaded.
$wztai_icon_path = isset( $wztai_settings['fab_icon_path'] ) ? $wztai_settings['fab_icon_path'] : '';
if ( $wztai_icon_path && file_exists( $wztai_icon_path ) ) {
	wp_delete_file( $wztai_icon_path );
}

foreach ( array( 'chunks', 'logs', 'docs' ) as $wztai_t ) {
	$wztai_table = $wpdb->prefix . 'wztai_' . $wztai_t;
	$wpdb->query( "DROP TABLE IF EXISTS {$wztai_table}" ); // phpcs:ignore
}

delete_option( 'wztai_settings' );
delete_option( 'wztai_index_state' );
delete_option( 'wztai_pending_queue' );
delete_option( 'wztai_chat_total' );

wp_clear_scheduled_hook( 'wztai_cron_tick' );
wp_clear_scheduled_hook( 'wztai_telemetry_daily' );