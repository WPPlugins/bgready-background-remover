<?php
/**
 * Resolve global / product render options for the bgremove API.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Render_Options
 */
class Bgremove_Render_Options {

	public const META_USE_GLOBAL = '_bgremove_use_global';
	public const META_OPTIONS    = '_bgremove_options';

	public const AUTO_OFF              = 'off';
	public const AUTO_FEATURED         = 'featured';
	public const AUTO_FEATURED_GALLERY = 'featured_gallery';
	public const AUTO_ALL              = 'all';

	public const WM_MODE_NONE    = 'none';
	public const WM_MODE_PRESET  = 'preset';
	public const WM_MODE_CUSTOM  = 'custom';
	public const WM_MODE_INHERIT = 'inherit';

	public const WM_POSITIONS = array( 'tl', 'tc', 'tr', 'ml', 'c', 'mr', 'bl', 'bc', 'br' );
	public const WM_FONTS     = array( 'jakarta_regular', 'jakarta_bold', 'baskerville' );

	/**
	 * Default option values (global).
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'mode'                  => 'auto', // Legacy field; server ignores modes.
			'output'                => 'full',
			'background'            => 'transparent',
			'bg_color'              => 'ffffff',
			'bg_image_id'           => 0,
			'bg_stock'              => '',
			'render_preset'         => '',
			'canvas'                => 'original',
			'fit'                   => 'none',
			'margin'                => 8,
			'size_px'               => 1024,
			'shadow'                => 'none',
			'shadow_strength'       => 40,
			'format'                => 'png',
			'quality'               => 90,
			'wm_mode'               => self::WM_MODE_NONE,
			'wm_preset'             => 'default',
			'wm_kind'               => 'text',
			'wm_text'               => '',
			'wm_font'               => 'jakarta_bold',
			'wm_color'              => 'ffffff',
			'wm_image_id'           => 0,
			'wm_opacity'            => 60,
			'wm_scale'              => 18,
			'wm_position'           => 'br',
			'wm_margin'             => 3,
			'wm_rotation'           => 0,
			'wm_tile'               => false,
			'wm_tile_spacing'       => 50,
			'wm_tile_angle'         => -30,
			'wm_override_placement' => false,
			'wm_apply_featured'     => true,
			'wm_apply_gallery'      => true,
			'wm_apply_variation'    => true,
		);
	}

	/**
	 * Global options from WP options (sanitized).
	 *
	 * @return array<string, mixed>
	 */
	public static function global_options(): array {
		$defaults = self::defaults();
		$bg       = (string) get_option( Bgremove_Settings::OPTION_BACKGROUND, $defaults['background'] );
		// Legacy "custom" → "color".
		if ( 'custom' === $bg ) {
			$bg = 'color';
		}
		if ( ! in_array( $bg, array( 'transparent', 'white', 'color', 'image', 'stock' ), true ) ) {
			$bg = 'transparent';
		}

		$hex = ltrim( (string) get_option( Bgremove_Settings::OPTION_CUSTOM_HEX, $defaults['bg_color'] ), '#' );
		if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			$hex = 'ffffff';
		}

		$canvas = (string) get_option( Bgremove_Settings::OPTION_CANVAS, $defaults['canvas'] );
		if ( ! in_array( $canvas, array( 'original', 'square', '4:5', '3:4', '16:9' ), true ) ) {
			$canvas = 'original';
		}

		$fit = (string) get_option( Bgremove_Settings::OPTION_FIT, $defaults['fit'] );
		$fit = ( 'subject' === $fit || 'yes' === $fit ) ? 'subject' : 'none';

		$margin = (int) get_option( Bgremove_Settings::OPTION_MARGIN, $defaults['margin'] );
		$margin = max( 0, min( 30, $margin ) );

		$size_px = (int) get_option( Bgremove_Settings::OPTION_SIZE_PX, $defaults['size_px'] );
		if ( $size_px > 0 ) {
			$size_px = max( 64, min( 4000, $size_px ) );
		}

		$shadow = (string) get_option( Bgremove_Settings::OPTION_SHADOW, $defaults['shadow'] );
		$shadow = ( 'soft' === $shadow ) ? 'soft' : 'none';

		$strength = (int) get_option( Bgremove_Settings::OPTION_SHADOW_STRENGTH, $defaults['shadow_strength'] );
		$strength = max( 0, min( 100, $strength ) );

		$format = (string) get_option( Bgremove_Settings::OPTION_FORMAT, $defaults['format'] );
		if ( ! in_array( $format, array( 'png', 'jpg', 'webp' ), true ) ) {
			$format = 'png';
		}

		$quality = (int) get_option( Bgremove_Settings::OPTION_QUALITY, $defaults['quality'] );
		$quality = max( 1, min( 100, $quality ) );

		$output = (string) get_option( Bgremove_Settings::OPTION_OUTPUT, $defaults['output'] );
		if ( ! in_array( $output, array( 'preview', 'full' ), true ) ) {
			$output = 'full';
		}

		$wm = self::sanitize_watermark_fields(
			array(
				'wm_mode'               => get_option( Bgremove_Settings::OPTION_WM_MODE, $defaults['wm_mode'] ),
				'wm_preset'             => get_option( Bgremove_Settings::OPTION_WM_PRESET, $defaults['wm_preset'] ),
				'wm_kind'               => get_option( Bgremove_Settings::OPTION_WM_KIND, $defaults['wm_kind'] ),
				'wm_text'               => get_option( Bgremove_Settings::OPTION_WM_TEXT, $defaults['wm_text'] ),
				'wm_font'               => get_option( Bgremove_Settings::OPTION_WM_FONT, $defaults['wm_font'] ),
				'wm_color'              => get_option( Bgremove_Settings::OPTION_WM_COLOR, $defaults['wm_color'] ),
				'wm_image_id'           => get_option( Bgremove_Settings::OPTION_WM_IMAGE_ID, $defaults['wm_image_id'] ),
				'wm_opacity'            => get_option( Bgremove_Settings::OPTION_WM_OPACITY, $defaults['wm_opacity'] ),
				'wm_scale'              => get_option( Bgremove_Settings::OPTION_WM_SCALE, $defaults['wm_scale'] ),
				'wm_position'           => get_option( Bgremove_Settings::OPTION_WM_POSITION, $defaults['wm_position'] ),
				'wm_margin'             => get_option( Bgremove_Settings::OPTION_WM_MARGIN, $defaults['wm_margin'] ),
				'wm_rotation'           => get_option( Bgremove_Settings::OPTION_WM_ROTATION, $defaults['wm_rotation'] ),
				'wm_tile'               => get_option( Bgremove_Settings::OPTION_WM_TILE, $defaults['wm_tile'] ? 'yes' : 'no' ),
				'wm_tile_spacing'       => get_option( Bgremove_Settings::OPTION_WM_TILE_SPACING, $defaults['wm_tile_spacing'] ),
				'wm_tile_angle'         => get_option( Bgremove_Settings::OPTION_WM_TILE_ANGLE, $defaults['wm_tile_angle'] ),
				'wm_override_placement' => get_option( Bgremove_Settings::OPTION_WM_OVERRIDE_PLACEMENT, 'no' ),
				'wm_apply_featured'     => get_option( Bgremove_Settings::OPTION_WM_APPLY_FEATURED, 'yes' ),
				'wm_apply_gallery'      => get_option( Bgremove_Settings::OPTION_WM_APPLY_GALLERY, 'yes' ),
				'wm_apply_variation'    => get_option( Bgremove_Settings::OPTION_WM_APPLY_VARIATION, 'yes' ),
			),
			false
		);

		return array_merge(
			array(
				'mode'            => 'auto',
				'output'          => $output,
				'background'      => $bg,
				'bg_color'        => strtolower( $hex ),
				'bg_image_id'     => absint( get_option( Bgremove_Settings::OPTION_BG_IMAGE_ID, 0 ) ),
				'bg_stock'        => sanitize_title( (string) get_option( Bgremove_Settings::OPTION_BG_STOCK, '' ) ),
				'render_preset'   => sanitize_text_field( (string) get_option( Bgremove_Settings::OPTION_RENDER_PRESET, '' ) ),
				'canvas'          => $canvas,
				'fit'             => $fit,
				'margin'          => $margin,
				'size_px'         => $size_px,
				'shadow'          => $shadow,
				'shadow_strength' => $strength,
				'format'          => $format,
				'quality'         => $quality,
			),
			$wm
		);
	}

	/**
	 * Whether the product uses global settings.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function product_uses_global( int $product_id ): bool {
		if ( $product_id <= 0 ) {
			return true;
		}
		$flag = get_post_meta( $product_id, self::META_USE_GLOBAL, true );
		return '' === $flag || 'yes' === $flag;
	}

	/**
	 * Raw product override map (may be partial).
	 *
	 * @param int $product_id Product ID.
	 * @return array<string, mixed>
	 */
	public static function product_overrides( int $product_id ): array {
		if ( $product_id <= 0 ) {
			return array();
		}
		$raw = get_post_meta( $product_id, self::META_OPTIONS, true );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Resolved options for a product (product overrides beat global).
	 *
	 * @param int $product_id Product ID (0 = global only).
	 * @return array<string, mixed>
	 */
	public static function for_product( int $product_id = 0 ): array {
		$opts = self::global_options();
		if ( $product_id <= 0 || self::product_uses_global( $product_id ) ) {
			return $opts;
		}
		$over = self::sanitize_options_array( self::product_overrides( $product_id ), true );
		foreach ( $over as $key => $value ) {
			if ( ! array_key_exists( $key, $opts ) || null === $value || '' === $value ) {
				continue;
			}
			$opts[ $key ] = $value;
		}
		// Watermark inherit: restore global watermark fields.
		if ( self::WM_MODE_INHERIT === (string) ( $over['wm_mode'] ?? self::WM_MODE_INHERIT ) ) {
			$global = self::global_options();
			foreach ( array_keys( self::watermark_defaults() ) as $wm_key ) {
				$opts[ $wm_key ] = $global[ $wm_key ];
			}
		}
		return $opts;
	}

	/**
	 * Watermark-related default keys.
	 *
	 * @return array<string, mixed>
	 */
	public static function watermark_defaults(): array {
		$d   = self::defaults();
		$out = array();
		foreach ( $d as $key => $value ) {
			if ( str_starts_with( (string) $key, 'wm_' ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * Sanitize watermark fields from a raw map.
	 *
	 * @param array<string, mixed> $raw           Raw.
	 * @param bool                 $allow_inherit Allow product inherit mode.
	 * @return array<string, mixed>
	 */
	public static function sanitize_watermark_fields( array $raw, bool $allow_inherit = false ): array {
		$defaults = self::watermark_defaults();
		$out      = $defaults;

		$modes = array( self::WM_MODE_NONE, self::WM_MODE_PRESET, self::WM_MODE_CUSTOM );
		if ( $allow_inherit ) {
			$modes[] = self::WM_MODE_INHERIT;
		}
		if ( isset( $raw['wm_mode'] ) && in_array( (string) $raw['wm_mode'], $modes, true ) ) {
			$out['wm_mode'] = (string) $raw['wm_mode'];
		} elseif ( $allow_inherit ) {
			$out['wm_mode'] = self::WM_MODE_INHERIT;
		}

		if ( isset( $raw['wm_preset'] ) ) {
			$preset = sanitize_text_field( (string) $raw['wm_preset'] );
			if ( 'default' === $preset || (bool) preg_match( '/^[0-9a-fA-F-]{8,64}$/', $preset ) ) {
				$out['wm_preset'] = $preset;
			}
		}

		if ( isset( $raw['wm_kind'] ) && in_array( (string) $raw['wm_kind'], array( 'image', 'text' ), true ) ) {
			$out['wm_kind'] = (string) $raw['wm_kind'];
		}

		if ( isset( $raw['wm_text'] ) ) {
			$text           = sanitize_text_field( (string) $raw['wm_text'] );
			$out['wm_text'] = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 60 ) : substr( $text, 0, 60 );
		}

		if ( isset( $raw['wm_font'] ) && in_array( (string) $raw['wm_font'], self::WM_FONTS, true ) ) {
			$out['wm_font'] = (string) $raw['wm_font'];
		}

		if ( isset( $raw['wm_color'] ) ) {
			$hex = ltrim( (string) $raw['wm_color'], '#' );
			if ( preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
				$out['wm_color'] = strtolower( $hex );
			}
		}

		if ( isset( $raw['wm_image_id'] ) ) {
			$out['wm_image_id'] = absint( $raw['wm_image_id'] );
		}

		if ( isset( $raw['wm_opacity'] ) && is_numeric( $raw['wm_opacity'] ) ) {
			$out['wm_opacity'] = max( 5, min( 100, (int) $raw['wm_opacity'] ) );
		}
		if ( isset( $raw['wm_scale'] ) && is_numeric( $raw['wm_scale'] ) ) {
			$out['wm_scale'] = max( 3, min( 60, (int) $raw['wm_scale'] ) );
		}
		if ( isset( $raw['wm_position'] ) && in_array( (string) $raw['wm_position'], self::WM_POSITIONS, true ) ) {
			$out['wm_position'] = (string) $raw['wm_position'];
		}
		if ( isset( $raw['wm_margin'] ) && is_numeric( $raw['wm_margin'] ) ) {
			$out['wm_margin'] = max( 0, min( 20, (int) $raw['wm_margin'] ) );
		}
		if ( isset( $raw['wm_rotation'] ) && is_numeric( $raw['wm_rotation'] ) ) {
			$out['wm_rotation'] = max( -45, min( 45, (int) $raw['wm_rotation'] ) );
		}

		$out['wm_tile']               = self::truthy( $raw['wm_tile'] ?? $defaults['wm_tile'] );
		$out['wm_override_placement'] = self::truthy( $raw['wm_override_placement'] ?? false );

		if ( isset( $raw['wm_tile_spacing'] ) && is_numeric( $raw['wm_tile_spacing'] ) ) {
			$out['wm_tile_spacing'] = max( 10, min( 200, (int) $raw['wm_tile_spacing'] ) );
		}
		if ( isset( $raw['wm_tile_angle'] ) && is_numeric( $raw['wm_tile_angle'] ) ) {
			$out['wm_tile_angle'] = max( -45, min( 45, (int) $raw['wm_tile_angle'] ) );
		}

		$out['wm_apply_featured']  = self::truthy( $raw['wm_apply_featured'] ?? true );
		$out['wm_apply_gallery']   = self::truthy( $raw['wm_apply_gallery'] ?? true );
		$out['wm_apply_variation'] = self::truthy( $raw['wm_apply_variation'] ?? true );

		return $out;
	}

	/**
	 * Coerce checkbox / bool-ish values.
	 *
	 * @param mixed $value Raw.
	 */
	private static function truthy( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		$v = strtolower( (string) $value );
		return in_array( $v, array( '1', 'yes', 'true', 'on' ), true );
	}

	/**
	 * Sanitize a partial/full options array (e.g. from POST).
	 *
	 * @param array<string, mixed> $raw           Raw.
	 * @param bool                 $allow_inherit Allow watermark inherit (product).
	 * @return array<string, mixed>
	 */
	public static function sanitize_options_array( array $raw, bool $allow_inherit = true ): array {
		$out = array();
		if ( isset( $raw['mode'] ) && in_array( (string) $raw['mode'], array( 'auto', 'product', 'portrait' ), true ) ) {
			$out['mode'] = (string) $raw['mode'];
		}
		if ( isset( $raw['output'] ) && in_array( (string) $raw['output'], array( 'preview', 'full' ), true ) ) {
			$out['output'] = (string) $raw['output'];
		}
		if ( isset( $raw['background'] ) ) {
			$bg = (string) $raw['background'];
			if ( 'custom' === $bg ) {
				$bg = 'color';
			}
			if ( in_array( $bg, array( 'transparent', 'white', 'color', 'image', 'stock' ), true ) ) {
				$out['background'] = $bg;
			}
		}
		if ( isset( $raw['bg_color'] ) ) {
			$hex = ltrim( (string) $raw['bg_color'], '#' );
			if ( preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
				$out['bg_color'] = strtolower( $hex );
			}
		}
		if ( isset( $raw['bg_image_id'] ) ) {
			$out['bg_image_id'] = absint( $raw['bg_image_id'] );
		}
		if ( isset( $raw['bg_stock'] ) ) {
			$out['bg_stock'] = sanitize_title( (string) $raw['bg_stock'] );
		}
		if ( isset( $raw['render_preset'] ) ) {
			$out['render_preset'] = sanitize_text_field( (string) $raw['render_preset'] );
		}
		if ( isset( $raw['canvas'] ) && in_array( (string) $raw['canvas'], array( 'original', 'square', '4:5', '3:4', '16:9' ), true ) ) {
			$out['canvas'] = (string) $raw['canvas'];
		}
		if ( isset( $raw['fit'] ) ) {
			$fit        = (string) $raw['fit'];
			$out['fit'] = ( 'subject' === $fit || 'yes' === $fit || '1' === $fit ) ? 'subject' : 'none';
		}
		if ( isset( $raw['margin'] ) && is_numeric( $raw['margin'] ) ) {
			$out['margin'] = max( 0, min( 30, (int) $raw['margin'] ) );
		}
		if ( isset( $raw['size_px'] ) && is_numeric( $raw['size_px'] ) ) {
			$px             = (int) $raw['size_px'];
			$out['size_px'] = $px > 0 ? max( 64, min( 4000, $px ) ) : 0;
		}
		if ( isset( $raw['shadow'] ) ) {
			$out['shadow'] = ( 'soft' === (string) $raw['shadow'] ) ? 'soft' : 'none';
		}
		if ( isset( $raw['shadow_strength'] ) && is_numeric( $raw['shadow_strength'] ) ) {
			$out['shadow_strength'] = max( 0, min( 100, (int) $raw['shadow_strength'] ) );
		}
		if ( isset( $raw['format'] ) && in_array( (string) $raw['format'], array( 'png', 'jpg', 'webp' ), true ) ) {
			$out['format'] = (string) $raw['format'];
		}
		if ( isset( $raw['quality'] ) && is_numeric( $raw['quality'] ) ) {
			$out['quality'] = max( 1, min( 100, (int) $raw['quality'] ) );
		}

		$wm_keys = array_keys( self::watermark_defaults() );
		$has_wm  = false;
		foreach ( $wm_keys as $wk ) {
			if ( array_key_exists( $wk, $raw ) ) {
				$has_wm = true;
				break;
			}
		}
		if ( $has_wm ) {
			$wm = self::sanitize_watermark_fields( $raw, $allow_inherit );
			foreach ( $wm as $wk => $wv ) {
				if ( array_key_exists( $wk, $raw ) || 'wm_mode' === $wk ) {
					$out[ $wk ] = $wv;
				}
			}
			// Always persist full watermark block when any wm field present.
			$out = array_merge( $out, $wm );
		}

		return $out;
	}

	/**
	 * Persist product override flag + options.
	 *
	 * @param int                  $product_id Product.
	 * @param bool                 $use_global Use global.
	 * @param array<string, mixed> $options    Overrides when not global.
	 */
	public static function save_product_options( int $product_id, bool $use_global, array $options = array() ): void {
		if ( $product_id <= 0 ) {
			return;
		}
		update_post_meta( $product_id, self::META_USE_GLOBAL, $use_global ? 'yes' : 'no' );
		if ( $use_global ) {
			delete_post_meta( $product_id, self::META_OPTIONS );
			return;
		}
		update_post_meta( $product_id, self::META_OPTIONS, self::sanitize_options_array( $options, true ) );
	}

	/**
	 * SHA-256 of resolved options (idempotency).
	 *
	 * @param int $product_id Product context.
	 */
	public static function settings_hash( int $product_id = 0 ): string {
		$opts = self::for_product( $product_id );
		$api  = self::to_api_params( $opts );
		$raw  = wp_json_encode(
			array(
				'api'      => $api,
				'bg_image' => (int) $opts['bg_image_id'],
				'wm_image' => (int) $opts['wm_image_id'],
				'wm_scope' => array(
					'featured'  => ! empty( $opts['wm_apply_featured'] ),
					'gallery'   => ! empty( $opts['wm_apply_gallery'] ),
					'variation' => ! empty( $opts['wm_apply_variation'] ),
				),
			)
		);
		return hash( 'sha256', (string) $raw );
	}

	/**
	 * Whether watermark params should be sent for a product image slot.
	 *
	 * @param array<string, mixed> $opts Resolved options.
	 * @param string               $slot featured|gallery|variation.
	 */
	public static function watermark_applies_to_slot( array $opts, string $slot ): bool {
		$mode = (string) ( $opts['wm_mode'] ?? self::WM_MODE_NONE );
		if ( self::WM_MODE_NONE === $mode || self::WM_MODE_INHERIT === $mode || '' === $mode ) {
			return false;
		}
		if ( 'gallery' === $slot ) {
			return ! empty( $opts['wm_apply_gallery'] );
		}
		if ( 'variation' === $slot ) {
			return ! empty( $opts['wm_apply_variation'] );
		}
		return ! empty( $opts['wm_apply_featured'] );
	}

	/**
	 * Map UI options → API query/body fields for GET /result or POST /render.
	 *
	 * Does not include multipart `watermark_image_file` — the job processor attaches that.
	 *
	 * @param array<string, mixed> $opts Resolved options.
	 * @return array<string, string|int>
	 */
	public static function to_api_params( array $opts ): array {
		$preset  = sanitize_text_field( (string) ( $opts['render_preset'] ?? '' ) );
		$output  = (string) ( $opts['output'] ?? 'full' );
		$size_px = (int) ( $opts['size_px'] ?? 0 );
		if ( 'preview' === $output ) {
			$size = 'preview';
		} elseif ( $size_px > 0 ) {
			$size = (string) $size_px;
		} else {
			$size = 'full';
		}
		$format = (string) ( $opts['format'] ?? 'png' );

		// Named render preset: send preset=id (+ size/format overrides).
		if ( '' !== $preset ) {
			$params = array(
				'preset' => $preset,
				'size'   => $size,
				'format' => $format,
			);
			$params = array_merge( $params, self::watermark_api_params( $opts ) );
			return $params;
		}

		$bg_ui = (string) ( $opts['background'] ?? 'transparent' );
		$bg    = 'transparent';
		$color = null;
		if ( 'white' === $bg_ui ) {
			$bg    = 'color';
			$color = 'ffffff';
		} elseif ( 'color' === $bg_ui ) {
			$bg    = 'color';
			$color = (string) ( $opts['bg_color'] ?? 'ffffff' );
		} elseif ( 'image' === $bg_ui ) {
			$bg = 'image';
		} elseif ( 'stock' === $bg_ui ) {
			$bg = 'image';
		}

		if ( 'transparent' === $bg && 'jpg' === $format ) {
			// JPG cannot be transparent — force white fill (API does the same).
			$bg    = 'color';
			$color = 'ffffff';
		}

		$params = array(
			'size'            => $size,
			'format'          => $format,
			'bg'              => $bg,
			'canvas'          => (string) ( $opts['canvas'] ?? 'original' ),
			'fit'             => (string) ( $opts['fit'] ?? 'none' ),
			'margin'          => (int) ( $opts['margin'] ?? 8 ),
			'shadow'          => (string) ( $opts['shadow'] ?? 'none' ),
			'shadow_strength' => (int) ( $opts['shadow_strength'] ?? 40 ),
			'quality'         => (int) ( $opts['quality'] ?? 90 ),
		);
		if ( null !== $color ) {
			$params['bg_color'] = $color;
		}
		if ( 'stock' === $bg_ui ) {
			$slug = sanitize_title( (string) ( $opts['bg_stock'] ?? '' ) );
			if ( '' !== $slug ) {
				$params['bg_stock'] = $slug;
			}
		}

		$params = array_merge( $params, self::watermark_api_params( $opts ) );
		return $params;
	}

	/**
	 * Build watermark_* / watermark API fields from resolved options.
	 *
	 * Inline fields override preset when both are given (API rule).
	 *
	 * @param array<string, mixed> $opts Options.
	 * @return array<string, string|int>
	 */
	public static function watermark_api_params( array $opts ): array {
		$mode = (string) ( $opts['wm_mode'] ?? self::WM_MODE_NONE );
		if ( self::WM_MODE_INHERIT === $mode || self::WM_MODE_NONE === $mode || '' === $mode ) {
			return array( 'watermark' => 'none' );
		}

		$placement = array(
			'watermark_opacity'      => (int) ( $opts['wm_opacity'] ?? 60 ),
			'watermark_scale'        => (int) ( $opts['wm_scale'] ?? 18 ),
			'watermark_position'     => (string) ( $opts['wm_position'] ?? 'br' ),
			'watermark_margin'       => (int) ( $opts['wm_margin'] ?? 3 ),
			'watermark_rotation'     => (int) ( $opts['wm_rotation'] ?? 0 ),
			'watermark_tile'         => ! empty( $opts['wm_tile'] ) ? '1' : '0',
			'watermark_tile_spacing' => (int) ( $opts['wm_tile_spacing'] ?? 50 ),
			'watermark_tile_angle'   => (int) ( $opts['wm_tile_angle'] ?? -30 ),
		);

		if ( self::WM_MODE_PRESET === $mode ) {
			$preset = (string) ( $opts['wm_preset'] ?? 'default' );
			if ( '' === $preset ) {
				$preset = 'default';
			}
			$params = array( 'watermark' => $preset );
			if ( ! empty( $opts['wm_override_placement'] ) ) {
				$params = array_merge( $params, $placement );
			}
			return $params;
		}

		// Custom: always send inline watermark_* (image file attached by job processor).
		$params = $placement;
		$kind   = (string) ( $opts['wm_kind'] ?? 'text' );
		if ( 'image' !== $kind ) {
			$text = (string) ( $opts['wm_text'] ?? '' );
			if ( '' !== $text ) {
				$params['watermark_text'] = $text;
			}
			$params['watermark_font']  = (string) ( $opts['wm_font'] ?? 'jakarta_bold' );
			$params['watermark_color'] = (string) ( $opts['wm_color'] ?? 'ffffff' );
		}
		return $params;
	}

	/**
	 * Whether resolved options need a multipart watermark_image_file.
	 *
	 * @param array<string, mixed> $opts Options.
	 */
	public static function needs_watermark_image_file( array $opts ): bool {
		return self::WM_MODE_CUSTOM === (string) ( $opts['wm_mode'] ?? '' )
			&& 'image' === (string) ( $opts['wm_kind'] ?? '' )
			&& (int) ( $opts['wm_image_id'] ?? 0 ) > 0;
	}

	/**
	 * Auto-process mode from settings.
	 *
	 * Default / invalid fallback is featured (not all) so fresh installs do not
	 * silently burn credits on gallery and variation images.
	 */
	public static function auto_process_mode(): string {
		$mode = (string) get_option( Bgremove_Settings::OPTION_AUTO_PROCESS, self::AUTO_FEATURED );
		return in_array( $mode, array( self::AUTO_OFF, self::AUTO_FEATURED, self::AUTO_FEATURED_GALLERY, self::AUTO_ALL ), true )
			? $mode
			: self::AUTO_FEATURED;
	}

	/**
	 * Whether a slot type should be auto-processed for the current mode.
	 *
	 * @param string $slot featured|gallery|variation.
	 */
	public static function auto_includes_slot( string $slot ): bool {
		$mode = self::auto_process_mode();
		if ( self::AUTO_OFF === $mode ) {
			return false;
		}
		if ( 'featured' === $slot ) {
			return true;
		}
		if ( 'gallery' === $slot ) {
			return in_array( $mode, array( self::AUTO_FEATURED_GALLERY, self::AUTO_ALL ), true );
		}
		if ( 'variation' === $slot ) {
			return self::AUTO_ALL === $mode;
		}
		return false;
	}
}
