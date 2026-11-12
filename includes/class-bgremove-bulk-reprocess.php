<?php
/**
 * Apply new global settings to already-processed catalogue images.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Bulk_Reprocess
 */
class Bgremove_Bulk_Reprocess {

	public const OPTION_STATE = 'bgremove_bulk_reprocess_state';
	public const BATCH_SIZE   = 5;

	/**
	 * Register AJAX hooks.
	 */
	public static function init(): void {
		add_action( 'wp_ajax_bgremove_bulk_start', array( __CLASS__, 'ajax_start' ) );
		add_action( 'wp_ajax_bgremove_bulk_tick', array( __CLASS__, 'ajax_tick' ) );
		add_action( 'wp_ajax_bgremove_bulk_status', array( __CLASS__, 'ajax_status' ) );
		add_action( 'wp_ajax_bgremove_count_stale', array( __CLASS__, 'ajax_count_stale' ) );
	}

	/**
	 * Count already-processed originals whose settings hash differs from current global.
	 *
	 * @param string|null $hash Optional hash (default: current global).
	 */
	public static function count_stale( ?string $hash = null ): int {
		$hash = null === $hash ? Bgremove_Render_Options::settings_hash( 0 ) : $hash;
		// Bounded attachment scan (fields=ids, posts_per_page=1) — meta_query required to find stale hashes.
		$q = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded stale-count; no unindexed alternative.
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => Bgremove_Attachments::META_STATUS,
						'value' => Bgremove_Attachments::STATUS_DONE,
					),
					array(
						'key'     => Bgremove_Attachments::META_RESULT_ID,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => Bgremove_Attachments::META_IS_RESULT,
						'compare' => 'NOT EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => Bgremove_Attachments::META_SETTINGS_HASH,
							'value'   => $hash,
							'compare' => '!=',
						),
						array(
							'key'     => Bgremove_Attachments::META_SETTINGS_HASH,
							'compare' => 'NOT EXISTS',
						),
					),
				),
			)
		);
		return (int) $q->found_posts;
	}

	/**
	 * Collect stale attachment IDs (paginated).
	 *
	 * @param int $offset Offset.
	 * @param int $limit  Limit.
	 * @return list<int>
	 */
	public static function collect_stale_ids( int $offset = 0, int $limit = 100 ): array {
		$hash = Bgremove_Render_Options::settings_hash( 0 );
		// Paged fields=ids + no_found_rows — meta_query needed to select stale originals only.
		$q = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => $limit,
				'offset'                 => $offset,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- paged stale collect; no unindexed alternative.
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => Bgremove_Attachments::META_STATUS,
						'value' => Bgremove_Attachments::STATUS_DONE,
					),
					array(
						'key'     => Bgremove_Attachments::META_RESULT_ID,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
					array(
						'key'     => Bgremove_Attachments::META_IS_RESULT,
						'compare' => 'NOT EXISTS',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => Bgremove_Attachments::META_SETTINGS_HASH,
							'value'   => $hash,
							'compare' => '!=',
						),
						array(
							'key'     => Bgremove_Attachments::META_SETTINGS_HASH,
							'compare' => 'NOT EXISTS',
						),
					),
				),
			)
		);
		return array_map( 'intval', $q->posts );
	}

	/**
	 * Start a catalogue reprocess run.
	 *
	 * @param list<int>|null $ids Optional explicit IDs; null = all stale.
	 * @return array{ok:bool,total:int,message?:string}
	 */
	public static function start( ?array $ids = null ): array {
		if ( null === $ids ) {
			$ids    = array();
			$offset = 0;
			do {
				$batch       = self::collect_stale_ids( $offset, 200 );
				$batch_count = count( $batch );
				$ids         = array_merge( $ids, $batch );
				$offset     += 200;
			} while ( 200 === $batch_count );
		}
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( empty( $ids ) ) {
			return array(
				'ok'      => true,
				'total'   => 0,
				'message' => __( 'No images need reprocessing.', 'bgready-background-remover' ),
			);
		}

		$state = array(
			'ids'              => $ids,
			'total'            => count( $ids ),
			'queued'           => 0,
			'enqueue_failed'   => 0,
			'cursor'           => 0,
			'enqueue_finished' => false,
			'started'          => time(),
			'target'           => Bgremove_Render_Options::settings_hash( 0 ),
		);
		update_option( self::OPTION_STATE, $state, false );
		return array(
			'ok'    => true,
			'total' => $state['total'],
		);
	}

	/**
	 * Process one batch of the catalogue run (enqueue with force).
	 *
	 * Progress is counted by completed results (see status()), not by queueing.
	 *
	 * @return array<string, mixed>
	 */
	public static function tick(): array {
		$state = get_option( self::OPTION_STATE, array() );
		if ( ! is_array( $state ) || empty( $state['ids'] ) ) {
			return self::status();
		}
		if ( ! empty( $state['enqueue_finished'] ) ) {
			Bgremove_Job_Processor::run_pending( 10 );
			return self::status();
		}

		$ids    = $state['ids'];
		$cursor = (int) ( $state['cursor'] ?? 0 );
		$slice  = array_slice( $ids, $cursor, self::BATCH_SIZE );

		foreach ( $slice as $attachment_id ) {
			$attachment_id = (int) $attachment_id;
			$product_id    = (int) get_post_meta( $attachment_id, Bgremove_Attachments::META_PRODUCT_ID, true );
			// Clear old hash so force path never short-circuits on stale cache.
			delete_post_meta( $attachment_id, Bgremove_Attachments::META_SETTINGS_HASH );
			$slot = array(
				'type'         => (string) get_post_meta( $attachment_id, Bgremove_Attachments::META_SLOT_TYPE, true ),
				'index'        => (int) get_post_meta( $attachment_id, Bgremove_Attachments::META_SLOT_INDEX, true ),
				'variation_id' => (int) get_post_meta( $attachment_id, Bgremove_Attachments::META_VARIATION_ID, true ),
			);
			if ( '' === $slot['type'] ) {
				$slot['type'] = 'featured';
			}
			$ok = Bgremove_Job_Processor::enqueue( $attachment_id, $product_id, true, $slot );
			if ( $ok ) {
				++$state['queued'];
			} else {
				++$state['enqueue_failed'];
				Bgremove_Attachments::mark_failed( $attachment_id, __( 'Could not queue for reprocess.', 'bgready-background-remover' ) );
			}
		}

		$state['cursor'] = $cursor + count( $slice );
		if ( $state['cursor'] >= (int) $state['total'] ) {
			$state['enqueue_finished'] = true;
		}
		update_option( self::OPTION_STATE, $state, false );

		// Kick the Action Scheduler so enqueued work starts without waiting for traffic.
		Bgremove_Job_Processor::run_pending( 10 );

		return self::status();
	}

	/**
	 * Whether an attachment status counts as a finished bulk item.
	 *
	 * @param string $status Status meta.
	 */
	public static function is_terminal_status( string $status ): bool {
		return in_array(
			$status,
			array(
				Bgremove_Attachments::STATUS_DONE,
				Bgremove_Attachments::STATUS_FAILED,
				Bgremove_Attachments::STATUS_SKIPPED,
			),
			true
		);
	}

	/**
	 * Current progress snapshot — ``done`` counts completed results (or failures), not queued items.
	 *
	 * @return array<string, mixed>
	 */
	public static function status(): array {
		$state = get_option( self::OPTION_STATE, array() );
		if ( ! is_array( $state ) || empty( $state['total'] ) ) {
			return array(
				'active'           => false,
				'total'            => 0,
				'done'             => 0,
				'queued'           => 0,
				'failed'           => 0,
				'percent'          => 0,
				'finished'         => true,
				'enqueue_finished' => true,
				'message'          => '',
				'failures'         => array(),
			);
		}

		$ids              = isset( $state['ids'] ) && is_array( $state['ids'] ) ? $state['ids'] : array();
		$total            = max( 1, (int) $state['total'] );
		$cursor           = (int) ( $state['cursor'] ?? 0 );
		$enqueue_finished = ! empty( $state['enqueue_finished'] );
		$done_ok          = 0;
		$failed           = 0;
		$failures         = array();

		foreach ( $ids as $index => $attachment_id ) {
			// Ignore not-yet-enqueued items that still carry the previous run's "done" status.
			if ( ! $enqueue_finished && (int) $index >= $cursor ) {
				continue;
			}
			$attachment_id = (int) $attachment_id;
			$status        = (string) get_post_meta( $attachment_id, Bgremove_Attachments::META_STATUS, true );
			if ( Bgremove_Attachments::STATUS_DONE === $status || Bgremove_Attachments::STATUS_SKIPPED === $status ) {
				++$done_ok;
			} elseif ( Bgremove_Attachments::STATUS_FAILED === $status ) {
				++$failed;
				if ( count( $failures ) < 10 ) {
					$err        = (string) get_post_meta( $attachment_id, Bgremove_Attachments::META_ERROR, true );
					$failures[] = array(
						'attachment_id' => $attachment_id,
						'error'         => '' !== $err ? $err : 'failed',
					);
				}
			}
		}

		$done     = $done_ok + $failed;
		$finished = $enqueue_finished && $done >= (int) $state['total'];
		$message  = '';
		if ( $finished ) {
			$message = $failed > 0
				? sprintf(
					/* translators: 1: succeeded count 2: total 3: failed count */
					__( 'Finished: %1$d / %2$d done (%3$d failed).', 'bgready-background-remover' ),
					$done_ok,
					(int) $state['total'],
					$failed
				)
				: sprintf(
					/* translators: 1: done count 2: total */
					__( 'Finished: %1$d / %2$d done.', 'bgready-background-remover' ),
					$done,
					(int) $state['total']
				);
		} else {
			$message = sprintf(
				/* translators: 1: done count 2: total */
				__( '%1$d / %2$d done', 'bgready-background-remover' ),
				$done,
				(int) $state['total']
			);
		}

		return array(
			'active'           => ! $finished,
			'total'            => (int) $state['total'],
			'done'             => $done,
			'succeeded'        => $done_ok,
			'queued'           => (int) ( $state['queued'] ?? 0 ),
			'failed'           => $failed,
			'percent'          => (int) min( 100, round( 100 * $done / $total ) ),
			'finished'         => $finished,
			'enqueue_finished' => $enqueue_finished,
			'message'          => $message,
			'failures'         => $failures,
		);
	}

	/**
	 * AJAX: start.
	 */
	public static function ajax_start(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		$result = self::start();
		wp_send_json_success( $result );
	}

	/**
	 * AJAX: tick one batch.
	 */
	public static function ajax_tick(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		wp_send_json_success( self::tick() );
	}

	/**
	 * AJAX: status.
	 */
	public static function ajax_status(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		wp_send_json_success( self::status() );
	}

	/**
	 * AJAX: count stale for notice.
	 */
	public static function ajax_count_stale(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		wp_send_json_success( array( 'count' => self::count_stale() ) );
	}
}
