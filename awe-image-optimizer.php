<?php
/**
 * Plugin Name:       AWE Image Optimizer
 * Plugin URI:        https://github.com/abuabdullahakash/awe-image-optimizer
 * Description:       Zero-bloat local WebP and AVIF image optimizer with memory guard, max-width resize, URL sync, Media Library savings, backup manager, and WP-CLI.
 * Version:           2.0.2
 * Author:            Abu Abdullah Akash
 * Author URI:        https://www.linkedin.com/in/akash-wpexpert
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       awe-image-optimizer
 * Requires at least: 5.8
 * Tested up to:      7.2
 * Requires PHP:      7.4
 *
 * @package AWE_Image_Optimizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define Plugin Constants.
if ( ! defined( 'AWEIO_VERSION' ) ) {
	define( 'AWEIO_VERSION', '2.0.2' );
}
if ( ! defined( 'AWEIO_PLUGIN_DIR' ) ) {
	define( 'AWEIO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'AWEIO_PLUGIN_URL' ) ) {
	define( 'AWEIO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

/**
 * Seed non-destructive default options on plugin activation.
 */
function aweio_activate_plugin() {
	$defaults = array(
		'aweio_quality'                  => 85,
		'aweio_format'                   => 'webp',
		'aweio_max_width'                => 0,
		'aweio_auto_optimize'            => true,
		'aweio_backup_original'          => true,
		'aweio_total_space_saved'        => 0,
		'aweio_delete_data_on_uninstall' => false,
	);

	foreach ( $defaults as $option_name => $default_value ) {
		add_option( $option_name, $default_value, '', 'no' );
	}
}
register_activation_hook( __FILE__, 'aweio_activate_plugin' );

/**
 * The core plugin class.
 */
final class AWEIO_Plugin {

	/**
	 * Instance of this class.
	 *
	 * @var AWEIO_Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Initialize the plugin.
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->define_hooks();
	}

	/**
	 * Return an instance of this class.
	 *
	 * @return AWEIO_Plugin A single instance of this class.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Determine whether the optimization engine needs to load on this request.
	 * Ensures zero class loads, hooks, and DB queries on normal frontend visits.
	 *
	 * @return bool
	 */
	private function should_load_optimizer() {
		if ( is_admin() ) {
			return true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;
		}
		return false;
	}

	/**
	 * Load only the dependencies required for the current request context.
	 */
	private function load_dependencies() {
		if ( $this->should_load_optimizer() ) {
			require_once AWEIO_PLUGIN_DIR . 'includes/class-aweio-optimizer.php';
		}

		if ( is_admin() ) {
			require_once AWEIO_PLUGIN_DIR . 'includes/class-aweio-bulk-process.php';
			require_once AWEIO_PLUGIN_DIR . 'includes/class-aweio-dashboard.php';
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once AWEIO_PLUGIN_DIR . 'includes/class-aweio-cli.php';
		}
	}

	/**
	 * Register hooks scoped strictly to non-frontend contexts.
	 */
	private function define_hooks() {
		if ( is_admin() ) {
			add_filter( 'plugin_row_meta', array( $this, 'open_plugin_links_in_new_tab' ), 10, 2 );

			$bulk_process = new AWEIO_Bulk_Process();
			$bulk_process->init();

			$dashboard = new AWEIO_Dashboard();
			$dashboard->init();
		}

		if ( $this->should_load_optimizer() ) {
			$optimizer = new AWEIO_Optimizer();
			add_filter( 'wp_generate_attachment_metadata', array( $optimizer, 'auto_optimize_upload' ), 10, 3 );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) && class_exists( 'AWEIO_CLI' ) ) {
			WP_CLI::add_command( 'aweio', 'AWEIO_CLI' );
		}
	}

	/**
	 * Open Author and Visit plugin site links in a new browser tab on plugins.php.
	 *
	 * @param array  $links Existing plugin row meta links.
	 * @param string $file  Current plugin basename.
	 * @return array
	 */
	public function open_plugin_links_in_new_tab( $links, $file ) {
		if ( plugin_basename( __FILE__ ) !== $file || ! is_array( $links ) ) {
			return $links;
		}

		foreach ( $links as $index => $link ) {
			if ( is_string( $link ) && false !== strpos( $link, '<a ' ) && false === strpos( $link, 'target=' ) ) {
				$links[ $index ] = str_replace( '<a ', '<a target="_blank" rel="noopener noreferrer" ', $link );
			}
		}

		return $links;
	}
}

/**
 * Begins execution of the plugin.
 */
function aweio_run_plugin() {
	AWEIO_Plugin::get_instance();
}
add_action( 'plugins_loaded', 'aweio_run_plugin' );
