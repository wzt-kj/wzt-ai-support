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

foreach ( array( 'chunks', 'logs', 'docs' ) as $t ) {
	$table = $wpdb->prefix . 'wztai_' . $t;
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" ); // phpcs:ignore
}

delete_option( 'wztai_settings' );
delete_option( 'wztai_index_state' );
delete_option( 'wztai_pending_queue' );

wp_clear_scheduled_hook( 'wztai_cron_tick' );