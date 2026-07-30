<?php
/**
 * Frontend: banner markup, assets, JS config, Google Consent Mode v2.
 *
 * @package High6CookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class H6CC_Frontend
 */
class H6CC_Frontend {

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! H6CC_Settings::get_value( 'enabled', true ) ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ), 5 );
		add_action( 'wp_head', array( __CLASS__, 'consent_mode_snippet' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'render_banner' ), 50 );
	}

	/**
	 * Skip rendering inside page builders / customizer previews.
	 *
	 * @return bool
	 */
	private static function is_preview_context() {
		global $wp_customize;
		return isset( $wp_customize )
			|| isset( $_GET['elementor-preview'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			|| isset( $_GET['et_fb'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Enqueue consent CSS/JS and localize config.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		if ( self::is_preview_context() ) {
			return;
		}

		wp_enqueue_style( 'h6cc-consent', H6CC_PLUGIN_URL . 'assets/css/consent.css', array(), H6CC_VERSION );
		wp_enqueue_script( 'h6cc-consent', H6CC_PLUGIN_URL . 'assets/js/consent.js', array(), H6CC_VERSION, false );

		$settings   = H6CC_Settings::get();
		$categories = array();
		foreach ( H6CC_Settings::active_categories() as $slug => $cat ) {
			$categories[] = array(
				'slug'        => $slug,
				'title'       => $cat['title'],
				'description' => $cat['description'],
				'examples'    => $cat['examples'],
				'required'    => ! empty( $cat['required'] ),
			);
		}

		wp_localize_script(
			'h6cc-consent',
			'h6ccConfig',
			array(
				'version'        => (string) $settings['version'],
				'expiryDays'     => (int) $settings['expiry_days'],
				'reloadOnChange' => (bool) $settings['reload_on_change'],
				'logConsent'     => (bool) $settings['log_consent'],
				'gcmEnabled'     => (bool) $settings['gcm_enabled'],
				'restUrl'        => esc_url_raw( rest_url( H6CC_Consent_Log::REST_NAMESPACE . '/consent' ) ),
				'categories'     => $categories,
				'cookie'         => array(
					'main'   => H6CC_COOKIE_MAIN,
					'prefix' => H6CC_COOKIE_PREFIX,
					'id'     => H6CC_COOKIE_ID,
					'domain' => apply_filters( 'h6cc_cookie_domain', '' ),
					'secure' => is_ssl(),
				),
			)
		);

		// Add custom banner colors as CSS variables. sanitize_hex_color() returns
		// null for anything invalid, so fall back rather than emit an empty value.
		$colors   = $settings['banner']['colors'];
		$defaults = H6CC_Settings::defaults();
		$fallback = $defaults['banner']['colors'];
		$vars     = array(
			'--h6cc-bg'          => 'background',
			'--h6cc-text'        => 'text',
			'--h6cc-accent'      => 'accent',
			'--h6cc-accent-text' => 'accent_text',
		);
		$css = ':root{';
		foreach ( $vars as $var => $key ) {
			$value = sanitize_hex_color( isset( $colors[ $key ] ) ? $colors[ $key ] : '' );
			if ( ! $value ) {
				$value = $fallback[ $key ];
			}
			$css .= $var . ':' . $value . ';';
		}
		$css .= '}';

		// Custom CSS from the Styling tab, printed last so it wins over defaults.
		$custom = trim( (string) H6CC_Settings::get_value( 'custom_css', '' ) );
		if ( '' !== $custom ) {
			$css .= "\n" . $custom;
		}

		wp_add_inline_style( 'h6cc-consent', $css );
	}

	/**
	 * Google Consent Mode v2 default state — must run before gtag/GTM.
	 * Grants are updated by consent.js after user choice.
	 *
	 * @return void
	 */
	public static function consent_mode_snippet() {
		if ( ! H6CC_Settings::get_value( 'gcm_enabled', true ) || self::is_preview_context() ) {
			return;
		}
		?>
<script data-h6cc-ignore id="h6cc-consent-mode">
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent', 'default', {
	'ad_storage': 'denied',
	'ad_user_data': 'denied',
	'ad_personalization': 'denied',
	'analytics_storage': 'denied',
	'functionality_storage': 'denied',
	'personalization_storage': 'denied',
	'security_storage': 'granted',
	'wait_for_update': 500
});
</script>
		<?php
	}

	/**
	 * Print banner + preference modal markup in the footer.
	 * Hidden by default; consent.js shows it when no valid consent exists.
	 *
	 * @return void
	 */
	public static function render_banner() {
		if ( self::is_preview_context() ) {
			return;
		}

		$settings = H6CC_Settings::get();
		$banner   = $settings['banner'];
		$position = in_array( $banner['position'], array( 'top', 'bottom', 'bottom-left', 'bottom-right' ), true ) ? $banner['position'] : 'bottom';
		$policy   = $banner['privacy_policy_url'];
		?>
<div id="h6cc-banner" class="h6cc-banner h6cc-pos-<?php echo esc_attr( $position ); ?>" role="dialog" aria-modal="false" aria-label="<?php echo esc_attr( $banner['title'] ); ?>" hidden>
	<div class="h6cc-banner-inner">
		<div class="h6cc-banner-text">
			<p class="h6cc-banner-title"><?php echo esc_html( $banner['title'] ); ?></p>
			<p class="h6cc-banner-message">
				<?php echo wp_kses_post( $banner['message'] ); ?>
				<?php if ( $policy ) : ?>
					<a href="<?php echo esc_url( $policy ); ?>" class="h6cc-policy-link"><?php echo esc_html( $banner['policy_link_text'] ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<div class="h6cc-banner-actions">
			<button type="button" class="h6cc-btn h6cc-btn-outline" data-h6cc-action="customize"><?php echo esc_html( $banner['customize_text'] ); ?></button>
			<button type="button" class="h6cc-btn h6cc-btn-outline" data-h6cc-action="reject"><?php echo esc_html( $banner['reject_text'] ); ?></button>
			<button type="button" class="h6cc-btn h6cc-btn-primary" data-h6cc-action="accept"><?php echo esc_html( $banner['accept_text'] ); ?></button>
		</div>
	</div>
</div>

<div id="h6cc-modal" class="h6cc-modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $banner['modal_title'] ); ?>" hidden>
	<div class="h6cc-modal-overlay" data-h6cc-action="close-modal"></div>
	<div class="h6cc-modal-box">
		<div class="h6cc-modal-header">
			<h2 class="h6cc-modal-title"><?php echo esc_html( $banner['modal_title'] ); ?></h2>
			<button type="button" class="h6cc-modal-close" data-h6cc-action="close-modal" aria-label="<?php esc_attr_e( 'Close', 'high6-cookie-consent' ); ?>">&times;</button>
		</div>
		<div class="h6cc-modal-body">
			<?php foreach ( H6CC_Settings::active_categories() as $slug => $cat ) : ?>
			<div class="h6cc-category">
				<div class="h6cc-category-head">
					<span class="h6cc-category-title"><?php echo esc_html( $cat['title'] ); ?></span>
					<?php if ( ! empty( $cat['required'] ) ) : ?>
						<span class="h6cc-always-active"><?php echo esc_html( $banner['always_active_text'] ); ?></span>
					<?php else : ?>
						<label class="h6cc-switch">
							<input type="checkbox" data-h6cc-category-toggle="<?php echo esc_attr( $slug ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: cookie category name. */ __( 'Allow %s cookies', 'high6-cookie-consent' ), $cat['title'] ) ); ?>">
							<span class="h6cc-slider" aria-hidden="true"></span>
						</label>
					<?php endif; ?>
				</div>
				<p class="h6cc-category-desc"><?php echo esc_html( $cat['description'] ); ?></p>
				<?php if ( ! empty( $cat['examples'] ) ) : ?>
					<p class="h6cc-category-examples"><em><?php echo esc_html( $cat['examples'] ); ?></em></p>
				<?php endif; ?>
			</div>
			<?php endforeach; ?>
		</div>
		<div class="h6cc-modal-footer">
			<button type="button" class="h6cc-btn h6cc-btn-outline" data-h6cc-action="reject"><?php echo esc_html( $banner['reject_text'] ); ?></button>
			<button type="button" class="h6cc-btn h6cc-btn-outline" data-h6cc-action="save"><?php echo esc_html( $banner['save_text'] ); ?></button>
			<button type="button" class="h6cc-btn h6cc-btn-primary" data-h6cc-action="accept"><?php echo esc_html( $banner['accept_text'] ); ?></button>
		</div>
	</div>
</div>

		<?php if ( ! empty( $banner['show_revisit'] ) ) : ?>
<button type="button" id="h6cc-revisit" class="h6cc-revisit" data-h6cc-action="customize" aria-label="<?php esc_attr_e( 'Cookie settings', 'high6-cookie-consent' ); ?>" hidden>
	<svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M21.95 10.99c-1.79-.03-3.7-1.95-2.68-4.22-2.98 1-5.77-1.59-5.19-4.56C6.95.71 2 6.58 2 12c0 5.52 4.48 10 10 10 5.89 0 10.54-5.08 9.95-11.01ZM8.5 15a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3Zm1-6a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3Zm5.5 7a1 1 0 1 1 0-2 1 1 0 0 1 0 2Zm1.5-4.5a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3Z" fill="currentColor"/></svg>
</button>
		<?php endif; ?>
		<?php
	}
}
