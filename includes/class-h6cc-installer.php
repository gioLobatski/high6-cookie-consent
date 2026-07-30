<?php
/**
 * Activation / upgrade routines: creates the local consent log table.
 *
 * @package High6CookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class H6CC_Installer
 */
class H6CC_Installer {

	const DB_VERSION_OPTION = 'h6cc_db_version';

	/**
	 * Consent log table name (unprefixed).
	 *
	 * @return string
	 */
	public static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'h6cc_consent_log';
	}

	/**
	 * Activation hook.
	 *
	 * @return void
	 */
	public static function activate() {
		self::install_tables();
		if ( false === get_option( H6CC_Settings::OPTION, false ) ) {
			add_option( H6CC_Settings::OPTION, H6CC_Settings::defaults() );
		}
		update_option( self::DB_VERSION_OPTION, H6CC_VERSION );
	}

	/**
	 * Deactivation hook. Keeps data (consent proof must survive deactivation).
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Intentionally empty: consent logs are legal records, never auto-delete.
	}

	/**
	 * Run table upgrades when the plugin version changes.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== H6CC_VERSION ) {
			self::install_tables();
			update_option( self::DB_VERSION_OPTION, H6CC_VERSION );
		}
	}

	/**
	 * Create/upgrade the consent log table via dbDelta.
	 *
	 * @return void
	 */
	public static function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::log_table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			consent_id VARCHAR(64) NOT NULL,
			consent_version VARCHAR(16) NOT NULL,
			ip_hash VARCHAR(64) NOT NULL,
			url TEXT NULL,
			categories TEXT NULL,
			action VARCHAR(20) NOT NULL,
			user_agent VARCHAR(255) NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY created_at (created_at)
		) {$charset};";

		dbDelta( $sql );
	}
}
