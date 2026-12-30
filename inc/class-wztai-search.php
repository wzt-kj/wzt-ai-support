<?php
/**
 * Hybrid retrieval: offline vector cosine + MySQL FULLTEXT boost.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search / retrieval.
 */
class WZT_AI_Search {

	/**
	 * Retrieve the most relevant chunks for a question.
	 *
	 * @param string     $question  User question.
	 * @param int|null   $k         Top K (null => setting).
	 * @param float|null $threshold Similarity floor (null => setting).
	 * @return array[] Hits: title/url/score/excerpt/chunk_id.
	 */
	public static function retrieve( $question, $k = null, $threshold = null ) {
		global $wpdb;
		$s         = wztai_settings();
		$k         = $k ? (int) $k : max( 1, (int) $s['top_k'] );
		$threshold = ( null === $threshold ) ? (float) $s['similarity_threshold'] : (float) $threshold;

		$qvec = WZT_AI::embed( $question, (int) $s['embed_dim'] );

		$table = wztai_table( 'chunks' );
		$rows  = $wpdb->get_results( "SELECT id, doc_id, source_type, source_id, chunk_index, chunk_text, embedding FROM {$table} WHERE status='ready' ORDER BY id ASC LIMIT 20000", ARRAY_A ); // phpcs:ignore
		if ( empty( $rows ) ) {
			return array();
		}

		$fts_ids = self::fts_ids( $question );

		$scored = array();
		foreach ( $rows as $r ) {
			$emb = json_decode( (string) $r['embedding'], true );
			if ( ! is_array( $emb ) || empty( $emb ) ) {
				continue;
			}
			$score = WZT_AI_Embedding::cosine( $qvec, $emb );
			if ( isset( $fts_ids[ (int) $r['id'] ] ) ) {
				$score += 0.15; // keyword-level corroboration.
			}
			if ( in_array( $r['source_type'], array( 'manual', 'file', 'url' ), true ) ) {
				$score += 0.05; // manually fed data has priority.
			}
			$scored[] = array( 'row' => $r, 'score' => $score );
		}

		usort( $scored, function ( $a, $b ) {
			return $b['score'] <=> $a['score'];
		} );

		$hits = array();
		foreach ( $scored as $item ) {
			if ( $item['score'] < $threshold ) {
				break;
			}
			$hits[] = self::enrich( $item['row'], $item['score'] );
			if ( count( $hits ) >= $k ) {
				break;
			}
		}
		return $hits;
	}

	/**
	 * FULLTEXT matches (best effort; silently empty on parser errors).
	 *
	 * @param string $question Raw question.
	 * @return array Map of chunk id => true.
	 */
	protected static function fts_ids( $question ) {
		global $wpdb;
		// Strip FULLTEXT boolean operators to keep MATCH safe.
		$term = preg_replace( '/[+\-><()~*@"\\\\]/u', ' ', (string) $question );
		$term = trim( preg_replace( '/\s+/u', ' ', $term ) );
		if ( '' === $term ) {
			return array();
		}
		$table = wztai_table( 'chunks' );
		$wpdb->hide_errors();
		// Natural language mode (not BOOLEAN): works with the ngram parser for
		// CJK. BOOLEAN MODE returns nothing for long natural-language questions.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE MATCH(chunk_text) AGAINST(%s) LIMIT 60", $term ) ); // phpcs:ignore
		$wpdb->show_errors();
		if ( empty( $ids ) || ! is_array( $ids ) ) {
			return array();
		}
		return array_fill_keys( array_map( 'intval', $ids ), true );
	}

	/**
	 * Resolve a chunk row into a friendly hit with title/url.
	 *
	 * @param array $row   Chunk row.
	 * @param float $score Similarity score.
	 * @return array
	 */
	protected static function enrich( $row, $score ) {
		$title = '';
		$url   = '';

		if ( in_array( $row['source_type'], array( 'post', 'page', 'product' ), true ) ) {
			$post = get_post( (int) $row['source_id'] );
			if ( $post ) {
				$title = get_the_title( $post );
				if ( 'product' === $row['source_type'] && function_exists( 'wc_get_product_permalink' ) ) {
					$url = wc_get_product_permalink( $post->ID );
				} else {
					$url = get_permalink( $post );
				}
			}
		} else {
			global $wpdb;
			$doc = $wpdb->get_row( $wpdb->prepare( 'SELECT title FROM ' . wztai_table( 'docs' ) . ' WHERE id=%d', (int) $row['source_id'] ) ); // phpcs:ignore
			if ( $doc ) {
				$title = $doc->title;
			}
		}

		$excerpt = (string) $row['chunk_text'];
		if ( mb_strlen( $excerpt, 'UTF-8' ) > 500 ) {
			$excerpt = mb_substr( $excerpt, 0, 500, 'UTF-8' ) . '…';
		}

		return array(
			'title'    => ( '' !== $title ) ? $title : wztai_t( '未命名资料', 'Untitled document' ),
			'url'      => $url,
			'score'    => round( $score, 4 ),
			'excerpt'  => $excerpt,
			'chunk_id' => (int) $row['id'],
		);
	}
}