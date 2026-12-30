<?php
/**
 * WP-CLI commands for AWE Image Optimizer.
 *
 * Usage:
 *   wp aweio stats
 *   wp aweio optimize [--limit=<number>] [--id=<id>]
 *   wp aweio restore [--id=<id>] [--all]
 *   wp aweio clear-backups [--yes]
 *
 * @package AWE_Image_Optimizer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_CLI_Command' ) ) {
	return;
}

/**
 * Manage local WebP/AVIF image optimization and backups from WP-CLI.
 */
class AWEIO_CLI extends WP_CLI_Command {

	/**
	 * Display optimization statistics, server capability, and backup disk usage.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aweio stats
	 *
	 * @subcommand stats
	 */
	public function stats() {
		global $wpdb;

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_mime_type, COUNT(ID) as count FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s GROUP BY post_mime_type",
				'attachment',
				'inherit'
			)
		);

		$webp        = 0;
		$avif        = 0;
		$unoptimized = 0;

		if ( ! empty( $results ) ) {
			foreach ( $results as $row ) {
				$count = (int) $row->count;
				if ( 'image/webp' === $row->post_mime_type ) {
					$webp += $count;
				} elseif ( 'image/avif' === $row->post_mime_type ) {
					$avif += $count;
				} elseif ( in_array( $row->post_mime_type, array( 'image/jpeg', 'image/png' ), true ) ) {
					$unoptimized += $count;
				}
			}
		}

		$total        = $webp + $avif + $unoptimized;
		$saved_bytes  = (int) get_option( 'aweio_total_space_saved', 0 );
		$backup_stats = AWEIO_Optimizer::get_backup_storage_stats();

		WP_CLI::log( 'AWE Image Optimizer v' . AWEIO_VERSION );
		WP_CLI::log( 'Engine: ' . AWEIO_Optimizer::get_editor_engine_name() );
		WP_CLI::log( 'Target Format: ' . strtoupper( AWEIO_Optimizer::get_target_format() ) );
		WP_CLI::log( 'WebP Support: ' . ( AWEIO_Optimizer::server_supports_webp() ? 'Yes' : 'No' ) );
		WP_CLI::log( 'AVIF Support: ' . ( AWEIO_Optimizer::server_supports_avif() ? 'Yes' : 'No' ) );
		WP_CLI::log( 'Total Images: ' . $total );
		WP_CLI::log( 'Optimized (WebP): ' . $webp );
		WP_CLI::log( 'Optimized (AVIF): ' . $avif );
		WP_CLI::log( 'Needs Optimization: ' . $unoptimized );
		WP_CLI::log( 'Total Space Saved: ' . ( $saved_bytes > 0 ? size_format( $saved_bytes, 2 ) : '0 KB' ) );
		WP_CLI::log(
			'Backups on Disk: ' . $backup_stats['attachments'] . ' images / ' . $backup_stats['files'] . ' files / ' . ( $backup_stats['bytes'] > 0 ? size_format( $backup_stats['bytes'], 2 ) : '0 KB' )
		);
	}

	/**
	 * Optimize one image by ID or batch-optimize unoptimized JPG/PNG images.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : Maximum number of images to process in this run.
	 *
	 * [--id=<id>]
	 * : Optimize a single attachment ID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aweio optimize --limit=500
	 *     wp aweio optimize --id=123
	 *
	 * @subcommand optimize
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function optimize( $args, $assoc_args ) {
		$optimizer = new AWEIO_Optimizer();

		if ( isset( $assoc_args['id'] ) ) {
			$attachment_id = absint( $assoc_args['id'] );
			if ( ! $attachment_id ) {
				WP_CLI::error( 'Please provide a valid attachment ID.' );
			}
			$result = $optimizer->process_attachment( $attachment_id );
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
			WP_CLI::success( $result['message'] );
			return;
		}

		global $wpdb;
		$limit = isset( $assoc_args['limit'] ) ? absint( $assoc_args['limit'] ) : 0;

		if ( $limit > 0 ) {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s AND post_mime_type IN (%s, %s) ORDER BY ID ASC LIMIT %d",
					'attachment',
					'inherit',
					'image/jpeg',
					'image/png',
					$limit
				)
			);
		} else {
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s AND post_mime_type IN (%s, %s) ORDER BY ID ASC",
					'attachment',
					'inherit',
					'image/jpeg',
					'image/png'
				)
			);
		}

		if ( empty( $ids ) ) {
			WP_CLI::success( 'No unoptimized JPG/PNG images found.' );
			return;
		}

		$progress    = \WP_CLI\Utils\make_progress_bar( 'Optimizing images', count( $ids ) );
		$optimized   = 0;
		$skipped     = 0;
		$errors      = 0;
		$saved_total = 0;

		foreach ( $ids as $id ) {
			$result = $optimizer->process_attachment( (int) $id );
			if ( is_wp_error( $result ) ) {
				$errors++;
				WP_CLI::warning( 'ID ' . (int) $id . ': ' . $result->get_error_message() );
			} elseif ( isset( $result['status'] ) && 'skipped' === $result['status'] ) {
				$skipped++;
			} else {
				$optimized++;
				$saved_total += isset( $result['saved_bytes'] ) ? (int) $result['saved_bytes'] : 0;
			}
			$progress->tick();
		}

		$progress->finish();
		$saved_label = $saved_total > 0 ? size_format( $saved_total, 2 ) : '0 KB';
		WP_CLI::success(
			sprintf(
				'Done. Optimized: %d, Skipped: %d, Errors: %d, Saved: %s.',
				$optimized,
				$skipped,
				$errors,
				$saved_label
			)
		);
	}

	/**
	 * Restore one backed-up attachment or all backed-up attachments.
	 *
	 * ## OPTIONS
	 *
	 * [--id=<id>]
	 * : Restore a single attachment ID.
	 *
	 * [--all]
	 * : Restore all attachments with verified original backups.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aweio restore --id=123
	 *     wp aweio restore --all
	 *
	 * @subcommand restore
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function restore( $args, $assoc_args ) {
		if ( isset( $assoc_args['id'] ) ) {
			$attachment_id = absint( $assoc_args['id'] );
			if ( ! $attachment_id ) {
				WP_CLI::error( 'Please provide a valid attachment ID.' );
			}
			$result = AWEIO_Optimizer::restore_attachment( $attachment_id );
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result->get_error_message() );
			}
			WP_CLI::success( $result['message'] );
			return;
		}

		if ( empty( $assoc_args['all'] ) ) {
			WP_CLI::error( 'Specify either --id=<id> or --all.' );
		}

		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_type = %s AND p.post_status = %s AND p.post_mime_type IN (%s, %s) ORDER BY pm.post_id ASC",
				'_aweio_original_file',
				'attachment',
				'inherit',
				'image/webp',
				'image/avif'
			)
		);

		if ( empty( $ids ) ) {
			WP_CLI::success( 'No backed-up optimized images found.' );
			return;
		}

		$progress = \WP_CLI\Utils\make_progress_bar( 'Restoring images', count( $ids ) );
		$restored = 0;
		$errors   = 0;

		foreach ( $ids as $id ) {
			$result = AWEIO_Optimizer::restore_attachment( (int) $id );
			if ( is_wp_error( $result ) ) {
				$errors++;
				WP_CLI::warning( 'ID ' . (int) $id . ': ' . $result->get_error_message() );
			} else {
				$restored++;
			}
			$progress->tick();
		}

		$progress->finish();
		WP_CLI::success( sprintf( 'Done. Restored: %d, Errors: %d.', $restored, $errors ) );
	}

	/**
	 * Delete verified original backup files from uploads to reclaim disk space.
	 *
	 * ## OPTIONS
	 *
	 * [--yes]
	 * : Skip the confirmation prompt.
	 *
	 * ## EXAMPLES
	 *
	 *     wp aweio clear-backups --yes
	 *
	 * @subcommand clear-backups
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function clear_backups( $args, $assoc_args ) {
		$stats = AWEIO_Optimizer::get_backup_storage_stats();
		if ( 0 === (int) $stats['files'] ) {
			WP_CLI::success( 'No backup files found on disk.' );
			return;
		}

		$label = size_format( $stats['bytes'], 2 );
		WP_CLI::confirm(
			sprintf( 'Delete %d backup files (%s) for %d images?', (int) $stats['files'], $label, (int) $stats['attachments'] ),
			$assoc_args
		);

		$result = AWEIO_Optimizer::clear_all_backups();
		$freed  = $result['bytes'] > 0 ? size_format( $result['bytes'], 2 ) : '0 KB';
		WP_CLI::success( sprintf( 'Deleted %d backup files (%s freed).', (int) $result['files'], $freed ) );
	}
}
