<?php
/**
 * REST endpoints: public chat + widget config.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST controller.
 */
class WZT_AI_Rest {

	const NS = 'wztai/v1';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Route definitions.
	 *
	 * @return void
	 */
	public static function routes() {
		register_rest_route( self::NS, '/chat', array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => array( __CLASS__, 'chat' ),
			'permission_callback' => '__return_true',
		) );
		register_rest_route( self::NS, '/config', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array( __CLASS__, 'config' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * Widget configuration for the front end (no secrets).
	 *
	 * @return WP_REST_Response
	 */
	public static function config() {
		$s = wztai_settings();
		return rest_ensure_response( array(
			'botName'  => wztai_bot_name(),
			'welcome'  => wztai_welcome(),
			'position' => ( 'left' === $s['widget_position'] ) ? 'left' : 'right',
			'color'    => wztai_sanitize_color( $s['widget_color'] ),
			'icon'     => esc_url_raw( (string) $s['fab_icon_url'] ),
			'i18n'     => array(
				'title'        => wztai_bot_name(),
				'placeholder'  => wztai_t( '输入您的问题…', 'Type your question…' ),
				'send'         => wztai_t( '发送', 'Send' ),
				'thinking'     => wztai_t( '正在思考…', 'Thinking…' ),
				'error'        => wztai_t( '请求失败，请稍后再试', 'Request failed, please try again later' ),
				'sources'      => wztai_t( '参考来源', 'Sources' ),
				'close'        => wztai_t( '收起', 'Close' ),
				'empty'        => wztai_t( '知识库还没有内容，请先在后台索引网站内容', 'The knowledge base is empty yet. Index your site content in the admin first.' ),
				'retry'        => wztai_t( '重试', 'Retry' ),
				'timeout'      => wztai_t( '服务器响应超时，请检查网络后重试', 'The server is taking too long to respond. Please try again.' ),
				'offline'      => wztai_t( '网络不可用，请检查您的网络连接', 'Network unavailable. Please check your connection.' ),
				'offlineShort' => wztai_t( '离线', 'Offline' ),
				'onlineShort'  => wztai_t( '在线', 'Online' ),
				'sending'      => wztai_t( '发送中…', 'Sending…' ),
			),
		) );
	}

	/**
	 * Chat endpoint: nonce check, session hash, delegate to handler.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function chat( WP_REST_Request $req ) {
		$nonce = $req->get_header( 'X-WP-Nonce' );
		if ( ! $nonce ) {
			$nonce = $req->get_param( '_wztai_nonce' );
		}
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'wztai_bad_nonce', __( 'Security check failed.', 'wzt-ai-support' ), array( 'status' => 403 ) );
		}

		$message = (string) $req->get_param( 'message' );
		$session = sanitize_key( (string) $req->get_param( 'session_id' ) );
		$hash    = self::session_hash( $session );
		$history = self::sanitize_history( $req->get_param( 'history' ) );

		$result = WZT_AI_Chat::handle( $message, $hash, $history );
		return rest_ensure_response( $result );
	}

	/**
	 * Sanitize the client-provided conversation history.
	 *
	 * Only the last 12 turns are kept; roles are restricted to user/assistant
	 * and content is tag-stripped and length-capped. Malformed input is
	 * silently dropped (history is best-effort context, never required).
	 *
	 * @param mixed $raw Raw history parameter.
	 * @return array[] List of ['role' => string, 'content' => string].
	 */
	protected static function sanitize_history( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( array_slice( $raw, -12 ) as $turn ) {
			if ( ! is_array( $turn ) ) {
				continue;
			}
			$role = isset( $turn['role'] ) ? (string) $turn['role'] : '';
			if ( ! in_array( $role, array( 'user', 'assistant' ), true ) ) {
				continue;
			}
			$content = isset( $turn['content'] ) ? trim( wp_strip_all_tags( (string) $turn['content'] ) ) : '';
			if ( '' === $content ) {
				continue;
			}
			$out[] = array(
				'role'    => $role,
				'content' => mb_substr( $content, 0, 2000, 'UTF-8' ),
			);
		}
		return $out;
	}

	/**
	 * Session hash from IP + UA + client session id (raw values never stored).
	 *
	 * @param string $session_id Client-provided session key.
	 * @return string
	 */
	public static function session_hash( $session_id ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // phpcs:ignore
		return hash( 'sha256', $ip . '|' . $ua . '|' . $session_id );
	}
}