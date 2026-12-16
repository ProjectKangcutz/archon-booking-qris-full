<?php
/**
 * Database schema installer and table registry for Archon Booking & Queue QRIS.
 *
 * @package ArchonDigital\BookingQris\Database
 */

namespace ArchonDigital\BookingQris\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and maintains custom database tables via dbDelta().
 */
final class Schema {

	/**
	 * Current database schema version.
	 *
	 * @var string
	 */
	public const DB_VERSION = '1.0.0';

	/**
	 * Return prefixed custom table names used by the plugin.
	 *
	 * @return array<string, string>
	 */
	public static function get_table_names(): array {
		global $wpdb;

		return array(
			'services'     => $wpdb->prefix . 'abq_services',
			'schedules'    => $wpdb->prefix . 'abq_schedules',
			'bookings'     => $wpdb->prefix . 'abq_bookings',
			'transactions' => $wpdb->prefix . 'abq_transactions',
		);
	}

	/**
	 * Create or update all custom plugin tables using dbDelta().
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();
		$tables          = self::get_table_names();

		$sql_services = "CREATE TABLE {$tables['services']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(150) NOT NULL,
			description TEXT NULL,
			price BIGINT UNSIGNED NOT NULL DEFAULT 0,
			duration_minutes INT UNSIGNED NOT NULL DEFAULT 30,
			slot_capacity INT UNSIGNED NOT NULL DEFAULT 1,
			queue_prefix VARCHAR(16) NOT NULL DEFAULT 'A-',
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY is_active (is_active)
		) {$charset_collate};";

		$sql_schedules = "CREATE TABLE {$tables['schedules']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			service_id BIGINT UNSIGNED NULL,
			day_of_week TINYINT UNSIGNED NOT NULL,
			start_time TIME NOT NULL,
			end_time TIME NOT NULL,
			blackout_date DATE NULL,
			is_closed TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY service_day (service_id, day_of_week),
			KEY blackout_date (blackout_date)
		) {$charset_collate};";

		$sql_bookings = "CREATE TABLE {$tables['bookings']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			booking_code VARCHAR(40) NOT NULL,
			service_id BIGINT UNSIGNED NOT NULL,
			booking_date DATE NOT NULL,
			slot_time TIME NOT NULL,
			queue_number VARCHAR(32) NOT NULL,
			queue_sequence INT UNSIGNED NOT NULL DEFAULT 0,
			customer_name VARCHAR(150) NOT NULL,
			customer_phone VARCHAR(40) NOT NULL,
			customer_email VARCHAR(150) NULL,
			status VARCHAR(32) NOT NULL DEFAULT 'pending_payment',
			expires_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY booking_code (booking_code),
			KEY slot_lookup (service_id, booking_date, slot_time, status),
			KEY expiry_scan (status, expires_at)
		) {$charset_collate};";

		$sql_transactions = "CREATE TABLE {$tables['transactions']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			booking_id BIGINT UNSIGNED NOT NULL,
			order_id VARCHAR(100) NOT NULL,
			midtrans_transaction_id VARCHAR(120) NULL,
			gross_amount BIGINT UNSIGNED NOT NULL DEFAULT 0,
			qr_string TEXT NULL,
			qr_url TEXT NULL,
			payment_status VARCHAR(40) NOT NULL DEFAULT 'pending',
			raw_payload LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY order_id (order_id),
			KEY booking_id (booking_id)
		) {$charset_collate};";

		dbDelta( $sql_services );
		dbDelta( $sql_schedules );
		dbDelta( $sql_bookings );
		dbDelta( $sql_transactions );
	}

	/**
	 * Drop all custom plugin tables during full uninstallation.
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		$tables = self::get_table_names();

		// Drop dependent tables before parent tables.
		$drop_order = array(
			$tables['transactions'],
			$tables['bookings'],
			$tables['schedules'],
			$tables['services'],
		);

		foreach ( $drop_order as $table_name ) {
			$safe_table = preg_replace( '/[^a-zA-Z0-9_]/', '', $table_name );
			if ( '' !== $safe_table ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query( "DROP TABLE IF EXISTS `{$safe_table}`" );
			}
		}
	}
}
