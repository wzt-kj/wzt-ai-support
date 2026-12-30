<?php
/**
 * Chat request handling: validation, rate limit, retrieval, grounded answer, logging.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Chat handler.
 */
class WZT_AI_Chat {

	/**
	 * Handle one chat message.
	 *
	 * @param string $message      Raw user message.
	 * @param string $session_hash SHA-256 session identifier (never raw IP).
	 * @param array  $history      Prior turns ['role' => 'user|assistant', 'content' => string].
	 * @return array Response payload.
	 */
	public static function handle( $message, $session_hash, $history = array() ) {
		$s = wztai_settings();

		$message = trim( wp_strip_all_tags( (string) $message ) );
		if ( '' === $message ) {
			return array( 'code' => 1, 'answer' => wztai_t( '请输入您的问题', 'Please enter your question' ) );
		}
		if ( mb_strlen( $message, 'UTF-8' ) > 1000 ) {
			return array( 'code' => 1, 'answer' => wztai_t( '问题太长（最多 1000 字），请精简后再问', 'Question too long (max 1000 characters)' ) );
		}

		$limit = (int) $s['rate_limit'];
		if ( $limit > 0 && self::rate_limited( $session_hash, $limit ) ) {
			return array(
				'code'    => 429,
				'answer'  => wztai_t( '您的提问太频繁了，请休息几分钟再试', 'You are asking too quickly, please wait a few minutes' ),
				'grounded' => false,
				'sources' => array(),
			);
		}

		$t0       = microtime( true );
		$hits     = WZT_AI_Search::retrieve( $message );
		$grounded = ! empty( $hits );

		if ( ! $grounded && ! empty( $s['strict_grounded'] ) ) {
			$answer = self::not_found_answer();
		} else {
			$answer = WZT_AI::chat( $message, $hits, $history );
			if ( null === $answer ) {
				$answer = self::not_found_answer();
				$grounded = false;
			}
		}

		$latency = (int) round( ( microtime( true ) - $t0 ) * 1000 );

		$sources = array();
		foreach ( $hits as $h ) {
			$sources[] = array(
				'title' => $h['title'],
				'url'   => $h['url'],
				'score' => $h['score'],
			);
		}

		WZT_AI_Telemetry::count_message();
		self::maybe_log( $session_hash, $message, $answer, $sources, $grounded, $latency );

		return array(
			'code'     => 0,
			'answer'   => $answer,
			'grounded' => $grounded,
			'sources'  => $sources,
		);
	}

	/**
	 * "Not found in the knowledge base" answer with contact info.
	 *
	 * @return string
	 */
	protected static function not_found_answer() {
		$s = wztai_settings();
		if ( wztai_is_zh() ) {
			$base = '抱歉，本站资料中暂时没有这个问题的答案。';
			if ( ! empty( $s['contact_info'] ) ) {
				$base .= '您也可以通过以下方式联系我们：' . $s['contact_info'];
			}
			return $base;
		}
		$base = 'Sorry, the site knowledge base does not have an answer to that yet.';
		if ( ! empty( $s['contact_info'] ) ) {
			$base .= ' You can also reach us at: ' . $s['contact_info'];
		}
		return $base;
	}

	/**
	 * Sliding-window rate limit per session (transient based).
	 *
	 * @param string $hash  Session hash.
	 * @param int    $limit Max messages per hour.
	 * @return bool True when limited.
	 */
	protected static function rate_limited( $hash, $limit ) {
		$key   = 'wztai_rl_' . $hash;
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return true;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return false;
	}

	/**
	 * Persist the conversation row when logging is enabled.
	 *
	 * @param string $hash     Session hash.
	 * @param string $q        Question.
	 * @param string $a        Answer.
	 * @param array  $sources  Sources.
	 * @param bool   $grounded Whether grounded.
	 * @param int    $latency  Milliseconds.
	 * @return void
	 */
	protected static function maybe_log( $hash, $q, $a, $sources, $grounded, $latency ) {
		global $wpdb;
		$s = wztai_settings();
		if ( empty( $s['log_enabled'] ) ) {
			return;
		}
		$wpdb->insert( wztai_table( 'logs' ), array( // phpcs:ignore
			'session_hash' => substr( (string) $hash, 0, 64 ),
			'question'     => mb_substr( $q, 0, 1000, 'UTF-8' ),
			'answer'       => mb_substr( $a, 0, 2000, 'UTF-8' ),
			'sources'      => wp_json_encode( $sources ),
			'grounded'     => $grounded ? 1 : 0,
			'latency_ms'   => $latency,
			'created_at'   => current_time( 'mysql' ),
		), array( '%s', '%s', '%s', '%s', '%d', '%d', '%s' ) );
	}
}