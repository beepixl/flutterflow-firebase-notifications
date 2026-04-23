=== Flutterflow Firebase Notification ===
Contributors: beepixl
Tags: woocommerce, firebase, fcm, push notifications, flutterflow
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Bridge WooCommerce orders with Firebase Cloud Messaging for FlutterFlow apps. Store device tokens, send order push notifications, and review failed deliveries.

== Description ==

Flutterflow Firebase Notification helps connect WooCommerce order events to Firebase Cloud Messaging (FCM) notifications consumed by FlutterFlow mobile apps.

Features:

* Save/update user device tokens using a REST endpoint.
* Send push notifications when orders are created.
* Send push notifications when order status changes.
* Send admin test notifications to verify FCM setup.
* Log failed push attempts with detailed error data.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install via plugin ZIP in WordPress admin.
2. Activate the plugin.
3. Go to `WP Admin -> Flutterflow Push`.
4. Configure Firebase credentials:
   * Upload a Firebase service account JSON file, or
   * Set Project ID, Client Email, and Private Key manually.
5. Save settings.
6. From your FlutterFlow app/backend, call the token endpoint to store each user token.

== Frequently Asked Questions ==

= How are users identified when sending order pushes? =

The plugin uses WooCommerce order user ID first. If missing, it attempts to match the billing email to a WordPress user.

= Where is the device token stored? =

In user meta key: `flutterflow_device_token`.

= What happens if sending fails? =

Failures are logged and visible in `WP Admin -> Flutterflow Push -> Recent Failed Notifications`.

== Changelog ==

= 1.0.0 =
* Initial release.
* Token API endpoint for FlutterFlow integration.
* WooCommerce order created and status changed notification triggers.
* Admin test notification endpoint.
* Failure logging dashboard and database table.

