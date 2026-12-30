<?php
/**
 * Handles the core image optimization, memory guard, resize, URL sync,
 * deterministic restore, and backup disk management logic.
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
	 * Check whether the server's active WordPress Image Editor supports a target format.
	 *
	 * @param string $format Format key ('webp' or 'avif').
	 * @return bool
	 */
	public static function server_supports_format( $format ) {
		if ( ! function_exists( 'wp_image_editor_supports' ) ) {
			return false;
		}
		$mime = ( 'avif' === $format ) ? 'image/avif' : 'image/webp';
		return (bool) wp_image_editor_supports( array( 'mime_type' => $mime ) );
	}

	/**
	 * Check whether the server supports WebP encoding.
	 *
	 * @return bool
	 */
	public static function server_supports_webp() {
		return self::server_supports_format( 'webp' );
	}

	/**
	 * Check whether the server supports AVIF encoding.
	 *
	 * @return bool
	 */
	public static function server_supports_avif() {
		return self::server_supports_format( 'avif' );
	}

	/**
	 * Return the active target format, falling back to WebP if AVIF is unavailable.
	 *
	 * @return string 'webp' or 'avif'.
	 */
	public static function get_target_format() {
		$configured = strtolower( (string) get_option( 'aweio_format', 'webp' ) );
		if ( 'avif' === $configured && self::server_supports_avif() ) {
			return 'avif';
		}
		return 'webp';
	}

	/**
	 * Return the active server image editor engine name for diagnostics.
	 *
	 * @return string 'Imagick', 'GD', or 'Unavailable'.
	 */
	public static function get_editor_engine_name() {
		if ( function_exists( '_wp_image_editor_choose' ) ) {
			$chosen = _wp_image_editor_choose( array( 'mime_type' => 'image/jpeg' ) );
			if ( 'WP_Image_Editor_Imagick' === $chosen ) {
				return 'Imagick';
			}
			if ( 'WP_Image_Editor_GD' === $chosen ) {
				return 'GD';
			}
		}

		if ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) ) {
			return 'Imagick';
		}
		if ( extension_loaded( 'gd' ) ) {
			return 'GD';
		}
		return 'Unavailable';
	}

	/**
	 * Parse a shorthand PHP byte limit string (e.g., 128M, 1G).
	 *
	 * @param string $value Shorthand memory limit value.
	 * @return int Bytes.
	 */
	private static function parse_memory_limit_bytes( $value ) {
		if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
			return (int) wp_convert_hr_to_bytes( $value );
		}

		$value = trim( (string) $value );
		if ( '' === $value ) {
			return 0;
		}
		$unit  = strtolower( substr( $value, -1 ) );
		$bytes = (float) $value;
		switch ( $unit ) {
			case 'g':
				$bytes *= 1024;
				// Fall through.
			case 'm':
				$bytes *= 1024;
				// Fall through.
			case 'k':
				$bytes *= 1024;
		}
		return (int) $bytes;
	}

	/**
	 * Check whether PHP has enough free RAM to decode and re-encode an image safely.
	 * Prevents HTTP 500 OOM crashes on shared hosting with oversized images.
	 *
	 * @param string $file_path Absolute path to image file.
	 * @return bool True when safe to process (or unlimited memory), false when risky.
	 */
	public static function has_sufficient_memory_for_image( $file_path ) {
		$limit_raw = (string) ini_get( 'memory_limit' );
		if ( '' === $limit_raw || '-1' === trim( $limit_raw ) ) {
			return true;
		}

		$limit_bytes = self::parse_memory_limit_bytes( $limit_raw );
		if ( $limit_bytes <= 0 ) {
			return true;
		}

		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return true;
		}

		$image_info = getimagesize( $file_path );
		if ( false === $image_info || empty( $image_info[0] ) || empty( $image_info[1] ) ) {
			return true;
		}

		$width        = (int) $image_info[0];
		$height       = (int) $image_info[1];
		$channels     = ! empty( $image_info['channels'] ) ? (int) $image_info['channels'] : 4;
		$needed_bytes = (int) ceil( $width * $height * $channels * 2.2 ) + ( 8 * 1024 * 1024 );
		$free_bytes   = $limit_bytes - memory_get_usage( true );

		return $needed_bytes <= $free_bytes;
	}

	/**
	 * Detect Animated PNG (APNG) files so animations are not flattened during conversion.
	 *
	 * @param string $file_path Absolute path to image file.
	 * @return bool True if an acTL chunk appears before the first IDAT chunk.
	 */
	public static function is_animated_png( $file_path ) {
		if ( ! $file_path || ! file_exists( $file_path ) ) {
			return false;
		}

		$ext = strtolower( (string) pathinfo( $file_path, PATHINFO_EXTENSION ) );
		if ( 'png' !== $ext ) {
			return false;
		}

		$chunk = file_get_contents( $file_path, false, null, 0, 65536 );
		if ( false === $chunk || strlen( $chunk ) < 24 ) {
			return false;
		}

		// Verify standard 8-byte PNG signature.
		if ( "\x89PNG\x0d\x0a\x1a\x0a" !== substr( $chunk, 0, 8 ) ) {
			return false;
		}

		$actl_pos = strpos( $chunk, 'acTL' );
		if ( false === $actl_pos ) {
			return false;
		}

		$idat_pos = strpos( $chunk, 'IDAT' );
		if ( false === $idat_pos ) {
			return true;
		}

		return $actl_pos < $idat_pos;
	}

	/**
	 * Normalize a filesystem path for cross-platform realpath() containment comparisons.
	 *
	 * @param string $path Path string.
	 * @return string Normalized path with forward slashes.
	 */
	private static function normalize_path( $path ) {
		return str_replace( '\\', '/', (string) $path );
	}

	/**
	 * Verify that a candidate file path resolves strictly inside a base directory.
	 *
	 * @param string $candidate_path Candidate path.
	 * @param string $base_dir       Allowed base directory.
	 * @return string|false Resolved real path if safe, false otherwise.
	 */
	public static function verify_path_in_dir( $candidate_path, $base_dir ) {
		$real_base = realpath( $base_dir );
		if ( false === $real_base || '' === $candidate_path || ! file_exists( $candidate_path ) ) {
			return false;
		}

		$real_candidate = realpath( $candidate_path );
		if ( false === $real_candidate ) {
			return false;
		}

		$norm_base      = rtrim( self::normalize_path( $real_base ), '/' ) . '/';
		$norm_candidate = self::normalize_path( $real_candidate );

		if ( 0 === stripos( PHP_OS, 'WIN' ) ) {
			if ( 0 !== stripos( $norm_candidate, $norm_base ) ) {
				return false;
			}
		} elseif ( 0 !== strpos( $norm_candidate, $norm_base ) ) {
			return false;
		}

		return $real_candidate;
	}

	/**
	 * Replace relative media URL references in post_content and Elementor JSON data.
	 * Uses targeted SELECT lookups first and updates matching rows by primary key only.
	 * Never touches general PHP-serialized postmeta.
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

			// Locate matching post IDs first to avoid unnecessary table-wide write locks.
			$post_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s LIMIT %d",
					$like_normal,
					500
				)
			);

			if ( ! empty( $post_ids ) && is_array( $post_ids ) ) {
				foreach ( $post_ids as $post_id ) {
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE ID = %d",
							$old_rel,
							$new_rel,
							(int) $post_id
						)
					);
				}
			}

			// Locate matching Elementor JSON rows strictly by _elementor_data meta_key.
			$meta_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND (meta_value LIKE %s OR meta_value LIKE %s) LIMIT %d",
					'_elementor_data',
					$like_escaped,
					$like_normal,
					500
				)
			);

			if ( ! empty( $meta_ids ) && is_array( $meta_ids ) ) {
				foreach ( $meta_ids as $meta_id ) {
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wpdb->postmeta} SET meta_value = REPLACE(REPLACE(meta_value, %s, %s), %s, %s) WHERE meta_id = %d",
							$old_escaped,
							$new_escaped,
							$old_rel,
							$new_rel,
							(int) $meta_id
						)
					);
				}
			}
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
	 * Process a single attachment to the configured target format (WebP or AVIF).
	 *
	 * @param int        $attachment_id   The ID of the attachment.
	 * @param array|null $in_mem_metadata Optional in-memory metadata passed during wp_generate_attachment_metadata.
	 * @return array|WP_Error Structured result array or WP_Error on failure.
	 */
	public function process_attachment( $attachment_id, $in_mem_metadata = null ) {
		$attachment_id = absint( $attachment_id );
		$is_new_upload = ( null !== $in_mem_metadata );

		// Prevent PHP timeouts on shared hosting cleanly without @ error suppression.
		if ( function_exists( 'set_time_limit' ) ) {
			$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
			if ( ! in_array( 'set_time_limit', $disabled, true ) ) {
				set_time_limit( 0 );
			}
		}

		$target_format = self::get_target_format();
		$target_label  = strtoupper( $target_format );
		$target_mime   = 'avif' === $target_format ? 'image/avif' : 'image/webp';
		$target_ext    = 'avif' === $target_format ? 'avif' : 'webp';

		if ( ! self::server_supports_format( $target_format ) ) {
			return new WP_Error(
				'format_unsupported',
				/* translators: %s: image format name such as WebP or AVIF. */
				sprintf( __( 'Error: Server PHP image extension (GD/Imagick) does not support %s conversion.', 'awe-image-optimizer' ), $target_label )
			);
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return new WP_Error( 'not_image', __( 'Skipped: Not an image.', 'awe-image-optimizer' ) );
		}

		$mime_type = get_post_mime_type( $attachment_id );
		if ( 'image/webp' === $mime_type ) {
			return array(
				'status'  => 'skipped',
				'message' => __( 'Skipped: Already WebP.', 'awe-image-optimizer' ),
			);
		}
		if ( 'image/avif' === $mime_type ) {
			return array(
				'status'  => 'skipped',
				'message' => __( 'Skipped: Already AVIF.', 'awe-image-optimizer' ),
			);
		}
		if ( 'image/svg+xml' === $mime_type ) {
			return array(
				'status'  => 'skipped',
				'message' => __( 'Skipped: SVG does not need conversion.', 'awe-image-optimizer' ),
			);
		}
		if ( ! in_array( $mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
			return array(
				'status'  => 'skipped',
				'message' => __( 'Skipped: Unsupported format (only JPG/PNG can be converted).', 'awe-image-optimizer' ),
			);
		}

		$original_file = get_attached_file( $attachment_id );
		if ( ! $original_file || ! file_exists( $original_file ) ) {
			return new WP_Error( 'file_not_found', __( 'Error: Original file not found on server.', 'awe-image-optimizer' ) );
		}

		if ( 'image/png' === $mime_type && self::is_animated_png( $original_file ) ) {
			return array(
				'status'  => 'skipped',
				'message' => __( 'Skipped: Animated PNG (APNG) preserved.', 'awe-image-optimizer' ),
			);
		}

		$meta = is_array( $in_mem_metadata ) ? $in_mem_metadata : wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}

		$original_size_bytes = (int) filesize( $original_file );
		$base_dir            = dirname( $original_file );

		// Capture original thumbnail sizes before replacing any metadata entries.
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size_info ) {
				if ( empty( $size_info['file'] ) ) {
					continue;
				}
				$thumb_path = trailingslashit( $base_dir ) . $size_info['file'];
				if ( file_exists( $thumb_path ) ) {
					$original_size_bytes += (int) filesize( $thumb_path );
				}
			}
		}

		$main_result = $this->convert_image( $original_file, $target_format, true );
		if ( is_wp_error( $main_result ) ) {
			if ( 'output_not_smaller' === $main_result->get_error_code() ) {
				return array(
					'status'  => 'skipped',
					'message' => $main_result->get_error_message(),
				);
			}
			return $main_result;
		}

		$new_main_file = $main_result['path'];
		if ( ! empty( $main_result['width'] ) && ! empty( $main_result['height'] ) ) {
			$meta['width']  = (int) $main_result['width'];
			$meta['height'] = (int) $main_result['height'];
		}
		if ( file_exists( $new_main_file ) ) {
			$meta['filesize'] = (int) filesize( $new_main_file );
		}

		$upload_dir  = wp_upload_dir();
		$basedir     = trailingslashit( $upload_dir['basedir'] );
		$rel_sub_dir = trim( str_replace( self::normalize_path( $basedir ), '', self::normalize_path( trailingslashit( $base_dir ) ) ), '/' );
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
					$thumb_result = $this->convert_image( $thumb_path, $target_format, false );
					if ( ! is_wp_error( $thumb_result ) && ! empty( $thumb_result['path'] ) ) {
						$new_thumb = $thumb_result['path'];
						$replacements[ $rel_prefix . $size_info['file'] ] = $rel_prefix . wp_basename( $new_thumb );
						$meta['sizes'][ $size ]['file']                   = wp_basename( $new_thumb );
						$meta['sizes'][ $size ]['mime-type']              = $target_mime;
						if ( file_exists( $new_thumb ) ) {
							$meta['sizes'][ $size ]['filesize'] = (int) filesize( $new_thumb );
						}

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
			$meta['file'] = ltrim( str_replace( self::normalize_path( $basedir ), '', self::normalize_path( $new_main_file ) ), '/' );
		}

		if ( ! $is_new_upload ) {
			wp_update_attachment_metadata( $attachment_id, $meta );
		}

		$post = get_post( $attachment_id );
		if ( $post ) {
			$attachment_data = array(
				'ID'             => $attachment_id,
				'post_mime_type' => $target_mime,
			);
			$old_exts  = array( '.jpg', '.jpeg', '.png', '.JPG', '.JPEG', '.PNG' );
			$new_title = str_replace( $old_exts, '.' . $target_ext, $post->post_title );
			$new_name  = str_replace( array( '-jpg', '-jpeg', '-png' ), '-' . $target_ext, $post->post_name );

			if ( $new_title !== $post->post_title ) {
				$attachment_data['post_title'] = $new_title;
			}
			if ( $new_name !== $post->post_name ) {
				$attachment_data['post_name'] = $new_name;
			}
			wp_update_post( $attachment_data );
		}

		$relative_path = ltrim( str_replace( self::normalize_path( $basedir ), '', self::normalize_path( $new_main_file ) ), '/' );
		update_attached_file( $attachment_id, $relative_path );

		// Skip URL reference scanning on brand-new uploads because nothing can reference them yet.
		if ( ! $is_new_upload ) {
			self::replace_url_references( $replacements );
		}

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

		$saved_bytes = 0;
		if ( $original_size_bytes > $new_size_bytes ) {
			$saved_bytes = $original_size_bytes - $new_size_bytes;
			$total_saved = (int) get_option( 'aweio_total_space_saved', 0 );
			update_option( 'aweio_total_space_saved', $total_saved + $saved_bytes, 'no' );
		}

		update_post_meta( $attachment_id, '_aweio_original_size', $original_size_bytes );
		update_post_meta( $attachment_id, '_aweio_saved_bytes', $saved_bytes );
		update_post_meta( $attachment_id, '_aweio_target_format', $target_format );

		if ( $backup ) {
			$relative_original = ltrim( str_replace( self::normalize_path( $basedir ), '', self::normalize_path( $original_file ) ), '/' );
			update_post_meta( $attachment_id, '_aweio_original_file', $relative_original );
		} else {
			wp_delete_file( $original_file );
		}

		delete_transient( 'aweio_dashboard_stats' );

		$percent_saved = ( $original_size_bytes > 0 && $saved_bytes > 0 ) ? (int) round( ( $saved_bytes / $original_size_bytes ) * 100 ) : 0;
		if ( $saved_bytes > 0 ) {
			$message = sprintf(
				/* translators: 1: image filename, 2: target format such as WEBP or AVIF, 3: percentage saved, 4: human-readable bytes saved. */
				__( 'Optimized %1$s to %2$s (-%3$d%%, %4$s saved).', 'awe-image-optimizer' ),
				wp_basename( $original_file ),
				$target_label,
				$percent_saved,
				size_format( $saved_bytes, 1 )
			);
		} else {
			$message = sprintf(
				/* translators: 1: image filename, 2: target format such as WEBP or AVIF. */
				__( 'Successfully optimized %1$s to %2$s.', 'awe-image-optimizer' ),
				wp_basename( $original_file ),
				$target_label
			);
		}

		return array(
			'status'         => 'optimized',
			'message'        => $message,
			'metadata'       => $meta,
			'saved_bytes'    => $saved_bytes,
			'original_bytes' => $original_size_bytes,
			'format'         => $target_format,
		);
	}

	/**
	 * Convert a single image file to WebP or AVIF with memory guard, optional resize, and size guard.
	 *
	 * @param string $file_path     Absolute path to the source image.
	 * @param string $target_format Target format ('webp' or 'avif').
	 * @param bool   $apply_resize  Whether to apply optional max-width resize (main file only).
	 * @return array|WP_Error Array { path, width, height } on success, WP_Error on failure or skip.
	 */
	private function convert_image( $file_path, $target_format = 'webp', $apply_resize = false ) {
		if ( ! self::has_sufficient_memory_for_image( $file_path ) ) {
			$info       = getimagesize( $file_path );
			$dimensions = ( is_array( $info ) && ! empty( $info[0] ) && ! empty( $info[1] ) ) ? ( (int) $info[0] . 'x' . (int) $info[1] ) : __( 'unknown dimensions', 'awe-image-optimizer' );
			$mem_limit  = (string) ini_get( 'memory_limit' );
			return new WP_Error(
				'insufficient_memory',
				sprintf(
					/* translators: 1: image pixel dimensions, 2: PHP memory limit value. */
					__( 'Error: Skipped to prevent crash. Image (%1$s) exceeds available PHP memory limit (%2$s).', 'awe-image-optimizer' ),
					$dimensions,
					$mem_limit
				)
			);
		}

		$editor = wp_get_image_editor( $file_path );
		if ( is_wp_error( $editor ) ) {
			return $editor;
		}

		if ( $apply_resize ) {
			$max_width = absint( get_option( 'aweio_max_width', 0 ) );
			if ( $max_width >= 600 ) {
				$size = $editor->get_size();
				if ( is_array( $size ) && ! empty( $size['width'] ) && (int) $size['width'] > $max_width ) {
					$editor->resize( $max_width, 0, false );
				}
			}
		}

		$quality = (int) get_option( 'aweio_quality', 85 );
		if ( $quality < 1 || $quality > 100 ) {
			$quality = 85;
		}
		$editor->set_quality( $quality );

		$target_ext   = ( 'avif' === $target_format ) ? 'avif' : 'webp';
		$target_mime  = 'image/' . $target_ext;
		$info         = pathinfo( $file_path );
		$new_filename = $info['dirname'] . '/' . $info['filename'] . '.' . $target_ext;

		if ( file_exists( $new_filename ) ) {
			$new_filename = $info['dirname'] . '/' . $info['filename'] . '-' . wp_generate_password( 4, false ) . '.' . $target_ext;
		}

		$saved = $editor->save( $new_filename, $target_mime );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		if ( file_exists( $new_filename ) && file_exists( $file_path ) && filesize( $new_filename ) >= filesize( $file_path ) ) {
			wp_delete_file( $new_filename );
			return new WP_Error(
				'output_not_smaller',
				sprintf(
					/* translators: %s: target format name such as WEBP or AVIF. */
					__( 'Skipped: %s output was not smaller than the original file.', 'awe-image-optimizer' ),
					strtoupper( $target_ext )
				)
			);
		}

		return array(
			'path'   => $new_filename,
			'width'  => isset( $saved['width'] ) ? (int) $saved['width'] : 0,
			'height' => isset( $saved['height'] ) ? (int) $saved['height'] : 0,
		);
	}

	/**
	 * Find the verified original backup file path for an attachment.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $current_file  Current optimized attachment file path.
	 * @return string Verified original absolute path, or empty string if none found.
	 */
	public static function find_original_backup( $attachment_id, $current_file = '' ) {
		$upload_dir = wp_upload_dir();
		$basedir    = $upload_dir['basedir'];

		$relative_original = get_post_meta( $attachment_id, '_aweio_original_file', true );
		if ( $relative_original ) {
			$candidate_path = trailingslashit( $basedir ) . ltrim( (string) $relative_original, '/\\' );
			$verified       = self::verify_path_in_dir( $candidate_path, $basedir );
			if ( false !== $verified ) {
				return $verified;
			}
		}

		if ( '' === $current_file ) {
			$current_file = (string) get_attached_file( $attachment_id );
		}

		if ( $current_file ) {
			$base_dir        = dirname( $current_file );
			$filename_no_ext = pathinfo( $current_file, PATHINFO_FILENAME );
			foreach ( array( '.jpg', '.jpeg', '.png', '.JPG', '.JPEG', '.PNG' ) as $try_ext ) {
				$try_path = trailingslashit( $base_dir ) . $filename_no_ext . $try_ext;
				$verified = self::verify_path_in_dir( $try_path, $basedir );
				if ( false !== $verified ) {
					return $verified;
				}
			}
		}

		return '';
	}

	/**
	 * Deterministically restore an optimized WebP/AVIF attachment back to its original JPG/PNG.
	 * Shared by both AJAX row actions and WP-CLI.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|WP_Error Structured result or WP_Error on failure.
	 */
	public static function restore_attachment( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id ) {
			return new WP_Error( 'invalid_id', __( 'Invalid attachment ID.', 'awe-image-optimizer' ) );
		}

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) ) {
			return new WP_Error( 'meta_not_found', __( 'Attachment metadata not found.', 'awe-image-optimizer' ) );
		}

		$current_file = get_attached_file( $attachment_id );
		if ( ! $current_file || ! file_exists( $current_file ) ) {
			return new WP_Error( 'file_not_found', __( 'Current attachment file not found on server.', 'awe-image-optimizer' ) );
		}

		$found_original = self::find_original_backup( $attachment_id, $current_file );
		if ( '' === $found_original ) {
			return new WP_Error( 'backup_not_found', __( 'Original backup file not found on server.', 'awe-image-optimizer' ) );
		}

		$upload_dir  = wp_upload_dir();
		$basedir     = trailingslashit( $upload_dir['basedir'] );
		$base_dir    = dirname( $current_file );
		$rel_sub_dir = trim( str_replace( self::normalize_path( $basedir ), '', self::normalize_path( trailingslashit( $base_dir ) ) ), '/' );
		$rel_prefix  = ( '' !== $rel_sub_dir ) ? $rel_sub_dir . '/' : '';

		$replacements = array(
			$rel_prefix . wp_basename( $current_file ) => $rel_prefix . wp_basename( $found_original ),
		);

		$relative_path = ltrim( str_replace( self::normalize_path( $basedir ), '', self::normalize_path( $found_original ) ), '/' );
		update_attached_file( $attachment_id, $relative_path );

		$post      = get_post( $attachment_id );
		$filetype  = wp_check_filetype( $found_original );
		$mime_type = ! empty( $filetype['type'] ) ? $filetype['type'] : 'image/jpeg';

		if ( $post ) {
			$ext             = '.' . pathinfo( $found_original, PATHINFO_EXTENSION );
			$ext_slug        = '-' . strtolower( ltrim( $ext, '.' ) );
			$attachment_data = array(
				'ID'             => $attachment_id,
				'post_mime_type' => $mime_type,
				'post_title'     => str_replace( array( '.webp', '.avif' ), $ext, $post->post_title ),
				'post_name'      => str_replace( array( '-webp', '-avif' ), $ext_slug, $post->post_name ),
			);
			wp_update_post( $attachment_data );
		}

		// Delete converted main file and converted thumbnail files.
		wp_delete_file( $current_file );
		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size_info ) {
				if ( empty( $size_info['file'] ) ) {
					continue;
				}
				$thumb_path = trailingslashit( $base_dir ) . $size_info['file'];
				if ( file_exists( $thumb_path ) && $thumb_path !== $found_original ) {
					$thumb_ext = strtolower( (string) pathinfo( $thumb_path, PATHINFO_EXTENSION ) );
					if ( in_array( $thumb_ext, array( 'webp', 'avif' ), true ) ) {
						wp_delete_file( $thumb_path );
					}
				}
			}
		}

		if ( ! function_exists( 'wp_generate_attachment_metadata' ) && defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		add_filter( 'aweio_skip_auto_optimize', '__return_true' );
		$new_meta = wp_generate_attachment_metadata( $attachment_id, $found_original );
		remove_filter( 'aweio_skip_auto_optimize', '__return_true' );

		if ( is_array( $new_meta ) ) {
			wp_update_attachment_metadata( $attachment_id, $new_meta );

			if ( ! empty( $meta['sizes'] ) && ! empty( $new_meta['sizes'] ) ) {
				foreach ( $meta['sizes'] as $size => $old_info ) {
					if ( ! empty( $old_info['file'] ) && ! empty( $new_meta['sizes'][ $size ]['file'] ) ) {
						$replacements[ $rel_prefix . $old_info['file'] ] = $rel_prefix . $new_meta['sizes'][ $size ]['file'];
					}
				}
			}
		}

		self::replace_url_references( $replacements );

		// Decrement global saved bytes counter accurately using per-image saved bytes.
		$saved_bytes = (int) get_post_meta( $attachment_id, '_aweio_saved_bytes', true );
		if ( $saved_bytes > 0 ) {
			$total_saved = (int) get_option( 'aweio_total_space_saved', 0 );
			update_option( 'aweio_total_space_saved', max( 0, $total_saved - $saved_bytes ), 'no' );
		}

		delete_post_meta( $attachment_id, '_aweio_original_file' );
		delete_post_meta( $attachment_id, '_aweio_saved_bytes' );
		delete_post_meta( $attachment_id, '_aweio_original_size' );
		delete_post_meta( $attachment_id, '_aweio_target_format' );

		delete_transient( 'aweio_dashboard_stats' );

		return array(
			'status'  => 'restored',
			'message' => sprintf(
				/* translators: %s: restored original filename. */
				__( 'Successfully restored original image (%s).', 'awe-image-optimizer' ),
				wp_basename( $found_original )
			),
		);
	}

	/**
	 * Collect verified original backup files for an optimized attachment.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param string $relative_orig Relative path stored in _aweio_original_file.
	 * @param string $basedir       Uploads base directory.
	 * @return array<int, string> List of verified absolute backup file paths.
	 */
	private static function collect_backup_files_for_attachment( $attachment_id, $relative_orig, $basedir ) {
		$files = array();

		$candidate_orig = trailingslashit( $basedir ) . ltrim( (string) $relative_orig, '/\\' );
		$verified_orig  = self::verify_path_in_dir( $candidate_orig, $basedir );
		if ( false === $verified_orig ) {
			return $files;
		}

		// Never treat the currently active attached file as a deletable backup.
		$current_file = (string) get_attached_file( $attachment_id );
		$real_current = ( $current_file && file_exists( $current_file ) ) ? realpath( $current_file ) : false;
		if ( false === $real_current || self::normalize_path( $real_current ) === self::normalize_path( $verified_orig ) ) {
			return $files;
		}

		$files[] = $verified_orig;

		// Locate original-extension thumbnail backups generated from the same filename stem.
		$orig_dir  = dirname( $verified_orig );
		$orig_stem = pathinfo( $verified_orig, PATHINFO_FILENAME );
		$orig_ext  = pathinfo( $verified_orig, PATHINFO_EXTENSION );
		if ( '' !== $orig_stem && '' !== $orig_ext ) {
			$pattern = trailingslashit( $orig_dir ) . $orig_stem . '-*x*.' . $orig_ext;
			$matches = glob( $pattern );
			if ( is_array( $matches ) ) {
				foreach ( $matches as $match ) {
					if ( ! preg_match( '/-\d+x\d+\.' . preg_quote( $orig_ext, '/' ) . '$/i', wp_basename( $match ) ) ) {
						continue;
					}
					$verified_thumb = self::verify_path_in_dir( $match, $basedir );
					if ( false !== $verified_thumb && self::normalize_path( $verified_thumb ) !== self::normalize_path( $real_current ) ) {
						$files[] = $verified_thumb;
					}
				}
			}
		}

		return array_values( array_unique( $files ) );
	}

	/**
	 * Fetch verified backup records from the database.
	 *
	 * @return array<int, object>
	 */
	private static function get_backup_meta_rows() {
		global $wpdb;
		if ( ! $wpdb ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status = %s AND p.post_mime_type IN (%s, %s)",
				'_aweio_original_file',
				'attachment',
				'inherit',
				'image/webp',
				'image/avif'
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Compute live backup storage count and disk usage strictly inside uploads/basedir.
	 *
	 * @return array{attachments:int, files:int, bytes:int}
	 */
	public static function get_backup_storage_stats() {
		$upload_dir  = wp_upload_dir();
		$basedir     = $upload_dir['basedir'];
		$rows        = self::get_backup_meta_rows();
		$attachments = 0;
		$file_count  = 0;
		$total_bytes = 0;

		foreach ( $rows as $row ) {
			$files = self::collect_backup_files_for_attachment( (int) $row->post_id, (string) $row->meta_value, $basedir );
			if ( empty( $files ) ) {
				continue;
			}
			$attachments++;
			foreach ( $files as $file ) {
				$file_count++;
				$total_bytes += (int) filesize( $file );
			}
		}

		return array(
			'attachments' => $attachments,
			'files'       => $file_count,
			'bytes'       => $total_bytes,
		);
	}

	/**
	 * Safely delete verified original backup files inside uploads/basedir and clear backup pointers.
	 *
	 * @return array{attachments:int, files:int, bytes:int}
	 */
	public static function clear_all_backups() {
		$upload_dir  = wp_upload_dir();
		$basedir     = $upload_dir['basedir'];
		$rows        = self::get_backup_meta_rows();
		$attachments = 0;
		$deleted     = 0;
		$freed_bytes = 0;

		foreach ( $rows as $row ) {
			$attachment_id = (int) $row->post_id;
			$files         = self::collect_backup_files_for_attachment( $attachment_id, (string) $row->meta_value, $basedir );

			if ( ! empty( $files ) ) {
				$attachments++;
				foreach ( $files as $file ) {
					$size = file_exists( $file ) ? (int) filesize( $file ) : 0;
					wp_delete_file( $file );
					if ( ! file_exists( $file ) ) {
						$deleted++;
						$freed_bytes += $size;
					}
				}
			}

			delete_post_meta( $attachment_id, '_aweio_original_file' );
		}

		delete_transient( 'aweio_dashboard_stats' );

		return array(
			'attachments' => $attachments,
			'files'       => $deleted,
			'bytes'       => $freed_bytes,
		);
	}
}
