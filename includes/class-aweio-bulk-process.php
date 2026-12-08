<?php
/**
 * Handles the Bulk Actions and AJAX processing screen.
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
		// Add bulk action to media library list view.
		add_filter( 'bulk_actions-upload', array( $this, 'register_bulk_action' ) );

		// Add inline row action to media library list view.
		add_filter( 'media_row_actions', array( $this, 'register_row_action' ), 10, 2 );

		// Handle the bulk action execution.
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_action' ), 10, 3 );

		// Register custom admin page for processing.
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );

		// Enqueue scripts and styles for the processing page.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		// AJAX endpoints.
		add_action( 'wp_ajax_aweio_process_image', array( $this, 'ajax_process_image' ) );
		add_action( 'wp_ajax_aweio_restore_image', array( $this, 'ajax_restore_image' ) );
		add_action( 'wp_ajax_aweio_auto_heal_caches', array( $this, 'ajax_auto_heal_caches' ) );
	}

	/**
	 * Register the bulk action.
	 *
	 * @param array $bulk_actions Existing bulk actions.
	 * @return array
	 */
	public function register_bulk_action( $bulk_actions ) {
		$bulk_actions['aweio_optimize'] = __( 'Optimize to WebP (AWE)', 'awe-image-optimizer' );
		return $bulk_actions;
	}

	/**
	 * Register the inline row action.
	 *
	 * @param array   $actions An array of row action links.
	 * @param WP_Post $post    The post object.
	 * @return array
	 */
	public function register_row_action( $actions, $post ) {
		if ( current_user_can( 'edit_post', $post->ID ) && wp_attachment_is_image( $post->ID ) ) {
			$mime_type = get_post_mime_type( $post->ID );
			if ( in_array( $mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
				$actions['aweio_optimize'] = '<a href="#" class="aweio-inline-optimize" data-id="' . esc_attr( $post->ID ) . '">' . esc_html__( 'Optimize to WebP', 'awe-image-optimizer' ) . '</a>';
			} elseif ( 'image/webp' === $mime_type ) {
				// Only show restore option if we actually have a backup file available.
				$restorable = false;
				$relative_original = get_post_meta( $post->ID, '_aweio_original_file', true );
				
				if ( $relative_original ) {
					$upload_dir = wp_upload_dir();
					$check_path = trailingslashit( $upload_dir['basedir'] ) . ltrim( $relative_original, '/\\' );
					if ( file_exists( $check_path ) ) {
						$restorable = true;
					}
				}

				if ( ! $restorable ) {
					// Backward compatibility check for older images optimized with backup ON before metadata was introduced.
					$current_file = get_attached_file( $post->ID );
					if ( $current_file ) {
						$info = pathinfo( $current_file );
						$base = $info['dirname'] . '/' . $info['filename'];
						$extensions = array( '.jpg', '.jpeg', '.png', '.JPG', '.JPEG', '.PNG' );
						foreach ( $extensions as $ext ) {
							if ( file_exists( $base . $ext ) ) {
								$restorable = true;
								break;
							}
						}
					}
				}

				if ( $restorable ) {
					$actions['aweio_restore'] = '<a href="#" class="aweio-inline-restore" data-id="' . esc_attr( $post->ID ) . '" style="color: #d63638;">' . esc_html__( 'Restore Original', 'awe-image-optimizer' ) . '</a>';
				}
			}
		}
		return $actions;
	}

	/**
	 * Handle the bulk action.
	 *
	 * @param string $redirect_to The redirect URL.
	 * @param string $doaction    The action being taken.
	 * @param array  $post_ids    The items being acted upon.
	 * @return string
	 */
	public function handle_bulk_action( $redirect_to, $doaction, $post_ids ) {
		if ( 'aweio_optimize' !== $doaction ) {
			return $redirect_to;
		}

		if ( empty( $post_ids ) ) {
			return $redirect_to;
		}

		// Generate a unique transient key for this batch.
		$batch_id = 'aweio_batch_' . wp_generate_password( 12, false );
		set_transient( $batch_id, $post_ids, HOUR_IN_SECONDS );

		// Redirect to our custom processing page.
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
	 * Register the hidden admin page for the processing UI.
	 */
	public function register_admin_page() {
		add_submenu_page(
			'', // Hidden from menu.
			__( 'AWE Image Optimizer Processing', 'awe-image-optimizer' ),
			__( 'AWE Image Optimizer', 'awe-image-optimizer' ),
			'upload_files',
			'aweio-bulk-process',
			array( $this, 'render_processing_page' )
		);
	}

	/**
	 * Enqueue assets for the processing page.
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

		// Localize script with nonce and variables.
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
	 * Render the processing UI.
	 */
	public function render_processing_page() {
		// Check user capability.
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'awe-image-optimizer' ) );
		}

		// Retrieve and strictly validate batch ID prefix to prevent arbitrary transient disclosure.
		$batch_id = isset( $_GET['batch_id'] ) ? sanitize_text_field( wp_unslash( $_GET['batch_id'] ) ) : '';
		if ( ! preg_match( '/^aweio_batch_[A-Za-z0-9]{12}$/', $batch_id ) ) {
			wp_die( esc_html__( 'Invalid batch ID.', 'awe-image-optimizer' ) );
		}

		// Get the IDs from transient and enforce per-post authorization.
		$raw_ids = get_transient( $batch_id );
		if ( empty( $raw_ids ) || ! is_array( $raw_ids ) ) {
			wp_die( esc_html__( 'Batch expired or empty. Please go back to the Media Library and try again.', 'awe-image-optimizer' ) );
		}

		$post_ids = array_values(
			array_filter(
				array_map( 'absint', $raw_ids ),
				static function( $id ) {
					return $id > 0 && current_user_can( 'edit_post', $id );
				}
			)
		);
		if ( empty( $post_ids ) ) {
			wp_die( esc_html__( 'No authorized images found in this batch.', 'awe-image-optimizer' ) );
		}

		$total_images = count( $post_ids );
		?>
		<div class="wrap aweio-wrap">
			<h1><?php esc_html_e( 'AWE Image Optimizer - Bulk Processing', 'awe-image-optimizer' ); ?></h1>
			<p><?php esc_html_e( 'Please do not close this tab. Your images are being optimized one by one to prevent server overload.', 'awe-image-optimizer' ); ?></p>
			
			<div class="aweio-progress-container">
				<div class="aweio-progress-bar" id="aweio-progress-bar">
					<div class="aweio-progress-fill" id="aweio-progress-fill"></div>
					<div class="aweio-progress-text" id="aweio-progress-text">0%</div>
				</div>
			</div>

			<div class="aweio-status">
				<span id="aweio-status-text"><?php printf( esc_html__( 'Preparing to process %d images...', 'awe-image-optimizer' ), (int) $total_images ); ?></span>
			</div>

			<div class="aweio-log" id="aweio-log">
				<ul id="aweio-log-list"></ul>
			</div>

			<a href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>" class="button button-primary aweio-return-btn" id="aweio-return-btn" style="display: none;">
				<?php esc_html_e( 'Return to Media Library', 'awe-image-optimizer' ); ?>
			</a>

			<script type="text/javascript">
				var aweioImageIds = <?php echo wp_json_encode( array_values( $post_ids ) ); ?>;
			</script>
		</div>
		<?php
	}

	/**
	 * AJAX endpoint to process a single image.
	 */
	public function ajax_process_image() {
		// Check nonce.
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

		// Initialize optimizer.
		$optimizer = new AWEIO_Optimizer();
		$result    = $optimizer->process_attachment( $attachment_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array(
			'status'  => isset( $result['status'] ) ? $result['status'] : 'optimized',
			'message' => isset( $result['message'] ) ? $result['message'] : '',
		) );
	}

	/**
	 * AJAX endpoint to restore an image.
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

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! $meta ) {
			wp_send_json_error( array( 'message' => __( 'Meta not found.', 'awe-image-optimizer' ) ) );
		}

		$current_file = get_attached_file( $attachment_id );
		if ( ! $current_file || ! file_exists( $current_file ) ) {
			wp_send_json_error( array( 'message' => __( 'Current attachment file not found on server.', 'awe-image-optimizer' ) ) );
		}

		$upload_dir  = wp_upload_dir();
		$real_base   = realpath( $upload_dir['basedir'] );
		$base_dir    = dirname( $current_file );
		$rel_sub_dir = trim( str_replace( trailingslashit( $upload_dir['basedir'] ), '', trailingslashit( $base_dir ) ), '/\\' );
		$rel_prefix  = ( '' !== $rel_sub_dir ) ? $rel_sub_dir . '/' : '';

		$relative_original = get_post_meta( $attachment_id, '_aweio_original_file', true );
		$found_original    = '';

		if ( $relative_original && $real_base ) {
			$candidate_path = trailingslashit( $upload_dir['basedir'] ) . ltrim( (string) $relative_original, '/\\' );
			$real_candidate = file_exists( $candidate_path ) ? realpath( $candidate_path ) : false;
			if ( $real_candidate && 0 === strpos( $real_candidate, $real_base . DIRECTORY_SEPARATOR ) ) {
				$found_original = $real_candidate;
			}
		}

		if ( ! $found_original ) {
			$filename_no_ext = pathinfo( $current_file, PATHINFO_FILENAME );
			foreach ( array( '.jpg', '.jpeg', '.png', '.JPG', '.JPEG', '.PNG' ) as $try_ext ) {
				$try_path = $base_dir . '/' . $filename_no_ext . $try_ext;
				if ( file_exists( $try_path ) ) {
					$found_original = $try_path;
					break;
				}
			}
		}

		if ( ! $found_original ) {
			wp_send_json_error( array( 'message' => __( 'Original file not found on server.', 'awe-image-optimizer' ) ) );
		}

		$replacements = array(
			$rel_prefix . wp_basename( $current_file ) => $rel_prefix . wp_basename( $found_original ),
		);

		$relative_path = ltrim( str_replace( trailingslashit( $upload_dir['basedir'] ), '', $found_original ), '/\\' );
		update_attached_file( $attachment_id, $relative_path );

		$post      = get_post( $attachment_id );
		$mime_type = wp_check_filetype( $found_original )['type'];

		$attachment_data = array(
			'ID'             => $attachment_id,
			'post_mime_type' => $mime_type,
		);

		$ext                           = '.' . pathinfo( $found_original, PATHINFO_EXTENSION );
		$attachment_data['post_title'] = str_replace( '.webp', $ext, $post->post_title );
		$attachment_data['post_name']  = str_replace( '-webp', '-' . ltrim( $ext, '.' ), $post->post_name );

		wp_update_post( $attachment_data );

		// Delete WebP files (main + thumbs).
		wp_delete_file( $current_file );
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size => $size_info ) {
				if ( empty( $size_info['file'] ) ) {
					continue;
				}
				$thumb_path = trailingslashit( $base_dir ) . $size_info['file'];
				if ( file_exists( $thumb_path ) ) {
					wp_delete_file( $thumb_path );
				}
			}
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		add_filter( 'aweio_skip_auto_optimize', '__return_true' );
		$new_meta = wp_generate_attachment_metadata( $attachment_id, $found_original );
		remove_filter( 'aweio_skip_auto_optimize', '__return_true' );

		wp_update_attachment_metadata( $attachment_id, $new_meta );

		if ( ! empty( $meta['sizes'] ) && ! empty( $new_meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size => $old_info ) {
				if ( ! empty( $old_info['file'] ) && ! empty( $new_meta['sizes'][ $size ]['file'] ) ) {
					$replacements[ $rel_prefix . $old_info['file'] ] = $rel_prefix . $new_meta['sizes'][ $size ]['file'];
				}
			}
		}
		AWEIO_Optimizer::replace_url_references( $replacements );
		
		// Clean up the plugin-owned restore metadata since it is no longer needed.
		delete_post_meta( $attachment_id, '_aweio_original_file' );
		
		// Invalidate the dashboard stats cache so it recalculates.
		delete_transient( 'aweio_dashboard_stats' );

		wp_send_json_success( array( 'message' => __( 'Successfully restored original image.', 'awe-image-optimizer' ) ) );
	}

	/**
	 * AJAX endpoint to automatically clear page builder and caching plugin caches.
	 */
	public function ajax_auto_heal_caches() {
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'aweio_process_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'awe-image-optimizer' ) ) );
		}

		// Fix 2: Require manage_options capability for global cache clearing.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'awe-image-optimizer' ) ) );
		}

		$healed = array();

		// 1. Elementor
		if ( class_exists( '\Elementor\Plugin' ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
			delete_post_meta_by_key( '_elementor_css' );
			$healed[] = 'Elementor';
		}

		// 2. Divi
		if ( function_exists( 'et_core_clear_dynamic_css' ) ) {
			et_core_clear_dynamic_css();
			$healed[] = 'Divi';
		}

		// 3. WP Rocket
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
			$healed[] = 'WP Rocket';
		}

		// 4. LiteSpeed Cache
		if ( class_exists( 'Litespeed_Cache_API' ) && method_exists( 'Litespeed_Cache_API', 'purge_all' ) ) {
			\Litespeed_Cache_API::purge_all();
			$healed[] = 'LiteSpeed';
		} elseif ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' );
			$healed[] = 'LiteSpeed';
		}

		// 5. W3 Total Cache
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
			$healed[] = 'W3 Total Cache';
		}

		// 6. Autoptimize
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
			$healed[] = 'Autoptimize';
		}

		wp_send_json_success( array( 
			'message' => __( 'Caches healed successfully.', 'awe-image-optimizer' ),
			'healed'  => $healed
		) );
	}
}
