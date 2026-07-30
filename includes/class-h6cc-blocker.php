<?php
/**
 * Automatic script & iframe blocker.
 *
 * Buffers frontend HTML and neutralizes <script>/<iframe> tags that match a
 * blocking rule, by rewriting them to type="text/plain" + data attributes.
 * consent.js re-activates them once the matching category is granted.
 *
 * Manual control is also supported — theme/plugin authors can add:
 *   <script type="text/plain" data-h6cc-category="analytics" src="..."></script>
 * and skip blocking with data-h6cc-ignore.
 *
 * @package High6CookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class H6CC_Blocker
 */
class H6CC_Blocker {

	/**
	 * Compiled rules: [ ['pattern' => string, 'category' => string], ... ].
	 *
	 * @var array
	 */
	private static $rules = array();

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		if ( is_admin() ) {
			return;
		}
		if ( ! H6CC_Settings::get_value( 'enabled', true ) || ! H6CC_Settings::get_value( 'auto_block', true ) ) {
			return;
		}
		add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ), 1 );
	}

	/**
	 * Begin output buffering for the whole page.
	 *
	 * @return void
	 */
	public static function start_buffer() {
		// Skip feeds, robots, AJAX and REST/JSON responses.
		if ( is_feed() || is_robots() || wp_doing_ajax() || ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) ) {
			return;
		}
		// Never rewrite a page builder or preview frame. Divi, Elementor & co.
		// boot their editor from inline scripts; neutralizing one of those stops
		// the builder from opening at all.
		if ( h6cc_is_builder_context() ) {
			return;
		}
		self::$rules = H6CC_Settings::blocking_rules();
		if ( empty( self::$rules ) ) {
			return;
		}
		ob_start( array( __CLASS__, 'process' ) );
	}

	/**
	 * Rewrite blockable tags in the final HTML.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function process( $html ) {
		if ( false === stripos( $html, '<script' ) && false === stripos( $html, '<iframe' ) ) {
			return $html;
		}

		// External + inline scripts.
		$processed = preg_replace_callback(
			'/<script\b[^>]*>.*?<\/script>/is',
			array( __CLASS__, 'rewrite_script' ),
			$html
		);
		// preg_* returns null if PCRE hits its backtrack/recursion limit on a very
		// large page. Never return that — it would blank the whole response.
		if ( null !== $processed ) {
			$html = $processed;
		}

		// Iframes (embeds).
		$processed = preg_replace_callback(
			'/<iframe\b[^>]*>.*?<\/iframe>/is',
			array( __CLASS__, 'rewrite_iframe' ),
			$html
		);
		if ( null !== $processed ) {
			$html = $processed;
		}

		return $html;
	}

	/**
	 * Whether blocking must be independent of the current visitor's consent.
	 *
	 * Page caches (WP Rocket, LiteSpeed, Cloudflare, Varnish…) store the HTML
	 * produced for whoever triggered the cache. If we skipped rewriting for a
	 * visitor who had already consented, that unblocked HTML would then be
	 * served to everyone — including visitors who refused. So tags are always
	 * rewritten and consent.js unblocks them per visitor.
	 *
	 * Sites with no page cache can opt out:
	 *   add_filter( 'h6cc_cache_safe_blocking', '__return_false' );
	 *
	 * @return bool
	 */
	private static function cache_safe() {
		return (bool) apply_filters( 'h6cc_cache_safe_blocking', true );
	}

	/**
	 * Find the matching rule category for a tag, if any.
	 *
	 * $haystack must be the narrowest text that can legitimately identify a
	 * tracker — the src URL for external tags, the code body for inline ones.
	 * Matching the whole tag causes false positives: a builder's inline config
	 * blob merely *mentioning* youtube.com/embed would get neutralized.
	 *
	 * @param string $haystack Text to search for a rule pattern.
	 * @return string|null Category slug or null.
	 */
	private static function match_category( $haystack ) {
		if ( '' === trim( $haystack ) ) {
			return null;
		}
		foreach ( self::$rules as $rule ) {
			if ( false !== stripos( $haystack, $rule['pattern'] ) ) {
				return $rule['category'];
			}
		}
		return null;
	}

	/**
	 * Extract the src attribute value from a tag, if present.
	 *
	 * @param string $tag Tag HTML.
	 * @return string Empty string when the tag has no src.
	 */
	private static function get_src( $tag ) {
		if ( preg_match( '/\ssrc\s*=\s*("|\')(.*?)\1/i', $tag, $m ) ) {
			return $m[2];
		}
		return '';
	}

	/**
	 * Largest inline script body still considered scannable.
	 *
	 * Real tracking snippets are small. Page builders and wp_localize_script
	 * emit blobs orders of magnitude bigger whose data can coincidentally
	 * contain a blocked domain, so those are left alone.
	 *
	 * @return int
	 */
	private static function inline_scan_limit() {
		return (int) apply_filters( 'h6cc_inline_scan_limit', 8192 );
	}

	/**
	 * Rewrite a <script> tag to text/plain until consent.
	 *
	 * @param array $matches Regex matches.
	 * @return string
	 */
	public static function rewrite_script( $matches ) {
		$tag = $matches[0];

		// Respect explicit opt-outs and already-blocked tags.
		if ( false !== stripos( $tag, 'data-h6cc-ignore' ) || false !== stripos( $tag, 'data-h6cc-category' ) ) {
			return $tag;
		}
		// Never block our own consent script.
		if ( false !== stripos( $tag, 'h6cc-consent' ) ) {
			return $tag;
		}

		$open = substr( $tag, 0, strpos( $tag, '>' ) + 1 );
		$src  = self::get_src( $open );

		if ( '' !== $src ) {
			// External script: only the URL can identify a tracker.
			$category = self::match_category( $src );
		} else {
			// Inline script: skip data payloads that are not executable JS.
			if ( preg_match( '/\stype\s*=\s*("|\')(.*?)\1/i', $open, $type )
				&& ! preg_match( '#^(text/javascript|application/javascript|module|)$#i', trim( $type[2] ) ) ) {
				return $tag;
			}
			$body = substr( $tag, strlen( $open ) );
			$body = substr( $body, 0, strrpos( $body, '<' ) );
			if ( strlen( $body ) > self::inline_scan_limit() ) {
				return $tag;
			}
			$category = self::match_category( $body );
		}

		if ( null === $category ) {
			return $tag;
		}
		if ( ! self::cache_safe() && H6CC_Consent::has_consent( $category ) ) {
			return $tag;
		}

		// Neutralize: browsers ignore scripts with a non-JS type.
		$new = $open;

		// Replace existing type or inject text/plain.
		if ( preg_match( '/\stype\s*=\s*("|\')(.*?)\1/i', $new ) ) {
			$new = preg_replace( '/\stype\s*=\s*("|\')(.*?)\1/i', ' type="text/plain"', $new );
		} else {
			$new = preg_replace( '/^<script/i', '<script type="text/plain"', $new );
		}
		// Park src as data-h6cc-src so nothing preloads.
		$new = preg_replace( '/\ssrc\s*=\s*("|\')(.*?)\1/i', ' data-h6cc-src=$1$2$1', $new );
		// Tag with the category for consent.js.
		$new = preg_replace( '/^<script/i', '<script data-h6cc-category="' . esc_attr( $category ) . '"', $new );

		return $new . substr( $tag, strlen( $open ) );
	}

	/**
	 * Rewrite an <iframe> tag to a consent placeholder.
	 *
	 * @param array $matches Regex matches.
	 * @return string
	 */
	public static function rewrite_iframe( $matches ) {
		$tag = $matches[0];

		if ( false !== stripos( $tag, 'data-h6cc-ignore' ) || false !== stripos( $tag, 'data-h6cc-category' ) ) {
			return $tag;
		}

		$category = self::match_category( self::get_src( $tag ) );
		if ( null === $category ) {
			return $tag;
		}
		if ( ! self::cache_safe() && H6CC_Consent::has_consent( $category ) ) {
			return $tag;
		}

		// Park the src; consent.js swaps it back and removes the placeholder.
		$new = preg_replace( '/\ssrc\s*=\s*("|\')(.*?)\1/i', ' data-h6cc-src=$1$2$1', $tag );
		$new = preg_replace( '/^<iframe/i', '<iframe data-h6cc-category="' . esc_attr( $category ) . '"', $new );

		$categories = H6CC_Settings::active_categories();
		$label      = isset( $categories[ $category ]['title'] ) ? $categories[ $category ]['title'] : $category;
		$text       = sprintf( (string) H6CC_Settings::get_value( 'placeholder_text' ), $label );
		$button     = (string) H6CC_Settings::get_value( 'placeholder_button' );

		$placeholder  = '<div class="h6cc-placeholder" data-h6cc-placeholder="' . esc_attr( $category ) . '">';
		$placeholder .= '<p>' . esc_html( $text ) . '</p>';
		$placeholder .= '<button type="button" class="h6cc-placeholder-btn" data-h6cc-accept-category="' . esc_attr( $category ) . '">' . esc_html( $button ) . '</button>';
		$placeholder .= '</div>';

		return $placeholder . $new;
	}
}
