<?php
/**
 * WooCommerce → Settings → bgremove tab.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Settings
 */
class Bgremove_Settings {

	public const OPTION_API_KEY            = 'bgremove_api_key';
	public const OPTION_BASE_URL           = 'bgremove_api_base_url';
	public const OPTION_MODE               = 'bgremove_mode'; // Legacy; ignored by server.
	public const OPTION_OUTPUT             = 'bgremove_output';
	public const OPTION_BACKGROUND         = 'bgremove_background';
	public const OPTION_CUSTOM_HEX         = 'bgremove_custom_hex';
	public const OPTION_BG_IMAGE_ID        = 'bgremove_bg_image_id';
	public const OPTION_BG_STOCK           = 'bgremove_bg_stock';
	public const OPTION_AI_PROMPT          = 'bgremove_ai_prompt';
	public const OPTION_AI_SEED            = 'bgremove_ai_seed';
	public const OPTION_RENDER_PRESET      = 'bgremove_render_preset';
	public const OPTION_CANVAS             = 'bgremove_canvas';
	public const OPTION_FIT                = 'bgremove_fit';
	public const OPTION_MARGIN             = 'bgremove_margin';
	public const OPTION_SIZE_PX            = 'bgremove_size_px';
	public const OPTION_SHADOW             = 'bgremove_shadow';
	public const OPTION_SHADOW_STRENGTH    = 'bgremove_shadow_strength';
	public const OPTION_FORMAT             = 'bgremove_format';
	public const OPTION_QUALITY            = 'bgremove_quality';
	public const OPTION_AUTO_PROCESS       = 'bgremove_auto_process';
	public const OPTION_AUTO_REPLACE       = 'bgremove_auto_replace';
	public const OPTION_QUEUE_PAUSED       = 'bgremove_queue_paused';
	public const OPTION_QUEUE_PAUSE_REASON = 'bgremove_queue_pause_reason';
	public const OPTION_WEBHOOK_SECRET     = 'bgremove_webhook_secret';
	public const OPTION_CALLBACK_HEALTHY   = 'bgremove_callback_healthy';
	public const OPTION_CALLBACK_LAST_ERR  = 'bgremove_callback_last_error';
	public const OPTION_PREV_SETTINGS_HASH = 'bgremove_prev_settings_hash';
	public const OPTION_SHOW_APPLY_NOTICE  = 'bgremove_show_apply_notice';

	public const OPTION_WM_MODE               = 'bgremove_wm_mode';
	public const OPTION_WM_PRESET             = 'bgremove_wm_preset';
	public const OPTION_WM_KIND               = 'bgremove_wm_kind';
	public const OPTION_WM_TEXT               = 'bgremove_wm_text';
	public const OPTION_WM_FONT               = 'bgremove_wm_font';
	public const OPTION_WM_COLOR              = 'bgremove_wm_color';
	public const OPTION_WM_IMAGE_ID           = 'bgremove_wm_image_id';
	public const OPTION_WM_OPACITY            = 'bgremove_wm_opacity';
	public const OPTION_WM_SCALE              = 'bgremove_wm_scale';
	public const OPTION_WM_POSITION           = 'bgremove_wm_position';
	public const OPTION_WM_MARGIN             = 'bgremove_wm_margin';
	public const OPTION_WM_ROTATION           = 'bgremove_wm_rotation';
	public const OPTION_WM_TILE               = 'bgremove_wm_tile';
	public const OPTION_WM_TILE_SPACING       = 'bgremove_wm_tile_spacing';
	public const OPTION_WM_TILE_ANGLE         = 'bgremove_wm_tile_angle';
	public const OPTION_WM_OVERRIDE_PLACEMENT = 'bgremove_wm_override_placement';
	public const OPTION_WM_APPLY_FEATURED     = 'bgremove_wm_apply_featured';
	public const OPTION_WM_APPLY_GALLERY      = 'bgremove_wm_apply_gallery';
	public const OPTION_WM_APPLY_VARIATION    = 'bgremove_wm_apply_variation';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_get_settings_pages', array( __CLASS__, 'add_settings_page' ) );
		add_action( 'wp_ajax_bgremove_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_bgremove_test_callback', array( __CLASS__, 'ajax_test_callback' ) );
		add_action( 'wp_ajax_bgremove_report_problem', array( __CLASS__, 'ajax_report_problem' ) );
		add_action( 'wp_ajax_bgremove_list_stock', array( __CLASS__, 'ajax_list_stock' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		// Provision AJAX is registered in Bgremove_Provision::init().
	}

	/**
	 * Register the settings tab page.
	 *
	 * @param array<int, mixed> $pages Settings pages.
	 * @return array<int, mixed>
	 */
	public static function add_settings_page( array $pages ): array {
		require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-settings-page.php';
		$pages[] = new Bgremove_Settings_Page();
		return $pages;
	}

	/**
	 * Enqueue assets on WooCommerce settings and product screens.
	 *
	 * @param string $hook Hook suffix from admin_enqueue_scripts.
	 */
	public static function enqueue_admin_assets( string $hook ): void {
		$screen_ids = array( 'woocommerce_page_wc-settings', 'product', 'edit-product', 'upload', 'attachment' );
		$screen     = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$load       = ( $screen && in_array( $screen->id, $screen_ids, true ) )
			|| str_contains( $hook, 'woocommerce_page_wc-settings' )
			|| str_contains( $hook, 'edit.php' )
			|| str_contains( $hook, 'post.php' )
			|| str_contains( $hook, 'upload.php' );
		if ( ! $load ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_media();
		wp_enqueue_style(
			'bgremove-admin',
			BGREMOVE_PLUGIN_URL . 'assets/css/admin.css',
			array( 'wp-color-picker' ),
			BGREMOVE_VERSION
		);
		wp_enqueue_script(
			'bgremove-admin',
			BGREMOVE_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-color-picker' ),
			BGREMOVE_VERSION,
			true
		);
		$screen_id  = $screen ? (string) $screen->id : '';
		$product_id = 0;
		if ( 'product' === $screen_id && function_exists( 'get_the_ID' ) ) {
			$product_id = (int) get_the_ID();
		}

		wp_localize_script(
			'bgremove-admin',
			'bgremoveAdmin',
			array(
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'restUrl'         => esc_url_raw( rest_url( Bgremove_Rest::NAMESPACE . '/' ) ),
				'restNonce'       => wp_create_nonce( 'wp_rest' ),
				'nonce'           => wp_create_nonce( 'bgremove_admin' ),
				'maskedApiKey'    => self::get_masked_api_key(),
				'demoUrl'         => BGREMOVE_PLUGIN_URL . 'assets/img/demo-product.png',
				'productId'       => $product_id,
				'pollInterval'    => 2000,
				'kickInterval'    => 4000,
				'showApplyNotice' => 'yes' === (string) get_option( self::OPTION_SHOW_APPLY_NOTICE, 'no' ),
				'staleCount'      => (int) get_option( 'bgremove_stale_count_cache', 0 ),
				'callbackHealthy' => self::is_callback_healthy(),
				'hasApiKey'       => '' !== self::get_api_key(),
				'watermarks'      => self::cached_watermarks_for_admin(),
				'i18n'            => array(
					'testing'         => __( 'Testing…', 'bgready-background-remover' ),
					'ok'              => __( 'Connected. Balance:', 'bgready-background-remover' ),
					'fail'            => __( 'Connection failed:', 'bgready-background-remover' ),
					'testingCallback' => __( 'Sending test callback…', 'bgready-background-remover' ),
					'callbackOk'      => __( 'Callback OK', 'bgready-background-remover' ),
					'callbackFail'    => __( 'Callback failed:', 'bgready-background-remover' ),
					'connecting'      => __( 'Connecting…', 'bgready-background-remover' ),
					'connectFail'     => __( 'Connect failed:', 'bgready-background-remover' ),
					'consentRequired' => __( 'Please confirm you agree to share site details with bgready.', 'bgready-background-remover' ),
					'selectImage'     => __( 'Select background image', 'bgready-background-remover' ),
					'useImage'        => __( 'Use this image', 'bgready-background-remover' ),
					'selectWmImage'   => __( 'Select watermark image', 'bgready-background-remover' ),
					'useWmImage'      => __( 'Use this image', 'bgready-background-remover' ),
					// Matches API PREVIEW_MAX_PIXELS=250000 (~500×500 for square).
					'creditsHint'     => __( 'Preview downloads are free (≤ ~500×500 px for square). Full uses 1 credit per image. Output size applies to Full and the live sample.', 'bgready-background-remover' ),
					'queued'          => __( 'Queued', 'bgready-background-remover' ),
					'processing'      => __( 'Processing', 'bgready-background-remover' ),
					'done'            => __( 'Done', 'bgready-background-remover' ),
					'error'           => __( 'Error', 'bgready-background-remover' ),
					'applyTitle'      => __( 'Settings changed.', 'bgready-background-remover' ),
					'applyAsk'        => __( 'Reprocess already-processed images with the new look?', 'bgready-background-remover' ),
					'reprocessAll'    => __( 'Reprocess catalogue', 'bgready-background-remover' ),
					'bulkProgress'    => __( 'Reprocessing…', 'bgready-background-remover' ),
					'bulkDone'        => __( 'Catalogue reprocess finished.', 'bgready-background-remover' ),
					'bulkDonePartial' => __( 'Catalogue reprocess finished with errors.', 'bgready-background-remover' ),
				),
			)
		);
	}

	/**
	 * Cached watermark presets for admin UI (empty when disconnected).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function cached_watermarks_for_admin(): array {
		if ( '' === self::get_api_key() ) {
			return array();
		}
		$cached = get_transient( 'bgremove_wm_presets' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$client = Bgremove_Api_Client::from_settings();
		$result = $client->list_watermarks();
		if ( ! $result['ok'] || ! is_array( $result['body'] ?? null ) ) {
			return array();
		}
		$list = array();
		foreach ( $result['body'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$list[] = $row;
		}
		set_transient( 'bgremove_wm_presets', $list, 5 * MINUTE_IN_SECONDS );
		return $list;
	}

	/**
	 * Cached render presets for admin UI (empty when disconnected).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function cached_render_presets_for_admin(): array {
		if ( '' === self::get_api_key() ) {
			return array();
		}
		$cached = get_transient( 'bgremove_render_presets' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$client = Bgremove_Api_Client::from_settings();
		$result = $client->list_render_presets();
		if ( ! $result['ok'] || ! is_array( $result['body'] ?? null ) ) {
			return array();
		}
		$list = array();
		foreach ( $result['body'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$list[] = $row;
		}
		set_transient( 'bgremove_render_presets', $list, 5 * MINUTE_IN_SECONDS );
		return $list;
	}

	/**
	 * AJAX: proxy GET /backgrounds/stock for the admin stock picker.
	 */
	public static function ajax_list_stock(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );

		$query = array(
			'page_size' => 48,
			'page'      => 1,
		);
		if ( ! empty( $_POST['category'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$query['category'] = sanitize_title( wp_unslash( (string) $_POST['category'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( ! empty( $_POST['q'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$query['q'] = sanitize_text_field( wp_unslash( (string) $_POST['q'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		$client = Bgremove_Api_Client::from_settings();
		$result = $client->list_stock_backgrounds( $query );
		if ( ! $result['ok'] ) {
			wp_send_json_error(
				array(
					'message' => isset( $result['error'] ) ? (string) $result['error'] : __( 'Failed to load stock backgrounds.', 'bgready-background-remover' ),
					'status'  => $result['status'],
				)
			);
		}
		wp_send_json_success( $result['body'] ?? array() );
	}

	/**
	 * AJAX: POST /feedback with plugin version in tech details.
	 */
	public static function ajax_report_problem(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );

		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['message'] ) ) : '';
		if ( strlen( $message ) < 10 ) {
			wp_send_json_error( array( 'message' => __( 'Please write at least 10 characters.', 'bgready-background-remover' ) ) );
		}

		$api_key = self::get_api_key();
		if ( '' === $api_key ) {
			wp_send_json_error( array( 'message' => __( 'API key is empty. Save a key first.', 'bgready-background-remover' ) ) );
		}

		$client = new Bgremove_Api_Client( $api_key, self::get_base_url() );
		$tech   = array(
			'plugin'         => 'woocommerce',
			'plugin_version' => BGREMOVE_VERSION,
			'site_url'       => home_url( '/' ),
			'wp_version'     => get_bloginfo( 'version' ),
			'wc_version'     => defined( 'WC_VERSION' ) ? WC_VERSION : '',
		);
		$result = $client->post_feedback( $message, 'bug', $tech );
		if ( ! $result['ok'] ) {
			wp_send_json_error(
				array(
					'message' => self::format_connection_error( $result ),
					'status'  => $result['status'],
				)
			);
		}
		wp_send_json_success(
			array(
				'message' => __( 'Thanks — we read every message.', 'bgready-background-remover' ),
				'id'      => isset( $result['body']['id'] ) ? (string) $result['body']['id'] : '',
			)
		);
	}

	/**
	 * AJAX: test API key via GET /account.
	 */
	public static function ajax_test_connection(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );

		$api_key  = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['api_key'] ) ) : '';
		$base_url = isset( $_POST['base_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['base_url'] ) ) : self::get_base_url();

		if ( '' === $api_key || self::is_masked_placeholder( $api_key ) ) {
			$api_key = self::get_api_key();
		}
		if ( '' === $api_key ) {
			wp_send_json_error( array( 'message' => __( 'API key is empty.', 'bgready-background-remover' ) ) );
		}

		$client = new Bgremove_Api_Client( $api_key, '' !== $base_url ? $base_url : Bgremove_Api_Client::DEFAULT_BASE_URL );
		$result = $client->get_account();

		if ( ! $result['ok'] ) {
			wp_send_json_error(
				array(
					'message' => self::format_connection_error( $result ),
					'status'  => $result['status'],
				)
			);
		}

		$body = $result['body'] ?? array();

		// Register this shop's signed callback and store the webhook secret (rotated on connect).
		$webhook_ready = true;
		$webhook_note  = '';
		$webhook       = self::register_webhook_for_client( $client );
		if ( is_wp_error( $webhook ) ) {
			if ( '' !== self::get_webhook_secret() ) {
				// Older API without PUT /webhook, or transient failure — keep existing secret.
				$webhook_ready = true;
				$webhook_note  = $webhook->get_error_message();
			} else {
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error */
							__( 'Connected, but webhook registration failed: %s', 'bgready-background-remover' ),
							$webhook->get_error_message()
						),
						'email'   => isset( $body['email'] ) ? (string) $body['email'] : '',
						'balance' => isset( $body['balance'] ) ? (int) $body['balance'] : 0,
					)
				);
			}
		}

		wp_send_json_success(
			array(
				'email'         => isset( $body['email'] ) ? (string) $body['email'] : '',
				'balance'       => isset( $body['balance'] ) ? (int) $body['balance'] : 0,
				'webhook_ready' => $webhook_ready,
				'webhook_note'  => $webhook_note,
				'callback_url'  => Bgremove_Rest::callback_url(),
			)
		);
	}

	/**
	 * Register REST callback URL with the API and persist the signing secret.
	 *
	 * @param Bgremove_Api_Client $client Client.
	 * @param bool                $rotate Force rotate signing secret.
	 * @return true|\WP_Error
	 */
	public static function register_webhook_for_client( Bgremove_Api_Client $client, bool $rotate = true ) {
		$url    = Bgremove_Rest::callback_url();
		$result = $client->put_webhook( $url, $rotate );
		if ( ! $result['ok'] ) {
			return new WP_Error(
				'bgremove_webhook',
				self::format_connection_error( $result )
			);
		}
		$secret = isset( $result['body']['secret'] ) ? (string) $result['body']['secret'] : '';
		if ( '' !== $secret ) {
			self::save_webhook_secret( $secret );
		} elseif ( '' === self::get_webhook_secret() ) {
			return new WP_Error( 'bgremove_webhook', __( 'API did not return a webhook secret.', 'bgready-background-remover' ) );
		}
		return true;
	}

	/**
	 * Ensure the callback URL is registered and a signing secret is stored.
	 *
	 * @param Bgremove_Api_Client|null $client Optional client.
	 * @return true|\WP_Error
	 */
	public static function ensure_webhook_ready( ?Bgremove_Api_Client $client = null ) {
		$client = $client ?? Bgremove_Api_Client::from_settings();
		$rotate = '' === self::get_webhook_secret();
		return self::register_webhook_for_client( $client, $rotate );
	}

	/**
	 * AJAX: ask the API to POST a signed ping to this site's callback URL.
	 */
	public static function ajax_test_callback(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );

		if ( '' === self::get_api_key() ) {
			wp_send_json_error( array( 'message' => __( 'API key is empty.', 'bgready-background-remover' ) ) );
		}

		$client = Bgremove_Api_Client::from_settings();
		$reg    = self::ensure_webhook_ready( $client );
		if ( is_wp_error( $reg ) ) {
			self::mark_callback_unhealthy( $reg->get_error_message() );
			wp_send_json_error( array( 'message' => $reg->get_error_message() ) );
		}

		$url    = Bgremove_Rest::callback_url();
		$result = $client->test_webhook( $url );
		if ( ! $result['ok'] ) {
			$msg  = self::format_connection_error( $result );
			$body = $result['body'] ?? array();
			if ( is_array( $body ) && ! empty( $body['error'] ) ) {
				$msg = (string) $body['error'];
			} elseif ( is_array( $body ) && isset( $body['errors'][0]['title'] ) ) {
				$msg = (string) $body['errors'][0]['title'];
			}
			self::mark_callback_unhealthy( $msg );
			wp_send_json_error(
				array(
					'message'      => $msg,
					'status'       => $result['status'],
					'callback_url' => $url,
				)
			);
		}

		$body = $result['body'] ?? array();
		if ( empty( $body['ok'] ) ) {
			$msg = isset( $body['error'] ) && '' !== (string) $body['error']
				? (string) $body['error']
				: sprintf(
					/* translators: 1: delivery status 2: HTTP code */
					__( 'Delivery %1$s (HTTP %2$s)', 'bgready-background-remover' ),
					(string) ( $body['status'] ?? 'failed' ),
					(string) ( $body['status_code'] ?? '?' )
				);
			self::mark_callback_unhealthy( $msg );
			wp_send_json_error(
				array(
					'message'      => $msg,
					'status_code'  => $body['status_code'] ?? null,
					'delivery'     => $body['status'] ?? null,
					'callback_url' => $url,
				)
			);
		}

		self::mark_callback_healthy();
		wp_send_json_success(
			array(
				'message'      => __( 'Callback OK — signed ping delivered.', 'bgready-background-remover' ),
				'callback_url' => $url,
				'event_id'     => isset( $body['event_id'] ) ? (string) $body['event_id'] : '',
				'status_code'  => $body['status_code'] ?? 200,
			)
		);
	}

	/**
	 * Whether the last callback test succeeded (default true when never tested).
	 */
	public static function is_callback_healthy(): bool {
		$val = get_option( self::OPTION_CALLBACK_HEALTHY, '' );
		if ( '' === $val ) {
			return true;
		}
		return 'yes' === (string) $val;
	}

	/**
	 * Mark last callback test as OK.
	 */
	public static function mark_callback_healthy(): void {
		update_option( self::OPTION_CALLBACK_HEALTHY, 'yes', false );
		delete_option( self::OPTION_CALLBACK_LAST_ERR );
	}

	/**
	 * Mark last callback test as failed and store the reason.
	 *
	 * @param string $error Error message.
	 */
	public static function mark_callback_unhealthy( string $error ): void {
		update_option( self::OPTION_CALLBACK_HEALTHY, 'no', false );
		update_option( self::OPTION_CALLBACK_LAST_ERR, $error, false );
	}

	/**
	 * Last callback failure message (empty if healthy / never failed).
	 */
	public static function callback_last_error(): string {
		return (string) get_option( self::OPTION_CALLBACK_LAST_ERR, '' );
	}

	/**
	 * Persist webhook signing secret (autoload=no).
	 *
	 * @param string $secret Secret.
	 */
	public static function save_webhook_secret( string $secret ): void {
		$secret = trim( $secret );
		if ( '' === $secret ) {
			return;
		}
		$existing = get_option( self::OPTION_WEBHOOK_SECRET, false );
		if ( false === $existing ) {
			add_option( self::OPTION_WEBHOOK_SECRET, $secret, '', 'no' );
		} else {
			update_option( self::OPTION_WEBHOOK_SECRET, $secret, false );
		}
	}

	/**
	 * Stored webhook secret.
	 */
	public static function get_webhook_secret(): string {
		return (string) get_option( self::OPTION_WEBHOOK_SECRET, '' );
	}

	/**
	 * Human-readable message for a failed connection/account check.
	 *
	 * @param array{ok?:bool,status?:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>} $result Client result.
	 */
	public static function format_connection_error( array $result ): string {
		$status = (int) ( $result['status'] ?? 0 );

		if ( 401 === $status ) {
			return __( 'Invalid or revoked API key', 'bgready-background-remover' );
		}
		if ( 402 === $status ) {
			$balance = self::extract_balance_from_result( $result );
			return sprintf(
				/* translators: %d: remaining credit balance */
				__( 'Not enough credits (balance %d)', 'bgready-background-remover' ),
				$balance
			);
		}
		if ( 429 === $status ) {
			$seconds = Bgremove_Api_Client::retry_after_seconds( $result['headers'] ?? array(), 5 );
			return sprintf(
				/* translators: %d: seconds until retry is allowed */
				__( 'Rate limited, retry in %d s', 'bgready-background-remover' ),
				$seconds
			);
		}

		$reason = isset( $result['error'] ) && '' !== (string) $result['error']
			? (string) $result['error']
			: ( $status > 0 ? (string) $status : 'unknown' );

		return sprintf(
			/* translators: %s: network or HTTP failure reason */
			__( 'Could not reach bgready: %s', 'bgready-background-remover' ),
			$reason
		);
	}

	/**
	 * Best-effort balance from a failed API result (402 body/title).
	 *
	 * @param array{body?:array<string,mixed>} $result Client result.
	 */
	private static function extract_balance_from_result( array $result ): int {
		$body = $result['body'] ?? array();
		if ( isset( $body['balance'] ) && is_numeric( $body['balance'] ) ) {
			return (int) $body['balance'];
		}
		$title = '';
		if ( isset( $body['errors'][0]['title'] ) && is_string( $body['errors'][0]['title'] ) ) {
			$title = $body['errors'][0]['title'];
		}
		if ( preg_match( '/balance[=:\s]+(-?\d+)/i', $title, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	/**
	 * Persist API key with autoload=no.
	 *
	 * @param string $key Raw key (empty keeps existing; masked keeps existing).
	 */
	public static function save_api_key( string $key ): void {
		$key = trim( $key );
		if ( '' === $key || self::is_masked_placeholder( $key ) ) {
			return;
		}
		$existing = get_option( self::OPTION_API_KEY, false );
		if ( false === $existing ) {
			add_option( self::OPTION_API_KEY, $key, '', 'no' );
		} else {
			update_option( self::OPTION_API_KEY, $key, false );
		}
	}

	/**
	 * Remove the stored API key.
	 */
	public static function clear_api_key(): void {
		delete_option( self::OPTION_API_KEY );
	}

	/**
	 * Whether a form value is a masked placeholder (not a new key).
	 *
	 * @param string $value Form value.
	 */
	public static function is_masked_placeholder( string $value ): bool {
		if ( '' === $value ) {
			return false;
		}
		if ( '********' === $value ) {
			return true;
		}
		if ( (bool) preg_match( '/^[\•\*]+/', $value ) ) {
			return true;
		}
		$masked = self::get_masked_api_key();
		return '' !== $masked && $value === $masked;
	}

	/**
	 * Stored API key (empty if unset).
	 */
	public static function get_api_key(): string {
		return (string) get_option( self::OPTION_API_KEY, '' );
	}

	/**
	 * Masked display for settings UI.
	 */
	public static function get_masked_api_key(): string {
		$key = self::get_api_key();
		if ( '' === $key ) {
			return '';
		}
		$len = strlen( $key );
		if ( $len <= 8 ) {
			return str_repeat( '•', $len );
		}
		return substr( $key, 0, 4 ) . str_repeat( '•', max( 4, $len - 8 ) ) . substr( $key, -4 );
	}

	/**
	 * Configured API base URL.
	 */
	public static function get_base_url(): string {
		$url = (string) get_option( self::OPTION_BASE_URL, Bgremove_Api_Client::DEFAULT_BASE_URL );
		return '' !== $url ? untrailingslashit( $url ) : Bgremove_Api_Client::DEFAULT_BASE_URL;
	}

	/**
	 * Removal mode (legacy; server ignores modes).
	 */
	public static function get_mode(): string {
		return 'auto';
	}

	/**
	 * Mark that settings hash changed so the apply-to-catalogue notice can show.
	 *
	 * @param string $old_hash Previous hash.
	 * @param int    $stale    Stale image count.
	 */
	public static function flag_settings_changed( string $old_hash, int $stale ): void {
		update_option( self::OPTION_PREV_SETTINGS_HASH, $old_hash, false );
		update_option( 'bgremove_stale_count_cache', max( 0, $stale ), false );
		update_option( self::OPTION_SHOW_APPLY_NOTICE, $stale > 0 ? 'yes' : 'no', false );
	}

	/**
	 * Clear the apply-to-catalogue notice flag.
	 */
	public static function clear_apply_notice(): void {
		update_option( self::OPTION_SHOW_APPLY_NOTICE, 'no', false );
	}

	/**
	 * Output size (preview|full).
	 */
	public static function get_output(): string {
		return (string) Bgremove_Render_Options::global_options()['output'];
	}

	/**
	 * Background choice: transparent|white|color|image (legacy custom → color).
	 */
	public static function get_background(): string {
		return (string) Bgremove_Render_Options::global_options()['background'];
	}

	/**
	 * Custom background hex (without #).
	 */
	public static function get_custom_hex(): string {
		return (string) Bgremove_Render_Options::global_options()['bg_color'];
	}

	/**
	 * Resolve format + bg_color for legacy callers.
	 *
	 * @return array{format:string,bg_color:?string}
	 */
	public static function result_params(): array {
		$opts   = Bgremove_Render_Options::global_options();
		$params = Bgremove_Render_Options::to_api_params( $opts );
		return array(
			'format'   => (string) $params['format'],
			'bg_color' => isset( $params['bg_color'] ) ? (string) $params['bg_color'] : null,
		);
	}

	/**
	 * Whether to replace product images automatically after processing.
	 */
	public static function auto_replace(): bool {
		return 'yes' === (string) get_option( self::OPTION_AUTO_REPLACE, 'no' );
	}

	/**
	 * Hash of processing settings for idempotency (global).
	 *
	 * @param int $product_id Optional product for override-aware hash.
	 */
	public static function settings_hash( int $product_id = 0 ): string {
		return Bgremove_Render_Options::settings_hash( $product_id );
	}

	/**
	 * Whether the Action Scheduler queue is paused (e.g. after 402).
	 */
	public static function is_queue_paused(): bool {
		return 'yes' === (string) get_option( self::OPTION_QUEUE_PAUSED, 'no' );
	}

	/**
	 * Pause the processing queue.
	 *
	 * @param string $reason Reason code.
	 */
	public static function pause_queue( string $reason = 'insufficient_credits' ): void {
		update_option( self::OPTION_QUEUE_PAUSED, 'yes', false );
		update_option( self::OPTION_QUEUE_PAUSE_REASON, $reason, false );
	}

	/**
	 * Clear the pause flag so queued jobs can run again.
	 */
	public static function resume_queue(): void {
		update_option( self::OPTION_QUEUE_PAUSED, 'no', false );
		delete_option( self::OPTION_QUEUE_PAUSE_REASON );
	}

	/**
	 * Current pause reason code.
	 */
	public static function pause_reason(): string {
		return (string) get_option( self::OPTION_QUEUE_PAUSE_REASON, '' );
	}
}
