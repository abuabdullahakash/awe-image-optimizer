<?php
/**
 * Handles the main dashboard and settings page.
 *
 * @package AWE_Image_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AWEIO_Dashboard
 */
class AWEIO_Dashboard {

	/**
	 * Init hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_ajax_aweio_get_unoptimized_ids', array( $this, 'ajax_get_unoptimized_ids' ) );
	}

	/**
	 * Register the main menu below Media.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'AWE Image Optimizer', 'awe-image-optimizer' ),
			__( 'AWE Optimizer', 'awe-image-optimizer' ),
			'manage_options',
			'awe-optimizer',
			array( $this, 'render_dashboard' ),
			'dashicons-images-alt2',
			11 // Right below Media (which is 10)
		);
	}

	/**
	 * Register plugin settings.
	 */
	public function register_settings() {
		register_setting( 'aweio_settings_group', 'aweio_quality', array(
			'type'              => 'integer',
			'sanitize_callback' => 'absint',
			'default'           => 85,
		) );

		register_setting( 'aweio_settings_group', 'aweio_backup_original', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		) );

		register_setting( 'aweio_settings_group', 'aweio_auto_optimize', array(
			'type'              => 'boolean',
			'sanitize_callback' => 'rest_sanitize_boolean',
			'default'           => true,
		) );
	}

	/**
	 * Enqueue assets for the dashboard page.
	 *
	 * @param string $hook The current admin page.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'toplevel_page_awe-optimizer' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'aweio-admin-css',
			AWEIO_PLUGIN_URL . 'assets/css/aweio-admin.css',
			array(),
			AWEIO_VERSION
		);

		wp_enqueue_script(
			'aweio-admin-js',
			AWEIO_PLUGIN_URL . 'assets/js/aweio-admin.js',
			array( 'jquery' ),
			AWEIO_VERSION,
			true
		);

		wp_localize_script(
			'aweio-admin-js',
			'aweioAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'aweio_process_nonce' ),
				'mediaUrl' => admin_url( 'upload.php' ),
				'isDashboard' => true,
			)
		);
	}

	/**
	 * Get image stats from the database.
	 *
	 * @return array
	 */
	private function get_stats() {
		// Fix 3: Cache the dashboard stats query for 1 hour to reduce DB load.
		$stats = get_transient( 'aweio_dashboard_stats' );
		if ( false !== $stats ) {
			return $stats;
		}

		global $wpdb;

		// Use a single, optimized query to get active attachment mime types.
		$results = $wpdb->get_results( "SELECT post_mime_type, COUNT(ID) as count FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' GROUP BY post_mime_type" );

		$total = 0;
		$optimized = 0;
		$unoptimized = 0;

		if ( ! empty( $results ) ) {
			foreach ( $results as $row ) {
				$count = (int) $row->count;
				
				// Only count formats that the plugin actually deals with.
				if ( 'image/webp' === $row->post_mime_type ) {
					$optimized += $count;
					$total += $count;
				} elseif ( in_array( $row->post_mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
					$unoptimized += $count;
					$total += $count;
				}
			}
		}

		$percentage = $total > 0 ? round( ( $optimized / $total ) * 100 ) : 0;

		$stats = array(
			'total'       => $total,
			'optimized'   => $optimized,
			'unoptimized' => $unoptimized,
			'percentage'  => $percentage,
		);

		set_transient( 'aweio_dashboard_stats', $stats, HOUR_IN_SECONDS );

		return $stats;
	}

	/**
	 * Render the dashboard UI.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$stats        = $this->get_stats();
		$webp_ready   = AWEIO_Optimizer::server_supports_webp();
		$quality      = get_option( 'aweio_quality', 85 );
		$backup       = get_option( 'aweio_backup_original', true );
		$auto_opt     = get_option( 'aweio_auto_optimize', true );
		$space_saved  = (int) get_option( 'aweio_total_space_saved', 0 );
		$space_saved_formatted = $space_saved > 0 ? size_format( $space_saved, 2 ) : '0 KB';

		?>
		<div class="wrap aweio-wrap aweio-dashboard">
			<h1><?php esc_html_e( 'AWE Image Optimizer Dashboard', 'awe-image-optimizer' ); ?></h1>

			<?php if ( ! $webp_ready ) : ?>
				<div class="notice notice-error">
					<p><strong><?php esc_html_e( 'WebP Not Supported:', 'awe-image-optimizer' ); ?></strong> <?php esc_html_e( 'Your server PHP GD/Imagick extension does not support encoding WebP images. Contact your host to enable WebP support in GD or Imagick.', 'awe-image-optimizer' ); ?></p>
				</div>
			<?php endif; ?>
			
			<div class="aweio-flex-container">
				<!-- Stats Section -->
				<div class="aweio-card aweio-stats-card">
					<h2><?php esc_html_e( 'Optimization Stats', 'awe-image-optimizer' ); ?></h2>
					<div class="aweio-stats-grid">
						<div class="aweio-stat-box">
							<h3><?php echo esc_html( $stats['total'] ); ?></h3>
							<p><?php esc_html_e( 'Total Images', 'awe-image-optimizer' ); ?></p>
						</div>
						<div class="aweio-stat-box success">
							<h3><?php echo esc_html( $stats['optimized'] ); ?></h3>
							<p><?php esc_html_e( 'Optimized (WebP)', 'awe-image-optimizer' ); ?></p>
						</div>
						<div class="aweio-stat-box warning">
							<h3><span id="aweio-unoptimized-count"><?php echo esc_html( $stats['unoptimized'] ); ?></span></h3>
							<p><?php esc_html_e( 'Needs Optimization', 'awe-image-optimizer' ); ?></p>
						</div>
						<div class="aweio-stat-box highlight">
							<h3><?php echo esc_html( $space_saved_formatted ); ?></h3>
							<p><?php esc_html_e( 'Total Space Saved', 'awe-image-optimizer' ); ?></p>
						</div>
					</div>

					<div class="aweio-overall-progress">
						<p><?php printf( esc_html__( '%d%% of your media library is optimized.', 'awe-image-optimizer' ), (int) $stats['percentage'] ); ?></p>
						<div class="aweio-progress-container">
							<div class="aweio-progress-fill" style="width: <?php echo esc_attr( $stats['percentage'] ); ?>%;"></div>
						</div>
					</div>

					<?php if ( $stats['unoptimized'] > 0 ) : ?>
						<button class="button button-primary button-hero aweio-bulk-btn" id="aweio-start-bulk-btn" <?php disabled( ! $webp_ready ); ?>>
							<?php esc_html_e( 'Optimize All Remaining Images', 'awe-image-optimizer' ); ?>
						</button>
					<?php else : ?>
						<button class="button button-primary button-hero aweio-bulk-btn" disabled>
							<?php esc_html_e( 'All Images Optimized!', 'awe-image-optimizer' ); ?>
						</button>
					<?php endif; ?>

					<!-- Dashboard Processing UI (Hidden initially) -->
					<div id="aweio-dashboard-processing" style="display:none; margin-top: 20px;">
						<div class="aweio-progress-container">
							<div class="aweio-progress-bar" id="aweio-progress-bar">
								<div class="aweio-progress-fill" id="aweio-progress-fill-active"></div>
								<div class="aweio-progress-text" id="aweio-progress-text">0%</div>
							</div>
						</div>
						<div class="aweio-status">
							<span id="aweio-status-text"></span>
						</div>
						<div class="aweio-log" id="aweio-log">
							<ul id="aweio-log-list"></ul>
						</div>
					</div>
				</div>

				<!-- Settings Section -->
				<div class="aweio-card aweio-settings-card">
					<h2><?php esc_html_e( 'Settings', 'awe-image-optimizer' ); ?></h2>
					<form method="post" action="options.php">
						<?php
						settings_fields( 'aweio_settings_group' );
						do_settings_sections( 'aweio_settings_group' );
						?>
						<table class="form-table">
							<tr>
								<th scope="row"><label for="aweio_quality"><?php esc_html_e( 'WebP Quality (1-100)', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<input type="number" name="aweio_quality" id="aweio_quality" value="<?php echo esc_attr( $quality ); ?>" min="1" max="100" class="small-text" />
									<p class="description"><?php esc_html_e( '85 is recommended for visually lossless compression.', 'awe-image-optimizer' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="aweio_auto_optimize"><?php esc_html_e( 'Auto-Optimize on Upload', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<label>
										<input type="checkbox" name="aweio_auto_optimize" id="aweio_auto_optimize" value="1" <?php checked( 1, $auto_opt, true ); ?> />
										<?php esc_html_e( 'Automatically convert new images to WebP when uploaded.', 'awe-image-optimizer' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="aweio_backup_original"><?php esc_html_e( 'Backup Original Images', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<label>
										<input type="checkbox" name="aweio_backup_original" id="aweio_backup_original" value="1" <?php checked( 1, $backup, true ); ?> />
										<?php esc_html_e( 'Keep the original JPG/PNG files on the server (Enables Restore feature).', 'awe-image-optimizer' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Warning: Enabling this will use up significantly more server disk space.', 'awe-image-optimizer' ); ?></p>
								</td>
							</tr>
						</table>
						<?php submit_button(); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX endpoint to fetch unoptimized IDs for bulk processing.
	 */
	public function ajax_get_unoptimized_ids() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aweio_process_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'awe-image-optimizer' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'awe-image-optimizer' ) ) );
		}

		global $wpdb;
		$unoptimized_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ('image/jpeg', 'image/png')" );

		wp_send_json_success( array( 'ids' => $unoptimized_ids ) );
	}
}
