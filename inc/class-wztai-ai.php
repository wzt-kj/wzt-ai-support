<?php
/**
 * AI provider layer.
 *
 * Two modes:
 * - offline: hashing embeddings + extractive answers. Zero API calls,
 *   the whole RAG pipeline is testable without any key.
 * - api:     any OpenAI-compatible endpoint (embeddings + chat).
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI provider factory and calls.
 */
class WZT_AI {

	/**
	 * Effective mode: 'api' only when configured, otherwise 'offline'.
	 *
	 * @return string
	 */
	public static function mode() {
		$s = wztai_settings();
		if ( 'api' === $s['ai_mode'] && ! empty( $s['api_key'] ) && ! empty( $s['api_base_url'] ) ) {
			return 'api';
		}
		return 'offline';
	}

	/**
	 * Embed text (provider aware, offline fallback).
	 *
	 * @param string $text Input.
	 * @param int    $dim  Offline dimensions.
	 * @return array
	 */
	public static function embed( $text, $dim = 512 ) {
		if ( 'api' === self::mode() ) {
			$vec = self::api_embed( $text );
			if ( is_array( $vec ) && ! empty( $vec ) ) {
				return $vec;
			}
		}
		return WZT_AI_Embedding::hash_embed( $text, $dim );
	}

	/**
	 * Generate an answer for a question grounded in the retrieved hits.
	 *
	 * @param string $question User question.
	 * @param array  $hits     Retrieved hits (may be empty).
	 * @param array  $history  Prior turns (unused in offline mode).
	 * @return string|null Null means "no grounded answer possible".
	 */
	public static function chat( $question, $hits, $history = array() ) {
		if ( 'api' === self::mode() ) {
			$ans = self::api_chat( $question, $hits, $history );
			if ( null !== $ans ) {
				return $ans;
			}
			// API failed: fall back to extractive answer when we have hits.
		}
		return self::offline_answer( $hits );
	}

	/**
	 * Extractive offline answer from the best hit.
	 *
	 * @param array $hits Retrieved hits.
	 * @return string|null
	 */
	public static function offline_answer( $hits ) {
		if ( empty( $hits ) ) {
			return null;
		}
		$excerpt = (string) $hits[0]['excerpt'];
		if ( mb_strlen( $excerpt, 'UTF-8' ) > 400 ) {
			$cut = mb_substr( $excerpt, 0, 400, 'UTF-8' );
			if ( preg_match( '/.*[。！？!?；;]/us', $cut, $m ) ) {
				$excerpt = $m[0];
			} else {
				$excerpt = $cut;
			}
		}
		if ( wztai_is_zh() ) {
			return '根据我们掌握的资料：' . $excerpt;
		}
		return 'According to our knowledge base: ' . $excerpt;
	}

	/**
	 * System prompt enforcing grounded-only behaviour.
	 *
	 * @return string
	 */
	public static function system_prompt() {
		$s = wztai_settings();
		if ( wztai_is_zh() ) {
			$base = '你是本站的 AI 客服。你必须只依据用户消息中【资料】部分的内容回答问题。';
			$base .= '资料中没有的信息，一律明确回答"资料中没有找到"，并引导用户通过联系方式咨询，严禁编造、严禁推测。';
			$base .= '回答使用简体中文，简洁、友好、直接。';
			if ( ! empty( $s['contact_info'] ) ) {
				$base .= '公司联系方式：' . $s['contact_info'] . '。';
			}
			return $base;
		}
		$base = 'You are this site\'s AI customer support assistant. Answer ONLY from the [Context] section of the user message. ';
		$base .= 'If the answer is not in the context, say you could not find it in the site knowledge base and point the user to the contact details below. Never invent or speculate. ';
		$base .= 'Be concise, friendly and direct, in English.';
		if ( ! empty( $s['contact_info'] ) ) {
			$base .= ' Contact: ' . $s['contact_info'] . '.';
		}
		return $base;
	}

	/**
	 * Build the [Context] block from hits.
	 *
	 * @param array $hits Retrieved hits.
	 * @return string
	 */
	protected static function build_context( $hits ) {
		$parts = array();
		foreach ( $hits as $i => $h ) {
			$line = '[' . ( $i + 1 ) . '] ' . $h['title'];
			if ( ! empty( $h['url'] ) ) {
				$line .= ' (' . $h['url'] . ')';
			}
			$line .= ': ' . $h['excerpt'];
			$parts[] = $line;
		}
		$head = wztai_is_zh() ? '【资料】' : '[Context]';
		return $head . "\n" . implode( "\n", $parts );
	}

	/**
	 * Call an OpenAI-compatible chat endpoint.
	 *
	 * @param string $question Question.
	 * @param array  $hits     Hits for context.
	 * @param array  $history  Prior turns.
	 * @return string|null Null on any failure.
	 */
	protected static function api_chat( $question, $hits, $history ) {
		$s = wztai_settings();
		if ( empty( $s['chat_model'] ) ) {
			return null;
		}

		$messages = array( array( 'role' => 'system', 'content' => self::system_prompt() ) );

		// Last 6 prior turns, sanitized.
		foreach ( array_slice( (array) $history, -6 ) as $turn ) {
			if ( ! is_array( $turn ) ) {
				continue;
			}
			$role    = ( isset( $turn['role'] ) && in_array( $turn['role'], array( 'user', 'assistant' ), true ) ) ? $turn['role'] : '';
			$content = isset( $turn['content'] ) ? trim( wp_strip_all_tags( (string) $turn['content'] ) ) : '';
			if ( '' !== $role && '' !== $content && mb_strlen( $content, 'UTF-8' ) <= 2000 ) {
				$messages[] = array( 'role' => $role, 'content' => $content );
			}
		}

		$user = self::build_context( $hits ) . "\n\n" . ( wztai_is_zh() ? '【问题】' : '[Question] ' ) . $question;
		$messages[] = array( 'role' => 'user', 'content' => $user );

		$res = wp_remote_post( rtrim( $s['api_base_url'], '/' ) . '/chat/completions', array(
			'timeout' => 90,
			'headers' => array(
				'Authorization' => 'Bearer ' . $s['api_key'],
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array(
				'model'       => $s['chat_model'],
				'messages'    => $messages,
				'temperature' => 0.3,
				'max_tokens'  => 800,
				'stream'      => false,
			) ),
		) );

		if ( is_wp_error( $res ) ) {
			return null;
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( isset( $json['choices'][0]['message']['content'] ) ) {
			return trim( (string) $json['choices'][0]['message']['content'] );
		}
		return null;
	}

	/**
	 * Call an OpenAI-compatible embeddings endpoint.
	 *
	 * @param string $text Input.
	 * @return array|null Null on failure.
	 */
	protected static function api_embed( $text ) {
		$s = wztai_settings();
		if ( empty( $s['embed_model'] ) ) {
			return null;
		}
		$res = wp_remote_post( rtrim( $s['api_base_url'], '/' ) . '/embeddings', array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $s['api_key'],
				'Content-Type'  => 'application/json',
			),
			'body'    => wp_json_encode( array(
				'model' => $s['embed_model'],
				'input' => mb_substr( $text, 0, 6000, 'UTF-8' ),
			) ),
		) );
		if ( is_wp_error( $res ) ) {
			return null;
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( isset( $json['data'][0]['embedding'] ) && is_array( $json['data'][0]['embedding'] ) ) {
			return $json['data'][0]['embedding'];
		}
		return null;
	}
}