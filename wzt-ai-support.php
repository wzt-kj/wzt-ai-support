<?php
/**
 * Plugin Name: WZT AI Support
 * Description: AI智能客服机器人：从文章、页面、WooCommerce产品与上传资料构建本地RAG知识库，只按资料回答访客，绝不编造；离线可用、零成本，可选接入OpenAI兼容大模型接口。Grounded AI support chatbot with a local RAG knowledge base; answers strictly from your own content.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: 沃之涛科技 (Wozhitao Technology)
 * Author URI: https://www.seoceo.cn
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wzt-ai-support
 * Domain Path: /languages
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WZTAI_VERSION', '1.0.0' );
define( 'WZTAI_FILE', __FILE__ );
define( 'WZTAI_DIR', plugin_dir_path( __FILE__ ) );
define( 'WZTAI_URL', plugin_dir_url( __FILE__ ) );
define( 'WZTAI_SLUG', 'wzt-ai-support' );

require_once WZTAI_DIR . 'inc/helpers.php';
require_once WZTAI_DIR . 'inc/class-wztai-install.php';
require_once WZTAI_DIR . 'inc/class-wztai-chunker.php';
require_once WZTAI_DIR . 'inc/class-wztai-embedding.php';
require_once WZTAI_DIR . 'inc/class-wztai-indexer.php';
require_once WZTAI_DIR . 'inc/class-wztai-search.php';
require_once WZTAI_DIR . 'inc/class-wztai-ai.php';
require_once WZTAI_DIR . 'inc/class-wztai-chat.php';
require_once WZTAI_DIR . 'inc/class-wztai-rest.php';
require_once WZTAI_DIR . 'inc/class-wztai-cron.php';
require_once WZTAI_DIR . 'inc/class-wztai-widget.php';
require_once WZTAI_DIR . 'inc/class-wztai-admin.php';
require_once WZTAI_DIR . 'inc/class-wztai-telemetry.php';

register_activation_hook( __FILE__, array( 'WZT_AI_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WZT_AI_Install', 'deactivate' ) );

/**
 * Bootstrap plugin modules.
 *
 * @return void
 */
function wztai_bootstrap() {
	// Translations auto-load since WP 4.6 when the text domain matches the
	// plugin slug (wordpress.org), so load_plugin_textdomain() is not needed.
	WZT_AI_Indexer::init();
	WZT_AI_Cron::init();
	WZT_AI_Rest::init();
	WZT_AI_Widget::init();
	WZT_AI_Admin::init();
	WZT_AI_Telemetry::init();
}
add_action( 'plugins_loaded', 'wztai_bootstrap' );