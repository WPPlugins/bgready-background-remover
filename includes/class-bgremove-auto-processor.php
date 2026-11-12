<?php
/**
 * Automatic queueing when product / variation images change.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Auto_Processor
 */
class Bgremove_Auto_Processor {

	/**
	 * Guard against re-entrancy while we replace images ourselves.
	 *
	 * @var bool
	 */
	private static bool $replacing = false;

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'woocommerce_new_product', array( __CLASS__, 'on_product_saved' ), 20, 1 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_product_saved' ), 20, 1 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'on_variation_saved' ), 20, 2 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta_updated' ), 20, 4 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta_updated' ), 20, 4 );
	}

	/**
	 * Mark that we are replacing product images (skip auto triggers).
	 *
	 * @param bool $active Active.
	 */
	public static function set_replacing( bool $active ): void {
		self::$replacing = $active;
	}

	/**
	 * Whether auto hooks should no-op.
	 */
	public static function is_replacing(): bool {
		return self::$replacing;
	}

	/**
	 * Product create/update — scan featured + gallery (+ variations if mode allows).
	 *
	 * @param int $product_id Product ID.
	 */
	public static function on_product_saved( int $product_id ): void {
		if ( self::$replacing || $product_id <= 0 ) {
			return;
		}
		if ( Bgremove_Render_Options::AUTO_OFF === Bgremove_Render_Options::auto_process_mode() ) {
			return;
		}
		self::queue_product_images( $product_id );
	}

	/**
	 * Variation image save.
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $i            Loop index (unused).
	 */
	public static function on_variation_saved( int $variation_id, int $i = 0 ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( self::$replacing || $variation_id <= 0 ) {
			return;
		}
		if ( ! Bgremove_Render_Options::auto_includes_slot( 'variation' ) ) {
			return;
		}
		$variation = function_exists( 'wc_get_product' ) ? wc_get_product( $variation_id ) : null;
		if ( ! $variation || ! $variation->is_type( 'variation' ) ) {
			return;
		}
		$image_id = (int) $variation->get_image_id();
		$parent   = (int) $variation->get_parent_id();
		self::maybe_enqueue(
			$image_id,
			$parent > 0 ? $parent : $variation_id,
			array(
				'type'         => 'variation',
				'index'        => 0,
				'variation_id' => $variation_id,
			)
		);
	}

	/**
	 * Meta updates for featured / gallery (covers REST + quick-edit paths).
	 *
	 * @param int    $meta_id    Meta row ID.
	 * @param int    $object_id  Object.
	 * @param string $meta_key   Key.
	 * @param mixed  $meta_value Value.
	 */
	public static function on_meta_updated( $meta_id, $object_id, $meta_key, $meta_value ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		if ( self::$replacing ) {
			return;
		}
		$object_id = (int) $object_id;
		$meta_key  = (string) $meta_key;
		if ( ! in_array( $meta_key, array( '_thumbnail_id', '_product_image_gallery', '_thumbnail_id_variation' ), true ) ) {
			// WooCommerce variations store image as `_thumbnail_id` on the variation post.
			if ( '_thumbnail_id' !== $meta_key ) {
				return;
			}
		}

		$post_type = get_post_type( $object_id );
		if ( 'product_variation' === $post_type ) {
			if ( '_thumbnail_id' !== $meta_key ) {
				return;
			}
			self::on_variation_saved( $object_id );
			return;
		}
		if ( 'product' !== $post_type ) {
			return;
		}
		if ( Bgremove_Render_Options::AUTO_OFF === Bgremove_Render_Options::auto_process_mode() ) {
			return;
		}
		self::queue_product_images( $object_id );
	}

	/**
	 * Queue eligible images for a product.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function queue_product_images( int $product_id ): void {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}

		if ( Bgremove_Render_Options::auto_includes_slot( 'featured' ) ) {
			$fid = (int) $product->get_image_id();
			self::maybe_enqueue(
				$fid,
				$product_id,
				array(
					'type'         => 'featured',
					'index'        => 0,
					'variation_id' => 0,
				)
			);
		}

		if ( Bgremove_Render_Options::auto_includes_slot( 'gallery' ) ) {
			$gallery = array_map( 'intval', $product->get_gallery_image_ids() );
			foreach ( $gallery as $index => $gid ) {
				self::maybe_enqueue(
					$gid,
					$product_id,
					array(
						'type'         => 'gallery',
						'index'        => (int) $index,
						'variation_id' => 0,
					)
				);
			}
		}

		if ( Bgremove_Render_Options::auto_includes_slot( 'variation' ) && $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( ! $variation ) {
					continue;
				}
				$image_id = (int) $variation->get_image_id();
				self::maybe_enqueue(
					$image_id,
					$product_id,
					array(
						'type'         => 'variation',
						'index'        => 0,
						'variation_id' => (int) $variation_id,
					)
				);
			}
		}
	}

	/**
	 * Enqueue one image if not a result and not already processed with current settings.
	 *
	 * @param int                  $attachment_id Attachment.
	 * @param int                  $product_id    Product.
	 * @param array<string, mixed> $slot          Slot context.
	 * @return bool
	 */
	public static function maybe_enqueue( int $attachment_id, int $product_id, array $slot ): bool {
		if ( $attachment_id <= 0 ) {
			return false;
		}
		if ( Bgremove_Attachments::is_result( $attachment_id ) ) {
			return false;
		}
		$slot_type = (string) ( $slot['type'] ?? '' );
		if ( $slot_type && ! Bgremove_Render_Options::auto_includes_slot( $slot_type ) ) {
			return false;
		}
		return Bgremove_Job_Processor::enqueue( $attachment_id, $product_id, false, $slot );
	}
}
