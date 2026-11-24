<?php
/**
 * WC_Settings_Page subclass for the bgremove tab.
 *
 * @package Bgremove
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Settings_Page' ) ) {
	return;
}

/**
 * Class Bgremove_Settings_Page
 */
class Bgremove_Settings_Page extends WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'bgremove';
		$this->label = __( 'bgready', 'bgready-background-remover' );
		parent::__construct();

		add_action( 'woocommerce_admin_field_bgremove_connect', array( $this, 'render_connect_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_api_key', array( $this, 'render_api_key_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_keep_original', array( $this, 'render_keep_original_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_test_connection', array( $this, 'render_test_connection_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_test_callback', array( $this, 'render_test_callback_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_report_problem', array( $this, 'render_report_problem_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_bg_color', array( $this, 'render_bg_color_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_bg_image', array( $this, 'render_bg_image_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_bg_stock', array( $this, 'render_bg_stock_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_preview', array( $this, 'render_preview_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_apply_catalogue', array( $this, 'render_apply_catalogue_field' ) );
		add_action( 'woocommerce_admin_field_bgremove_watermark', array( $this, 'render_watermark_field' ) );
		add_action( 'woocommerce_settings_save_' . $this->id, array( $this, 'capture_hash_before_save' ), 1 );
		add_action( 'woocommerce_settings_save_' . $this->id, array( $this, 'save_custom_fields' ), 20 );
	}

	/**
	 * Remember settings hash before WC writes options (for apply-to-catalogue notice).
	 */
	public function capture_hash_before_save(): void {
		$GLOBALS['bgremove_hash_before_save'] = Bgremove_Render_Options::settings_hash( 0 );
	}

	/**
	 * Settings fields for the bgremove tab.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_settings(): array {
		return array(
			array(
				'title' => __( 'Connect bgready', 'bgready-background-remover' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: 1: terms URL 2: privacy URL */
					__( 'Connect your shop to bgready Studio AI (api.bgready.com). One-click Connect creates a free site account (25 credits) after you consent. Processing images sends product photos and render options to bgready. <a href="%1$s" target="_blank" rel="noopener noreferrer">Terms</a> · <a href="%2$s" target="_blank" rel="noopener noreferrer">Privacy</a>', 'bgready-background-remover' ),
					'https://bgready.com/terms/',
					'https://bgready.com/privacy/'
				),
				'id'    => 'bgremove_connect_options',
			),
			array(
				'type' => 'bgremove_connect',
				'id'   => 'bgremove_connect',
			),
			array(
				'type' => 'bgremove_test_connection',
				'id'   => 'bgremove_test_connection',
			),
			array(
				'type' => 'bgremove_test_callback',
				'id'   => 'bgremove_test_callback',
			),
			array(
				'type' => 'bgremove_report_problem',
				'id'   => 'bgremove_report_problem',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bgremove_connect_options',
			),
			array(
				'title' => __( 'Advanced', 'bgready-background-remover' ),
				'type'  => 'title',
				'desc'  => __( 'Manual API key and custom API base URL. Use this when automatic Connect is unavailable (localhost, staging behind auth, or intranet).', 'bgready-background-remover' ),
				'id'    => 'bgremove_advanced_options',
			),
			array(
				'title' => __( 'API key', 'bgready-background-remover' ),
				'type'  => 'bgremove_api_key',
				'id'    => Bgremove_Settings::OPTION_API_KEY,
			),
			array(
				'title'   => __( 'API base URL', 'bgready-background-remover' ),
				'desc'    => __( 'Default: https://api.bgready.com/api/v1', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_BASE_URL,
				'type'    => 'text',
				'default' => Bgremove_Api_Client::DEFAULT_BASE_URL,
				'css'     => 'min-width:400px;',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bgremove_advanced_options',
			),
			array(
				'title' => __( 'Automatic processing', 'bgready-background-remover' ),
				'type'  => 'title',
				'id'    => 'bgremove_auto_options',
			),
			array(
				'title'   => __( 'Process automatically', 'bgready-background-remover' ),
				'desc'    => __( 'Queue images when a product (or variation) is created or its images change. Only images not yet processed with the current settings are queued.', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_AUTO_PROCESS,
				'type'    => 'select',
				'default' => Bgremove_Render_Options::AUTO_FEATURED,
				'options' => array(
					Bgremove_Render_Options::AUTO_OFF      => __( 'Off', 'bgready-background-remover' ),
					Bgremove_Render_Options::AUTO_FEATURED => __( 'Featured image', 'bgready-background-remover' ),
					Bgremove_Render_Options::AUTO_FEATURED_GALLERY => __( 'Featured + gallery', 'bgready-background-remover' ),
					Bgremove_Render_Options::AUTO_ALL      => __( 'Featured + gallery + variations', 'bgready-background-remover' ),
				),
			),
			array(
				'title'   => __( 'Replace automatically', 'bgready-background-remover' ),
				'desc'    => __( 'After processing, switch the product slot (featured / gallery position / variation) to the new cutout. Originals stay in the Media Library. Ignored while Output is Preview (preview is attached as an extra image only — switch to Full to replace catalogue photos).', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_AUTO_REPLACE,
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title' => __( 'Keep original', 'bgready-background-remover' ),
				'type'  => 'bgremove_keep_original',
				'id'    => 'bgremove_keep_original',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bgremove_auto_options',
			),
			array(
				'title' => __( 'Customisation defaults', 'bgready-background-remover' ),
				'type'  => 'title',
				'desc'  => __( 'Applied to every job unless a product overrides them. Rendering happens on the bgready API — this plugin only sends options.', 'bgready-background-remover' ),
				'id'    => 'bgremove_process_options',
			),
			array(
				'type' => 'bgremove_apply_catalogue',
				'id'   => 'bgremove_apply_catalogue',
			),
			array(
				'title'   => __( 'bgready preset', 'bgready-background-remover' ),
				'desc'    => __( 'Optional named preset from your bgready account (editor → &lt;/&gt; API → Save as preset). When set, individual background/canvas options below are ignored unless you clear the preset.', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_RENDER_PRESET,
				'type'    => 'select',
				'default' => '',
				'options' => self::render_preset_options(),
			),
			array(
				'title'   => __( 'Background', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_BACKGROUND,
				'type'    => 'select',
				'class'   => 'bgremove-bg-select',
				'default' => 'transparent',
				'options' => array(
					'transparent' => __( 'Transparent', 'bgready-background-remover' ),
					'white'       => __( 'White', 'bgready-background-remover' ),
					'color'       => __( 'Colour', 'bgready-background-remover' ),
					'image'       => __( 'Image', 'bgready-background-remover' ),
					'stock'       => __( 'Stock background', 'bgready-background-remover' ),
				),
			),
			array(
				'title' => __( 'Background colour', 'bgready-background-remover' ),
				'type'  => 'bgremove_bg_color',
				'id'    => Bgremove_Settings::OPTION_CUSTOM_HEX,
			),
			array(
				'title' => __( 'Background image', 'bgready-background-remover' ),
				'type'  => 'bgremove_bg_image',
				'id'    => Bgremove_Settings::OPTION_BG_IMAGE_ID,
			),
			array(
				'title' => __( 'Stock background', 'bgready-background-remover' ),
				'type'  => 'bgremove_bg_stock',
				'id'    => Bgremove_Settings::OPTION_BG_STOCK,
			),
			array(
				'title' => __( 'AI scene', 'bgready-background-remover' ),
				'type'  => 'title',
				'desc'  => __( 'Optional. When a prompt is set, the processor can call /generate after removal. Seed locks a reproducible scene (0…4294967295).', 'bgready-background-remover' ),
				'id'    => 'bgremove_ai_scene',
			),
			array(
				'title'             => __( 'AI prompt', 'bgready-background-remover' ),
				'id'                => Bgremove_Settings::OPTION_AI_PROMPT,
				'type'              => 'textarea',
				'css'               => 'min-width:400px;height:4em',
				'default'           => '',
				'desc'              => __( 'Leave empty to skip AI generation (render only).', 'bgready-background-remover' ),
				'desc_tip'          => true,
				'custom_attributes' => array( 'rows' => 2 ),
			),
			array(
				'title'             => __( 'Seed', 'bgready-background-remover' ),
				'id'                => Bgremove_Settings::OPTION_AI_SEED,
				'type'              => 'number',
				'default'           => '',
				'desc'              => __( 'Optional. Sent with /generate when set.', 'bgready-background-remover' ),
				'desc_tip'          => true,
				'custom_attributes' => array(
					'min'  => 0,
					'max'  => 4294967295,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Canvas', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_CANVAS,
				'type'    => 'select',
				'default' => 'original',
				'options' => array(
					'original' => __( 'Original', 'bgready-background-remover' ),
					'square'   => __( 'Square', 'bgready-background-remover' ),
					'4:5'      => __( '4:5', 'bgready-background-remover' ),
					'3:4'      => __( '3:4', 'bgready-background-remover' ),
					'16:9'     => __( '16:9', 'bgready-background-remover' ),
				),
			),
			array(
				'title'   => __( 'Fit to subject', 'bgready-background-remover' ),
				'desc'    => __( 'Crop/pad so the subject fills the canvas with the margin below.', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_FIT,
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'             => __( 'Margin %', 'bgready-background-remover' ),
				'desc'              => __( 'Padding around the subject when fit is on (0–30).', 'bgready-background-remover' ),
				'id'                => Bgremove_Settings::OPTION_MARGIN,
				'type'              => 'number',
				'default'           => 8,
				'custom_attributes' => array(
					'min'  => 0,
					'max'  => 30,
					'step' => 1,
				),
			),
			array(
				'title'             => __( 'Output size (long side px)', 'bgready-background-remover' ),
				'desc'              => __( 'Applies to Full downloads and the live sample. Default 1024. 0 = natural. Preview downloads stay free at ≤ ~500×500 px (square).', 'bgready-background-remover' ),
				'id'                => Bgremove_Settings::OPTION_SIZE_PX,
				'type'              => 'number',
				'default'           => 1024,
				'custom_attributes' => array(
					'min'  => 0,
					'max'  => 4000,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Shadow', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_SHADOW,
				'type'    => 'select',
				'default' => 'none',
				'options' => array(
					'none' => __( 'Off', 'bgready-background-remover' ),
					'soft' => __( 'Soft', 'bgready-background-remover' ),
				),
			),
			array(
				'title'             => __( 'Shadow strength', 'bgready-background-remover' ),
				'id'                => Bgremove_Settings::OPTION_SHADOW_STRENGTH,
				'type'              => 'number',
				'default'           => 40,
				'custom_attributes' => array(
					'min'  => 0,
					'max'  => 100,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Format', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_FORMAT,
				'type'    => 'select',
				'default' => 'png',
				'options' => array(
					'png'  => 'PNG',
					'jpg'  => 'JPG',
					'webp' => 'WebP',
				),
			),
			array(
				'title'             => __( 'Quality', 'bgready-background-remover' ),
				'desc'              => __( 'JPG/WebP quality (1–100).', 'bgready-background-remover' ),
				'id'                => Bgremove_Settings::OPTION_QUALITY,
				'type'              => 'number',
				'default'           => 90,
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 100,
					'step' => 1,
				),
			),
			array(
				'title'   => __( 'Resolution', 'bgready-background-remover' ),
				// Matches API PREVIEW_MAX_PIXELS=250000 (~500×500 for square).
				'desc'    => __( 'Preview is free (≤ ~500×500 px for square) but will not auto-replace product images. Full uses 1 credit per image, respects Output size, and can auto-replace.', 'bgready-background-remover' ),
				'id'      => Bgremove_Settings::OPTION_OUTPUT,
				'type'    => 'select',
				'default' => 'full',
				'options' => array(
					'preview' => __( 'Preview (free, ≤500×500)', 'bgready-background-remover' ),
					'full'    => __( 'Full (1 credit)', 'bgready-background-remover' ),
				),
			),
			array(
				'title' => __( 'Sample preview', 'bgready-background-remover' ),
				'type'  => 'bgremove_preview',
				'id'    => 'bgremove_live_preview',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bgremove_process_options',
			),
			array(
				'title' => __( 'Watermark', 'bgready-background-remover' ),
				'type'  => 'title',
				'desc'  => __( 'Optional free watermark on rendered images. Applied after background removal; does not cost credits.', 'bgready-background-remover' ),
				'id'    => 'bgremove_watermark_options',
			),
			array(
				'title' => __( 'Watermark', 'bgready-background-remover' ),
				'type'  => 'bgremove_watermark',
				'id'    => 'bgremove_watermark_panel',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'bgremove_watermark_options',
			),
		);
	}

	/**
	 * One-click Connect (consent + provision) or connected status.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_connect_field( array $value ): void {
		$has_key = '' !== Bgremove_Settings::get_api_key();
		$site    = Bgremove_Provision::site_url_for_provision();
		$signup  = 'https://bgready.com/accounts/signup/?site_url=' . rawurlencode( $site );
		$user    = wp_get_current_user();
		$email   = $user && $user->user_email ? (string) $user->user_email : '';
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<?php echo esc_html__( 'Account', 'bgready-background-remover' ); ?>
			</th>
			<td class="forminp">
				<div id="bgremove-connect-panel" class="bgremove-connect-panel">
					<?php if ( $has_key ) : ?>
						<p id="bgremove-connect-status" class="bgremove-connect-status is-ok">
							<?php echo esc_html__( 'Connected to bgready. Use Test connection below to refresh your balance.', 'bgready-background-remover' ); ?>
						</p>
						<p>
							<button type="button" class="button" id="bgremove-disconnect">
								<?php echo esc_html__( 'Disconnect', 'bgready-background-remover' ); ?>
							</button>
						</p>
					<?php else : ?>
						<p class="description">
							<?php echo esc_html__( 'Connect creates a free bgready account for this site (25 credits). No API key to paste. Nothing is sent until you click the button below.', 'bgready-background-remover' ); ?>
						</p>
						<div class="bgremove-connect-consent" style="margin:12px 0;padding:12px;border:1px solid #c3c4c7;background:#fff;">
							<p><strong><?php echo esc_html__( 'What will be sent to bgready', 'bgready-background-remover' ); ?></strong></p>
							<ul style="list-style:disc;margin-left:1.25em;">
								<li><?php echo esc_html( sprintf( /* translators: %s: site URL */ __( 'Site URL: %s', 'bgready-background-remover' ), $site ) ); ?></li>
								<li><?php echo esc_html( sprintf( /* translators: %s: admin email */ __( 'Admin email (contact only): %s', 'bgready-background-remover' ), $email ? $email : __( '(none)', 'bgready-background-remover' ) ) ); ?></li>
								<li><?php echo esc_html__( 'WordPress, WooCommerce, and plugin versions, plus site locale', 'bgready-background-remover' ); ?></li>
							</ul>
							<label for="bgremove_connect_consent">
								<input type="checkbox" id="bgremove_connect_consent" value="1" />
								<?php echo esc_html__( 'I agree to share these details and create a free bgready account for this site.', 'bgready-background-remover' ); ?>
							</label>
						</div>
						<p>
							<button type="button" class="button button-primary" id="bgremove-connect" disabled>
								<?php echo esc_html__( 'Connect bgready (free, 25 credits)', 'bgready-background-remover' ); ?>
							</button>
						</p>
						<p id="bgremove-connect-result" class="description" aria-live="polite"></p>
						<p class="description" id="bgremove-connect-manual-hint" hidden>
							<?php echo esc_html__( 'This site could not be verified automatically (localhost, staging behind auth, or private network).', 'bgready-background-remover' ); ?>
							<a href="<?php echo esc_url( $signup ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Create a free account on bgready.com', 'bgready-background-remover' ); ?></a>
							<?php echo esc_html__( 'then paste the API key under Advanced.', 'bgready-background-remover' ); ?>
						</p>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Custom API key field (masked) — Advanced section.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_api_key_field( array $value ): void {
		$masked = Bgremove_Settings::get_masked_api_key();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="bgremove_api_key_field"><?php echo esc_html__( 'API key', 'bgready-background-remover' ); ?></label>
			</th>
			<td class="forminp">
				<input
					name="bgremove_api_key_field"
					id="bgremove_api_key_field"
					type="password"
					autocomplete="off"
					value="<?php echo esc_attr( $masked ); ?>"
					placeholder="<?php echo esc_attr__( 'Paste your API key', 'bgready-background-remover' ); ?>"
					style="min-width:360px;"
				/>
				<label for="bgremove_remove_api_key" style="display:inline-block;margin:6px 0 0;">
					<input
						type="checkbox"
						name="bgremove_remove_api_key"
						id="bgremove_remove_api_key"
						value="1"
					/>
					<?php echo esc_html__( 'Remove key', 'bgready-background-remover' ); ?>
				</label>
				<p class="description"><?php echo esc_html__( 'Stored with autoload disabled. Leave empty to keep the current key. Prefer Connect above when your site is publicly reachable.', 'bgready-background-remover' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Colour picker for background colour.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_bg_color_field( array $value ): void {
		$hex = Bgremove_Settings::get_custom_hex();
		?>
		<tr valign="top" class="bgremove-row-bg-color">
			<th scope="row" class="titledesc">
				<label for="bgremove_custom_hex"><?php echo esc_html__( 'Background colour', 'bgready-background-remover' ); ?></label>
			</th>
			<td class="forminp">
				<input
					type="text"
					name="<?php echo esc_attr( Bgremove_Settings::OPTION_CUSTOM_HEX ); ?>"
					id="bgremove_custom_hex"
					value="#<?php echo esc_attr( $hex ); ?>"
					class="bgremove-color-picker"
					data-default-color="#ffffff"
				/>
			</td>
		</tr>
		<?php
	}

	/**
	 * Media Library picker for background image.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_bg_image_field( array $value ): void {
		$id  = absint( get_option( Bgremove_Settings::OPTION_BG_IMAGE_ID, 0 ) );
		$url = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		?>
		<tr valign="top" class="bgremove-row-bg-image">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Background image', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<input type="hidden" name="<?php echo esc_attr( Bgremove_Settings::OPTION_BG_IMAGE_ID ); ?>" id="bgremove_bg_image_id" value="<?php echo esc_attr( (string) $id ); ?>" />
				<div id="bgremove-bg-image-preview" class="bgremove-bg-image-preview">
					<?php if ( $url ) : ?>
						<img src="<?php echo esc_url( $url ); ?>" alt="" />
					<?php endif; ?>
				</div>
				<button type="button" class="button" id="bgremove-pick-bg-image"><?php echo esc_html__( 'Choose from Media Library', 'bgready-background-remover' ); ?></button>
				<button type="button" class="button" id="bgremove-clear-bg-image"><?php echo esc_html__( 'Clear', 'bgready-background-remover' ); ?></button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Stock background slug picker (loads /api/v1/backgrounds/stock).
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_bg_stock_field( array $value ): void {
		$slug = sanitize_title( (string) get_option( Bgremove_Settings::OPTION_BG_STOCK, '' ) );
		?>
		<tr valign="top" class="bgremove-row-bg-stock">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Stock background', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<input type="hidden" name="<?php echo esc_attr( Bgremove_Settings::OPTION_BG_STOCK ); ?>" id="bgremove_bg_stock" value="<?php echo esc_attr( $slug ); ?>" />
				<span id="bgremove-bg-stock-label" class="description"><?php echo $slug ? esc_html( $slug ) : esc_html__( 'None selected', 'bgready-background-remover' ); ?></span>
				<button type="button" class="button" id="bgremove-pick-bg-stock"><?php echo esc_html__( 'Choose stock…', 'bgready-background-remover' ); ?></button>
				<button type="button" class="button" id="bgremove-clear-bg-stock"><?php echo esc_html__( 'Clear', 'bgready-background-remover' ); ?></button>
				<div id="bgremove-stock-modal" class="bgremove-stock-modal" hidden>
					<div class="bgremove-stock-modal-card">
						<header>
							<strong><?php echo esc_html__( 'Stock backgrounds', 'bgready-background-remover' ); ?></strong>
							<button type="button" class="button-link" id="bgremove-stock-modal-close" aria-label="<?php echo esc_attr__( 'Close', 'bgready-background-remover' ); ?>">✕</button>
						</header>
						<div class="bgremove-stock-modal-toolbar">
							<select id="bgremove-stock-category"><option value=""><?php echo esc_html__( 'All categories', 'bgready-background-remover' ); ?></option></select>
							<input type="search" id="bgremove-stock-search" placeholder="<?php echo esc_attr__( 'Search…', 'bgready-background-remover' ); ?>" />
						</div>
						<div id="bgremove-stock-grid" class="bgremove-stock-grid"></div>
						<p class="description" id="bgremove-stock-status"></p>
					</div>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Live sample preview (client-side).
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_preview_field( array $value ): void {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Sample preview', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<p class="description"><?php echo esc_html__( 'Updates immediately for colour, image, canvas, margin, shadow, watermark and output size. The real result is rendered by the bgready API.', 'bgready-background-remover' ); ?></p>
				<div class="bgremove-live-preview" id="bgremove-live-preview">
					<canvas id="bgremove-preview-canvas" width="320" height="320" aria-label="<?php echo esc_attr__( 'Sample preview', 'bgready-background-remover' ); ?>"></canvas>
				</div>
				<p class="description bgremove-credit-hint" id="bgremove-credit-hint"></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Full Watermark settings panel.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_watermark_field( array $value ): void {
		$opts        = Bgremove_Render_Options::global_options();
		$presets     = Bgremove_Settings::cached_watermarks_for_admin();
		$prefix      = 'bgremove_wm';
		$img_id      = (int) $opts['wm_image_id'];
		$img_url     = $img_id ? wp_get_attachment_image_url( $img_id, 'thumbnail' ) : '';
		$mode        = (string) $opts['wm_mode'];
		$has_default = false;
		foreach ( $presets as $row ) {
			if ( ! empty( $row['is_default'] ) ) {
				$has_default = true;
				break;
			}
		}
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Watermark', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<div class="bgremove-watermark-panel" id="bgremove-watermark-panel" data-context="settings" data-has-default-watermark="<?php echo $has_default ? '1' : '0'; ?>">
					<p>
						<label>
							<input type="radio" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_MODE ); ?>" class="bgremove-wm-mode" value="none" <?php checked( $mode, 'none' ); ?> />
							<?php echo esc_html__( 'None', 'bgready-background-remover' ); ?>
						</label><br />
						<label>
							<input type="radio" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_MODE ); ?>" class="bgremove-wm-mode" value="preset" <?php checked( $mode, 'preset' ); ?> />
							<?php echo esc_html__( 'Use a bgready preset', 'bgready-background-remover' ); ?>
						</label><br />
						<label>
							<input type="radio" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_MODE ); ?>" class="bgremove-wm-mode" value="custom" <?php checked( $mode, 'custom' ); ?> />
							<?php echo esc_html__( 'Custom for this shop', 'bgready-background-remover' ); ?>
						</label>
					</p>

					<div class="bgremove-wm-preset-block" style="<?php echo 'preset' === $mode ? '' : 'display:none;'; ?>">
						<p>
							<label><?php echo esc_html__( 'Preset', 'bgready-background-remover' ); ?>
								<select name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_PRESET ); ?>" id="bgremove_wm_preset" class="bgremove-wm-preset">
									<option value="default" <?php selected( (string) $opts['wm_preset'], 'default' ); ?> <?php disabled( ! $has_default ); ?>><?php echo esc_html__( 'Account default', 'bgready-background-remover' ); ?></option>
									<?php foreach ( $presets as $row ) : ?>
										<?php
										$pid  = isset( $row['id'] ) ? (string) $row['id'] : '';
										$name = isset( $row['name'] ) ? (string) $row['name'] : $pid;
										if ( '' === $pid ) {
											continue;
										}
										?>
										<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( (string) $opts['wm_preset'], $pid ); ?>
											data-kind="<?php echo esc_attr( (string) ( $row['kind'] ?? '' ) ); ?>"
											data-text="<?php echo esc_attr( (string) ( $row['text'] ?? '' ) ); ?>"
											data-font="<?php echo esc_attr( (string) ( $row['font'] ?? '' ) ); ?>"
											data-color="<?php echo esc_attr( (string) ( $row['color'] ?? '' ) ); ?>"
											data-opacity="<?php echo esc_attr( (string) ( $row['opacity'] ?? 60 ) ); ?>"
											data-scale="<?php echo esc_attr( (string) ( $row['scale'] ?? 18 ) ); ?>"
											data-position="<?php echo esc_attr( (string) ( $row['position'] ?? 'br' ) ); ?>"
											data-margin="<?php echo esc_attr( (string) ( $row['margin'] ?? 3 ) ); ?>"
											data-rotation="<?php echo esc_attr( (string) ( $row['rotation'] ?? 0 ) ); ?>"
											data-tile="<?php echo ! empty( $row['tile'] ) ? '1' : '0'; ?>"
											data-tile-spacing="<?php echo esc_attr( (string) ( $row['tile_spacing'] ?? 50 ) ); ?>"
											data-tile-angle="<?php echo esc_attr( (string) ( $row['tile_angle'] ?? -30 ) ); ?>"
											data-image-url="<?php echo esc_attr( (string) ( $row['image_url'] ?? '' ) ); ?>"
										><?php echo esc_html( $name ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						</p>
						<div class="bgremove-wm-preset-readonly description" id="bgremove-wm-preset-readonly"></div>
						<p class="bgremove-wm-default-warning notice notice-warning inline" style="<?php echo ( 'preset' === $mode && ! $has_default ) ? '' : 'display:none;'; ?>">
							<?php echo esc_html__( 'No default watermark on your linked bgready account. Set one at bgready.com (Watermarks → mark a preset as default), choose a named preset above, or switch Mode to None / Custom. Jobs will still complete without a watermark until a default exists.', 'bgready-background-remover' ); ?>
						</p>
						<p>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_OVERRIDE_PLACEMENT ); ?>" id="bgremove_wm_override_placement" class="bgremove-wm-override-placement" value="yes" <?php checked( ! empty( $opts['wm_override_placement'] ) ); ?> />
								<?php echo esc_html__( 'Override placement', 'bgready-background-remover' ); ?>
							</label>
						</p>
					</div>

					<div class="bgremove-wm-custom-block" style="<?php echo 'custom' === $mode ? '' : 'display:none;'; ?>">
						<p>
							<label><?php echo esc_html__( 'Type', 'bgready-background-remover' ); ?>
								<select name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_KIND ); ?>" id="bgremove_wm_kind" class="bgremove-wm-kind">
									<option value="text" <?php selected( (string) $opts['wm_kind'], 'text' ); ?>><?php echo esc_html__( 'Text', 'bgready-background-remover' ); ?></option>
									<option value="image" <?php selected( (string) $opts['wm_kind'], 'image' ); ?>><?php echo esc_html__( 'Image', 'bgready-background-remover' ); ?></option>
								</select>
							</label>
						</p>
						<div class="bgremove-wm-text-fields">
							<p>
								<label><?php echo esc_html__( 'Text', 'bgready-background-remover' ); ?>
									<input type="text" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_TEXT ); ?>" id="bgremove_wm_text" class="bgremove-wm-text" maxlength="60" value="<?php echo esc_attr( (string) $opts['wm_text'] ); ?>" style="min-width:240px;" />
								</label>
							</p>
							<p>
								<label><?php echo esc_html__( 'Font', 'bgready-background-remover' ); ?>
									<select name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_FONT ); ?>" id="bgremove_wm_font" class="bgremove-wm-font">
										<option value="jakarta_regular" <?php selected( (string) $opts['wm_font'], 'jakarta_regular' ); ?>><?php echo esc_html__( 'Plus Jakarta Sans', 'bgready-background-remover' ); ?></option>
										<option value="jakarta_bold" <?php selected( (string) $opts['wm_font'], 'jakarta_bold' ); ?>><?php echo esc_html__( 'Plus Jakarta Sans Bold', 'bgready-background-remover' ); ?></option>
										<option value="baskerville" <?php selected( (string) $opts['wm_font'], 'baskerville' ); ?>><?php echo esc_html__( 'Libre Baskerville', 'bgready-background-remover' ); ?></option>
									</select>
								</label>
								<input type="text" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_COLOR ); ?>" id="bgremove_wm_color" class="bgremove-color-picker bgremove-wm-color" value="#<?php echo esc_attr( (string) $opts['wm_color'] ); ?>" data-default-color="#ffffff" />
							</p>
						</div>
						<div class="bgremove-wm-image-fields" style="display:none;">
							<input type="hidden" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_IMAGE_ID ); ?>" id="bgremove_wm_image_id" class="bgremove-wm-image-id" value="<?php echo esc_attr( (string) $img_id ); ?>" />
							<div id="bgremove-wm-image-preview" class="bgremove-bg-image-preview bgremove-wm-image-preview">
								<?php if ( $img_url ) : ?>
									<img src="<?php echo esc_url( $img_url ); ?>" alt="" />
								<?php endif; ?>
							</div>
							<button type="button" class="button" id="bgremove-pick-wm-image"><?php echo esc_html__( 'Choose from Media Library', 'bgready-background-remover' ); ?></button>
							<button type="button" class="button" id="bgremove-clear-wm-image"><?php echo esc_html__( 'Clear', 'bgready-background-remover' ); ?></button>
						</div>
					</div>

					<div class="bgremove-wm-placement" style="<?php echo in_array( $mode, array( 'custom', 'preset' ), true ) ? '' : 'display:none;'; ?>">
						<?php Bgremove_Product_Metabox::render_placement_controls( $opts, 'settings' ); ?>
					</div>

					<p class="bgremove-wm-scope">
						<strong><?php echo esc_html__( 'Apply watermark to', 'bgready-background-remover' ); ?></strong><br />
						<label>
							<input type="checkbox" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_APPLY_FEATURED ); ?>" value="yes" <?php checked( ! empty( $opts['wm_apply_featured'] ) ); ?> />
							<?php echo esc_html__( 'Featured image', 'bgready-background-remover' ); ?>
						</label><br />
						<label>
							<input type="checkbox" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_APPLY_GALLERY ); ?>" value="yes" <?php checked( ! empty( $opts['wm_apply_gallery'] ) ); ?> />
							<?php echo esc_html__( 'Gallery images', 'bgready-background-remover' ); ?>
						</label><br />
						<label>
							<input type="checkbox" name="<?php echo esc_attr( Bgremove_Settings::OPTION_WM_APPLY_VARIATION ); ?>" value="yes" <?php checked( ! empty( $opts['wm_apply_variation'] ) ); ?> />
							<?php echo esc_html__( 'Variation images', 'bgready-background-remover' ); ?>
						</label>
					</p>
				</div>
			</td>
		</tr>
		<?php
		unset( $prefix );
	}

	/**
	 * Inline notice + progress for apply-to-catalogue.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_apply_catalogue_field( array $value ): void {
		$show  = 'yes' === (string) get_option( Bgremove_Settings::OPTION_SHOW_APPLY_NOTICE, 'no' );
		$count = (int) get_option( 'bgremove_stale_count_cache', 0 );
		?>
		<tr valign="top" id="bgremove-apply-row" style="<?php echo $show && $count > 0 ? '' : 'display:none;'; ?>">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Apply to catalogue', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<div id="bgremove-apply-notice" class="notice notice-info inline" style="margin:0 0 8px;padding:8px 12px;">
					<p style="margin:0;">
						<strong><?php echo esc_html__( 'Settings changed.', 'bgready-background-remover' ); ?></strong>
						<span id="bgremove-apply-count-msg">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of images */
									__( 'Reprocess %d already-processed images with the new look?', 'bgready-background-remover' ),
									$max = $count
								)
							);
							unset( $max );
							?>
						</span>
					</p>
				</div>
				<button type="button" class="button button-primary" id="bgremove-reprocess-catalogue">
					<?php echo esc_html__( 'Reprocess catalogue', 'bgready-background-remover' ); ?>
				</button>
				<div id="bgremove-bulk-progress" class="bgremove-bulk-progress" style="display:none;margin-top:10px;max-width:420px;">
					<div class="bgremove-bulk-bar"><span id="bgremove-bulk-bar-fill"></span></div>
					<p id="bgremove-bulk-progress-text" class="description" style="margin:6px 0 0;"></p>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * Always-on keep original notice.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_keep_original_field( array $value ): void {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Keep original', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<label>
					<input type="checkbox" checked disabled />
					<?php echo esc_html__( 'Always on — originals are never deleted. Results are saved as new Media Library attachments.', 'bgready-background-remover' ); ?>
				</label>
			</td>
		</tr>
		<?php
	}

	/**
	 * Test connection button.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_test_connection_field( array $value ): void {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Test connection', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<button type="button" class="button" id="bgremove-test-connection">
					<?php echo esc_html__( 'Test connection', 'bgready-background-remover' ); ?>
				</button>
				<span id="bgremove-test-result" class="bgremove-test-result" aria-live="polite"></span>
			</td>
		</tr>
		<?php
	}

	/**
	 * Report a problem — posts to bgremove /api/v1/feedback with plugin version.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_report_problem_field( array $value ): void {
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Report a problem', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<p class="description"><?php echo esc_html__( 'Send a bug report to the bgready team. Includes your plugin version.', 'bgready-background-remover' ); ?></p>
				<textarea id="bgremove-report-message" rows="3" class="large-text" placeholder="<?php echo esc_attr__( 'What went wrong?', 'bgready-background-remover' ); ?>"></textarea>
				<p>
					<button type="button" class="button" id="bgremove-report-problem">
						<?php echo esc_html__( 'Send report', 'bgready-background-remover' ); ?>
					</button>
					<span id="bgremove-report-result" class="bgremove-test-result" aria-live="polite"></span>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Test callback button — asks the API to send a signed ping.
	 *
	 * @param array<string, mixed> $value Field.
	 */
	public function render_test_callback_field( array $value ): void {
		$healthy = Bgremove_Settings::is_callback_healthy();
		$err     = Bgremove_Settings::callback_last_error();
		$url     = Bgremove_Rest::callback_url();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html__( 'Test callback', 'bgready-background-remover' ); ?></th>
			<td class="forminp">
				<button type="button" class="button" id="bgremove-test-callback">
					<?php echo esc_html__( 'Test callback', 'bgready-background-remover' ); ?>
				</button>
				<span id="bgremove-callback-result" class="bgremove-test-result" aria-live="polite">
					<?php
					if ( ! $healthy && '' !== $err ) {
						echo esc_html(
							sprintf(
								/* translators: %s: last error */
								__( 'Last test failed: %s', 'bgready-background-remover' ),
								$err
							)
						);
					}
					?>
				</span>
				<p class="description">
					<?php
					echo esc_html__(
						'Asks bgready to POST a signed ping to this shop. Use this after changing permalinks or when results arrive slowly.',
						'bgready-background-remover'
					);
					?>
					<br />
					<code><?php echo esc_html( $url ); ?></code>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save custom fields after WC settings save.
	 */
	public function save_custom_fields(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$before = isset( $GLOBALS['bgremove_hash_before_save'] )
			? (string) $GLOBALS['bgremove_hash_before_save']
			: Bgremove_Render_Options::settings_hash( 0 );

		// WC settings form nonce already verified before this hook fires.
		if ( ! empty( $_POST['bgremove_remove_api_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			Bgremove_Settings::clear_api_key();
		} elseif ( isset( $_POST['bgremove_api_key_field'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw = sanitize_text_field( wp_unslash( (string) $_POST['bgremove_api_key_field'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			Bgremove_Settings::save_api_key( $raw );
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_CUSTOM_HEX ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$hex = ltrim( sanitize_text_field( wp_unslash( (string) $_POST[ Bgremove_Settings::OPTION_CUSTOM_HEX ] ) ), '#' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
				update_option( Bgremove_Settings::OPTION_CUSTOM_HEX, strtolower( $hex ), false );
			}
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_BG_IMAGE_ID ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			update_option( Bgremove_Settings::OPTION_BG_IMAGE_ID, absint( $_POST[ Bgremove_Settings::OPTION_BG_IMAGE_ID ] ), false ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_BG_STOCK ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			update_option(
				Bgremove_Settings::OPTION_BG_STOCK,
				sanitize_title( wp_unslash( (string) $_POST[ Bgremove_Settings::OPTION_BG_STOCK ] ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
				false
			);
		}

		$this->save_watermark_fields_from_post();

		if ( isset( $_POST['bgremove_resume_queue'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			Bgremove_Settings::resume_queue();
		}

		$after = Bgremove_Render_Options::settings_hash( 0 );
		if ( $before !== $after ) {
			$stale = Bgremove_Bulk_Reprocess::count_stale( $after );
			Bgremove_Settings::flag_settings_changed( $before, $stale );
		}
	}

	/**
	 * Persist watermark option keys from $_POST.
	 */
	private function save_watermark_fields_from_post(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WC settings nonce already verified above.
		if ( isset( $_POST[ Bgremove_Settings::OPTION_WM_COLOR ] ) ) {
			$wm_color_in  = sanitize_text_field( wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_COLOR ] ) );
			$wm_color_hex = sanitize_hex_color( '#' . ltrim( $wm_color_in, '#' ) );
			$wm_color_raw = is_string( $wm_color_hex ) ? $wm_color_hex : '#ffffff';
		} else {
			$wm_color_raw = '#ffffff';
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_WM_OPACITY ] ) ) {
			$wm_opacity = floatval( wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_OPACITY ] ) );
			$wm_opacity = max( 5.0, min( 100.0, $wm_opacity ) );
		} else {
			$wm_opacity = 60.0;
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_WM_SCALE ] ) ) {
			$wm_scale = floatval( wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_SCALE ] ) );
			$wm_scale = max( 5.0, min( 60.0, $wm_scale ) );
		} else {
			$wm_scale = 18.0;
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_WM_MARGIN ] ) ) {
			$wm_margin = floatval( wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_MARGIN ] ) );
			$wm_margin = max( 0.0, min( 20.0, $wm_margin ) );
		} else {
			$wm_margin = 3.0;
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_WM_ROTATION ] ) ) {
			$wm_rotation = floatval( wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_ROTATION ] ) );
			$wm_rotation = max( -45.0, min( 45.0, $wm_rotation ) );
		} else {
			$wm_rotation = 0.0;
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_WM_TILE_SPACING ] ) ) {
			$wm_tile_sp = floatval( wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_TILE_SPACING ] ) );
			$wm_tile_sp = max( 10.0, min( 200.0, $wm_tile_sp ) );
		} else {
			$wm_tile_sp = 50.0;
		}
		if ( isset( $_POST[ Bgremove_Settings::OPTION_WM_TILE_ANGLE ] ) ) {
			$wm_tile_ang = floatval( wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_TILE_ANGLE ] ) );
			$wm_tile_ang = max( -90.0, min( 90.0, $wm_tile_ang ) );
		} else {
			$wm_tile_ang = -30.0;
		}

		$raw = array(
			'wm_mode'               => isset( $_POST[ Bgremove_Settings::OPTION_WM_MODE ] )
				? sanitize_key( (string) wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_MODE ] ) )
				: 'none',
			'wm_preset'             => isset( $_POST[ Bgremove_Settings::OPTION_WM_PRESET ] )
				? sanitize_key( (string) wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_PRESET ] ) )
				: 'default',
			'wm_kind'               => isset( $_POST[ Bgremove_Settings::OPTION_WM_KIND ] )
				? sanitize_key( (string) wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_KIND ] ) )
				: 'text',
			'wm_text'               => isset( $_POST[ Bgremove_Settings::OPTION_WM_TEXT ] )
				? sanitize_text_field( (string) wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_TEXT ] ) )
				: '',
			'wm_font'               => isset( $_POST[ Bgremove_Settings::OPTION_WM_FONT ] )
				? sanitize_key( (string) wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_FONT ] ) )
				: 'jakarta_bold',
			'wm_color'              => is_string( $wm_color_raw ) ? ltrim( $wm_color_raw, '#' ) : 'ffffff',
			'wm_image_id'           => isset( $_POST[ Bgremove_Settings::OPTION_WM_IMAGE_ID ] )
				? absint( wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_IMAGE_ID ] ) )
				: 0,
			'wm_opacity'            => $wm_opacity,
			'wm_scale'              => $wm_scale,
			'wm_position'           => isset( $_POST[ Bgremove_Settings::OPTION_WM_POSITION ] )
				? sanitize_key( (string) wp_unslash( $_POST[ Bgremove_Settings::OPTION_WM_POSITION ] ) )
				: 'br',
			'wm_margin'             => $wm_margin,
			'wm_rotation'           => $wm_rotation,
			'wm_tile'               => ! empty( $_POST[ Bgremove_Settings::OPTION_WM_TILE ] ) ? 'yes' : 'no',
			'wm_tile_spacing'       => $wm_tile_sp,
			'wm_tile_angle'         => $wm_tile_ang,
			'wm_override_placement' => ! empty( $_POST[ Bgremove_Settings::OPTION_WM_OVERRIDE_PLACEMENT ] ) ? 'yes' : 'no',
			'wm_apply_featured'     => ! empty( $_POST[ Bgremove_Settings::OPTION_WM_APPLY_FEATURED ] ) ? 'yes' : 'no',
			'wm_apply_gallery'      => ! empty( $_POST[ Bgremove_Settings::OPTION_WM_APPLY_GALLERY ] ) ? 'yes' : 'no',
			'wm_apply_variation'    => ! empty( $_POST[ Bgremove_Settings::OPTION_WM_APPLY_VARIATION ] ) ? 'yes' : 'no',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$wm  = Bgremove_Render_Options::sanitize_watermark_fields( $raw, false );
		$map = array(
			'wm_mode'         => Bgremove_Settings::OPTION_WM_MODE,
			'wm_preset'       => Bgremove_Settings::OPTION_WM_PRESET,
			'wm_kind'         => Bgremove_Settings::OPTION_WM_KIND,
			'wm_text'         => Bgremove_Settings::OPTION_WM_TEXT,
			'wm_font'         => Bgremove_Settings::OPTION_WM_FONT,
			'wm_color'        => Bgremove_Settings::OPTION_WM_COLOR,
			'wm_image_id'     => Bgremove_Settings::OPTION_WM_IMAGE_ID,
			'wm_opacity'      => Bgremove_Settings::OPTION_WM_OPACITY,
			'wm_scale'        => Bgremove_Settings::OPTION_WM_SCALE,
			'wm_position'     => Bgremove_Settings::OPTION_WM_POSITION,
			'wm_margin'       => Bgremove_Settings::OPTION_WM_MARGIN,
			'wm_rotation'     => Bgremove_Settings::OPTION_WM_ROTATION,
			'wm_tile_spacing' => Bgremove_Settings::OPTION_WM_TILE_SPACING,
			'wm_tile_angle'   => Bgremove_Settings::OPTION_WM_TILE_ANGLE,
		);
		foreach ( $map as $key => $option ) {
			update_option( $option, $wm[ $key ], false );
		}
		update_option( Bgremove_Settings::OPTION_WM_TILE, ! empty( $wm['wm_tile'] ) ? 'yes' : 'no', false );
		update_option( Bgremove_Settings::OPTION_WM_OVERRIDE_PLACEMENT, ! empty( $wm['wm_override_placement'] ) ? 'yes' : 'no', false );
		update_option( Bgremove_Settings::OPTION_WM_APPLY_FEATURED, ! empty( $wm['wm_apply_featured'] ) ? 'yes' : 'no', false );
		update_option( Bgremove_Settings::OPTION_WM_APPLY_GALLERY, ! empty( $wm['wm_apply_gallery'] ) ? 'yes' : 'no', false );
		update_option( Bgremove_Settings::OPTION_WM_APPLY_VARIATION, ! empty( $wm['wm_apply_variation'] ) ? 'yes' : 'no', false );
		delete_transient( 'bgremove_wm_presets' );
		delete_transient( 'bgremove_render_presets' );
	}

	/**
	 * Select options for bgremove render presets (from API cache).
	 *
	 * @return array<string, string>
	 */
	private static function render_preset_options(): array {
		$options = array( '' => __( '— None (use fields below) —', 'bgready-background-remover' ) );
		foreach ( Bgremove_Settings::cached_render_presets_for_admin() as $row ) {
			$id = (string) ( $row['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			$name           = (string) ( $row['name'] ?? $id );
			$options[ $id ] = $name;
		}
		$current = sanitize_text_field( (string) get_option( Bgremove_Settings::OPTION_RENDER_PRESET, '' ) );
		if ( '' !== $current && ! isset( $options[ $current ] ) ) {
			$options[ $current ] = $current;
		}
		return $options;
	}
}
