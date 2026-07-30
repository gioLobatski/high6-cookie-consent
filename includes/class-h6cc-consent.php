<?php
/**
 * Server-side consent cookie reader.
 *
 * The plugin generates its own first-party cookies (written by consent.js,
 * validated/read here in PHP):
 *
 *  - h6cc_consent            JSON: {"v":"1.0","id":"uuid","ts":"iso","cats":{"analytics":true,...}}
 *  - h6cc_consent_{category} "yes" | "no" convenience cookies for caches/varnish/server logic.
 *  - h6cc_consent_id         Anonymous UUID identifying this consent record.
 *
 * @package High6CookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class H6CC_Consent
 */
class H6CC_Consent {

	/**
	 * Parsed cookie cache for this request (avoids re-decoding JSON per call).
	 *
	 * @var array|null|false False = not parsed yet, null = no valid consent.
	 */
	private static $cache = false;

	/**
	 * Parse the main consent cookie.
	 *
	 * @return array|null Decoded consent payload or null if absent/invalid/stale.
	 */
	public static function get_consent() {
		if ( false !== self::$cache ) {
			return self::$cache;
		}
		self::$cache = self::parse_cookie();
		return self::$cache;
	}

	/**
	 * Decode and validate the consent cookie.
	 *
	 * @return array|null
	 */
	private static function parse_cookie() {
		if ( empty( $_COOKIE[ H6CC_COOKIE_MAIN ] ) ) {
			return null;
		}
		$raw  = sanitize_text_field( wp_unslash( $_COOKIE[ H6CC_COOKIE_MAIN ] ) );
		$data = json_decode( rawurldecode( $raw ), true );
		if ( ! is_array( $data ) || empty( $data['cats'] ) || ! is_array( $data['cats'] ) ) {
			return null;
		}
		// Version mismatch invalidates consent (forces re-ask), mirroring the Next.js module.
		$version = H6CC_Settings::get_value( 'version', '1.0' );
		if ( ! isset( $data['v'] ) || (string) $data['v'] !== (string) $version ) {
			return null;
		}
		return $data;
	}

	/**
	 * Whether the visitor has made any consent choice yet.
	 *
	 * @return bool
	 */
	public static function has_chosen() {
		return null !== self::get_consent();
	}

	/**
	 * Check consent for a category.
	 *
	 * Falls back to the per-category cookie so cache-level and early-request
	 * checks work even without JSON parsing.
	 *
	 * @param string $category Category slug.
	 * @return bool
	 */
	public static function has_consent( $category ) {
		$category = sanitize_key( $category );
		if ( 'necessary' === $category ) {
			return true;
		}
		$consent = self::get_consent();
		if ( null !== $consent ) {
			return ! empty( $consent['cats'][ $category ] );
		}
		if ( isset( $_COOKIE[ H6CC_COOKIE_PREFIX . $category ] ) ) {
			return 'yes' === sanitize_text_field( wp_unslash( $_COOKIE[ H6CC_COOKIE_PREFIX . $category ] ) );
		}
		return false;
	}

	/**
	 * Anonymous consent id (generated client-side, UUID v4).
	 *
	 * @return string
	 */
	public static function get_consent_id() {
		$consent = self::get_consent();
		if ( $consent && ! empty( $consent['id'] ) ) {
			return sanitize_text_field( $consent['id'] );
		}
		if ( ! empty( $_COOKIE[ H6CC_COOKIE_ID ] ) ) {
			return sanitize_text_field( wp_unslash( $_COOKIE[ H6CC_COOKIE_ID ] ) );
		}
		return '';
	}
}
