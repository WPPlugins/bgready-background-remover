<?php
/**
 * Plugin Name:       bgready – AI Background Remover for WooCommerce
 * Plugin URI:        https://bgready.com/
 * Description:       Remove backgrounds from WooCommerce product images with bgready Studio AI.
 * Version:           1.7.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Codepower OÜ
 * Author URI:        https://codepower.io/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bgready-background-remover
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.2
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the older private-zip plugin is active or already loaded this request.
 *
 * WordPress sorts active_plugins, so ``bgready-background-remover`` loads before
 * ``bgremove-for-woocommerce``. Detect via the active list (and already-defined
 * symbols) and skip loading so the legacy copy can run without a fatal redeclare.
 */
function bgremove_legacy_private_plugin_present(): bool {
	if ( defined( 'BGREMOVE_VERSION' ) || class_exists( 'Bgremove_Plugin', false ) ) {
		return true;
	}

	$legacy = 'bgremove-for-woocommerce/bgremove-for-woocommerce.php';
	$active = (array) get_option( 'active_plugins', array() );
	if ( in_array( $legacy, $active, true ) ) {
		return true;
	}

	if ( function_exists( 'is_multisite' ) && is_multisite() ) {
		$network = (array) get_site_option( 'active_sitewide_plugins', array() );
		if ( isset( $network[ $legacy ] ) ) {
			return true;
		}
	}

	return false;
}

if ( bgremove_legacy_private_plugin_present() ) {
	/**
	 * Admin notice: legacy private plugin is still active.
	 */
	function bgremove_legacy_plugin_conflict_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		global $pagenow;
		if ( 'plugins.php' !== $pagenow ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__(
			'bgready – AI Background Remover for WooCommerce cannot load while the older “bgremove for WooCommerce” plugin is active. Please deactivate “bgremove for WooCommerce”, then activate this plugin.',
			'bgready-background-remover'
		);
		echo ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">';
		echo esc_html__( 'Open Plugins', 'bgready-background-remover' );
		echo '</a></p></div>';
	}
	add_action( 'admin_notices', 'bgremove_legacy_plugin_conflict_notice' );
	return;
}

define( 'BGREMOVE_VERSION', '1.7.1' );
define( 'BGREMOVE_PLUGIN_FILE', __FILE__ );
define( 'BGREMOVE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BGREMOVE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BGREMOVE_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-logger.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-api-client.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-settings.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-provision.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-render-options.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-attachments.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-rest.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-job-processor.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-bulk-reprocess.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-auto-processor.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-product-metabox.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-bulk-actions.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-admin-notices.php';
require_once BGREMOVE_PLUGIN_DIR . 'includes/class-bgremove-plugin.php';

/**
 * Bootstrap after plugins are loaded so WooCommerce is available.
 */
function bgremove_bootstrap(): void {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'bgremove_missing_woocommerce_notice' );
		return;
	}

	Bgremove_Plugin::instance()->init();
}
add_action( 'plugins_loaded', 'bgremove_bootstrap' );

/**
 * Admin notice when WooCommerce is missing (Plugins screen only).
 */
function bgremove_missing_woocommerce_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	global $pagenow;
	if ( 'plugins.php' !== $pagenow ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'bgready – AI Background Remover for WooCommerce requires WooCommerce 8 or newer.', 'bgready-background-remover' );
	echo '</p></div>';
}

register_activation_hook( __FILE__, array( 'Bgremove_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Bgremove_Plugin', 'deactivate' ) );
