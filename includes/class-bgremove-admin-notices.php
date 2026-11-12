<?php
/**
 * Admin notices (402 pause, resume).
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Admin_Notices
 */
class Bgremove_Admin_Notices {

	public const PRICING_URL = 'https://bgready.com/pricing/';

	public const USER_META_DISMISS_402 = 'bgremove_dismiss_402';

	public const OPTION_402_TOKEN = 'bgremove_402_notice_token';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_notices', array( __CLASS__, 'render_402_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_api_base_migration_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_rename_notice' ) );
		add_action( 'admin_post_bgremove_resume_queue', array( __CLASS__, 'handle_resume' ) );
		add_action( 'admin_post_bgremove_switch_api_base', array( __CLASS__, 'handle_switch_api_base' ) );
		add_action( 'admin_post_bgremove_dismiss_rename_notice', array( __CLASS__, 'handle_dismiss_rename_notice' ) );
		add_action( 'admin_post_bgremove_dismiss_api_base_notice', array( __CLASS__, 'handle_dismiss_api_base_notice' ) );
		add_action( 'admin_post_bgremove_dismiss_402_notice', array( __CLASS__, 'handle_dismiss_402_notice' ) );
	}

	/**
	 * Whether the current admin screen is the Plugins list.
	 */
	public static function is_plugins_screen(): bool {
		global $pagenow;
		if ( isset( $pagenow ) && 'plugins.php' === $pagenow ) {
			return true;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && 'plugins' === $screen->id;
	}

	/**
	 * Whether the current screen is WooCommerce → Settings → bgready.
	 */
	public static function is_bgremove_settings_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'woocommerce_page_wc-settings' !== $screen->id ) {
			return false;
		}
		return ! empty( $_GET['tab'] ) && 'bgremove' === $_GET['tab']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Screens where the 402 credit/queue notice (with pricing link) may appear.
	 *
	 * WooCommerce → Settings → bgready, Products list, product edit, Media Library.
	 */
	public static function is_402_notice_screen(): bool {
		if ( self::is_bgremove_settings_screen() ) {
			return true;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return false;
		}
		if ( 'edit-product' === $screen->id || 'product' === $screen->id ) {
			return true;
		}
		if ( 'upload' === $screen->id || 'attachment' === $screen->id ) {
			return true;
		}
		return false;
	}

	/**
	 * One-time dismissible notice after migrating from the private 1.5.x zip.
	 * Plugins screen + our settings tab only.
	 */
	public static function render_rename_notice(): void {
		if ( 'yes' !== (string) get_option( 'bgremove_show_rename_notice', 'no' ) ) {
			return;
		}
		$on_plugins  = self::is_plugins_screen();
		$on_settings = self::is_bgremove_settings_screen();
		if ( ! $on_plugins && ! $on_settings ) {
			return;
		}
		if ( $on_plugins && ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( $on_settings && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=bgremove_dismiss_rename_notice' ),
			'bgremove_dismiss_rename_notice'
		);
		echo '<div class="notice notice-info is-dismissible"><p>';
		echo esc_html__(
			'Your bgready settings were kept. You can safely deactivate and delete the old “bgremove for WooCommerce” plugin if it is still installed.',
			'bgready-background-remover'
		);
		echo ' <a href="' . esc_url( $dismiss_url ) . '">';
		echo esc_html__( 'Dismiss', 'bgready-background-remover' );
		echo '</a></p></div>';
	}

	/**
	 * Clear the rename notice flag.
	 */
	public static function handle_dismiss_rename_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'activate_plugins' ) ) {
			wp_die( esc_html__( 'Forbidden', 'bgready-background-remover' ), 403 );
		}
		check_admin_referer( 'bgremove_dismiss_rename_notice' );
		update_option( 'bgremove_show_rename_notice', 'no', false );
		wp_safe_redirect(
			wp_get_referer() ? wp_get_referer() : admin_url( 'plugins.php' )
		);
		exit;
	}

	/**
	 * Dismiss the legacy API-base notice without switching.
	 */
	public static function handle_dismiss_api_base_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Forbidden', 'bgready-background-remover' ), 403 );
		}
		check_admin_referer( 'bgremove_dismiss_api_base_notice' );
		update_option( 'bgremove_dismiss_legacy_api_notice', 'yes', false );
		wp_safe_redirect(
			wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wc-settings&tab=bgremove' )
		);
		exit;
	}

	/**
	 * Whether the configured API base still points at the legacy host.
	 */
	public static function uses_legacy_api_base(): bool {
		$base = strtolower( Bgremove_Settings::get_base_url() );
		return false !== strpos( $base, Bgremove_Api_Client::LEGACY_BASE_HOST );
	}

	/**
	 * One-click switch to api.bgready.com when the old base is configured.
	 */
	public static function render_api_base_migration_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! self::uses_legacy_api_base() ) {
			return;
		}
		if ( 'yes' === (string) get_option( 'bgremove_dismiss_legacy_api_notice', 'no' ) ) {
			return;
		}
		if ( ! self::is_bgremove_settings_screen() ) {
			return;
		}

		$switch_url  = wp_nonce_url(
			admin_url( 'admin-post.php?action=bgremove_switch_api_base' ),
			'bgremove_switch_api_base'
		);
		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=bgremove_dismiss_api_base_notice' ),
			'bgremove_dismiss_api_base_notice'
		);
		echo '<div class="notice notice-info is-dismissible"><p>';
		echo esc_html__(
			'Your shop still uses a legacy API base URL. Existing installs keep working; switch to the production API (api.bgready.com) when ready.',
			'bgready-background-remover'
		);
		echo ' <a class="button button-primary" href="' . esc_url( $switch_url ) . '">';
		echo esc_html__( 'Switch to api.bgready.com', 'bgready-background-remover' );
		echo '</a> <a class="button" href="' . esc_url( $dismiss_url ) . '">';
		echo esc_html__( 'Dismiss', 'bgready-background-remover' );
		echo '</a></p></div>';
	}

	/**
	 * Persist the new default API base URL.
	 */
	public static function handle_switch_api_base(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Forbidden', 'bgready-background-remover' ), 403 );
		}
		check_admin_referer( 'bgremove_switch_api_base' );
		update_option( Bgremove_Settings::OPTION_BASE_URL, Bgremove_Api_Client::DEFAULT_BASE_URL, false );
		wp_safe_redirect(
			admin_url( 'admin.php?page=wc-settings&tab=bgremove&bgremove_api_switched=1' )
		);
		exit;
	}

	/**
	 * Bump the 402 notice token so previously dismissed users see a new pause.
	 */
	public static function bump_402_notice_token(): void {
		update_option( self::OPTION_402_TOKEN, (string) time(), false );
	}

	/**
	 * Show pause notice with pricing link — only on our product/settings/media screens.
	 */
	public static function render_402_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! self::is_402_notice_screen() ) {
			return;
		}
		if ( ! Bgremove_Settings::is_queue_paused() && 'yes' !== get_option( 'bgremove_admin_notice_402', 'no' ) ) {
			return;
		}

		$token   = (string) get_option( self::OPTION_402_TOKEN, '' );
		$user_id = get_current_user_id();
		if ( $user_id && '' !== $token ) {
			$dismissed = (string) get_user_meta( $user_id, self::USER_META_DISMISS_402, true );
			if ( $dismissed === $token ) {
				return;
			}
		}

		$resume_url  = wp_nonce_url(
			admin_url( 'admin-post.php?action=bgremove_resume_queue' ),
			'bgremove_resume_queue'
		);
		$dismiss_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=bgremove_dismiss_402_notice' ),
			'bgremove_dismiss_402_notice'
		);

		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo esc_html__( 'bgready queue paused: not enough credits.', 'bgready-background-remover' );
		echo ' <a href="' . esc_url( self::PRICING_URL ) . '" target="_blank" rel="noopener noreferrer">';
		echo esc_html__( 'Buy credits / view pricing', 'bgready-background-remover' );
		echo '</a>. ';
		echo '<a href="' . esc_url( $resume_url ) . '">' . esc_html__( 'Resume queue', 'bgready-background-remover' ) . '</a>';
		echo ' · <a href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'bgready-background-remover' ) . '</a>';
		echo '</p></div>';
	}

	/**
	 * Persist 402 notice dismissal for the current user (this pause token).
	 */
	public static function handle_dismiss_402_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Forbidden', 'bgready-background-remover' ), 403 );
		}
		check_admin_referer( 'bgremove_dismiss_402_notice' );
		$user_id = get_current_user_id();
		$token   = (string) get_option( self::OPTION_402_TOKEN, '' );
		if ( $user_id && '' !== $token ) {
			update_user_meta( $user_id, self::USER_META_DISMISS_402, $token );
		}
		wp_safe_redirect(
			wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wc-settings&tab=bgremove' )
		);
		exit;
	}

	/**
	 * Resume after credits topped up.
	 */
	public static function handle_resume(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Forbidden', 'bgready-background-remover' ), 403 );
		}
		check_admin_referer( 'bgremove_resume_queue' );
		Bgremove_Settings::resume_queue();
		delete_option( 'bgremove_admin_notice_402' );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=wc-settings&tab=bgremove' ) );
		exit;
	}
}
