<?php
/**
 * Free admin-ajax handlers for the Create Offer wizard (kit saves).
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Offers;

use OfferKit\Bundles\Contracts\Meta_Store_Interface;
use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Storefront\Offer_Placement;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Schema\Schema_V1;
use OfferKit\Bundles\Types\Type_Registry;
use OfferKit\Bundles\Validation\Configuration_Validator;
use OfferKit\Core\Capabilities;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Persists kit offers from the Offers wizard via admin-ajax (Freemius-safe).
 */
final class Offer_Wizard_Ajax {

	/**
	 * Ajax action name (save kit).
	 */
	const ACTION = 'offerkit_offer_wizard_save';

	/**
	 * Ajax action name (load an offer for edit).
	 */
	const ACTION_GET = 'offerkit_offer_wizard_get';

	/**
	 * Ajax action name (enable/disable from the overview list).
	 */
	const ACTION_TOGGLE = 'offerkit_toggle_offer';

	/**
	 * Ajax action name (delete / remove from the overview list).
	 */
	const ACTION_DELETE = 'offerkit_delete_offer';

	/**
	 * Nonce action (localized as ajaxNonce).
	 */
	const NONCE_ACTION = 'offerkit_offer_wizard';

	/**
	 * @var Bundle_Repository
	 */
	private $repository;

	/**
	 * @var Configuration_Validator
	 */
	private $validator;

	/**
	 * @var Meta_Store_Interface
	 */
	private $meta;

	/**
	 * Installed bundle/offer type implementations.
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
	 * @param Type_Registry           $types      Installed type registry.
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
	 * Register ajax hooks.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax_save' ) );
		add_action( 'wp_ajax_' . self::ACTION_GET, array( $this, 'ajax_get' ) );
		add_action( 'wp_ajax_' . self::ACTION_TOGGLE, array( $this, 'ajax_toggle' ) );
		add_action( 'wp_ajax_' . self::ACTION_DELETE, array( $this, 'ajax_delete' ) );
	}

	/**
	 * Enable or disable a kit without opening the wizard.
	 *
	 * @return void
	 */
	public function ajax_toggle() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token. Reload the page and try again.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		$offer_id = isset( $_POST['offerId'] ) ? absint( wp_unslash( $_POST['offerId'] ) ) : 0;
		$kind     = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'kit';
		$enabled  = isset( $_POST['enabled'] ) ? sanitize_key( wp_unslash( $_POST['enabled'] ) ) : 'no';
		$enabled  = ( 'yes' === $enabled ) ? 'yes' : 'no';

		if ( $offer_id < 1 ) {
			wp_send_json_error(
				array( 'message' => __( 'A valid offer ID is required.', 'offerkit-bundle-offers-for-woocommerce' ) ),
				400
			);
		}

		if ( ! Capabilities::current_user_can_edit_products() ) {
			wp_send_json_error(
				array( 'message' => __( 'Sorry, you are not allowed to edit products.', 'offerkit-bundle-offers-for-woocommerce' ) ),
				403
			);
		}

		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $offer_id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Sorry, you are not allowed to edit this product.', 'offerkit-bundle-offers-for-woocommerce' ) ),
				403
			);
		}

		if ( 'kit' !== $kind ) {
			/**
			 * Let separately installed offer providers handle their own kinds.
			 *
			 * @param array|WP_Error|null $result   Extension result.
			 * @param int                 $offer_id Offer ID.
			 * @param string              $kind     Offer kind.
			 * @param string              $enabled  Normalized yes/no state.
			 */
			$result = apply_filters(
				'offerkit_offer_wizard_toggle_kind',
				null,
				$offer_id,
				$kind,
				$enabled
			);
			if ( is_wp_error( $result ) ) {
				$error_data = $result->get_error_data();
				wp_send_json_error(
					array(
						'message' => $result->get_error_message(),
						'code'    => $result->get_error_code(),
					),
					(int) ( isset( $error_data['status'] ) ? $error_data['status'] : 400 )
				);
			}
			if ( is_array( $result ) ) {
				wp_send_json_success( $result );
			}

			$unsupported = $this->reject_unsupported_kind( $kind );
			wp_send_json_error(
				array(
					'message' => $unsupported->get_error_message(),
					'code'    => $unsupported->get_error_code(),
				),
				400
			);
		}

		if ( 'yes' === $enabled ) {
			$type_id = (string) get_post_meta( $offer_id, Schema_V1::META_BUNDLE_TYPE, true );
			if ( '' !== $type_id && ! $this->types->has( $type_id ) ) {
				wp_send_json_error(
					array(
						'message' => __( 'This offer type is unavailable because its implementation is not installed.', 'offerkit-bundle-offers-for-woocommerce' ),
					),
					400
				);
			}

			$activation = $this->validate_kit_activation( $offer_id );
			if ( is_wp_error( $activation ) ) {
				$error_data = $activation->get_error_data();
				wp_send_json_error(
					array(
						'message' => $activation->get_error_message(),
						'code'    => $activation->get_error_code(),
						'errors'  => isset( $error_data['errors'] ) ? $error_data['errors'] : array(),
					),
					400
				);
			}
		}

		$this->meta->update( $offer_id, Schema_V1::META_ENABLED, $enabled );
		if ( 'yes' === $enabled && function_exists( 'wp_update_post' ) ) {
			$post = get_post( $offer_id );
			if ( $post && 'draft' === $post->post_status ) {
				wp_update_post(
					array(
						'ID'          => $offer_id,
						'post_status' => 'publish',
					)
				);
			}
		}

		wp_send_json_success(
			array(
				'offerId' => $offer_id,
				'enabled' => ( 'yes' === $enabled ),
				'status'  => ( 'yes' === $enabled ) ? 'published' : 'draft',
			)
		);
	}

	/**
	 * Validate that a saved kit is complete enough to be made live.
	 *
	 * @param int $offer_id Kit product ID.
	 * @return true|WP_Error
	 */
	public function validate_kit_activation( $offer_id ) {
		$config = $this->repository->get( (int) $offer_id );
		if ( null === $config ) {
			return new WP_Error(
				'offerkit_offer_incomplete',
				__( 'Finish configuring this offer before making it live.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$raw     = $config->to_array();
		$type_id = isset( $raw['type'] ) ? (string) $raw['type'] : '';
		if ( '' === $type_id || ! $this->types->has( $type_id ) ) {
			return new WP_Error(
				'offerkit_offer_wizard_invalid_type',
				__( 'This offer type is unavailable because its implementation is not installed.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 400 )
			);
		}

		$validation = $this->validator->validate( $raw );
		if ( $validation->is_failure() ) {
			return new WP_Error(
				'offerkit_offer_incomplete',
				__( 'Finish configuring this offer before making it live.', 'offerkit-bundle-offers-for-woocommerce' ),
				array(
					'status' => 400,
					'errors' => $validation->get_errors(),
				)
			);
		}

		return true;
	}

	/**
	 * Delete a kit.
	 *
	 * @return void
	 */
	public function ajax_delete() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token. Reload the page and try again.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		$offer_id = isset( $_POST['offerId'] ) ? absint( wp_unslash( $_POST['offerId'] ) ) : 0;
		$kind     = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : 'kit';

		if ( $offer_id < 1 ) {
			wp_send_json_error(
				array( 'message' => __( 'A valid offer ID is required.', 'offerkit-bundle-offers-for-woocommerce' ) ),
				400
			);
		}

		if ( ! Capabilities::current_user_can_edit_products() ) {
			wp_send_json_error(
				array( 'message' => __( 'Sorry, you are not allowed to edit products.', 'offerkit-bundle-offers-for-woocommerce' ) ),
				403
			);
		}

		if ( 'kit' !== $kind ) {
			/**
			 * Let separately installed offer providers remove their own kinds.
			 *
			 * @param array|WP_Error|null $result   Extension result.
			 * @param int                 $offer_id Offer ID.
			 * @param string              $kind     Offer kind.
			 */
			$result = apply_filters(
				'offerkit_offer_wizard_delete_kind',
				null,
				$offer_id,
				$kind
			);
			if ( is_wp_error( $result ) ) {
				$error_data = $result->get_error_data();
				wp_send_json_error(
					array(
						'message' => $result->get_error_message(),
						'code'    => $result->get_error_code(),
					),
					(int) ( isset( $error_data['status'] ) ? $error_data['status'] : 400 )
				);
			}
			if ( is_array( $result ) ) {
				wp_send_json_success( $result );
			}

			$unsupported = $this->reject_unsupported_kind( $kind );
			wp_send_json_error(
				array(
					'message' => $unsupported->get_error_message(),
					'code'    => $unsupported->get_error_code(),
				),
				400
			);
		}

		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'delete_post', $offer_id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Sorry, you are not allowed to delete this offer.', 'offerkit-bundle-offers-for-woocommerce' ) ),
				403
			);
		}

		$post = get_post( $offer_id );
		if ( ! $post || 'product' !== $post->post_type ) {
			wp_send_json_error(
				array( 'message' => __( 'Offer not found.', 'offerkit-bundle-offers-for-woocommerce' ) ),
				404
			);
		}

		Offer_Placement::clear_links( $offer_id );

		$trashed = wp_trash_post( $offer_id );
		if ( ! $trashed ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not delete the offer. Please try again.', 'offerkit-bundle-offers-for-woocommerce' ) ),
				500
			);
		}

		wp_send_json_success(
			array(
				'offerId' => $offer_id,
				'kind'    => 'kit',
			)
		);
	}

	/**
	 * Ajax entry: load an offer draft for the edit wizard.
	 *
	 * @return void
	 */
	public function ajax_get() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token. Reload the page and try again.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		$product_id = isset( $_REQUEST['productId'] ) ? absint( wp_unslash( $_REQUEST['productId'] ) ) : 0;
		if ( $product_id < 1 && isset( $_REQUEST['id'] ) ) {
			$product_id = absint( wp_unslash( $_REQUEST['id'] ) );
		}

		$permission = $this->can_save( $product_id );
		if ( is_wp_error( $permission ) ) {
			$perm_data = $permission->get_error_data();
			wp_send_json_error(
				array(
					'message' => $permission->get_error_message(),
					'code'    => $permission->get_error_code(),
				),
				(int) ( isset( $perm_data['status'] ) ? $perm_data['status'] : 403 )
			);
		}

		$kind   = isset( $_REQUEST['kind'] ) ? sanitize_key( wp_unslash( $_REQUEST['kind'] ) ) : '';
		$result = $this->get_offer_draft( $product_id, $kind );
		if ( is_wp_error( $result ) ) {
			$data       = array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			);
			$error_data = $result->get_error_data();
			$status     = isset( $error_data['status'] ) ? (int) $error_data['status'] : 404;
			wp_send_json_error( $data, $status );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Load a wizard draft document for a product id.
	 *
	 * Loads kit products directly and lets separately installed providers
	 * resolve other offer kinds through a neutral extension filter.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $kind       Optional kind override.
	 * @return array|WP_Error Draft matching createEmptyDraft() shape.
	 */
	public function get_offer_draft( $product_id, $kind = '' ) {
		$product_id = (int) $product_id;
		$kind       = sanitize_key( (string) $kind );

		if ( $product_id < 1 ) {
			return new WP_Error(
				'offerkit_offer_wizard_not_found',
				__( 'Offer not found.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		$post = function_exists( 'get_post' ) ? get_post( $product_id ) : null;
		if ( ! $post || ! is_object( $post ) ) {
			return new WP_Error(
				'offerkit_offer_wizard_not_found',
				__( 'Offer not found.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		$post_type = isset( $post->post_type ) ? (string) $post->post_type : '';
		if ( '' !== $post_type && 'product' !== $post_type ) {
			return new WP_Error(
				'offerkit_offer_wizard_not_found',
				__( 'Offer not found.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 404 )
			);
		}

		if ( ( '' === $kind || 'kit' === $kind ) && $this->is_kit_product( $product_id ) ) {
			$name   = isset( $post->post_title ) ? (string) $post->post_title : '';
			$status = isset( $post->post_status ) ? (string) $post->post_status : 'draft';
			$bundle = $this->repository->get( $product_id );
			$config = null !== $bundle ? $bundle->to_array() : array(
				'schemaVersion' => Schema_V1::VERSION,
				'type'          => 'fixed',
				'pricing'       => Schema_V1::default_pricing(),
				'items'         => array(),
				'rules'         => Schema_V1::default_rules(),
				'display'       => Schema_V1::default_display(),
				'inventory'     => Schema_V1::default_inventory(),
			);

			return $this->map_kit_config_to_draft( $product_id, $name, $status, $config );
		}

		/**
		 * Let separately installed offer providers load their own draft format.
		 *
		 * @param array|WP_Error|null $result     Extension result.
		 * @param int                 $product_id Product ID.
		 * @param string              $kind       Optional offer kind.
		 * @param object              $post       Product post.
		 */
		$result = apply_filters(
			'offerkit_offer_wizard_get_draft',
			null,
			$product_id,
			$kind,
			$post
		);
		if ( is_array( $result ) || is_wp_error( $result ) ) {
			return $result;
		}

		if ( '' !== $kind && 'kit' !== $kind ) {
			return $this->reject_unsupported_kind( $kind );
		}

		return new WP_Error(
			'offerkit_offer_wizard_not_found',
			__( 'Offer not found.', 'offerkit-bundle-offers-for-woocommerce' ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Map a kit schema config to a wizard draft document.
	 *
	 * @param int                  $product_id Product ID.
	 * @param string               $name       Product title.
	 * @param string               $post_status Post status (draft|publish|…).
	 * @param array<string, mixed> $config     Bundle config array.
	 * @return array<string, mixed>
	 */
	public function map_kit_config_to_draft( $product_id, $name, $post_status, array $config ) {
		$display = ( isset( $config['display'] ) && is_array( $config['display'] ) ) ? $config['display'] : array();
		$label   = isset( $display['label'] ) ? (string) $display['label'] : '';
		if ( '' === $label ) {
			$label = 'BUNDLE & SAVE';
		}

		$style = array();
		if ( isset( $display['style'] ) && is_array( $display['style'] ) ) {
			$style = $display['style'];
		} elseif ( isset( $config['style'] ) && is_array( $config['style'] ) ) {
			$style = $config['style'];
		}

		$pricing = ( isset( $config['pricing'] ) && is_array( $config['pricing'] ) )
			? $config['pricing']
			: Schema_V1::default_pricing();

		$type_id = isset( $config['type'] ) ? sanitize_key( (string) $config['type'] ) : 'fixed';
		if ( '' === $type_id ) {
			$type_id = 'fixed';
		}

		$items     = ( isset( $config['items'] ) && is_array( $config['items'] ) ) ? $config['items'] : array();
		$host_id   = isset( $display['hostProductId'] ) ? (int) $display['hostProductId'] : 0;
		$host_name = '';
		if ( $host_id > 0 && function_exists( 'wc_get_product' ) ) {
			$host_product = wc_get_product( $host_id );
			if ( $host_product ) {
				$host_name = $host_product->get_name();
			}
		}

		return array(
			'kind'            => 'kit',
			'typeId'          => $type_id,
			'name'            => (string) $name,
			'label'           => $label,
			'items'           => $this->enrich_items_for_admin( $items ),
			'rules'           => ( isset( $config['rules'] ) && is_array( $config['rules'] ) ) ? $config['rules'] : array(),
			'pricing'         => $pricing,
			'display'         => $display,
			'style'           => $style,
			'status'          => ( 'publish' === $post_status ) ? 'published' : 'draft',
			'productId'       => (int) $product_id,
			'hostProductId'   => $host_id,
			'hostProductName' => $host_name,
		);
	}

	/**
	 * Attach live product name/image/price/stock for admin UI (_meta).
	 *
	 * @param array<int, mixed> $items Persisted items.
	 * @return array<int, array<string, mixed>>
	 */
	public function enrich_items_for_admin( array $items ) {
		return Admin_Item_Enricher::enrich( $items );
	}

	/**
	 * Whether the product is an OfferKit kit.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	private function is_kit_product( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return false;
		}

		if ( function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $product_id );
			if ( $product && is_object( $product ) && method_exists( $product, 'get_type' )
				&& Bundle_Product_Type::TYPE === $product->get_type() ) {
				return true;
			}
		}

		if ( function_exists( 'has_term' ) && has_term( Bundle_Product_Type::TYPE, 'product_type', $product_id ) ) {
			return true;
		}

		$schema_version = $this->meta->get( $product_id, Schema_V1::META_SCHEMA_VERSION, null );
		return null !== $schema_version && '' !== $schema_version;
	}
	/**
	 * Ajax entry: create/update a kit draft or publish.
	 *
	 * @return void
	 */
	public function ajax_save() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid security token. Reload the page and try again.', 'offerkit-bundle-offers-for-woocommerce' ),
				),
				403
			);
		}

		$kind        = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$unsupported = $this->reject_unsupported_kind( $kind );
		if ( is_wp_error( $unsupported ) ) {
			wp_send_json_error(
				array(
					'message' => $unsupported->get_error_message(),
					'code'    => $unsupported->get_error_code(),
				),
				400
			);
		}

		$product_id = isset( $_POST['productId'] ) ? absint( wp_unslash( $_POST['productId'] ) ) : 0;
		$permission = $this->can_save( $product_id );
		if ( is_wp_error( $permission ) ) {
			$perm_data = $permission->get_error_data();
			wp_send_json_error(
				array(
					'message' => $permission->get_error_message(),
					'code'    => $permission->get_error_code(),
				),
				(int) ( isset( $perm_data['status'] ) ? $perm_data['status'] : 403 )
			);
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'draft';
		if ( ! in_array( $mode, array( 'draft', 'publish' ), true ) ) {
			$mode = 'draft';
		}

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( 'publish' === $mode && '' === $name ) {
			wp_send_json_error(
				array(
					'message' => __( 'An offer name is required to publish.', 'offerkit-bundle-offers-for-woocommerce' ),
					'step'    => 1,
				),
				400
			);
		}
		if ( '' === $name ) {
			$name = __( 'Untitled offer', 'offerkit-bundle-offers-for-woocommerce' );
		}

		$request = array(
			'typeId' => isset( $_POST['typeId'] ) ? sanitize_key( wp_unslash( $_POST['typeId'] ) ) : 'fixed',
			'label'  => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
			'config' => isset( $_POST['config'] ) ? wp_unslash( $_POST['config'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		);

		// Offer type is immutable after creation, including for crafted requests.
		if ( $product_id > 0 ) {
			$existing_type = (string) get_post_meta( $product_id, Schema_V1::META_BUNDLE_TYPE, true );
			if ( '' !== $existing_type ) {
				$request['typeId'] = sanitize_key( $existing_type );
			}
		}

		if ( ! $this->types->has( $request['typeId'] ) ) {
			$existing_type         = $product_id > 0
				? (string) get_post_meta( $product_id, Schema_V1::META_BUNDLE_TYPE, true )
				: '';
			$is_existing_same_type = $product_id > 0 && $existing_type === $request['typeId'];
			if ( ! $is_existing_same_type ) {
				wp_send_json_error(
					array(
						'message' => __( 'This offer type is unavailable because its implementation is not installed.', 'offerkit-bundle-offers-for-woocommerce' ),
						'step'    => 1,
					),
					400
				);
			}
		}

		$config     = $this->build_config_from_request( $request );
		if ( 'publish' === $mode ) {
			$preflight = $this->validate_publish_config( $config );
			if ( is_wp_error( $preflight ) ) {
				$error_data = $preflight->get_error_data();
				wp_send_json_error(
					array(
						'message' => $preflight->get_error_message(),
						'code'    => $preflight->get_error_code(),
						'step'    => isset( $error_data['step'] ) ? $error_data['step'] : 2,
						'errors'  => isset( $error_data['errors'] ) ? $error_data['errors'] : array(),
					),
					400
				);
			}
		}

		$product_id = $this->ensure_kit_product( $product_id, $name, $mode );
		if ( is_wp_error( $product_id ) ) {
			wp_send_json_error(
				array(
					'message' => $product_id->get_error_message(),
					'code'    => $product_id->get_error_code(),
				),
				500
			);
		}

		$permission = $this->can_save( (int) $product_id );
		if ( is_wp_error( $permission ) ) {
			$perm_data = $permission->get_error_data();
			wp_send_json_error(
				array(
					'message' => $permission->get_error_message(),
					'code'    => $permission->get_error_code(),
				),
				(int) ( isset( $perm_data['status'] ) ? $perm_data['status'] : 403 )
			);
		}

		$result = $this->save_kit( (int) $product_id, $config, $mode, $name );
		if ( is_wp_error( $result ) ) {
			$data       = array(
				'message' => $result->get_error_message(),
				'code'    => $result->get_error_code(),
			);
			$error_data = $result->get_error_data();
			if ( isset( $error_data['step'] ) ) {
				$data['step'] = $error_data['step'];
			}
			if ( isset( $error_data['errors'] ) ) {
				$data['errors'] = $error_data['errors'];
			}
			wp_send_json_error( $data, 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Reject kinds this free handler does not support.
	 *
	 * @param string $kind Offer kind.
	 * @return true|WP_Error
	 */
	public function reject_unsupported_kind( $kind ) {
		if ( 'kit' === $kind ) {
			return true;
		}

		return new WP_Error(
			'offerkit_offer_wizard_invalid_kind',
			__( 'Unknown offer kind.', 'offerkit-bundle-offers-for-woocommerce' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Capability gate for wizard saves.
	 *
	 * @param int $product_id Product ID (0 when creating).
	 * @return true|WP_Error
	 */
	public function can_save( $product_id ) {
		if ( ! Capabilities::current_user_can_edit_products() ) {
			return new WP_Error(
				'offerkit_offer_wizard_forbidden',
				__( 'Sorry, you are not allowed to edit products.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		$product_id = (int) $product_id;
		if ( $product_id > 0 && function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $product_id ) ) {
			return new WP_Error(
				'offerkit_offer_wizard_forbidden',
				__( 'Sorry, you are not allowed to edit this product.', 'offerkit-bundle-offers-for-woocommerce' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Build a schema v1 config array from wizard request fields.
	 *
	 * @param array $request Request map with typeId, label, config (JSON string or array).
	 * @return array
	 */
	public function build_config_from_request( array $request ) {
		$type_id = isset( $request['typeId'] ) ? sanitize_key( (string) $request['typeId'] ) : 'fixed';
		if ( '' === $type_id ) {
			$type_id = 'fixed';
		}

		$label = isset( $request['label'] ) ? sanitize_text_field( (string) $request['label'] ) : '';

		$decoded = array();
		$raw     = isset( $request['config'] ) ? $request['config'] : '';
		if ( is_string( $raw ) && '' !== $raw ) {
			$parsed = json_decode( $raw, true );
			if ( is_array( $parsed ) ) {
				$decoded = $parsed;
			}
		} elseif ( is_array( $raw ) ) {
			$decoded = $raw;
		}

		$items     = ( isset( $decoded['items'] ) && is_array( $decoded['items'] ) ) ? $decoded['items'] : array();
		$items     = $this->filter_catalog_component_items( $items );
		$pricing   = ( isset( $decoded['pricing'] ) && is_array( $decoded['pricing'] ) )
			? array_merge( Schema_V1::default_pricing(), $decoded['pricing'] )
			: Schema_V1::default_pricing();
		$rules     = ( isset( $decoded['rules'] ) && is_array( $decoded['rules'] ) )
			? array_merge( Schema_V1::default_rules(), $decoded['rules'] )
			: Schema_V1::default_rules();
		$display   = ( isset( $decoded['display'] ) && is_array( $decoded['display'] ) )
			? array_merge( Schema_V1::default_display(), $decoded['display'] )
			: Schema_V1::default_display();
		$inventory = ( isset( $decoded['inventory'] ) && is_array( $decoded['inventory'] ) )
			? array_merge( Schema_V1::default_inventory(), $decoded['inventory'] )
			: Schema_V1::default_inventory();

		$display['label'] = $label;

		$host_from_request = isset( $request['hostProductId'] ) ? (int) $request['hostProductId'] : 0;
		if ( $host_from_request > 0 ) {
			$display['hostProductId'] = $host_from_request;
		} elseif ( isset( $decoded['hostProductId'] ) ) {
			$display['hostProductId'] = (int) $decoded['hostProductId'];
		} elseif ( ! isset( $display['hostProductId'] ) ) {
			$display['hostProductId'] = 0;
		}

		if ( empty( $display['position'] ) || ! is_string( $display['position'] ) ) {
			$settings            = \OfferKit\Admin\Settings\Settings_Page::get_settings();
			$display['position'] = isset( $settings['default_position'] )
				? (string) $settings['default_position']
				: 'after_add_to_cart';
		}

		if ( array_key_exists( 'autoPlacement', $display ) ) {
			$display['autoPlacement'] = filter_var( $display['autoPlacement'], FILTER_VALIDATE_BOOLEAN );
		} else {
			$display['autoPlacement'] = 'shortcode_only' !== $display['position'];
		}
		if ( 'shortcode_only' === $display['position'] ) {
			$display['autoPlacement'] = false;
		}

		if ( isset( $decoded['style'] ) && is_array( $decoded['style'] ) ) {
			$display['style'] = $decoded['style'];
		} elseif ( ! isset( $display['style'] ) || ! is_array( $display['style'] ) ) {
			$display['style'] = array();
		}

		$config = array(
			'schemaVersion' => Schema_V1::VERSION,
			'type'          => $type_id,
			'pricing'       => $pricing,
			'items'         => $items,
			'rules'         => $rules,
			'display'       => $display,
			'inventory'     => $inventory,
		);

		/**
		 * Filter a wizard configuration after the Free schema is assembled.
		 *
		 * Extensions can add fields owned by their registered type implementation.
		 *
		 * @param array $config  Normalized configuration.
		 * @param array $decoded Decoded wizard payload.
		 */
		return (array) apply_filters( 'offerkit_offer_wizard_build_config', $config, $decoded );
	}

	/**
	 * Ensure a kit product exists and has the OfferKit product type.
	 *
	 * @param int    $product_id Existing product ID (0 to create).
	 * @param string $name       Product title.
	 * @param string $mode       draft|publish.
	 * @return int|WP_Error
	 */
	public function ensure_kit_product( $product_id, $name, $mode ) {
		$product_id = (int) $product_id;
		$status     = 'draft';

		if ( $product_id < 1 ) {
			$inserted = wp_insert_post(
				array(
					'post_title'  => $name,
					'post_type'   => 'product',
					'post_status' => $status,
				),
				true
			);

			if ( is_wp_error( $inserted ) ) {
				return $inserted;
			}

			$product_id = (int) $inserted;
			if ( $product_id < 1 ) {
				return new WP_Error(
					'offerkit_offer_wizard_create_failed',
					__( 'Could not create the kit product.', 'offerkit-bundle-offers-for-woocommerce' )
				);
			}

			$this->set_bundle_product_type( $product_id );
			$this->ensure_kit_sku( $product_id );
			return $product_id;
		}

		$this->set_bundle_product_type( $product_id );
		$this->ensure_kit_sku( $product_id );
		return $product_id;
	}

	/**
	 * Validate a kit before any publish-side product mutation occurs.
	 *
	 * @param array $config Schema configuration.
	 * @return true|WP_Error
	 */
	public function validate_publish_config( array $config ) {
		$sanitized = $this->validator->sanitize( $config );
		$result    = $this->validator->validate( $sanitized );
		if ( $result->is_failure() ) {
			$errors = $result->get_errors();
			$step   = isset( $errors['items'] ) ? 2 : 1;

			return new WP_Error(
				'offerkit_offer_wizard_validation',
				__( 'Offer configuration failed validation.', 'offerkit-bundle-offers-for-woocommerce' ),
				array(
					'status' => 400,
					'step'   => $step,
					'errors' => $errors,
				)
			);
		}

		return true;
	}

	/**
	 * Give a kit a stable SKU so it is identifiable in the products list,
	 * order line items, and CSV exports.
	 *
	 * Never overwrites a SKU a merchant set themselves.
	 *
	 * @param int $product_id Kit product ID.
	 * @return void
	 */
	private function ensure_kit_sku( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! method_exists( $product, 'set_sku' ) ) {
			return;
		}

		if ( '' !== trim( (string) $product->get_sku() ) ) {
			return;
		}

		$sku = 'BP-' . $product_id;
		if ( function_exists( 'wc_get_product_id_by_sku' ) ) {
			$owner = (int) wc_get_product_id_by_sku( $sku );
			if ( $owner > 0 && $owner !== $product_id ) {
				return;
			}
		}

		try {
			$product->set_sku( $sku );
			$product->save();
		} catch ( \Exception $e ) {
			// A duplicate/invalid SKU must never block saving the offer.
			return;
		}
	}

	/**
	 * Persist kit configuration for an existing product id.
	 *
	 * @param int    $product_id Product ID.
	 * @param array  $config     Schema config.
	 * @param string $mode       draft|publish.
	 * @param string $name       Product title.
	 * @return array|WP_Error { productId, status, config }
	 */
	public function save_kit( $product_id, array $config, $mode, $name ) {
		$product_id = (int) $product_id;
		$status     = ( 'publish' === $mode ) ? 'publish' : 'draft';

		$sanitized = $this->validator->sanitize( $config );

		if ( 'publish' === $mode ) {
			$preflight = $this->validate_publish_config( $sanitized );
			if ( is_wp_error( $preflight ) ) {
				return $preflight;
			}

			$save = $this->repository->save( $product_id, $sanitized );
			if ( $save->is_failure() ) {
				return new WP_Error(
					'offerkit_offer_wizard_validation',
					__( 'Offer configuration failed validation.', 'offerkit-bundle-offers-for-woocommerce' ),
					array(
						'status' => 400,
						'step'   => 2,
						'errors' => $save->get_errors(),
					)
				);
			}
			$this->meta->update( $product_id, Schema_V1::META_ENABLED, 'yes' );
		} elseif ( ! empty( $sanitized['items'] ) ) {
			$save = $this->repository->save( $product_id, $sanitized );
			if ( $save->is_failure() ) {
				$this->persist_shell_meta( $product_id, $sanitized );
			}
			$this->meta->update( $product_id, Schema_V1::META_ENABLED, 'no' );
		} else {
			$this->persist_shell_meta( $product_id, $sanitized );
			$this->meta->update( $product_id, Schema_V1::META_ENABLED, 'no' );
		}

		$saved = $this->repository->get( $product_id );
		$out   = null !== $saved ? $saved->to_array() : $sanitized;

		if ( empty( $out['type'] ) && ! empty( $sanitized['type'] ) ) {
			$out['type'] = $sanitized['type'];
		}
		if ( empty( $out['items'] ) && ! empty( $sanitized['items'] ) ) {
			$out['items'] = $sanitized['items'];
		}

		if ( empty( $out['display']['label'] ) && isset( $sanitized['display']['label'] ) ) {
			$out['display']['label'] = $sanitized['display']['label'];
		}
		if ( empty( $out['display']['style'] ) && isset( $sanitized['display']['style'] ) ) {
			$out['display']['style'] = $sanitized['display']['style'];
		}

		// Kit stays a cart vehicle; offer UI is linked onto real product pages.
		Offer_Placement::sync_links( $product_id, $out );
		Offer_Placement::hide_kit_from_catalog( $product_id );
		$this->sync_kit_featured_image( $product_id, $out );
		$this->set_bundle_product_type( $product_id );

		// WooCommerce CRUD may save a cached product object while syncing the
		// hidden cart vehicle. Re-assert the requested status after those saves.
		wp_update_post(
			array(
				'ID'          => $product_id,
				'post_title'  => $name,
				'post_status' => $status,
			)
		);

		return array(
			'productId' => $product_id,
			'status'    => $status,
			'config'    => $out,
		);
	}

	/**
	 * Copy the first component's featured image onto the kit for cart/admin thumbs.
	 *
	 * @param int                  $kit_id Kit product ID.
	 * @param array<string, mixed> $config Config.
	 * @return void
	 */
	private function sync_kit_featured_image( $kit_id, array $config ) {
		$kit_id = (int) $kit_id;
		if ( $kit_id < 1 || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$items    = isset( $config['items'] ) && is_array( $config['items'] ) ? $config['items'] : array();
		$image_id = 0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$variation_id = isset( $item['variationId'] ) ? (int) $item['variationId'] : 0;
			$product_id   = isset( $item['productId'] ) ? (int) $item['productId'] : 0;
			$lookup       = $variation_id > 0 ? $variation_id : $product_id;
			$product      = $lookup > 0 ? wc_get_product( $lookup ) : null;
			if ( ! $product ) {
				continue;
			}
			$image_id = (int) $product->get_image_id();
			if ( $image_id < 1 && method_exists( $product, 'get_parent_id' ) ) {
				$parent_id = (int) $product->get_parent_id();
				$parent    = $parent_id > 0 ? wc_get_product( $parent_id ) : null;
				if ( $parent ) {
					$image_id = (int) $parent->get_image_id();
				}
			}
			if ( $image_id > 0 ) {
				break;
			}
		}

		if ( $image_id < 1 ) {
			return;
		}

		$kit = wc_get_product( $kit_id );
		if ( ! $kit || ! method_exists( $kit, 'set_image_id' ) ) {
			return;
		}

		$kit->set_image_id( $image_id );
		$kit->save();
	}

	/**
	 * Drop kit / offer products from component item lists.
	 *
	 * @param array $items Raw items.
	 * @return array
	 */
	private function filter_catalog_component_items( array $items ) {
		$out = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$product_id = isset( $item['productId'] ) ? (int) $item['productId'] : 0;
			if ( $product_id < 1 ) {
				$out[] = $item;
				continue;
			}
			if ( ! function_exists( 'wc_get_product' ) ) {
				$out[] = $item;
				continue;
			}
			$product = wc_get_product( $product_id );
			if ( ! $product ) {
				continue;
			}
			$type = method_exists( $product, 'get_type' ) ? (string) $product->get_type() : '';
			if ( Bundle_Product_Type::TYPE === $type ) {
				continue;
			}
			if ( function_exists( 'has_term' ) && has_term( Bundle_Product_Type::TYPE, 'product_type', $product_id ) ) {
				continue;
			}
			$out[] = $item;
		}
		return array_values( $out );
	}

	/**
	 * Set WooCommerce product_type to offerkit_bundle.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	private function set_bundle_product_type( $product_id ) {
		$product_id = (int) $product_id;
		if ( $product_id < 1 ) {
			return;
		}

		if ( function_exists( 'wp_set_object_terms' ) ) {
			wp_set_object_terms( $product_id, Bundle_Product_Type::TYPE, 'product_type' );
		}
	}

	/**
	 * Persist configuration meta without requiring items (draft shell).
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

		$this->meta->update( $product_id, Schema_V1::META_ITEMS, isset( $sanitized['items'] ) ? $sanitized['items'] : array() );
		$this->meta->update( $product_id, Schema_V1::META_RULES, $sanitized['rules'] );
		$this->meta->update( $product_id, Schema_V1::META_DISPLAY, $sanitized['display'] );
		$this->meta->update( $product_id, Schema_V1::META_INVENTORY, $sanitized['inventory'] );

		$groups = isset( $sanitized['groups'] ) && is_array( $sanitized['groups'] ) ? $sanitized['groups'] : array();
		if ( empty( $groups ) ) {
			$this->meta->delete( $product_id, Schema_V1::META_GROUPS );
		} else {
			$this->meta->update( $product_id, Schema_V1::META_GROUPS, $groups );
		}
		if ( function_exists( 'do_action' ) ) {
			do_action( 'offerkit_save_configuration_extensions', $product_id, $sanitized, $this->meta );
		}
	}
}
