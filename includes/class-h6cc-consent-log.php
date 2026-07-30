<?php
/**
 * Local consent logging: REST endpoint + storage + CSV export.
 *
 * This replaces CookieYes' cloud-only consent log. Everything stays in the
 * site's own database. IPs are stored as salted SHA-256 hashes (GDPR-friendly
 * proof of consent without storing personal data in the clear).
 *
 * @package High6CookieConsent
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class H6CC_Consent_Log
 */
class H6CC_Consent_Log {

	const REST_NAMESPACE = 'h6cc/v1';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'admin_post_h6cc_export_log', array( __CLASS__, 'export_csv' ) );
	}

	/**
	 * Public (unauthenticated) endpoint used by consent.js to record choices.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'record' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'consent_id' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'action'     => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'categories' => array(
						'type'     => 'object',
						'required' => true,
					),
					'url'        => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'esc_url_raw',
					),
				),
			)
		);
	}

	/**
	 * Record a consent event.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function record( $request ) {
		if ( ! H6CC_Settings::get_value( 'log_consent', true ) ) {
			return new WP_REST_Response( array( 'logged' => false ), 200 );
		}

		$action = $request->get_param( 'action' );
		if ( ! in_array( $action, array( 'accept_all', 'reject_all', 'custom' ), true ) ) {
			return new WP_Error( 'h6cc_invalid_action', __( 'Invalid consent action.', 'high6-cookie-consent' ), array( 'status' => 400 ) );
		}

		$consent_id = substr( preg_replace( '/[^a-zA-Z0-9\-]/', '', (string) $request->get_param( 'consent_id' ) ), 0, 64 );
		if ( '' === $consent_id ) {
			return new WP_Error( 'h6cc_invalid_id', __( 'Invalid consent id.', 'high6-cookie-consent' ), array( 'status' => 400 ) );
		}

		$categories = $request->get_param( 'categories' );
		$clean_cats = array();
		if ( is_array( $categories ) ) {
			$known = array_keys( H6CC_Settings::active_categories() );
			foreach ( $categories as $slug => $granted ) {
				$slug = sanitize_key( $slug );
				if ( in_array( $slug, $known, true ) ) {
					$clean_cats[ $slug ] = (bool) $granted;
				}
			}
		}

		global $wpdb;
		$table = H6CC_Installer::log_table();

		// Basic flood control: max one log entry per consent_id per 5 seconds.
		$recent = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE consent_id = %s AND created_at > %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$consent_id,
				gmdate( 'Y-m-d H:i:s', time() - 5 )
			)
		);
		if ( (int) $recent > 0 ) {
			return new WP_REST_Response( array( 'logged' => false, 'throttled' => true ), 200 );
		}

		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '';

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'consent_id'      => $consent_id,
				'consent_version' => (string) H6CC_Settings::get_value( 'version', '1.0' ),
				'ip_hash'         => self::hash_ip(),
				'url'             => (string) $request->get_param( 'url' ),
				'categories'      => wp_json_encode( $clean_cats ),
				'action'          => $action,
				'user_agent'      => $user_agent,
				'created_at'      => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return new WP_REST_Response( array( 'logged' => true ), 201 );
	}

	/**
	 * Salted hash of visitor IP — proof without storing the raw address.
	 *
	 * @return string
	 */
	private static function hash_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return hash( 'sha256', $ip . wp_salt( 'auth' ) );
	}

	/**
	 * Query log entries for the admin list table.
	 *
	 * @param int $page     Page (1-based).
	 * @param int $per_page Rows per page.
	 * @return array{items: array, total: int}
	 */
	public static function get_entries( $page = 1, $per_page = 50 ) {
		global $wpdb;
		$table  = H6CC_Installer::log_table();
		$offset = max( 0, ( $page - 1 ) * $per_page );

		$items = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$per_page,
				$offset
			)
		);
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Stream the entire log as CSV (admin-only, nonce protected).
	 *
	 * @return void
	 */
	public static function export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'high6-cookie-consent' ) );
		}
		check_admin_referer( 'h6cc_export_log' );

		global $wpdb;
		$table = H6CC_Installer::log_table();
		$rows  = $wpdb->get_results( "SELECT consent_id, consent_version, ip_hash, url, categories, action, user_agent, created_at FROM {$table} ORDER BY created_at DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=consent-log-' . gmdate( 'Y-m-d' ) . '.csv' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'Consent ID', 'Version', 'IP Hash', 'URL', 'Categories', 'Action', 'User Agent', 'Date (UTC)' ) );
		foreach ( (array) $rows as $row ) {
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}
}
