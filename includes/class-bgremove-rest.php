<?php
/**
 * REST routes: signed job callback + product status.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Rest
 */
class Bgremove_Rest {

	public const NAMESPACE = 'bgremove/v1';

	/** Match server SIGNATURE_TOLERANCE_SECONDS (±5 minutes). */
	public const SIGNATURE_TOLERANCE = 300;

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Callback URL for this shop (public).
	 *
	 * Uses get_rest_url() so plain permalinks yield ``?rest_route=/bgremove/v1/callback``
	 * (``/wp-json/...`` does not work when permalinks are plain).
	 */
	public static function callback_url(): string {
		$path = self::NAMESPACE . '/callback';
		if ( function_exists( 'get_rest_url' ) ) {
			return get_rest_url( null, $path );
		}
		return rest_url( $path );
	}

	/**
	 * Register routes.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/callback',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_callback' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_status' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_products' );
				},
				'args'                => array(
					'product_id' => array(
						'required' => true,
						'type'     => 'integer',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bulk-status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_bulk_status' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_woocommerce' );
				},
			)
		);
	}

	/**
	 * Verify Bgremove-Signature header (HMAC-SHA256 over ``t.`` + raw body bytes).
	 *
	 * @param string   $secret   Webhook secret.
	 * @param string   $raw_body Raw request body.
	 * @param string   $header   Header value (``t=<unix>,v1=<hex>``).
	 * @param int|null $now      Optional unix time for tolerance checks (tests).
	 */
	public static function verify_signature( string $secret, string $raw_body, string $header, ?int $now = null ): bool {
		if ( '' === $secret || '' === $header ) {
			return false;
		}
		$parts = array();
		foreach ( explode( ',', $header ) as $piece ) {
			if ( ! str_contains( $piece, '=' ) ) {
				continue;
			}
			[ $k, $v ]   = array_map( 'trim', explode( '=', $piece, 2 ) );
			$parts[ $k ] = $v;
		}
		if ( empty( $parts['t'] ) || empty( $parts['v1'] ) || ! ctype_digit( (string) $parts['t'] ) ) {
			return false;
		}
		$t     = (int) $parts['t'];
		$now_t = null === $now ? time() : $now;
		if ( abs( $now_t - $t ) > self::SIGNATURE_TOLERANCE ) {
			return false;
		}
		$signed   = $parts['t'] . '.' . $raw_body;
		$expected = hash_hmac( 'sha256', $signed, $secret );
		return hash_equals( $expected, (string) $parts['v1'] );
	}

	/**
	 * Build a signature header (tests / replay).
	 *
	 * @param string $secret    Secret.
	 * @param string $raw_body  Body.
	 * @param int    $timestamp Unix time.
	 */
	public static function sign_payload( string $secret, string $raw_body, int $timestamp = 0 ): string {
		$t = $timestamp > 0 ? $timestamp : time();
		$v = hash_hmac( 'sha256', $t . '.' . $raw_body, $secret );
		return 't=' . $t . ',v1=' . $v;
	}

	/**
	 * POST /callback — signed job webhook.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_callback( $request ) {
		$raw    = $request->get_body();
		$header = (string) $request->get_header( 'bgremove-signature' );
		if ( '' === $header ) {
			$header = (string) $request->get_header( 'Bgremove-Signature' );
		}
		$secret = Bgremove_Settings::get_webhook_secret();
		if ( ! self::verify_signature( $secret, $raw, $header ) ) {
			return new WP_Error( 'bgremove_bad_signature', 'Invalid signature', array( 'status' => 401 ) );
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'bgremove_bad_json', 'Invalid JSON', array( 'status' => 400 ) );
		}

		$type = isset( $data['type'] ) ? (string) $data['type'] : '';
		if ( 'webhook.test' === $type ) {
			return rest_ensure_response(
				array(
					'ok'   => true,
					'pong' => true,
				)
			);
		}

		$job_id = '';
		if ( isset( $data['data']['id'] ) ) {
			$job_id = (string) $data['data']['id'];
		}
		$status = isset( $data['data']['status'] ) ? (string) $data['data']['status'] : '';

		if ( '' === $job_id ) {
			return new WP_Error( 'bgremove_missing_job', 'Missing job id', array( 'status' => 400 ) );
		}

		$attachment_id = self::find_attachment_by_job( $job_id );
		if ( $attachment_id <= 0 ) {
			// Idempotent OK — unknown / already cleaned.
			return rest_ensure_response(
				array(
					'ok'      => true,
					'ignored' => true,
				)
			);
		}

		$current = (string) get_post_meta( $attachment_id, Bgremove_Attachments::META_STATUS, true );
		if ( Bgremove_Attachments::STATUS_DONE === $current ) {
			self::forget_job_attachment( $job_id );
			return rest_ensure_response(
				array(
					'ok'           => true,
					'already_done' => true,
				)
			);
		}

		$product_id = (int) get_post_meta( $attachment_id, Bgremove_Attachments::META_PRODUCT_ID, true );

		if ( 'job.failed' === $type || 'failed' === $status ) {
			$err = isset( $data['data']['error'] ) ? (string) $data['data']['error'] : 'job_failed';
			Bgremove_Attachments::mark_failed( $attachment_id, $err );
			self::forget_job_attachment( $job_id );
			return rest_ensure_response(
				array(
					'ok'     => true,
					'failed' => true,
				)
			);
		}

		if ( 'job.succeeded' === $type || 'succeeded' === $status ) {
			$client = Bgremove_Api_Client::from_settings();
			Bgremove_Job_Processor::download_and_save( $client, $attachment_id, $product_id, $job_id );
			self::forget_job_attachment( $job_id );
			return rest_ensure_response(
				array(
					'ok'    => true,
					'saved' => true,
				)
			);
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'ignored' => true,
			)
		);
	}

	/**
	 * Non-autoloaded option key for job-id → attachment-id (durable; not a transient).
	 *
	 * @param string $job_id Job UUID.
	 */
	public static function job_map_option_key( string $job_id ): string {
		return 'bgremove_job_' . md5( $job_id );
	}

	/**
	 * @deprecated 1.6.5 Use job_map_option_key().
	 *
	 * @param string $job_id Job UUID.
	 */
	public static function job_map_transient_key( string $job_id ): string {
		return self::job_map_option_key( $job_id );
	}

	/**
	 * Remember which attachment owns a job id (written when the job is created).
	 *
	 * Stored as a non-autoloaded option so Redis/Memcached transient eviction cannot drop it.
	 *
	 * @param string $job_id        Job UUID.
	 * @param int    $attachment_id Attachment ID.
	 */
	public static function remember_job_attachment( string $job_id, int $attachment_id ): void {
		if ( '' === $job_id || $attachment_id <= 0 ) {
			return;
		}
		$key = self::job_map_option_key( $job_id );
		if ( false === get_option( $key, false ) ) {
			add_option( $key, $attachment_id, '', 'no' );
		} else {
			update_option( $key, $attachment_id, false );
		}
	}

	/**
	 * Drop the durable job→attachment map entry (after result applied or job failed).
	 *
	 * @param string $job_id Job UUID.
	 */
	public static function forget_job_attachment( string $job_id ): void {
		if ( '' === $job_id ) {
			return;
		}
		delete_option( self::job_map_option_key( $job_id ) );
	}

	/**
	 * Find attachment by job UUID via the durable option map, with meta fallback.
	 *
	 * @param string $job_id Job id.
	 */
	public static function find_attachment_by_job( string $job_id ): int {
		if ( '' === $job_id ) {
			return 0;
		}
		$mapped = get_option( self::job_map_option_key( $job_id ), false );
		if ( false !== $mapped && (int) $mapped > 0 ) {
			return (int) $mapped;
		}

		// Bounded meta lookup when the map is missing (pre-1.6.5 jobs or evicted options).
		$q = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- fallback for jobs created before 1.6.5 / evicted map; runs only on webhook miss.
				'meta_query'             => array(
					array(
						'key'   => Bgremove_Attachments::META_JOB_ID,
						'value' => $job_id,
					),
				),
			)
		);
		if ( empty( $q->posts ) ) {
			return 0;
		}
		$attachment_id = (int) $q->posts[0];
		if ( $attachment_id > 0 ) {
			self::remember_job_attachment( $job_id, $attachment_id );
		}
		return $attachment_id;
	}

	/**
	 * GET /status?product_id= — tiny meta box poll payload.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function handle_status( $request ) {
		$product_id = absint( $request->get_param( 'product_id' ) );
		if ( $product_id <= 0 || ! current_user_can( 'edit_product', $product_id ) ) {
			return new WP_Error( 'bgremove_forbidden', 'Forbidden', array( 'status' => 403 ) );
		}
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return new WP_Error( 'bgremove_not_found', 'Not found', array( 'status' => 404 ) );
		}

		$items = array();
		foreach ( Bgremove_Product_Metabox::collect_slots_public( $product ) as $slot ) {
			$id = (int) $slot['id'];
			if ( Bgremove_Attachments::is_result( $id ) ) {
				$orig = (int) get_post_meta( $id, Bgremove_Attachments::META_ORIGINAL_ID, true );
				$id   = $orig > 0 ? $orig : $id;
			}
			$result_id  = (int) get_post_meta( $id, Bgremove_Attachments::META_RESULT_ID, true );
			$status     = (string) get_post_meta( $id, Bgremove_Attachments::META_STATUS, true );
			$error      = (string) get_post_meta( $id, Bgremove_Attachments::META_ERROR, true );
			$before_url = wp_get_attachment_image_url( $id, array( 64, 64 ) );
			$after_url  = $result_id > 0 ? wp_get_attachment_image_url( $result_id, array( 64, 64 ) ) : false;
			$items[]    = array(
				'attachment_id' => $id,
				'status'        => $status,
				'label'         => Bgremove_Attachments::status_label( $status ),
				'error'         => $error,
				'result_id'     => $result_id,
				'before_url'    => false !== $before_url ? (string) $before_url : '',
				'after_url'     => false !== $after_url ? (string) $after_url : '',
			);
		}

		return rest_ensure_response(
			array(
				'product_id' => $product_id,
				'items'      => $items,
			)
		);
	}

	/**
	 * GET /bulk-status — catalogue reprocess progress.
	 *
	 * @param \WP_REST_Request $request Request (unused; route has no args).
	 * @return \WP_REST_Response
	 */
	public static function handle_bulk_status( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST callback signature.
		unset( $request );
		return rest_ensure_response( Bgremove_Bulk_Reprocess::status() );
	}
}
