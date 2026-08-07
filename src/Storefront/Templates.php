<?php
/**
 * Storefront template locator with theme overrides.
 *
 * @package OfferKit
 */

namespace OfferKit\Storefront;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves templates from the theme, then the plugin templates/ directory.
 *
 * Override path: your-theme/offerkit/{slug}.php
 */
final class Templates {

	/**
	 * Theme subdirectory for overrides.
	 */
	const THEME_SUBDIR = 'offerkit';

	/**
	 * Locate a template file path for a slug (e.g. bundle/form).
	 *
	 * @param string $slug Template slug without .php.
	 * @return string Absolute path or empty string when missing.
	 */
	public function locate( $slug ) {
		$slug     = ltrim( str_replace( '\\', '/', (string) $slug ), '/' );
		$slug     = preg_replace( '#\.php$#', '', $slug );
		$relative = $slug . '.php';

		$candidates = array();

		if ( function_exists( 'get_stylesheet_directory' ) ) {
			$candidates[] = trailingslashit( get_stylesheet_directory() ) . self::THEME_SUBDIR . '/' . $relative;
		}

		if ( function_exists( 'get_template_directory' ) ) {
			$template_dir = trailingslashit( get_template_directory() ) . self::THEME_SUBDIR . '/' . $relative;
			if ( ! in_array( $template_dir, $candidates, true ) ) {
				$candidates[] = $template_dir;
			}
		}

		$candidates[] = OFFERKIT_PATH . 'templates/' . $relative;

		/**
		 * Filter template candidates before the first existing file wins.
		 *
		 * @param array  $candidates Absolute paths.
		 * @param string $slug       Template slug.
		 */
		$candidates = apply_filters( 'offerkit_storefront_template_candidates', $candidates, $slug );

		foreach ( $candidates as $path ) {
			if ( is_string( $path ) && '' !== $path && file_exists( $path ) ) {
				/**
				 * Filter the resolved storefront template path.
				 *
				 * @param string $path Absolute path.
				 * @param string $slug Template slug.
				 */
				return (string) apply_filters( 'offerkit_storefront_template', $path, $slug );
			}
		}

		return '';
	}

	/**
	 * Load a template and pass arguments into its scope.
	 *
	 * @param string               $slug Template slug (e.g. bundle/form).
	 * @param array<string, mixed> $args Variables extracted into the template.
	 * @return void
	 */
	public function get_template( $slug, array $args = array() ) {
		$path = $this->locate( $slug );
		if ( '' === $path ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- WC-style template args.
		extract( $args, EXTR_SKIP );

		include $path;
	}

	/**
	 * Capture template output as a string.
	 *
	 * @param string               $slug Template slug.
	 * @param array<string, mixed> $args Template args.
	 * @return string
	 */
	public function get_template_html( $slug, array $args = array() ) {
		ob_start();
		$this->get_template( $slug, $args );
		return (string) ob_get_clean();
	}
}
