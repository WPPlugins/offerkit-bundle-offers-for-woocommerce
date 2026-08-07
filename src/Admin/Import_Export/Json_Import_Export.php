<?php
/**
 * JSON import / export for bundle configurations (Free).
 *
 * @package OfferKit
 */

namespace OfferKit\Admin\Import_Export;

use OfferKit\Bundles\Product_Type\Bundle_Product_Type;
use OfferKit\Bundles\Repository\Bundle_Repository;
use OfferKit\Bundles\Validation\Configuration_Validator;
use OfferKit\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Admin JSON download and import for a single product configuration.
 *
 * No Pro CSV support.
 */
final class Json_Import_Export {

	/**
	 * Maximum accepted JSON import size (1 MiB).
	 */
	const MAX_IMPORT_BYTES = 1048576;

	/**
	 * Export admin-post action.
	 */
	const EXPORT_ACTION = 'offerkit_export_json';

	/**
	 * Import admin-post action.
	 */
	const IMPORT_ACTION = 'offerkit_import_json';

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
	 * Constructor.
	 *
	 * @param Bundle_Repository       $repository Repository.
	 * @param Configuration_Validator $validator  Validator.
	 */
	public function __construct( Bundle_Repository $repository, Configuration_Validator $validator ) {
		$this->repository = $repository;
		$this->validator  = $validator;
	}

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'handle_export' ) );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( $this, 'handle_import' ) );
	}

	/**
	 * Render import / export UI section (Tools page).
	 *
	 * @return void
	 */
	public function render_section() {
		if ( ! Capabilities::current_user_can_manage() ) {
			return;
		}

		$notice = isset( $_GET['bp_ie'] ) ? sanitize_key( wp_unslash( $_GET['bp_ie'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<h2><?php esc_html_e( 'JSON import / export', 'offerkit-bundle-offers-for-woocommerce' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Export a product OfferKit configuration as JSON, or import a JSON file onto an OfferKit Bundle product.', 'offerkit-bundle-offers-for-woocommerce' ); ?>
		</p>

		<?php if ( 'exported' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Export started.', 'offerkit-bundle-offers-for-woocommerce' ); ?></p></div>
		<?php elseif ( 'imported' === $notice ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Configuration imported successfully.', 'offerkit-bundle-offers-for-woocommerce' ); ?></p></div>
		<?php elseif ( 'import_failed' === $notice ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Import failed. Check the JSON file and product type.', 'offerkit-bundle-offers-for-woocommerce' ); ?></p></div>
		<?php elseif ( 'invalid' === $notice ) : ?>
			<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Invalid request.', 'offerkit-bundle-offers-for-woocommerce' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1.5rem;">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT_ACTION ); ?>" />
			<?php wp_nonce_field( self::EXPORT_ACTION, 'offerkit_export_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="offerkit_export_product_id"><?php esc_html_e( 'Product ID', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="number" min="1" class="regular-text" id="offerkit_export_product_id" name="product_id" required />
						<?php submit_button( __( 'Export JSON', 'offerkit-bundle-offers-for-woocommerce' ), 'secondary', 'submit', false ); ?>
					</td>
				</tr>
			</table>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>" />
			<?php wp_nonce_field( self::IMPORT_ACTION, 'offerkit_import_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">
						<label for="offerkit_import_product_id"><?php esc_html_e( 'Target product ID', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="number" min="1" class="regular-text" id="offerkit_import_product_id" name="product_id" required />
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="offerkit_import_file"><?php esc_html_e( 'JSON file', 'offerkit-bundle-offers-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="file" id="offerkit_import_file" name="offerkit_json" accept="application/json,.json" required />
						<?php submit_button( __( 'Import JSON', 'offerkit-bundle-offers-for-woocommerce' ), 'secondary', 'submit', false ); ?>
					</td>
				</tr>
			</table>
		</form>
		<?php
	}

	/**
	 * Stream a JSON download for a product configuration.
	 *
	 * @return void
	 */
	public function handle_export() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to export bundles.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		check_admin_referer( self::EXPORT_ACTION, 'offerkit_export_nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( $product_id < 1 ) {
			$this->redirect_tools( 'invalid' );
		}

		$config = $this->repository->get( $product_id );
		if ( null === $config ) {
			$this->redirect_tools( 'invalid' );
		}

		$payload = array(
			'format'     => 'offerkit-json',
			'version'    => 1,
			'exportedAt' => gmdate( 'c' ),
			'productId'  => $product_id,
			'config'     => $config->to_array(),
		);

		$filename = sanitize_file_name( 'offerkit-product-' . $product_id . '.json' );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		/*
		 * A downloaded file, not a rendered page: the response body is served as
		 * application/json and never parsed as HTML, so HTML escaping would
		 * corrupt the export rather than protect it. wp_json_encode() already
		 * encodes every value safely for the JSON context.
		 */
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, encoded by wp_json_encode().
		exit;
	}

	/**
	 * Import JSON configuration onto a product.
	 *
	 * @return void
	 */
	public function handle_import() {
		if ( ! Capabilities::current_user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to import bundles.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		check_admin_referer( self::IMPORT_ACTION, 'offerkit_import_nonce' );

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		if ( $product_id < 1 || empty( $_FILES['offerkit_json']['tmp_name'] ) ) {
			$this->redirect_tools( 'invalid' );
		}

		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'edit_post', $product_id ) ) {
			wp_die( esc_html__( 'You do not have permission to edit this product.', 'offerkit-bundle-offers-for-woocommerce' ) );
		}

		if ( ! $this->is_bundle_product( $product_id ) ) {
			$this->redirect_tools( 'import_failed' );
		}

		$file  = isset( $_FILES['offerkit_json'] ) && is_array( $_FILES['offerkit_json'] )
			? $_FILES['offerkit_json'] // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- individual fields are validated below.
			: array();
		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
		$size  = isset( $file['size'] ) ? (int) $file['size'] : 0;
		$name  = isset( $file['name'] ) && is_string( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';
		if (
			UPLOAD_ERR_OK !== $error
			|| $size < 1
			|| $size > self::MAX_IMPORT_BYTES
			|| 'json' !== strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) )
		) {
			$this->redirect_tools( 'import_failed' );
		}

		$tmp_name = '';
		if ( isset( $_FILES['offerkit_json']['tmp_name'] ) && is_string( $_FILES['offerkit_json']['tmp_name'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated with is_uploaded_file().
			$tmp_name = wp_unslash( $_FILES['offerkit_json']['tmp_name'] );
		}
		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			$this->redirect_tools( 'import_failed' );
		}

		if ( function_exists( 'wp_check_filetype_and_ext' ) ) {
			$filetype = wp_check_filetype_and_ext(
				$tmp_name,
				$name,
				array( 'json' => 'application/json' )
			);
			if ( empty( $filetype['ext'] ) || 'json' !== strtolower( (string) $filetype['ext'] ) ) {
				$this->redirect_tools( 'import_failed' );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload tmp file.
		$raw = file_get_contents( $tmp_name, false, null, 0, self::MAX_IMPORT_BYTES + 1 );
		if ( ! is_string( $raw ) || '' === $raw ) {
			$this->redirect_tools( 'import_failed' );
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			$this->redirect_tools( 'import_failed' );
		}

		$config = isset( $decoded['config'] ) && is_array( $decoded['config'] )
			? $decoded['config']
			: $decoded;

		$sanitized = $this->validator->sanitize( $config );
		$result    = $this->repository->save( $product_id, $sanitized );
		if ( $result->is_failure() ) {
			$this->redirect_tools( 'import_failed' );
		}

		$this->redirect_tools( 'imported' );
	}

	/**
	 * Whether the product is an OfferKit bundle type.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	private function is_bundle_product( $product_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );
		return $product && Bundle_Product_Type::TYPE === $product->get_type();
	}

	/**
	 * Redirect back to Tools with a status flag.
	 *
	 * @param string $status Status slug.
	 * @return void
	 */
	private function redirect_tools( $status ) {
		$url = add_query_arg(
			array(
				'page'  => 'offerkit',
				'tab'   => 'tools',
				'bp_ie' => sanitize_key( $status ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
