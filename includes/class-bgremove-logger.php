<?php
/**
 * WooCommerce logger wrapper (source: bgremove). Never logs API keys.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Logger
 */
class Bgremove_Logger {

	public const SOURCE = 'bgremove';

	/**
	 * Write an info line.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context (sanitized).
	 */
	public static function info( string $message, array $context = array() ): void {
		self::log( 'info', $message, $context );
	}

	/**
	 * Write a warning line.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context (sanitized).
	 */
	public static function warning( string $message, array $context = array() ): void {
		self::log( 'warning', $message, $context );
	}

	/**
	 * Write an error line.
	 *
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context (sanitized).
	 */
	public static function error( string $message, array $context = array() ): void {
		self::log( 'error', $message, $context );
	}

	/**
	 * Write a log line via wc_get_logger.
	 *
	 * @param string               $level   Level.
	 * @param string               $message Message.
	 * @param array<string, mixed> $context Context.
	 */
	private static function log( string $level, string $message, array $context ): void {
		$context = self::sanitize_context( $context );
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, array_merge( array( 'source' => self::SOURCE ), $context ) );
			return;
		}
		// Fallback when WC logger is unavailable (unit tests).
		error_log( sprintf( '[bgremove][%s] %s %s', $level, $message, wp_json_encode( $context ) ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Strip secrets from context.
	 *
	 * @param array<string, mixed> $context Context.
	 * @return array<string, mixed>
	 */
	private static function sanitize_context( array $context ): array {
		$blocked = array( 'api_key', 'authorization', 'Authorization', 'X-Api-Key', 'secret', 'token' );
		foreach ( $blocked as $key ) {
			unset( $context[ $key ] );
		}
		foreach ( $context as $k => $v ) {
			if ( is_string( $v ) && preg_match( '/bgr_[A-Za-z0-9_\-]+/', $v ) ) {
				$context[ $k ] = '[redacted]';
			}
		}
		return $context;
	}
}
