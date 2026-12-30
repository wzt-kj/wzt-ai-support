<?php
/**
 * WP-Cron: incremental reindex queue + log retention cleanup.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cron tasks.
 */
class WZT_AI_Cron {

	const CRON = 'wztai_cron_tick';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'tick' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
	}

	/**
	 * Custom 15-minute interval.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public static function schedules( $schedules ) {
		$schedules['wztai_15min'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => 'Every 15 minutes (WZT AI Support)',
		);
		return $schedules;
	}

	/**
	 * Schedule the tick event if not already scheduled.
	 *
	 * @return void
	 */
	public static function schedule() {
		// The cron_schedules filter is normally registered in init() on
		// plugins_loaded, which has already fired during activation. Make
		// sure the custom interval exists before scheduling.
		if ( ! has_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ) ) {
			add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		}
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 60, 'wztai_15min', self::CRON );
		}
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public static function tick() {
		WZT_AI_Indexer::process_pending( 20 );
		self::purge_logs();
	}

	/**
	 * Delete chat logs older than the retention setting.
	 *
	 * @return void
	 */
	protected static function purge_logs() {
		global $wpdb;
		$s    = wztai_settings();
		$days = (int) $s['log_retention'];
		if ( $days <= 0 ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is a fixed literal from wztai_table(); values use placeholders.
			// Table name is a fixed literal from wztai_table(); all values use placeholders.
			'DELETE FROM ' . wztai_table( 'logs' ) . ' WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$days
		) );
	}
}