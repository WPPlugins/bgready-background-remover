<?php
/**
 * HTTP client for the public bgremove API v1.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Api_Client
 */
class Bgremove_Api_Client {

	public const DEFAULT_BASE_URL = 'https://api.bgready.com/api/v1';
	public const LEGACY_BASE_HOST = 'bgremove.hyxor.io';

	/**
	 * API base URL.
	 *
	 * @var string
	 */
	private string $base_url;

	/**
	 * API key secret.
	 *
	 * @var string
	 */
	private string $api_key;

	/**
	 * HTTP timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Constructor.
	 *
	 * @param string $api_key  API key.
	 * @param string $base_url Base URL (…/api/v1).
	 * @param int    $timeout  Request timeout seconds.
	 */
	public function __construct( string $api_key, string $base_url = self::DEFAULT_BASE_URL, int $timeout = 60 ) {
		$this->api_key  = $api_key;
		$this->base_url = untrailingslashit( '' !== $base_url ? $base_url : self::DEFAULT_BASE_URL );
		$this->timeout  = max( 5, $timeout );
	}

	/**
	 * Build a client from saved settings.
	 */
	public static function from_settings(): self {
		return new self(
			Bgremove_Settings::get_api_key(),
			Bgremove_Settings::get_base_url(),
			60
		);
	}

	/**
	 * GET /account — returns balance and email.
	 *
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function get_account(): array {
		return $this->request( 'GET', '/account' );
	}

	/**
	 * GET /watermarks — list presets for the API key owner.
	 *
	 * @return array{ok:bool,status:int,body?:array<int,array<string,mixed>>,error?:string,headers?:array<string,string>}
	 */
	public function list_watermarks(): array {
		return $this->request( 'GET', '/watermarks' );
	}

	/**
	 * GET /presets — list render presets for the API key owner.
	 *
	 * @return array{ok:bool,status:int,body?:array<int,array<string,mixed>>,error?:string,headers?:array<string,string>}
	 */
	public function list_render_presets(): array {
		return $this->request( 'GET', '/presets' );
	}

	/**
	 * GET /backgrounds/stock — curated stock gallery.
	 *
	 * @param array<string, string|int> $query Query args (category, q, page, page_size).
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function list_stock_backgrounds( array $query = array() ): array {
		$path = '/backgrounds/stock';
		if ( $query ) {
			$path .= '?' . http_build_query( $query );
		}
		return $this->request( 'GET', $path );
	}

	/**
	 * POST /jobs with multipart image bytes.
	 *
	 * @param string $filename    Filename for multipart.
	 * @param string $bytes       File contents.
	 * @param string $webhook_url Optional per-job webhook callback URL.
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function create_job( string $filename, string $bytes, string $webhook_url = '' ): array {
		$boundary = 'bgremove-' . wp_generate_password( 16, false );
		$fields   = array();
		if ( '' !== $webhook_url ) {
			$fields['webhook_url'] = $webhook_url;
		}
		$body = $this->build_multipart(
			$boundary,
			$fields,
			array(
				'image_file' => array(
					'filename' => $filename,
					'contents' => $bytes,
					'mime'     => $this->guess_mime( $filename ),
				),
			)
		);

		return $this->request(
			'POST',
			'/jobs',
			array(
				'body'    => $body,
				'headers' => array(
					'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
				),
			)
		);
	}

	/**
	 * POST /feedback — bug report / idea from the plugin settings page.
	 *
	 * @param string               $message Message body.
	 * @param string               $type    bug|idea|question|other.
	 * @param array<string, mixed> $tech    Optional technical details.
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function post_feedback( string $message, string $type = 'bug', array $tech = array() ): array {
		$payload = array(
			'type'    => $type,
			'message' => $message,
			'tech'    => $tech,
		);
		return $this->request(
			'POST',
			'/feedback',
			array(
				'body'    => wp_json_encode( $payload ),
				'headers' => array(
					'Content-Type' => 'application/json',
				),
			)
		);
	}

	/**
	 * PUT /webhook — register callback URL; optionally rotate signing secret.
	 *
	 * @param string $url            Callback URL (empty clears default URL).
	 * @param bool   $rotate_secret  Force mint a new secret.
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function put_webhook( string $url, bool $rotate_secret = true ): array {
		$payload = array(
			'url'           => $url,
			'rotate_secret' => $rotate_secret,
		);
		return $this->request(
			'PUT',
			'/webhook',
			array(
				'body'    => wp_json_encode( $payload ),
				'headers' => array(
					'Content-Type' => 'application/json',
				),
			)
		);
	}

	/**
	 * GET /webhook.
	 *
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function get_webhook(): array {
		return $this->request( 'GET', '/webhook' );
	}

	/**
	 * POST /webhook/test — ask the API to deliver a signed ping (synchronous result).
	 *
	 * @param string $url Optional callback URL override.
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function test_webhook( string $url = '' ): array {
		$payload = array();
		if ( '' !== $url ) {
			$payload['url'] = $url;
		}
		return $this->request(
			'POST',
			'/webhook/test',
			array(
				'body'    => wp_json_encode( $payload ),
				'headers' => array(
					'Content-Type' => 'application/json',
				),
			)
		);
	}

	/**
	 * GET /jobs/{id}.
	 *
	 * @param string $job_id Job UUID.
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function get_job( string $job_id ): array {
		return $this->request( 'GET', '/jobs/' . rawurlencode( $job_id ) );
	}

	/**
	 * POST /jobs/{id}/generate — AI scene (optional seed 0…2^32−1).
	 *
	 * @param string               $job_id Job UUID.
	 * @param string               $prompt Scene prompt.
	 * @param string               $engine studio|express.
	 * @param int|null             $seed   Optional locked seed.
	 * @return array{ok:bool,status:int,body?:array<string,mixed>,error?:string,headers?:array<string,string>}
	 */
	public function generate_ai( string $job_id, string $prompt, string $engine = 'studio', ?int $seed = null ): array {
		$body = array(
			'prompt' => $prompt,
			'engine' => $engine,
		);
		if ( null !== $seed ) {
			$body['seed'] = $seed;
		}
		return $this->request(
			'POST',
			'/jobs/' . rawurlencode( $job_id ) . '/generate',
			array(
				'body'    => wp_json_encode( $body ),
				'headers' => array(
					'Content-Type' => 'application/json',
				),
			)
		);
	}

	/**
	 * GET /jobs/{id}/result — returns raw image bytes on success.
	 *
	 * @param string               $job_id Job UUID.
	 * @param array<string, mixed> $params Render query params (size, format, bg, …).
	 * @return array{ok:bool,status:int,body?:string,error?:string,headers?:array<string,string>,json?:array<string,mixed>}
	 */
	public function get_result( string $job_id, array $params = array() ): array {
		$query = array();
		foreach ( $params as $key => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$query[ (string) $key ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		}
		if ( empty( $query['size'] ) ) {
			$query['size'] = 'preview';
		}
		if ( empty( $query['format'] ) ) {
			$query['format'] = 'png';
		}

		$path = '/jobs/' . rawurlencode( $job_id ) . '/result?' . http_build_query( $query, '', '&' );
		return $this->request( 'GET', $path, array( 'raw' => true ) );
	}

	/**
	 * POST /jobs/{id}/render — multipart options + optional bg_image / watermark_image_file.
	 *
	 * @param string               $job_id      Job UUID.
	 * @param array<string, mixed> $params      Render fields.
	 * @param string|null          $bg_filename Background filename.
	 * @param string|null          $bg_bytes    Background image bytes.
	 * @param string|null          $wm_filename Watermark image filename.
	 * @param string|null          $wm_bytes    Watermark image bytes.
	 * @return array{ok:bool,status:int,body?:string,error?:string,headers?:array<string,string>,json?:array<string,mixed>}
	 */
	public function render_job(
		string $job_id,
		array $params,
		?string $bg_filename = null,
		?string $bg_bytes = null,
		?string $wm_filename = null,
		?string $wm_bytes = null
	): array {
		$boundary = 'bgremove-' . wp_generate_password( 16, false );
		$fields   = array();
		foreach ( $params as $key => $value ) {
			if ( null === $value || '' === $value ) {
				continue;
			}
			$fields[ (string) $key ] = is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value;
		}
		$files = array();
		if ( null !== $bg_bytes && '' !== $bg_bytes ) {
			$name              = $bg_filename ? $bg_filename : 'background.png';
			$files['bg_image'] = array(
				'filename' => $name,
				'contents' => $bg_bytes,
				'mime'     => $this->guess_mime( $name ),
			);
		}
		if ( null !== $wm_bytes && '' !== $wm_bytes ) {
			$name                          = $wm_filename ? $wm_filename : 'watermark.png';
			$files['watermark_image_file'] = array(
				'filename' => $name,
				'contents' => $wm_bytes,
				'mime'     => $this->guess_mime( $name ),
			);
		}
		$body = $this->build_multipart( $boundary, $fields, $files );
		return $this->request(
			'POST',
			'/jobs/' . rawurlencode( $job_id ) . '/render',
			array(
				'body'    => $body,
				'raw'     => true,
				'headers' => array(
					'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
				),
			)
		);
	}

	/**
	 * Low-level request helper.
	 *
	 * @param string               $method GET|POST.
	 * @param string               $path   Path under base URL.
	 * @param array<string, mixed> $args   Extra wp_remote args + raw flag.
	 * @return array{ok:bool,status:int,body?:mixed,error?:string,headers?:array<string,string>,json?:array<string,mixed>}
	 */
	public function request( string $method, string $path, array $args = array() ): array {
		if ( '' === $this->api_key ) {
			return array(
				'ok'     => false,
				'status' => 0,
				'error'  => 'missing_api_key',
			);
		}

		$url     = $this->base_url . $path;
		$raw     = ! empty( $args['raw'] );
		$headers = array_merge(
			array(
				'Authorization'     => 'Bearer ' . $this->api_key,
				'Accept'            => $raw ? '*/*' : 'application/json',
				'User-Agent'        => 'bgremove-for-woocommerce/' . BGREMOVE_VERSION,
				'X-Bgremove-Client' => 'woocommerce/' . BGREMOVE_VERSION,
			),
			isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array()
		);

		$remote_args = array(
			'method'  => strtoupper( $method ),
			'timeout' => $this->timeout,
			'headers' => $headers,
		);
		if ( isset( $args['body'] ) ) {
			$remote_args['body'] = $args['body'];
		}

		$response = wp_remote_request( $url, $remote_args );
		if ( is_wp_error( $response ) ) {
			Bgremove_Logger::error(
				'HTTP request failed',
				array(
					'path'  => $path,
					'error' => $response->get_error_message(),
				)
			);
			return array(
				'ok'     => false,
				'status' => 0,
				'error'  => $response->get_error_message(),
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$headers = $this->normalize_headers( wp_remote_retrieve_headers( $response ) );
		$body    = (string) wp_remote_retrieve_body( $response );

		$result = array(
			'ok'      => $status >= 200 && $status < 300,
			'status'  => $status,
			'headers' => $headers,
		);

		if ( $raw && $result['ok'] ) {
			$result['body'] = $body;
			return $result;
		}

		$decoded = json_decode( $body, true );
		if ( is_array( $decoded ) ) {
			$result['body'] = $decoded;
			if ( $raw ) {
				$result['json'] = $decoded;
			}
		} elseif ( $raw ) {
			$result['body'] = $body;
		} else {
			$result['body']  = array();
			$result['error'] = 'invalid_json';
			$result['ok']    = false;
		}

		if ( ! $result['ok'] && empty( $result['error'] ) ) {
			$result['error'] = $this->extract_error_code( $result['body'] ?? array() );
		}

		return $result;
	}

	/**
	 * Retry-After seconds from response headers (default 5).
	 *
	 * @param array<string, string> $headers          Headers.
	 * @param int                   $fallback_seconds Fallback seconds.
	 */
	public static function retry_after_seconds( array $headers, int $fallback_seconds = 5 ): int {
		foreach ( array( 'retry-after', 'Retry-After' ) as $key ) {
			if ( isset( $headers[ $key ] ) && is_numeric( $headers[ $key ] ) ) {
				return max( 1, (int) $headers[ $key ] );
			}
		}
		return max( 1, $fallback_seconds );
	}

	/**
	 * Extract API error code from JSON body.
	 *
	 * @param array<string, mixed> $body Decoded JSON body.
	 */
	private function extract_error_code( array $body ): string {
		if ( isset( $body['errors'][0]['code'] ) && is_string( $body['errors'][0]['code'] ) ) {
			return $body['errors'][0]['code'];
		}
		return 'http_error';
	}

	/**
	 * Normalize wp_remote headers to a string map.
	 *
	 * @param mixed $headers Headers object/array.
	 * @return array<string, string>
	 */
	private function normalize_headers( $headers ): array {
		$out = array();
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		}
		if ( ! is_array( $headers ) ) {
			return $out;
		}
		foreach ( $headers as $k => $v ) {
			$out[ (string) $k ] = is_array( $v ) ? (string) end( $v ) : (string) $v;
		}
		return $out;
	}

	/**
	 * Build a multipart/form-data body.
	 *
	 * @param string                                                           $boundary Boundary.
	 * @param array<string,string>                                             $fields   Text fields.
	 * @param array<string,array{filename:string,contents:string,mime:string}> $files Files.
	 */
	private function build_multipart( string $boundary, array $fields, array $files ): string {
		$out = '';
		foreach ( $fields as $name => $value ) {
			$out .= "--{$boundary}\r\n";
			$out .= 'Content-Disposition: form-data; name="' . $name . "\"\r\n\r\n";
			$out .= $value . "\r\n";
		}
		foreach ( $files as $name => $file ) {
			$out .= "--{$boundary}\r\n";
			$out .= 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $file['filename'] . "\"\r\n";
			$out .= 'Content-Type: ' . $file['mime'] . "\r\n\r\n";
			$out .= $file['contents'] . "\r\n";
		}
		$out .= "--{$boundary}--\r\n";
		return $out;
	}

	/**
	 * Guess Content-Type from filename extension.
	 *
	 * @param string $filename Filename.
	 */
	private function guess_mime( string $filename ): string {
		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		return match ( $ext ) {
			'jpg', 'jpeg' => 'image/jpeg',
			'png' => 'image/png',
			'webp' => 'image/webp',
			'gif' => 'image/gif',
			default => 'application/octet-stream',
		};
	}
}
