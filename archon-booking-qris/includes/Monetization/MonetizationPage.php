<?php
/**
 * WP Admin configuration screen for optional non-transactional monetization slots.
 *
 * @package ArchonDigital\BookingQris\Monetization
 */

namespace ArchonDigital\BookingQris\Monetization;

use ArchonDigital\BookingQris\Admin\MenuPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles monetization Master Switch, external opt-in feed settings, and local slot CRUD.
 */
final class MonetizationPage {

	/**
	 * Transient prefix for admin feedback notices.
	 *
	 * @var string
	 */
	private const NOTICE_TRANSIENT_PREFIX = 'abq_monetization_notice_';

	/**
	 * Handle PRG form and action submissions before headers are sent.
	 *
	 * @return void
	 */
	public function handle_actions(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$request_method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';

		if ( 'POST' === $request_method && isset( $_POST['abq_monetization_action'] ) ) {
			$action = sanitize_key( wp_unslash( $_POST['abq_monetization_action'] ) );

			if ( 'save_settings' === $action ) {
				$this->handle_save_settings();
				return;
			}

			if ( 'save_slot' === $action ) {
				$this->handle_save_slot();
				return;
			}

			if ( 'clear_cache' === $action ) {
				check_admin_referer( 'abq_monetization_clear_cache', 'abq_monetization_cache_nonce' );
				MonetizationManager::clear_remote_cache();
				$this->set_notice( 'success', __( 'Cache feed eksternal berhasil dibersihkan.', 'archon-booking-qris' ) );
				wp_safe_redirect( $this->get_page_url() );
				exit;
			}
		}

		if ( 'GET' === $request_method && isset( $_GET['action'], $_GET['slot_id'] ) ) {
			$action  = sanitize_key( wp_unslash( $_GET['action'] ) );
			$slot_id = sanitize_key( wp_unslash( $_GET['slot_id'] ) );

			if ( '' !== $slot_id && 'toggle_slot' === $action ) {
				$this->handle_toggle_slot( $slot_id );
				return;
			}

			if ( '' !== $slot_id && 'delete_slot' === $action ) {
				$this->handle_delete_slot( $slot_id );
				return;
			}
		}
	}

	/**
	 * Render the Monetization admin configuration page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Anda tidak memiliki izin untuk mengakses halaman ini.', 'archon-booking-qris' ) );
		}

		$settings = MonetizationManager::get_settings();
		$slots    = MonetizationManager::get_local_slots();
		$notice   = $this->consume_notice();
		?>
		<div class="wrap abq-admin-wrap">
			<div class="abq-admin-header">
				<div>
					<h1><?php esc_html_e( 'Archon Booking — Modul Monetisasi (Opsional)', 'archon-booking-qris' ); ?></h1>
					<p class="abq-admin-subtitle"><?php esc_html_e( 'Secara default nonaktif (Master OFF). Iklan dan promo hanya dapat tampil pada area non-transaksi dan dilarang keras di formulir booking, layar QRIS, konfirmasi sukses, serta tiket.', 'archon-booking-qris' ); ?></p>
				</div>
			</div>

			<?php if ( null !== $notice ) : ?>
				<div class="notice notice-<?php echo 'error' === $notice['type'] ? 'error' : 'success'; ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="abq-admin-grid">
				<div class="abq-admin-stack">
					<div class="abq-admin-card">
						<h2 class="abq-admin-card-title"><?php esc_html_e( 'Master Switch & Koneksi Eksternal', 'archon-booking-qris' ); ?></h2>

						<form method="post" action="<?php echo esc_url( $this->get_page_url() ); ?>" class="abq-admin-form">
							<?php wp_nonce_field( 'abq_save_monetization_settings', 'abq_monetization_settings_nonce' ); ?>
							<input type="hidden" name="abq_monetization_action" value="save_settings" />

							<div class="abq-admin-form-group">
								<label class="abq-admin-checkbox-label" for="abq-ads-enabled">
									<input type="checkbox" id="abq-ads-enabled" name="ads_enabled" value="1" <?php checked( 1, $settings['ads_enabled'] ); ?> />
									<span><?php esc_html_e( 'Aktifkan Modul Monetisasi (Master ON)', 'archon-booking-qris' ); ?></span>
								</label>
								<span class="abq-admin-help"><?php esc_html_e( 'Jika tidak dicentang (Master OFF), tidak ada slot iklan/promo yang dirender maupun request eksternal yang dijalankan.', 'archon-booking-qris' ); ?></span>
							</div>

							<div class="abq-admin-form-group">
								<label class="abq-admin-checkbox-label" for="abq-allow-external-feed">
									<input type="checkbox" id="abq-allow-external-feed" name="allow_external_feed" value="1" <?php checked( 1, $settings['allow_external_feed'] ); ?> />
									<span><?php esc_html_e( 'Izinkan Koneksi Feed Eksternal (Opt-In)', 'archon-booking-qris' ); ?></span>
								</label>
								<span class="abq-admin-help"><?php esc_html_e( 'Hanya melakukan HTTP GET JSON pasif ke URL HTTPS tepercaya. Tidak pernah mengirim data pelanggan atau transaksi.', 'archon-booking-qris' ); ?></span>
							</div>

							<div class="abq-admin-form-group">
								<label for="abq-external-feed-url"><?php esc_html_e( 'URL Feed JSON Eksternal (HTTPS Opsional)', 'archon-booking-qris' ); ?></label>
								<input
									type="url"
									id="abq-external-feed-url"
									name="external_feed_url"
									value="<?php echo esc_attr( $settings['external_feed_url'] ); ?>"
									placeholder="https://archondigital.web.id/feeds/promos.json"
								/>
							</div>

							<div class="abq-admin-form-actions">
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Simpan Konfigurasi', 'archon-booking-qris' ); ?></button>
							</div>
						</form>

						<form method="post" action="<?php echo esc_url( $this->get_page_url() ); ?>" class="abq-admin-form-actions" style="margin-top:12px;">
							<?php wp_nonce_field( 'abq_monetization_clear_cache', 'abq_monetization_cache_nonce' ); ?>
							<input type="hidden" name="abq_monetization_action" value="clear_cache" />
							<button type="submit" class="button button-secondary"><?php esc_html_e( 'Bersihkan Cache Feed', 'archon-booking-qris' ); ?></button>
						</form>
					</div>

					<div class="abq-admin-card">
						<h2 class="abq-admin-card-title"><?php esc_html_e( 'Tambah Slot Iklan / Promo Lokal', 'archon-booking-qris' ); ?></h2>

						<form method="post" action="<?php echo esc_url( $this->get_page_url() ); ?>" class="abq-admin-form">
							<?php wp_nonce_field( 'abq_save_monetization_slot', 'abq_monetization_slot_nonce' ); ?>
							<input type="hidden" name="abq_monetization_action" value="save_slot" />

							<div class="abq-admin-form-group">
								<label for="abq-slot-placement"><?php esc_html_e( 'Placement Terbatas (Non-Transaksi)', 'archon-booking-qris' ); ?></label>
								<select id="abq-slot-placement" name="placement">
									<?php foreach ( MonetizationManager::ALLOWED_PLACEMENTS as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="abq-admin-form-group">
								<label for="abq-slot-format"><?php esc_html_e( 'Format Ringan', 'archon-booking-qris' ); ?></label>
								<select id="abq-slot-format" name="format">
									<?php foreach ( MonetizationManager::ALLOWED_FORMATS as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>

							<div class="abq-admin-form-group">
								<label for="abq-slot-title"><?php esc_html_e( 'Judul / Teks Utama (Teks Polos)', 'archon-booking-qris' ); ?></label>
								<input type="text" id="abq-slot-title" name="title" maxlength="120" required />
							</div>

							<div class="abq-admin-form-group">
								<label for="abq-slot-desc"><?php esc_html_e( 'Deskripsi Singkat (Opsional)', 'archon-booking-qris' ); ?></label>
								<textarea id="abq-slot-desc" name="description" rows="2" maxlength="280"></textarea>
							</div>

							<div class="abq-admin-form-row">
								<div class="abq-admin-form-group">
									<label for="abq-slot-badge"><?php esc_html_e( 'Label Badge', 'archon-booking-qris' ); ?></label>
									<input type="text" id="abq-slot-badge" name="badge_label" maxlength="32" placeholder="<?php esc_attr_e( 'Sponsor / Promo', 'archon-booking-qris' ); ?>" />
								</div>
								<div class="abq-admin-form-group">
									<label for="abq-slot-cta"><?php esc_html_e( 'Teks Tombol CTA', 'archon-booking-qris' ); ?></label>
									<input type="text" id="abq-slot-cta" name="cta_label" maxlength="40" placeholder="<?php esc_attr_e( 'Selengkapnya', 'archon-booking-qris' ); ?>" />
								</div>
							</div>

							<div class="abq-admin-form-group">
								<label for="abq-slot-target-url"><?php esc_html_e( 'URL Tujuan (HTTP/HTTPS)', 'archon-booking-qris' ); ?></label>
								<input type="url" id="abq-slot-target-url" name="target_url" placeholder="https://archondigital.web.id" />
							</div>

							<div class="abq-admin-form-group">
								<label for="abq-slot-image-url"><?php esc_html_e( 'URL Gambar (Khusus Banner / Kartu Opsional)', 'archon-booking-qris' ); ?></label>
								<input type="url" id="abq-slot-image-url" name="image_url" placeholder="https://example.com/banner.webp" />
							</div>

							<div class="abq-admin-form-group">
								<label class="abq-admin-checkbox-label" for="abq-slot-active">
									<input type="checkbox" id="abq-slot-active" name="is_active" value="1" checked />
									<span><?php esc_html_e( 'Aktifkan slot ini', 'archon-booking-qris' ); ?></span>
								</label>
							</div>

							<div class="abq-admin-form-actions">
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Tambah Slot Promo', 'archon-booking-qris' ); ?></button>
							</div>
						</form>
					</div>
				</div>

				<div class="abq-admin-card">
					<h2 class="abq-admin-card-title"><?php esc_html_e( 'Daftar Slot Monetisasi Lokal', 'archon-booking-qris' ); ?></h2>
					<?php if ( empty( $slots ) ) : ?>
						<p class="abq-admin-empty"><?php esc_html_e( 'Belum ada slot lokal. Tambahkan slot non-transaksi melalui formulir di samping bila diperlukan.', 'archon-booking-qris' ); ?></p>
					<?php else : ?>
						<div class="abq-admin-table-wrap">
							<table class="wp-list-table widefat striped abq-admin-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Placement', 'archon-booking-qris' ); ?></th>
										<th><?php esc_html_e( 'Format', 'archon-booking-qris' ); ?></th>
										<th><?php esc_html_e( 'Judul', 'archon-booking-qris' ); ?></th>
										<th><?php esc_html_e( 'Status', 'archon-booking-qris' ); ?></th>
										<th class="abq-admin-col-actions"><?php esc_html_e( 'Aksi', 'archon-booking-qris' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $slots as $slot ) : ?>
										<?php
										$slot_id    = (string) $slot['id'];
										$is_active  = 1 === (int) $slot['is_active'];
										$toggle_url = wp_nonce_url(
											$this->get_page_url(
												array(
													'action'  => 'toggle_slot',
													'slot_id' => $slot_id,
												)
											),
											'abq_toggle_monetization_slot_' . $slot_id
										);
										$delete_url = wp_nonce_url(
											$this->get_page_url(
												array(
													'action'  => 'delete_slot',
													'slot_id' => $slot_id,
												)
											),
											'abq_delete_monetization_slot_' . $slot_id
										);
										?>
										<tr>
											<td><code><?php echo esc_html( (string) $slot['placement'] ); ?></code></td>
											<td><span class="abq-admin-badge abq-admin-badge--mode"><?php echo esc_html( MonetizationManager::ALLOWED_FORMATS[ $slot['format'] ] ?? (string) $slot['format'] ); ?></span></td>
											<td>
												<strong><?php echo esc_html( (string) $slot['title'] ); ?></strong>
												<?php if ( ! empty( $slot['target_url'] ) ) : ?>
													<div class="abq-admin-row-desc"><?php echo esc_html( (string) $slot['target_url'] ); ?></div>
												<?php endif; ?>
											</td>
											<td>
												<?php if ( $is_active ) : ?>
													<span class="abq-admin-badge abq-admin-badge--active"><?php esc_html_e( 'Aktif', 'archon-booking-qris' ); ?></span>
												<?php else : ?>
													<span class="abq-admin-badge abq-admin-badge--inactive"><?php esc_html_e( 'Nonaktif', 'archon-booking-qris' ); ?></span>
												<?php endif; ?>
											</td>
											<td>
												<div class="abq-admin-actions">
													<a href="<?php echo esc_url( $toggle_url ); ?>" class="button button-small">
														<?php echo $is_active ? esc_html__( 'Nonaktifkan', 'archon-booking-qris' ) : esc_html__( 'Aktifkan', 'archon-booking-qris' ); ?>
													</a>
													<a
														href="<?php echo esc_url( $delete_url ); ?>"
														class="button button-small abq-admin-btn-danger"
														onclick="return confirm('<?php echo esc_js( __( 'Hapus slot promosi ini?', 'archon-booking-qris' ) ); ?>');"
													>
														<?php esc_html_e( 'Hapus', 'archon-booking-qris' ); ?>
													</a>
												</div>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Save Master Switch and external opt-in configuration.
	 *
	 * @return void
	 */
	private function handle_save_settings(): void {
		check_admin_referer( 'abq_save_monetization_settings', 'abq_monetization_settings_nonce' );

		$ads_enabled         = isset( $_POST['ads_enabled'] ) ? 1 : 0;
		$allow_external_feed = isset( $_POST['allow_external_feed'] ) ? 1 : 0;
		$raw_feed_url        = isset( $_POST['external_feed_url'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['external_feed_url'] ) ) ) : '';
		$feed_url            = '';

		if ( '' !== $raw_feed_url ) {
			$candidate = esc_url_raw( $raw_feed_url, array( 'https' ) );
			if ( '' === $candidate || 0 !== strpos( strtolower( $candidate ), 'https://' ) || ! wp_http_validate_url( $candidate ) ) {
				$this->set_notice( 'error', __( 'URL feed eksternal harus menggunakan HTTPS yang valid.', 'archon-booking-qris' ) );
				wp_safe_redirect( $this->get_page_url() );
				exit;
			}
			$feed_url = $candidate;
		}

		update_option(
			MonetizationManager::OPTION_SETTINGS,
			array(
				'ads_enabled'         => $ads_enabled,
				'allow_external_feed' => $allow_external_feed,
				'external_feed_url'   => $feed_url,
			),
			false
		);

		MonetizationManager::clear_remote_cache();
		$this->set_notice( 'success', __( 'Konfigurasi monetisasi berhasil disimpan.', 'archon-booking-qris' ) );

		wp_safe_redirect( $this->get_page_url() );
		exit;
	}

	/**
	 * Save a new sanitized local monetization slot.
	 *
	 * @return void
	 */
	private function handle_save_slot(): void {
		check_admin_referer( 'abq_save_monetization_slot', 'abq_monetization_slot_nonce' );

		$raw_item = array(
			'placement'   => isset( $_POST['placement'] ) ? sanitize_key( wp_unslash( $_POST['placement'] ) ) : '',
			'format'      => isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : '',
			'title'       => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			'description' => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'badge_label' => isset( $_POST['badge_label'] ) ? sanitize_text_field( wp_unslash( $_POST['badge_label'] ) ) : '',
			'cta_label'   => isset( $_POST['cta_label'] ) ? sanitize_text_field( wp_unslash( $_POST['cta_label'] ) ) : '',
			'target_url'  => isset( $_POST['target_url'] ) ? sanitize_text_field( wp_unslash( $_POST['target_url'] ) ) : '',
			'image_url'   => isset( $_POST['image_url'] ) ? sanitize_text_field( wp_unslash( $_POST['image_url'] ) ) : '',
			'is_active'   => isset( $_POST['is_active'] ) ? 1 : 0,
		);

		$clean_item = MonetizationManager::sanitize_slot_item( $raw_item );
		if ( null === $clean_item ) {
			$this->set_notice( 'error', __( 'Data slot tidak valid. Pastikan placement, format, judul, atau URL gambar banner terisi dengan format HTTP/HTTPS valid.', 'archon-booking-qris' ) );
			wp_safe_redirect( $this->get_page_url() );
			exit;
		}

		$slots   = MonetizationManager::get_local_slots();
		$slots[] = $clean_item;
		update_option( MonetizationManager::OPTION_SLOTS, $slots, false );

		$this->set_notice( 'success', __( 'Slot monetisasi lokal berhasil ditambahkan.', 'archon-booking-qris' ) );
		wp_safe_redirect( $this->get_page_url() );
		exit;
	}

	/**
	 * Toggle active status of a local slot.
	 *
	 * @param string $slot_id Slot identifier.
	 * @return void
	 */
	private function handle_toggle_slot( string $slot_id ): void {
		check_admin_referer( 'abq_toggle_monetization_slot_' . $slot_id );

		$slots = MonetizationManager::get_local_slots();
		foreach ( $slots as $idx => $slot ) {
			if ( (string) $slot['id'] === $slot_id ) {
				$slots[ $idx ]['is_active'] = 1 === (int) $slot['is_active'] ? 0 : 1;
				update_option( MonetizationManager::OPTION_SLOTS, $slots, false );
				$this->set_notice( 'success', __( 'Status slot monetisasi diperbarui.', 'archon-booking-qris' ) );
				break;
			}
		}

		wp_safe_redirect( $this->get_page_url() );
		exit;
	}

	/**
	 * Delete a local slot by ID.
	 *
	 * @param string $slot_id Slot identifier.
	 * @return void
	 */
	private function handle_delete_slot( string $slot_id ): void {
		check_admin_referer( 'abq_delete_monetization_slot_' . $slot_id );

		$slots    = MonetizationManager::get_local_slots();
		$filtered = array_values(
			array_filter(
				$slots,
				static function ( array $slot ) use ( $slot_id ): bool {
					return (string) $slot['id'] !== $slot_id;
				}
			)
		);

		update_option( MonetizationManager::OPTION_SLOTS, $filtered, false );
		$this->set_notice( 'success', __( 'Slot monetisasi berhasil dihapus.', 'archon-booking-qris' ) );

		wp_safe_redirect( $this->get_page_url() );
		exit;
	}

	/**
	 * Build URL for the Monetization admin page.
	 *
	 * @param array<string, string> $args Optional query args.
	 * @return string
	 */
	private function get_page_url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array( 'page' => MenuPage::MONETIZATION_SLUG ),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Store a short-lived feedback notice across PRG redirects.
	 *
	 * @param string $type    Notice type.
	 * @param string $message Notice text.
	 * @return void
	 */
	private function set_notice( string $type, string $message ): void {
		set_transient(
			self::NOTICE_TRANSIENT_PREFIX . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
	}

	/**
	 * Retrieve and clear pending feedback notice.
	 *
	 * @return array{type: string, message: string}|null
	 */
	private function consume_notice(): ?array {
		$key    = self::NOTICE_TRANSIENT_PREFIX . get_current_user_id();
		$notice = get_transient( $key );

		if ( false !== $notice && is_array( $notice ) && isset( $notice['type'], $notice['message'] ) ) {
			delete_transient( $key );
			return $notice;
		}

		return null;
	}
}
