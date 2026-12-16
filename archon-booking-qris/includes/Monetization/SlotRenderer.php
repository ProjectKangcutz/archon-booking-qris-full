<?php
/**
 * Safe HTML renderer for optional non-transactional monetization slots.
 *
 * @package ArchonDigital\BookingQris\Monetization
 */

namespace ArchonDigital\BookingQris\Monetization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders lightweight escaped ad/promo cards and blocks transactional areas.
 */
final class SlotRenderer {

	/**
	 * Runtime lock preventing any ad from rendering inside booking form, QRIS payment, confirmation, or ticket blocks.
	 *
	 * @var bool
	 */
	private static bool $in_transactional_zone = false;

	/**
	 * Enter protected transactional zone (booking form, QRIS payment, confirmation, digital ticket).
	 *
	 * @return void
	 */
	public static function enter_transactional_zone(): void {
		self::$in_transactional_zone = true;
	}

	/**
	 * Leave protected transactional zone.
	 *
	 * @return void
	 */
	public static function leave_transactional_zone(): void {
		self::$in_transactional_zone = false;
	}

	/**
	 * Render active slots for a whitelisted non-transactional placement.
	 *
	 * @param string $placement Placement identifier.
	 * @return string Escaped HTML markup or empty string when disabled/blocked.
	 */
	public static function render( string $placement ): string {
		if ( self::$in_transactional_zone ) {
			return '';
		}

		$placement = sanitize_key( $placement );
		$slots     = MonetizationManager::get_active_slots_for_placement( $placement );

		if ( empty( $slots ) ) {
			return '';
		}

		$is_admin_slot = 0 === strpos( $placement, 'admin_' );
		$wrap_class    = $is_admin_slot
			? 'abq-admin-ad-slot abq-admin-ad-slot--' . $placement
			: 'abq-ad-slot abq-ad-slot--' . $placement;

		ob_start();
		?>
		<aside class="<?php echo esc_attr( $wrap_class ); ?>" aria-label="<?php esc_attr_e( 'Informasi & Promosi', 'archon-booking-qris' ); ?>">
			<?php foreach ( $slots as $slot ) : ?>
				<?php self::render_item( $slot, $is_admin_slot ); ?>
			<?php endforeach; ?>
		</aside>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a single strictly escaped lightweight promo/ad item.
	 *
	 * @param array<string, mixed> $slot          Sanitized slot item.
	 * @param bool                 $is_admin_slot Whether rendering inside WP Admin.
	 * @return void
	 */
	private static function render_item( array $slot, bool $is_admin_slot ): void {
		$format      = (string) $slot['format'];
		$title       = (string) $slot['title'];
		$description = (string) $slot['description'];
		$cta_label   = (string) $slot['cta_label'];
		$badge_label = (string) $slot['badge_label'];
		$target_url  = (string) $slot['target_url'];
		$image_url   = (string) $slot['image_url'];

		if ( '' === $badge_label ) {
			$badge_label = self::default_badge_for_format( $format );
		}

		$item_cls = ( $is_admin_slot ? 'abq-admin-ad-card' : 'abq-ad-card' ) . ' abq-ad-format--' . $format;
		?>
		<div class="<?php echo esc_attr( $item_cls ); ?>">
			<?php if ( 'banner' === $format && '' !== $image_url ) : ?>
				<div class="abq-ad-banner-wrap">
					<?php if ( '' !== $badge_label ) : ?>
						<span class="abq-ad-badge"><?php echo esc_html( $badge_label ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $target_url ) : ?>
						<a href="<?php echo esc_url( $target_url ); ?>" target="_blank" rel="noopener noreferrer sponsored nofollow" class="abq-ad-banner-link">
							<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( '' !== $title ? $title : __( 'Banner Promosi', 'archon-booking-qris' ) ); ?>" loading="lazy" />
						</a>
					<?php else : ?>
						<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( '' !== $title ? $title : __( 'Banner Promosi', 'archon-booking-qris' ) ); ?>" loading="lazy" />
					<?php endif; ?>
				</div>
			<?php else : ?>
				<?php if ( '' !== $image_url && in_array( $format, array( 'sponsored_card', 'affiliate_card', 'archon_promo' ), true ) ) : ?>
					<div class="abq-ad-thumb">
						<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( $title ); ?>" loading="lazy" />
					</div>
				<?php endif; ?>

				<div class="abq-ad-body">
					<?php if ( '' !== $badge_label ) : ?>
						<span class="abq-ad-badge"><?php echo esc_html( $badge_label ); ?></span>
					<?php endif; ?>

					<?php if ( '' !== $title ) : ?>
						<strong class="abq-ad-title"><?php echo esc_html( $title ); ?></strong>
					<?php endif; ?>

					<?php if ( '' !== $description ) : ?>
						<p class="abq-ad-desc"><?php echo esc_html( $description ); ?></p>
					<?php endif; ?>
				</div>

				<?php if ( '' !== $target_url ) : ?>
					<div class="abq-ad-cta-wrap">
						<a
							href="<?php echo esc_url( $target_url ); ?>"
							target="_blank"
							rel="noopener noreferrer sponsored nofollow"
							class="<?php echo esc_attr( $is_admin_slot ? 'button button-secondary abq-ad-cta' : 'abq-ad-cta' ); ?>"
						>
							<?php echo esc_html( $cta_label ); ?>
						</a>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Return default disclosure badge label per lightweight format.
	 *
	 * @param string $format Format identifier.
	 * @return string
	 */
	private static function default_badge_for_format( string $format ): string {
		switch ( $format ) {
			case 'sponsored_card':
				return __( 'Bersponsor', 'archon-booking-qris' );
			case 'affiliate_card':
				return __( 'Rekomendasi Mitra', 'archon-booking-qris' );
			case 'archon_promo':
				return __( 'Archon Digital', 'archon-booking-qris' );
			case 'native_text':
				return __( 'Info Mitra', 'archon-booking-qris' );
			case 'banner':
			default:
				return __( 'Sponsor', 'archon-booking-qris' );
		}
	}
}
