<?php
/**
 * Uninstall routine for AWE Image Optimizer.
 * 
 * Fired when the plugin is uninstalled.
 *
 * @package AWE_Image_Optimizer
 */

// If uninstall is not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Delete all plugin options.
delete_option( 'aweio_quality' );
delete_option( 'aweio_backup_original' );
delete_option( 'aweio_auto_optimize' );
delete_option( 'aweio_total_space_saved' );

// Delete plugin transients.
delete_transient( 'aweio_dashboard_stats' );

// Safely delete plugin-owned post meta from all attachments.
// We use a direct WPDB query here for performance, as looping through
// potentially hundreds of thousands of attachments would time out.
global $wpdb;
if ( $wpdb ) {
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_aweio_original_file' ) );
}
