<?php
/**
 * WordPress Admin menu registration and asset loader.
 *
 * @package ArchonDigital\BookingQris\Admin
 */

namespace ArchonDigital\BookingQris\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers WP Admin menus, submenus, page load handlers, and admin styles.
 */
final class MenuPage {

	/**
	 * Primary admin menu and Services page slug.
	 *
	 * @var string
	 */
	public const MENU_SLUG = 'archon-booking-qris';

	/**
	 * Schedules & blackout dates submenu slug.
	 *
	 * @var string
	 */
	public const SCHEDULES_SLUG = 'archon-booking-qris-schedules';

	/**
	 * Midtrans & QRIS settings submenu slug.
	 *
	 * @var string
	 */
	public const SETTINGS_SLUG = 'archon-booking-qris-settings';

	/**
	 * Services admin page controller.
	 *
	 * @var ServicesPage
	 */
	private ServicesPage $services_page;

	/**
	 * Schedules admin page controller.
	 *
	 * @var SchedulesPage
	 */
	private SchedulesPage $schedules_page;

	/**
	 * Settings admin page controller.
	 *
	 * @var SettingsPage
	 */
	private SettingsPage $settings_page;

	/**
	 * Registered page hook suffixes for conditional asset loading.
	 *
	 * @var string[]
	 */
	private array $hook_suffixes = array();

	/**
	 * Initialize page controllers.
	 */
	public function __construct() {
		$this->services_page  = new ServicesPage();
		$this->schedules_page = new SchedulesPage();
		$this->settings_page  = new SettingsPage();
	}

	/**
	 * Hook menu registration and asset enqueuing into WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register top-level and submenu pages in WP Admin.
	 *
	 * @return void
	 */
	public function register_menus(): void {
		$top_hook = add_menu_page(
			__( 'Archon Booking — Layanan', 'archon-booking-qris' ),
			__( 'Archon Booking', 'archon-booking-qris' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this->services_page, 'render' ),
			'dashicons-calendar-alt',
			58
		);

		$services_hook = add_submenu_page(
			self::MENU_SLUG,
			__( 'Layanan — Archon Booking', 'archon-booking-qris' ),
			__( 'Layanan', 'archon-booking-qris' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this->services_page, 'render' )
		);

		$schedules_hook = add_submenu_page(
			self::MENU_SLUG,
			__( 'Jadwal & Libur — Archon Booking', 'archon-booking-qris' ),
			__( 'Jadwal & Libur', 'archon-booking-qris' ),
			'manage_options',
			self::SCHEDULES_SLUG,
			array( $this->schedules_page, 'render' )
		);

		$settings_hook = add_submenu_page(
			self::MENU_SLUG,
			__( 'Pengaturan — Archon Booking', 'archon-booking-qris' ),
			__( 'Pengaturan', 'archon-booking-qris' ),
			'manage_options',
			self::SETTINGS_SLUG,
			array( $this->settings_page, 'render' )
		);

		if ( is_string( $top_hook ) && '' !== $top_hook ) {
			$this->hook_suffixes[] = $top_hook;
		}

		if ( is_string( $services_hook ) && '' !== $services_hook ) {
			$this->hook_suffixes[] = $services_hook;
			add_action( 'load-' . $services_hook, array( $this->services_page, 'handle_actions' ) );
		} elseif ( is_string( $top_hook ) && '' !== $top_hook ) {
			add_action( 'load-' . $top_hook, array( $this->services_page, 'handle_actions' ) );
		}

		if ( is_string( $schedules_hook ) && '' !== $schedules_hook ) {
			$this->hook_suffixes[] = $schedules_hook;
			add_action( 'load-' . $schedules_hook, array( $this->schedules_page, 'handle_actions' ) );
		}

		if ( is_string( $settings_hook ) && '' !== $settings_hook ) {
			$this->hook_suffixes[] = $settings_hook;
			add_action( 'load-' . $settings_hook, array( $this->settings_page, 'handle_actions' ) );
		}

		$this->hook_suffixes = array_values( array_unique( $this->hook_suffixes ) );
	}

	/**
	 * Enqueue plugin admin stylesheet only on Archon Booking admin screens.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, $this->hook_suffixes, true ) ) {
			return;
		}

		wp_enqueue_style(
			'abq-admin',
			ABQ_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			ABQ_VERSION
		);
	}
}
