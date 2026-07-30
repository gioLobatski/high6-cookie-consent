<?php
/**
 * Settings storage and defaults.
 *
 * Everything lives in a single option (h6cc_settings). No cloud, no license.
 *
 * @package High6CookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class H6CC_Settings
 */
class H6CC_Settings {

	const OPTION = 'h6cc_settings';

	/**
	 * Cached settings.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Default consent categories, modeled on the Next.js consent module
	 * (necessary / preferences / analytics / marketing / embedded).
	 *
	 * @return array
	 */
	public static function default_categories() {
		return array(
			'necessary'   => array(
				'title'       => __( 'Necessary', 'high6-cookie-consent' ),
				'description' => __( 'Required for the website to work properly. These cannot be disabled.', 'high6-cookie-consent' ),
				'examples'    => __( 'Session cookies, authentication tokens, CSRF protection', 'high6-cookie-consent' ),
				'required'    => true,
				'enabled'     => true,
			),
			'preferences' => array(
				'title'       => __( 'Preferences', 'high6-cookie-consent' ),
				'description' => __( 'Saves user preferences such as language, display settings, or other personalization choices.', 'high6-cookie-consent' ),
				'examples'    => __( 'Language selection, theme settings, layout preferences', 'high6-cookie-consent' ),
				'required'    => false,
				'enabled'     => true,
			),
			'analytics'   => array(
				'title'       => __( 'Analytics', 'high6-cookie-consent' ),
				'description' => __( 'Helps us understand website traffic, page performance, and user behavior so we can improve the website.', 'high6-cookie-consent' ),
				'examples'    => __( 'Google Analytics, page view tracking, scroll depth', 'high6-cookie-consent' ),
				'required'    => false,
				'enabled'     => true,
			),
			'marketing'   => array(
				'title'       => __( 'Marketing', 'high6-cookie-consent' ),
				'description' => __( 'Used for ads, remarketing, conversion tracking, and measuring campaign performance.', 'high6-cookie-consent' ),
				'examples'    => __( 'Meta Pixel, Google Ads, remarketing tags', 'high6-cookie-consent' ),
				'required'    => false,
				'enabled'     => true,
			),
			'embedded'    => array(
				'title'       => __( 'Embedded Content', 'high6-cookie-consent' ),
				'description' => __( 'Allows third-party content such as YouTube videos, Google Maps, external forms, and widgets.', 'high6-cookie-consent' ),
				'examples'    => __( 'YouTube videos, Google Maps, external forms', 'high6-cookie-consent' ),
				'required'    => false,
				'enabled'     => true,
			),
		);
	}

	/**
	 * Built-in blocking rules: URL patterns mapped to a consent category.
	 * Matching <script>/<iframe> tags are blocked until that category is granted.
	 *
	 * @return array
	 */
	public static function default_blocklist() {
		return array(
			// Analytics.
			array( 'pattern' => 'google-analytics.com', 'category' => 'analytics' ),
			array( 'pattern' => 'googletagmanager.com', 'category' => 'analytics' ),
			array( 'pattern' => 'analytics.google.com', 'category' => 'analytics' ),
			array( 'pattern' => 'clarity.ms', 'category' => 'analytics' ),
			array( 'pattern' => 'hotjar.com', 'category' => 'analytics' ),
			array( 'pattern' => 'matomo', 'category' => 'analytics' ),
			array( 'pattern' => 'plausible.io', 'category' => 'analytics' ),
			// Marketing.
			array( 'pattern' => 'connect.facebook.net', 'category' => 'marketing' ),
			array( 'pattern' => 'googleadservices.com', 'category' => 'marketing' ),
			array( 'pattern' => 'googlesyndication.com', 'category' => 'marketing' ),
			array( 'pattern' => 'doubleclick.net', 'category' => 'marketing' ),
			array( 'pattern' => 'ads-twitter.com', 'category' => 'marketing' ),
			array( 'pattern' => 'snap.licdn.com', 'category' => 'marketing' ),
			array( 'pattern' => 'tiktok.com/i18n/pixel', 'category' => 'marketing' ),
			array( 'pattern' => 'analytics.tiktok.com', 'category' => 'marketing' ),
			array( 'pattern' => 'pinterest.com/ct', 'category' => 'marketing' ),
			// Embedded content.
			array( 'pattern' => 'youtube.com/embed', 'category' => 'embedded' ),
			array( 'pattern' => 'youtube-nocookie.com', 'category' => 'embedded' ),
			array( 'pattern' => 'player.vimeo.com', 'category' => 'embedded' ),
			array( 'pattern' => 'google.com/maps/embed', 'category' => 'embedded' ),
			array( 'pattern' => 'maps.google.com', 'category' => 'embedded' ),
			array( 'pattern' => 'open.spotify.com/embed', 'category' => 'embedded' ),
			array( 'pattern' => 'w.soundcloud.com', 'category' => 'embedded' ),
		);
	}

	/**
	 * Full default settings tree.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'version'          => '1.0', // Bump to force site-wide re-consent (mirrors consent-config.ts version).
			'enabled'          => true,
			'expiry_days'      => 365,   // Consent max age; re-ask after this.
			'reload_on_change' => true,  // Reload page after consent change so blocked scripts load/unload cleanly.
			'log_consent'      => true,  // Store anonymized consent proof locally.
			'gcm_enabled'      => true,  // Google Consent Mode v2 signals.
			'auto_block'       => true,  // Rewrite known script/iframe tags before consent.
			'banner'           => array(
				'position'           => 'bottom',      // bottom | top | bottom-left | bottom-right.
				'title'              => __( 'We value your privacy', 'high6-cookie-consent' ),
				'message'            => __( 'We use cookies to enhance your browsing experience, serve personalized content, and analyze our traffic. You can accept all cookies, reject non-essential ones, or customize your choices.', 'high6-cookie-consent' ),
				'accept_text'        => __( 'Accept All', 'high6-cookie-consent' ),
				'reject_text'        => __( 'Reject All', 'high6-cookie-consent' ),
				'customize_text'     => __( 'Customize', 'high6-cookie-consent' ),
				'save_text'          => __( 'Save Preferences', 'high6-cookie-consent' ),
				'modal_title'        => __( 'Cookie Preferences', 'high6-cookie-consent' ),
				'always_active_text' => __( 'Always active', 'high6-cookie-consent' ),
				'privacy_policy_url' => '',
				'policy_link_text'   => __( 'Cookie Policy', 'high6-cookie-consent' ),
				'show_revisit'       => true, // Floating badge to reopen preferences.
				'colors'             => array(
					'background' => '#ffffff',
					'text'       => '#1f2937',
					'accent'     => '#0d5428',
					'accent_text'=> '#ffffff',
				),
			),
			'categories'       => self::default_categories(),
			'blocklist'        => self::default_blocklist(),
			'custom_blocklist' => array(), // User-added rules from admin.
			'custom_css'       => '',      // Extra CSS printed after the plugin stylesheet.
			'placeholder_text' => __( 'This content is blocked until you accept %s cookies.', 'high6-cookie-consent' ),
			'placeholder_button' => __( 'Accept & show content', 'high6-cookie-consent' ),
		);
	}

	/**
	 * Get settings merged over defaults.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null !== self::$settings ) {
			return self::$settings;
		}
		$saved          = get_option( self::OPTION, array() );
		self::$settings = self::merge_recursive( self::defaults(), is_array( $saved ) ? $saved : array() );
		return self::$settings;
	}

	/**
	 * Get a single top-level setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get_value( $key, $default = null ) {
		$settings = self::get();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : $default;
	}

	/**
	 * Persist settings.
	 *
	 * @param array $settings New settings (partial or full).
	 * @return void
	 */
	public static function update( $settings ) {
		$merged = self::merge_recursive( self::get(), $settings );
		update_option( self::OPTION, $merged );
		self::$settings = $merged;
	}

	/**
	 * Enabled categories only.
	 *
	 * @return array
	 */
	public static function active_categories() {
		$categories = self::get_value( 'categories', array() );
		return array_filter(
			$categories,
			static function ( $cat ) {
				return ! empty( $cat['enabled'] );
			}
		);
	}

	/**
	 * All blocking rules (defaults + custom), only for enabled categories.
	 *
	 * @return array
	 */
	public static function blocking_rules() {
		$settings = self::get();
		$rules    = array_merge( $settings['blocklist'], $settings['custom_blocklist'] );
		$active   = array_keys( self::active_categories() );
		return array_values(
			array_filter(
				$rules,
				static function ( $rule ) use ( $active ) {
					return ! empty( $rule['pattern'] ) && in_array( $rule['category'], $active, true );
				}
			)
		);
	}

	/**
	 * Distributive array merge: saved values win, defaults fill gaps.
	 * Numeric-keyed lists (e.g. blocklist) are replaced, not merged.
	 *
	 * @param array $defaults Defaults.
	 * @param array $values   Saved values.
	 * @return array
	 */
	private static function merge_recursive( $defaults, $values ) {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) && isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && ! self::is_list( $value ) && ! self::is_list( $defaults[ $key ] ) ) {
				$defaults[ $key ] = self::merge_recursive( $defaults[ $key ], $value );
			} else {
				$defaults[ $key ] = $value;
			}
		}
		return $defaults;
	}

	/**
	 * Check whether an array is a sequential list.
	 *
	 * @param array $arr Array to check.
	 * @return bool
	 */
	private static function is_list( $arr ) {
		if ( function_exists( 'array_is_list' ) ) {
			return array_is_list( $arr );
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}
}
