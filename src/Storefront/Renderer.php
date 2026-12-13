<?php
/**
 * Storefront bundle renderer for single product pages.
 *
 * @package OfferKit
 */

namespace OfferKit\Storefront;

use OfferKit\Bundles\Domain\Bundle_Context;
use OfferKit\Bundles\Domain\Price_Result;
use OfferKit\Bundles\Inventory\Inventory_Service;
use OfferKit\Bundles\Pricing\Pricing_Engine;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Types\Type_Registry;
use OfferKit\Core\Escaping;
use OfferKit\Storefront\Offer_Placement;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the bundle selection UI on bundle product pages.
 */
final class Renderer {

	/**
	 * Bundle repository.
	 *
	 * @var Bundle_Repository
	 */
	private $repository;

	/**
	 * Type registry.
	 *
	 * @var Type_Registry
	 */
	private $types;

	/**
	 * Pricing engine.
	 *
	 * @var Pricing_Engine
	 */
	private $pricing;

	/**
	 * Inventory service.
	 *
	 * @var Inventory_Service
	 */
	private $inventory;

	/**
	 * Template loader.
	 *
	 * @var Templates
	 */
	private $templates;

	/**
	 * Whether the auto-placement offer stack was rendered this request.
	 *
	 * @var bool
	 */
	private $stack_rendered = false;

	/**
	 * Tax-display override ('inherit'|'incl'|'excl') for the bundle currently rendering.
	 *
	 * @var string
	 */
	private $tax_display = 'inherit';

	/**
	 * Product driving tax-class resolution for the bundle currently rendering.
	 *
	 * @var \WC_Product|null
	 */
	private $tax_product = null;

	/**
	 * Constructor.
	 *
	 * @param Bundle_Repository $repository Repository.
	 * @param Type_Registry     $types      Types.
	 * @param Pricing_Engine    $pricing    Pricing.
	 * @param Inventory_Service $inventory  Inventory.
	 * @param Templates         $templates  Templates.
	 */
	public function __construct(
		Bundle_Repository $repository,
		Type_Registry $types,
		Pricing_Engine $pricing,
		Inventory_Service $inventory,
		Templates $templates
	) {
		$this->repository = $repository;
		$this->types      = $types;
		$this->pricing    = $pricing;
		$this->inventory  = $inventory;
		$this->templates  = $templates;
	}

	/**
	 * Register WooCommerce product hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'render_before_add_to_cart' ), 15 );
		add_action( 'woocommerce_after_add_to_cart_form', array( $this, 'render_after_add_to_cart_form' ), 5 );
		add_action( 'woocommerce_single_product_summary', array( $this, 'render_before_product_summary' ), 25 );
		add_action( 'woocommerce_after_single_product_summary', array( $this, 'render_after_product_summary' ), 4 );
		// Last-resort if the configured hook never fires on a custom template.
		add_action( 'woocommerce_single_product_summary', array( $this, 'render_summary_fallback' ), 55 );
	}

	/**
	 * @return void
	 */
	public function render_before_add_to_cart() {
		$this->maybe_render_stack( 'before_add_to_cart' );
	}

	/**
	 * @return void
	 */
	public function render_after_add_to_cart_form() {
		$this->maybe_render_stack( 'after_add_to_cart' );
	}

	/**
	 * @return void
	 */
	public function render_before_product_summary() {
		$this->maybe_render_stack( 'before_product_summary' );
	}

	/**
	 * @return void
	 */
	public function render_after_product_summary() {
		$this->maybe_render_stack( 'after_product_summary' );
	}

	/**
	 * Fallback when the preferred placement hook never fired.
	 *
	 * @return void
	 */
	public function render_summary_fallback() {
		$this->maybe_render_stack( 'summary_fallback' );
	}

	/**
	 * Render the bundle form for a product ID (echo).
	 *
	 * @param int $product_id Bundle product ID.
	 * @return void
	 */
	public function render( $product_id ) {
		$html = $this->render_html( (int) $product_id );
		if ( '' !== $html ) {
			Escaping::allow_css_properties();
			echo wp_kses( $html, Escaping::storefront_tags() );
			Escaping::restore_css_properties();
		}
	}

	/**
	 * Build HTML for a bundle product.
	 *
	 * @param int $product_id Bundle product ID.
	 * @return string
	 */
	public function render_html( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id > 0 && ! Offer_Placement::is_live( $product_id ) ) {
			return '';
		}

		$view = $this->build_view_model( $product_id );
		if ( empty( $view ) ) {
			return '';
		}

		return $this->templates->get_template_html(
			'bundle/form',
			array(
				'offerkit_view' => $view,
				// Legacy key for theme overrides that still expect $view.
				'view'       => $view,
			)
		);
	}

	/**
	 * Build the storefront view model for templates / JS.
	 *
	 * @param int $product_id Bundle product ID.
	 * @return array<string, mixed>
	 */
	/**
	 * Whether any required component product has been deleted.
	 *
	 * @param array $config Bundle configuration.
	 * @return bool
	 */
	private function has_missing_required_component( array $config ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$items = isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			// Optional items simply drop out of the offer; only required ones break it.
			$required = ! array_key_exists( 'required', $item ) || ! empty( $item['required'] );
			if ( ! $required ) {
				continue;
			}

			$product_id = isset( $item['productId'] ) ? (int) $item['productId'] : 0;
			if ( $product_id < 1 || ! wc_get_product( $product_id ) ) {
				return true;
			}
		}

		return false;
	}

	public function build_view_model( $product_id ) {
		$product_id = (int) $product_id;
		/**
		 * Resolve a product ID (e.g. WPML / Polylang current language).
		 *
		 * @param int $product_id Product ID.
		 */
		$product_id = (int) apply_filters( 'offerkit_resolve_product_id', $product_id );
		if ( $product_id < 1 || ! $this->is_bundle_product( $product_id ) ) {
			return array();
		}

		$configuration = $this->repository->get( $product_id );
		if ( null === $configuration ) {
			return array();
		}

		$config = $configuration->to_array();

		// Suppress the offer entirely when a required component no longer exists.
		if ( $this->has_missing_required_component( $config ) ) {
			return array();
		}

		$pricing_config    = isset( $config['pricing'] ) && is_array( $config['pricing'] ) ? $config['pricing'] : array();
		$this->tax_display = isset( $pricing_config['taxDisplay'] ) ? (string) $pricing_config['taxDisplay'] : 'inherit';
		$this->tax_product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$variation_lists   = array();
		$ui_selected       = $this->default_selection( $config, $variation_lists );
		$selected          = $this->selection_for_post( $ui_selected );
		$context           = new Bundle_Context( $product_id, $config, $selected, array( 'bundle' => 1 ) );

		$type_id = isset( $config['type'] ) ? (string) $config['type'] : 'fixed';
		$type    = $this->types->get( $type_id );
		if ( null === $type ) {
			return array();
		}
		$price = $type->calculate_price( $context );

		$availability = $this->inventory->get_availability( $context );
		$display      = isset( $config['display'] ) && is_array( $config['display'] ) ? $config['display'] : array();
		$rules        = isset( $config['rules'] ) && is_array( $config['rules'] ) ? $config['rules'] : array();
		$layout       = isset( $display['layout'] ) ? (string) $display['layout'] : 'stacked';
		if ( in_array( $layout, array( 'list', 'stacked', 'collapsible' ), true ) ) {
			$layout = 'stacked';
		} elseif ( in_array( $layout, array( 'cards', 'compact' ), true ) ) {
			$layout = 'compact';
		} else {
			$layout = 'stacked';
		}

		$component_map = array();
		foreach ( $availability->get_components() as $row ) {
			if ( isset( $row['id'] ) ) {
				$component_map[ (string) $row['id'] ] = $row;
			}
		}

		$config_items = isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array();
		$selected_by  = array();
		foreach ( $ui_selected as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) ) {
				$selected_by[ (string) $row['id'] ] = $row;
			}
		}

		$items = array();
		foreach ( $config_items as $config_item ) {
			if ( ! is_array( $config_item ) ) {
				continue;
			}
			$id      = isset( $config_item['id'] ) ? (string) $config_item['id'] : '';
			$row     = isset( $selected_by[ $id ] )
				? array_merge( $config_item, $selected_by[ $id ] )
				: $config_item;
			$row['options'] = $variation_lists[ $row['productId'] ?? 0 ] ?? array();
			$items[] = $this->enrich_item( $row, $price, $component_map, $display );
		}

		$prices                   = $this->format_prices( $price );
		$prices['selected_count'] = count( $selected );
		$postable                 = $selected;
		$style                    = ( isset( $display['style'] ) && is_array( $display['style'] ) )
			? $display['style']
			: array();

		$view = array(
			'product_id'      => $product_id,
			'type'            => $type_id,
			'items'           => $items,
			'selected'        => $postable,
			'selected_json'   => wp_json_encode( $postable ),
			'prices'          => $prices,
			'pricing'         => isset( $config['pricing'] ) && is_array( $config['pricing'] ) ? $config['pricing'] : array(),
			'rules'           => $rules,
			'display'         => $display,
			'style'           => $style,
			'layout'          => $layout,
			'layout_class'    => 'offerkit-layout--' . $layout,
			'max_purchasable' => $availability->get_max_quantity(),
			'is_available'    => $availability->is_available(),
			'errors'          => $availability->is_available()
				? array()
				: array( __( 'This bundle is currently unavailable.', 'offerkit-bundle-offers-for-woocommerce' ) ),
			'field_name'      => 'offerkit_selected',
			'templates'       => $this->templates,
		);

		/**
		 * Filter the storefront view model before rendering.
		 *
		 * @param array $view       View model.
		 * @param int   $product_id Product ID.
		 */
		$view = apply_filters( 'offerkit_storefront_view_model', $view, $product_id );

		return is_array( $view ) ? $view : array();
	}

	/**
	 * Maybe render for the configured display position.
	 *
	 * @param string $position Expected position key.
	 * @return void
	 */
	/**
	 * Render all auto-placement offers for this page as one stack.
	 *
	 * @param string $hook_position Placement key for the current hook.
	 * @return void
	 */
	private function maybe_render_stack( $hook_position ) {
		if ( $this->stack_rendered || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		$settings = \OfferKit\Admin\Settings\Settings_Page::get_settings();
		if ( isset( $settings['auto_placement'] ) && 'no' === $settings['auto_placement'] ) {
			return;
		}

		$stack_position = isset( $settings['default_position'] ) ? (string) $settings['default_position'] : 'after_add_to_cart';
		if ( 'shortcode_only' === $stack_position ) {
			return;
		}

		$matches = ( $stack_position === $hook_position );
		if ( ! $matches && 'summary_fallback' === $hook_position ) {
			$matches = true;
		}
		if ( ! $matches ) {
			return;
		}

		$page_product_id = (int) get_the_ID();
		$kit_ids         = Offer_Placement::resolve_kits_for_product_page( $page_product_id );

		$overlaps = isset( $settings['bundle_overlaps'] ) ? (string) $settings['bundle_overlaps'] : 'allow';
		if ( 'prevent' === $overlaps ) {
			$kit_ids = array_slice( $kit_ids, 0, 1 );
		}

		$htmls  = array();
		$titles = array();

		foreach ( $kit_ids as $kit_id ) {
			$kit_id = (int) $kit_id;
			if ( $kit_id < 1 || ! $this->repository->is_enabled( $kit_id ) ) {
				continue;
			}

			$configuration = $this->repository->get( $kit_id );
			if ( null === $configuration ) {
				continue;
			}

			$display = $configuration->get_display();
			if ( array_key_exists( 'autoPlacement', $display ) && empty( $display['autoPlacement'] ) ) {
				continue;
			}
			$offer_position = isset( $display['position'] ) ? (string) $display['position'] : '';
			if ( 'shortcode_only' === $offer_position ) {
				continue;
			}

			$html = $this->render_html_for_page( $kit_id, $page_product_id );
			if ( '' === $html ) {
				continue;
			}

			$htmls[]  = $html;
			$titles[] = $this->offer_stack_title( $configuration, $kit_id );
		}

		/**
		 * Let separately installed offer renderers join the product stack.
		 *
		 * @param array{offers: string[], titles: string[]} $stack           Stack payload.
		 * @param int                                      $page_product_id Product page ID.
		 */
		$stack  = apply_filters(
			'offerkit_product_offer_stack',
			array(
				'offers' => $htmls,
				'titles' => $titles,
			),
			$page_product_id
		);
		$htmls  = isset( $stack['offers'] ) && is_array( $stack['offers'] ) ? $stack['offers'] : array();
		$titles = isset( $stack['titles'] ) && is_array( $stack['titles'] ) ? $stack['titles'] : array();

		if ( empty( $htmls ) ) {
			return;
		}

		$this->stack_rendered = true;
		$stack_heading        = isset( $settings['stack_heading'] ) ? (string) $settings['stack_heading'] : '';
		if ( '' === trim( $stack_heading ) ) {
			$stack_heading = __( 'Choose how you want to buy', 'offerkit-bundle-offers-for-woocommerce' );
		}
		$stack_html = $this->templates->get_template_html(
			'bundle/offers-stack',
			array(
				'offerkit_offers'  => $htmls,
				'offerkit_titles'  => $titles,
				'offerkit_heading' => $stack_heading,
				'offerkit_style'   => array(
					'accent'      => isset( $settings['stack_accent'] ) ? (string) $settings['stack_accent'] : '#2271b1',
					'header_bg'   => isset( $settings['stack_header_bg'] ) ? (string) $settings['stack_header_bg'] : '#f0f6fc',
					'border'      => isset( $settings['stack_border'] ) ? (string) $settings['stack_border'] : '#dcdcde',
					'text'        => isset( $settings['stack_text'] ) ? (string) $settings['stack_text'] : '#1d2327',
					'accent_text' => isset( $settings['stack_accent_text'] ) ? (string) $settings['stack_accent_text'] : '#ffffff',
					'radius'      => isset( $settings['stack_radius'] ) ? (string) $settings['stack_radius'] : '8',
					'open_first'  => ! isset( $settings['stack_open_first'] ) || 'yes' === $settings['stack_open_first'],
				),
			)
		);
		if ( '' !== $stack_html ) {
			Escaping::allow_css_properties();
			echo wp_kses( $stack_html, Escaping::storefront_tags() );
			Escaping::restore_css_properties();
		}
	}

	/**
	 * @param \OfferKit\Bundles\Domain\Bundle_Configuration $configuration Config.
	 * @param int                                                    $kit_id        Kit ID.
	 * @return string
	 */
	private function offer_stack_title( $configuration, $kit_id ) {
		$display = $configuration->get_display();
		if ( ! empty( $display['label'] ) ) {
			return (string) $display['label'];
		}

		$type = $configuration->get_type();
		if ( 'fixed' === $type ) {
			return __( 'Bundle & save', 'offerkit-bundle-offers-for-woocommerce' );
		}

		$title = get_the_title( $kit_id );
		return is_string( $title ) && '' !== $title ? $title : __( 'Special offer', 'offerkit-bundle-offers-for-woocommerce' );
	}

	/**
	 * Build HTML for a kit scoped to the current product page.
	 *
	 * @param int $kit_id          Kit product ID.
	 * @param int $page_product_id Current product page ID.
	 * @return string
	 */
	private function render_html_for_page( $kit_id, $page_product_id ) {
		$view = $this->build_view_model( (int) $kit_id );
		if ( empty( $view ) ) {
			return '';
		}

		$view['host_product_id'] = (int) $page_product_id;
		$view                    = $this->apply_stock_availability( $view );

		return $this->templates->get_template_html(
			'bundle/form',
			array(
				'offerkit_view' => $view,
				'view'       => $view,
			)
		);
	}

	/**
	 * Resolve the initial choices before calculating prices or checking inventory.
	 *
	 * @param array $config          Configuration array.
	 * @param array $variation_lists Per-render cache of WooCommerce options.
	 * @return array<int, array<string, mixed>>
	 */
	private function default_selection( array $config, array &$variation_lists = array() ) {
		$items    = isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array();
		$selected = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$required = ! isset( $item['required'] ) || ! empty( $item['required'] );
			$qty      = isset( $item['defaultQuantity'] ) ? max( 0, (int) $item['defaultQuantity'] ) : 1;
			if ( ! $required && $qty < 1 ) {
				$qty = 0;
			}
			if ( $required && $qty < 1 ) {
				$qty = 1;
			}

			$product_id   = (int) ( $item['productId'] ?? 0 );
			$variation_id = (int) ( $item['variationId'] ?? 0 );
			if ( ! empty( $item['shopperChoosesVariation'] ) && $product_id && function_exists( 'wc_get_product' ) ) {
				if ( ! isset( $variation_lists[ $product_id ] ) ) {
					$parent = wc_get_product( $product_id );
					$variation_lists[ $product_id ] = $parent && method_exists( $parent, 'get_available_variations' )
						? (array) $parent->get_available_variations()
						: array();
				}
				$first = 0;
				foreach ( $variation_lists[ $product_id ] as $option ) {
					if ( ! self::can_choose( $option ) ) {
						continue;
					}
					$id    = (int) $option['variation_id'];
					$first = $first ? $first : $id;
					if ( $variation_id === $id ) {
						$first = $id;
						break;
					}
				}
				$variation_id = $first;
			}

			$selected[] = array(
				'id'          => isset( $item['id'] ) ? (string) $item['id'] : '',
				'productId'   => $product_id,
				'variationId' => $variation_id,
				'quantity'    => $qty,
				'required'    => $required,
				'selected'    => $required || $qty > 0,
			);
		}

		return $selected;
	}

	/** Whether this variation can be selected in the storefront. */
	private static function can_choose( $variation ) {
		return ! empty( $variation['variation_id'] ) && ! empty( $variation['is_in_stock'] )
			&& ( $variation['variation_is_active'] ?? true ) && ( $variation['is_purchasable'] ?? true );
	}

	/**
	 * Enrich a config/selection row for the template.
	 *
	 * @param array        $item          Item row.
	 * @param Price_Result $price         Price result.
	 * @param array        $component_map Availability by item id.
	 * @param array        $display       Display flags.
	 * @return array<string, mixed>
	 */
	private function enrich_item( array $item, Price_Result $price, array $component_map, array $display ) {
		$item_id      = isset( $item['id'] ) ? (string) $item['id'] : '';
		$product_id   = isset( $item['productId'] ) ? (int) $item['productId'] : 0;
		$variation_id = isset( $item['variationId'] ) ? (int) $item['variationId'] : 0;
		$qty          = isset( $item['quantity'] ) ? max( 0, (int) $item['quantity'] ) : 0;
		$required     = ! empty( $item['required'] );
		$lookup_id    = $variation_id > 0 ? $variation_id : $product_id;
		$product      = ( $lookup_id > 0 && function_exists( 'wc_get_product' ) ) ? wc_get_product( $lookup_id ) : null;

		$name        = $product ? $product->get_name() : '';
		$image_html  = '';
		$image_url   = '';
		$description = '';
		$permalink   = '';

		if ( $product ) {
			$permalink = $product->get_permalink();
			if ( ! empty( $display['showImages'] ) && function_exists( 'woocommerce_get_product_thumbnail' ) ) {
				$image_html = $product->get_image( 'woocommerce_thumbnail', array( 'class' => 'offerkit-item__image' ) );
			}
			$image_id = (int) $product->get_image_id();
			if ( $image_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
				$image_url = (string) wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' );
			}
			if ( ! empty( $display['showDescriptions'] ) ) {
				$description = $product->get_short_description();
			}
		}

		$decimals     = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		$line_amounts = $price->get_line_amounts();
		$line_total   = isset( $line_amounts[ $item_id ] ) ? (string) $line_amounts[ $item_id ] : null;
		$unit_price   = '0.00';

		$catalog_unit = '0.00';
		if ( $product && method_exists( $product, 'get_price' ) ) {
			$catalog_unit = number_format( (float) $product->get_price(), $decimals, '.', '' );
		}

		if ( null !== $line_total && $qty > 0 ) {
			$unit_price = number_format( (float) $line_total / $qty, $decimals, '.', '' );
		} elseif ( null !== $line_total ) {
			$unit_price = $line_total;
		} else {
			$unit_price = $catalog_unit;
			$line_total = number_format( (float) $unit_price * max( 1, $qty ), $decimals, '.', '' );
		}

		if ( null === $line_total ) {
			$line_total = '0.00';
		}

		$compare_qty       = max( 1, $qty > 0 ? $qty : 1 );
		$compare_unit      = $catalog_unit;
		$compare_line      = number_format( (float) $compare_unit * $compare_qty, $decimals, '.', '' );
		$has_line_discount = (float) $compare_line > ( (float) $line_total + 0.0001 );
		$line_discount     = $has_line_discount
			? number_format( (float) $compare_line - (float) $line_total, $decimals, '.', '' )
			: '0.00';
		$savings_percent   = $has_line_discount && (float) $compare_line > 0
			? (int) round( ( ( (float) $compare_line - (float) $line_total ) / (float) $compare_line ) * 100 )
			: 0;

		$availability = isset( $component_map[ $item_id ] ) ? $component_map[ $item_id ] : array();
		$max_bundles  = array_key_exists( 'max_bundles', $availability ) ? $availability['max_bundles'] : null;
		$in_stock     = null === $max_bundles || (int) $max_bundles >= 1;

		$stock_status_code = 'instock';
		if ( $product && method_exists( $product, 'get_stock_status' ) ) {
			$stock_status_code = (string) $product->get_stock_status();
		}
		if ( ! $in_stock && 'instock' === $stock_status_code ) {
			$stock_status_code = 'outofstock';
		}
		$backorders_allowed = $product
			&& method_exists( $product, 'backorders_allowed' )
			&& $product->backorders_allowed();
		if ( in_array( $stock_status_code, array( 'outofstock', 'onbackorder' ), true )
			&& ! $backorders_allowed
		) {
			$in_stock = false;
		}

		$min_qty = isset( $item['minimumQuantity'] ) ? max( 0, (int) $item['minimumQuantity'] ) : ( $required ? 1 : 0 );
		$max_qty = isset( $item['maximumQuantity'] ) ? max( 0, (int) $item['maximumQuantity'] ) : 999;
		if ( isset( $item['maximumQuantity'] ) && (int) $item['maximumQuantity'] < 1 && ! $required ) {
			$max_qty = 999;
		}

		$adjustable      = ! isset( $item['customerAdjustable'] ) || ! empty( $item['customerAdjustable'] );
		$shopper_chooses = ! empty( $item['shopperChoosesVariation'] );
		$variations      = array();
		$attribute_label = __( 'Options', 'offerkit-bundle-offers-for-woocommerce' );

		if ( $shopper_chooses && $product_id > 0 && function_exists( 'wc_get_product' ) ) {
			$parent = wc_get_product( $product_id );
			if ( $parent && method_exists( $parent, 'is_type' ) && $parent->is_type( 'variable' ) ) {
				$name      = $parent->get_name();
				$permalink = $parent->get_permalink();
				if ( ! empty( $display['showImages'] ) && method_exists( $parent, 'get_image' ) ) {
					$image_html = $parent->get_image( 'woocommerce_thumbnail', array( 'class' => 'offerkit-item__image' ) );
				}
				$image_id = (int) $parent->get_image_id();
				if ( $image_id > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
					$image_url = (string) wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' );
				}

				$attrs = method_exists( $parent, 'get_variation_attributes' ) ? $parent->get_variation_attributes() : array();
				if ( is_array( $attrs ) && count( $attrs ) === 1 ) {
					$keys            = array_keys( $attrs );
					$key             = (string) reset( $keys );
					$attribute_label = function_exists( 'wc_attribute_label' )
						? wc_attribute_label( $key )
						: ucwords( str_replace( array( 'attribute_', 'pa_', '-' ), array( '', '', ' ' ), $key ) );
				}

				if ( method_exists( $parent, 'get_available_variations' ) ) {
					foreach ( $item['options'] as $variation ) {
						if ( ! is_array( $variation ) || empty( $variation['variation_id'] ) ) {
							continue;
						}
						$vid   = (int) $variation['variation_id'];
						$attrs = isset( $variation['attributes'] ) && is_array( $variation['attributes'] )
							? $variation['attributes']
							: array();
						$label = implode(
							' / ',
							array_filter(
								array_map(
									static function ( $value ) {
										return is_string( $value ) ? $value : '';
									},
									array_values( $attrs )
								)
							)
						);
						if ( '' === $label ) {
							$label = sprintf(
								/* translators: %d: variation id */
								__( 'Variation #%d', 'offerkit-bundle-offers-for-woocommerce' ),
								$vid
							);
						}
						$v_price      = isset( $variation['display_price'] ) ? (float) $variation['display_price'] : 0.0;
						$variations[] = array(
							'id'         => $vid,
							'label'      => $label,
							'unit_price' => number_format( $v_price, $decimals, '.', '' ),
							'price_html' => $this->format_price_html( number_format( $v_price, $decimals, '.', '' ) ),
							'in_stock'   => self::can_choose( $variation ),
						);
					}
				}
			}
		}

		if ( $shopper_chooses ) {
			$any_variation_in_stock = false;
			foreach ( $variations as $variation_row ) {
				if ( ! empty( $variation_row['in_stock'] ) ) {
					$any_variation_in_stock = true;
					break;
				}
			}
			if ( ! $any_variation_in_stock ) {
				$in_stock          = false;
				$stock_status_code = 'outofstock';
			}
		}

		return array(
			'id'                        => $item_id,
			'product_id'                => $product_id,
			'variation_id'              => $variation_id,
			'name'                      => $name,
			'permalink'                 => $permalink,
			'image_html'                => $image_html,
			'image_url'                 => $image_url,
			'description'               => $description,
			'quantity'                  => $qty,
			'default_quantity'          => isset( $item['defaultQuantity'] ) ? (int) $item['defaultQuantity'] : $qty,
			'minimum_quantity'          => $min_qty,
			'maximum_quantity'          => $max_qty,
			'customer_adjustable'       => $adjustable,
			'shopper_chooses_variation' => $shopper_chooses,
			'variations'                => $variations,
			'attribute_label'           => $attribute_label,
			'required'                  => $required,
			'selected'                  => ! empty( $item['selected'] ) || ( $required && $qty > 0 ),
			'unit_price'                => $unit_price,
			'line_total'                => $line_total,
			'compare_unit_price'        => $compare_unit,
			'compare_line_total'        => $compare_line,
			'line_discount'             => $line_discount,
			'savings_percent'           => $savings_percent,
			'has_discount'              => $has_line_discount,
			'price_html'                => $this->format_price_html( $unit_price ),
			'compare_price_html'        => $has_line_discount ? $this->format_price_html( $compare_unit ) : '',
			'line_price_html'           => $this->format_price_html( $line_total ),
			'compare_line_price_html'   => $has_line_discount ? $this->format_price_html( $compare_line ) : '',
			'in_stock'                  => $in_stock,
			'stock_status_code'         => $stock_status_code,
			'stock_status'              => $this->format_stock_status_label( $stock_status_code, $in_stock ),
			'max_bundles'               => $max_bundles,
			'discount_type'             => isset( $item['discountType'] ) ? (string) $item['discountType'] : 'none',
			'discount_value'            => isset( $item['discountValue'] ) ? $item['discountValue'] : 0,
		);
	}

	/**
	 * Human-readable stock status for storefront badges.
	 *
	 * @param string $code     WC stock status code.
	 * @param bool   $in_stock Whether the line is purchasable in this offer.
	 * @return string
	 */
	private function format_stock_status_label( $code, $in_stock ) {
		$code = is_string( $code ) ? $code : '';
		if ( 'onbackorder' === $code ) {
			return __( 'On backorder', 'offerkit-bundle-offers-for-woocommerce' );
		}
		if ( 'outofstock' === $code || ! $in_stock ) {
			return __( 'Out of stock', 'offerkit-bundle-offers-for-woocommerce' );
		}
		return __( 'In stock', 'offerkit-bundle-offers-for-woocommerce' );
	}

	/**
	 * Disable the offer when any included component is unavailable, and name them.
	 *
	 * @param array $view Storefront view model.
	 * @return array
	 */
	private function apply_stock_availability( array $view ) {
		$items = isset( $view['items'] ) && is_array( $view['items'] ) ? $view['items'] : array();
		if ( empty( $items ) ) {
			return $view;
		}

		$type_id     = isset( $view['type'] ) ? (string) $view['type'] : 'fixed';
		$unavailable = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$required = ! array_key_exists( 'required', $item ) || ! empty( $item['required'] );
			$qty      = isset( $item['quantity'] ) ? (int) $item['quantity'] : 0;
			$selected = ! empty( $item['selected'] ) || ( $required && $qty > 0 );
			$counts   = $required || $selected || 'fixed' === $type_id;
			if ( ! $counts ) {
				continue;
			}
			if ( ! array_key_exists( 'in_stock', $item ) || ! empty( $item['in_stock'] ) ) {
				continue;
			}

			$name   = isset( $item['name'] ) && '' !== (string) $item['name']
				? (string) $item['name']
				: __( 'Product', 'offerkit-bundle-offers-for-woocommerce' );
			$status = isset( $item['stock_status'] ) && '' !== (string) $item['stock_status']
				? (string) $item['stock_status']
				: __( 'Out of stock', 'offerkit-bundle-offers-for-woocommerce' );

			$unavailable[] = array(
				'id'     => isset( $item['id'] ) ? (string) $item['id'] : '',
				'name'   => $name,
				'status' => $status,
			);
		}

		$view['unavailable_items'] = $unavailable;

		if ( empty( $unavailable ) ) {
			return $view;
		}

		$view['is_available']    = false;
		$view['max_purchasable'] = 0;

		$errors   = array();
		$errors[] = __( 'This offer is unavailable because some products are not in stock.', 'offerkit-bundle-offers-for-woocommerce' );
		foreach ( $unavailable as $row ) {
			$errors[] = sprintf(
				/* translators: 1: product name, 2: stock status (e.g. Out of stock) */
				__( '%1$s — %2$s', 'offerkit-bundle-offers-for-woocommerce' ),
				$row['name'],
				$row['status']
			);
		}
		$view['errors'] = $errors;

		return $view;
	}

	/**
	 * Format price result for templates / localization.
	 *
	 * @param Price_Result $price Price result.
	 * @return array<string, mixed>
	 */
	private function format_prices( Price_Result $price ) {
		$subtotal = (float) $price->get_subtotal();
		$discount = (float) $price->get_discount_total();
		$percent  = ( $subtotal > 0 && $discount > 0 )
			? (int) round( ( $discount / $subtotal ) * 100 )
			: 0;

		return array(
			'subtotal'        => $price->get_subtotal(),
			'discount_total'  => $price->get_discount_total(),
			'total'           => $price->get_total(),
			'line_amounts'    => $price->get_line_amounts(),
			'subtotal_html'   => $this->format_price_html( $price->get_subtotal() ),
			'discount_html'   => $this->format_price_html( $price->get_discount_total() ),
			'total_html'      => $this->format_price_html( $price->get_total() ),
			'subtotal_plain'  => $this->format_price_plain( $price->get_subtotal() ),
			'total_plain'     => $this->format_price_plain( $price->get_total() ),
			'savings'         => $price->get_discount_total(),
			'savings_html'    => $this->format_price_html( $price->get_discount_total() ),
			'savings_percent' => $percent,
			'selected_count'  => 0,
		);
	}

	/**
	 * Count selected lines with quantity &gt; 0.
	 *
	 * @param array $selected Selection rows.
	 * @return int
	 */
	private function count_selected( array $selected ) {
		return count( $this->selection_for_post( $selected ) );
	}

	/**
	 * Rows safe to post to Cart_Hooks (omit unchecked optionals; cart uses max(1, qty)).
	 *
	 * @param array $selected Full UI selection.
	 * @return array<int, array<string, mixed>>
	 */
	private function selection_for_post( array $selected ) {
		$out = array();
		foreach ( $selected as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$qty      = isset( $row['quantity'] ) ? (int) $row['quantity'] : 0;
			$required = ! empty( $row['required'] );
			$picked   = ! isset( $row['selected'] ) || ! empty( $row['selected'] );
			if ( $qty < 1 || ( ! $required && ! $picked ) ) {
				continue;
			}
			$out[] = array(
				'id'          => isset( $row['id'] ) ? (string) $row['id'] : '',
				'productId'   => isset( $row['productId'] ) ? (int) $row['productId'] : 0,
				'variationId' => isset( $row['variationId'] ) ? (int) $row['variationId'] : 0,
				'quantity'    => $qty,
				'required'    => $required,
			);
		}
		return $out;
	}

	/**
	 * Format a money amount with WooCommerce helpers when available.
	 *
	 * @param string|float $amount Amount.
	 * @return string
	 */
	private function format_price_html( $amount ) {
		if ( function_exists( 'wc_price' ) ) {
			return wc_price( Price_Display::for_display( (float) $amount, $this->tax_product, $this->tax_display ) );
		}

		return esc_html( (string) $amount );
	}

	/**
	 * Plain-text price for buttons / attributes (decode &#36; etc.).
	 *
	 * @param string|float $amount Amount.
	 * @return string
	 */
	private function format_price_plain( $amount ) {
		$html = $this->format_price_html( $amount );
		$text = wp_strip_all_tags( (string) $html );
		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * @param int $product_id Product id.
	 * @return bool
	 */
	private function is_bundle_product( $product_id ) {
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );
		return $product && Bundle_Product_Type::TYPE === $product->get_type();
	}
}
