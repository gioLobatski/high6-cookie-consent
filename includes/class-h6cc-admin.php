<?php
/**
 * Admin UI: settings tabs + consent log viewer. Plain WordPress admin pages,
 * no build step required.
 *
 * @package High6CookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class H6CC_Admin
 */
class H6CC_Admin {

	const MENU_SLUG = 'high6-cookie-consent';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_h6cc_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_css_editor' ) );
		add_filter( 'plugin_action_links_' . H6CC_PLUGIN_BASENAME, array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Turn the Custom CSS textarea into WordPress' CodeMirror editor
	 * (syntax highlighting + CSS linting). Degrades to a plain textarea if the
	 * user disabled syntax highlighting in their profile.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_css_editor( $hook ) {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook || 'styling' !== self::current_tab() ) {
			return;
		}
		if ( ! function_exists( 'wp_enqueue_code_editor' ) ) {
			return;
		}
		$editor = wp_enqueue_code_editor( array( 'type' => 'text/css' ) );
		if ( false === $editor ) {
			return;
		}
		wp_add_inline_script(
			'code-editor',
			sprintf(
				'jQuery( function() { if ( window.wp && wp.codeEditor ) { wp.codeEditor.initialize( "h6cc-custom-css", %s ); } } );',
				wp_json_encode( $editor )
			)
		);
	}

	/**
	 * Add "Settings" link on the plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) . '">' . esc_html__( 'Settings', 'high6-cookie-consent' ) . '</a>' );
		return $links;
	}

	/**
	 * Register the admin menu.
	 *
	 * @return void
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'Cookie Consent', 'high6-cookie-consent' ),
			__( 'Cookie Consent', 'high6-cookie-consent' ),
			'manage_options',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-privacy',
			80
		);
	}

	/**
	 * Current tab helper.
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $tab, array( 'general', 'banner', 'styling', 'categories', 'blocking', 'log' ), true ) ? $tab : 'general';
	}

	/**
	 * Render the settings page with tabs.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab  = self::current_tab();
		$tabs = array(
			'general'    => __( 'General', 'high6-cookie-consent' ),
			'banner'     => __( 'Banner', 'high6-cookie-consent' ),
			'styling'    => __( 'Styling', 'high6-cookie-consent' ),
			'categories' => __( 'Categories', 'high6-cookie-consent' ),
			'blocking'   => __( 'Script Blocking', 'high6-cookie-consent' ),
			'log'        => __( 'Consent Log', 'high6-cookie-consent' ),
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'High6 Cookie Consent', 'high6-cookie-consent' ); ?></h1>
			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'high6-cookie-consent' ); ?></p></div>
			<?php endif; ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . $slug ) ); ?>" class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( 'log' === $tab ) {
				self::render_log_tab();
			} else {
				self::render_settings_form( $tab );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Render a settings form for the given tab.
	 *
	 * @param string $tab Tab slug.
	 * @return void
	 */
	private static function render_settings_form( $tab ) {
		$settings = H6CC_Settings::get();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="h6cc_save_settings">
			<input type="hidden" name="h6cc_tab" value="<?php echo esc_attr( $tab ); ?>">
			<?php
			wp_nonce_field( 'h6cc_save_settings' );
			switch ( $tab ) {
				case 'banner':
					self::fields_banner( $settings );
					break;
				case 'styling':
					self::fields_styling( $settings );
					break;
				case 'categories':
					self::fields_categories( $settings );
					break;
				case 'blocking':
					self::fields_blocking( $settings );
					break;
				default:
					self::fields_general( $settings );
			}
			submit_button();
			?>
		</form>
		<?php
	}

	/**
	 * General tab fields.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function fields_general( $settings ) {
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable consent banner', 'high6-cookie-consent' ); ?></th>
				<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?>> <?php esc_html_e( 'Show the cookie banner and enforce consent', 'high6-cookie-consent' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Consent version', 'high6-cookie-consent' ); ?></th>
				<td>
					<input type="text" name="version" class="small-text" value="<?php echo esc_attr( $settings['version'] ); ?>">
					<p class="description"><?php esc_html_e( 'Bump this (e.g. 1.0 → 1.1) to invalidate all existing consents and re-ask every visitor. Useful after policy changes.', 'high6-cookie-consent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Consent expiry (days)', 'high6-cookie-consent' ); ?></th>
				<td>
					<input type="number" name="expiry_days" class="small-text" min="1" max="730" value="<?php echo esc_attr( $settings['expiry_days'] ); ?>">
					<p class="description"><?php esc_html_e( 'GDPR recommends re-asking every 6–12 months. Default: 365.', 'high6-cookie-consent' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Reload after consent change', 'high6-cookie-consent' ); ?></th>
				<td><label><input type="checkbox" name="reload_on_change" value="1" <?php checked( $settings['reload_on_change'] ); ?>> <?php esc_html_e( 'Reload the page when a visitor changes their choices (recommended so revoked scripts fully unload)', 'high6-cookie-consent' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Consent logging', 'high6-cookie-consent' ); ?></th>
				<td><label><input type="checkbox" name="log_consent" value="1" <?php checked( $settings['log_consent'] ); ?>> <?php esc_html_e( 'Store anonymized proof of consent in your own database (no external service)', 'high6-cookie-consent' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Google Consent Mode v2', 'high6-cookie-consent' ); ?></th>
				<td><label><input type="checkbox" name="gcm_enabled" value="1" <?php checked( $settings['gcm_enabled'] ); ?>> <?php esc_html_e( 'Send default-denied consent signals to gtag/GTM and update them on user choice', 'high6-cookie-consent' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Automatic script blocking', 'high6-cookie-consent' ); ?></th>
				<td><label><input type="checkbox" name="auto_block" value="1" <?php checked( $settings['auto_block'] ); ?>> <?php esc_html_e( 'Automatically block known tracking scripts and embeds until consent is given', 'high6-cookie-consent' ); ?></label></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Banner tab fields.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function fields_banner( $settings ) {
		$banner = $settings['banner'];
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Position', 'high6-cookie-consent' ); ?></th>
				<td>
					<select name="banner[position]">
						<?php foreach ( array( 'bottom' => __( 'Bottom bar', 'high6-cookie-consent' ), 'top' => __( 'Top bar', 'high6-cookie-consent' ), 'bottom-left' => __( 'Bottom left box', 'high6-cookie-consent' ), 'bottom-right' => __( 'Bottom right box', 'high6-cookie-consent' ) ) as $val => $label ) : ?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $banner['position'], $val ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Title', 'high6-cookie-consent' ); ?></th>
				<td><input type="text" name="banner[title]" class="regular-text" value="<?php echo esc_attr( $banner['title'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Message', 'high6-cookie-consent' ); ?></th>
				<td><textarea name="banner[message]" class="large-text" rows="4"><?php echo esc_textarea( $banner['message'] ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Button labels', 'high6-cookie-consent' ); ?></th>
				<td>
					<p><label><?php esc_html_e( 'Accept All', 'high6-cookie-consent' ); ?><br><input type="text" name="banner[accept_text]" value="<?php echo esc_attr( $banner['accept_text'] ); ?>"></label></p>
					<p><label><?php esc_html_e( 'Reject All', 'high6-cookie-consent' ); ?><br><input type="text" name="banner[reject_text]" value="<?php echo esc_attr( $banner['reject_text'] ); ?>"></label></p>
					<p><label><?php esc_html_e( 'Customize', 'high6-cookie-consent' ); ?><br><input type="text" name="banner[customize_text]" value="<?php echo esc_attr( $banner['customize_text'] ); ?>"></label></p>
					<p><label><?php esc_html_e( 'Save Preferences', 'high6-cookie-consent' ); ?><br><input type="text" name="banner[save_text]" value="<?php echo esc_attr( $banner['save_text'] ); ?>"></label></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Privacy / cookie policy URL', 'high6-cookie-consent' ); ?></th>
				<td><input type="url" name="banner[privacy_policy_url]" class="regular-text" value="<?php echo esc_attr( $banner['privacy_policy_url'] ); ?>" placeholder="https://example.com/cookie-policy"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Revisit badge', 'high6-cookie-consent' ); ?></th>
				<td><label><input type="checkbox" name="banner[show_revisit]" value="1" <?php checked( ! empty( $banner['show_revisit'] ) ); ?>> <?php esc_html_e( 'Show a floating badge so visitors can reopen cookie settings anytime', 'high6-cookie-consent' ); ?></label></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Colors', 'high6-cookie-consent' ); ?></th>
				<td>
					<p><label><?php esc_html_e( 'Background', 'high6-cookie-consent' ); ?> <input type="text" class="small-text" name="banner[colors][background]" value="<?php echo esc_attr( $banner['colors']['background'] ); ?>"></label></p>
					<p><label><?php esc_html_e( 'Text', 'high6-cookie-consent' ); ?> <input type="text" class="small-text" name="banner[colors][text]" value="<?php echo esc_attr( $banner['colors']['text'] ); ?>"></label></p>
					<p><label><?php esc_html_e( 'Accent', 'high6-cookie-consent' ); ?> <input type="text" class="small-text" name="banner[colors][accent]" value="<?php echo esc_attr( $banner['colors']['accent'] ); ?>"></label></p>
					<p><label><?php esc_html_e( 'Accent text', 'high6-cookie-consent' ); ?> <input type="text" class="small-text" name="banner[colors][accent_text]" value="<?php echo esc_attr( $banner['colors']['accent_text'] ); ?>"></label></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Styling tab: custom CSS editor + selector reference.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function fields_styling( $settings ) {
		// Selector reference: label => list of selectors, kept in sync with
		// assets/css/consent.css and the markup in H6CC_Frontend.
		$reference = array(
			__( 'Colour variables (easiest — override these first)', 'high6-cookie-consent' ) => array(
				'--h6cc-bg'          => __( 'Banner / modal background', 'high6-cookie-consent' ),
				'--h6cc-text'        => __( 'Body text colour', 'high6-cookie-consent' ),
				'--h6cc-accent'      => __( 'Buttons, links, toggles, badge', 'high6-cookie-consent' ),
				'--h6cc-accent-text' => __( 'Text on the accent colour', 'high6-cookie-consent' ),
				'--h6cc-border'      => __( 'Divider / border colour', 'high6-cookie-consent' ),
				'--h6cc-shadow'      => __( 'Box shadow', 'high6-cookie-consent' ),
				'--h6cc-radius'      => __( 'Corner radius', 'high6-cookie-consent' ),
				'--h6cc-z'           => __( 'z-index (default 999999)', 'high6-cookie-consent' ),
			),
			__( 'Banner', 'high6-cookie-consent' ) => array(
				'#h6cc-banner'          => __( 'The banner itself', 'high6-cookie-consent' ),
				'.h6cc-pos-bottom'      => __( 'Position modifiers: also .h6cc-pos-top, .h6cc-pos-bottom-left, .h6cc-pos-bottom-right', 'high6-cookie-consent' ),
				'.h6cc-banner-inner'    => __( 'Flex wrapper inside the banner', 'high6-cookie-consent' ),
				'.h6cc-banner-text'     => __( 'Text column', 'high6-cookie-consent' ),
				'.h6cc-banner-title'    => __( 'Title line', 'high6-cookie-consent' ),
				'.h6cc-banner-message'  => __( 'Message paragraph', 'high6-cookie-consent' ),
				'.h6cc-policy-link'     => __( 'Cookie policy link', 'high6-cookie-consent' ),
				'.h6cc-banner-actions'  => __( 'Button row', 'high6-cookie-consent' ),
			),
			__( 'Buttons', 'high6-cookie-consent' ) => array(
				'.h6cc-btn'         => __( 'All buttons', 'high6-cookie-consent' ),
				'.h6cc-btn-primary' => __( 'Accept All (filled)', 'high6-cookie-consent' ),
				'.h6cc-btn-outline' => __( 'Reject All / Customize / Save (outlined)', 'high6-cookie-consent' ),
			),
			__( 'Preference modal', 'high6-cookie-consent' ) => array(
				'#h6cc-modal'            => __( 'Modal wrapper', 'high6-cookie-consent' ),
				'.h6cc-modal-overlay'    => __( 'Dark backdrop', 'high6-cookie-consent' ),
				'.h6cc-modal-box'        => __( 'White panel', 'high6-cookie-consent' ),
				'.h6cc-modal-header'     => __( 'Header row', 'high6-cookie-consent' ),
				'.h6cc-modal-title'      => __( 'Modal heading', 'high6-cookie-consent' ),
				'.h6cc-modal-close'      => __( 'The × close button', 'high6-cookie-consent' ),
				'.h6cc-modal-body'       => __( 'Scrolling category area', 'high6-cookie-consent' ),
				'.h6cc-modal-footer'     => __( 'Footer button row', 'high6-cookie-consent' ),
				'html.h6cc-modal-open'   => __( 'Added to <html> while the modal is open', 'high6-cookie-consent' ),
			),
			__( 'Categories &amp; toggles', 'high6-cookie-consent' ) => array(
				'.h6cc-category'           => __( 'One category block', 'high6-cookie-consent' ),
				'.h6cc-category-head'      => __( 'Title + toggle row', 'high6-cookie-consent' ),
				'.h6cc-category-title'     => __( 'Category name', 'high6-cookie-consent' ),
				'.h6cc-category-desc'      => __( 'Description text', 'high6-cookie-consent' ),
				'.h6cc-category-examples'  => __( 'Examples line', 'high6-cookie-consent' ),
				'.h6cc-always-active'      => __( '“Always active” label on Necessary', 'high6-cookie-consent' ),
				'.h6cc-switch'             => __( 'Toggle wrapper', 'high6-cookie-consent' ),
				'.h6cc-slider'            => __( 'Toggle track/knob — use input:checked + .h6cc-slider for the on state', 'high6-cookie-consent' ),
			),
			__( 'Revisit badge &amp; blocked embeds', 'high6-cookie-consent' ) => array(
				'#h6cc-revisit'         => __( 'Floating cookie badge', 'high6-cookie-consent' ),
				'.h6cc-placeholder'     => __( 'Box shown in place of a blocked iframe', 'high6-cookie-consent' ),
				'.h6cc-placeholder-btn' => __( '“Accept &amp; show content” button', 'high6-cookie-consent' ),
			),
			__( 'Shortcode output', 'high6-cookie-consent' ) => array(
				'.h6cc-policy-table'   => __( '[h6cc_cookie_policy] wrapper', 'high6-cookie-consent' ),
				'.h6cc-settings-link'  => __( '[h6cc_settings_link] link', 'high6-cookie-consent' ),
				'.h6cc-status'         => __( '[h6cc_consent_status] list', 'high6-cookie-consent' ),
				'.h6cc-status-id'      => __( 'Consent ID line', 'high6-cookie-consent' ),
			),
		);
		?>
		<h2><?php esc_html_e( 'Custom CSS', 'high6-cookie-consent' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Printed after the plugin stylesheet on every page, so these rules win without needing !important. Use the reference below for the exact class names.', 'high6-cookie-consent' ); ?>
		</p>
		<textarea id="h6cc-custom-css" name="custom_css" class="large-text code" rows="14" spellcheck="false" placeholder=":root{&#10;&#9;--h6cc-accent: #0d5428;&#10;&#9;--h6cc-radius: 4px;&#10;}&#10;&#10;.h6cc-banner-title{&#10;&#9;font-size: 18px;&#10;}"><?php echo esc_textarea( $settings['custom_css'] ); ?></textarea>

		<h2><?php esc_html_e( 'Selector reference', 'high6-cookie-consent' ); ?></h2>
		<?php foreach ( $reference as $group => $items ) : ?>
			<h3 style="margin-bottom:4px"><?php echo esc_html( $group ); ?></h3>
			<table class="widefat striped" style="max-width:820px;margin-bottom:14px">
				<tbody>
				<?php foreach ( $items as $selector => $description ) : ?>
					<tr>
						<td style="width:230px"><code><?php echo esc_html( $selector ); ?></code></td>
						<td><?php echo esc_html( $description ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>
		<p class="description">
			<?php esc_html_e( 'Note: the banner, modal and revisit badge are shown and hidden with the HTML hidden attribute, so setting display on #h6cc-banner, #h6cc-modal or #h6cc-revisit will make them permanently visible. Style .h6cc-banner-inner or .h6cc-modal-box instead.', 'high6-cookie-consent' ); ?>
		</p>
		<?php
	}

	/**
	 * Categories tab fields.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function fields_categories( $settings ) {
		foreach ( $settings['categories'] as $slug => $cat ) {
			?>
			<h2><?php echo esc_html( $cat['title'] ); ?> <code><?php echo esc_html( $slug ); ?></code></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enabled', 'high6-cookie-consent' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="categories[<?php echo esc_attr( $slug ); ?>][enabled]" value="1" <?php checked( ! empty( $cat['enabled'] ) ); ?> <?php disabled( ! empty( $cat['required'] ) ); ?>>
							<?php echo ! empty( $cat['required'] ) ? esc_html__( 'Always enabled (required category)', 'high6-cookie-consent' ) : esc_html__( 'Offer this category to visitors', 'high6-cookie-consent' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Title', 'high6-cookie-consent' ); ?></th>
					<td><input type="text" name="categories[<?php echo esc_attr( $slug ); ?>][title]" class="regular-text" value="<?php echo esc_attr( $cat['title'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Description', 'high6-cookie-consent' ); ?></th>
					<td><textarea name="categories[<?php echo esc_attr( $slug ); ?>][description]" class="large-text" rows="2"><?php echo esc_textarea( $cat['description'] ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Examples', 'high6-cookie-consent' ); ?></th>
					<td><input type="text" name="categories[<?php echo esc_attr( $slug ); ?>][examples]" class="large-text" value="<?php echo esc_attr( $cat['examples'] ); ?>"></td>
				</tr>
			</table>
			<?php
		}
	}

	/**
	 * Script blocking tab fields.
	 *
	 * @param array $settings Settings.
	 * @return void
	 */
	private static function fields_blocking( $settings ) {
		$category_options = array_keys( $settings['categories'] );
		?>
		<h2><?php esc_html_e( 'Built-in rules', 'high6-cookie-consent' ); ?></h2>
		<p class="description"><?php esc_html_e( 'These URL patterns are blocked automatically until the matching category is accepted.', 'high6-cookie-consent' ); ?></p>
		<p class="description"><?php esc_html_e( 'Patterns are matched against the src URL of external scripts and iframes, and against the code of small inline scripts. Page builder and preview screens are never processed, so editors always load normally.', 'high6-cookie-consent' ); ?></p>
		<table class="widefat striped" style="max-width:640px">
			<thead><tr><th><?php esc_html_e( 'Pattern', 'high6-cookie-consent' ); ?></th><th><?php esc_html_e( 'Category', 'high6-cookie-consent' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( $settings['blocklist'] as $rule ) : ?>
					<tr><td><code><?php echo esc_html( $rule['pattern'] ); ?></code></td><td><?php echo esc_html( $rule['category'] ); ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'Custom rules', 'high6-cookie-consent' ); ?></h2>
		<p class="description"><?php esc_html_e( 'One rule per line, format: pattern|category — e.g. widget.example.com|marketing', 'high6-cookie-consent' ); ?></p>
		<p class="description"><?php esc_html_e( 'Use a domain or path rather than a bare word — a pattern like “stats” matches any URL containing it. Add data-h6cc-ignore to a tag to exempt it from blocking entirely.', 'high6-cookie-consent' ); ?></p>
		<?php
		$lines = array();
		foreach ( $settings['custom_blocklist'] as $rule ) {
			$lines[] = $rule['pattern'] . '|' . $rule['category'];
		}
		?>
		<textarea name="custom_blocklist" class="large-text code" rows="6" placeholder="widget.example.com|marketing"><?php echo esc_textarea( implode( "\n", $lines ) ); ?></textarea>
		<p class="description"><?php echo esc_html( sprintf( __( 'Valid categories: %s', 'high6-cookie-consent' ), implode( ', ', $category_options ) ) ); ?></p>
		<?php
	}

	/**
	 * Consent log tab.
	 *
	 * @return void
	 */
	private static function render_log_tab() {
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$result = H6CC_Consent_Log::get_entries( $page, 50 );
		$pages  = (int) ceil( $result['total'] / 50 );
		?>
		<p>
			<?php echo esc_html( sprintf( __( '%d consent records stored locally.', 'high6-cookie-consent' ), $result['total'] ) ); ?>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=h6cc_export_log' ), 'h6cc_export_log' ) ); ?>"><?php esc_html_e( 'Export CSV', 'high6-cookie-consent' ); ?></a>
		</p>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date (UTC)', 'high6-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Consent ID', 'high6-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Action', 'high6-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Categories', 'high6-cookie-consent' ); ?></th>
					<th><?php esc_html_e( 'Version', 'high6-cookie-consent' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $result['items'] ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No consent records yet.', 'high6-cookie-consent' ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $result['items'] as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row->created_at ); ?></td>
							<td><code><?php echo esc_html( $row->consent_id ); ?></code></td>
							<td><?php echo esc_html( $row->action ); ?></td>
							<td><code><?php echo esc_html( $row->categories ); ?></code></td>
							<td><?php echo esc_html( $row->consent_version ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php if ( $pages > 1 ) : ?>
			<p>
				<?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
					<a class="button <?php echo $i === $page ? 'button-primary' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=log&paged=' . $i ) ); ?>"><?php echo esc_html( $i ); ?></a>
				<?php endfor; ?>
			</p>
			<?php
		endif;
	}

	/**
	 * Persist settings from any tab.
	 *
	 * @return void
	 */
	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'high6-cookie-consent' ) );
		}
		check_admin_referer( 'h6cc_save_settings' );

		$tab    = isset( $_POST['h6cc_tab'] ) ? sanitize_key( $_POST['h6cc_tab'] ) : 'general';
		$update = array();

		if ( 'general' === $tab ) {
			$update['enabled']          = ! empty( $_POST['enabled'] );
			$update['version']          = isset( $_POST['version'] ) ? sanitize_text_field( wp_unslash( $_POST['version'] ) ) : '1.0';
			$update['expiry_days']      = isset( $_POST['expiry_days'] ) ? min( 730, max( 1, absint( $_POST['expiry_days'] ) ) ) : 365;
			$update['reload_on_change'] = ! empty( $_POST['reload_on_change'] );
			$update['log_consent']      = ! empty( $_POST['log_consent'] );
			$update['gcm_enabled']      = ! empty( $_POST['gcm_enabled'] );
			$update['auto_block']       = ! empty( $_POST['auto_block'] );
		}

		if ( 'banner' === $tab && isset( $_POST['banner'] ) && is_array( $_POST['banner'] ) ) {
			$in     = wp_unslash( $_POST['banner'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$banner = array(
				'position'           => sanitize_key( $in['position'] ?? 'bottom' ),
				'title'              => sanitize_text_field( $in['title'] ?? '' ),
				'message'            => wp_kses_post( $in['message'] ?? '' ),
				'accept_text'        => sanitize_text_field( $in['accept_text'] ?? '' ),
				'reject_text'        => sanitize_text_field( $in['reject_text'] ?? '' ),
				'customize_text'     => sanitize_text_field( $in['customize_text'] ?? '' ),
				'save_text'          => sanitize_text_field( $in['save_text'] ?? '' ),
				'privacy_policy_url' => esc_url_raw( $in['privacy_policy_url'] ?? '' ),
				'show_revisit'       => ! empty( $in['show_revisit'] ),
				'colors'             => array(
					'background'  => sanitize_hex_color( $in['colors']['background'] ?? '' ) ?: '#ffffff',
					'text'        => sanitize_hex_color( $in['colors']['text'] ?? '' ) ?: '#1f2937',
					'accent'      => sanitize_hex_color( $in['colors']['accent'] ?? '' ) ?: '#0d5428',
					'accent_text' => sanitize_hex_color( $in['colors']['accent_text'] ?? '' ) ?: '#ffffff',
				),
			);
			$update['banner'] = $banner;
		}

		if ( 'styling' === $tab ) {
			$update['custom_css'] = isset( $_POST['custom_css'] ) ? self::sanitize_css( wp_unslash( $_POST['custom_css'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}

		if ( 'categories' === $tab && isset( $_POST['categories'] ) && is_array( $_POST['categories'] ) ) {
			$current = H6CC_Settings::get_value( 'categories', array() );
			$in      = wp_unslash( $_POST['categories'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			foreach ( $current as $slug => $cat ) {
				if ( ! isset( $in[ $slug ] ) ) {
					continue;
				}
				$row = $in[ $slug ];
				$current[ $slug ]['title']       = sanitize_text_field( $row['title'] ?? $cat['title'] );
				$current[ $slug ]['description'] = sanitize_textarea_field( $row['description'] ?? $cat['description'] );
				$current[ $slug ]['examples']    = sanitize_text_field( $row['examples'] ?? $cat['examples'] );
				$current[ $slug ]['enabled']     = ! empty( $cat['required'] ) ? true : ! empty( $row['enabled'] );
			}
			$update['categories'] = $current;
		}

		if ( 'blocking' === $tab && isset( $_POST['custom_blocklist'] ) ) {
			$valid_cats = array_keys( H6CC_Settings::get_value( 'categories', array() ) );
			$rules      = array();
			$lines      = explode( "\n", sanitize_textarea_field( wp_unslash( $_POST['custom_blocklist'] ) ) );
			foreach ( $lines as $line ) {
				$parts = array_map( 'trim', explode( '|', $line ) );
				if ( 2 === count( $parts ) && '' !== $parts[0] && in_array( $parts[1], $valid_cats, true ) ) {
					$rules[] = array(
						'pattern'  => $parts[0],
						'category' => $parts[1],
					);
				}
			}
			$update['custom_blocklist'] = $rules;
		}

		H6CC_Settings::update( $update );

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . $tab . '&updated=1' ) );
		exit;
	}

	/**
	 * Sanitize the custom CSS: strip any markup so nothing can break out of the
	 * <style> element this is printed inside.
	 *
	 * @param string $css Raw CSS.
	 * @return string
	 */
	private static function sanitize_css( $css ) {
		$css = (string) $css;
		$css = str_ireplace( array( '</style', '<style', '<script', '</script' ), '', $css );
		$css = wp_strip_all_tags( $css );
		return trim( $css );
	}
}
