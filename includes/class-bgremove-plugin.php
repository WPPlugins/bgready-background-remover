<?php
/**
 * Main plugin bootstrap.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Plugin
 */
class Bgremove_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Singleton.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Wire features.
	 */
	public function init(): void {
		// Registers the bundled /languages path so shipped .mo files (de_DE) load; translate.wordpress.org language packs still take precedence.
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
		load_plugin_textdomain( 'bgready-background-remover', false, dirname( BGREMOVE_PLUGIN_BASENAME ) . '/languages' );

		Bgremove_Settings::init();
		Bgremove_Provision::init();
		Bgremove_Rest::init();
		Bgremove_Job_Processor::init();
		Bgremove_Bulk_Reprocess::init();
		Bgremove_Auto_Processor::init();
		Bgremove_Product_Metabox::init();
		Bgremove_Bulk_Actions::init();
		Bgremove_Admin_Notices::init();

		add_action( 'before_woocommerce_init', array( $this, 'declare_hpos_compat' ) );
	}

	/**
	 * Declare HPOS compatibility.
	 */
	public function declare_hpos_compat(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', BGREMOVE_PLUGIN_FILE, true );
		}
	}

	/**
	 * Activation: ensure API key option exists with autoload=no.
	 *
	 * Option keys stay ``bgremove_*`` so 1.5.x settings survive folder/slug renames
	 * (private zip ``bgremove-for-woocommerce`` → wp.org ``bgready-background-remover``).
	 */
	public static function activate(): void {
		if ( false === get_option( Bgremove_Settings::OPTION_API_KEY, false ) ) {
			add_option( Bgremove_Settings::OPTION_API_KEY, '', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_BASE_URL, false ) ) {
			add_option( Bgremove_Settings::OPTION_BASE_URL, Bgremove_Api_Client::DEFAULT_BASE_URL, '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_OUTPUT, false ) ) {
			// New installs default to full so auto-replace never writes preview-resolution media.
			add_option( Bgremove_Settings::OPTION_OUTPUT, 'full', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_BACKGROUND, false ) ) {
			add_option( Bgremove_Settings::OPTION_BACKGROUND, 'transparent', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_AUTO_REPLACE, false ) ) {
			add_option( Bgremove_Settings::OPTION_AUTO_REPLACE, 'no', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_AUTO_PROCESS, false ) ) {
			add_option( Bgremove_Settings::OPTION_AUTO_PROCESS, Bgremove_Render_Options::AUTO_FEATURED, '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_CANVAS, false ) ) {
			add_option( Bgremove_Settings::OPTION_CANVAS, 'original', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_FIT, false ) ) {
			add_option( Bgremove_Settings::OPTION_FIT, 'none', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_MARGIN, false ) ) {
			add_option( Bgremove_Settings::OPTION_MARGIN, 8, '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_SIZE_PX, false ) ) {
			add_option( Bgremove_Settings::OPTION_SIZE_PX, 1024, '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_SHADOW, false ) ) {
			add_option( Bgremove_Settings::OPTION_SHADOW, 'none', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_SHADOW_STRENGTH, false ) ) {
			add_option( Bgremove_Settings::OPTION_SHADOW_STRENGTH, 40, '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_FORMAT, false ) ) {
			add_option( Bgremove_Settings::OPTION_FORMAT, 'png', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_QUALITY, false ) ) {
			add_option( Bgremove_Settings::OPTION_QUALITY, 90, '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_BG_IMAGE_ID, false ) ) {
			add_option( Bgremove_Settings::OPTION_BG_IMAGE_ID, 0, '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_WEBHOOK_SECRET, false ) ) {
			add_option( Bgremove_Settings::OPTION_WEBHOOK_SECRET, '', '', 'no' );
		}
		if ( false === get_option( Bgremove_Settings::OPTION_WM_MODE, false ) ) {
			// New installs: watermark off until the merchant opts in (task 070).
			add_option( Bgremove_Settings::OPTION_WM_MODE, 'none', '', 'no' );
		}

		self::maybe_migrate_from_legacy_install();
	}

	/**
	 * Preserve 1.5.x settings when switching to the WordPress.org slug/folder.
	 *
	 * Options already use the ``bgremove_*`` prefix (unchanged). REST namespace stays
	 * ``bgremove/v1``. This only records migration and may show a one-time notice.
	 */
	public static function maybe_migrate_from_legacy_install(): void {
		if ( 'yes' === (string) get_option( 'bgremove_wporg_migrated', '' ) ) {
			return;
		}

		$had_settings = '' !== (string) get_option( Bgremove_Settings::OPTION_API_KEY, '' )
			|| false !== get_option( Bgremove_Settings::OPTION_BASE_URL, false );

		update_option( 'bgremove_wporg_migrated', 'yes', false );

		if ( $had_settings ) {
			update_option( 'bgremove_show_rename_notice', 'yes', false );
		}
		// Do not activate/deactivate other plugins (wp.org guideline). Merchants
		// deactivate the old private-zip folder themselves; see conflict notice.
	}

	/**
	 * Deactivation: nothing destructive (keep settings).
	 */
	public static function deactivate(): void {
		// Options and results are kept; uninstall.php removes them.
	}
}
