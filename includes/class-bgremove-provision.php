<?php
/**
 * Zero-setup bgready account provisioning (challenge → verify → provision).
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Provision
 */
class Bgremove_Provision {

	public const OPTION_CHALLENGE_TOKEN = 'bgremove_provision_challenge';
	public const OPTION_CHALLENGE_EXPIRES = 'bgremove_provision_challenge_expires';
	public const OPTION_CONNECTED_VIA = 'bgremove_connected_via'; // provision|manual
	public const VERIFY_NAMESPACE       = 'bgready/v1';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_verify_route' ) );
		add_action( 'wp_ajax_bgremove_connect_account', array( __CLASS__, 'ajax_connect' ) );
		add_action( 'wp_ajax_bgremove_disconnect_account', array( __CLASS__, 'ajax_disconnect' ) );
	}

	/**
	 * Unauthenticated ownership-proof route for bgready backend.
	 */
	public static function register_verify_route(): void {
		register_rest_route(
			self::VERIFY_NAMESPACE,
			'/verify/(?P<token>[A-Za-z0-9_-]{8,128})',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle_verify' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'token' => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			)
		);
	}

	/**
	 * Return the challenge token when it matches the stored one-time value.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle_verify( $request ) {
		$token = (string) $request['token'];
		$stored = (string) get_option( self::OPTION_CHALLENGE_TOKEN, '' );
		$expires = (int) get_option( self::OPTION_CHALLENGE_EXPIRES, 0 );
		if ( '' === $stored || ! hash_equals( $stored, $token ) ) {
			return new WP_Error( 'bgremove_verify', __( 'Unknown or expired challenge.', 'bgready-background-remover' ), array( 'status' => 404 ) );
		}
		if ( $expires > 0 && time() > $expires ) {
			self::clear_challenge();
			return new WP_Error( 'bgremove_verify', __( 'Challenge expired.', 'bgready-background-remover' ), array( 'status' => 410 ) );
		}
		return new WP_REST_Response(
			array(
				'ok'    => true,
				'token' => $token,
			),
			200
		);
	}

	/**
	 * Persist a challenge token for up to 10 minutes.
	 *
	 * @param string $token     Token.
	 * @param int    $expires_in Seconds.
	 */
	public static function store_challenge( string $token, int $expires_in = 600 ): void {
		$expires_in = max( 60, min( 600, $expires_in ) );
		update_option( self::OPTION_CHALLENGE_TOKEN, $token, false );
		update_option( self::OPTION_CHALLENGE_EXPIRES, time() + $expires_in, false );
	}

	/**
	 * Clear stored challenge.
	 */
	public static function clear_challenge(): void {
		delete_option( self::OPTION_CHALLENGE_TOKEN );
		delete_option( self::OPTION_CHALLENGE_EXPIRES );
	}

	/**
	 * Absolute site URL used for provisioning (scheme + host).
	 */
	public static function site_url_for_provision(): string {
		return untrailingslashit( site_url() );
	}

	/**
	 * Home URL for provisioning metadata.
	 */
	public static function home_url_for_provision(): string {
		return untrailingslashit( home_url() );
	}

	/**
	 * bgready API base (…/api/v1) from settings.
	 */
	public static function api_base(): string {
		return Bgremove_Settings::get_base_url();
	}

	/**
	 * POST JSON to a public (no API key) provisioning endpoint.
	 *
	 * @param string               $path    Path under /api/v1 (e.g. /wp/provision).
	 * @param array<string, mixed> $payload Body.
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string}
	 */
	public static function post_public( string $path, array $payload ): array {
		$url  = self::api_base() . $path;
		$args = array(
			'method'  => 'POST',
			'timeout' => 30,
			'headers' => array(
				'Content-Type'      => 'application/json',
				'Accept'            => 'application/json',
				'User-Agent'        => 'bgremove-for-woocommerce/' . BGREMOVE_VERSION,
				'X-Bgremove-Client' => 'wordpress/' . BGREMOVE_VERSION,
			),
			'body'    => wp_json_encode( $payload ),
		);
		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'error'  => $response->get_error_message(),
			);
		}
		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$body    = is_array( $decoded ) ? $decoded : array();
		return array(
			'ok'     => $status >= 200 && $status < 300,
			'status' => $status,
			'body'   => $body,
			'error'  => isset( $body['errors'][0]['title'] ) ? (string) $body['errors'][0]['title'] : '',
		);
	}

	/**
	 * AJAX: challenge → provision → store API key (explicit admin consent required).
	 */
	public static function ajax_connect(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked above.
		$consent_raw = isset( $_POST['consent'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['consent'] ) ) : '';
		$consent     = ( '1' === $consent_raw );
		if ( ! $consent ) {
			wp_send_json_error(
				array(
					'message' => __( 'Please confirm you agree to share site details with bgready.', 'bgready-background-remover' ),
					'code'    => 'consent_required',
				)
			);
		}

		$site = self::site_url_for_provision();
		$home = self::home_url_for_provision();

		$challenge = self::post_public(
			'/wp/provision/challenge',
			array(
				'site_url' => $site,
				'home_url' => $home,
			)
		);
		if ( ! $challenge['ok'] ) {
			wp_send_json_error( self::format_provision_error( $challenge ) );
		}
		$token      = isset( $challenge['body']['token'] ) ? (string) $challenge['body']['token'] : '';
		$expires_in = isset( $challenge['body']['expires_in'] ) ? (int) $challenge['body']['expires_in'] : 600;
		if ( '' === $token ) {
			wp_send_json_error( array( 'message' => __( 'bgready did not return a challenge token.', 'bgready-background-remover' ) ) );
		}
		self::store_challenge( $token, $expires_in );

		$admin = wp_get_current_user();
		$prov  = self::post_public(
			'/wp/provision',
			array(
				'site_url'        => $site,
				'home_url'        => $home,
				'admin_email'     => $admin && $admin->user_email ? (string) $admin->user_email : '',
				'challenge_token' => $token,
				'wp_version'      => get_bloginfo( 'version' ),
				'wc_version'      => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'plugin_version'  => BGREMOVE_VERSION,
				'locale'          => get_locale(),
			)
		);
		self::clear_challenge();

		if ( ! $prov['ok'] ) {
			wp_send_json_error( self::format_provision_error( $prov ) );
		}

		$api_key = isset( $prov['body']['api_key'] ) ? (string) $prov['body']['api_key'] : '';
		if ( '' === $api_key ) {
			wp_send_json_error( array( 'message' => __( 'bgready did not return an API key.', 'bgready-background-remover' ) ) );
		}

		Bgremove_Settings::save_api_key( $api_key );
		update_option( self::OPTION_CONNECTED_VIA, 'provision', false );

		$client  = new Bgremove_Api_Client( $api_key, self::api_base() );
		$webhook = Bgremove_Settings::register_webhook_for_client( $client );
		$balance = isset( $prov['body']['balance'] ) ? (int) $prov['body']['balance'] : 0;

		wp_send_json_success(
			array(
				'balance'       => $balance,
				'created'       => ! empty( $prov['body']['created'] ),
				'restored'      => ! empty( $prov['body']['restored'] ),
				'masked_key'    => Bgremove_Settings::get_masked_api_key(),
				'webhook_ready' => ! is_wp_error( $webhook ),
				'message'       => sprintf(
					/* translators: %d: credit balance */
					__( 'Connected to bgready. Balance: %d credits.', 'bgready-background-remover' ),
					$balance
				),
			)
		);
	}

	/**
	 * AJAX: clear local key (does not redact the remote account).
	 */
	public static function ajax_disconnect(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		Bgremove_Settings::clear_api_key();
		delete_option( self::OPTION_CONNECTED_VIA );
		self::clear_challenge();
		wp_send_json_success(
			array(
				'message' => __( 'Disconnected. You can connect again or paste an API key under Advanced.', 'bgready-background-remover' ),
			)
		);
	}

	/**
	 * Best-effort GDPR redact during uninstall (API key auth).
	 *
	 * @param string $api_key Stored key.
	 * @param string $base    API base URL.
	 */
	public static function redact_on_uninstall( string $api_key, string $base ): void {
		if ( '' === $api_key ) {
			return;
		}
		$url = untrailingslashit( $base ) . '/wp/provision/redact';
		wp_remote_request(
			$url,
			array(
				'method'  => 'POST',
				'timeout' => 15,
				'headers' => array(
					'Authorization'     => 'Bearer ' . $api_key,
					'Content-Type'      => 'application/json',
					'Accept'            => 'application/json',
					'User-Agent'        => 'bgremove-for-woocommerce/' . ( defined( 'BGREMOVE_VERSION' ) ? BGREMOVE_VERSION : 'uninstall' ),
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
	 * Human-readable provision error + optional signup link.
	 *
	 * @param array{ok?:bool,status?:int,body?:array<string,mixed>,error?:string} $result Client result.
	 * @return array<string, mixed>
	 */
	public static function format_provision_error( array $result ): array {
		$body = $result['body'] ?? array();
		$code = isset( $body['errors'][0]['code'] ) ? (string) $body['errors'][0]['code'] : '';
		$msg  = isset( $body['errors'][0]['title'] ) ? (string) $body['errors'][0]['title'] : '';
		if ( '' === $msg ) {
			$msg = isset( $result['error'] ) && '' !== (string) $result['error']
				? (string) $result['error']
				: __( 'Could not connect to bgready.', 'bgready-background-remover' );
		}

		$out = array(
			'message' => $msg,
			'code'    => $code,
			'status'  => (int) ( $result['status'] ?? 0 ),
		);
		if ( ! empty( $body['manual_key_required'] ) || in_array( $code, array( 'site_unverifiable', 'site_denied', 'invalid_site_url' ), true ) ) {
			$out['manual_key_required'] = true;
			$signup = isset( $body['signup_url'] ) ? (string) $body['signup_url'] : '';
			if ( '' === $signup ) {
				$signup = 'https://bgready.com/accounts/signup/?site_url=' . rawurlencode( self::site_url_for_provision() );
			}
			$out['signup_url'] = $signup;
			$out['message']    = $msg . ' ' . __( 'Use a manual API key, or create a free account on bgready.com.', 'bgready-background-remover' );
		}
		return $out;
	}
}
