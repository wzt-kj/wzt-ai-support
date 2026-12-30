<?php
/**
 * Anonymous usage telemetry (opt-out).
 *
 * Sends one small aggregate report per day to the developer's server so the
 * team can see how many sites run the plugin and which versions/environments
 * are in use. Nothing visitor-related is ever transmitted: no questions, no
 * answers, no IPs, no domains — the site is identified by a hash of its URL
 * only. The settings page discloses the exact payload and offers a
 * one-click opt-out (`telemetry_enabled`).
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WZT_AI_Telemetry {

	const SALT     = 'wztai|telemetry|v1|seoceo';
	const ENDPOINT = 'https://auth.seoceo.cn/api/wzstats/collect';
	const CRON     = 'wztai_telemetry_daily';

	/**
	 * Schedule the daily report (idempotent, runs on every load).
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
		add_action( self::CRON, array( __CLASS__, 'maybe_send' ) );
	}

	/**
	 * Cron entry point: respects the opt-out setting.
	 *
	 * @return void
	 */
	public static function maybe_send() {
		$s = wztai_settings();
		if ( empty( $s['telemetry_enabled'] ) ) {
			return;
		}
		self::send();
	}

	/**
	 * Build and fire the report.
	 *
	 * Non-blocking on purpose: telemetry must never slow down a page load.
	 * Failures are silent — the next daily run retries automatically.
	 *
	 * @param bool $blocking Wait for the response (tests only; cron uses false).
	 * @return bool Whether the request was dispatched.
	 */
	public static function send( $blocking = false ) {
		$s = wztai_settings();
		if ( empty( $s['telemetry_enabled'] ) ) {
			return false;
		}

		global $wpdb;
		$docs = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . wztai_table( 'docs' ) ); // phpcs:ignore
		$msgs = (int) get_option( 'wztai_chat_total', 0 );

		$payload = array(
			'product' => 'wzt-ai-support',
			'sh'      => self::site_hash(),
			'v'       => WZTAI_VERSION,
			'wp'      => get_bloginfo( 'version' ),
			'php'     => PHP_VERSION,
			'lang'    => mb_substr( (string) get_bloginfo( 'language' ), 0, 16, 'UTF-8' ),
			'woo'     => class_exists( 'WooCommerce' ) ? 1 : 0,
			'docs'    => min( $docs, 10000000 ),
			'msgs'    => min( $msgs, 100000000 ),
		);

		$r = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'  => 10,
				'blocking' => (bool) $blocking, // fire-and-forget at shutdown in production
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( $payload ),
			)
		);

		return ! is_wp_error( $r );
	}

	/**
	 * Pseudonymous site identifier: hash of the site URL.
	 *
	 * The URL itself is never transmitted; the hash only lets the backend
	 * count unique sites. Fixed salt (open source) — pseudonymization,
	 * not a security boundary.
	 *
	 * @return string
	 */
	protected static function site_hash() {
		return md5( home_url( '/' ) . '|' . self::SALT );
	}

	/**
	 * Increment the lifetime chat counter.
	 *
	 * Independent of the logging feature so telemetry stays accurate even
	 * when the site owner disables conversation logging.
	 *
	 * @return void
	 */
	public static function count_message() {
		$total = (int) get_option( 'wztai_chat_total', 0 );
		update_option( 'wztai_chat_total', $total + 1, false );
	}
}