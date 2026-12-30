<?php
/**
 * Indexing pipeline: extract -> chunk -> embed -> store.
 * Handles posts/pages/products (auto) and manual docs/files, plus
 * incremental updates via save_post / delete hooks and a pending queue.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Indexer.
 */
class WZT_AI_Indexer {

	/**
	 * Register incremental hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ) );
	}

	/**
	 * Whether a post type should be indexed under current settings.
	 *
	 * @param string $type Post type.
	 * @return bool
	 */
	public static function indexable_post_type( $type ) {
		$s   = wztai_settings();
		$obj = get_post_type_object( $type );
		if ( ! $obj || empty( $obj->public ) ) {
			return false;
		}
		if ( 'product' === $type ) {
			return ! empty( $s['index_products'] ) && class_exists( 'WooCommerce' );
		}
		return ! empty( $s['index_posts'] ) && in_array( $type, (array) $s['index_post_types'], true );
	}

	/**
	 * save_post: queue reindex or remove chunks when unpublished.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		if ( ! self::indexable_post_type( $post->post_type ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			self::remove_source( $post->post_type, $post_id );
			return;
		}
		self::queue_source( $post->post_type, $post_id );
	}

	/**
	 * Delete chunks when a post is permanently deleted.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_delete_post( $post_id ) {
		$post = get_post( $post_id );
		if ( $post ) {
			self::remove_source( $post->post_type, $post_id );
		}
	}

	/**
	 * Add a source to the pending queue (deduplicated, capped).
	 *
	 * @param string $type Source type.
	 * @param int    $id   Source ID.
	 * @return void
	 */
	public static function queue_source( $type, $id ) {
		$q   = get_option( 'wztai_pending_queue', array() );
		$q   = is_array( $q ) ? $q : array();
		$key = $type . ':' . $id;
		if ( ! in_array( $key, $q, true ) ) {
			$q[] = $key;
			update_option( 'wztai_pending_queue', array_slice( $q, 0, 500 ) );
		}
	}

	/**
	 * Process up to $limit queued sources.
	 *
	 * @param int $limit Batch size.
	 * @return int Number processed.
	 */
	public static function process_pending( $limit = 20 ) {
		$q = get_option( 'wztai_pending_queue', array() );
		if ( empty( $q ) || ! is_array( $q ) ) {
			return 0;
		}
		$batch = array_splice( $q, 0, max( 1, (int) $limit ) );
		update_option( 'wztai_pending_queue', $q );

		$done = 0;
		foreach ( $batch as $key ) {
			$parts = explode( ':', (string) $key, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$r = self::index_source( $parts[0], (int) $parts[1] );
			if ( ! is_wp_error( $r ) ) {
				$done++;
			}
		}
		return $done;
	}

	/**
	 * Remove all chunks of one source.
	 *
	 * @param string $type Source type.
	 * @param int    $id   Source ID.
	 * @return void
	 */
	public static function remove_source( $type, $id ) {
		global $wpdb;
		$wpdb->delete( wztai_table( 'chunks' ), array( 'source_type' => $type, 'source_id' => (int) $id ), array( '%s', '%d' ) ); // phpcs:ignore
	}

	/**
	 * Index one post/page/product source.
	 *
	 * @param string $type Source type.
	 * @param int    $id   Source ID.
	 * @return true|WP_Error
	 */
	public static function index_source( $type, $id ) {
		if ( 'product' === $type ) {
			$text = WZT_AI_Chunker::product_text( $id );
		} else {
			$text = WZT_AI_Chunker::post_text( $id );
		}
		if ( '' === trim( (string) $text ) ) {
			self::remove_source( $type, $id );
			return true;
		}
		return self::store_chunks( array(
			'doc_id'      => 0,
			'source_type' => $type,
			'source_id'   => (int) $id,
			'text'        => $text,
		) );
	}

	/**
	 * Index one manual doc row (docs table).
	 *
	 * @param int $doc_id Doc ID.
	 * @return true|WP_Error
	 */
	public static function index_doc( $doc_id ) {
		global $wpdb;
		$doc = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . wztai_table( 'docs' ) . ' WHERE id=%d', $doc_id ) ); // phpcs:ignore
		if ( ! $doc ) {
			return new WP_Error( 'wztai_doc_missing', wztai_t( '资料不存在', 'Document not found' ) );
		}
		$text = (string) $doc->content;
		if ( '' !== trim( $doc->file_path ) && is_readable( $doc->file_path ) ) {
			$parsed = WZT_AI_Chunker::file_text( $doc->file_path );
			if ( is_wp_error( $parsed ) ) {
				return $parsed;
			}
			$text = $parsed;
		}
		if ( '' === trim( $text ) ) {
			return new WP_Error( 'wztai_doc_empty', wztai_t( '资料内容为空', 'Document content is empty' ) );
		}
		return self::store_chunks( array(
			'doc_id'      => (int) $doc->id,
			'source_type' => $doc->source_type,
			'source_id'   => (int) $doc->id,
			'text'        => $text,
		) );
	}

	/**
	 * Chunk + embed + replace stored chunks for one source.
	 *
	 * @param array $args doc_id/source_type/source_id/text.
	 * @return true|WP_Error
	 */
	protected static function store_chunks( $args ) {
		global $wpdb;
		$s      = wztai_settings();
		$chunks = WZT_AI_Chunker::chunk( $args['text'], (int) $s['chunk_size'], (int) $s['chunk_overlap'] );
		if ( empty( $chunks ) ) {
			return new WP_Error( 'wztai_no_chunks', wztai_t( '没有可索引的内容', 'Nothing to index' ) );
		}

		// Replace previous chunks of this source/doc.
		$wpdb->delete( wztai_table( 'chunks' ), array( 'source_type' => $args['source_type'], 'source_id' => (int) $args['source_id'] ), array( '%s', '%d' ) ); // phpcs:ignore

		$now   = current_time( 'mysql' );
		$dim   = (int) $s['embed_dim'];
		$ok    = false;
		foreach ( $chunks as $i => $chunk ) {
			$vec = WZT_AI::embed( $chunk, $dim );
			$res = $wpdb->insert( wztai_table( 'chunks' ), array( // phpcs:ignore
				'doc_id'      => (int) $args['doc_id'],
				'source_type' => $args['source_type'],
				'source_id'   => (int) $args['source_id'],
				'chunk_index' => (int) $i,
				'chunk_text'  => $chunk,
				'embedding'   => wp_json_encode( $vec ),
				'char_count'  => mb_strlen( $chunk, 'UTF-8' ),
				'status'      => 'ready',
				'created_at'  => $now,
				'updated_at'  => $now,
			), array( '%d', '%s', '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s' ) );
			if ( false === $res ) {
				return new WP_Error( 'wztai_chunk_write', wztai_t( '块写入失败', 'Chunk write failed' ) );
			}
			$ok = true;
		}
		return $ok ? true : new WP_Error( 'wztai_no_chunks', wztai_t( '没有可索引的内容', 'Nothing to index' ) );
	}

	/**
	 * Run one batch of indexing: pending queue first, then not-yet-indexed
	 * sources. Called repeatedly from the admin UI until phase is done.
	 *
	 * @param bool $force Rebuild everything (clear chunks first).
	 * @return array State snapshot.
	 */
	public static function run_batch( $force = false ) {
		global $wpdb;
		$batch_size = 20;
		$state      = get_option( 'wztai_index_state', array() );
		$state      = is_array( $state ) ? $state : array();

		if ( $force || 'idle' === ( isset( $state['phase'] ) ? $state['phase'] : 'idle' ) || 'done' === ( isset( $state['phase'] ) ? $state['phase'] : '' ) ) {
			// (Re)starting a run: reset progress; rebuild also clears chunks.
			$state['processed'] = 0;
			$state['errors']    = 0;
			if ( $force ) {
				$wpdb->query( 'TRUNCATE TABLE ' . wztai_table( 'chunks' ) ); // phpcs:ignore
			}
			$state['phase']       = 'running';
			$state['started_at']  = current_time( 'mysql' );
			$state['finished_at'] = '';
			$state['total']       = self::count_sources();
			update_option( 'wztai_index_state', $state );
		}

		$done = self::process_pending( $batch_size );
		if ( $done < $batch_size ) {
			$pending = self::sources_needing_index( $batch_size - $done );
			foreach ( $pending as $item ) {
				$r = self::index_source( $item[0], $item[1] );
				if ( is_wp_error( $r ) ) {
					$state['errors']     = isset( $state['errors'] ) ? (int) $state['errors'] + 1 : 1;
					$state['last_error'] = $r->get_error_message();
				} else {
					$done++;
				}
			}
		}

		$state['processed'] = isset( $state['processed'] ) ? (int) $state['processed'] + $done : $done;
		$remaining          = self::count_unindexed();
		if ( 0 === $remaining && empty( self::get_pending_queue() ) ) {
			$state['phase']       = 'done';
			$state['finished_at'] = current_time( 'mysql' );
		}
		update_option( 'wztai_index_state', $state );
		return $state;
	}

	/**
	 * Pending queue contents.
	 *
	 * @return array
	 */
	public static function get_pending_queue() {
		$q = get_option( 'wztai_pending_queue', array() );
		return is_array( $q ) ? $q : array();
	}

	/**
	 * Total indexable published sources.
	 *
	 * @return int
	 */
	public static function count_sources() {
		$total = 0;
		foreach ( self::source_types() as $t ) {
			$total += (int) get_posts( array( 'post_type' => $t, 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => - 1 ) ); // phpcs:ignore
		}
		$total += (int) self::count_docs();
		return $total;
	}

	/**
	 * Sources not present in the chunks table yet.
	 *
	 * @param int $limit Max to return.
	 * @return array[] Each item is [type, id].
	 */
	protected static function sources_needing_index( $limit ) {
		global $wpdb;
		$out = array();
		foreach ( self::source_types() as $t ) {
			$left = $limit - count( $out );
			if ( $left <= 0 ) {
				break;
			}
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is a fixed literal from wztai_table(); all values use placeholders.
			$ids = $wpdb->get_col( $wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN " . wztai_table( 'chunks' ) . " c ON c.source_type=%s AND c.source_id=p.ID
				WHERE p.post_type=%s AND p.post_status='publish' AND c.id IS NULL
				ORDER BY p.ID ASC LIMIT %d",
				$t,
				$t,
				$left
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
			foreach ( (array) $ids as $id ) {
				$out[] = array( $t, (int) $id );
			}
		}
		return $out;
	}

	/**
	 * Number of published sources missing from the index.
	 *
	 * @return int
	 */
	protected static function count_unindexed() {
		global $wpdb;
		$n = 0;
		foreach ( self::source_types() as $t ) {
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is a fixed literal from wztai_table(); all values use placeholders.
			$n += (int) $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				LEFT JOIN " . wztai_table( 'chunks' ) . " c ON c.source_type=%s AND c.source_id=p.ID
				WHERE p.post_type=%s AND p.post_status='publish' AND c.id IS NULL",
				$t,
				$t
			) );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
		}
		return $n;
	}

	/**
	 * Active source post types per settings.
	 *
	 * @return string[]
	 */
	protected static function source_types() {
		$s     = wztai_settings();
		$types = array();
		if ( ! empty( $s['index_posts'] ) ) {
			$types = array_values( array_intersect( (array) $s['index_post_types'], get_post_types( array( 'public' => true ) ) ) );
		}
		if ( ! empty( $s['index_products'] ) && class_exists( 'WooCommerce' ) ) {
			$types[] = 'product';
		}
		return $types;
	}

	/**
	 * Manual docs count.
	 *
	 * @return int
	 */
	protected static function count_docs() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . wztai_table( 'docs' ) ); // phpcs:ignore
	}

	/**
	 * Statistics for the admin UI.
	 *
	 * @return array
	 */
	public static function stats() {
		global $wpdb;
		$table = wztai_table( 'chunks' );
		$by    = $wpdb->get_results( "SELECT source_type, COUNT(*) AS n FROM {$table} GROUP BY source_type", ARRAY_A ); // phpcs:ignore
		$out   = array( 'total' => 0, 'by_type' => array() );
		foreach ( (array) $by as $r ) {
			$out['by_type'][ $r['source_type'] ] = (int) $r['n'];
			$out['total'] += (int) $r['n'];
		}
		$out['docs']     = self::count_docs();
		$out['pending']  = count( self::get_pending_queue() );
		$out['state']    = get_option( 'wztai_index_state', array() );
		return $out;
	}
}