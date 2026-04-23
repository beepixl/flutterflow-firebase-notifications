<?php
/**
 * Plugin Name: Flutterflow Firebase Notification
 * Description: Custom API and WooCommerce push notifications through Firebase Cloud Messaging.
 * Version: 1.0.0
 * Author: BEEPIXL
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: flutterflow-firebase-notification
 * Domain Path: /languages
 */

if (! defined('ABSPATH')) {
    exit;
}

define('FLUTTERFLOW_PUSH_VERSION', '1.0.0');
define('FLUTTERFLOW_PUSH_DIR', plugin_dir_path(__FILE__));
define('FLUTTERFLOW_PUSH_URL', plugin_dir_url(__FILE__));

require_once FLUTTERFLOW_PUSH_DIR . 'includes/class-failure-logger.php';
require_once FLUTTERFLOW_PUSH_DIR . 'includes/class-fcm-service.php';
require_once FLUTTERFLOW_PUSH_DIR . 'includes/class-push-api.php';
require_once FLUTTERFLOW_PUSH_DIR . 'includes/class-order-notifier.php';
require_once FLUTTERFLOW_PUSH_DIR . 'includes/class-user-profile.php';
require_once FLUTTERFLOW_PUSH_DIR . 'admin/class-settings-page.php';

register_activation_hook(__FILE__, static function (): void {
    Flutterflow_Push_Failure_Logger::create_table();
});

add_action('plugins_loaded', static function (): void {
    $failure_logger = new Flutterflow_Push_Failure_Logger();
    $fcm_service = new Flutterflow_Push_FCM_Service($failure_logger);

    $push_api = new Flutterflow_Push_API($fcm_service, $failure_logger);
    $push_api->register();

    if (class_exists('WooCommerce')) {
        $order_notifier = new Flutterflow_Order_Notifier($fcm_service, $failure_logger);
        $order_notifier->register();
    }

    $user_profile = new Flutterflow_Push_User_Profile();
    $user_profile->register();

    $settings_page = new Flutterflow_Push_Settings_Page($fcm_service, $failure_logger);
    $settings_page->register();
});
