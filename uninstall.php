<?php
/**
 * Uninstall routine for AWE Image Optimizer.
 *
 * Fired when the plugin is deleted from WordPress.
 * Preserves restore pointers and settings by default unless the user
 * explicitly opted in to data removal on uninstall.
 *
 * @package AWE_Image_Optimizer
 */

// If uninstall is not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Safe data retention by default so reinstall/update never breaks Restore pointers.
if ( '1' !== (string) get_option( 'aweio_delete_data_on_uninstall', '0' ) ) {
	return;
}

// Delete all plugin options.
$aweio_options = array(
	'aweio_quality',
	'aweio_format',
	'aweio_max_width',
	'aweio_backup_original',
	'aweio_auto_optimize',
	'aweio_total_space_saved',
	'aweio_delete_data_on_uninstall',
);

foreach ( $aweio_options as $aweio_option ) {
	delete_option( $aweio_option );
}

// Delete plugin transients.
delete_transient( 'aweio_dashboard_stats' );

// Delete plugin-owned attachment post meta via WordPress core API.
$aweio_meta_keys = array(
	'_aweio_original_file',
	'_aweio_saved_bytes',
	'_aweio_original_size',
	'_aweio_target_format',
);

foreach ( $aweio_meta_keys as $aweio_meta_key ) {
	delete_post_meta_by_key( $aweio_meta_key );
}
