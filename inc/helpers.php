<?php
/**
 * Shared helpers: bilingual strings, settings, table names.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bilingual string helper. Returns Chinese when the active locale is zh*,
 * English otherwise. Used for all plugin UI strings so the plugin is
 * bilingual out of the box without requiring compiled translations.
 *
 * @param string $zh Chinese text.
 * @param string $en English text.
 * @return string
 */
function wztai_t( $zh, $en ) {
	if ( is_admin() && function_exists( 'get_user_locale' ) ) {
		$locale = get_user_locale();
	} else {
		$locale = get_locale();
	}
	return ( 0 === strpos( (string) $locale, 'zh' ) ) ? $zh : $en;
}

/**
 * Whether the active locale is Chinese.
 *
 * @return bool
 */
function wztai_is_zh() {
	if ( is_admin() && function_exists( 'get_user_locale' ) ) {
		$locale = get_user_locale();
	} else {
		$locale = get_locale();
	}
	return 0 === strpos( (string) $locale, 'zh' );
}

/**
 * Fully qualified table name.
 *
 * @param string $suffix Table suffix without prefix (docs|chunks|logs).
 * @return string
 */
function wztai_table( $suffix ) {
	global $wpdb;
	return $wpdb->prefix . 'wztai_' . $suffix;
}

/**
 * Plugin default settings.
 *
 * @return array
 */
function wztai_defaults() {
	return array(
		'ai_mode'              => 'offline',                    // offline | api
		'api_base_url'         => '',                           // OpenAI-compatible base, e.g. http://host:8080/v1
		'api_key'              => '',                           // stored in options, never exposed to front end
		'chat_model'           => '',
		'embed_model'          => '',
		'embed_dim'            => 512,                          // offline hash-embedding dimensions
		'widget_enabled'       => 1,
		'widget_position'      => 'right',                      // left | right
		'widget_color'         => '#1f6fe5',
		'fab_icon_url'         => '',                           // custom FAB icon URL; '' = default SVG icon
		'fab_icon_path'        => '',                           // absolute path of the uploaded icon (for cleanup only)
		'bot_name'             => '',                           // empty => derived from site name
		'welcome'              => '',                           // empty => default greeting
		'contact_info'         => '',                           // shown when nothing is found
		'index_posts'          => 1,
		'index_products'       => 1,                            // requires WooCommerce
		'index_post_types'     => array( 'post', 'page' ),
		'chunk_size'           => 800,
		'chunk_overlap'        => 100,
		'top_k'                => 5,
		'similarity_threshold' => 0.25,
		'strict_grounded'      => 1,                            // refuse to answer outside the knowledge base
		'rate_limit'           => 20,                           // messages per hour per session, 0 = unlimited
		'log_enabled'          => 1,
		'log_retention'        => 30,                           // days, 0 = keep forever
		'purge_on_uninstall'   => 0,                            // drop tables on uninstall
		'telemetry_enabled'    => 1,                            // anonymous daily usage report (opt-out, disclosed on settings page)
	);
}

/**
 * Get merged plugin settings.
 *
 * @return array
 */
function wztai_settings() {
	$s = get_option( 'wztai_settings', array() );
	return wp_parse_args( is_array( $s ) ? $s : array(), wztai_defaults() );
}

/**
 * Save a subset of settings (merged over current values).
 *
 * @param array $patch Settings to merge.
 * @return array The saved settings.
 */
function wztai_save_settings( $patch ) {
	$cur = wztai_settings();
	update_option( 'wztai_settings', wp_parse_args( $patch, $cur ) );
	return wztai_settings();
}

/**
 * Bot display name.
 *
 * @return string
 */
function wztai_bot_name() {
	$s = wztai_settings();
	if ( ! empty( $s['bot_name'] ) ) {
		return $s['bot_name'];
	}
	return wztai_t( get_bloginfo( 'name' ) . ' 智能客服', get_bloginfo( 'name' ) . ' AI Support' );
}

/**
 * Default welcome message.
 *
 * @return string
 */
function wztai_welcome() {
	$s = wztai_settings();
	if ( ! empty( $s['welcome'] ) ) {
		return $s['welcome'];
	}
	return wztai_t(
		'您好！我是本站的 AI 客服，只根据站内资料回答您的问题。请问有什么可以帮您？',
		'Hi! I am this site\'s AI assistant. I answer strictly from the site\'s own knowledge base. How can I help you?'
	);
}

/**
 * Sanitize a hex color, with fallback.
 *
 * @param string $color Candidate color.
 * @return string
 */
function wztai_sanitize_color( $color ) {
	$color = sanitize_hex_color( $color );
	return $color ? $color : '#1f6fe5';
}