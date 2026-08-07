<?php
/**
 * Output escaping allowlists for composed markup.
 *
 * @package OfferKit
 */

namespace OfferKit\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Escapes markup that is assembled before it is echoed.
 *
 * Storefront widgets are built by nesting templates: an offer template renders
 * into a string, several of those strings are composed into the offer stack,
 * and the result is echoed by the caller. Each template escapes its own values
 * inline, but the composed string still has to be escaped where it is echoed —
 * escaping late is what keeps a future edit inside any one template from
 * becoming an output vulnerability.
 *
 * `wp_kses_post()` is not usable here: the storefront markup is a form, and
 * post markup disallows `input`, `select`, `option`, `button` and `details`,
 * so the interactive controls would be stripped out. These allowlists describe
 * exactly the markup the templates emit.
 *
 * Callers pass these lists to `wp_kses()` at the point of output rather than
 * calling a wrapper here, so the escaping function is visible on the line that
 * echoes.
 */
final class Escaping {

	/**
	 * Attributes accepted on every storefront element.
	 *
	 * `data-*` is a wildcard understood by wp_kses(); the storefront JavaScript
	 * binds to those hooks, so stripping them would break the widget. ARIA has
	 * no such wildcard and each attribute must be named.
	 *
	 * @return array<string, bool>
	 */
	private static function global_attributes() {
		return array(
			'class'            => true,
			'id'               => true,
			'style'            => true,
			'title'            => true,
			'role'             => true,
			'hidden'           => true,
			'tabindex'         => true,
			'lang'             => true,
			'dir'              => true,
			'data-*'           => true,
			'aria-atomic'      => true,
			'aria-controls'    => true,
			'aria-current'     => true,
			'aria-describedby' => true,
			'aria-disabled'    => true,
			'aria-expanded'    => true,
			'aria-hidden'      => true,
			'aria-label'       => true,
			'aria-labelledby'  => true,
			'aria-live'        => true,
			'aria-pressed'     => true,
			'aria-selected'    => true,
		);
	}

	/**
	 * Allowlist for storefront widget markup.
	 *
	 * Covers the bundle form, item rows, summary, offer stack and volume tiers,
	 * plus the WooCommerce-generated fragments they embed (`wc_price()` output
	 * and product image HTML).
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function storefront_tags() {
		$global = self::global_attributes();

		$tags = array(
			// Structure.
			'section'  => array(),
			'aside'    => array(),
			'div'      => array(),
			'span'     => array(),
			'p'        => array(),
			'h2'       => array(),
			'h3'       => array(),
			'h4'       => array(),
			'ul'       => array(),
			'ol'       => array(),
			'li'       => array(),
			'br'       => array(),
			'hr'       => array(),

			// Inline text and price fragments emitted by wc_price().
			'strong'   => array(),
			'b'        => array(),
			'em'       => array(),
			'i'        => array(),
			's'        => array(),
			'del'      => array(),
			'ins'      => array(),
			'small'    => array(),
			'sup'      => array(),
			'sub'      => array(),
			'bdi'      => array(),
			'abbr'     => array(),

			// Disclosure widgets.
			'details'  => array( 'open' => true ),
			'summary'  => array(),

			// Links and media.
			'a'        => array(
				'href'     => true,
				'target'   => true,
				'rel'      => true,
				'download' => true,
			),
			'img'      => array(
				'src'           => true,
				'srcset'        => true,
				'sizes'         => true,
				'alt'           => true,
				'width'         => true,
				'height'        => true,
				'loading'       => true,
				'decoding'      => true,
				'fetchpriority' => true,
			),
			'picture'  => array(),
			'source'   => array(
				'src'    => true,
				'srcset' => true,
				'sizes'  => true,
				'type'   => true,
				'media'  => true,
			),
			'figure'   => array(),

			// Form controls.
			'label'    => array( 'for' => true ),
			'input'    => array(
				'type'         => true,
				'name'         => true,
				'value'        => true,
				'min'          => true,
				'max'          => true,
				'step'         => true,
				'inputmode'    => true,
				'placeholder'  => true,
				'pattern'      => true,
				'autocomplete' => true,
				'checked'      => true,
				'disabled'     => true,
				'readonly'     => true,
				'required'     => true,
			),
			'select'   => array(
				'name'     => true,
				'multiple' => true,
				'size'     => true,
				'disabled' => true,
				'required' => true,
			),
			'option'   => array(
				'value'    => true,
				'label'    => true,
				'selected' => true,
				'disabled' => true,
			),
			'optgroup' => array(
				'label'    => true,
				'disabled' => true,
			),
			'textarea' => array(
				'name'        => true,
				'rows'        => true,
				'cols'        => true,
				'placeholder' => true,
				'disabled'    => true,
				'readonly'    => true,
			),
			'button'   => array(
				'type'     => true,
				'name'     => true,
				'value'    => true,
				'disabled' => true,
			),
		);

		foreach ( $tags as $tag => $attributes ) {
			$tags[ $tag ] = array_merge( $global, $attributes );
		}

		return $tags;
	}

	/**
	 * Allowlist for the inline SVG charts rendered in wp-admin.
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg_tags() {
		$global = self::global_attributes();

		$shape = array(
			'x'               => true,
			'y'               => true,
			'width'           => true,
			'height'          => true,
			'rx'              => true,
			'ry'              => true,
			'cx'              => true,
			'cy'              => true,
			'r'               => true,
			'x1'              => true,
			'y1'              => true,
			'x2'              => true,
			'y2'              => true,
			'd'               => true,
			'points'          => true,
			'fill'            => true,
			'fill-opacity'    => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'opacity'         => true,
			'transform'       => true,
		);

		$tags = array(
			'svg'            => array(
				'viewbox'             => true,
				'width'               => true,
				'height'              => true,
				'xmlns'               => true,
				'preserveaspectratio' => true,
				'fill'                => true,
			),
			'g'              => $shape,
			'defs'           => array(),
			'lineargradient' => array(
				'x1'            => true,
				'y1'            => true,
				'x2'            => true,
				'y2'            => true,
				'gradientunits' => true,
			),
			'radialgradient' => array(
				'cx'            => true,
				'cy'            => true,
				'r'             => true,
				'gradientunits' => true,
			),
			'stop'           => array(
				'offset'       => true,
				'stop-color'   => true,
				'stop-opacity' => true,
			),
			'rect'           => $shape,
			'circle'         => $shape,
			'ellipse'        => $shape,
			'line'           => $shape,
			'path'           => $shape,
			'polyline'       => $shape,
			'polygon'        => $shape,
			'text'           => array_merge(
				$shape,
				array(
					'font-size'   => true,
					'font-weight' => true,
					'font-family' => true,
					'text-anchor' => true,
					'dy'          => true,
					'dx'          => true,
				)
			),
			'tspan'          => array(
				'x'         => true,
				'y'         => true,
				'dy'        => true,
				'dx'        => true,
				'fill'      => true,
				'font-size' => true,
			),
			'title'          => array(),
			'desc'           => array(),
		);

		foreach ( $tags as $tag => $attributes ) {
			$tags[ $tag ] = array_merge( $global, $attributes );
		}

		return $tags;
	}

	/**
	 * Permit CSS custom properties for the next wp_kses() call.
	 *
	 * Offer colours are applied as custom properties on a widget's root element
	 * (`style="--offerkit-accent:#b3416b;…"`). `safecss_filter_attr()` drops any
	 * declaration whose property is not allowlisted, and custom properties are
	 * only kept when `--*` is present, so escaping storefront markup without
	 * this would silently discard every merchant-configured colour.
	 *
	 * Paired with {@see self::restore_css_properties()} so the allowance lasts
	 * only for the call it wraps and never widens escaping elsewhere on the
	 * site. Values are validated by {@see Css::color()} before they ever reach
	 * the attribute.
	 *
	 * @return void
	 */
	public static function allow_css_properties() {
		add_filter( 'safe_style_css', array( __CLASS__, 'add_custom_properties' ) );
	}

	/**
	 * Restore the default CSS property allowlist.
	 *
	 * @return void
	 */
	public static function restore_css_properties() {
		remove_filter( 'safe_style_css', array( __CLASS__, 'add_custom_properties' ) );
	}

	/**
	 * Add the custom property wildcard to the allowed CSS properties.
	 *
	 * @param string[] $properties Allowed CSS properties.
	 * @return string[]
	 */
	public static function add_custom_properties( $properties ) {
		$properties   = is_array( $properties ) ? $properties : array();
		$properties[] = '--*';

		return $properties;
	}
}
