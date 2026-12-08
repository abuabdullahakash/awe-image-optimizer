<?php
/**
 * Handles the core image optimization logic.
 *
 * @package AWE_Image_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AWEIO_Optimizer
 */
class AWEIO_Optimizer {

	/**
	 * Check whether the server's active WordPress Image Editor supports WebP encoding.
	 *
	 * @return bool
	 */
	public static function server_supports_webp() {
		if ( ! function_exists( 'wp_image_editor_supports' ) ) {
			return false;
		}
		return (bool) wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Replace relative media URL references in post_content and Elementor JSON data.
	 *
	 * @param array<string, string> $replacements Map of old relative upload path => new relative path.
	 */
	public static function replace_url_references( $replacements ) {
		global $wpdb;

		if ( empty( $replacements ) || ! is_array( $replacements ) || ! $wpdb ) {
			return;
		}

		foreach ( $replacements as $old_rel => $new_rel ) {
			$old_rel = ltrim( (string) $old_rel, '/\\' );
			$new_rel = ltrim( (string) $new_rel, '/\\' );
			if ( '' === $old_rel || '' === $new_rel || $old_rel === $new_rel ) {
				continue;
			}

			$like_normal  = '%' . $wpdb->esc_like( $old_rel ) . '%';
			$old_escaped  = str_replace( '/', '\\/', $old_rel );
			$new_escaped  = str_replace( '/', '\\/', $new_rel );
			$like_escaped = '%' . $wpdb->esc_like( $old_escaped ) . '%';

			// Update post_content references cleanly.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
					$old_rel,
					$new_rel,
					$like_normal
				)
			);

			// Update Elementor _elementor_data JSON references (handling both escaped and unescaped slashes).
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(REPLACE(meta_value, %s, %s), %s, %s) WHERE meta_key = '_elementor_data' AND (meta_value LIKE %s OR meta_value LIKE %s)",
					$old_escaped,
					$new_escaped,
					$old_rel,
					$new_rel,
					$like_escaped,
					$like_normal
				)
			);
		}
	}

	/**
	 * Automatically optimize images on upload using the in-memory generated metadata.
	 *
	 * @param array  $metadata      The attachment metadata.
	 * @param int    $attachment_id The attachment ID.
	 * @param string $context       The context ('create' or 'update').
	 * @return array
	 */
	public function auto_optimize_upload( $metadata, $attachment_id, $context = 'create' ) {
		if ( 'create' !== $context || ! get_option( 'aweio_auto_optimize', true ) || apply_filters( 'aweio_skip_auto_optimize', false ) ) {
			return $metadata;
		}

		$result = $this->process_attachment( $attachment_id, is_array( $metadata ) ? $metadata : null );

		if ( ! is_wp_error( $result ) && isset( $result['status'] ) && 'optimized' === $result['status'] && ! empty( $result['metadata'] ) ) {
			return $result['metadata'];
		}

		return $metadata;
	}

	/**
	 * Process a single attachment.
	 *
	 * @param int        $attachment_id   The ID of the attachment.
	 * @param array|null $in_mem_metadata Optional in-memory metadata passed during wp_generate_attachment_metadata.
	 * @return array|WP_Error Structured array { status, message, metadata } on success/skip, WP_Error on failure.
	 */
	public function process_attachment( $attachment_id, $in_mem_metadata = null ) {
		// Prevent PHP timeouts on shared hosting cleanly without @ error suppression.
		if ( function_exists( 'set_time_limit' ) ) {
			$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
			if ( ! in_array( 'set_time_limit', $disabled, true ) ) {
				set_time_limit( 0 );
			}
		}

		if ( ! self::server_supports_webp() ) {
			return new WP_Error( 'webp_unsupported', __( 'Error: Server PHP image extension (GD/Imagick) does not support WebP conversion.', 'awe-image-optimizer' ) );
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error( 'not_image', __( 'Skipped: Not an image.', 'awe-image-optimizer' ) );
		}

		$mime_type = get_post_mime_type( $attachment_id );
		if ( 'image/webp' === $mime_type ) {
			return array( 'status' => 'skipped', 'message' => __( 'Skipped: Already WebP.', 'awe-image-optimizer' ) );
		}
		if ( 'image/avif' === $mime_type ) {
			return array( 'status' => 'skipped', 'message' => __( 'Skipped: Already AVIF (Highly Optimized).', 'awe-image-optimizer' ) );
		}
		if ( 'image/svg+xml' === $mime_type ) {
			return array( 'status' => 'skipped', 'message' => __( 'Skipped: SVG does not need conversion.', 'awe-image-optimizer' ) );
		}
		if ( ! in_array( $mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
			return array( 'status' => 'skipped', 'message' => __( 'Skipped: Unsupported format (only JPG/PNG can be converted).', 'awe-image-optimizer' ) );
		}

		$original_file = get_attached_file( $attachment_id );
		if ( ! $original_file || ! file_exists( $original_file ) ) {
			return new WP_Error( 'file_not_found', __( 'Error: Original file not found on server.', 'awe-image-optimizer' ) );
		}

		$new_main_file = $this->convert_to_webp( $original_file );
		if ( is_wp_error( $new_main_file ) ) {
			if ( 'webp_not_smaller' === $new_main_file->get_error_code() ) {
				return array( 'status' => 'skipped', 'message' => $new_main_file->get_error_message() );
			}
			return $new_main_file;
		}

		$original_size_bytes = (int) filesize( $original_file );
		$meta                = is_array( $in_mem_metadata ) ? $in_mem_metadata : wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}

		$upload_dir  = wp_upload_dir();
		$basedir     = trailingslashit( $upload_dir['basedir'] );
		$base_dir    = dirname( $original_file );
		$rel_sub_dir = trim( str_replace( $basedir, '', trailingslashit( $base_dir ) ), '/\\' );
		$rel_prefix  = ( '' !== $rel_sub_dir ) ? $rel_sub_dir . '/' : '';
		$backup      = (bool) get_option( 'aweio_backup_original', true );

		$replacements = array(
			$rel_prefix . wp_basename( $original_file ) => $rel_prefix . wp_basename( $new_main_file ),
		);

		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size => $size_info ) {
				if ( empty( $size_info['file'] ) ) {
					continue;
				}
				$thumb_path = trailingslashit( $base_dir ) . $size_info['file'];
				if ( file_exists( $thumb_path ) ) {
					$original_size_bytes += (int) filesize( $thumb_path );

					$new_thumb = $this->convert_to_webp( $thumb_path );
					if ( ! is_wp_error( $new_thumb ) ) {
						$replacements[ $rel_prefix . $size_info['file'] ] = $rel_prefix . wp_basename( $new_thumb );
						$meta['sizes'][ $size ]['file']      = wp_basename( $new_thumb );
						$meta['sizes'][ $size ]['mime-type'] = 'image/webp';

						if ( ! $backup ) {
							wp_delete_file( $thumb_path );
						}
					}
				}
			}
		}

		if ( ! empty( $meta['file'] ) ) {
			$meta['file'] = str_replace( wp_basename( $original_file ), wp_basename( $new_main_file ), $meta['file'] );
		} else {
			$meta['file'] = ltrim( str_replace( $basedir, '', $new_main_file ), '/\\' );
		}

		if ( null === $in_mem_metadata ) {
			wp_update_attachment_metadata( $attachment_id, $meta );
		}

		$post = get_post( $attachment_id );
		if ( $post ) {
			$attachment_data = array(
				'ID'             => $attachment_id,
				'post_mime_type' => 'image/webp',
			);
			$old_exts  = array( '.jpg', '.jpeg', '.png', '.JPG', '.JPEG', '.PNG' );
			$new_title = str_replace( $old_exts, '.webp', $post->post_title );
			$new_name  = str_replace( array( '-jpg', '-jpeg', '-png' ), '-webp', $post->post_name );

			if ( $new_title !== $post->post_title ) {
				$attachment_data['post_title'] = $new_title;
			}
			if ( $new_name !== $post->post_name ) {
				$attachment_data['post_name'] = $new_name;
			}
			wp_update_post( $attachment_data );
		}

		$relative_path = ltrim( str_replace( $basedir, '', $new_main_file ), '/\\' );
		update_attached_file( $attachment_id, $relative_path );

		// Sync URLs inside post_content and Elementor _elementor_data so pages never 404.
		self::replace_url_references( $replacements );

		$new_size_bytes = (int) filesize( $new_main_file );
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size_info ) {
				if ( ! empty( $size_info['file'] ) ) {
					$thumb_path = trailingslashit( $base_dir ) . $size_info['file'];
					if ( file_exists( $thumb_path ) ) {
						$new_size_bytes += (int) filesize( $thumb_path );
					}
				}
			}
		}

		if ( $original_size_bytes > $new_size_bytes ) {
			$saved_bytes = $original_size_bytes - $new_size_bytes;
			$total_saved = (int) get_option( 'aweio_total_space_saved', 0 );
			update_option( 'aweio_total_space_saved', $total_saved + $saved_bytes );
		}

		if ( $backup ) {
			$relative_original = ltrim( str_replace( $basedir, '', $original_file ), '/\\' );
			update_post_meta( $attachment_id, '_aweio_original_file', $relative_original );
		} else {
			wp_delete_file( $original_file );
		}

		delete_transient( 'aweio_dashboard_stats' );

		return array(
			'status'   => 'optimized',
			'message'  => sprintf( __( 'Successfully optimized %s to WebP.', 'awe-image-optimizer' ), wp_basename( $original_file ) ),
			'metadata' => $meta,
		);
	}

	/**
	 * Convert a single file to WebP (discards result if WebP is larger than original).
	 *
	 * @param string $file_path Absolute path to the file.
	 * @return string|WP_Error New file path on success, WP_Error on failure or if not smaller.
	 */
	private function convert_to_webp( $file_path ) {
		$editor = wp_get_image_editor( $file_path );

		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		$quality = (int) get_option( 'aweio_quality', 85 );
		if ( $quality < 1 || $quality > 100 ) {
			$quality = 85;
		}
		$editor->set_quality( $quality );

		$info         = pathinfo( $file_path );
		$new_filename = $info['dirname'] . '/' . $info['filename'] . '.webp';

		if ( file_exists( $new_filename ) ) {
			$new_filename = $info['dirname'] . '/' . $info['filename'] . '-' . wp_generate_password( 4, false ) . '.webp';
		}

		$saved = $editor->save( $new_filename, 'image/webp' );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		if ( file_exists( $new_filename ) && file_exists( $file_path ) && filesize( $new_filename ) >= filesize( $file_path ) ) {
			wp_delete_file( $new_filename );
			return new WP_Error( 'webp_not_smaller', __( 'Skipped: WebP output was not smaller than the original file.', 'awe-image-optimizer' ) );
		}

		return $new_filename;
	}
}
