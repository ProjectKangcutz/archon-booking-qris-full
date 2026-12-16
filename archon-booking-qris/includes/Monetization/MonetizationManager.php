<?php
/**
 * Optional monetization manager: settings, strict sanitization, and opt-in feed loader.
 *
 * @package ArchonDigital\BookingQris\Monetization
 */

namespace ArchonDigital\BookingQris\Monetization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages optional non-intrusive monetization settings and sanitized slot items.
 */
final class MonetizationManager {

	/**
	 * WordPress option key for monetization master & external opt-in settings.
	 *
	 * @var string
	 */
	public const OPTION_SETTINGS = 'abq_monetization_settings';

	/**
	 * WordPress option key for locally managed promotional/ad slots.
	 *
	 * @var string
	 */
	public const OPTION_SLOTS = 'abq_monetization_slots';

	/**
	 * Transient key for cached opt-in external feed items.
	 *
	 * @var string
	 */
	public const TRANSIENT_REMOTE_FEED = 'abq_monetization_remote_feed';

	/**
	 * Strictly whitelisted non-transactional placement identifiers.
	 *
	 * @var array<string, string>
	 */
	public const ALLOWED_PLACEMENTS = array(
		'admin_dashboard_top'     => 'Admin Dashboard — Atas (Di atas metrik)',
		'admin_dashboard_bottom'  => 'Admin Dashboard — Bawah (Di bawah tabel layanan)',
		'admin_settings_bottom'   => 'Admin Pengaturan — Bawah',
		'frontend_header'         => 'Frontend — Header Halaman Booking/Antrean',
		'frontend_content_bottom' => 'Frontend — Bawah Konten Halaman',
		'frontend_footer'         => 'Frontend — Footer Halaman',
		'booking_page_header'     => 'Halaman Booking — Header (Di luar formulir)',
		'booking_page_info'       => 'Halaman Booking — Info Bawah (Di luar formulir & tiket)',
	);

	/**
	 * Strictly whitelisted lightweight ad/promo formats.
	 *
	 * @var array<string, string>
	 */
	public const ALLOWED_FORMATS = array(
		'banner'         => 'Banner Gambar',
		'sponsored_card' => 'Kartu Sponsor',
		'native_text'    => 'Teks Native',
		'affiliate_card' => 'Kartu Afiliasi',
		'archon_promo'   => 'Promo Archon Digital',
	);

	/**
	 * Register optional non-transactional frontend and admin slot hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'abq_render_monetization_slot', array( $this, 'handle_render_action' ), 10, 1 );

		if ( ! is_admin() ) {
			add_filter( 'the_content', array( $this, 'inject_frontend_content_slots' ), 20 );
			add_action( 'wp_footer', array( $this, 'render_frontend_footer_slot' ), 20 );
		}
	}

	/**
	 * Return monetization settings merged with safe Master-OFF defaults.
	 *
	 * @return array{
	 *     ads_enabled: int,
	 *     allow_external_feed: int,
	 *     external_feed_url: string
	 * }
	 */
	public static function get_settings(): array {
		$defaults = array(
			'ads_enabled'         => 0,
			'allow_external_feed' => 0,
			'external_feed_url'   => '',
		);

		$saved = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$merged = wp_parse_args( $saved, $defaults );

		return array(
			'ads_enabled'         => ! empty( $merged['ads_enabled'] ) ? 1 : 0,
			'allow_external_feed' => ! empty( $merged['allow_external_feed'] ) ? 1 : 0,
			'external_feed_url'   => self::sanitize_https_url( (string) $merged['external_feed_url'] ),
		);
	}

	/**
	 * Check whether optional monetization is enabled via Master Switch.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		$settings = self::get_settings();
		return 1 === $settings['ads_enabled'];
	}

	/**
	 * Check whether a placement key is in the allowed non-transactional whitelist.
	 *
	 * @param string $placement Placement identifier.
	 * @return bool
	 */
	public static function is_valid_placement( string $placement ): bool {
		return array_key_exists( sanitize_key( $placement ), self::ALLOWED_PLACEMENTS );
	}

	/**
	 * Check whether a format key is in the allowed lightweight format whitelist.
	 *
	 * @param string $format Format identifier.
	 * @return bool
	 */
	public static function is_valid_format( string $format ): bool {
		return array_key_exists( sanitize_key( $format ), self::ALLOWED_FORMATS );
	}

	/**
	 * Return all saved local slots after strict sanitization.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_local_slots(): array {
		$raw = get_option( self::OPTION_SLOTS, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$clean = array();
		foreach ( $raw as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$sanitized = self::sanitize_slot_item( $item );
			if ( null !== $sanitized ) {
				$clean[] = $sanitized;
			}
		}

		return $clean;
	}

	/**
	 * Retrieve active slots for a specific whitelisted placement.
	 *
	 * @param string $placement Placement identifier.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_active_slots_for_placement( string $placement ): array {
		$placement = sanitize_key( $placement );
		if ( ! self::is_enabled() || ! self::is_valid_placement( $placement ) ) {
			return array();
		}

		$matched = array();

		foreach ( self::get_local_slots() as $slot ) {
			if ( 1 === (int) $slot['is_active'] && $slot['placement'] === $placement ) {
				$matched[] = $slot;
			}
		}

		$settings = self::get_settings();
		if ( 1 === $settings['allow_external_feed'] && '' !== $settings['external_feed_url'] ) {
			foreach ( self::get_remote_slots( $settings['external_feed_url'] ) as $remote_slot ) {
				if ( 1 === (int) $remote_slot['is_active'] && $remote_slot['placement'] === $placement ) {
					$matched[] = $remote_slot;
				}
			}
		}

		return array_slice( $matched, 0, 2 );
	}

	/**
	 * Sanitize and validate a single slot/ad record without allowing arbitrary HTML/PHP/JS.
	 *
	 * @param array<string, mixed> $raw Raw input item.
	 * @return array<string, mixed>|null
	 */
	public static function sanitize_slot_item( array $raw ): ?array {
		$placement = isset( $raw['placement'] ) ? sanitize_key( (string) $raw['placement'] ) : '';
		$format    = isset( $raw['format'] ) ? sanitize_key( (string) $raw['format'] ) : '';

		if ( ! self::is_valid_placement( $placement ) || ! self::is_valid_format( $format ) ) {
			return null;
		}

		$id          = isset( $raw['id'] ) ? sanitize_key( (string) $raw['id'] ) : '';
		$title       = self::clean_plain_text( (string) ( $raw['title'] ?? '' ), 120 );
		$description = self::clean_plain_text( (string) ( $raw['description'] ?? '' ), 280 );
		$cta_label   = self::clean_plain_text( (string) ( $raw['cta_label'] ?? '' ), 40 );
		$badge_label = self::clean_plain_text( (string) ( $raw['badge_label'] ?? '' ), 32 );
		$target_url  = self::sanitize_web_url( (string) ( $raw['target_url'] ?? '' ) );
		$image_url   = self::sanitize_web_url( (string) ( $raw['image_url'] ?? '' ) );
		$is_active   = ! empty( $raw['is_active'] ) ? 1 : 0;

		if ( '' === $id ) {
			$id = 'abq_ad_' . substr( md5( $placement . '|' . $format . '|' . $title . '|' . wp_rand() ), 0, 10 );
		}

		if ( 'banner' === $format && '' === $image_url ) {
			return null;
		}

		if ( 'banner' !== $format && '' === $title ) {
			return null;
		}

		return array(
			'id'          => $id,
			'placement'   => $placement,
			'format'      => $format,
			'title'       => $title,
			'description' => $description,
			'cta_label'   => '' !== $cta_label ? $cta_label : __( 'Selengkapnya', 'archon-booking-qris' ),
			'badge_label' => $badge_label,
			'target_url'  => $target_url,
			'image_url'   => $image_url,
			'is_active'   => $is_active,
		);
	}

	/**
	 * Clear cached opt-in external feed transient.
	 *
	 * @return void
	 */
	public static function clear_remote_cache(): void {
		delete_transient( self::TRANSIENT_REMOTE_FEED );
	}

	/**
	 * Action callback to render a whitelisted non-transactional placement safely.
	 *
	 * @param string $placement Placement identifier.
	 * @return void
	 */
	public function handle_render_action( string $placement ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside SlotRenderer.
		echo SlotRenderer::render( $placement );
	}

	/**
	 * Inject frontend_header and frontend_content_bottom strictly outside plugin widget containers.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function inject_frontend_content_slots( string $content ): string {
		if ( ! self::is_enabled() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}

		if ( ! $this->current_post_has_plugin_shortcode() ) {
			return $content;
		}

		$header_html = SlotRenderer::render( 'frontend_header' );
		$bottom_html = SlotRenderer::render( 'frontend_content_bottom' );

		return $header_html . $content . $bottom_html;
	}

	/**
	 * Render frontend_footer slot on pages using plugin shortcodes when enabled.
	 *
	 * @return void
	 */
	public function render_frontend_footer_slot(): void {
		if ( ! self::is_enabled() || ! is_singular() || ! $this->current_post_has_plugin_shortcode() ) {
			return;
		}

		$html = SlotRenderer::render( 'frontend_footer' );
		if ( '' !== $html ) {
			echo '<div class="abq-monetization-footer-wrap">';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside SlotRenderer.
			echo $html;
			echo '</div>';
		}
	}

	/**
	 * Fetch and sanitize opt-in external JSON feed without sending any customer/transaction data.
	 *
	 * @param string $feed_url Validated HTTPS feed URL.
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_remote_slots( string $feed_url ): array {
		$cached = get_transient( self::TRANSIENT_REMOTE_FEED );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_safe_remote_get(
			$feed_url,
			array(
				'timeout'     => 3,
				'redirection' => 2,
				'sslverify'   => true,
				'headers'     => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			set_transient( self::TRANSIENT_REMOTE_FEED, array(), 15 * MINUTE_IN_SECONDS );
			return array();
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			set_transient( self::TRANSIENT_REMOTE_FEED, array(), 15 * MINUTE_IN_SECONDS );
			return array();
		}

		$items_raw = isset( $data['slots'] ) && is_array( $data['slots'] ) ? $data['slots'] : $data;
		$sanitized = array();

		foreach ( array_slice( $items_raw, 0, 20 ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$clean = self::sanitize_slot_item( $item );
			if ( null !== $clean ) {
				$sanitized[] = $clean;
			}
		}

		set_transient( self::TRANSIENT_REMOTE_FEED, $sanitized, 6 * HOUR_IN_SECONDS );

		return $sanitized;
	}

	/**
	 * Check whether the active singular post contains any plugin shortcode.
	 *
	 * @return bool
	 */
	private function current_post_has_plugin_shortcode(): bool {
		global $post;
		if ( ! is_a( $post, 'WP_Post' ) ) {
			return false;
		}

		return has_shortcode( $post->post_content, 'archon_booking_form' )
			|| has_shortcode( $post->post_content, 'archon_queue_display' );
	}

	/**
	 * Strip all tags and truncate plain text safely.
	 *
	 * @param string $value      Raw text.
	 * @param int    $max_length Maximum character length.
	 * @return string
	 */
	private static function clean_plain_text( string $value, int $max_length ): string {
		$text = trim( sanitize_textarea_field( wp_strip_all_tags( $value ) ) );
		if ( '' === $text ) {
			return '';
		}

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max_length );
		}

		return substr( $text, 0, $max_length );
	}

	/**
	 * Sanitize and validate an HTTP/HTTPS web URL.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private static function sanitize_web_url( string $url ): string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return '';
		}

		$clean = esc_url_raw( $trimmed, array( 'http', 'https' ) );
		if ( '' === $clean || ! wp_http_validate_url( $clean ) ) {
			return '';
		}

		return $clean;
	}

	/**
	 * Sanitize and validate an HTTPS-only URL for opt-in external feed fetching.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private static function sanitize_https_url( string $url ): string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return '';
		}

		$clean = esc_url_raw( $trimmed, array( 'https' ) );
		if ( '' === $clean || 0 !== strpos( strtolower( $clean ), 'https://' ) || ! wp_http_validate_url( $clean ) ) {
			return '';
		}

		return $clean;
	}
}
