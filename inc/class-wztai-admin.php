<?php
/**
 * Admin UI: knowledge base, settings, conversation logs.
 *
 * @package WZT_AI_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin pages and actions.
 */
class WZT_AI_Admin {

	/**
	 * Hook suffixes of the plugin admin pages (collected at menu registration).
	 *
	 * @var string[]
	 */
	protected static $page_hooks = array();

	/**
	 * Whether SVG uploads are allowed for the current request.
	 * Only enabled while handling the widget-icon upload endpoint, so SVG
	 * stays blocked for the rest of the site (wp core default).
	 *
	 * @var bool
	 */
	protected static $allow_svg = false;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_wztai_save_settings', array( __CLASS__, 'action_save_settings' ) );
		add_action( 'admin_post_wztai_add_doc', array( __CLASS__, 'action_add_doc' ) );
		add_action( 'admin_post_wztai_doc_action', array( __CLASS__, 'action_doc' ) );
		add_action( 'admin_post_wztai_index', array( __CLASS__, 'action_index' ) );
		add_action( 'admin_post_wztai_clear_logs', array( __CLASS__, 'action_clear_logs' ) );
		add_action( 'admin_post_wztai_icon_action', array( __CLASS__, 'action_icon' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'upload_mimes', array( __CLASS__, 'mimes' ) );
	}

	/**
	 * Admin menu.
	 *
	 * @return void
	 */
	public static function menu() {
		$menu_title = wztai_t( 'WZT AI 客服', 'WZT AI Support' );
		// Capture the real hook suffixes returned by WP (toplevel_page_* /
		// {parent}_page_*) so admin assets enqueue on exactly these pages.
		self::$page_hooks[] = add_menu_page(
			$menu_title,
			$menu_title,
			'manage_options',
			'wzt-ai-support',
			array( __CLASS__, 'page_knowledge' ),
			'dashicons-format-chat',
			56
		);
		self::$page_hooks[] = add_submenu_page( 'wzt-ai-support', wztai_t( '知识库', 'Knowledge Base' ), wztai_t( '知识库', 'Knowledge Base' ), 'manage_options', 'wzt-ai-support', array( __CLASS__, 'page_knowledge' ) );
		self::$page_hooks[] = add_submenu_page( 'wzt-ai-support', wztai_t( '设置', 'Settings' ), wztai_t( '设置', 'Settings' ), 'manage_options', 'wzt-ai-settings', array( __CLASS__, 'page_settings' ) );
		self::$page_hooks[] = add_submenu_page( 'wzt-ai-support', wztai_t( '对话日志', 'Chat Logs' ), wztai_t( '对话日志', 'Chat Logs' ), 'manage_options', 'wzt-ai-logs', array( __CLASS__, 'page_logs' ) );
	}

	/**
	 * Enqueue admin assets on plugin pages only.
	 *
	 * @param string $hook Current screen hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		// $page_hooks is filled during admin_menu, which fires before
		// admin_enqueue_scripts.
		if ( empty( self::$page_hooks ) || ! in_array( $hook, self::$page_hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'wztai-admin', WZTAI_URL . 'assets/admin.css', array(), WZTAI_VERSION );
		wp_enqueue_script( 'wztai-admin', WZTAI_URL . 'assets/admin.js', array(), WZTAI_VERSION, true );
		wp_localize_script( 'wztai-admin', 'WZTAI_ADMIN', array(
			'ajaxUrl'  => admin_url( 'admin-post.php' ),
			'nonce'    => wp_create_nonce( 'wztai_admin' ),
			'i18n'     => array(
				'indexing'  => wztai_t( '索引中…', 'Indexing…' ),
				'done'      => wztai_t( '索引完成', 'Indexing complete' ),
				'failed'    => wztai_t( '索引请求失败', 'Index request failed' ),
				'confirmDel' => wztai_t( '确定删除这条资料吗？其已索引的内容会一并删除。', 'Delete this document? Its indexed chunks will be removed too.' ),
				'confirmForce' => wztai_t( '重建索引会清空现有全部向量块并重新索引全站，确定继续？', 'Rebuild will clear ALL existing chunks and re-index the whole site. Continue?' ),
				'uploading'   => wztai_t( '上传中…', 'Uploading…' ),
				'uploaded'    => wztai_t( '图标已更新', 'Icon updated' ),
				'uploadFail'  => wztai_t( '图标上传失败', 'Icon upload failed' ),
				'pickFile'    => wztai_t( '请先选择要上传的图片', 'Please choose an image first' ),
				'removed'     => wztai_t( '已恢复默认图标', 'Default icon restored' ),
				'needInput'   => wztai_t( '请先粘贴内容或选择文件', 'Paste content or choose files first' ),
				'okWord'      => wztai_t( '成功', 'Succeeded' ),
				'failWord'    => wztai_t( '失败', 'Failed' ),
			),
		) );
	}

	/**
	 * Admin notices on plugin pages.
	 *
	 * @return void
	 */
	public static function notices() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'wzt-ai' ) ) {
			return;
		}
		$s = wztai_settings();
		if ( 'api' === $s['ai_mode'] && ( empty( $s['api_key'] ) || empty( $s['api_base_url'] ) ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( wztai_t( 'WZT AI：已选择 API 模式但接口地址或密钥未配置完整，当前自动回退到离线模式。', 'WZT AI: API mode selected but endpoint/key incomplete — currently falling back to offline mode.' ) ) . '</p></div>';
		}
		$stats = WZT_AI_Indexer::stats();
		if ( 0 === $stats['total'] ) {
			echo '<div class="notice notice-info"><p>' . esc_html( wztai_t( 'WZT AI：知识库还是空的。请先在「知识库」页执行全站索引，或上传产品资料。', 'WZT AI: The knowledge base is empty. Run site indexing or upload product documents first.' ) ) . '</p></div>';
		}
	}

	/**
	 * Allow uploading knowledge documents.
	 *
	 * @param array $mimes Existing mimes.
	 * @return array
	 */
	public static function mimes( $mimes ) {
		// Markdown files are plain text as far as finfo is concerned; WP core
		// rejects a declared text/markdown when the real type is text/plain,
		// so map md/markdown to text/plain.
		$mimes['txt']      = 'text/plain';
		$mimes['md']       = 'text/plain';
		$mimes['markdown'] = 'text/plain';
		$mimes['docx']     = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
		$mimes['pdf']      = 'application/pdf';
		// wp_upload_bits() re-checks the filename against the global list and
		// svg is not a WordPress default, so allow it only during the icon
		// upload request instead of opening SVG uploads site-wide.
		if ( self::$allow_svg ) {
			$mimes['svg'] = 'image/svg+xml';
		}
		return $mimes;
	}

	/* ---------------------------------------------------------------------
	 * Actions
	 * ------------------------------------------------------------------- */

	/**
	 * Save settings.
	 *
	 * @return void
	 */
	public static function action_save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'wztai_settings' );

		$post = wp_unslash( $_POST ); // phpcs:ignore
		$pub_types = get_post_types( array( 'public' => true ) );
		$types_in = array();
		if ( isset( $post['index_post_types'] ) && is_array( $post['index_post_types'] ) ) {
			foreach ( $post['index_post_types'] as $t ) {
				if ( in_array( $t, $pub_types, true ) ) {
					$types_in[] = $t;
				}
			}
		}

		$patch = array(
			'ai_mode'              => ( isset( $post['ai_mode'] ) && 'api' === $post['ai_mode'] ) ? 'api' : 'offline',
			'api_base_url'         => isset( $post['api_base_url'] ) ? esc_url_raw( trim( $post['api_base_url'] ) ) : '',
			'chat_model'           => isset( $post['chat_model'] ) ? sanitize_text_field( trim( $post['chat_model'] ) ) : '',
			'embed_model'          => isset( $post['embed_model'] ) ? sanitize_text_field( trim( $post['embed_model'] ) ) : '',
			'embed_dim'            => isset( $post['embed_dim'] ) ? max( 64, min( 4096, (int) $post['embed_dim'] ) ) : 512,
			'widget_enabled'       => empty( $post['widget_enabled'] ) ? 0 : 1,
			'widget_position'      => ( isset( $post['widget_position'] ) && 'left' === $post['widget_position'] ) ? 'left' : 'right',
			'widget_color'         => wztai_sanitize_color( isset( $post['widget_color'] ) ? $post['widget_color'] : '' ),
			'bot_name'             => isset( $post['bot_name'] ) ? mb_substr( sanitize_text_field( $post['bot_name'] ), 0, 60, 'UTF-8' ) : '',
			'welcome'              => isset( $post['welcome'] ) ? mb_substr( sanitize_text_field( $post['welcome'] ), 0, 300, 'UTF-8' ) : '',
			'contact_info'         => isset( $post['contact_info'] ) ? mb_substr( sanitize_text_field( $post['contact_info'] ), 0, 300, 'UTF-8' ) : '',
			'index_posts'          => empty( $post['index_posts'] ) ? 0 : 1,
			'index_products'       => empty( $post['index_products'] ) ? 0 : 1,
			'index_post_types'     => $types_in,
			'chunk_size'           => isset( $post['chunk_size'] ) ? max( 200, min( 5000, (int) $post['chunk_size'] ) ) : 800,
			'chunk_overlap'        => isset( $post['chunk_overlap'] ) ? max( 0, min( 1000, (int) $post['chunk_overlap'] ) ) : 100,
			'top_k'                => isset( $post['top_k'] ) ? max( 1, min( 20, (int) $post['top_k'] ) ) : 5,
			'similarity_threshold' => isset( $post['similarity_threshold'] ) ? max( 0, min( 1, (float) $post['similarity_threshold'] ) ) : 0.25,
			'strict_grounded'      => empty( $post['strict_grounded'] ) ? 0 : 1,
			'rate_limit'           => isset( $post['rate_limit'] ) ? max( 0, min( 1000, (int) $post['rate_limit'] ) ) : 20,
			'log_enabled'          => empty( $post['log_enabled'] ) ? 0 : 1,
			'log_retention'        => isset( $post['log_retention'] ) ? max( 0, min( 365, (int) $post['log_retention'] ) ) : 30,
			'purge_on_uninstall'   => empty( $post['purge_on_uninstall'] ) ? 0 : 1,
			'telemetry_enabled'    => empty( $post['telemetry_enabled'] ) ? 0 : 1,
		);

		// API key: only overwrite when a non-empty value was submitted.
		if ( isset( $post['api_key'] ) && '' !== trim( $post['api_key'] ) ) {
			$patch['api_key'] = sanitize_text_field( trim( $post['api_key'] ) );
		}

		wztai_save_settings( $patch );
		wp_safe_redirect( add_query_arg( array( 'page' => 'wzt-ai-settings', 'updated' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Add manual documents: pasted text and/or one or more uploaded files.
	 *
	 * Works both as a classic form POST (redirect + notice) and as AJAX
	 * (ajax=1 → JSON with per-file results), so the admin UI can submit a
	 * whole batch — selected via the dialog or dropped onto the zone — with
	 * progress feedback.
	 *
	 * @return void
	 */
	public static function action_add_doc() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'wztai_add_doc' );

		$is_ajax = ! empty( $_POST['ajax'] ); // phpcs:ignore
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : ''; // phpcs:ignore
		$content = isset( $_POST['content'] ) ? wp_unslash( $_POST['content'] ) : ''; // phpcs:ignore

		$files   = self::collect_upload_files();
		$results = array();
		$ok      = 0;
		$fail    = 0;
		global $wpdb;

		if ( ! empty( $files ) ) {
			// File mode: one document per uploaded file.
			$single = ( 1 === count( $files ) );
			foreach ( $files as $f ) {
				$name = isset( $f['name'] ) ? sanitize_text_field( $f['name'] ) : wztai_t( '未命名文件', 'Untitled file' );
				if ( empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) { // phpcs:ignore
					$fail++;
					$results[] = array( 'name' => $name, 'ok' => false, 'kind' => 'upload', 'error' => self::upload_error_text( $f['error'] ) );
					continue;
				}
				$overrides = array(
					'test_form' => false,
					'action'    => 'wztai_add_doc',
					'mimes'     => array(
						'txt'      => 'text/plain',
						'md'       => 'text/plain',
						'markdown' => 'text/plain',
						'docx'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
						'pdf'      => 'application/pdf',
					),
				);
				$up = wp_handle_upload( $f, $overrides ); // phpcs:ignore
				if ( isset( $up['error'] ) ) {
					$fail++;
					$results[] = array( 'name' => $name, 'ok' => false, 'kind' => 'upload', 'error' => $up['error'] );
					continue;
				}
				$doc = array(
					'title'       => ( $single && '' !== $title ) ? $title : self::doc_title( $up['file'] ),
					'content'     => '',
					'file_path'   => $up['file'],
					'source_type' => 'file',
					'created_at'  => current_time( 'mysql' ),
					'updated_at'  => current_time( 'mysql' ),
				);
				$wpdb->insert( wztai_table( 'docs' ), $doc, array( '%s', '%s', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore
				$doc_id = (int) $wpdb->insert_id;
				$r      = WZT_AI_Indexer::index_doc( $doc_id );
				if ( is_wp_error( $r ) ) {
					$fail++;
					$results[] = array( 'name' => $doc['title'], 'ok' => false, 'kind' => 'index', 'error' => $r->get_error_message() );
				} else {
					$ok++;
					$results[] = array( 'name' => $doc['title'], 'ok' => true, 'kind' => '', 'error' => '' );
				}
			}
		} elseif ( '' !== trim( (string) $content ) ) {
			// Paste mode: a single document from the pasted text.
			$doc = array(
				'title'       => ( '' !== $title ) ? $title : wztai_t( '未命名资料', 'Untitled document' ),
				'content'     => mb_substr( wp_strip_all_tags( $content ), 0, 500000, 'UTF-8' ),
				'file_path'   => '',
				'source_type' => 'manual',
				'created_at'  => current_time( 'mysql' ),
				'updated_at'  => current_time( 'mysql' ),
			);
			$wpdb->insert( wztai_table( 'docs' ), $doc, array( '%s', '%s', '%s', '%s', '%s', '%s' ) ); // phpcs:ignore
			$doc_id = (int) $wpdb->insert_id;
			$r      = WZT_AI_Indexer::index_doc( $doc_id );
			if ( is_wp_error( $r ) ) {
				$fail++;
				$results[] = array( 'name' => $doc['title'], 'ok' => false, 'kind' => 'index', 'error' => $r->get_error_message() );
			} else {
				$ok++;
				$results[] = array( 'name' => $doc['title'], 'ok' => true, 'kind' => '', 'error' => '' );
			}
		} else {
			// Nothing submitted.
			if ( $is_ajax ) {
				wp_send_json_error( array( 'message' => wztai_t( '请粘贴内容或选择文件', 'Please paste content or choose a file' ) ), 400 );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => 'wzt-ai-support', 'msg' => 'empty' ), admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( $is_ajax ) {
			wp_send_json_success( array(
				'results' => $results,
				'ok'      => $ok,
				'fail'    => $fail,
			) );
		}

		// Classic (no-JS) fallback: redirect with a summary message.
		if ( 1 === ( $ok + $fail ) ) {
			$r = $results[0];
			if ( $r['ok'] ) {
				$msg = 'added';
			} elseif ( 'index' === $r['kind'] ) {
				$msg = 'index_error:' . rawurlencode( $r['error'] );
			} else {
				$msg = 'upload_error:' . rawurlencode( $r['error'] );
			}
		} else {
			$msg = 'added_many:' . $ok . ':' . $fail;
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'wzt-ai-support', 'msg' => $msg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Normalize uploaded files from $_FILES into a flat list.
	 *
	 * Accepts both the multi-file field `files[]` and the legacy single
	 * `file` field.
	 *
	 * @return array[] List of $_FILES-style single-file arrays.
	 */
	protected static function collect_upload_files() {
		$out = array();
		// Nonce already verified by the caller (check_admin_referer wztai_add_doc).
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- caller verifies the nonce; $_FILES entries are validated (error codes checked, move_uploaded_file guards tmp_name).
		if ( isset( $_FILES['files'] ) && is_array( $_FILES['files']['name'] ) ) {
			foreach ( array_keys( $_FILES['files']['name'] ) as $i ) {
				$err = isset( $_FILES['files']['error'][ $i ] ) ? (int) $_FILES['files']['error'][ $i ] : UPLOAD_ERR_NO_FILE; // phpcs:ignore
				if ( UPLOAD_ERR_NO_FILE === $err ) {
					continue;
				}
				$out[] = array(
					'name'     => isset( $_FILES['files']['name'][ $i ] ) ? $_FILES['files']['name'][ $i ] : '', // phpcs:ignore
					'type'     => isset( $_FILES['files']['type'][ $i ] ) ? $_FILES['files']['type'][ $i ] : '', // phpcs:ignore
					'tmp_name' => isset( $_FILES['files']['tmp_name'][ $i ] ) ? $_FILES['files']['tmp_name'][ $i ] : '', // phpcs:ignore
					'error'    => $err,
					'size'     => isset( $_FILES['files']['size'][ $i ] ) ? (int) $_FILES['files']['size'][ $i ] : 0, // phpcs:ignore
				);
			}
		} elseif ( isset( $_FILES['file'] ) && is_array( $_FILES['file'] ) ) {
			$out[] = $_FILES['file'];
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		return $out;
	}

	/**
	 * Human readable text for a PHP $_FILES upload error code.
	 *
	 * (WordPress core has no upload_error() helper.)
	 *
	 * @param int $code Raw $_FILES error code.
	 * @return string
	 */
	protected static function upload_error_text( $code ) {
		switch ( (int) $code ) {
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return wztai_t( '文件过大，超过服务器上传限制', 'File is larger than the server upload limit' );
			case UPLOAD_ERR_PARTIAL:
				return wztai_t( '文件只传输了一部分，请重试', 'File was only partially uploaded, please retry' );
			case UPLOAD_ERR_NO_FILE:
				return wztai_t( '没有文件被上传', 'No file was uploaded' );
			case UPLOAD_ERR_NO_TMP_DIR:
				return wztai_t( '服务器缺少临时目录', 'Missing a temporary folder' );
			case UPLOAD_ERR_CANT_WRITE:
				return wztai_t( '服务器写入失败', 'Failed to write file to disk' );
			case UPLOAD_ERR_EXTENSION:
				return wztai_t( '上传被 PHP 扩展中断', 'Upload stopped by a PHP extension' );
			default:
				return wztai_t( '上传失败', 'Upload failed' );
		}
	}

	/**
	 * Document title derived from an uploaded file name (extension stripped).
	 *
	 * @param string $path Absolute path of the stored file.
	 * @return string
	 */
	protected static function doc_title( $path ) {
		$name = sanitize_text_field( (string) pathinfo( basename( $path ), PATHINFO_FILENAME ) ); // phpcs:ignore
		return ( '' !== $name ) ? $name : wztai_t( '未命名资料', 'Untitled document' );
	}

	/**
	 * Reindex / delete one document.
	 *
	 * @return void
	 */
	public static function action_doc() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'wztai_doc_action' );

		$id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0; // phpcs:ignore
		$op = isset( $_REQUEST['op'] ) ? sanitize_key( $_REQUEST['op'] ) : ''; // phpcs:ignore

		if ( $id > 0 ) {
			if ( 'delete' === $op ) {
				global $wpdb;
				$doc = $wpdb->get_row( $wpdb->prepare( 'SELECT source_type, file_path FROM ' . wztai_table( 'docs' ) . ' WHERE id=%d', $id ) ); // phpcs:ignore
				if ( $doc ) {
					$wpdb->delete( wztai_table( 'chunks' ), array( 'source_type' => $doc->source_type, 'source_id' => $id ), array( '%s', '%d' ) ); // phpcs:ignore
					$wpdb->delete( wztai_table( 'docs' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore
					// Remove the uploaded file, but only inside the uploads directory.
					if ( ! empty( $doc->file_path ) ) {
						$updir = wp_get_upload_dir();
						$real  = realpath( $doc->file_path );
						$base  = realpath( $updir['basedir'] );
						if ( $real && $base && 0 === strpos( $real, $base ) ) {
							@unlink( $real ); // phpcs:ignore
						}
					}
				}
			} elseif ( 'reindex' === $op ) {
				WZT_AI_Indexer::index_doc( $id );
			}
		}

		wp_safe_redirect( add_query_arg( array( 'page' => 'wzt-ai-support', 'msg' => $op . '_' . $id ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * AJAX: run one indexing batch.
	 *
	 * @return void
	 */
	public static function action_index() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		check_admin_referer( 'wztai_admin' );

		$force = ! empty( $_REQUEST['force'] ); // phpcs:ignore
		$state = WZT_AI_Indexer::run_batch( $force );
		wp_send_json_success( array(
			'state' => $state,
			'stats' => WZT_AI_Indexer::stats(),
		) );
	}

	/**
	 * Clear all chat logs.
	 *
	 * @return void
	 */
	public static function action_clear_logs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Forbidden' );
		}
		check_admin_referer( 'wztai_clear_logs' );
		global $wpdb;
		$wpdb->query( 'TRUNCATE TABLE ' . wztai_table( 'logs' ) ); // phpcs:ignore
		wp_safe_redirect( add_query_arg( array( 'page' => 'wzt-ai-logs', 'msg' => 'cleared' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * AJAX: upload or remove the custom floating-button icon.
	 *
	 * @return void
	 */
	public static function action_icon() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		check_admin_referer( 'wztai_admin' );

		$op = isset( $_REQUEST['op'] ) ? sanitize_key( wp_unslash( $_REQUEST['op'] ) ) : ''; // phpcs:ignore
		$s  = wztai_settings();

		if ( 'remove' === $op ) {
			self::delete_icon_file( $s['fab_icon_path'] );
			wztai_save_settings( array( 'fab_icon_url' => '', 'fab_icon_path' => '' ) );
			wp_send_json_success( array( 'url' => '' ) );
		}

		if ( empty( $_FILES['icon']['tmp_name'] ) || ! is_uploaded_file( $_FILES['icon']['tmp_name'] ) ) { // phpcs:ignore
			wp_send_json_error( array( 'message' => wztai_t( '请选择要上传的图片', 'Please choose an image to upload' ) ), 400 );
		}
		$size = isset( $_FILES['icon']['size'] ) ? (int) $_FILES['icon']['size'] : 0; // phpcs:ignore
		if ( $size > 2 * 1024 * 1024 ) {
			wp_send_json_error( array( 'message' => wztai_t( '图片不能超过 2MB', 'Image must be 2MB or smaller' ) ), 400 );
		}

		$overrides = array(
			'test_form' => false,
			'action'    => 'wztai_icon_action',
			'mimes'     => array(
				'png'  => 'image/png',
				'jpg'  => 'image/jpeg',
				'jpeg' => 'image/jpeg',
				'webp' => 'image/webp',
				'gif'  => 'image/gif',
				'svg'  => 'image/svg+xml',
			),
		);
		self::$allow_svg = true;
		$up = wp_handle_upload( $_FILES['icon'], $overrides ); // phpcs:ignore
		if ( isset( $up['error'] ) ) {
			wp_send_json_error( array( 'message' => $up['error'] ), 400 );
		}

		// Basic hardening: refuse SVGs that carry scripts or event handlers.
		$ext = strtolower( pathinfo( $up['file'], PATHINFO_EXTENSION ) );
		if ( 'svg' === $ext ) {
			$content = file_get_contents( $up['file'] ); // phpcs:ignore
			if ( false !== $content && preg_match( '/<script|\son\w+\s*=\s*["\']/i', $content ) ) {
				@unlink( $up['file'] ); // phpcs:ignore
				wp_send_json_error( array( 'message' => wztai_t( 'SVG 内不允许包含脚本或事件属性', 'SVG must not contain scripts or event attributes' ) ), 400 );
			}
		}

		// Replacing the icon: remove the previously uploaded file.
		self::delete_icon_file( $s['fab_icon_path'] );
		wztai_save_settings( array(
			'fab_icon_url'  => $up['url'],
			'fab_icon_path' => $up['file'],
		) );
		wp_send_json_success( array( 'url' => $up['url'] ) );
	}

	/**
	 * Delete a previously uploaded icon file (restricted to the uploads dir).
	 *
	 * @param string $path Absolute path recorded in settings.
	 * @return void
	 */
	protected static function delete_icon_file( $path ) {
		if ( empty( $path ) ) {
			return;
		}
		$updir = wp_get_upload_dir();
		$real  = realpath( $path );
		$base  = realpath( $updir['basedir'] );
		if ( $real && $base && 0 === strpos( $real, $base ) ) {
			@unlink( $real ); // phpcs:ignore
		}
	}

	/* ---------------------------------------------------------------------
	 * Pages
	 * ------------------------------------------------------------------- */

	/**
	 * Knowledge base page.
	 *
	 * @return void
	 */
	public static function page_knowledge() {
		$stats = WZT_AI_Indexer::stats();
		global $wpdb;
		$docs = $wpdb->get_results( 'SELECT * FROM ' . wztai_table( 'docs' ) . ' ORDER BY id DESC LIMIT 200' ); // phpcs:ignore
		$msg  = isset( $_GET['msg'] ) ? sanitize_text_field( wp_unslash( $_GET['msg'] ) ) : ''; // phpcs:ignore
		?>
		<div class="wrap wztai-admin">
			<h1><?php echo esc_html( wztai_t( 'WZT AI 客服 · 知识库', 'WZT AI Support · Knowledge Base' ) ); ?></h1>
			<?php if ( $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( self::msg_text( $msg ) ); ?></p></div>
			<?php endif; ?>

			<div class="wztai-cards">
				<div class="wztai-card"><div class="wztai-card-num"><?php echo (int) $stats['total']; ?></div><div class="wztai-card-label"><?php echo esc_html( wztai_t( '向量块总数', 'Total chunks' ) ); ?></div></div>
				<div class="wztai-card"><div class="wztai-card-num"><?php echo (int) $stats['docs']; ?></div><div class="wztai-card-label"><?php echo esc_html( wztai_t( '手动资料', 'Manual documents' ) ); ?></div></div>
				<div class="wztai-card"><div class="wztai-card-num"><?php echo (int) $stats['pending']; ?></div><div class="wztai-card-label"><?php echo esc_html( wztai_t( '待更新队列', 'Pending queue' ) ); ?></div></div>
				<div class="wztai-card">
					<div class="wztai-card-num"><?php echo esc_html( isset( $stats['by_type']['post'] ) ? (int) $stats['by_type']['post'] : 0 ); ?> / <?php echo esc_html( isset( $stats['by_type']['page'] ) ? (int) $stats['by_type']['page'] : 0 ); ?></div>
					<div class="wztai-card-label"><?php echo esc_html( wztai_t( '文章 / 页面块', 'Post / page chunks' ) ); ?></div>
				</div>
				<div class="wztai-card">
					<div class="wztai-card-num"><?php echo esc_html( isset( $stats['by_type']['product'] ) ? (int) $stats['by_type']['product'] : 0 ); ?></div>
					<div class="wztai-card-label"><?php echo esc_html( wztai_t( '商品块', 'Product chunks' ) ); ?></div>
				</div>
			</div>

			<div class="wztai-section">
				<h2><?php echo esc_html( wztai_t( '全站索引', 'Site indexing' ) ); ?></h2>
				<p class="description"><?php echo esc_html( wztai_t( '把网站已发布的文章/页面（以及 WooCommerce 商品，如启用）切块并向量化。内容更新后会自动进入待更新队列。', 'Chunk and vectorize published posts/pages (and WooCommerce products when enabled). Updated content automatically queues for reindexing.' ) ); ?></p>
				<p>
					<button type="button" class="button button-primary" id="wztai-index-btn"><?php echo esc_html( wztai_t( '开始索引', 'Start indexing' ) ); ?></button>
					<button type="button" class="button" id="wztai-rebuild-btn"><?php echo esc_html( wztai_t( '重建索引（清空重来）', 'Rebuild (clear & re-index)' ) ); ?></button>
					<span id="wztai-index-progress" class="wztai-progress" style="display:none;">
						<span class="wztai-progress-bar"><span class="wztai-progress-fill" id="wztai-progress-fill"></span></span>
						<span id="wztai-progress-text"></span>
					</span>
				</p>
			</div>

			<div class="wztai-section">
				<h2><?php echo esc_html( wztai_t( '添加资料', 'Add documents' ) ); ?></h2>
				<p class="description"><?php echo esc_html( wztai_t( '支持粘贴文本/FAQ，或上传 TXT / Markdown / DOCX / PDF。手动资料在检索时拥有优先权。', 'Paste text/FAQ or upload TXT / Markdown / DOCX / PDF. Manual documents get retrieval priority.' ) ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="wztai-add-doc">
					<?php wp_nonce_field( 'wztai_add_doc' ); ?>
					<input type="hidden" name="action" value="wztai_add_doc" />
					<p><label><?php echo esc_html( wztai_t( '标题（可选）', 'Title (optional)' ) ); ?><br /><input type="text" name="title" class="regular-text" placeholder="<?php echo esc_attr( wztai_t( '例如：产品保修政策', 'e.g. Product warranty policy' ) ); ?>" /> <span class="description"><?php echo esc_html( wztai_t( '仅单个文件或粘贴内容时生效，多个文件时默认用文件名作标题', 'Used for a single file / pasted text only; with multiple files the file names are used' ) ); ?></span></label></p>
					<p><label><?php echo esc_html( wztai_t( '粘贴内容（与文件二选一）', 'Paste content (or use files)' ) ); ?><br /><textarea name="content" rows="6" class="large-text"></textarea></label></p>
					<p class="wztai-dz-label"><strong><?php echo esc_html( wztai_t( '上传文件（可多选 / 拖入，与上面对二选一）', 'Upload files (multi-select or drag & drop, or use paste)' ) ); ?></strong></p>
					<div class="wztai-dropzone" id="wztai-dropzone" tabindex="0" role="button" aria-label="<?php echo esc_attr( wztai_t( '拖入文件到此处，或点击选择文件', 'Drag files here, or click to choose files' ) ); ?>">
						<span class="wztai-dz-icon"><svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor" aria-hidden="true"><path d="M12 3l4.5 4.5-2.5 0v6h-4v-6l-2.5 0L12 3zm-7 12h14v3H5v-3zm-1 5h16v1H4v-1z"/></svg></span>
						<span class="wztai-dz-main"><?php echo esc_html( wztai_t( '拖入文件到此处，或点击选择', 'Drag files here, or click to choose' ) ); ?></span>
						<span class="wztai-dz-hint"><?php echo esc_html( wztai_t( '支持 TXT / Markdown / DOCX / PDF，数量不限', 'TXT / Markdown / DOCX / PDF, any number of files' ) ); ?></span>
						<input type="file" id="wztai-doc-files" name="files[]" multiple accept=".txt,.md,.markdown,.docx,.pdf" class="wztai-dz-input" />
					</div>
					<ul class="wztai-file-list" id="wztai-file-list" hidden></ul>
					<p>
						<button type="submit" class="button button-primary"><?php echo esc_html( wztai_t( '添加并索引', 'Add & index' ) ); ?></button>
						<span id="wztai-add-progress" class="wztai-progress" style="display:none;">
							<span class="wztai-progress-bar"><span class="wztai-progress-fill" id="wztai-add-fill"></span></span>
							<span id="wztai-add-text"></span>
						</span>
					</p>
				</form>
			</div>

			<div class="wztai-section">
				<h2><?php echo esc_html( wztai_t( '资料列表', 'Documents' ) ); ?></h2>
				<table class="widefat striped">
					<thead>
						<tr>
							<th>ID</th>
							<th><?php echo esc_html( wztai_t( '标题', 'Title' ) ); ?></th>
							<th><?php echo esc_html( wztai_t( '类型', 'Type' ) ); ?></th>
							<th><?php echo esc_html( wztai_t( '添加时间', 'Added' ) ); ?></th>
							<th><?php echo esc_html( wztai_t( '操作', 'Actions' ) ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $docs ) ) : ?>
						<tr><td colspan="5"><?php echo esc_html( wztai_t( '暂无手动资料', 'No documents yet' ) ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $docs as $d ) : ?>
							<tr>
								<td><?php echo (int) $d->id; ?></td>
								<td><?php echo esc_html( $d->title ); ?></td>
								<td><?php echo esc_html( 'file' === $d->source_type ? wztai_t( '文件', 'File' ) : wztai_t( '文本', 'Text' ) ); ?></td>
								<td><?php echo esc_html( $d->created_at ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wztai-inline-form">
										<?php wp_nonce_field( 'wztai_doc_action' ); ?>
										<input type="hidden" name="action" value="wztai_doc_action" />
										<input type="hidden" name="id" value="<?php echo (int) $d->id; ?>" />
										<button type="submit" name="op" value="reindex" class="button button-small"><?php echo esc_html( wztai_t( '重索引', 'Reindex' ) ); ?></button>
										<button type="submit" name="op" value="delete" class="button button-small wztai-del-doc"><?php echo esc_html( wztai_t( '删除', 'Delete' ) ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
			<?php self::render_company_footer(); ?>
		</div>
		<?php
	}

	/**
	 * Settings page.
	 *
	 * @return void
	 */
	public static function page_settings() {
		$s = wztai_settings();
		$pub_types = get_post_types( array( 'public' => true ) );
		$updated = isset( $_GET['updated'] ); // phpcs:ignore
		?>
		<div class="wrap wztai-admin">
			<h1><?php echo esc_html( wztai_t( 'WZT AI 客服 · 设置', 'WZT AI Support · Settings' ) ); ?></h1>
			<?php if ( $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( wztai_t( '设置已保存。', 'Settings saved.' ) ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wztai_settings' ); ?>
				<input type="hidden" name="action" value="wztai_save_settings" />

				<div class="wztai-section">
					<h2><?php echo esc_html( wztai_t( 'AI 模型', 'AI model' ) ); ?></h2>
					<p>
						<label><input type="radio" name="ai_mode" value="offline" <?php checked( $s['ai_mode'], 'offline' ); ?> /> <?php echo esc_html( wztai_t( '离线模式（内置检索引擎，无需任何 API，推荐先本地测试）', 'Offline mode (built-in retrieval engine, no API needed — recommended for local testing)' ) ); ?></label><br />
						<label><input type="radio" name="ai_mode" value="api" <?php checked( $s['ai_mode'], 'api' ); ?> /> <?php echo esc_html( wztai_t( 'API 模式（任何 OpenAI 兼容接口：本地网关 / OpenAI / DeepSeek 等）', 'API mode (any OpenAI-compatible endpoint: local gateway / OpenAI / DeepSeek etc.)' ) ); ?></label>
					</p>
					<table class="form-table">
						<tr><th><?php echo esc_html( wztai_t( '接口地址', 'API base URL' ) ); ?></th><td><input type="text" name="api_base_url" value="<?php echo esc_attr( $s['api_base_url'] ); ?>" class="regular-text" placeholder="http://127.0.0.1:8080/v1" /> <p class="description"><?php echo esc_html( wztai_t( 'OpenAI 兼容接口的根地址（含 /v1）', 'Root URL of the OpenAI-compatible API (including /v1)' ) ); ?></p></td></tr>
						<tr><th><?php echo esc_html( wztai_t( 'API 密钥', 'API key' ) ); ?></th><td><input type="password" name="api_key" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( $s['api_key'] ? wztai_t( '已配置（留空则不修改）', 'Configured (leave blank to keep)' ) : '' ); ?>" /> <p class="description"><?php echo esc_html( wztai_t( '仅保存在本站数据库，不会发送到前端', 'Stored only in this site database, never sent to the front end' ) ); ?></p></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '对话模型', 'Chat model' ) ); ?></th><td><input type="text" name="chat_model" value="<?php echo esc_attr( $s['chat_model'] ); ?>" class="regular-text" placeholder="qwen-plus / gpt-4o-mini" /></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '向量模型', 'Embedding model' ) ); ?></th><td><input type="text" name="embed_model" value="<?php echo esc_attr( $s['embed_model'] ); ?>" class="regular-text" placeholder="text-embedding-3-small / bge-m3" /> <p class="description"><?php echo esc_html( wztai_t( '切换模型或模式后请到知识库页「重建索引」', 'After switching model/mode, run "Rebuild" on the Knowledge page' ) ); ?></p></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '离线向量维度', 'Offline vector dims' ) ); ?></th><td><input type="number" name="embed_dim" value="<?php echo (int) $s['embed_dim']; ?>" min="64" max="4096" /> <span class="description"><?php echo esc_html( wztai_t( '仅离线模式使用', 'Offline mode only' ) ); ?></span></td></tr>
					</table>
				</div>

				<div class="wztai-section">
					<h2><?php echo esc_html( wztai_t( '客服窗口', 'Chat widget' ) ); ?></h2>
					<table class="form-table">
						<tr><th><?php echo esc_html( wztai_t( '悬浮窗', 'Floating widget' ) ); ?></th><td><label><input type="checkbox" name="widget_enabled" value="1" <?php checked( $s['widget_enabled'], 1 ); ?> /> <?php echo esc_html( wztai_t( '在前台显示悬浮客服按钮', 'Show floating support button on the front end' ) ); ?></label></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '位置', 'Position' ) ); ?></th><td>
							<label><input type="radio" name="widget_position" value="right" <?php checked( $s['widget_position'], 'right' ); ?> /> <?php echo esc_html( wztai_t( '右下', 'Bottom right' ) ); ?></label>&nbsp;&nbsp;
							<label><input type="radio" name="widget_position" value="left" <?php checked( $s['widget_position'], 'left' ); ?> /> <?php echo esc_html( wztai_t( '左下', 'Bottom left' ) ); ?></label>
						</td></tr>
						<tr><th><?php echo esc_html( wztai_t( '主题色', 'Theme color' ) ); ?></th><td><input type="color" name="widget_color" value="<?php echo esc_attr( $s['widget_color'] ); ?>" /></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '客服名称', 'Bot name' ) ); ?></th><td><input type="text" name="bot_name" value="<?php echo esc_attr( $s['bot_name'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( wztai_t( '留空则用「站点名 + 智能客服」', 'Blank = site name + AI Support' ) ); ?>" /></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '欢迎语', 'Welcome message' ) ); ?></th><td><textarea name="welcome" rows="2" class="large-text"><?php echo esc_textarea( $s['welcome'] ); ?></textarea></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '联系方式', 'Contact info' ) ); ?></th><td><input type="text" name="contact_info" value="<?php echo esc_attr( $s['contact_info'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( wztai_t( '电话 / 邮箱 / 微信，答不上来时展示', 'Phone / email / WeChat, shown when no answer found' ) ); ?>" /></td></tr>
					</table>
					<h3 class="wztai-subhead"><?php echo esc_html( wztai_t( '悬浮按钮图标', 'Floating button icon' ) ); ?></h3>
					<div class="wztai-icon-box">
						<span class="wztai-icon-preview" id="wztai-icon-preview"><?php echo self::fab_icon_preview_html( $s['fab_icon_url'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fab_icon_preview_html() escapes the URL with esc_url(); the fallback SVG is a static literal. ?></span>
						<div class="wztai-icon-controls">
							<p><input type="file" id="wztai-icon-file" accept=".png,.jpg,.jpeg,.webp,.gif,.svg" /></p>
							<p>
								<button type="button" class="button" id="wztai-icon-upload"><?php echo esc_html( wztai_t( '上传图标', 'Upload icon' ) ); ?></button>
								<button type="button" class="button" id="wztai-icon-remove"><?php echo esc_html( wztai_t( '恢复默认图标', 'Restore default' ) ); ?></button>
							</p>
							<p class="description"><?php echo esc_html( wztai_t( '建议 256×256 像素的正方形图片（PNG / JPG / WebP / GIF / SVG，不超过 2MB）。按钮是圆形的，图片四角会被裁切，请把图标主体放在正中间，透明背景效果最佳。不上传则使用默认客服图标。', 'Recommended: a square image of 256×256px or larger (PNG / JPG / WebP / GIF / SVG, max 2MB). The button is round, so the corners are cropped — keep the subject centered; a transparent background works best. Leave empty to use the default chat icon.' ) ); ?></p>
							<p class="description wztai-icon-msg" id="wztai-icon-msg" role="status"></p>
						</div>
					</div>
					<p class="description"><?php echo esc_html( wztai_t( '内嵌用法：在文章/页面中输入 shortcode [wztai_chatbot] 可放置嵌入式对话框。', 'Inline usage: add the [wztai_chatbot] shortcode to any post/page for an embedded chat.' ) ); ?></p>
				</div>

				<div class="wztai-section">
					<h2><?php echo esc_html( wztai_t( '索引范围', 'Indexing scope' ) ); ?></h2>
					<table class="form-table">
						<tr><th><?php echo esc_html( wztai_t( '索引内容', 'Content to index' ) ); ?></th><td>
							<label><input type="checkbox" name="index_posts" value="1" <?php checked( $s['index_posts'], 1 ); ?> /> <?php echo esc_html( wztai_t( '文章/页面', 'Posts/Pages' ) ); ?></label><br />
							<?php foreach ( $pub_types as $pt ) : ?>
								<label style="margin-left:18px;"><input type="checkbox" name="index_post_types[]" value="<?php echo esc_attr( $pt ); ?>" <?php checked( in_array( $pt, (array) $s['index_post_types'], true ) ); ?> /> <?php echo esc_html( $pt ); ?></label><br />
							<?php endforeach; ?>
							<label><input type="checkbox" name="index_products" value="1" <?php checked( $s['index_products'], 1 ); ?> /> <?php echo esc_html( wztai_t( 'WooCommerce 商品（需已安装 WooCommerce）', 'WooCommerce products (requires WooCommerce)' ) ); ?></label>
						</td></tr>
						<tr><th><?php echo esc_html( wztai_t( '分块大小', 'Chunk size' ) ); ?></th><td><input type="number" name="chunk_size" value="<?php echo (int) $s['chunk_size']; ?>" min="200" max="5000" /> <?php echo esc_html( wztai_t( '字符', 'chars' ) ); ?></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '分块重叠', 'Chunk overlap' ) ); ?></th><td><input type="number" name="chunk_overlap" value="<?php echo (int) $s['chunk_overlap']; ?>" min="0" max="1000" /> <?php echo esc_html( wztai_t( '字符', 'chars' ) ); ?></td></tr>
					</table>
				</div>

				<div class="wztai-section">
					<h2><?php echo esc_html( wztai_t( '回答与安全', 'Answers & security' ) ); ?></h2>
					<table class="form-table">
						<tr><th><?php echo esc_html( wztai_t( '返回条数', 'Top K' ) ); ?></th><td><input type="number" name="top_k" value="<?php echo (int) $s['top_k']; ?>" min="1" max="20" /></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '相似度阈值', 'Similarity threshold' ) ); ?></th><td><input type="number" name="similarity_threshold" value="<?php echo esc_attr( $s['similarity_threshold'] ); ?>" min="0" max="1" step="0.05" /> <span class="description"><?php echo esc_html( wztai_t( '低于该分值的资料不作为回答依据', 'Chunks below this score are not used as evidence' ) ); ?></span></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '严格模式', 'Strict grounded mode' ) ); ?></th><td><label><input type="checkbox" name="strict_grounded" value="1" <?php checked( $s['strict_grounded'], 1 ); ?> /> <?php echo esc_html( wztai_t( '资料中没有时明确拒答（防编造，推荐）', 'Refuse when the answer is not in the data (anti-hallucination, recommended)' ) ); ?></label></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '频率限制', 'Rate limit' ) ); ?></th><td><input type="number" name="rate_limit" value="<?php echo (int) $s['rate_limit']; ?>" min="0" max="1000" /> <?php echo esc_html( wztai_t( '条/小时/访客，0 为不限', 'messages/hour/visitor, 0 = unlimited' ) ); ?></td></tr>
					</table>
				</div>

				<div class="wztai-section">
					<h2><?php echo esc_html( wztai_t( '日志与数据', 'Logs & data' ) ); ?></h2>
					<table class="form-table">
						<tr><th><?php echo esc_html( wztai_t( '对话日志', 'Chat logs' ) ); ?></th><td><label><input type="checkbox" name="log_enabled" value="1" <?php checked( $s['log_enabled'], 1 ); ?> /> <?php echo esc_html( wztai_t( '保存访客问答记录（IP 仅存哈希）', 'Store visitor Q&A (IP kept as hash only)' ) ); ?></label></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '日志保留', 'Log retention' ) ); ?></th><td><input type="number" name="log_retention" value="<?php echo (int) $s['log_retention']; ?>" min="0" max="365" /> <?php echo esc_html( wztai_t( '天，0 为永久', 'days, 0 = forever' ) ); ?></td></tr>
						<tr><th><?php echo esc_html( wztai_t( '卸载清理', 'Uninstall purge' ) ); ?></th><td><label><input type="checkbox" name="purge_on_uninstall" value="1" <?php checked( $s['purge_on_uninstall'], 1 ); ?> /> <?php echo esc_html( wztai_t( '卸载插件时删除全部数据表（默认保留）', 'Drop all plugin tables on uninstall (kept by default)' ) ); ?></label></td></tr>
					</table>
				</div>

				<div class="wztai-section">
					<h2><?php echo esc_html( wztai_t( '使用统计（匿名）', 'Usage statistics (anonymous)' ) ); ?></h2>
					<table class="form-table">
						<tr>
							<th><?php echo esc_html( wztai_t( '匿名统计', 'Anonymous stats' ) ); ?></th>
							<td>
								<label><input type="checkbox" name="telemetry_enabled" value="1" <?php checked( $s['telemetry_enabled'], 1 ); ?> /> <?php echo esc_html( wztai_t( '每日发送一次匿名使用统计，帮助开发者改进产品', 'Send one anonymous usage report per day to help the developer improve the plugin' ) ); ?></label>
								<p class="description"><?php echo esc_html( wztai_t( '上报内容仅包含：插件版本、WordPress/PHP 版本、站点语言、是否启用 WooCommerce、知识库资料数、累计对话数，以及由站点地址哈希生成的匿名站点标识（不上传域名本身）。绝不上传访客提问、回答、IP 或任何个人信息。数据发送至开发者服务器 auth.seoceo.cn，仅用于产品统计。取消勾选即完全关闭。', 'The daily report contains only: plugin version, WordPress/PHP version, site language, whether WooCommerce is active, knowledge-base document count, total chat count, and an anonymous site ID hashed from your site URL (the domain itself is never uploaded). Visitor questions, answers, IPs and personal data are never sent. Data goes to the developer server (auth.seoceo.cn) for product statistics only. Uncheck to disable completely.' ) ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<p><button type="submit" class="button button-primary button-large"><?php echo esc_html( wztai_t( '保存设置', 'Save settings' ) ); ?></button></p>
			</form>
			<?php self::render_company_footer(); ?>
		</div>
		<?php
	}

	/**
	 * Chat logs page.
	 *
	 * @return void
	 */
	public static function page_logs() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . wztai_table( 'logs' ) . ' ORDER BY id DESC LIMIT 100' ); // phpcs:ignore
		$msg  = isset( $_GET['msg'] ) ? sanitize_text_field( wp_unslash( $_GET['msg'] ) ) : ''; // phpcs:ignore
		?>
		<div class="wrap wztai-admin">
			<h1><?php echo esc_html( wztai_t( 'WZT AI 客服 · 对话日志', 'WZT AI Support · Chat Logs' ) ); ?></h1>
			<?php if ( $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( wztai_t( '日志已清空。', 'Logs cleared.' ) ); ?></p></div>
			<?php endif; ?>
			<p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wztai-inline-form" onsubmit="return confirm('<?php echo esc_js( wztai_t( '确定清空全部对话日志？', 'Clear all chat logs?' ) ); ?>');">
					<?php wp_nonce_field( 'wztai_clear_logs' ); ?>
					<input type="hidden" name="action" value="wztai_clear_logs" />
					<button type="submit" class="button"><?php echo esc_html( wztai_t( '清空日志', 'Clear logs' ) ); ?></button>
				</form>
			</p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php echo esc_html( wztai_t( '时间', 'Time' ) ); ?></th>
						<th><?php echo esc_html( wztai_t( '问题', 'Question' ) ); ?></th>
						<th><?php echo esc_html( wztai_t( '回答', 'Answer' ) ); ?></th>
						<th><?php echo esc_html( wztai_t( '命中', 'Grounded' ) ); ?></th>
						<th><?php echo esc_html( wztai_t( '耗时', 'Latency' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="5"><?php echo esc_html( wztai_t( '暂无日志', 'No logs yet' ) ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $rows as $r ) : ?>
						<tr>
							<td><?php echo esc_html( $r->created_at ); ?></td>
							<td class="wztai-log-q"><?php echo esc_html( mb_substr( (string) $r->question, 0, 80, 'UTF-8' ) ); ?></td>
							<td class="wztai-log-a"><?php echo esc_html( mb_substr( (string) $r->answer, 0, 120, 'UTF-8' ) ); ?></td>
							<td><?php echo $r->grounded ? '<span class="wztai-badge is-ok">' . esc_html( wztai_t( '命中', 'hit' ) ) . '</span>' : '<span class="wztai-badge is-no">' . esc_html( wztai_t( '未命中', 'miss' ) ) . '</span>'; ?></td>
							<td><?php echo (int) $r->latency_ms; ?> ms</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
				</tbody>
			</table>
			<?php self::render_company_footer(); ?>
		</div>
		<?php
	}

	/**
	 * Company footer bar shown at the bottom of every admin page.
	 *
	 * @return void
	 */
	public static function render_company_footer() {
		?>
		<div class="wztai-company-footer">
			<span class="wztai-cf-brand"><?php echo esc_html( wztai_t( 'WZT AI 客服', 'WZT AI Support' ) ); ?></span>
			<span><?php echo esc_html( wztai_t( '沃之涛科技 出品', 'by Wozhitao Technology' ) ); ?></span>
			<span class="wztai-cf-services"><?php echo esc_html( wztai_t( 'WordPress 建站 · SEO 优化 · 网站维护 · 定制开发', 'WordPress development · SEO · maintenance · customization' ) ); ?></span>
			<a class="wztai-cf-link" href="https://www.seoceo.cn" target="_blank" rel="noopener">www.seoceo.cn</a>
		</div>
		<?php
	}

	/**
	 * Circular preview markup for the floating button icon.
	 *
	 * @param string $url Icon URL, empty for the default icon.
	 * @return string
	 */
	protected static function fab_icon_preview_html( $url ) {
		if ( ! empty( $url ) ) {
			return '<img src="' . esc_url( $url ) . '" alt="" />';
		}
		return '<svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor" aria-hidden="true"><path d="M12 3C6.9 3 2.8 6.6 2.8 11c0 2.2 1 4.2 2.7 5.7-.1 1.2-.6 2.5-1.6 3.5 1.9-.2 3.4-.9 4.4-1.7 1.2.4 2.4.6 3.7.6 5.1 0 9.2-3.6 9.2-8S17.1 3 12 3zm-4 9.2a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4zm4 0a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4zm4 0a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4z"/></svg>';
	}

	/**
	 * Human readable message for redirect msg codes.
	 *
	 * @param string $msg Raw msg.
	 * @return string
	 */
	protected static function msg_text( $msg ) {
		if ( 0 === strpos( $msg, 'upload_error:' ) ) {
			return wztai_t( '上传失败：', 'Upload failed: ' ) . rawurldecode( substr( $msg, 13 ) );
		}
		if ( 0 === strpos( $msg, 'index_error:' ) ) {
			return wztai_t( '资料已添加，但索引失败：', 'Document added but indexing failed: ' ) . rawurldecode( substr( $msg, 12 ) );
		}
		if ( 'empty' === $msg ) {
			return wztai_t( '请粘贴内容或选择文件', 'Please paste content or choose a file' );
		}
		if ( 0 === strpos( $msg, 'added_many:' ) ) {
			$parts = explode( ':', $msg );
			$ok    = isset( $parts[1] ) ? (int) $parts[1] : 0;
			$fail  = isset( $parts[2] ) ? (int) $parts[2] : 0;
			if ( $fail > 0 ) {
				return wztai_t( '批量添加完成：成功 ', 'Batch finished: ' ) . $ok . wztai_t( ' 个，失败 ', ' succeeded, ' ) . $fail . wztai_t( ' 个（失败文件请重新上传）', ' failed (please re-upload the failed files)' );
			}
			return wztai_t( '成功添加并索引 ', 'Added and indexed ' ) . $ok . wztai_t( ' 个文件', ' files' );
		}
		if ( 0 === strpos( $msg, 'added' ) ) {
			return wztai_t( '资料已添加并完成索引', 'Document added and indexed' );
		}
		if ( 0 === strpos( $msg, 'reindex_' ) ) {
			return wztai_t( '已重新索引', 'Re-indexed' );
		}
		if ( 0 === strpos( $msg, 'delete_' ) ) {
			return wztai_t( '已删除', 'Deleted' );
		}
		return $msg;
	}
}