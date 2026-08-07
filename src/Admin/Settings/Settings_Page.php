<?php
/**
 * OfferKit settings (styling + uninstall preference).
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Settings;

use OfferKit\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders WooCommerce → OfferKit → Settings.
 */
final class Settings_Page {

	/**
	 * Option key for styling / display settings.
	 */
	const OPTION_KEY = 'offerkit_settings';

	/**
	 * Option key for uninstall data deletion (Freemius after_uninstall cleanup).
	 */
	const DELETE_DATA_OPTION = 'offerkit_delete_data_on_uninstall';

	/**
	 * Settings group for the Settings API.
	 */
	const SETTINGS_GROUP = 'offerkit_settings_group';

	/**
	 * Admin-ajax action for saving settings from the React shell.
	 */
	const AJAX_SAVE_ACTION = 'offerkit_save_settings';

	/**
	 * Admin-ajax nonce action.
	 */
	const AJAX_SAVE_NONCE = 'offerkit_save_settings';

	/**
	 * One-time marker for the design-default appearance migration.
	 */
	const DESIGN_DEFAULTS_VERSION_OPTION = 'offerkit_design_defaults_version';

	/**
	 * Current design-default migration version.
	 */
	const DESIGN_DEFAULTS_VERSION = 2;

	/**
	 * Register settings and menu callback hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'maybe_upgrade_design_defaults' ), 5 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'wp_ajax_' . self::AJAX_SAVE_ACTION, array( $this, 'ajax_save_settings' ) );
	}

	/**
	 * Move untouched previous defaults to Clean without replacing custom styles.
	 *
	 * @return void
	 */
	public function maybe_upgrade_design_defaults() {
		if ( (int) get_option( self::DESIGN_DEFAULTS_VERSION_OPTION, 0 ) >= self::DESIGN_DEFAULTS_VERSION ) {
			return;
		}

		$stored  = get_option( self::OPTION_KEY, array() );
		$changed = false;
		if ( is_array( $stored ) ) {
			$legacy_offer = isset( $stored['accent_colour'], $stored['border_radius'] )
				&& '#3e422d' === strtolower( (string) $stored['accent_colour'] )
				&& '12' === (string) $stored['border_radius'];

			if ( $legacy_offer ) {
				$stored['accent_colour'] = '#2271b1';
				$stored['border_radius'] = '8';
				$changed                 = true;
			}

			$legacy_stack = array(
				'stack_accent'      => '#3e422d',
				'stack_header_bg'   => '#f7f5f0',
				'stack_border'      => '#e8e4dc',
				'stack_text'        => '#1a1a1a',
				'stack_accent_text' => '#ffffff',
				'stack_radius'      => '12',
			);
			$is_legacy_stack = true;
			foreach ( $legacy_stack as $key => $value ) {
				if ( ! isset( $stored[ $key ] ) || strtolower( (string) $stored[ $key ] ) !== $value ) {
					$is_legacy_stack = false;
					break;
				}
			}

			if ( $is_legacy_stack ) {
				$stored['stack_accent']    = '#2271b1';
				$stored['stack_header_bg'] = '#f0f6fc';
				$stored['stack_border']    = '#dcdcde';
				$stored['stack_text']      = '#1d2327';
				$stored['stack_radius']    = '8';
				$changed                   = true;
			}
		}

		if ( $changed ) {
			update_option( self::OPTION_KEY, $stored, false );
		}
		update_option( self::DESIGN_DEFAULTS_VERSION_OPTION, self::DESIGN_DEFAULTS_VERSION, false );
	}

	/**
	 * Persist settings from the unified admin app.
	 *
	 * @return void
	 */
	public function ajax_save_settings() {
		if ( ! check_ajax_referer( self::AJAX_SAVE_NONCE, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token. Reload the page and try again.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		if ( ! Capabilities::current_user_can_manage() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Sorry, you are not allowed to manage settings.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		$raw = isset( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$settings = $this->sanitize_settings( $raw );
		update_option( self::OPTION_KEY, $settings, false );

		$delete = isset( $_POST['delete_data'] ) ? $this->sanitize_yes_no( wp_unslash( $_POST['delete_data'] ) ) : 'no'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		update_option( self::DELETE_DATA_OPTION, $delete, false );

		wp_send_json_success(
			array(
				'settings'   => $settings,
				'deleteData' => $delete,
				'message'    => __( 'Settings saved.', 'offerkit-bundle-offers-for-woocommerce' ),
			)
		);
	}

	/**
	 * Register Settings API fields.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);

		register_setting(
			self::SETTINGS_GROUP,
			self::DELETE_DATA_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_yes_no' ),
				'default'           => 'no',
			)
		);
	}

	/**
	 * Default styling settings.
	 *
	 * @return array<string, string>
	 */
	public static function defaults() {
		return array(
			'accent_colour'     => '#2271b1',
			'border_radius'     => '8',
			'image_size'        => 'medium',
			'spacing'           => 'normal',
			'button_style'      => 'solid',
			'default_position'  => 'after_add_to_cart',
			'auto_placement'    => 'yes',
			'bundle_overlaps'   => 'allow',
			'stack_heading'     => 'Choose how you want to buy',
			'stack_accent'      => '#2271b1',
			'stack_header_bg'   => '#f0f6fc',
			'stack_border'      => '#dcdcde',
			'stack_text'        => '#1d2327',
			'stack_accent_text' => '#ffffff',
			'stack_radius'      => '8',
			'stack_open_first'  => 'yes',
		);
	}

	/**
	 * Allowed storefront auto-placement positions.
	 *
	 * @return string[]
	 */
	public static function placement_positions() {
		return array(
			'before_add_to_cart',
			'after_add_to_cart',
			'before_product_summary',
			'after_product_summary',
			'shortcode_only',
		);
	}

	/**
	 * Merged settings with defaults.
	 *
	 * @return array<string, string>
	 */
	public static function get_settings() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return array_merge( self::defaults(), $stored );
	}

	/**
	 * Sanitize settings array from the Settings API.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string, string>
	 */
	public function sanitize_settings( $input ) {
		$defaults = self::defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		$colour = isset( $input['accent_colour'] ) ? sanitize_hex_color( wp_unslash( $input['accent_colour'] ) ) : '';
		if ( empty( $colour ) ) {
			$colour = $defaults['accent_colour'];
		}

		$radius = isset( $input['border_radius'] ) ? absint( $input['border_radius'] ) : (int) $defaults['border_radius'];
		if ( $radius > 48 ) {
			$radius = 48;
		}

		$image_size = isset( $input['image_size'] ) ? sanitize_key( wp_unslash( $input['image_size'] ) ) : $defaults['image_size'];
		if ( ! in_array( $image_size, array( 'small', 'medium', 'large' ), true ) ) {
			$image_size = $defaults['image_size'];
		}

		$spacing = isset( $input['spacing'] ) ? sanitize_key( wp_unslash( $input['spacing'] ) ) : $defaults['spacing'];
		if ( ! in_array( $spacing, array( 'compact', 'normal', 'relaxed' ), true ) ) {
			$spacing = $defaults['spacing'];
		}

		$button_style = isset( $input['button_style'] ) ? sanitize_key( wp_unslash( $input['button_style'] ) ) : $defaults['button_style'];
		if ( ! in_array( $button_style, array( 'solid', 'outline', 'minimal' ), true ) ) {
			$button_style = $defaults['button_style'];
		}

		$position = isset( $input['default_position'] ) ? sanitize_key( wp_unslash( $input['default_position'] ) ) : $defaults['default_position'];
		if ( ! in_array( $position, self::placement_positions(), true ) ) {
			$position = $defaults['default_position'];
		}

		$auto_placement = $defaults['auto_placement'];
		if ( array_key_exists( 'auto_placement', $input ) ) {
			$raw_auto = $input['auto_placement'];
			if ( is_bool( $raw_auto ) ) {
				$auto_placement = $raw_auto ? 'yes' : 'no';
			} else {
				$key            = sanitize_key( wp_unslash( (string) $raw_auto ) );
				$auto_placement = in_array( $key, array( 'yes', '1', 'true', 'on' ), true ) ? 'yes' : 'no';
			}
		}

		$overlaps = isset( $input['bundle_overlaps'] ) ? sanitize_key( wp_unslash( $input['bundle_overlaps'] ) ) : $defaults['bundle_overlaps'];
		if ( ! in_array( $overlaps, array( 'prevent', 'allow' ), true ) ) {
			$overlaps = $defaults['bundle_overlaps'];
		}

		$stack_heading = isset( $input['stack_heading'] )
			? sanitize_text_field( wp_unslash( $input['stack_heading'] ) )
			: $defaults['stack_heading'];
		if ( '' === $stack_heading ) {
			$stack_heading = $defaults['stack_heading'];
		}

		$stack_accent = isset( $input['stack_accent'] ) ? sanitize_hex_color( wp_unslash( $input['stack_accent'] ) ) : '';
		if ( empty( $stack_accent ) ) {
			$stack_accent = $defaults['stack_accent'];
		}

		$stack_header_bg = isset( $input['stack_header_bg'] ) ? sanitize_hex_color( wp_unslash( $input['stack_header_bg'] ) ) : '';
		if ( empty( $stack_header_bg ) ) {
			$stack_header_bg = $defaults['stack_header_bg'];
		}

		$stack_border = isset( $input['stack_border'] ) ? sanitize_hex_color( wp_unslash( $input['stack_border'] ) ) : '';
		if ( empty( $stack_border ) ) {
			$stack_border = $defaults['stack_border'];
		}

		$stack_text = isset( $input['stack_text'] ) ? sanitize_hex_color( wp_unslash( $input['stack_text'] ) ) : '';
		if ( empty( $stack_text ) ) {
			$stack_text = $defaults['stack_text'];
		}

		$stack_accent_text = isset( $input['stack_accent_text'] ) ? sanitize_hex_color( wp_unslash( $input['stack_accent_text'] ) ) : '';
		if ( empty( $stack_accent_text ) ) {
			$stack_accent_text = $defaults['stack_accent_text'];
		}

		$stack_radius = isset( $input['stack_radius'] ) ? absint( $input['stack_radius'] ) : (int) $defaults['stack_radius'];
		if ( $stack_radius > 32 ) {
			$stack_radius = 32;
		}

		$stack_open_first = $defaults['stack_open_first'];
		if ( array_key_exists( 'stack_open_first', $input ) ) {
			$raw_open = $input['stack_open_first'];
			if ( is_bool( $raw_open ) ) {
				$stack_open_first = $raw_open ? 'yes' : 'no';
			} else {
				$key              = sanitize_key( wp_unslash( (string) $raw_open ) );
				$stack_open_first = in_array( $key, array( 'yes', '1', 'true', 'on' ), true ) ? 'yes' : 'no';
			}
		}

		return array(
			'accent_colour'     => $colour,
			'border_radius'     => (string) $radius,
			'image_size'        => $image_size,
			'spacing'           => $spacing,
			'button_style'      => $button_style,
			'default_position'  => $position,
			'auto_placement'    => $auto_placement,
			'bundle_overlaps'   => $overlaps,
			'stack_heading'     => $stack_heading,
			'stack_accent'      => $stack_accent,
			'stack_header_bg'   => $stack_header_bg,
			'stack_border'      => $stack_border,
			'stack_text'        => $stack_text,
			'stack_accent_text' => $stack_accent_text,
			'stack_radius'      => (string) $stack_radius,
			'stack_open_first'  => $stack_open_first,
		);
	}

	/**
	 * Sanitize a yes/no option.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public function sanitize_yes_no( $value ) {
		$value = is_string( $value ) ? strtolower( $value ) : $value;
		return in_array( $value, array( 'yes', '1', 1, true ), true ) ? 'yes' : 'no';
	}

	/**
	 * CSS custom properties derived from settings.
	 *
	 * @return array<string, string>
	 */
	public static function get_css_variables() {
		$settings = self::get_settings();

		$image_map   = array(
			'small'  => '3.5rem',
			'medium' => '5.5rem',
			'large'  => '8rem',
		);
		$spacing_map = array(
			'compact' => '0.5rem',
			'normal'  => '1rem',
			'relaxed' => '1.5rem',
		);

		$image_size = isset( $image_map[ $settings['image_size'] ] )
			? $image_map[ $settings['image_size'] ]
			: $image_map['medium'];
		$spacing    = isset( $spacing_map[ $settings['spacing'] ] )
			? $spacing_map[ $settings['spacing'] ]
			: $spacing_map['normal'];

		return array(
			'--offerkit-accent'        => $settings['accent_colour'],
			'--offerkit-border-radius' => $settings['border_radius'] . 'px',
			'--offerkit-image-size'    => $image_size,
			'--offerkit-spacing'       => $spacing,
			'--offerkit-button-style'  => $settings['button_style'],
		);
	}

	/**
	 * Inline CSS applying settings variables on the storefront root.
	 *
	 * @return string
	 */
	public static function get_inline_css() {
		$vars   = self::get_css_variables();
		$chunks = array();
		foreach ( $vars as $name => $value ) {
			$chunks[] = $name . ':' . $value;
		}

		$root = '.offerkit-storefront{' . implode( ';', $chunks ) . ';}';

		$settings     = self::get_settings();
		$button_style = $settings['button_style'];
		$button_css   = '';

		if ( 'outline' === $button_style ) {
			$button_css = '.offerkit-storefront .offerkit-item__qty-btn{background:transparent;border-color:var(--offerkit-accent);color:var(--offerkit-accent);}';
		} elseif ( 'minimal' === $button_style ) {
			$button_css = '.offerkit-storefront .offerkit-item__qty-btn{background:transparent;border-color:transparent;color:var(--offerkit-accent);}';
		} else {
			$button_css = '.offerkit-storefront .offerkit-item__qty-btn{background:var(--offerkit-accent);border-color:var(--offerkit-accent);color:#fff;}';
		}

		$layout = '.offerkit-storefront .offerkit-items{gap:var(--offerkit-spacing);}'
			. '.offerkit-storefront .offerkit-item{border-radius:var(--offerkit-border-radius);}'
			. '.offerkit-storefront .offerkit-item__media{max-width:var(--offerkit-image-size);}'
			. '.offerkit-storefront{display:block!important;float:none!important;clear:both!important;flex:0 0 100%!important;width:100%!important;background:transparent!important;font-family:system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif!important;}'
			. '.offerkit-storefront,.offerkit-storefront *{font-family:inherit!important;}'
			. '.offerkit-storefront .amount,.offerkit-storefront .woocommerce-Price-amount,.offerkit-storefront bdi{font-family:inherit!important;font-style:normal!important;}'
			. '.offerkit-storefront a{color:var(--offerkit-accent);}';

		return $root . $layout . $button_css;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		$settings    = self::get_settings();
		$delete_data = get_option( self::DELETE_DATA_OPTION, 'no' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'OfferKit Settings', 'offerkit-bundle-offers-for-woocommerce' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( self::SETTINGS_GROUP ); ?>

				<h2 class="title"><?php esc_html_e( 'Storefront placement', 'offerkit-bundle-offers-for-woocommerce' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Control where offers appear on product pages. Colours and button styles are set per offer in the create/edit wizard.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Automatic placement', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td>
							<label for="offerkit_auto_placement">
								<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[auto_placement]" value="no" />
								<input
									type="checkbox"
									id="offerkit_auto_placement"
									name="<?php echo esc_attr( self::OPTION_KEY ); ?>[auto_placement]"
									value="yes"
									<?php checked( $settings['auto_placement'], 'yes' ); ?>
								/>
								<?php esc_html_e( 'Inject offers into product pages automatically', 'offerkit-bundle-offers-for-woocommerce' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'When off, offers only appear via shortcode or block.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="offerkit_default_position"><?php esc_html_e( 'Default widget placement', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<select id="offerkit_default_position" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_position]">
								<?php
								$positions = array(
									'after_add_to_cart'  => __( 'Under the Add to cart button', 'offerkit-bundle-offers-for-woocommerce' ),
									'before_add_to_cart' => __( 'Above the Add to cart button', 'offerkit-bundle-offers-for-woocommerce' ),
									'before_product_summary' => __( 'In the product summary (after price)', 'offerkit-bundle-offers-for-woocommerce' ),
									'after_product_summary' => __( 'Below the product summary', 'offerkit-bundle-offers-for-woocommerce' ),
									'shortcode_only'     => __( 'Shortcode / block only', 'offerkit-bundle-offers-for-woocommerce' ),
								);
								foreach ( $positions as $value => $label ) :
									?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['default_position'], $value ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="offerkit_bundle_overlaps"><?php esc_html_e( 'Multiple offers on one product', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<select id="offerkit_bundle_overlaps" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[bundle_overlaps]">
								<option value="allow" <?php selected( $settings['bundle_overlaps'], 'allow' ); ?>>
									<?php esc_html_e( 'Show all matching offers', 'offerkit-bundle-offers-for-woocommerce' ); ?>
								</option>
								<option value="prevent" <?php selected( $settings['bundle_overlaps'], 'prevent' ); ?>>
									<?php esc_html_e( 'Show only the first matching offer', 'offerkit-bundle-offers-for-woocommerce' ); ?>
								</option>
							</select>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Multi-offer collapsible', 'offerkit-bundle-offers-for-woocommerce' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Shown when more than one offer appears on the same product page.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="offerkit_stack_heading"><?php esc_html_e( 'Header text', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="regular-text"
								id="offerkit_stack_heading"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_heading]"
								value="<?php echo esc_attr( $settings['stack_heading'] ); ?>"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Open first offer', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td>
							<label for="offerkit_stack_open_first">
								<input type="hidden" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_open_first]" value="no" />
								<input
									type="checkbox"
									id="offerkit_stack_open_first"
									name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_open_first]"
									value="yes"
									<?php checked( $settings['stack_open_first'], 'yes' ); ?>
								/>
								<?php esc_html_e( 'Open the first offer by default', 'offerkit-bundle-offers-for-woocommerce' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="offerkit_stack_accent"><?php esc_html_e( 'Accent colour', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="regular-text"
								id="offerkit_stack_accent"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_accent]"
								value="<?php echo esc_attr( $settings['stack_accent'] ); ?>"
								pattern="^#([A-Fa-f0-9]{3}){1,2}$"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="offerkit_stack_header_bg"><?php esc_html_e( 'Header background', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="regular-text"
								id="offerkit_stack_header_bg"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_header_bg]"
								value="<?php echo esc_attr( $settings['stack_header_bg'] ); ?>"
								pattern="^#([A-Fa-f0-9]{3}){1,2}$"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="offerkit_stack_border"><?php esc_html_e( 'Border colour', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="regular-text"
								id="offerkit_stack_border"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_border]"
								value="<?php echo esc_attr( $settings['stack_border'] ); ?>"
								pattern="^#([A-Fa-f0-9]{3}){1,2}$"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="offerkit_stack_text"><?php esc_html_e( 'Text colour', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="regular-text"
								id="offerkit_stack_text"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_text]"
								value="<?php echo esc_attr( $settings['stack_text'] ); ?>"
								pattern="^#([A-Fa-f0-9]{3}){1,2}$"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="offerkit_stack_accent_text"><?php esc_html_e( 'Accent text colour', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								class="regular-text"
								id="offerkit_stack_accent_text"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_accent_text]"
								value="<?php echo esc_attr( $settings['stack_accent_text'] ); ?>"
								pattern="^#([A-Fa-f0-9]{3}){1,2}$"
							/>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="offerkit_stack_radius"><?php esc_html_e( 'Corner radius (px)', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
						</th>
						<td>
							<input
								type="number"
								min="0"
								max="32"
								id="offerkit_stack_radius"
								name="<?php echo esc_attr( self::OPTION_KEY ); ?>[stack_radius]"
								value="<?php echo esc_attr( $settings['stack_radius'] ); ?>"
							/>
						</td>
					</tr>
				</table>

				<h2 class="title"><?php esc_html_e( 'Data', 'offerkit-bundle-offers-for-woocommerce' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'offerkit-bundle-offers-for-woocommerce' ); ?></th>
						<td>
							<label for="offerkit_delete_data_on_uninstall">
								<input
									type="hidden"
									name="<?php echo esc_attr( self::DELETE_DATA_OPTION ); ?>"
									value="no"
								/>
								<input
									type="checkbox"
									id="offerkit_delete_data_on_uninstall"
									name="<?php echo esc_attr( self::DELETE_DATA_OPTION ); ?>"
									value="yes"
									<?php checked( $delete_data, 'yes' ); ?>
								/>
								<?php esc_html_e( 'Delete OfferKit data on uninstall', 'offerkit-bundle-offers-for-woocommerce' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Leave this off to keep bundle configurations: uninstalling changes bundle products to drafts so you can review and republish them after reinstalling. When enabled, uninstalling permanently deletes all OfferKit settings, analytics, and bundle configurations, and moves the bundle product shells to Trash. This cannot be undone.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button( __( 'Save settings', 'offerkit-bundle-offers-for-woocommerce' ) ); ?>
			</form>
		</div>
		<?php
	}
}
