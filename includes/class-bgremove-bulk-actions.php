<?php
/**
 * Products list + Media Library bulk actions.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Bulk_Actions
 */
class Bgremove_Bulk_Actions {

	public const ACTION = 'bgremove_remove_background';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_filter( 'bulk_actions-edit-product', array( __CLASS__, 'register_product_action' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( __CLASS__, 'handle_product_action' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'product_admin_notice' ) );

		add_filter( 'bulk_actions-upload', array( __CLASS__, 'register_media_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( __CLASS__, 'handle_media_action' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'media_admin_notice' ) );
	}

	/**
	 * Register products-list bulk action.
	 *
	 * @param array<string, string> $actions Actions.
	 * @return array<string, string>
	 */
	public static function register_product_action( array $actions ): array {
		$actions[ self::ACTION ] = __( 'Remove background (bgready)', 'bgready-background-remover' );
		return $actions;
	}

	/**
	 * Register Media Library bulk action.
	 *
	 * @param array<string, string> $actions Actions.
	 * @return array<string, string>
	 */
	public static function register_media_action( array $actions ): array {
		$actions[ self::ACTION ] = __( 'Remove background (bgready)', 'bgready-background-remover' );
		return $actions;
	}

	/**
	 * Handle products bulk action by enqueueing images.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param array  $post_ids Product IDs.
	 */
	public static function handle_product_action( string $redirect, string $action, array $post_ids ): string {
		if ( self::ACTION !== $action ) {
			return $redirect;
		}
		if ( ! current_user_can( 'edit_products' ) ) {
			return $redirect;
		}

		$queued = 0;
		foreach ( $post_ids as $product_id ) {
			$product_id = absint( $product_id );
			if ( ! current_user_can( 'edit_product', $product_id ) ) {
				continue;
			}
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			if ( ! $product ) {
				continue;
			}
			$ids = array_filter( array_merge( array( (int) $product->get_image_id() ), array_map( 'intval', $product->get_gallery_image_ids() ) ) );
			foreach ( array_unique( $ids ) as $aid ) {
				if ( $aid > 0 && Bgremove_Job_Processor::enqueue( (int) $aid, $product_id, false ) ) {
					++$queued;
				}
			}
		}

		return add_query_arg( 'bgremove_queued', $queued, $redirect );
	}

	/**
	 * Handle Media Library bulk action.
	 *
	 * @param string $redirect Redirect URL.
	 * @param string $action   Action.
	 * @param array  $post_ids Attachment IDs.
	 */
	public static function handle_media_action( string $redirect, string $action, array $post_ids ): string {
		if ( self::ACTION !== $action ) {
			return $redirect;
		}
		if ( ! current_user_can( 'upload_files' ) ) {
			return $redirect;
		}

		$queued = 0;
		foreach ( $post_ids as $attachment_id ) {
			$attachment_id = absint( $attachment_id );
			if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
				continue;
			}
			if ( Bgremove_Job_Processor::enqueue( $attachment_id, 0, false ) ) {
				++$queued;
			}
		}

		return add_query_arg( 'bgremove_media_queued', $queued, $redirect );
	}

	/**
	 * Notice after products bulk action.
	 */
	public static function product_admin_notice(): void {
		if ( empty( $_REQUEST['bgremove_queued'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$count = absint( $_REQUEST['bgremove_queued'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="notice notice-success is-dismissible"><p>';
		printf(
			/* translators: %d: number of images queued */
			esc_html( _n( '%d image queued for background removal.', '%d images queued for background removal.', $count, 'bgready-background-remover' ) ),
			(int) $count // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- int cast for printf placeholder.
		);
		echo '</p></div>';
	}

	/**
	 * Notice after media bulk action.
	 */
	public static function media_admin_notice(): void {
		if ( empty( $_REQUEST['bgremove_media_queued'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$count = absint( $_REQUEST['bgremove_media_queued'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="notice notice-success is-dismissible"><p>';
		printf(
			/* translators: %d: number of images queued */
			esc_html( _n( '%d media item queued for background removal.', '%d media items queued for background removal.', $count, 'bgready-background-remover' ) ),
			(int) $count // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- int cast for printf placeholder.
		);
		echo '</p></div>';
	}
}
