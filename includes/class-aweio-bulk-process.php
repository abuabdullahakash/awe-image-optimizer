<?php
/**
 * Handles the Bulk Actions, Media Library savings column, and AJAX processing screen.
 *
 * @package AWE_Image_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AWEIO_Bulk_Process
 */
class AWEIO_Bulk_Process {

	/**
	 * Init hooks.
	 */
	public function init() {
		// Media Library bulk action & inline row actions.
		add_filter( 'bulk_actions-upload', array( $this, 'register_bulk_action' ) );
		add_filter( 'media_row_actions', array( $this, 'register_row_action' ), 10, 2 );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_action' ), 10, 3 );

		// Media Library savings column.
		add_filter( 'manage_media_columns', array( $this, 'add_media_column' ) );
		add_action( 'manage_media_custom_column', array( $this, 'render_media_column' ), 10, 2 );

		// Hidden bulk processing admin page.
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );

		// Enqueue scripts and styles for upload.php and bulk processing page.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		// AJAX endpoints.
		add_action( 'wp_ajax_aweio_process_image', array( $this, 'ajax_process_image' ) );
		add_action( 'wp_ajax_aweio_restore_image', array( $this, 'ajax_restore_image' ) );
		add_action( 'wp_ajax_aweio_auto_heal_caches', array( $this, 'ajax_auto_heal_caches' ) );
	}

	/**
	 * Register the Media Library bulk action.
	 *
	 * @param array $bulk_actions Existing bulk actions.
	 * @return array
	 */
	public function register_bulk_action( $bulk_actions ) {
		$bulk_actions['aweio_optimize'] = __( 'Optimize Images (AWE)', 'awe-image-optimizer' );
		return $bulk_actions;
	}

	/**
	 * Add the AWE Optimization column to the Media Library list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_media_column( $columns ) {
		$columns['aweio_status'] = __( 'AWE Optimization', 'awe-image-optimizer' );
		return $columns;
	}

	/**
	 * Render the AWE Optimization column cell in the Media Library list table.
	 *
	 * @param string $column_name Current column name.
	 * @param int    $post_id     Attachment ID.
	 */
	public function render_media_column( $column_name, $post_id ) {
		if ( 'aweio_status' !== $column_name ) {
			return;
		}

		if ( ! wp_attachment_is_image( $post_id ) ) {
			echo '<span class="aweio-muted">' . esc_html__( 'N/A', 'awe-image-optimizer' ) . '</span>';
			return;
		}

		$mime_type = get_post_mime_type( $post_id );

		if ( in_array( $mime_type, array( 'image/webp', 'image/avif' ), true ) ) {
			$format_label  = ( 'image/avif' === $mime_type ) ? 'AVIF' : 'WEBP';
			$badge_class   = ( 'image/avif' === $mime_type ) ? 'aweio-badge-avif' : 'aweio-badge-webp';
			$original_size = (int) get_post_meta( $post_id, '_aweio_original_size', true );
			$saved_bytes   = (int) get_post_meta( $post_id, '_aweio_saved_bytes', true );

			echo '<span class="aweio-badge ' . esc_attr( $badge_class ) . '">' . esc_html( $format_label ) . '</span>';

			if ( $original_size > 0 && $saved_bytes > 0 ) {
				$percent = (int) round( ( $saved_bytes / $original_size ) * 100 );
				echo '<div class="aweio-col-meta">';
				printf(
					/* translators: 1: percentage saved, 2: human-readable bytes saved. */
					esc_html__( '-%1$d%% (%2$s saved)', 'awe-image-optimizer' ),
					(int) $percent,
					esc_html( size_format( $saved_bytes, 1 ) )
				);
				echo '</div>';
			} else {
				$file = get_attached_file( $post_id );
				if ( $file && file_exists( $file ) ) {
					echo '<div class="aweio-col-meta">' . esc_html( size_format( filesize( $file ), 1 ) ) . '</div>';
				}
			}
			return;
		}

		if ( in_array( $mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
			echo '<span class="aweio-badge aweio-badge-pending">' . esc_html__( 'Not optimized', 'awe-image-optimizer' ) . '</span>';
			$file = get_attached_file( $post_id );
			if ( $file && file_exists( $file ) ) {
				echo '<div class="aweio-col-meta">' . esc_html( size_format( filesize( $file ), 1 ) ) . '</div>';
			}
			return;
		}

		echo '<span class="aweio-muted">' . esc_html__( 'Skipped', 'awe-image-optimizer' ) . '</span>';
	}

	/**
	 * Register the inline row action in the Media Library list view.
	 *
	 * @param array   $actions An array of row action links.
	 * @param WP_Post $post    The post object.
	 * @return array
	 */
	public function register_row_action( $actions, $post ) {
		if ( current_user_can( 'edit_post', $post->ID ) && wp_attachment_is_image( $post->ID ) ) {
			$mime_type = get_post_mime_type( $post->ID );
			if ( in_array( $mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
				$target_format = strtoupper( AWEIO_Optimizer::get_target_format() );
				$label         = sprintf(
					/* translators: %s: image format name such as WEBP or AVIF. */
					__( 'Optimize to %s', 'awe-image-optimizer' ),
					$target_format
				);
				$actions['aweio_optimize'] = '<a href="#" class="aweio-inline-optimize" data-id="' . esc_attr( $post->ID ) . '">' . esc_html( $label ) . '</a>';
			} elseif ( in_array( $mime_type, array( 'image/webp', 'image/avif' ), true ) ) {
				if ( '' !== AWEIO_Optimizer::find_original_backup( $post->ID ) ) {
					$actions['aweio_restore'] = '<a href="#" class="aweio-inline-restore" data-id="' . esc_attr( $post->ID ) . '">' . esc_html__( 'Restore Original', 'awe-image-optimizer' ) . '</a>';
				}
			}
		}
		return $actions;
	}

	/**
	 * Handle the Media Library bulk action redirect.
	 *
	 * @param string $redirect_to The redirect URL.
	 * @param string $doaction    The action being taken.
	 * @param array  $post_ids    The items being acted upon.
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $doaction, $post_ids ) {
		if ( 'aweio_optimize' !== $doaction || empty( $post_ids ) ) {
			return $redirect_to;
		}

		$batch_id = 'aweio_batch_' . wp_generate_password( 12, false );
		set_transient( $batch_id, array_values( array_map( 'absint', $post_ids ) ), HOUR_IN_SECONDS );

		$url = add_query_arg(
			array(
				'page'     => 'aweio-bulk-process',
				'batch_id' => $batch_id,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Register the hidden admin page for the bulk processing UI.
	 */
	public function register_admin_page() {
		add_submenu_page(
			'',
			__( 'AWE Image Optimizer Processing', 'awe-image-optimizer' ),
			__( 'AWE Image Optimizer', 'awe-image-optimizer' ),
			'upload_files',
			'aweio-bulk-process',
			array( $this, 'render_processing_page' )
		);
	}

	/**
	 * Enqueue assets for the processing page and Media Library list view.
	 *
	 * @param string $hook The current admin page.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'admin_page_aweio-bulk-process' !== $hook && 'upload.php' !== $hook ) {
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
			)
		);
	}

	/**
	 * Render the bulk processing UI without raw inline script tags.
	 */
	public function render_processing_page() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'awe-image-optimizer' ) );
		}

		$batch_id = isset( $_GET['batch_id'] ) ? sanitize_text_field( wp_unslash( $_GET['batch_id'] ) ) : '';
		if ( ! preg_match( '/^aweio_batch_[A-Za-z0-9]{12}$/', $batch_id ) ) {
			wp_die( esc_html__( 'Invalid batch ID.', 'awe-image-optimizer' ) );
		}

		$raw_ids = get_transient( $batch_id );
		if ( empty( $raw_ids ) || ! is_array( $raw_ids ) ) {
			wp_die( esc_html__( 'Batch expired or empty. Please go back to the Media Library and try again.', 'awe-image-optimizer' ) );
		}

		$post_ids = array_values(
			array_filter(
				array_map( 'absint', $raw_ids ),
				static function ( $id ) {
					return $id > 0 && current_user_can( 'edit_post', $id );
				}
			)
		);
		if ( empty( $post_ids ) ) {
			wp_die( esc_html__( 'No authorized images found in this batch.', 'awe-image-optimizer' ) );
		}

		$total_images = count( $post_ids );
		?>
		<div class="wrap aweio-wrap aweio-bulk-wrap" id="aweio-bulk-app" data-ids="<?php echo esc_attr( wp_json_encode( $post_ids ) ); ?>">
			<div class="aweio-card">
				<div class="aweio-bulk-header">
					<div>
						<h1><?php esc_html_e( 'AWE Image Optimizer - Bulk Processing', 'awe-image-optimizer' ); ?></h1>
						<p class="aweio-subtitle"><?php esc_html_e( 'Images are processed sequentially to keep shared hosting stable. Use Pause/Resume anytime.', 'awe-image-optimizer' ); ?></p>
					</div>
					<span class="aweio-pill aweio-pill-version">v<?php echo esc_html( AWEIO_VERSION ); ?></span>
				</div>

				<div class="aweio-progress-container">
					<div class="aweio-progress-bar" id="aweio-progress-bar">
						<div class="aweio-progress-fill" id="aweio-progress-fill"></div>
						<div class="aweio-progress-text" id="aweio-progress-text">0%</div>
					</div>
				</div>

				<div class="aweio-status-row">
					<div class="aweio-status">
						<span id="aweio-status-text">
							<?php
							printf(
								/* translators: %d: total number of images queued for optimization. */
								esc_html__( 'Preparing to process %d images...', 'awe-image-optimizer' ),
								(int) $total_images
							);
							?>
						</span>
					</div>
					<div class="aweio-bulk-controls">
						<button type="button" class="button" id="aweio-pause-btn"><?php esc_html_e( 'Pause', 'awe-image-optimizer' ); ?></button>
						<button type="button" class="button button-secondary" id="aweio-retry-btn" style="display: none;"><?php esc_html_e( 'Retry Failed', 'awe-image-optimizer' ); ?></button>
					</div>
				</div>

				<div class="aweio-log" id="aweio-log">
					<ul class="aweio-log-list" id="aweio-log-list"></ul>
				</div>

				<a href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>" class="button button-primary aweio-return-btn" id="aweio-return-btn" style="display: none;">
					<?php esc_html_e( 'Return to Media Library', 'awe-image-optimizer' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * AJAX endpoint to process a single image.
	 */
	public function ajax_process_image() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aweio_process_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'awe-image-optimizer' ) ) );
		}

		$attachment_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $attachment_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid attachment ID.', 'awe-image-optimizer' ) ) );
		}

		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'awe-image-optimizer' ) ) );
		}

		$optimizer = new AWEIO_Optimizer();
		$result    = $optimizer->process_attachment( $attachment_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success(
			array(
				'status'      => isset( $result['status'] ) ? $result['status'] : 'optimized',
				'message'     => isset( $result['message'] ) ? $result['message'] : '',
				'saved_bytes' => isset( $result['saved_bytes'] ) ? (int) $result['saved_bytes'] : 0,
				'format'      => isset( $result['format'] ) ? $result['format'] : 'webp',
			)
		);
	}

	/**
	 * AJAX endpoint to restore an optimized attachment back to its original JPG/PNG.
	 */
	public function ajax_restore_image() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aweio_process_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'awe-image-optimizer' ) ) );
		}

		$attachment_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $attachment_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid ID.', 'awe-image-optimizer' ) ) );
		}

		if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'awe-image-optimizer' ) ) );
		}

		$result = AWEIO_Optimizer::restore_attachment( $attachment_id );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'message' => $result['message'] ) );
	}

	/**
	 * AJAX endpoint to clear page builder and caching plugin caches after bulk runs.
	 */
	public function ajax_auto_heal_caches() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aweio_process_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'awe-image-optimizer' ) ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'awe-image-optimizer' ) ) );
		}

		$healed = array();

		if ( class_exists( '\Elementor\Plugin' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			delete_post_meta_by_key( '_elementor_css' );
			$healed[] = 'Elementor';
		}

		if ( function_exists( 'et_core_clear_dynamic_css' ) ) {
			et_core_clear_dynamic_css();
			$healed[] = 'Divi';
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$healed[] = 'WP Rocket';
		}

		if ( class_exists( 'Litespeed_Cache_API' ) && method_exists( 'Litespeed_Cache_API', 'purge_all' ) ) {
			\Litespeed_Cache_API::purge_all();
			$healed[] = 'LiteSpeed';
		} elseif ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
			$healed[] = 'LiteSpeed';
		}

		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$healed[] = 'W3 Total Cache';
		}

		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
			$healed[] = 'Autoptimize';
		}

		wp_send_json_success(
			array(
				'message' => __( 'Caches healed successfully.', 'awe-image-optimizer' ),
				'healed'  => $healed,
			)
		);
	}
}
