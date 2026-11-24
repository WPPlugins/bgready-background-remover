<?php
/**
 * Uninstall bgremove for WooCommerce.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Best-effort GDPR redact of the site-scoped bgready account, then delete options.
 */
function bgremove_uninstall_redact_remote(): void {
	$bgremove_api_key = (string) get_option( 'bgremove_api_key', '' );
	$bgremove_base    = (string) get_option( 'bgremove_api_base_url', 'https://api.bgready.com/api/v1' );
	if ( '' === $bgremove_api_key ) {
		return;
	}
	if ( '' === $bgremove_base ) {
		$bgremove_base = 'https://api.bgready.com/api/v1';
	}
	$bgremove_url = untrailingslashit( $bgremove_base ) . '/wp/provision/redact';
	wp_remote_request(
		$bgremove_url,
		array(
			'method'  => 'POST',
			'timeout' => 15,
			'headers' => array(
				'Authorization'     => 'Bearer ' . $bgremove_api_key,
				'Content-Type'      => 'application/json',
				'Accept'            => 'application/json',
				'User-Agent'        => 'bgremove-for-woocommerce/uninstall',
				'X-Bgremove-Client' => 'wordpress/uninstall',
			),
			'body'    => wp_json_encode(
				array(
					'site_url' => untrailingslashit( site_url() ),
				)
			),
		)
	);
}

/**
 * Delete plugin options (prefixed locals for Plugin Check).
 */
function bgremove_uninstall_delete_options(): void {
	bgremove_uninstall_redact_remote();

	$bgremove_options = array(
		'bgremove_api_key',
		'bgremove_api_base_url',
		'bgremove_provision_challenge',
		'bgremove_provision_challenge_expires',
		'bgremove_connected_via',
		'bgremove_mode',
		'bgremove_output',
		'bgremove_background',
		'bgremove_custom_hex',
		'bgremove_bg_image_id',
		'bgremove_bg_stock',
		'bgremove_render_preset',
		'bgremove_canvas',
		'bgremove_fit',
		'bgremove_margin',
		'bgremove_size_px',
		'bgremove_shadow',
		'bgremove_shadow_strength',
		'bgremove_format',
		'bgremove_quality',
		'bgremove_auto_process',
		'bgremove_auto_replace',
		'bgremove_queue_paused',
		'bgremove_queue_pause_reason',
		'bgremove_admin_notice_402',
		'bgremove_402_notice_token',
		'bgremove_webhook_secret',
		'bgremove_prev_settings_hash',
		'bgremove_show_apply_notice',
		'bgremove_stale_count_cache',
		'bgremove_bulk_reprocess_state',
		'bgremove_wm_mode',
		'bgremove_wm_preset',
		'bgremove_wm_kind',
		'bgremove_wm_text',
		'bgremove_wm_font',
		'bgremove_wm_color',
		'bgremove_wm_image_id',
		'bgremove_wm_opacity',
		'bgremove_wm_scale',
		'bgremove_wm_position',
		'bgremove_wm_margin',
		'bgremove_wm_rotation',
		'bgremove_wm_tile',
		'bgremove_wm_tile_spacing',
		'bgremove_wm_tile_angle',
		'bgremove_wm_override_placement',
		'bgremove_wm_apply_featured',
		'bgremove_wm_apply_gallery',
		'bgremove_wm_apply_variation',
		'bgremove_wporg_migrated',
		'bgremove_show_rename_notice',
		'bgremove_dismiss_legacy_api_notice',
		'bgremove_callback_healthy',
		'bgremove_callback_last_error',
		'bgremove_ai_prompt',
		'bgremove_ai_seed',
	);

	foreach ( $bgremove_options as $bgremove_option ) {
		delete_option( $bgremove_option );
	}

	bgremove_uninstall_delete_job_maps();
}

/**
 * Delete durable per-job webhook map options (`bgremove_job_<md5>`).
 */
function bgremove_uninstall_delete_job_maps(): void {
	global $wpdb;

	if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- uninstall cleanup of dynamic per-job map options.
	$bgremove_job_keys = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'bgremove_job_' ) . '%'
		)
	);
	if ( ! is_array( $bgremove_job_keys ) ) {
		return;
	}
	foreach ( $bgremove_job_keys as $bgremove_job_key ) {
		delete_option( (string) $bgremove_job_key );
	}
}

bgremove_uninstall_delete_options();

// Attachment meta is left in place so Media Library links survive; shop owners can clean manually.
