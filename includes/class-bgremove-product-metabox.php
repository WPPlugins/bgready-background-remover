<?php
/**
 * Product edit screen meta box for featured + gallery + variations.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Bgremove_Product_Metabox
 */
class Bgremove_Product_Metabox {

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register' ) );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_meta' ), 20, 1 );
		add_action( 'wp_ajax_bgremove_remove_single', array( __CLASS__, 'ajax_remove_single' ) );
		add_action( 'wp_ajax_bgremove_use_as_product_image', array( __CLASS__, 'ajax_use_as_product_image' ) );
		add_action( 'wp_ajax_bgremove_process_now', array( __CLASS__, 'ajax_process_now' ) );
		add_action( 'wp_ajax_bgremove_reprocess', array( __CLASS__, 'ajax_reprocess' ) );
		add_action( 'wp_ajax_bgremove_restore_original', array( __CLASS__, 'ajax_restore_original' ) );
	}

	/**
	 * Register the meta box.
	 */
	public static function register(): void {
		add_meta_box(
			'bgremove_product',
			__( 'Background removal (bgready)', 'bgready-background-remover' ),
			array( __CLASS__, 'render' ),
			'product',
			'normal',
			'default'
		);
	}

	/**
	 * Render the product meta box.
	 *
	 * @param \WP_Post $post Product post.
	 */
	public static function render( $post ): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			return;
		}
		wp_nonce_field( 'bgremove_product_metabox', 'bgremove_metabox_nonce' );

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;
		if ( ! $product ) {
			echo '<p>' . esc_html__( 'Product not found.', 'bgready-background-remover' ) . '</p>';
			return;
		}

		$use_global = Bgremove_Render_Options::product_uses_global( (int) $post->ID );
		$opts       = Bgremove_Render_Options::for_product( (int) $post->ID );
		$over       = Bgremove_Render_Options::product_overrides( (int) $post->ID );

		echo '<div class="bgremove-metabox">';
		echo '<div class="bgremove-metabox-notices" aria-live="polite"></div>';
		echo '<p><label><input type="radio" name="bgremove_use_global" value="yes" ' . checked( $use_global, true, false ) . ' /> ';
		echo esc_html__( 'Use global settings', 'bgready-background-remover' ) . '</label><br />';
		echo '<label><input type="radio" name="bgremove_use_global" value="no" ' . checked( $use_global, false, false ) . ' /> ';
		echo esc_html__( 'Override settings for this product', 'bgready-background-remover' ) . '</label></p>';

		echo '<div class="bgremove-override-fields" style="' . ( $use_global ? 'display:none;' : '' ) . '">';
		self::render_override_fields( $opts, $over );
		echo '</div>';

		$slots = self::collect_slots( $product );
		if ( empty( $slots ) ) {
			echo '<p>' . esc_html__( 'No product images yet.', 'bgready-background-remover' ) . '</p>';
		} else {
			echo '<ul class="bgremove-image-list">';
			foreach ( $slots as $item ) {
				self::render_row( (int) $post->ID, $item );
			}
			echo '</ul>';
		}

		echo '<p class="bgremove-bulk-actions-row">';
		echo '<button type="button" class="button bgremove-process-now" data-product="' . esc_attr( (string) $post->ID ) . '">';
		echo esc_html__( 'Process now', 'bgready-background-remover' );
		echo '</button> ';
		echo '<button type="button" class="button bgremove-reprocess" data-product="' . esc_attr( (string) $post->ID ) . '">';
		echo esc_html__( 'Reprocess with these settings', 'bgready-background-remover' );
		echo '</button>';
		echo '</p>';
		echo '</div>';
	}

	/**
	 * Override option fields.
	 *
	 * @param array<string, mixed> $opts Effective options.
	 * @param array<string, mixed> $over Stored overrides.
	 */
	private static function render_override_fields( array $opts, array $over ): void {
		$val = static function ( string $key ) use ( $opts, $over ) {
			return array_key_exists( $key, $over ) ? $over[ $key ] : $opts[ $key ];
		};
		?>
		<?php
		$bg_image_id = (int) $val( 'bg_image_id' );
		$bg_thumb    = $bg_image_id ? wp_get_attachment_image_url( $bg_image_id, 'thumbnail' ) : '';
		?>
		<p>
			<label><?php echo esc_html__( 'Background', 'bgready-background-remover' ); ?>
				<select name="bgremove_options[background]" class="bgremove-bg-select">
					<option value="transparent" <?php selected( $val( 'background' ), 'transparent' ); ?>><?php echo esc_html__( 'Transparent', 'bgready-background-remover' ); ?></option>
					<option value="white" <?php selected( $val( 'background' ), 'white' ); ?>><?php echo esc_html__( 'White', 'bgready-background-remover' ); ?></option>
					<option value="color" <?php selected( $val( 'background' ), 'color' ); ?>><?php echo esc_html__( 'Colour', 'bgready-background-remover' ); ?></option>
					<option value="image" <?php selected( $val( 'background' ), 'image' ); ?>><?php echo esc_html__( 'Image', 'bgready-background-remover' ); ?></option>
				</select>
			</label>
			<input type="text" class="bgremove-color-picker" name="bgremove_options[bg_color]" value="#<?php echo esc_attr( (string) $val( 'bg_color' ) ); ?>" />
		</p>
		<p class="bgremove-row-bg-image-meta">
			<input type="hidden" name="bgremove_options[bg_image_id]" id="bgremove_meta_bg_image_id" value="<?php echo esc_attr( (string) $bg_image_id ); ?>" />
			<span id="bgremove-meta-bg-image-preview" class="bgremove-bg-image-preview">
				<?php if ( $bg_thumb ) : ?>
					<img src="<?php echo esc_url( $bg_thumb ); ?>" alt="" />
				<?php endif; ?>
			</span>
			<button type="button" class="button" id="bgremove-meta-pick-bg-image"><?php echo esc_html__( 'Choose background image', 'bgready-background-remover' ); ?></button>
			<button type="button" class="button" id="bgremove-meta-clear-bg-image"><?php echo esc_html__( 'Clear', 'bgready-background-remover' ); ?></button>
		</p>
		<p>
			<label><?php echo esc_html__( 'Canvas', 'bgready-background-remover' ); ?>
				<select name="bgremove_options[canvas]">
					<?php foreach ( array( 'original', 'square', '4:5', '3:4', '16:9' ) as $c ) : ?>
						<option value="<?php echo esc_attr( $c ); ?>" <?php selected( $val( 'canvas' ), $c ); ?>><?php echo esc_html( $c ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>
				<input type="checkbox" name="bgremove_options[fit]" value="subject" <?php checked( $val( 'fit' ), 'subject' ); ?> />
				<?php echo esc_html__( 'Fit to subject', 'bgready-background-remover' ); ?>
			</label>
			<label><?php echo esc_html__( 'Margin %', 'bgready-background-remover' ); ?>
				<input type="number" min="0" max="30" name="bgremove_options[margin]" value="<?php echo esc_attr( (string) (int) $val( 'margin' ) ); ?>" style="width:70px;" />
			</label>
		</p>
		<p>
			<label><?php echo esc_html__( 'Shadow', 'bgready-background-remover' ); ?>
				<select name="bgremove_options[shadow]">
					<option value="none" <?php selected( $val( 'shadow' ), 'none' ); ?>><?php echo esc_html__( 'Off', 'bgready-background-remover' ); ?></option>
					<option value="soft" <?php selected( $val( 'shadow' ), 'soft' ); ?>><?php echo esc_html__( 'Soft', 'bgready-background-remover' ); ?></option>
				</select>
			</label>
			<label><?php echo esc_html__( 'Strength', 'bgready-background-remover' ); ?>
				<input type="number" min="0" max="100" name="bgremove_options[shadow_strength]" value="<?php echo esc_attr( (string) (int) $val( 'shadow_strength' ) ); ?>" style="width:70px;" />
			</label>
		</p>
		<p>
			<label><?php echo esc_html__( 'Format', 'bgready-background-remover' ); ?>
				<select name="bgremove_options[format]">
					<?php foreach ( array( 'png', 'jpg', 'webp' ) as $f ) : ?>
						<option value="<?php echo esc_attr( $f ); ?>" <?php selected( $val( 'format' ), $f ); ?>><?php echo esc_html( strtoupper( $f ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><?php echo esc_html__( 'Quality', 'bgready-background-remover' ); ?>
				<input type="number" min="1" max="100" name="bgremove_options[quality]" value="<?php echo esc_attr( (string) (int) $val( 'quality' ) ); ?>" style="width:70px;" />
			</label>
			<label><?php echo esc_html__( 'Resolution', 'bgready-background-remover' ); ?>
				<select name="bgremove_options[output]">
					<option value="preview" <?php selected( $val( 'output' ), 'preview' ); ?>><?php echo esc_html__( 'Preview (free)', 'bgready-background-remover' ); ?></option>
					<option value="full" <?php selected( $val( 'output' ), 'full' ); ?>><?php echo esc_html__( 'Full (uses credits)', 'bgready-background-remover' ); ?></option>
				</select>
			</label>
			<label><?php echo esc_html__( 'Long side px', 'bgready-background-remover' ); ?>
				<input type="number" min="0" max="4000" name="bgremove_options[size_px]" value="<?php echo esc_attr( (string) (int) $val( 'size_px' ) ); ?>" style="width:90px;" />
			</label>
		</p>
		<?php
		// Matches API PREVIEW_MAX_PIXELS=250000 (~500×500 for square).
		echo '<p class="description">' . esc_html__( 'Preview: free, up to ~500×500 px; Full: original resolution, 1 credit per image', 'bgready-background-remover' ) . '</p>';

		self::render_watermark_override( $opts, $over );
	}

	/**
	 * Product watermark Inherit / None / Preset / Custom panel.
	 *
	 * @param array<string, mixed> $opts Effective options.
	 * @param array<string, mixed> $over Stored overrides.
	 */
	private static function render_watermark_override( array $opts, array $over ): void {
		$mode        = array_key_exists( 'wm_mode', $over ) ? (string) $over['wm_mode'] : Bgremove_Render_Options::WM_MODE_INHERIT;
		$val         = static function ( string $key ) use ( $opts, $over ) {
			return array_key_exists( $key, $over ) ? $over[ $key ] : $opts[ $key ];
		};
		$presets     = Bgremove_Settings::cached_watermarks_for_admin();
		$has_default = false;
		foreach ( $presets as $row ) {
			if ( ! empty( $row['is_default'] ) ) {
				$has_default = true;
				break;
			}
		}
		$img_id  = (int) $val( 'wm_image_id' );
		$img_url = $img_id ? wp_get_attachment_image_url( $img_id, 'thumbnail' ) : '';
		$panel   = array(
			'wm_mode'               => $mode,
			'wm_preset'             => (string) $val( 'wm_preset' ),
			'wm_kind'               => (string) $val( 'wm_kind' ),
			'wm_text'               => (string) $val( 'wm_text' ),
			'wm_font'               => (string) $val( 'wm_font' ),
			'wm_color'              => (string) $val( 'wm_color' ),
			'wm_image_id'           => $img_id,
			'wm_opacity'            => (int) $val( 'wm_opacity' ),
			'wm_scale'              => (int) $val( 'wm_scale' ),
			'wm_position'           => (string) $val( 'wm_position' ),
			'wm_margin'             => (int) $val( 'wm_margin' ),
			'wm_rotation'           => (int) $val( 'wm_rotation' ),
			'wm_tile'               => (bool) $val( 'wm_tile' ),
			'wm_tile_spacing'       => (int) $val( 'wm_tile_spacing' ),
			'wm_tile_angle'         => (int) $val( 'wm_tile_angle' ),
			'wm_override_placement' => (bool) $val( 'wm_override_placement' ),
			'wm_apply_featured'     => (bool) $val( 'wm_apply_featured' ),
			'wm_apply_gallery'      => (bool) $val( 'wm_apply_gallery' ),
			'wm_apply_variation'    => (bool) $val( 'wm_apply_variation' ),
		);
		?>
		<details class="bgremove-wm-metabox" <?php echo Bgremove_Render_Options::WM_MODE_INHERIT !== $mode ? 'open' : ''; ?>>
			<summary><?php echo esc_html__( 'Watermark', 'bgready-background-remover' ); ?></summary>
			<div class="bgremove-watermark-panel" data-context="product" data-has-default-watermark="<?php echo $has_default ? '1' : '0'; ?>">
				<p>
					<label><input type="radio" name="bgremove_options[wm_mode]" class="bgremove-wm-mode" value="inherit" <?php checked( $mode, 'inherit' ); ?> /> <?php echo esc_html__( 'Inherit', 'bgready-background-remover' ); ?></label><br />
					<label><input type="radio" name="bgremove_options[wm_mode]" class="bgremove-wm-mode" value="none" <?php checked( $mode, 'none' ); ?> /> <?php echo esc_html__( 'None', 'bgready-background-remover' ); ?></label><br />
					<label><input type="radio" name="bgremove_options[wm_mode]" class="bgremove-wm-mode" value="preset" <?php checked( $mode, 'preset' ); ?> /> <?php echo esc_html__( 'Preset', 'bgready-background-remover' ); ?></label><br />
					<label><input type="radio" name="bgremove_options[wm_mode]" class="bgremove-wm-mode" value="custom" <?php checked( $mode, 'custom' ); ?> /> <?php echo esc_html__( 'Custom', 'bgready-background-remover' ); ?></label>
				</p>
				<div class="bgremove-wm-preset-block" style="<?php echo 'preset' === $mode ? '' : 'display:none;'; ?>">
					<p>
						<label><?php echo esc_html__( 'Preset', 'bgready-background-remover' ); ?>
							<select name="bgremove_options[wm_preset]" class="bgremove-wm-preset">
								<option value="default" <?php selected( $panel['wm_preset'], 'default' ); ?> <?php disabled( ! $has_default ); ?>><?php echo esc_html__( 'Account default', 'bgready-background-remover' ); ?></option>
								<?php foreach ( $presets as $row ) : ?>
									<?php
									$pid = isset( $row['id'] ) ? (string) $row['id'] : '';
									if ( '' === $pid ) {
										continue;
									}
									?>
									<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( $panel['wm_preset'], $pid ); ?>><?php echo esc_html( (string) ( $row['name'] ?? $pid ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					</p>
					<p class="bgremove-wm-default-warning notice notice-warning inline" style="<?php echo ( 'preset' === $mode && ! $has_default ) ? '' : 'display:none;'; ?>">
						<?php echo esc_html__( 'No default watermark on your linked bgready account. Set one at bgready.com, choose a named preset, or use None / Custom. Jobs still complete without a watermark.', 'bgready-background-remover' ); ?>
					</p>
					<p>
						<label>
							<input type="checkbox" name="bgremove_options[wm_override_placement]" class="bgremove-wm-override-placement" value="yes" <?php checked( ! empty( $panel['wm_override_placement'] ) ); ?> />
							<?php echo esc_html__( 'Override placement', 'bgready-background-remover' ); ?>
						</label>
					</p>
				</div>
				<div class="bgremove-wm-custom-block" style="<?php echo 'custom' === $mode ? '' : 'display:none;'; ?>">
					<p>
						<label><?php echo esc_html__( 'Type', 'bgready-background-remover' ); ?>
							<select name="bgremove_options[wm_kind]" class="bgremove-wm-kind">
								<option value="text" <?php selected( $panel['wm_kind'], 'text' ); ?>><?php echo esc_html__( 'Text', 'bgready-background-remover' ); ?></option>
								<option value="image" <?php selected( $panel['wm_kind'], 'image' ); ?>><?php echo esc_html__( 'Image', 'bgready-background-remover' ); ?></option>
							</select>
						</label>
					</p>
					<div class="bgremove-wm-text-fields">
						<p>
							<label><?php echo esc_html__( 'Text', 'bgready-background-remover' ); ?>
								<input type="text" name="bgremove_options[wm_text]" class="bgremove-wm-text" maxlength="60" value="<?php echo esc_attr( $panel['wm_text'] ); ?>" />
							</label>
						</p>
						<p>
							<label><?php echo esc_html__( 'Font', 'bgready-background-remover' ); ?>
								<select name="bgremove_options[wm_font]" class="bgremove-wm-font">
									<option value="jakarta_regular" <?php selected( $panel['wm_font'], 'jakarta_regular' ); ?>><?php echo esc_html__( 'Plus Jakarta Sans', 'bgready-background-remover' ); ?></option>
									<option value="jakarta_bold" <?php selected( $panel['wm_font'], 'jakarta_bold' ); ?>><?php echo esc_html__( 'Plus Jakarta Sans Bold', 'bgready-background-remover' ); ?></option>
									<option value="baskerville" <?php selected( $panel['wm_font'], 'baskerville' ); ?>><?php echo esc_html__( 'Libre Baskerville', 'bgready-background-remover' ); ?></option>
								</select>
							</label>
							<input type="text" class="bgremove-color-picker bgremove-wm-color" name="bgremove_options[wm_color]" value="#<?php echo esc_attr( $panel['wm_color'] ); ?>" />
						</p>
					</div>
					<div class="bgremove-wm-image-fields" style="display:none;">
						<input type="hidden" name="bgremove_options[wm_image_id]" id="bgremove_meta_wm_image_id" class="bgremove-wm-image-id" value="<?php echo esc_attr( (string) $img_id ); ?>" />
						<span id="bgremove-meta-wm-image-preview" class="bgremove-bg-image-preview bgremove-wm-image-preview">
							<?php if ( $img_url ) : ?>
								<img src="<?php echo esc_url( $img_url ); ?>" alt="" />
							<?php endif; ?>
						</span>
						<button type="button" class="button" id="bgremove-meta-pick-wm-image"><?php echo esc_html__( 'Choose watermark image', 'bgready-background-remover' ); ?></button>
						<button type="button" class="button" id="bgremove-meta-clear-wm-image"><?php echo esc_html__( 'Clear', 'bgready-background-remover' ); ?></button>
					</div>
				</div>
				<div class="bgremove-wm-placement" style="<?php echo in_array( $mode, array( 'custom', 'preset' ), true ) ? '' : 'display:none;'; ?>">
					<?php self::render_placement_controls( $panel, 'product', 'bgremove_options' ); ?>
				</div>
				<p class="bgremove-wm-scope">
					<label><input type="checkbox" name="bgremove_options[wm_apply_featured]" value="yes" <?php checked( ! empty( $panel['wm_apply_featured'] ) ); ?> /> <?php echo esc_html__( 'Featured', 'bgready-background-remover' ); ?></label>
					<label><input type="checkbox" name="bgremove_options[wm_apply_gallery]" value="yes" <?php checked( ! empty( $panel['wm_apply_gallery'] ) ); ?> /> <?php echo esc_html__( 'Gallery', 'bgready-background-remover' ); ?></label>
					<label><input type="checkbox" name="bgremove_options[wm_apply_variation]" value="yes" <?php checked( ! empty( $panel['wm_apply_variation'] ) ); ?> /> <?php echo esc_html__( 'Variations', 'bgready-background-remover' ); ?></label>
				</p>
			</div>
		</details>
		<?php
	}

	/**
	 * Shared placement controls (settings + product meta).
	 *
	 * @param array<string, mixed> $opts        Options.
	 * @param string               $context     settings|product.
	 * @param string               $name_prefix Form name prefix for product.
	 */
	public static function render_placement_controls( array $opts, string $context = 'settings', string $name_prefix = '' ): void {
		$n      = static function ( string $field ) use ( $context, $name_prefix ): string {
			if ( 'product' === $context ) {
				return $name_prefix . '[' . $field . ']';
			}
			$map = array(
				'wm_opacity'      => Bgremove_Settings::OPTION_WM_OPACITY,
				'wm_scale'        => Bgremove_Settings::OPTION_WM_SCALE,
				'wm_position'     => Bgremove_Settings::OPTION_WM_POSITION,
				'wm_margin'       => Bgremove_Settings::OPTION_WM_MARGIN,
				'wm_rotation'     => Bgremove_Settings::OPTION_WM_ROTATION,
				'wm_tile'         => Bgremove_Settings::OPTION_WM_TILE,
				'wm_tile_spacing' => Bgremove_Settings::OPTION_WM_TILE_SPACING,
				'wm_tile_angle'   => Bgremove_Settings::OPTION_WM_TILE_ANGLE,
			);
			return $map[ $field ] ?? $field;
		};
		$pos    = (string) ( $opts['wm_position'] ?? 'br' );
		$labels = array(
			'tl' => __( 'Top left', 'bgready-background-remover' ),
			'tc' => __( 'Top centre', 'bgready-background-remover' ),
			'tr' => __( 'Top right', 'bgready-background-remover' ),
			'ml' => __( 'Middle left', 'bgready-background-remover' ),
			'c'  => __( 'Centre', 'bgready-background-remover' ),
			'mr' => __( 'Middle right', 'bgready-background-remover' ),
			'bl' => __( 'Bottom left', 'bgready-background-remover' ),
			'bc' => __( 'Bottom centre', 'bgready-background-remover' ),
			'br' => __( 'Bottom right', 'bgready-background-remover' ),
		);
		?>
		<div class="bgremove-wm-placement-fields">
			<p>
				<label><?php echo esc_html__( 'Opacity', 'bgready-background-remover' ); ?>
					<input type="number" min="5" max="100" class="bgremove-wm-opacity" name="<?php echo esc_attr( $n( 'wm_opacity' ) ); ?>" value="<?php echo esc_attr( (string) (int) $opts['wm_opacity'] ); ?>" style="width:70px;" />
				</label>
				<label><?php echo esc_html__( 'Size %', 'bgready-background-remover' ); ?>
					<input type="number" min="3" max="60" class="bgremove-wm-scale" name="<?php echo esc_attr( $n( 'wm_scale' ) ); ?>" value="<?php echo esc_attr( (string) (int) $opts['wm_scale'] ); ?>" style="width:70px;" />
				</label>
				<label><?php echo esc_html__( 'Margin %', 'bgready-background-remover' ); ?>
					<input type="number" min="0" max="20" class="bgremove-wm-margin" name="<?php echo esc_attr( $n( 'wm_margin' ) ); ?>" value="<?php echo esc_attr( (string) (int) $opts['wm_margin'] ); ?>" style="width:70px;" />
				</label>
				<label><?php echo esc_html__( 'Rotation °', 'bgready-background-remover' ); ?>
					<input type="number" min="-45" max="45" class="bgremove-wm-rotation" name="<?php echo esc_attr( $n( 'wm_rotation' ) ); ?>" value="<?php echo esc_attr( (string) (int) $opts['wm_rotation'] ); ?>" style="width:70px;" />
				</label>
			</p>
			<p>
				<span class="description"><?php echo esc_html__( 'Position', 'bgready-background-remover' ); ?></span>
				<div class="bgremove-wm-position-grid" role="radiogroup" aria-label="<?php echo esc_attr__( 'Watermark position', 'bgready-background-remover' ); ?>">
					<?php foreach ( Bgremove_Render_Options::WM_POSITIONS as $p ) : ?>
						<label class="bgremove-wm-pos-cell" title="<?php echo esc_attr( $labels[ $p ] ); ?>">
							<input type="radio" class="bgremove-wm-position" name="<?php echo esc_attr( $n( 'wm_position' ) ); ?>" value="<?php echo esc_attr( $p ); ?>" <?php checked( $pos, $p ); ?> />
							<span><?php echo esc_html( strtoupper( $p ) ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</p>
			<p>
				<label>
					<input type="checkbox" class="bgremove-wm-tile" name="<?php echo esc_attr( $n( 'wm_tile' ) ); ?>" value="yes" <?php checked( ! empty( $opts['wm_tile'] ) ); ?> />
					<?php echo esc_html__( 'Tile', 'bgready-background-remover' ); ?>
				</label>
				<label><?php echo esc_html__( 'Spacing %', 'bgready-background-remover' ); ?>
					<input type="number" min="10" max="200" class="bgremove-wm-tile-spacing" name="<?php echo esc_attr( $n( 'wm_tile_spacing' ) ); ?>" value="<?php echo esc_attr( (string) (int) $opts['wm_tile_spacing'] ); ?>" style="width:70px;" />
				</label>
				<label><?php echo esc_html__( 'Tile angle °', 'bgready-background-remover' ); ?>
					<input type="number" min="-45" max="45" class="bgremove-wm-tile-angle" name="<?php echo esc_attr( $n( 'wm_tile_angle' ) ); ?>" value="<?php echo esc_attr( (string) (int) $opts['wm_tile_angle'] ); ?>" style="width:70px;" />
				</label>
			</p>
		</div>
		<?php
	}

	/**
	 * Public wrapper for REST status polling.
	 *
	 * @param \WC_Product $product Product.
	 * @return list<array<string, mixed>>
	 */
	public static function collect_slots_public( $product ): array {
		return self::collect_slots( $product );
	}

	/**
	 * Collect featured / gallery / variation slots.
	 *
	 * @param \WC_Product $product Product.
	 * @return list<array<string, mixed>>
	 */
	private static function collect_slots( $product ): array {
		$slots = array();
		$fid   = (int) $product->get_image_id();
		if ( $fid > 0 ) {
			$slots[] = array(
				'id'           => $fid,
				'label'        => __( 'Featured image', 'bgready-background-remover' ),
				'type'         => 'featured',
				'index'        => 0,
				'variation_id' => 0,
			);
		}
		foreach ( $product->get_gallery_image_ids() as $i => $gid ) {
			$slots[] = array(
				'id'           => (int) $gid,
				'label'        => sprintf(
					/* translators: %d: gallery position (1-based) */
					__( 'Gallery #%d', 'bgready-background-remover' ),
					(int) $i + 1
				),
				'type'         => 'gallery',
				'index'        => (int) $i,
				'variation_id' => 0,
			);
		}
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $variation_id ) {
				$variation = wc_get_product( $variation_id );
				if ( ! $variation ) {
					continue;
				}
				$vid = (int) $variation->get_image_id();
				if ( $vid <= 0 ) {
					continue;
				}
				$slots[] = array(
					'id'           => $vid,
					'label'        => sprintf(
						/* translators: %s: variation name */
						__( 'Variation: %s', 'bgready-background-remover' ),
						$variation->get_name()
					),
					'type'         => 'variation',
					'index'        => 0,
					'variation_id' => (int) $variation_id,
				);
			}
		}
		return $slots;
	}

	/**
	 * Render one image row.
	 *
	 * @param int                  $product_id Product.
	 * @param array<string, mixed> $item       Slot.
	 */
	private static function render_row( int $product_id, array $item ): void {
		$attachment_id = (int) $item['id'];
		$display_id    = $attachment_id;
		$original_id   = $attachment_id;
		if ( Bgremove_Attachments::is_result( $attachment_id ) ) {
			$original_id = (int) get_post_meta( $attachment_id, Bgremove_Attachments::META_ORIGINAL_ID, true );
		}
		$status_source = $original_id > 0 ? $original_id : $attachment_id;
		$status        = (string) get_post_meta( $status_source, Bgremove_Attachments::META_STATUS, true );
		$result_id     = (int) get_post_meta( $status_source, Bgremove_Attachments::META_RESULT_ID, true );
		$error         = (string) get_post_meta( $status_source, Bgremove_Attachments::META_ERROR, true );
		if ( $result_id <= 0 && Bgremove_Attachments::is_result( $attachment_id ) ) {
			$result_id = $attachment_id;
		}

		$before = wp_get_attachment_image( $original_id > 0 ? $original_id : $display_id, array( 64, 64 ) );
		$after  = $result_id ? wp_get_attachment_image( $result_id, array( 64, 64 ) ) : '';

		echo '<li class="bgremove-image-row" data-attachment="' . esc_attr( (string) $status_source ) . '">';
		echo '<div class="bgremove-thumbs">';
		echo '<span class="bgremove-thumb-label">' . esc_html__( 'Before', 'bgready-background-remover' ) . '</span> ';
		echo '<span class="bgremove-thumb-before">';
		echo $before ? $before : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</span> ';
		echo '<span class="bgremove-thumb-label">' . esc_html__( 'After', 'bgready-background-remover' ) . '</span> ';
		echo '<span class="bgremove-thumb-after">';
		echo $after ? $after : '<span class="bgremove-thumb-empty">—</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</span>';
		echo '</div>';
		echo '<div class="bgremove-meta">';
		echo '<strong>' . esc_html( (string) $item['label'] ) . '</strong><br />';
		echo '<span class="bgremove-status">' . esc_html( Bgremove_Attachments::status_label( $status ) ) . '</span>';
		echo '<span class="bgremove-error-wrap">';
		if ( $error ) {
			echo '<br /><span class="bgremove-error">' . esc_html( $error ) . '</span>';
		}
		echo '</span>';
		echo '<p class="bgremove-actions">';
		echo '<button type="button" class="button button-small bgremove-remove-btn" data-product="' . esc_attr( (string) $product_id ) . '" data-attachment="' . esc_attr( (string) $status_source ) . '" data-slot="' . esc_attr( (string) $item['type'] ) . '" data-index="' . esc_attr( (string) (int) $item['index'] ) . '" data-variation="' . esc_attr( (string) (int) $item['variation_id'] ) . '">';
		echo esc_html__( 'Process now', 'bgready-background-remover' );
		echo '</button> ';
		if ( $result_id > 0 || Bgremove_Attachments::is_result( $display_id ) ) {
			echo '<button type="button" class="button button-small bgremove-restore-btn" data-product="' . esc_attr( (string) $product_id ) . '" data-attachment="' . esc_attr( (string) $display_id ) . '">';
			echo esc_html__( 'Restore original', 'bgready-background-remover' );
			echo '</button>';
		}
		echo '</p></div></li>';
	}

	/**
	 * Save override meta on product save.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function save_product_meta( int $product_id ): void {
		if ( ! current_user_can( 'edit_product', $product_id ) ) {
			return;
		}
		if ( empty( $_POST['bgremove_metabox_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST['bgremove_metabox_nonce'] ) ), 'bgremove_product_metabox' ) ) {
			return;
		}
		$use_global = ! isset( $_POST['bgremove_use_global'] ) || 'yes' === sanitize_text_field( wp_unslash( (string) $_POST['bgremove_use_global'] ) );
		$options    = array();
		if ( ! $use_global && isset( $_POST['bgremove_options'] ) && is_array( $_POST['bgremove_options'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
			$raw     = wp_unslash( $_POST['bgremove_options'] );
			$options = is_array( $raw ) ? $raw : array();
			foreach ( array( 'wm_tile', 'wm_override_placement', 'wm_apply_featured', 'wm_apply_gallery', 'wm_apply_variation', 'fit' ) as $cb ) {
				if ( ! isset( $options[ $cb ] ) ) {
					$options[ $cb ] = 'no';
				}
			}
		}
		Bgremove_Render_Options::save_product_options( $product_id, $use_global, $options );
	}

	/**
	 * AJAX: queue one attachment.
	 */
	public static function ajax_remove_single(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );

		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		$product_id    = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$force         = ! empty( $_POST['force'] );
		$slot          = array(
			'type'         => isset( $_POST['slot'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['slot'] ) ) : 'featured',
			'index'        => isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0,
			'variation_id' => isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0,
		);

		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid image.', 'bgready-background-remover' ) ) );
		}
		if ( Bgremove_Attachments::is_result( $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Cannot process a bgready result image.', 'bgready-background-remover' ) ) );
		}

		$ok = Bgremove_Job_Processor::enqueue( $attachment_id, $product_id, $force, $slot );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'Could not queue image.', 'bgready-background-remover' ) ) );
		}
		Bgremove_Job_Processor::run_pending( 5 );
		wp_send_json_success(
			array(
				'message' => __( 'Queued for background removal.', 'bgready-background-remover' ),
				'status'  => (string) get_post_meta( $attachment_id, Bgremove_Attachments::META_STATUS, true ),
			)
		);
	}

	/**
	 * AJAX: process all current product slots.
	 */
	public static function ajax_process_now(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id || ! current_user_can( 'edit_product', $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		$queued = self::enqueue_product_slots( $product_id, false );
		Bgremove_Job_Processor::run_pending( 10 );
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %d: count */
					__( 'Queued %d image(s).', 'bgready-background-remover' ),
					$queued
				),
				'queued'  => $queued,
			)
		);
	}

	/**
	 * AJAX: force reprocess with current (possibly overridden) settings.
	 */
	public static function ajax_reprocess(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id || ! current_user_can( 'edit_product', $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		$queued = self::enqueue_product_slots( $product_id, true );
		Bgremove_Job_Processor::run_pending( 10 );
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %d: count */
					__( 'Re-queued %d image(s).', 'bgready-background-remover' ),
					$queued
				),
				'queued'  => $queued,
			)
		);
	}

	/**
	 * AJAX: restore original in slot.
	 */
	public static function ajax_restore_original(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );
		$product_id    = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( $_POST['attachment_id'] ) : 0;
		if ( ! $product_id || ! current_user_can( 'edit_product', $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		if ( ! Bgremove_Attachments::restore_original( $product_id, $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not restore original.', 'bgready-background-remover' ) ) );
		}
		wp_send_json_success( array( 'message' => __( 'Original image restored.', 'bgready-background-remover' ) ) );
	}

	/**
	 * AJAX: set featured image to result.
	 */
	public static function ajax_use_as_product_image(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'bgready-background-remover' ) ), 403 );
		}
		check_ajax_referer( 'bgremove_admin', 'nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$result_id  = isset( $_POST['result_id'] ) ? absint( $_POST['result_id'] ) : 0;

		if ( ! Bgremove_Attachments::use_as_product_image( $product_id, $result_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not update product image.', 'bgready-background-remover' ) ) );
		}
		wp_send_json_success( array( 'message' => __( 'Product image updated.', 'bgready-background-remover' ) ) );
	}

	/**
	 * Enqueue all slots for a product.
	 *
	 * @param int  $product_id Product.
	 * @param bool $force      Force.
	 */
	private static function enqueue_product_slots( int $product_id, bool $force ): int {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return 0;
		}
		$queued = 0;
		foreach ( self::collect_slots( $product ) as $slot ) {
			$id = (int) $slot['id'];
			if ( Bgremove_Attachments::is_result( $id ) ) {
				$orig = (int) get_post_meta( $id, Bgremove_Attachments::META_ORIGINAL_ID, true );
				if ( $orig > 0 ) {
					$id = $orig;
				} else {
					continue;
				}
			}
			if ( Bgremove_Job_Processor::enqueue(
				$id,
				$product_id,
				$force,
				array(
					'type'         => (string) $slot['type'],
					'index'        => (int) $slot['index'],
					'variation_id' => (int) $slot['variation_id'],
				)
			) ) {
				++$queued;
			}
		}
		return $queued;
	}
}
