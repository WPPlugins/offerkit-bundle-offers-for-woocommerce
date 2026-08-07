<?php
/**
 * WooCommerce product data panels for OfferKit kits.
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Product_Data;

use OfferKit\Admin\Menu;
use OfferKit\Bundles\Contracts\Meta_Store_Interface;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Schema\Schema_V1;
use OfferKit\Bundles\Types\Type_Registry;
use OfferKit\Bundles\Validation\Configuration_Validator;
use OfferKit\Core\Capabilities;
use OfferKit\Storefront\Offer_Placement;

defined( 'ABSPATH' ) || exit;

/**
 * Registers OfferKit product data tabs, fields, and save handlers.
 */
final class Product_Data_Panel {

	/**
	 * Nonce action.
	 */
	const NONCE_ACTION = 'offerkit_save_product_data';

	/**
	 * Nonce field name.
	 */
	const NONCE_FIELD = 'offerkit_product_data_nonce';

	/**
	 * Admin-ajax action for saving bundle items from the React builder.
	 */
	const AJAX_SAVE_ITEMS_ACTION = 'offerkit_save_items';

	/**
	 * Admin-ajax nonce action.
	 */
	const AJAX_SAVE_ITEMS_NONCE = 'offerkit_save_items';

	/**
	 * Bundle repository.
	 *
	 * @var Bundle_Repository
	 */
	private $repository;

	/**
	 * Configuration validator.
	 *
	 * @var Configuration_Validator
	 */
	private $validator;

	/**
	 * Meta store (partial shell saves when items are not yet configured).
	 *
	 * @var Meta_Store_Interface
	 */
	private $meta;

	/**
	 * Bundle type registry.
	 *
	 * @var Type_Registry
	 */
	private $types;

	/**
	 * Constructor.
	 *
	 * @param Bundle_Repository       $repository Repository.
	 * @param Configuration_Validator $validator  Validator.
	 * @param Meta_Store_Interface    $meta       Meta store.
	 * @param Type_Registry           $types      Type registry.
	 */
	public function __construct(
		Bundle_Repository $repository,
		Configuration_Validator $validator,
		Meta_Store_Interface $meta,
		Type_Registry $types
	) {
		$this->repository = $repository;
		$this->validator  = $validator;
		$this->meta       = $meta;
		$this->types      = $types;
	}

	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_product_data_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_product_data_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product_data' ) );
		add_action( 'admin_notices', array( $this, 'render_save_notices' ) );
		add_action( 'wp_ajax_' . self::AJAX_SAVE_ITEMS_ACTION, array( $this, 'ajax_save_items' ) );
	}

	/**
	 * Add OfferKit tab to product data.
	 *
	 * @param array $tabs Existing tabs.
	 * @return array
	 */
	public function add_product_data_tab( $tabs ) {
		$tabs['offerkit'] = array(
			'label'    => __( 'OfferKit', 'offerkit-bundle-offers-for-woocommerce' ),
			'target'   => 'offerkit_product_data',
			'class'    => array( 'show_if_' . Bundle_Product_Type::TYPE ),
			'priority' => 21,
		);

		return $tabs;
	}

	/**
	 * Render OfferKit product data panel fields.
	 *
	 * @return void
	 */
	public function render_product_data_panel() {
		global $post, $product_object;

		$product_id = 0;
		if ( isset( $product_object ) && is_object( $product_object ) && method_exists( $product_object, 'get_id' ) ) {
			$product_id = (int) $product_object->get_id();
		} elseif ( isset( $post->ID ) ) {
			$product_id = (int) $post->ID;
		}

		$config    = $product_id > 0 ? $this->repository->get( $product_id ) : null;
		$enabled   = $product_id > 0 ? $this->repository->is_enabled( $product_id ) : true;
		$data      = null !== $config ? $config->to_array() : array();
		$pricing   = isset( $data['pricing'] ) && is_array( $data['pricing'] ) ? $data['pricing'] : Schema_V1::default_pricing();
		$rules     = isset( $data['rules'] ) && is_array( $data['rules'] ) ? $data['rules'] : Schema_V1::default_rules();
		$display   = isset( $data['display'] ) && is_array( $data['display'] ) ? $data['display'] : Schema_V1::default_display();
		$inventory = isset( $data['inventory'] ) && is_array( $data['inventory'] ) ? $data['inventory'] : Schema_V1::default_inventory();
		$type      = isset( $data['type'] ) ? (string) $data['type'] : 'fixed';

		$track_components    = ! isset( $inventory['trackComponents'] ) || (bool) $inventory['trackComponents'];
		$manage_bundle_stock = ! empty( $inventory['manageBundleStock'] );

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		$wizard_url = $product_id > 0
			? Menu::app_url(
				'offers',
				array(
					'action' => 'edit',
					'id'     => $product_id,
				)
			)
			: Menu::app_url( 'offers', array( 'action' => 'create' ) );
		?>
		<div id="offerkit_product_data" class="panel woocommerce_options_panel hidden show_if_<?php echo esc_attr( Bundle_Product_Type::TYPE ); ?>">
			<div class="options_group">
				<p class="offerkit-advanced-notice" style="margin: 12px 12px 0;">
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: link to Create offer wizard */
							__( 'Prefer the Create offer wizard? %s — this panel is an Advanced optional path.', 'offerkit-bundle-offers-for-woocommerce' ),
							'<a href="' . esc_url( $wizard_url ) . '">' . esc_html__( 'Open wizard', 'offerkit-bundle-offers-for-woocommerce' ) . '</a>'
						),
						array(
							'a' => array(
								'href' => true,
							),
						)
					);
					?>
				</p>
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => 'offerkit_enabled',
						'value'       => $enabled ? 'yes' : 'no',
						'label'       => __( 'Enable OfferKit', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Turn OfferKit configuration on for this kit product.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				$type_options = $this->get_available_type_options();
				if ( '' !== $type && ! isset( $type_options[ $type ] ) ) {
					$type_options[ $type ] = sprintf(
						/* translators: %s: bundle type label */
						__( '%s (implementation unavailable)', 'offerkit-bundle-offers-for-woocommerce' ),
						$this->get_type_label( $type )
					);
				}

				woocommerce_wp_select(
					array(
						'id'          => 'offerkit_bundle_type',
						'value'       => $type,
						'label'       => __( 'Bundle type', 'offerkit-bundle-offers-for-woocommerce' ),
						'options'     => $type_options,
						'desc_tip'    => true,
						'description' => __( 'Only bundle types registered by installed extensions are available.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);
				?>
			</div>

			<div class="options_group">
				<p class="form-field">
					<strong><?php esc_html_e( 'Pricing', 'offerkit-bundle-offers-for-woocommerce' ); ?></strong>
				</p>
				<?php
				woocommerce_wp_select(
					array(
						'id'          => 'offerkit_pricing_method',
						'value'       => isset( $pricing['method'] ) ? $pricing['method'] : 'component_sum',
						'label'       => __( 'Pricing method', 'offerkit-bundle-offers-for-woocommerce' ),
						'options'     => array(
							'component_sum'  => __( 'Component sum', 'offerkit-bundle-offers-for-woocommerce' ),
							'fixed'          => __( 'Fixed price', 'offerkit-bundle-offers-for-woocommerce' ),
							'percentage'     => __( 'Percentage discount', 'offerkit-bundle-offers-for-woocommerce' ),
							'fixed_discount' => __( 'Fixed discount', 'offerkit-bundle-offers-for-woocommerce' ),
							'per_item'       => __( 'Per-item discount', 'offerkit-bundle-offers-for-woocommerce' ),
						),
						'desc_tip'    => true,
						'description' => __( 'How the kit price is calculated. Component sum adds up item prices; the others apply a price or discount on top.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'          => 'offerkit_fixed_price',
						'value'       => isset( $pricing['fixedPrice'] ) && null !== $pricing['fixedPrice'] ? $pricing['fixedPrice'] : '',
						'label'       => __( 'Fixed price', 'offerkit-bundle-offers-for-woocommerce' ),
						'data_type'   => 'price',
						'desc_tip'    => true,
						'description' => __( 'Used when pricing method is Fixed price.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_select(
					array(
						'id'          => 'offerkit_discount_type',
						'value'       => isset( $pricing['discountType'] ) ? $pricing['discountType'] : 'none',
						'label'       => __( 'Discount type', 'offerkit-bundle-offers-for-woocommerce' ),
						'options'     => array(
							'none'       => __( 'None', 'offerkit-bundle-offers-for-woocommerce' ),
							'percentage' => __( 'Percentage', 'offerkit-bundle-offers-for-woocommerce' ),
							'fixed'      => __( 'Fixed amount', 'offerkit-bundle-offers-for-woocommerce' ),
						),
						'desc_tip'    => true,
						'description' => __( 'Only used by the Percentage discount and Fixed discount pricing methods above.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'          => 'offerkit_discount_value',
						'value'       => isset( $pricing['discountValue'] ) ? $pricing['discountValue'] : 0,
						'label'       => __( 'Discount value', 'offerkit-bundle-offers-for-woocommerce' ),
						'data_type'   => 'decimal',
						'desc_tip'    => true,
						'description' => __( 'Percentage or fixed amount depending on discount type.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_select(
					array(
						'id'          => 'offerkit_tax_display',
						'value'       => isset( $pricing['taxDisplay'] ) ? $pricing['taxDisplay'] : 'inherit',
						'label'       => __( 'Tax display', 'offerkit-bundle-offers-for-woocommerce' ),
						'options'     => array(
							'inherit' => __( 'Inherit', 'offerkit-bundle-offers-for-woocommerce' ),
							'incl'    => __( 'Including tax', 'offerkit-bundle-offers-for-woocommerce' ),
							'excl'    => __( 'Excluding tax', 'offerkit-bundle-offers-for-woocommerce' ),
						),
						'desc_tip'    => true,
						'description' => __( 'Inherit uses your shop-wide tax setting. Including/Excluding tax overrides it for this kit\'s displayed price only.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);
				?>
			</div>

			<div class="options_group">
				<p class="form-field">
					<strong><?php esc_html_e( 'Rules summary', 'offerkit-bundle-offers-for-woocommerce' ); ?></strong>
				</p>
				<?php
				woocommerce_wp_text_input(
					array(
						'id'                => 'offerkit_rules_minimum_items',
						'value'             => isset( $rules['minimumItems'] ) && null !== $rules['minimumItems'] ? $rules['minimumItems'] : '',
						'label'             => __( 'Minimum items', 'offerkit-bundle-offers-for-woocommerce' ),
						'type'              => 'number',
						'custom_attributes' => array(
							'min'  => '0',
							'step' => '1',
						),
						'desc_tip'          => true,
						'description'       => __( 'Blocks saving if fewer than this many items are configured below.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => 'offerkit_rules_maximum_items',
						'value'             => isset( $rules['maximumItems'] ) && null !== $rules['maximumItems'] ? $rules['maximumItems'] : '',
						'label'             => __( 'Maximum items', 'offerkit-bundle-offers-for-woocommerce' ),
						'type'              => 'number',
						'custom_attributes' => array(
							'min'  => '0',
							'step' => '1',
						),
						'desc_tip'          => true,
						'description'       => __( 'Blocks saving if more than this many items are configured below.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'          => 'offerkit_rules_minimum_subtotal',
						'value'       => isset( $rules['minimumSubtotal'] ) && null !== $rules['minimumSubtotal'] ? $rules['minimumSubtotal'] : '',
						'label'       => __( 'Minimum subtotal', 'offerkit-bundle-offers-for-woocommerce' ),
						'data_type'   => 'price',
						'desc_tip'    => true,
						'description' => __( "Blocks saving if the items' combined price is below this amount.", 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'          => 'offerkit_rules_maximum_subtotal',
						'value'       => isset( $rules['maximumSubtotal'] ) && null !== $rules['maximumSubtotal'] ? $rules['maximumSubtotal'] : '',
						'label'       => __( 'Maximum subtotal', 'offerkit-bundle-offers-for-woocommerce' ),
						'data_type'   => 'price',
						'desc_tip'    => true,
						'description' => __( "Blocks saving if the items' combined price is above this amount.", 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_checkbox(
					array(
						'id'          => 'offerkit_rules_allow_duplicates',
						'value'       => ! empty( $rules['allowDuplicates'] ) ? 'yes' : 'no',
						'label'       => __( 'Allow duplicate products', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Permit the same product/variation more than once in the kit.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);
				?>
			</div>

			<div class="options_group">
				<p class="form-field">
					<strong><?php esc_html_e( 'Display', 'offerkit-bundle-offers-for-woocommerce' ); ?></strong>
				</p>
				<?php
				woocommerce_wp_select(
					array(
						'id'      => 'offerkit_display_layout',
						'value'   => isset( $display['layout'] ) ? $display['layout'] : 'cards',
						'label'   => __( 'Layout', 'offerkit-bundle-offers-for-woocommerce' ),
						'options' => array(
							'cards' => __( 'Cards', 'offerkit-bundle-offers-for-woocommerce' ),
							'list'  => __( 'List', 'offerkit-bundle-offers-for-woocommerce' ),
						),
					)
				);

				woocommerce_wp_select(
					array(
						'id'      => 'offerkit_display_position',
						'value'   => isset( $display['position'] ) ? $display['position'] : 'before_add_to_cart',
						'label'   => __( 'Position', 'offerkit-bundle-offers-for-woocommerce' ),
						'options' => array(
							'before_add_to_cart' => __( 'Before add to cart', 'offerkit-bundle-offers-for-woocommerce' ),
							'after_add_to_cart'  => __( 'After add to cart', 'offerkit-bundle-offers-for-woocommerce' ),
						),
					)
				);

				woocommerce_wp_checkbox(
					array(
						'id'    => 'offerkit_display_show_images',
						'value' => ! isset( $display['showImages'] ) || $display['showImages'] ? 'yes' : 'no',
						'label' => __( 'Show images', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_checkbox(
					array(
						'id'    => 'offerkit_display_show_prices',
						'value' => ! isset( $display['showPrices'] ) || $display['showPrices'] ? 'yes' : 'no',
						'label' => __( 'Show prices', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_checkbox(
					array(
						'id'    => 'offerkit_display_show_descriptions',
						'value' => ! empty( $display['showDescriptions'] ) ? 'yes' : 'no',
						'label' => __( 'Show descriptions', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_checkbox(
					array(
						'id'    => 'offerkit_display_show_savings',
						'value' => ! isset( $display['showSavings'] ) || $display['showSavings'] ? 'yes' : 'no',
						'label' => __( 'Show savings', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);
				?>
			</div>

			<div class="options_group">
				<p class="form-field">
					<strong><?php esc_html_e( 'Inventory', 'offerkit-bundle-offers-for-woocommerce' ); ?></strong>
				</p>
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => 'offerkit_inventory_track_components',
						'value'       => $track_components ? 'yes' : 'no',
						'label'       => __( 'Track component stock', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Validate availability using child product inventory.', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);

				woocommerce_wp_checkbox(
					array(
						'id'          => 'offerkit_inventory_manage_bundle_stock',
						'value'       => $manage_bundle_stock ? 'yes' : 'no',
						'label'       => __( 'Manage bundle-level stock', 'offerkit-bundle-offers-for-woocommerce' ),
						'description' => __( 'Also use WooCommerce stock on this kit product (optional).', 'offerkit-bundle-offers-for-woocommerce' ),
					)
				);
				?>
			</div>

			<div class="options_group">
				<p class="form-field">
					<strong><?php esc_html_e( 'Bundle items', 'offerkit-bundle-offers-for-woocommerce' ); ?></strong>
				</p>
				<p class="form-field description">
					<?php esc_html_e( 'Search and configure kit components below. Items sync when you save the product, or via Save items in the builder.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
				</p>
				<?php
				$items_json = wp_json_encode(
					isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array()
				);
				if ( ! is_string( $items_json ) ) {
					$items_json = '[]';
				}
				?>
				<input
					type="hidden"
					name="offerkit_items_json"
					id="offerkit_items_json"
					value="<?php echo esc_attr( $items_json ); ?>"
				/>
				<div
					id="offerkit-admin-app"
					class="offerkit-admin"
					data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"
				></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Admin-ajax: persist bundle items from the React builder (free path).
	 *
	 * Free REST is read-only; this authenticated admin-ajax endpoint keeps
	 * "Save items" working without exposing a public REST write API.
	 *
	 * @return void
	 */
	public function ajax_save_items() {
		if ( ! check_ajax_referer( self::AJAX_SAVE_ITEMS_NONCE, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token. Reload the page and try again.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		if ( ! Capabilities::current_user_can_edit_products() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Sorry, you are not allowed to edit products.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		if ( $product_id < 1 ) {
			wp_send_json_error(
				array(
					'message' => __( 'A valid product ID is required.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				400
			);
		}

		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $product_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Sorry, you are not allowed to edit this product.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		$raw_items = isset( $_POST['items'] ) ? wp_unslash( $_POST['items'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$items     = array();
		if ( is_string( $raw_items ) && '' !== $raw_items ) {
			$decoded = json_decode( $raw_items, true );
			if ( is_array( $decoded ) ) {
				$items = $decoded;
			}
		} elseif ( is_array( $raw_items ) ) {
			$items = $raw_items;
		}

		$existing = $this->repository->get( $product_id );
		$base     = null !== $existing
			? $existing->to_array()
			: array(
				'schemaVersion' => Schema_V1::VERSION,
				'type'          => 'fixed',
				'pricing'       => Schema_V1::default_pricing(),
				'items'         => array(),
				'rules'         => Schema_V1::default_rules(),
				'display'       => Schema_V1::default_display(),
				'inventory'     => Schema_V1::default_inventory(),
			);

		$base['items'] = $items;
		$result        = $this->repository->save( $product_id, $base );

		if ( $result->is_failure() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Bundle configuration failed validation.', 'offerkit-bundle-offers-for-woocommerce' ),
					'errors'  => $result->get_errors(),
				),
				400
			);
		}

		$saved  = $this->repository->get( $product_id );
		$config = null !== $saved ? $saved->to_array() : $base;
		Offer_Placement::sync_links( $product_id, $config );
		Offer_Placement::hide_kit_from_catalog( $product_id );

		wp_send_json_success(
			array(
				'productId' => $product_id,
				'enabled'   => $this->repository->is_enabled( $product_id ),
				'config'    => $config,
				'messages'  => $result->get_messages(),
			)
		);
	}

	/**
	 * Persist OfferKit fields on product save.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	public function save_product_data( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return;
		}

		if ( ! Capabilities::current_user_can_edit_products() ) {
			return;
		}

		// `edit_products` does not authorise editing *this* product.
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $product_id ) ) {
			return;
		}

		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		$product_type = isset( $_POST['product-type'] ) ? sanitize_title( wp_unslash( $_POST['product-type'] ) ) : '';
		if ( Bundle_Product_Type::TYPE !== $product_type ) {
			return;
		}

		$enabled = isset( $_POST['offerkit_enabled'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['offerkit_enabled'] ) );

		$existing = $this->repository->get( $product_id );
		$items    = $this->resolve_items_from_request( $existing );

		$fixed_price_raw = isset( $_POST['offerkit_fixed_price'] )
			? sanitize_text_field( wp_unslash( $_POST['offerkit_fixed_price'] ) )
			: '';
		$fixed_price     = ( '' === $fixed_price_raw ) ? null : $fixed_price_raw;

		$requested_type = isset( $_POST['offerkit_bundle_type'] )
			? sanitize_key( wp_unslash( $_POST['offerkit_bundle_type'] ) )
			: 'fixed';
		$existing_type  = null !== $existing ? $existing->get_type() : 'fixed';

		$raw = array(
			'schemaVersion' => Schema_V1::VERSION,
			'type'          => $this->normalize_registered_type( $requested_type, $existing_type ),
			'pricing'       => array(
				'method'        => isset( $_POST['offerkit_pricing_method'] )
					? sanitize_key( wp_unslash( $_POST['offerkit_pricing_method'] ) )
					: 'component_sum',
				'discountType'  => isset( $_POST['offerkit_discount_type'] )
					? sanitize_key( wp_unslash( $_POST['offerkit_discount_type'] ) )
					: 'none',
				'discountValue' => isset( $_POST['offerkit_discount_value'] )
					? sanitize_text_field( wp_unslash( $_POST['offerkit_discount_value'] ) )
					: 0,
				'taxDisplay'    => isset( $_POST['offerkit_tax_display'] )
					? sanitize_key( wp_unslash( $_POST['offerkit_tax_display'] ) )
					: 'inherit',
				'fixedPrice'    => $fixed_price,
			),
			'items'         => $items,
			'rules'         => array(
				'minimumItems'    => $this->nullable_post_value( 'offerkit_rules_minimum_items' ),
				'maximumItems'    => $this->nullable_post_value( 'offerkit_rules_maximum_items' ),
				'minimumSubtotal' => $this->nullable_post_value( 'offerkit_rules_minimum_subtotal' ),
				'maximumSubtotal' => $this->nullable_post_value( 'offerkit_rules_maximum_subtotal' ),
				'allowDuplicates' => isset( $_POST['offerkit_rules_allow_duplicates'] ),
			),
			'display'       => array(
				'layout'           => isset( $_POST['offerkit_display_layout'] )
					? sanitize_key( wp_unslash( $_POST['offerkit_display_layout'] ) )
					: 'cards',
				'position'         => isset( $_POST['offerkit_display_position'] )
					? sanitize_key( wp_unslash( $_POST['offerkit_display_position'] ) )
					: 'before_add_to_cart',
				'showImages'       => isset( $_POST['offerkit_display_show_images'] ),
				'showPrices'       => isset( $_POST['offerkit_display_show_prices'] ),
				'showDescriptions' => isset( $_POST['offerkit_display_show_descriptions'] ),
				'showSavings'      => isset( $_POST['offerkit_display_show_savings'] ),
			),
			'inventory'     => array(
				'trackComponents'   => isset( $_POST['offerkit_inventory_track_components'] ),
				'manageBundleStock' => isset( $_POST['offerkit_inventory_manage_bundle_stock'] ),
			),
		);

		$sanitized = $this->validator->sanitize( $raw );

		if ( ! $enabled ) {
			$this->persist_shell_meta( $product_id, $sanitized );
			$this->meta->update( $product_id, Schema_V1::META_ENABLED, 'no' );
			Offer_Placement::clear_links( $product_id );
			return;
		}

		if ( ! empty( $sanitized['items'] ) ) {
			$result = $this->repository->save( $product_id, $sanitized );
			if ( $result->is_failure() ) {
				$this->store_save_errors( $product_id, $result->get_errors() );
				$this->persist_shell_meta( $product_id, $sanitized );
			}
			$saved  = $this->repository->get( $product_id );
			$config = null !== $saved ? $saved->to_array() : $sanitized;
			Offer_Placement::sync_links( $product_id, $config );
			Offer_Placement::hide_kit_from_catalog( $product_id );
			return;
		}

		$this->persist_shell_meta( $product_id, $sanitized );
		$this->meta->update( $product_id, Schema_V1::META_ENABLED, 'yes' );
		Offer_Placement::sync_links( $product_id, $sanitized );
		Offer_Placement::hide_kit_from_catalog( $product_id );
		$this->store_save_errors(
			$product_id,
			array(
				'items' => __( 'Add at least one bundle item before the kit can be purchased. Settings were saved.', 'offerkit-bundle-offers-for-woocommerce' ),
			)
		);
	}

	/**
	 * Bundle types available in the product-data selector for this plan.
	 *
	 * @return array<string, string>
	 */
	public function get_available_type_options() {
		$type_options = array();
		foreach ( $this->types->all() as $type_id => $type_obj ) {
			$type_options[ $type_id ] = method_exists( $type_obj, 'get_label' )
				? (string) $type_obj->get_label()
				: $this->get_type_label( $type_id );
		}
		if ( empty( $type_options ) ) {
			$type_options = array(
				'fixed' => __( 'Fixed', 'offerkit-bundle-offers-for-woocommerce' ),
			);
		}

		/**
		 * Filters bundle type options shown in the kit product data selector.
		 *
		 * Extensions may restrict or append kit types without hardcoding their
		 * identifiers in the Free product-data panel.
		 *
		 * @param array<string, string> $type_options Type id => label.
		 * @param Type_Registry         $types        Registered types.
		 */
		if ( function_exists( 'apply_filters' ) ) {
			$type_options = apply_filters( 'offerkit_bundle_types', $type_options, $this->types );
		}

		if ( empty( $type_options ) ) {
			$type_options['fixed'] = __( 'Fixed', 'offerkit-bundle-offers-for-woocommerce' );
		}

		return $type_options;
	}

	/**
	 * Prevent a product-data POST from creating a type with no implementation.
	 *
	 * Existing unavailable configurations are preserved so an unrelated product
	 * save does not destroy settings owned by a temporarily missing extension.
	 *
	 * @param string $requested_type Submitted type.
	 * @param string $existing_type  Stored type.
	 * @return string
	 */
	public function normalize_registered_type( $requested_type, $existing_type = 'fixed' ) {
		$requested_type = sanitize_key( (string) $requested_type );
		$existing_type  = sanitize_key( (string) $existing_type );

		if ( $this->types->has( $requested_type ) ) {
			return '' !== $requested_type ? $requested_type : 'fixed';
		}

		if ( '' !== $existing_type && $requested_type === $existing_type ) {
			return $existing_type;
		}

		return 'fixed';
	}

	/**
	 * Prefer hidden JSON from the React builder; fall back to stored items.
	 *
	 * @param \OfferKit\Bundles\Domain\Bundle_Configuration|null $existing Existing config.
	 * @return array
	 */
	private function resolve_items_from_request( $existing ) {
		if ( isset( $_POST['offerkit_items_json'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_json = wp_unslash( $_POST['offerkit_items_json'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( is_string( $raw_json ) && '' !== $raw_json ) {
				$decoded = json_decode( $raw_json, true );
				if ( is_array( $decoded ) ) {
					return $decoded;
				}
			}
		}

		return null !== $existing ? $existing->get_items() : array();
	}

	/**
	 * Render notices from the last product save.
	 *
	 * @return void
	 */
	public function render_save_notices() {
		if ( ! Capabilities::current_user_can_edit_products() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->post_type ) {
			return;
		}

		$product_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $product_id < 1 ) {
			return;
		}

		$errors = get_transient( $this->notice_transient_key( $product_id ) );
		if ( ! is_array( $errors ) || empty( $errors ) ) {
			return;
		}

		delete_transient( $this->notice_transient_key( $product_id ) );

		echo '<div class="notice notice-warning is-dismissible"><p>';
		echo esc_html__( 'OfferKit:', 'offerkit-bundle-offers-for-woocommerce' );
		echo '</p><ul>';
		foreach ( $errors as $message ) {
			echo '<li>' . esc_html( (string) $message ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Persist configuration meta without requiring items (Task 6 shell).
	 *
	 * @param int   $product_id Product ID.
	 * @param array $sanitized  Sanitised configuration.
	 * @return void
	 */
	private function persist_shell_meta( $product_id, array $sanitized ) {
		$pricing = $sanitized['pricing'];

		$this->meta->update( $product_id, Schema_V1::META_SCHEMA_VERSION, (int) $sanitized['schemaVersion'] );
		$this->meta->update( $product_id, Schema_V1::META_BUNDLE_TYPE, $sanitized['type'] );
		$this->meta->update( $product_id, Schema_V1::META_PRICING_METHOD, $pricing['method'] );
		$this->meta->update( $product_id, Schema_V1::META_DISCOUNT_TYPE, $pricing['discountType'] );
		$this->meta->update( $product_id, Schema_V1::META_DISCOUNT_VALUE, $pricing['discountValue'] );
		$this->meta->update( $product_id, Schema_V1::META_TAX_DISPLAY, $pricing['taxDisplay'] );

		if ( null === $pricing['fixedPrice'] ) {
			$this->meta->delete( $product_id, Schema_V1::META_FIXED_PRICE );
		} else {
			$this->meta->update( $product_id, Schema_V1::META_FIXED_PRICE, $pricing['fixedPrice'] );
		}

		$this->meta->update( $product_id, Schema_V1::META_RULES, $sanitized['rules'] );
		$this->meta->update( $product_id, Schema_V1::META_DISPLAY, $sanitized['display'] );
		$this->meta->update( $product_id, Schema_V1::META_INVENTORY, $sanitized['inventory'] );
	}

	/**
	 * Store save errors for the next admin page load.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $errors     Error map.
	 * @return void
	 */
	private function store_save_errors( $product_id, array $errors ) {
		set_transient( $this->notice_transient_key( $product_id ), $errors, MINUTE_IN_SECONDS * 5 );
	}

	/**
	 * Transient key for product save notices.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	private function notice_transient_key( $product_id ) {
		return 'offerkit_product_save_errors_' . (int) $product_id;
	}

	/**
	 * Read a nullable scalar from POST.
	 *
	 * @param string $key POST key.
	 * @return mixed|null
	 */
	private function nullable_post_value( $key ) {
		// Nonce verified in save_product_meta() before this helper runs.
		if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return null;
		}

		$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === $value ) {
			return null;
		}

		return $value;
	}

	/**
	 * Human label for a registered bundle type id.
	 *
	 * @param string $type_id Type id.
	 * @return string
	 */
	private function get_type_label( $type_id ) {
		$labels = array(
			'fixed' => __( 'Fixed', 'offerkit-bundle-offers-for-woocommerce' ),
		);

		return isset( $labels[ $type_id ] ) ? $labels[ $type_id ] : $type_id;
	}
}
