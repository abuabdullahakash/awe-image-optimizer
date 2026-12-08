<?php
/**
 * Plugin Name:       AWE Image Optimizer
 * Plugin URI:        https://github.com/abuabdullahakash/awe-image-optimizer
 * Description:       Optimizes existing and newly uploaded media library images to WebP format for free using native WordPress server resources.
 * Version:           1.1.0
 * Author:            Abu Abdullah Akash
 * Author URI:        https://www.linkedin.com/in/akash-wpexpert
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       awe-image-optimizer
 * Requires at least: 5.8
 * Tested up to:      7.1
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
	define( 'AWEIO_VERSION', '1.1.0' );
}
if ( ! defined( 'AWEIO_PLUGIN_DIR' ) ) {
	define( 'AWEIO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'AWEIO_PLUGIN_URL' ) ) {
	define( 'AWEIO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

/**
 * The core plugin class.
 */
final class AWEIO_Plugin {

	/**
	 * Instance of this class.
	 *
	 * @var object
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
	 * @return object A single instance of this class.
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Load the required dependencies for this plugin.
	 */
	private function load_dependencies() {
		require_once AWEIO_PLUGIN_DIR . 'includes/class-aweio-optimizer.php';
		require_once AWEIO_PLUGIN_DIR . 'includes/class-aweio-bulk-process.php';
		require_once AWEIO_PLUGIN_DIR . 'includes/class-aweio-dashboard.php';
	}

	/**
	 * Register all hooks for the plugin.
	 */
	private function define_hooks() {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		// Initialize the bulk process handler.
		if ( is_admin() ) {
			$bulk_process = new AWEIO_Bulk_Process();
			$bulk_process->init();

			$dashboard = new AWEIO_Dashboard();
			$dashboard->init();
		}

		// Initialize auto-optimizer hook on uploads.
		$optimizer = new AWEIO_Optimizer();
		add_filter( 'wp_generate_attachment_metadata', array( $optimizer, 'auto_optimize_upload' ), 10, 3 );
	}

	/**
	 * Load the plugin text domain for translation.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'awe-image-optimizer', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
}

/**
 * Begins execution of the plugin.
 */
function aweio_run_plugin() {
	AWEIO_Plugin::get_instance();
}
add_action( 'plugins_loaded', 'aweio_run_plugin' );
