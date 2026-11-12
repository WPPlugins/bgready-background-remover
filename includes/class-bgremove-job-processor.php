<?php
/**
 * Action Scheduler worker: submit jobs with webhook callbacks; poll only as fallback.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Job_Processor
 */
class Bgremove_Job_Processor {

	public const HOOK_PROCESS = 'bgremove_process_attachment';
	public const HOOK_POLL    = 'bgremove_poll_job';

	/** First poll delay when callbacks are healthy (seconds). */
	public const POLL_FALLBACK_DELAY = 60;

	/** Subsequent poll interval when callbacks are healthy (seconds). */
	public const POLL_INTERVAL = 60;

	/**
	 * Poll delays when the last callback test failed: attempt 1 → 5 s, 2 → 10 s, then 20 s.
	 *
	 * @var list<int>
	 */
	public const POLL_UNHEALTHY_DELAYS = array( 5, 10, 20 );

	/**
	 * Register Action Scheduler hooks.
	 */
	public static function init(): void {
		add_action( self::HOOK_PROCESS, array( __CLASS__, 'process_attachment' ), 10, 3 );
		add_action( self::HOOK_POLL, array( __CLASS__, 'poll_job' ), 10, 4 );
		add_action( 'wp_ajax_bgremove_run_queue', array( __CLASS__, 'ajax_run_queue' ) );
	}

	/**
	 * Queue an attachment for background removal (never runs inline).
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param int                  $product_id    Optional product.
	 * @param bool                 $force         Force reprocess.
	 * @param array<string, mixed> $slot          Slot context (type/index/variation_id).
	 * @return bool True if scheduled or already done/skipped.
	 */
	public static function enqueue( int $attachment_id, int $product_id = 0, bool $force = false, array $slot = array() ): bool {
		if ( $attachment_id <= 0 || ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}
		if ( Bgremove_Attachments::is_result( $attachment_id ) ) {
			return false;
		}
		if ( ! empty( $slot ) ) {
			Bgremove_Attachments::store_slot( $attachment_id, $slot );
		}
		if ( Bgremove_Attachments::should_skip( $attachment_id, $force, $product_id ) ) {
			Bgremove_Attachments::mark_skipped( $attachment_id );
			Bgremove_Logger::info(
				'Skipped (idempotent)',
				array( 'attachment_id' => $attachment_id )
			);
			return true;
		}

		if ( ! $force && Bgremove_Attachments::is_in_flight( $attachment_id ) ) {
			Bgremove_Logger::info(
				'Skipped (already in flight)',
				array( 'attachment_id' => $attachment_id )
			);
			return true;
		}

		Bgremove_Attachments::mark_queued( $attachment_id, $product_id );

		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action(
			self::HOOK_PROCESS,
			array( $attachment_id, $product_id, $force ),
			'bgready-background-remover'
		) ) {
			return true;
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action(
				self::HOOK_PROCESS,
				array( $attachment_id, $product_id, $force ),
				'bgready-background-remover'
			);
		} else {
			wp_schedule_single_event( time(), self::HOOK_PROCESS, array( $attachment_id, $product_id, $force ) );
		}

		Bgremove_Logger::info(
			'Queued attachment',
			array(
				'attachment_id' => $attachment_id,
				'product_id'    => $product_id,
			)
		);
		return true;
	}

	/**
	 * Action Scheduler callback: create job (with webhook) then schedule fallback poll.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param int  $product_id    Product ID.
	 * @param bool $force         Force.
	 */
	public static function process_attachment( int $attachment_id, int $product_id = 0, bool $force = false ): void {
		if ( Bgremove_Settings::is_queue_paused() ) {
			Bgremove_Logger::warning( 'Queue paused; rescheduling', array( 'attachment_id' => $attachment_id ) );
			self::reschedule_process( $attachment_id, $product_id, $force, 60 );
			return;
		}

		if ( Bgremove_Attachments::is_result( $attachment_id ) ) {
			return;
		}

		if ( Bgremove_Attachments::should_skip( $attachment_id, $force, $product_id ) ) {
			Bgremove_Attachments::mark_skipped( $attachment_id );
			return;
		}

		Bgremove_Attachments::mark_processing( $attachment_id );

		$bytes = Bgremove_Attachments::read_bytes( $attachment_id );
		if ( is_wp_error( $bytes ) ) {
			Bgremove_Attachments::mark_failed( $attachment_id, $bytes->get_error_message() );
			return;
		}

		$client = Bgremove_Api_Client::from_settings();
		$ready  = Bgremove_Settings::ensure_webhook_ready( $client );
		if ( is_wp_error( $ready ) ) {
			Bgremove_Logger::warning(
				'Webhook registration failed before create_job; continuing with poll fallback',
				array(
					'attachment_id' => $attachment_id,
					'error'         => $ready->get_error_message(),
				)
			);
			Bgremove_Settings::mark_callback_unhealthy( $ready->get_error_message() );
		}
		$webhook_url = Bgremove_Rest::callback_url();
		$result      = $client->create_job(
			Bgremove_Attachments::filename( $attachment_id ),
			$bytes,
			$webhook_url
		);

		if ( 401 === (int) $result['status'] ) {
			Bgremove_Attachments::mark_failed( $attachment_id, __( 'Invalid or revoked API key', 'bgready-background-remover' ) );
			Bgremove_Logger::error( 'Invalid API key on create_job', array( 'attachment_id' => $attachment_id ) );
			return;
		}

		if ( 429 === (int) $result['status'] ) {
			$wait = Bgremove_Api_Client::retry_after_seconds( $result['headers'] ?? array(), 10 );
			Bgremove_Logger::warning( '429 on create_job; retrying', array( 'wait' => $wait ) );
			self::reschedule_process( $attachment_id, $product_id, $force, $wait );
			return;
		}

		if ( 402 === (int) $result['status'] ) {
			self::handle_402( $attachment_id );
			self::reschedule_process( $attachment_id, $product_id, $force, 120 );
			return;
		}

		if ( ! $result['ok'] || empty( $result['body']['id'] ) ) {
			$err = self::format_http_error( $result );
			Bgremove_Attachments::mark_failed( $attachment_id, $err );
			Bgremove_Logger::error(
				'create_job failed',
				array(
					'attachment_id' => $attachment_id,
					'status'        => $result['status'],
					'error'         => $err,
				)
			);
			return;
		}

		$job_id = (string) $result['body']['id'];
		update_post_meta( $attachment_id, Bgremove_Attachments::META_JOB_ID, $job_id );
		update_post_meta( $attachment_id, Bgremove_Attachments::META_STATUS_AT, time() );
		if ( class_exists( 'Bgremove_Rest', false ) ) {
			Bgremove_Rest::remember_job_attachment( $job_id, $attachment_id );
		}

		// Fallback poll: 60 s when callbacks are healthy; 5/10/20 s when unhealthy.
		self::schedule_poll( $attachment_id, $product_id, $job_id, 1, self::poll_delay_for_attempt( 1 ) );
	}

	/**
	 * Poll job status; download when succeeded. Used when webhook is late/missing.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param int    $product_id    Product ID.
	 * @param string $job_id        Job UUID.
	 * @param int    $attempt       Attempt number.
	 */
	public static function poll_job( int $attachment_id, int $product_id, string $job_id, int $attempt = 1 ): void {
		$status = (string) get_post_meta( $attachment_id, Bgremove_Attachments::META_STATUS, true );
		if ( Bgremove_Attachments::STATUS_DONE === $status ) {
			if ( class_exists( 'Bgremove_Rest', false ) ) {
				Bgremove_Rest::forget_job_attachment( $job_id );
			}
			return;
		}

		if ( Bgremove_Settings::is_queue_paused() ) {
			self::schedule_poll( $attachment_id, $product_id, $job_id, $attempt, 60 );
			return;
		}

		$client = Bgremove_Api_Client::from_settings();
		$result = $client->get_job( $job_id );

		if ( 429 === (int) $result['status'] ) {
			$wait = Bgremove_Api_Client::retry_after_seconds( $result['headers'] ?? array(), 10 );
			self::schedule_poll( $attachment_id, $product_id, $job_id, $attempt, $wait );
			return;
		}

		if ( ! $result['ok'] ) {
			Bgremove_Attachments::mark_failed( $attachment_id, self::format_http_error( $result ) );
			return;
		}

		$job_status = (string) ( $result['body']['status'] ?? '' );
		if ( in_array( $job_status, array( 'pending', 'removing', 'filling' ), true ) ) {
			self::schedule_poll(
				$attachment_id,
				$product_id,
				$job_id,
				$attempt + 1,
				self::poll_delay_for_attempt( $attempt + 1 )
			);
			return;
		}

		if ( 'failed' === $job_status ) {
			$err = (string) ( $result['body']['error'] ?? 'job_failed' );
			Bgremove_Attachments::mark_failed( $attachment_id, $err );
			return;
		}

		if ( 'succeeded' !== $job_status ) {
			self::schedule_poll(
				$attachment_id,
				$product_id,
				$job_id,
				$attempt + 1,
				self::poll_delay_for_attempt( $attempt + 1 )
			);
			return;
		}

		self::download_and_save( $client, $attachment_id, $product_id, $job_id );
	}

	/**
	 * Download result (with render options) and create attachment.
	 *
	 * @param Bgremove_Api_Client $client        Client.
	 * @param int                 $attachment_id Original.
	 * @param int                 $product_id    Product.
	 * @param string              $job_id        Job id.
	 */
	public static function download_and_save( Bgremove_Api_Client $client, int $attachment_id, int $product_id, string $job_id ): void {
		$status = (string) get_post_meta( $attachment_id, Bgremove_Attachments::META_STATUS, true );
		if ( Bgremove_Attachments::STATUS_DONE === $status ) {
			if ( class_exists( 'Bgremove_Rest', false ) ) {
				Bgremove_Rest::forget_job_attachment( $job_id );
			}
			return;
		}

		$opts   = Bgremove_Render_Options::for_product( $product_id );
		$params = Bgremove_Render_Options::to_api_params( $opts );

		$slot = (string) get_post_meta( $attachment_id, Bgremove_Attachments::META_SLOT_TYPE, true );
		if ( '' === $slot ) {
			$slot = 'featured';
		}
		if ( ! Bgremove_Render_Options::watermark_applies_to_slot( $opts, $slot ) ) {
			// Strip watermark params for this slot (scope checkboxes).
			foreach ( array_keys( $params ) as $key ) {
				if ( str_starts_with( (string) $key, 'watermark' ) ) {
					unset( $params[ $key ] );
				}
			}
			$params['watermark'] = 'none';
		}

		$need_bg = 'image' === ( $params['bg'] ?? '' );
		$need_wm = Bgremove_Render_Options::needs_watermark_image_file( $opts )
			&& Bgremove_Render_Options::watermark_applies_to_slot( $opts, $slot );

		$bg_filename = null;
		$bg_bytes    = null;
		$wm_filename = null;
		$wm_bytes    = null;
		$wm_warning  = '';

		if ( $need_bg ) {
			$bg_id = (int) ( $opts['bg_image_id'] ?? 0 );
			$bytes = $bg_id > 0 ? Bgremove_Attachments::read_bytes( $bg_id ) : new WP_Error( 'no_bg', 'missing' );
			if ( is_wp_error( $bytes ) ) {
				Bgremove_Attachments::mark_failed( $attachment_id, __( 'Background image is missing.', 'bgready-background-remover' ) );
				return;
			}
			$bg_filename = Bgremove_Attachments::filename( $bg_id );
			$bg_bytes    = $bytes;
		}

		if ( $need_wm ) {
			/*
			 * Image watermark strategy: send inline watermark_* params with
			 * watermark_image_file (multipart). Bytes are cached by attachment
			 * id + file mtime in a transient so we re-read only when the Media
			 * Library file changes — more robust for shops that never sync
			 * presets to the bgremove account.
			 */
			$wm_id = (int) ( $opts['wm_image_id'] ?? 0 );
			$bytes = self::cached_watermark_image_bytes( $wm_id );
			if ( is_wp_error( $bytes ) ) {
				// Soft-skip: never fail the BG removal job for watermark config.
				Bgremove_Logger::warning(
					'Watermark image missing; continuing without watermark',
					array( 'attachment_id' => $attachment_id )
				);
				$need_wm     = false;
				$wm_warning  = __( 'Watermark skipped: watermark image missing', 'bgready-background-remover' );
				$params      = self::strip_watermark_params( $params );
				$wm_filename = null;
				$wm_bytes    = null;
			} else {
				$wm_filename = Bgremove_Attachments::filename( $wm_id );
				$wm_bytes    = $bytes;
			}
		}

		if ( $need_bg || $need_wm ) {
			$result = $client->render_job(
				$job_id,
				$params,
				$bg_filename,
				$bg_bytes,
				$wm_filename,
				$wm_bytes
			);
		} else {
			$result = $client->get_result( $job_id, $params );
		}

		// Missing/invalid watermark preset → retry once without watermark (task 070).
		$skip_msg = self::watermark_config_skip_message( $result );
		if ( null !== $skip_msg ) {
			Bgremove_Logger::warning(
				'Watermark config invalid; retrying without watermark',
				array(
					'attachment_id' => $attachment_id,
					'error'         => self::format_http_error( $result ),
				)
			);
			$wm_warning  = $skip_msg;
			$params      = self::strip_watermark_params( $params );
			$need_wm     = false;
			$wm_filename = null;
			$wm_bytes    = null;
			if ( $need_bg ) {
				$result = $client->render_job(
					$job_id,
					$params,
					$bg_filename,
					$bg_bytes,
					null,
					null
				);
			} else {
				$result = $client->get_result( $job_id, $params );
			}
		}

		if ( 402 === (int) $result['status'] ) {
			self::handle_402( $attachment_id );
			self::schedule_poll( $attachment_id, $product_id, $job_id, 1, 120 );
			return;
		}

		if ( 429 === (int) $result['status'] ) {
			$wait = Bgremove_Api_Client::retry_after_seconds( $result['headers'] ?? array(), 10 );
			self::schedule_poll( $attachment_id, $product_id, $job_id, 1, $wait );
			return;
		}

		if ( ! $result['ok'] || ! is_string( $result['body'] ?? null ) ) {
			Bgremove_Attachments::mark_failed( $attachment_id, self::format_http_error( $result ) );
			return;
		}

		$format = (string) ( $params['format'] ?? 'png' );
		$new_id = Bgremove_Attachments::save_result(
			$attachment_id,
			$result['body'],
			$format,
			$job_id,
			$product_id
		);

		if ( is_wp_error( $new_id ) ) {
			Bgremove_Attachments::mark_failed( $attachment_id, $new_id->get_error_message() );
			return;
		}

		if ( '' !== $wm_warning ) {
			update_post_meta( $attachment_id, Bgremove_Attachments::META_ERROR, $wm_warning );
		}

		if ( $product_id <= 0 ) {
			$product_id = (int) get_post_meta( $attachment_id, Bgremove_Attachments::META_PRODUCT_ID, true );
		}
		Bgremove_Attachments::maybe_replace_product_image( $product_id, $attachment_id, (int) $new_id );
		if ( class_exists( 'Bgremove_Rest', false ) ) {
			Bgremove_Rest::forget_job_attachment( $job_id );
		}

		Bgremove_Logger::info(
			'Result saved',
			array(
				'attachment_id' => $attachment_id,
				'result_id'     => (int) $new_id,
				'job_id'        => $job_id,
			)
		);
	}

	/**
	 * Run pending Action Scheduler actions for this plugin (admin AJAX kick).
	 *
	 * @param int $max Max actions to run.
	 * @return int Processed count.
	 */
	public static function run_pending( int $max = 20 ): int {
		$processed = 0;
		if ( class_exists( 'ActionScheduler_QueueRunner' ) ) {
			$runner = ActionScheduler_QueueRunner::instance();
			if ( method_exists( $runner, 'run' ) ) {
				// Context string is informational; AS still processes due actions.
				$processed = (int) $runner->run( 'bgremove-admin' );
			}
		}
		// Also fire any due WP-Cron hooks if AS is unavailable.
		if ( 0 === $processed && function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
		unset( $max );
		return $processed;
	}

	/**
	 * AJAX: kick the queue while admin is on settings / meta box.
	 */
	public static function ajax_run_queue(): void {
		if ( ! current_user_can( 'edit_products' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		$count = self::run_pending( 25 );
		wp_send_json_success( array( 'processed' => $count ) );
	}

	/**
	 * Strip watermark_* params and force watermark=none.
	 *
	 * @param array<string, mixed> $params Render params.
	 * @return array<string, mixed>
	 */
	public static function strip_watermark_params( array $params ): array {
		foreach ( array_keys( $params ) as $key ) {
			if ( str_starts_with( (string) $key, 'watermark' ) ) {
				unset( $params[ $key ] );
			}
		}
		$params['watermark'] = 'none';
		return $params;
	}

	/**
	 * If the API rejected the request for watermark config, return a skip warning; else null.
	 *
	 * @param array{ok?:bool,status?:int,body?:mixed,json?:mixed,error?:string} $result Client result.
	 */
	public static function watermark_config_skip_message( array $result ): ?string {
		if ( ! empty( $result['ok'] ) || 400 !== (int) ( $result['status'] ?? 0 ) ) {
			return null;
		}
		$body = array();
		if ( isset( $result['json'] ) && is_array( $result['json'] ) ) {
			$body = $result['json'];
		} elseif ( isset( $result['body'] ) && is_array( $result['body'] ) ) {
			$body = $result['body'];
		}
		$title  = '';
		$detail = '';
		if ( isset( $body['errors'][0] ) && is_array( $body['errors'][0] ) ) {
			$title  = (string) ( $body['errors'][0]['title'] ?? '' );
			$detail = (string) ( $body['errors'][0]['detail'] ?? '' );
		}
		$hay = strtolower( $title . ' ' . $detail . ' ' . (string) ( $result['error'] ?? '' ) );
		if ( str_contains( $hay, 'no default watermark' ) ) {
			return __( 'Watermark skipped: no default preset on your bgready account', 'bgready-background-remover' );
		}
		if ( str_contains( $hay, 'watermark' ) ) {
			return __( 'Watermark skipped: invalid watermark settings', 'bgready-background-remover' );
		}
		return null;
	}

	/**
	 * Map HTTP status to a user-facing error string.
	 *
	 * @param array{ok?:bool,status?:int,body?:mixed,error?:string,headers?:array<string,string>} $result Client result.
	 */
	public static function format_http_error( array $result ): string {
		$status = (int) ( $result['status'] ?? 0 );
		if ( 401 === $status ) {
			return __( 'Invalid or revoked API key', 'bgready-background-remover' );
		}
		if ( 402 === $status ) {
			return __( 'Not enough credits', 'bgready-background-remover' );
		}
		if ( 429 === $status ) {
			$seconds = Bgremove_Api_Client::retry_after_seconds( $result['headers'] ?? array(), 5 );
			return sprintf(
				/* translators: %d: seconds */
				__( 'Rate limited, retry in %d s', 'bgready-background-remover' ),
				$seconds
			);
		}
		if ( isset( $result['error'] ) && '' !== (string) $result['error'] ) {
			return (string) $result['error'];
		}
		return $status > 0 ? 'http_' . $status : 'request_failed';
	}

	/**
	 * Pure state helper used by unit tests: map HTTP outcomes to next action.
	 *
	 * @param int                  $status  HTTP status.
	 * @param array<string,string> $headers Headers.
	 * @param string               $job_status Job status body field.
	 * @return array{action:string,delay?:int}
	 */
	public static function next_action_from_response( int $status, array $headers = array(), string $job_status = '' ): array {
		if ( 402 === $status ) {
			return array( 'action' => 'pause' );
		}
		if ( 429 === $status ) {
			return array(
				'action' => 'retry',
				'delay'  => Bgremove_Api_Client::retry_after_seconds( $headers, 10 ),
			);
		}
		if ( 401 === $status ) {
			return array( 'action' => 'fail_invalid_key' );
		}
		if ( $status >= 200 && $status < 300 ) {
			if ( in_array( $job_status, array( 'pending', 'removing', 'filling' ), true ) ) {
				return array(
					'action' => 'poll',
					'delay'  => self::POLL_INTERVAL,
				);
			}
			if ( 'succeeded' === $job_status ) {
				return array( 'action' => 'download' );
			}
			if ( 'failed' === $job_status ) {
				return array( 'action' => 'fail' );
			}
			return array( 'action' => 'ok' );
		}
		return array( 'action' => 'fail' );
	}

	/**
	 * Poll delay for attempt number (1-indexed).
	 *
	 * Healthy callbacks: 60 s then 60 s. Unhealthy (last test failed): 5, 10, then 20 s.
	 *
	 * @param int $attempt Attempt.
	 */
	public static function poll_delay_for_attempt( int $attempt ): int {
		if ( ! Bgremove_Settings::is_callback_healthy() ) {
			$idx = max( 0, $attempt - 1 );
			$n   = count( self::POLL_UNHEALTHY_DELAYS );
			if ( $idx >= $n ) {
				return self::POLL_UNHEALTHY_DELAYS[ $n - 1 ];
			}
			return self::POLL_UNHEALTHY_DELAYS[ $idx ];
		}
		if ( $attempt <= 1 ) {
			return self::POLL_FALLBACK_DELAY;
		}
		return self::POLL_INTERVAL;
	}

	/**
	 * Backoff delay for poll attempt number.
	 *
	 * @param int $attempt Attempt.
	 */
	public static function backoff_seconds( int $attempt ): int {
		return self::poll_delay_for_attempt( $attempt );
	}

	/**
	 * Read watermark image bytes, cached by attachment id + mtime.
	 *
	 * @param int $attachment_id Media Library attachment.
	 * @return string|\WP_Error
	 */
	public static function cached_watermark_image_bytes( int $attachment_id ) {
		if ( $attachment_id <= 0 ) {
			return new WP_Error( 'no_wm', 'missing' );
		}
		$path  = get_attached_file( $attachment_id );
		$mtime = ( is_string( $path ) && is_file( $path ) ) ? (int) filemtime( $path ) : 0;
		$key   = 'bgremove_wm_img_' . $attachment_id . '_' . $mtime;
		$hit   = get_transient( $key );
		if ( is_string( $hit ) && '' !== $hit ) {
			return $hit;
		}
		$bytes = Bgremove_Attachments::read_bytes( $attachment_id );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}
		$ttl = defined( 'WEEK_IN_SECONDS' ) ? (int) WEEK_IN_SECONDS : 604800;
		set_transient( $key, $bytes, $ttl );
		return $bytes;
	}

	/**
	 * Pause queue and raise admin notice on insufficient credits.
	 *
	 * @param int $attachment_id Attachment.
	 */
	private static function handle_402( int $attachment_id ): void {
		Bgremove_Settings::pause_queue( 'insufficient_credits' );
		update_option( 'bgremove_admin_notice_402', 'yes', false );
		Bgremove_Admin_Notices::bump_402_notice_token();
		Bgremove_Logger::warning(
			'402 insufficient credits — queue paused',
			array( 'attachment_id' => $attachment_id )
		);
	}

	/**
	 * Reschedule process_attachment after delay.
	 *
	 * @param int  $attachment_id Attachment.
	 * @param int  $product_id    Product.
	 * @param bool $force         Force.
	 * @param int  $delay         Seconds.
	 */
	private static function reschedule_process( int $attachment_id, int $product_id, bool $force, int $delay ): void {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action(
				time() + $delay,
				self::HOOK_PROCESS,
				array( $attachment_id, $product_id, $force ),
				'bgready-background-remover'
			);
		} else {
			wp_schedule_single_event( time() + $delay, self::HOOK_PROCESS, array( $attachment_id, $product_id, $force ) );
		}
	}

	/**
	 * Schedule a poll_job callback.
	 *
	 * @param int    $attachment_id Attachment.
	 * @param int    $product_id    Product.
	 * @param string $job_id        Job.
	 * @param int    $attempt       Attempt.
	 * @param int    $delay         Delay override.
	 */
	private static function schedule_poll( int $attachment_id, int $product_id, string $job_id, int $attempt, int $delay = 0 ): void {
		if ( $delay <= 0 ) {
			$delay = self::backoff_seconds( $attempt );
		}
		$args = array( $attachment_id, $product_id, $job_id, $attempt );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + $delay, self::HOOK_POLL, $args, 'bgready-background-remover' );
		} else {
			wp_schedule_single_event( time() + $delay, self::HOOK_POLL, $args );
		}
	}
}
