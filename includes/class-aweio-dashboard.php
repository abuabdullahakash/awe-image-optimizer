<?php
/**
 * Handles the main full-width dashboard, diagnostics, backup manager, and settings page.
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
		add_action( 'wp_ajax_aweio_clear_backups', array( $this, 'ajax_clear_backups' ) );
	}

	/**
	 * Register the main menu right below Media.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'AWE Image Optimizer', 'awe-image-optimizer' ),
			__( 'AWE Optimizer', 'awe-image-optimizer' ),
			'manage_options',
			'awe-optimizer',
			array( $this, 'render_dashboard' ),
			'dashicons-images-alt2',
			11
		);
	}

	/**
	 * Sanitize compression quality between 1 and 100.
	 *
	 * @param mixed $value Raw input.
	 * @return int
	 */
	public function sanitize_quality( $value ) {
		$quality = absint( $value );
		if ( $quality < 1 ) {
			return 85;
		}
		if ( $quality > 100 ) {
			return 100;
		}
		return $quality;
	}

	/**
	 * Sanitize target format ('webp' or 'avif' when supported by the server).
	 *
	 * @param mixed $value Raw input.
	 * @return string
	 */
	public function sanitize_format( $value ) {
		$format = strtolower( sanitize_text_field( (string) $value ) );
		if ( 'avif' === $format && AWEIO_Optimizer::server_supports_avif() ) {
			return 'avif';
		}
		return 'webp';
	}

	/**
	 * Sanitize optional max-width resize cap (0 disables resize; otherwise 600 to 6000 px).
	 *
	 * @param mixed $value Raw input.
	 * @return int
	 */
	public function sanitize_max_width( $value ) {
		$width = absint( $value );
		if ( 0 === $width ) {
			return 0;
		}
		if ( $width < 600 ) {
			return 600;
		}
		if ( $width > 6000 ) {
			return 6000;
		}
		return $width;
	}

	/**
	 * Register plugin settings with strict sanitization callbacks.
	 */
	public function register_settings() {
		register_setting(
			'aweio_settings_group',
			'aweio_quality',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_quality' ),
				'default'           => 85,
			)
		);

		register_setting(
			'aweio_settings_group',
			'aweio_format',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_format' ),
				'default'           => 'webp',
			)
		);

		register_setting(
			'aweio_settings_group',
			'aweio_max_width',
			array(
				'type'              => 'integer',
				'sanitize_callback' => array( $this, 'sanitize_max_width' ),
				'default'           => 0,
			)
		);

		register_setting(
			'aweio_settings_group',
			'aweio_backup_original',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => true,
			)
		);

		register_setting(
			'aweio_settings_group',
			'aweio_auto_optimize',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => true,
			)
		);

		register_setting(
			'aweio_settings_group',
			'aweio_delete_data_on_uninstall',
			array(
				'type'              => 'boolean',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'default'           => false,
			)
		);
	}

	/**
	 * Enqueue assets for the dashboard page only.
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
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'aweio_process_nonce' ),
				'mediaUrl'    => admin_url( 'upload.php' ),
				'isDashboard' => true,
			)
		);
	}

	/**
	 * Get cached image stats from the database using prepared statements.
	 *
	 * @return array{total:int, optimized:int, webp:int, avif:int, unoptimized:int, percentage:int}
	 */
	private function get_stats() {
		$stats = get_transient( 'aweio_dashboard_stats' );
		if ( false !== $stats && is_array( $stats ) ) {
			return $stats;
		}

		global $wpdb;

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_mime_type, COUNT(ID) as count FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s GROUP BY post_mime_type",
				'attachment',
				'inherit'
			)
		);

		$total       = 0;
		$webp_count  = 0;
		$avif_count  = 0;
		$unoptimized = 0;

		if ( ! empty( $results ) ) {
			foreach ( $results as $row ) {
				$count = (int) $row->count;

				if ( 'image/webp' === $row->post_mime_type ) {
					$webp_count += $count;
					$total      += $count;
				} elseif ( 'image/avif' === $row->post_mime_type ) {
					$avif_count += $count;
					$total      += $count;
				} elseif ( in_array( $row->post_mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
					$unoptimized += $count;
					$total       += $count;
				}
			}
		}

		$optimized  = $webp_count + $avif_count;
		$percentage = $total > 0 ? (int) round( ( $optimized / $total ) * 100 ) : 0;

		$stats = array(
			'total'       => $total,
			'optimized'   => $optimized,
			'webp'        => $webp_count,
			'avif'        => $avif_count,
			'unoptimized' => $unoptimized,
			'percentage'  => $percentage,
		);

		set_transient( 'aweio_dashboard_stats', $stats, HOUR_IN_SECONDS );

		return $stats;
	}

	/**
	 * Render the full-width AWE Image Optimizer dashboard.
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$stats                 = $this->get_stats();
		$webp_ready            = AWEIO_Optimizer::server_supports_webp();
		$avif_ready            = AWEIO_Optimizer::server_supports_avif();
		$engine_name           = AWEIO_Optimizer::get_editor_engine_name();
		$memory_limit          = (string) ini_get( 'memory_limit' );
		$target_format         = AWEIO_Optimizer::get_target_format();
		$can_optimize          = AWEIO_Optimizer::server_supports_format( $target_format );
		$quality               = (int) get_option( 'aweio_quality', 85 );
		$max_width             = (int) get_option( 'aweio_max_width', 0 );
		$backup                = (bool) get_option( 'aweio_backup_original', true );
		$auto_opt              = (bool) get_option( 'aweio_auto_optimize', true );
		$delete_on_uninstall   = (bool) get_option( 'aweio_delete_data_on_uninstall', false );
		$space_saved           = (int) get_option( 'aweio_total_space_saved', 0 );
		$space_saved_formatted = $space_saved > 0 ? size_format( $space_saved, 2 ) : '0 KB';
		$backup_stats          = AWEIO_Optimizer::get_backup_storage_stats();
		$backup_size_formatted = $backup_stats['bytes'] > 0 ? size_format( $backup_stats['bytes'], 2 ) : '0 KB';
		?>
		<div class="wrap aweio-wrap aweio-dashboard">
			<div class="aweio-header-bar">
				<div class="aweio-header-title">
					<div class="aweio-title-row">
						<h1><?php esc_html_e( 'AWE Image Optimizer', 'awe-image-optimizer' ); ?></h1>
						<span class="aweio-pill aweio-pill-version">v<?php echo esc_html( AWEIO_VERSION ); ?></span>
						<span class="aweio-pill aweio-pill-zero"><?php esc_html_e( '0 KB Frontend CSS/JS', 'awe-image-optimizer' ); ?></span>
					</div>
					<p class="aweio-subtitle"><?php esc_html_e( 'Zero-SaaS local WebP/AVIF conversion with memory guard, max-width resize, URL sync, and WP-CLI.', 'awe-image-optimizer' ); ?></p>
				</div>

				<div class="aweio-diag-pills">
					<span class="aweio-diag-pill <?php echo 'Unavailable' !== $engine_name ? 'is-ok' : 'is-err'; ?>">
						<?php
						printf(
							/* translators: %s: active PHP image editor engine name. */
							esc_html__( 'Engine: %s', 'awe-image-optimizer' ),
							esc_html( $engine_name )
						);
						?>
					</span>
					<span class="aweio-diag-pill <?php echo $webp_ready ? 'is-ok' : 'is-err'; ?>">
						<?php echo $webp_ready ? esc_html__( 'WebP: Ready', 'awe-image-optimizer' ) : esc_html__( 'WebP: Missing', 'awe-image-optimizer' ); ?>
					</span>
					<span class="aweio-diag-pill <?php echo $avif_ready ? 'is-ok' : 'is-neutral'; ?>">
						<?php echo $avif_ready ? esc_html__( 'AVIF: Ready', 'awe-image-optimizer' ) : esc_html__( 'AVIF: Unavailable', 'awe-image-optimizer' ); ?>
					</span>
					<span class="aweio-diag-pill is-neutral">
						<?php
						printf(
							/* translators: %s: PHP memory limit string. */
							esc_html__( 'Memory: %s', 'awe-image-optimizer' ),
							esc_html( '' !== $memory_limit ? $memory_limit : 'N/A' )
						);
						?>
					</span>
				</div>
			</div>

			<?php if ( ! $webp_ready && ! $avif_ready ) : ?>
				<div class="notice notice-error inline aweio-notice">
					<p><strong><?php esc_html_e( 'Image Encoder Not Supported:', 'awe-image-optimizer' ); ?></strong> <?php esc_html_e( 'Your server PHP GD/Imagick extension does not support encoding WebP or AVIF images. Contact your host to enable WebP or AVIF support.', 'awe-image-optimizer' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="aweio-main-grid">
				<div class="aweio-col-left">
					<!-- Stats & Bulk Runner Card -->
					<div class="aweio-card aweio-stats-card">
						<div class="aweio-card-head">
							<h2><?php esc_html_e( 'Optimization Overview', 'awe-image-optimizer' ); ?></h2>
							<span class="aweio-target-chip">
								<?php
								printf(
									/* translators: %s: currently active target format (WEBP or AVIF). */
									esc_html__( 'Target: %s', 'awe-image-optimizer' ),
									esc_html( strtoupper( $target_format ) )
								);
								?>
							</span>
						</div>

						<div class="aweio-stats-grid">
							<div class="aweio-stat-box">
								<h3><?php echo esc_html( $stats['total'] ); ?></h3>
								<p><?php esc_html_e( 'Total Images', 'awe-image-optimizer' ); ?></p>
							</div>
							<div class="aweio-stat-box success">
								<h3><?php echo esc_html( $stats['optimized'] ); ?></h3>
								<p>
									<?php
									printf(
										/* translators: 1: WebP count, 2: AVIF count. */
										esc_html__( 'Optimized (%1$d WebP / %2$d AVIF)', 'awe-image-optimizer' ),
										(int) $stats['webp'],
										(int) $stats['avif']
									);
									?>
								</p>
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
							<div class="aweio-progress-label">
								<span>
									<?php
									printf(
										/* translators: %d: percentage of media library images already optimized. */
										esc_html__( '%d%% of your media library is optimized.', 'awe-image-optimizer' ),
										(int) $stats['percentage']
									);
									?>
								</span>
							</div>
							<div class="aweio-progress-container">
								<div class="aweio-progress-fill" style="width: <?php echo esc_attr( $stats['percentage'] ); ?>%;"></div>
							</div>
						</div>

						<?php if ( $stats['unoptimized'] > 0 ) : ?>
							<button type="button" class="button button-primary button-hero aweio-bulk-btn" id="aweio-start-bulk-btn" <?php disabled( ! $can_optimize ); ?>>
								<?php esc_html_e( 'Optimize All Remaining Images', 'awe-image-optimizer' ); ?>
							</button>
						<?php else : ?>
							<button type="button" class="button button-primary button-hero aweio-bulk-btn" disabled>
								<?php esc_html_e( 'All Images Optimized!', 'awe-image-optimizer' ); ?>
							</button>
						<?php endif; ?>

						<div id="aweio-dashboard-processing" class="aweio-processing-panel" style="display:none;">
							<div class="aweio-progress-container">
								<div class="aweio-progress-bar" id="aweio-progress-bar">
									<div class="aweio-progress-fill" id="aweio-progress-fill-active"></div>
									<div class="aweio-progress-text" id="aweio-progress-text">0%</div>
								</div>
							</div>
							<div class="aweio-status-row">
								<div class="aweio-status">
									<span id="aweio-status-text"></span>
								</div>
								<div class="aweio-bulk-controls">
									<button type="button" class="button" id="aweio-pause-btn"><?php esc_html_e( 'Pause', 'awe-image-optimizer' ); ?></button>
									<button type="button" class="button button-secondary" id="aweio-retry-btn" style="display: none;"><?php esc_html_e( 'Retry Failed', 'awe-image-optimizer' ); ?></button>
								</div>
							</div>
							<div class="aweio-log" id="aweio-log">
								<ul class="aweio-log-list" id="aweio-log-list"></ul>
							</div>
						</div>
					</div>

					<!-- Backup Disk Manager Card -->
					<div class="aweio-card aweio-backup-card">
						<div class="aweio-card-head">
							<h2><?php esc_html_e( 'Backup Disk Manager', 'awe-image-optimizer' ); ?></h2>
							<span class="aweio-backup-size-pill" id="aweio-backup-size"><?php echo esc_html( $backup_size_formatted ); ?></span>
						</div>
						<p class="description">
							<?php esc_html_e( 'Original JPG/PNG backups enable 1-click Restore from the Media Library or WP-CLI. Clear backups once you have verified your site to reclaim server disk space.', 'awe-image-optimizer' ); ?>
						</p>
						<div class="aweio-backup-footer">
							<span class="aweio-backup-meta" id="aweio-backup-meta">
								<?php
								printf(
									/* translators: 1: number of backed-up attachments, 2: total backup files on disk. */
									esc_html__( '%1$d images backed up (%2$d files on disk).', 'awe-image-optimizer' ),
									(int) $backup_stats['attachments'],
									(int) $backup_stats['files']
								);
								?>
							</span>
							<button type="button" class="button aweio-btn-danger" id="aweio-clear-backups-btn" <?php disabled( 0 === (int) $backup_stats['files'] ); ?>>
								<?php esc_html_e( 'Clear All Backups', 'awe-image-optimizer' ); ?>
							</button>
						</div>
						<p class="aweio-cli-hint">
							<?php esc_html_e( 'WP-CLI commands for large libraries:', 'awe-image-optimizer' ); ?>
							<code>wp aweio stats</code>,
							<code>wp aweio optimize --limit=500</code>,
							<code>wp aweio clear-backups --yes</code>
						</p>
					</div>
				</div>

				<!-- Settings Card -->
				<div class="aweio-card aweio-settings-card">
					<div class="aweio-card-head">
						<h2><?php esc_html_e( 'Settings', 'awe-image-optimizer' ); ?></h2>
					</div>
					<form method="post" action="options.php">
						<?php
						settings_fields( 'aweio_settings_group' );
						do_settings_sections( 'aweio_settings_group' );
						?>
						<table class="form-table aweio-settings-table">
							<tr>
								<th scope="row"><label for="aweio_format"><?php esc_html_e( 'Output Format', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<select name="aweio_format" id="aweio_format" class="aweio-input-full">
										<option value="webp" <?php selected( 'webp', $target_format ); ?>><?php esc_html_e( 'WebP (Recommended, widest compatibility)', 'awe-image-optimizer' ); ?></option>
										<option value="avif" <?php selected( 'avif', $target_format ); ?> <?php disabled( ! $avif_ready ); ?>>
											<?php echo $avif_ready ? esc_html__( 'AVIF (Smaller files, modern browsers)', 'awe-image-optimizer' ) : esc_html__( 'AVIF (Not supported by server PHP)', 'awe-image-optimizer' ); ?>
										</option>
									</select>
									<p class="description"><?php esc_html_e( 'Automatically falls back to WebP if your host does not support AVIF encoding.', 'awe-image-optimizer' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="aweio_quality"><?php esc_html_e( 'Compression Quality (1-100)', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<input type="number" name="aweio_quality" id="aweio_quality" value="<?php echo esc_attr( $quality ); ?>" min="1" max="100" class="small-text" />
									<p class="description"><?php esc_html_e( '85 is recommended for visually lossless compression.', 'awe-image-optimizer' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="aweio_max_width"><?php esc_html_e( 'Max Image Width (px)', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<input type="number" name="aweio_max_width" id="aweio_max_width" value="<?php echo esc_attr( $max_width ); ?>" min="0" max="6000" step="10" class="small-text" />
									<p class="description"><?php esc_html_e( 'Set 0 to disable resizing, or e.g. 2560 to cap oversized uploads without upscaling.', 'awe-image-optimizer' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="aweio_auto_optimize"><?php esc_html_e( 'Auto-Optimize on Upload', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<label class="aweio-checkbox-label">
										<input type="checkbox" name="aweio_auto_optimize" id="aweio_auto_optimize" value="1" <?php checked( true, $auto_opt ); ?> />
										<?php esc_html_e( 'Automatically optimize new JPG/PNG uploads.', 'awe-image-optimizer' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="aweio_backup_original"><?php esc_html_e( 'Backup Original Images', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<label class="aweio-checkbox-label">
										<input type="checkbox" name="aweio_backup_original" id="aweio_backup_original" value="1" <?php checked( true, $backup ); ?> />
										<?php esc_html_e( 'Keep original JPG/PNG files to enable 1-click Restore.', 'awe-image-optimizer' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Use the Backup Disk Manager anytime to delete old backups and free space.', 'awe-image-optimizer' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="aweio_delete_data_on_uninstall"><?php esc_html_e( 'Uninstall Data Cleanup', 'awe-image-optimizer' ); ?></label></th>
								<td>
									<label class="aweio-checkbox-label">
										<input type="checkbox" name="aweio_delete_data_on_uninstall" id="aweio_delete_data_on_uninstall" value="1" <?php checked( true, $delete_on_uninstall ); ?> />
										<?php esc_html_e( 'Delete plugin settings and restore metadata when deleting this plugin.', 'awe-image-optimizer' ); ?>
									</label>
									<p class="description"><?php esc_html_e( 'Leave unchecked to keep restore pointers safe across reinstalls.', 'awe-image-optimizer' ); ?></p>
								</td>
							</tr>
						</table>
						<?php submit_button( __( 'Save Optimizer Settings', 'awe-image-optimizer' ) ); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX endpoint to fetch unoptimized attachment IDs via a prepared statement.
	 */
	public function ajax_get_unoptimized_ids() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aweio_process_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'awe-image-optimizer' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'awe-image-optimizer' ) ) );
		}

		global $wpdb;
		$unoptimized_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s AND post_mime_type IN (%s, %s)",
				'attachment',
				'inherit',
				'image/jpeg',
				'image/png'
			)
		);

		wp_send_json_success( array( 'ids' => array_values( array_map( 'absint', (array) $unoptimized_ids ) ) ) );
	}

	/**
	 * AJAX endpoint to clear all verified backup files on disk.
	 */
	public function ajax_clear_backups() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aweio_process_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'awe-image-optimizer' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'awe-image-optimizer' ) ) );
		}

		$result = AWEIO_Optimizer::clear_all_backups();
		$freed  = $result['bytes'] > 0 ? size_format( $result['bytes'], 2 ) : '0 KB';

		wp_send_json_success(
			array(
				'attachments' => (int) $result['attachments'],
				'files'       => (int) $result['files'],
				'bytes'       => (int) $result['bytes'],
				'freed'       => $freed,
				'message'     => sprintf(
					/* translators: 1: number of deleted backup files, 2: human-readable freed disk space. */
					__( 'Cleared %1$d backup files (%2$s freed).', 'awe-image-optimizer' ),
					(int) $result['files'],
					$freed
				),
			)
		);
	}
}
