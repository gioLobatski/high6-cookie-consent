<?php
/**
 * Shortcodes:
 *  [h6cc_cookie_policy]   Category/cookie table for the cookie policy page.
 *  [h6cc_settings_link]   Link/button that reopens the preference center.
 *  [h6cc_consent_status]  Shows the visitor's current choices (transparency).
 *
 * @package High6CookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class H6CC_Shortcodes
 */
class H6CC_Shortcodes {

	/**
	 * Register shortcodes.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'h6cc_cookie_policy', array( __CLASS__, 'cookie_policy' ) );
		add_shortcode( 'h6cc_settings_link', array( __CLASS__, 'settings_link' ) );
		add_shortcode( 'h6cc_consent_status', array( __CLASS__, 'consent_status' ) );
	}

	/**
	 * Render the cookie policy table from configured categories.
	 *
	 * @return string
	 */
	public static function cookie_policy() {
		$html = '<div class="h6cc-policy-table">';
		foreach ( H6CC_Settings::active_categories() as $slug => $cat ) {
			$html .= '<h3>' . esc_html( $cat['title'] ) . '</h3>';
			$html .= '<p>' . esc_html( $cat['description'] ) . '</p>';
			if ( ! empty( $cat['examples'] ) ) {
				$html .= '<p><strong>' . esc_html__( 'Examples:', 'high6-cookie-consent' ) . '</strong> ' . esc_html( $cat['examples'] ) . '</p>';
			}
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Render a link that opens the preference modal.
	 *
	 * @param array  $atts    Shortcode attributes.
	 * @param string $content Link label override.
	 * @return string
	 */
	public static function settings_link( $atts = array(), $content = '' ) {
		$atts  = shortcode_atts( array( 'class' => '' ), $atts, 'h6cc_settings_link' );
		$label = $content ? $content : __( 'Cookie Settings', 'high6-cookie-consent' );
		return '<a href="#" class="h6cc-settings-link ' . esc_attr( $atts['class'] ) . '" data-h6cc-action="customize">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Show the visitor their current consent state.
	 *
	 * @return string
	 */
	public static function consent_status() {
		if ( ! H6CC_Consent::has_chosen() ) {
			return '<p class="h6cc-status">' . esc_html__( 'You have not made a cookie choice yet.', 'high6-cookie-consent' ) . '</p>';
		}
		$html = '<ul class="h6cc-status">';
		foreach ( H6CC_Settings::active_categories() as $slug => $cat ) {
			$granted = H6CC_Consent::has_consent( $slug );
			$html   .= '<li>' . esc_html( $cat['title'] ) . ': <strong>'
				. ( $granted ? esc_html__( 'Allowed', 'high6-cookie-consent' ) : esc_html__( 'Denied', 'high6-cookie-consent' ) )
				. '</strong></li>';
		}
		$html .= '</ul>';
		$id    = H6CC_Consent::get_consent_id();
		if ( $id ) {
			$html .= '<p class="h6cc-status-id">' . esc_html__( 'Consent ID:', 'high6-cookie-consent' ) . ' <code>' . esc_html( $id ) . '</code></p>';
		}
		return $html;
	}
}
