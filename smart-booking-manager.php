<?php
/**
 * Plugin Name: Smart Booking Manager
 * Description: Sistema universal de reservas para WordPress con servicios, profesionales, sedes, horarios, correo, WhatsApp, webhooks y gestión de citas.
 * Version: 1.4.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Camilo Rincon
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: smart-booking-manager
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'SBM_VERSION', '1.4.0' );
define( 'SBM_FILE', __FILE__ );
define( 'SBM_DIR', plugin_dir_path( __FILE__ ) );
define( 'SBM_URL', plugin_dir_url( __FILE__ ) );

require_once SBM_DIR . 'includes/class-sbm-utils.php';
require_once SBM_DIR . 'includes/class-sbm-install.php';
require_once SBM_DIR . 'includes/class-sbm-entities.php';
require_once SBM_DIR . 'includes/class-sbm-availability.php';
require_once SBM_DIR . 'includes/class-sbm-mailer.php';
require_once SBM_DIR . 'includes/class-sbm-notifications.php';
require_once SBM_DIR . 'includes/class-sbm-rest.php';
require_once SBM_DIR . 'includes/class-sbm-shortcodes.php';
require_once SBM_DIR . 'includes/class-sbm-admin.php';

register_activation_hook( __FILE__, array( 'SBM_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SBM_Install', 'deactivate' ) );

final class Smart_Booking_Manager {
    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) { self::$instance = new self(); }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
        add_action( 'plugins_loaded', array( 'SBM_Install', 'maybe_upgrade' ), 5 );
        add_action( 'init', array( 'SBM_Entities', 'register' ) );
        add_action( 'init', array( 'SBM_Shortcodes', 'register' ) );
        add_action( 'rest_api_init', array( 'SBM_REST', 'register_routes' ) );
        add_action( 'admin_menu', array( 'SBM_Admin', 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( 'SBM_Admin', 'assets' ) );
        add_action( 'wp_enqueue_scripts', array( 'SBM_Shortcodes', 'assets' ) );
        add_action( 'add_meta_boxes', array( 'SBM_Entities', 'meta_boxes' ) );
        add_action( 'save_post', array( 'SBM_Entities', 'save_meta' ), 10, 2 );
        add_action( 'transition_post_status', array( $this, 'entity_status_changed' ), 10, 3 );
        add_action( 'before_delete_post', array( 'SBM_Entities', 'invalidate_cache' ) );
        add_action( 'admin_notices', array( 'SBM_Admin', 'setup_notice' ) );
        add_action( 'admin_notices', array( 'SBM_Admin', 'database_notice' ) );
        add_action( 'sbm_process_reminders', array( 'SBM_Notifications', 'process_reminders' ) );
        add_action( 'sbm_dispatch_booking_event', array( 'SBM_Notifications', 'process_queued_event' ), 10, 2 );
        add_action( 'template_redirect', array( 'SBM_Shortcodes', 'handle_public_action' ) );
        add_filter( 'cron_schedules', array( 'SBM_Install', 'cron_schedules' ) );
    }

    public function entity_status_changed( $new_status, $old_status, $post ) {
        if ( $new_status !== $old_status && $post instanceof WP_Post && in_array( $post->post_type, array( 'sbm_service', 'sbm_staff', 'sbm_location' ), true ) ) {
            SBM_Entities::invalidate_cache( $post->ID );
        }
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'smart-booking-manager', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
    }
}

Smart_Booking_Manager::instance();
