<?php
/**
 * Attachment meta helpers and Media Library result creation.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Attachments
 */
class Bgremove_Attachments {

	public const META_RESULT_ID     = '_bgremove_result_id';
	public const META_ORIGINAL_ID   = '_bgremove_original_id';
	public const META_IS_RESULT     = '_bgremove_is_result';
	public const META_JOB_ID        = '_bgremove_job_id';
	public const META_SETTINGS_HASH = '_bgremove_settings_hash';
	public const META_STATUS        = '_bgremove_status';
	public const META_STATUS_AT     = '_bgremove_status_at';
	public const META_ERROR         = '_bgremove_error';
	public const META_PRODUCT_ID    = '_bgremove_product_id';
	public const META_SLOT_TYPE     = '_bgremove_slot_type';
	public const META_SLOT_INDEX    = '_bgremove_slot_index';
	public const META_VARIATION_ID  = '_bgremove_variation_id';

	public const STATUS_QUEUED     = 'queued';
	public const STATUS_PROCESSING = 'processing';
	public const STATUS_DONE       = 'done';
	public const STATUS_FAILED     = 'failed';
	public const STATUS_SKIPPED    = 'skipped';

	/** Seconds after which queued/processing is considered stale and may be re-enqueued. */
	public const IN_FLIGHT_STALE_SECONDS = 15 * MINUTE_IN_SECONDS;

	/**
	 * Whether this attachment is a plugin result (never re-process).
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function is_result( int $attachment_id ): bool {
		if ( $attachment_id <= 0 ) {
			return false;
		}
		if ( 'yes' === (string) get_post_meta( $attachment_id, self::META_IS_RESULT, true ) ) {
			return true;
		}
		return (int) get_post_meta( $attachment_id, self::META_ORIGINAL_ID, true ) > 0;
	}

	/**
	 * Whether this attachment was already processed with the current settings.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $force         Force reprocess.
	 * @param int  $product_id    Product context for override-aware hash.
	 */
	public static function should_skip( int $attachment_id, bool $force = false, int $product_id = 0 ): bool {
		if ( $force ) {
			return false;
		}
		if ( self::is_result( $attachment_id ) ) {
			return true;
		}
		if ( $product_id <= 0 ) {
			$product_id = (int) get_post_meta( $attachment_id, self::META_PRODUCT_ID, true );
		}
		$hash   = (string) get_post_meta( $attachment_id, self::META_SETTINGS_HASH, true );
		$result = (int) get_post_meta( $attachment_id, self::META_RESULT_ID, true );
		$status = (string) get_post_meta( $attachment_id, self::META_STATUS, true );
		if ( 0 < $result && Bgremove_Settings::settings_hash( $product_id ) === $hash && self::STATUS_DONE === $status ) {
			return true;
		}
		return false;
	}

	/**
	 * Store slot context for later auto-replace / restore.
	 *
	 * @param int                  $attachment_id Attachment.
	 * @param array<string, mixed> $slot          Slot.
	 */
	public static function store_slot( int $attachment_id, array $slot ): void {
		$type = (string) ( $slot['type'] ?? '' );
		if ( '' !== $type ) {
			update_post_meta( $attachment_id, self::META_SLOT_TYPE, $type );
		}
		if ( isset( $slot['index'] ) ) {
			update_post_meta( $attachment_id, self::META_SLOT_INDEX, (int) $slot['index'] );
		}
		if ( isset( $slot['variation_id'] ) ) {
			update_post_meta( $attachment_id, self::META_VARIATION_ID, (int) $slot['variation_id'] );
		}
	}

	/**
	 * Whether the attachment is queued/processing with a fresh status timestamp.
	 *
	 * Missing or stale timestamps (older than {@see IN_FLIGHT_STALE_SECONDS}) are not in-flight.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function is_in_flight( int $attachment_id ): bool {
		if ( $attachment_id <= 0 ) {
			return false;
		}
		$status = (string) get_post_meta( $attachment_id, self::META_STATUS, true );
		if ( ! in_array( $status, array( self::STATUS_QUEUED, self::STATUS_PROCESSING ), true ) ) {
			return false;
		}
		$at = (int) get_post_meta( $attachment_id, self::META_STATUS_AT, true );
		if ( $at <= 0 ) {
			return false;
		}
		return ( time() - $at ) < self::IN_FLIGHT_STALE_SECONDS;
	}

	/**
	 * Mark attachment as queued.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @param int $product_id    Optional product context.
	 */
	public static function mark_queued( int $attachment_id, int $product_id = 0 ): void {
		update_post_meta( $attachment_id, self::META_STATUS, self::STATUS_QUEUED );
		update_post_meta( $attachment_id, self::META_STATUS_AT, time() );
		delete_post_meta( $attachment_id, self::META_ERROR );
		if ( $product_id > 0 ) {
			update_post_meta( $attachment_id, self::META_PRODUCT_ID, $product_id );
		}
	}

	/**
	 * Mark attachment as processing (refreshes in-flight timestamp).
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function mark_processing( int $attachment_id ): void {
		update_post_meta( $attachment_id, self::META_STATUS, self::STATUS_PROCESSING );
		update_post_meta( $attachment_id, self::META_STATUS_AT, time() );
	}

	/**
	 * Mark attachment as failed.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $message       Error.
	 */
	public static function mark_failed( int $attachment_id, string $message ): void {
		$job_id = (string) get_post_meta( $attachment_id, self::META_JOB_ID, true );
		update_post_meta( $attachment_id, self::META_STATUS, self::STATUS_FAILED );
		delete_post_meta( $attachment_id, self::META_STATUS_AT );
		update_post_meta( $attachment_id, self::META_ERROR, $message );
		if ( '' !== $job_id && class_exists( 'Bgremove_Rest', false ) ) {
			Bgremove_Rest::forget_job_attachment( $job_id );
		}
	}

	/**
	 * Mark attachment as skipped (idempotent).
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function mark_skipped( int $attachment_id ): void {
		update_post_meta( $attachment_id, self::META_STATUS, self::STATUS_SKIPPED );
		delete_post_meta( $attachment_id, self::META_STATUS_AT );
	}

	/**
	 * Create a Media Library attachment from result bytes.
	 *
	 * @param int    $original_id Original attachment.
	 * @param string $bytes       Image bytes.
	 * @param string $format      png|jpg|webp.
	 * @param string $job_id      bgremove job id.
	 * @param int    $product_id  Product context for settings hash.
	 * @return int|\WP_Error New attachment ID.
	 */
	public static function save_result( int $original_id, string $bytes, string $format, string $job_id, int $product_id = 0 ) {
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$original = get_post( $original_id );
		if ( ! $original || 'attachment' !== $original->post_type ) {
			return new WP_Error( 'invalid_attachment', __( 'Original attachment not found.', 'bgready-background-remover' ) );
		}

		$ext  = 'jpg' === $format ? 'jpg' : ( 'webp' === $format ? 'webp' : 'png' );
		$base = pathinfo( (string) get_attached_file( $original_id ), PATHINFO_FILENAME );
		if ( '' === $base ) {
			$base = 'image-' . $original_id;
		}
		$filename = sanitize_file_name( $base . '-nobg.' . $ext );

		$tmp = wp_tempnam( $filename );
		if ( ! $tmp ) {
			return new WP_Error( 'temp_file', __( 'Could not create a temporary file.', 'bgready-background-remover' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $tmp, $bytes );

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp,
		);

		if ( $product_id <= 0 ) {
			$product_id = (int) get_post_meta( $original_id, self::META_PRODUCT_ID, true );
		}
		// Prefer the original's parent; fall back to product so Media Library shows "Uploaded to".
		$parent = ! empty( $original->post_parent ) ? (int) $original->post_parent : 0;
		if ( $parent <= 0 && $product_id > 0 ) {
			$parent = $product_id;
		}
		$new_id = media_handle_sideload( $file_array, $parent );
		if ( is_wp_error( $new_id ) ) {
			wp_delete_file( $tmp );
			return $new_id;
		}

		$hash = Bgremove_Settings::settings_hash( $product_id );
		update_post_meta( $original_id, self::META_RESULT_ID, (int) $new_id );
		update_post_meta( $original_id, self::META_JOB_ID, $job_id );
		update_post_meta( $original_id, self::META_SETTINGS_HASH, $hash );
		update_post_meta( $original_id, self::META_STATUS, self::STATUS_DONE );
		delete_post_meta( $original_id, self::META_STATUS_AT );
		delete_post_meta( $original_id, self::META_ERROR );

		update_post_meta( (int) $new_id, self::META_ORIGINAL_ID, $original_id );
		update_post_meta( (int) $new_id, self::META_IS_RESULT, 'yes' );
		update_post_meta( (int) $new_id, self::META_JOB_ID, $job_id );
		update_post_meta( (int) $new_id, self::META_SETTINGS_HASH, $hash );

		return (int) $new_id;
	}

	/**
	 * Optionally replace product featured/gallery/variation image with the result.
	 *
	 * @param int $product_id    Product ID.
	 * @param int $original_id   Original attachment.
	 * @param int $result_id     Result attachment.
	 */
	public static function maybe_replace_product_image( int $product_id, int $original_id, int $result_id ): void {
		if ( ! Bgremove_Settings::auto_replace() || $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		// Safety (065-r1): never replace live product media with free preview-resolution
		// images. Preview results stay as extra attachments in the Media Library only.
		$output = (string) get_option( Bgremove_Settings::OPTION_OUTPUT, 'full' );
		if ( 'preview' === $output ) {
			return;
		}
		self::replace_slot( $product_id, $original_id, $result_id );
	}

	/**
	 * Replace the image in its remembered slot (featured / gallery index / variation).
	 *
	 * @param int $product_id  Product.
	 * @param int $original_id Original.
	 * @param int $result_id   Result.
	 * @return bool
	 */
	public static function replace_slot( int $product_id, int $original_id, int $result_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) || $product_id <= 0 ) {
			return false;
		}

		$slot_type    = (string) get_post_meta( $original_id, self::META_SLOT_TYPE, true );
		$slot_index   = (int) get_post_meta( $original_id, self::META_SLOT_INDEX, true );
		$variation_id = (int) get_post_meta( $original_id, self::META_VARIATION_ID, true );

		if ( class_exists( 'Bgremove_Auto_Processor' ) ) {
			Bgremove_Auto_Processor::set_replacing( true );
		}
		try {
			if ( 'variation' === $slot_type && $variation_id > 0 ) {
				$variation = wc_get_product( $variation_id );
				if ( $variation && $variation->is_type( 'variation' ) ) {
					$variation->set_image_id( $result_id );
					$variation->save();
					return true;
				}
			}

			// Bust caches so concurrent job completions do not overwrite each other's gallery edits.
			if ( function_exists( 'clean_post_cache' ) ) {
				clean_post_cache( $product_id );
			}
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $product_id );
			}
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( 'product-' . $product_id, 'products' );
			}
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				return false;
			}

			if ( 'gallery' === $slot_type ) {
				$gallery = array_map( 'intval', $product->get_gallery_image_ids() );
				$changed = false;
				$target  = isset( $gallery[ $slot_index ] ) ? (int) $gallery[ $slot_index ] : 0;
				if ( $target === (int) $original_id
					|| ( $target > 0 && self::is_result( $target ) && (int) get_post_meta( $target, self::META_ORIGINAL_ID, true ) === (int) $original_id ) ) {
					$gallery[ $slot_index ] = $result_id;
					$changed                = true;
				} else {
					foreach ( $gallery as $i => $gid ) {
						$gid = (int) $gid;
						if ( $gid === (int) $original_id ) {
							$gallery[ $i ] = $result_id;
							$changed       = true;
							break;
						}
						if ( self::is_result( $gid ) && (int) get_post_meta( $gid, self::META_ORIGINAL_ID, true ) === (int) $original_id ) {
							$gallery[ $i ] = $result_id;
							$changed       = true;
							break;
						}
					}
				}
				if ( $changed ) {
					$product->set_gallery_image_ids( array_values( $gallery ) );
					$product->save();
					return true;
				}
				return false;
			}

			// Featured (explicit or inferred).
			if ( 'featured' === $slot_type || (int) $product->get_image_id() === $original_id ) {
				$product->set_image_id( $result_id );
				// Also fix gallery if the same id appears there.
				$gallery = array_map( 'intval', $product->get_gallery_image_ids() );
				$changed = false;
				foreach ( $gallery as $i => $gid ) {
					if ( $gid === $original_id ) {
						$gallery[ $i ] = $result_id;
						$changed       = true;
					}
				}
				if ( $changed ) {
					$product->set_gallery_image_ids( $gallery );
				}
				$product->save();
				return true;
			}

			// Fallback: search gallery.
			$gallery = array_map( 'intval', $product->get_gallery_image_ids() );
			$changed = false;
			foreach ( $gallery as $i => $gid ) {
				if ( $gid === $original_id ) {
					$gallery[ $i ] = $result_id;
					$changed       = true;
				}
			}
			if ( $changed ) {
				$product->set_gallery_image_ids( $gallery );
				$product->save();
				return true;
			}
			return false;
		} finally {
			if ( class_exists( 'Bgremove_Auto_Processor' ) ) {
				Bgremove_Auto_Processor::set_replacing( false );
			}
		}
	}

	/**
	 * Restore original image in its slot (keeps result file in Media Library).
	 *
	 * @param int $product_id    Product ID.
	 * @param int $attachment_id Current (often result) or original attachment.
	 * @return bool
	 */
	public static function restore_original( int $product_id, int $attachment_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) || $product_id <= 0 || $attachment_id <= 0 ) {
			return false;
		}

		$original_id = $attachment_id;
		$result_id   = 0;
		if ( self::is_result( $attachment_id ) ) {
			$result_id   = $attachment_id;
			$original_id = (int) get_post_meta( $attachment_id, self::META_ORIGINAL_ID, true );
		} else {
			$result_id = (int) get_post_meta( $attachment_id, self::META_RESULT_ID, true );
		}
		if ( $original_id <= 0 ) {
			return false;
		}

		// Prefer slot meta on the original.
		$slot_source = $original_id;
		$slot_type   = (string) get_post_meta( $slot_source, self::META_SLOT_TYPE, true );
		$variation   = (int) get_post_meta( $slot_source, self::META_VARIATION_ID, true );

		if ( class_exists( 'Bgremove_Auto_Processor' ) ) {
			Bgremove_Auto_Processor::set_replacing( true );
		}
		try {
			if ( 'variation' === $slot_type && $variation > 0 ) {
				$v = wc_get_product( $variation );
				if ( $v && $v->is_type( 'variation' ) ) {
					$v->set_image_id( $original_id );
					$v->save();
					return true;
				}
			}

			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				return false;
			}

			$current_featured = (int) $product->get_image_id();
			if ( $current_featured === $result_id || $current_featured === $attachment_id || 'featured' === $slot_type ) {
				if ( $current_featured === $result_id || $current_featured === $attachment_id || $current_featured !== $original_id ) {
					$product->set_image_id( $original_id );
				}
			}

			$gallery = array_map( 'intval', $product->get_gallery_image_ids() );
			$changed = false;
			foreach ( $gallery as $i => $gid ) {
				if ( $gid === $result_id || ( $result_id <= 0 && $gid === $attachment_id && self::is_result( $gid ) ) ) {
					$gallery[ $i ] = $original_id;
					$changed       = true;
				}
			}
			if ( $changed ) {
				$product->set_gallery_image_ids( $gallery );
			}
			$product->save();
			return true;
		} finally {
			if ( class_exists( 'Bgremove_Auto_Processor' ) ) {
				Bgremove_Auto_Processor::set_replacing( false );
			}
		}
	}

	/**
	 * Manually set product featured image to a result.
	 *
	 * @param int $product_id Product ID.
	 * @param int $result_id  Result attachment.
	 * @return bool
	 */
	public static function use_as_product_image( int $product_id, int $result_id ): bool {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product || ! wp_attachment_is_image( $result_id ) ) {
			return false;
		}
		if ( class_exists( 'Bgremove_Auto_Processor' ) ) {
			Bgremove_Auto_Processor::set_replacing( true );
		}
		try {
			$product->set_image_id( $result_id );
			$product->save();
			return true;
		} finally {
			if ( class_exists( 'Bgremove_Auto_Processor' ) ) {
				Bgremove_Auto_Processor::set_replacing( false );
			}
		}
	}

	/**
	 * Read local file bytes for an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string|\WP_Error
	 */
	public static function read_bytes( int $attachment_id ) {
		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! file_exists( $path ) ) {
			return new WP_Error( 'missing_file', __( 'Attachment file not found on disk.', 'bgready-background-remover' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$bytes = file_get_contents( $path );
		if ( false === $bytes || '' === $bytes ) {
			return new WP_Error( 'empty_file', __( 'Attachment file is empty.', 'bgready-background-remover' ) );
		}
		return $bytes;
	}

	/**
	 * Filename for upload.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function filename( int $attachment_id ): string {
		$path = get_attached_file( $attachment_id );
		$name = $path ? basename( $path ) : '';
		return '' !== $name ? $name : 'image-' . $attachment_id . '.jpg';
	}

	/**
	 * Human-readable status label.
	 *
	 * @param string $status Status code.
	 */
	public static function status_label( string $status ): string {
		return match ( $status ) {
			self::STATUS_QUEUED => __( 'Queued', 'bgready-background-remover' ),
			self::STATUS_PROCESSING => __( 'Processing', 'bgready-background-remover' ),
			self::STATUS_DONE => __( 'Done', 'bgready-background-remover' ),
			self::STATUS_FAILED => __( 'Error', 'bgready-background-remover' ),
			self::STATUS_SKIPPED => __( 'Skipped (already processed)', 'bgready-background-remover' ),
			default => __( 'Not processed', 'bgready-background-remover' ),
		};
	}
}
