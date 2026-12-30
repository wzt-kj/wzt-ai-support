<?php
/**
 * Front-end chat widget: floating bubble + inline shortcode.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Widget loader.
 */
class WZT_AI_Widget {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'wztai_chatbot', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'render_floating' ) );
	}

	/**
	 * Whether the floating widget should load.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$s = wztai_settings();
		return ! empty( $s['widget_enabled'] );
	}

	/**
	 * Register + localize assets.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style( 'wztai-widget', WZTAI_URL . 'assets/widget.css', array(), WZTAI_VERSION );
		wp_register_script( 'wztai-widget', WZTAI_URL . 'assets/widget.js', array(), WZTAI_VERSION, true );
		wp_localize_script( 'wztai-widget', 'WZTAI_CFG', array(
			'restUrl' => esc_url_raw( rest_url( 'wztai/v1/' ) ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
		) );
	}

	/**
	 * Enqueue assets (idempotent).
	 *
	 * @return void
	 */
	public static function enqueue() {
		self::register_assets();
		wp_enqueue_style( 'wztai-widget' );
		wp_enqueue_script( 'wztai-widget' );
	}

	/**
	 * Render the floating FAB + panel containers in the footer.
	 *
	 * @return void
	 */
	public static function render_floating() {
		if ( ! self::enabled() || is_admin() || wp_doing_ajax() || is_feed() ) {
			return;
		}
		$s = wztai_settings();
		self::enqueue();

		$pos   = ( 'left' === $s['widget_position'] ) ? 'left' : 'right';
		$color = wztai_sanitize_color( $s['widget_color'] );
		printf(
			'<div id="wztai-root" class="wztai-floating" data-position="%s" data-color="%s"></div>',
			esc_attr( $pos ),
			esc_attr( $color )
		);
	}

	/**
	 * Shortcode [wztai_chatbot]: inline chat container.
	 *
	 * @param array $atts Shortcode attributes (ignored).
	 * @return string
	 */
	public static function shortcode( $atts ) { // phpcs:ignore
		self::enqueue();
		return '<div class="wztai-inline" data-wztai-inline></div>';
	}
}