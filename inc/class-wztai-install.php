<?php
/**
 * Activation / deactivation: table creation, default options, cron.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installer.
 */
class WZT_AI_Install {

	/**
	 * Plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();

		if ( false === get_option( 'wztai_settings', false ) ) {
			add_option( 'wztai_settings', wztai_defaults() );
		}
		if ( false === get_option( 'wztai_index_state', false ) ) {
			add_option( 'wztai_index_state', array(
				'phase'       => 'idle',
				'processed'   => 0,
				'total'       => 0,
				'errors'      => 0,
				'started_at'  => '',
				'finished_at' => '',
				'last_error'  => '',
			) );
		}

		WZT_AI_Cron::schedule();
	}

	/**
	 * Plugin deactivation: keep all data, only stop the cron.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'wztai_cron_tick' );
	}

	/**
	 * Create plugin tables with dbDelta, then upgrade the fulltext index
	 * to the ngram parser when the server supports it (MySQL >= 5.7).
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$p       = $wpdb->prefix;
		$charset = $wpdb->get_charset_collate();

		$docs = "CREATE TABLE {$p}wztai_docs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			content longtext NULL,
			file_path varchar(255) NOT NULL DEFAULT '',
			source_type varchar(20) NOT NULL DEFAULT 'manual',
			priority int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'ready',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY source_type (source_type),
			KEY status (status)
		) $charset;";

		$chunks = "CREATE TABLE {$p}wztai_chunks (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			doc_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_type varchar(20) NOT NULL DEFAULT '',
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			chunk_index int(11) NOT NULL DEFAULT 0,
			chunk_text mediumtext NULL,
			embedding longtext NULL,
			char_count int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'ready',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			UNIQUE KEY source_chunk (source_type,source_id,chunk_index),
			KEY doc_id (doc_id),
			KEY source (source_type,source_id),
			KEY status (status),
			FULLTEXT KEY fts_text (chunk_text)
		) $charset;";

		$logs = "CREATE TABLE {$p}wztai_logs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_hash char(64) NOT NULL DEFAULT '',
			question text NULL,
			answer text NULL,
			sources text NULL,
			grounded tinyint(1) NOT NULL DEFAULT 0,
			latency_ms int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY session (session_hash,created_at),
			KEY created_at (created_at)
		) $charset;";

		dbDelta( $docs );
		dbDelta( $chunks );
		dbDelta( $logs );

		self::maybe_enable_ngram();
	}

	/**
	 * Upgrade the chunks fulltext index to the ngram parser so Chinese
	 * content becomes searchable. MariaDB and old MySQL keep the default
	 * parser (vector search still covers them).
	 *
	 * @return void
	 */
	protected static function maybe_enable_ngram() {
		global $wpdb;

		$ver = $wpdb->get_var( 'SELECT VERSION()' );
		// VERSION() returns e.g. "8.0.36" for MySQL or "10.11.6-MariaDB" for
		// MariaDB: skip MariaDB (no ngram parser), require MySQL >= 5.7.
		if ( ! $ver || false !== stripos( $ver, 'mariadb' ) ) {
			return;
		}
		$base = preg_replace( '/[^0-9.].*$/', '', $ver );
		if ( version_compare( $base, '5.7', '<' ) ) {
			return;
		}

		$table = wztai_table( 'chunks' );
		$show  = $wpdb->get_row( "SHOW CREATE TABLE {$table}" ); // phpcs:ignore
		if ( ! $show ) {
			return;
		}
		$create = isset( $show->{'Create Table'} ) ? $show->{'Create Table'} : '';
		// MySQL stores it as: FULLTEXT KEY `fts_text` (`chunk_text`) /*!50100 WITH PARSER `ngram` */
		if ( false !== strpos( $create, 'WITH PARSER' ) ) {
			return; // already upgraded.
		}

		$wpdb->hide_errors();
		$wpdb->query( "ALTER TABLE {$table} DROP INDEX fts_text" ); // phpcs:ignore
		$wpdb->query( "ALTER TABLE {$table} ADD FULLTEXT INDEX fts_text (chunk_text) WITH PARSER ngram" ); // phpcs:ignore
		$wpdb->show_errors();
	}
}