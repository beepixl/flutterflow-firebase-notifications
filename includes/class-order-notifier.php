<?php

if (! defined('ABSPATH')) {
    exit;
}

class Flutterflow_Order_Notifier
{
    private Flutterflow_Push_FCM_Service $fcm_service;
    private Flutterflow_Push_Failure_Logger $failure_logger;

    public function __construct(
        Flutterflow_Push_FCM_Service $fcm_service,
        Flutterflow_Push_Failure_Logger $failure_logger
    ) {
        $this->fcm_service = $fcm_service;
        $this->failure_logger = $failure_logger;
    }

    public function register(): void
    {
        add_action('woocommerce_new_order', [$this, 'handle_order_created'], 20, 1);
        add_action('woocommerce_checkout_order_processed', [$this, 'handle_order_created'], 20, 1);
        add_action('woocommerce_order_status_changed', [$this, 'handle_status_changed'], 20, 4);
    }

    public function handle_order_created(int $order_id): void
    {
        $order = wc_get_order($order_id);
        if (! $order instanceof WC_Order) {
            return;
        }

        if ($order->get_meta('_flutterflow_order_created_push_sent') === 'yes') {
            return;
        }

        $sent = $this->notify_customer(
            $this->resolve_user_id($order),
            $order_id,
            'Order Placed',
            sprintf('Your order #%d has been placed successfully.', $order_id),
            'order_created'
        );

        if ($sent) {
            $order->update_meta_data('_flutterflow_order_created_push_sent', 'yes');
            $order->save();
        }
    }

    public function handle_status_changed(int $order_id, string $old_status, string $new_status, WC_Order $order): void
    {
        $title = 'Order Status Updated';
        $message = sprintf(
            'Your order #%d status changed from %s to %s.',
            $order_id,
            ucfirst($old_status),
            ucfirst($new_status)
        );

        $this->notify_customer(
            $this->resolve_user_id($order),
            $order_id,
            $title,
            $message,
            'order_status_changed'
        );
    }

    private function notify_customer(int $user_id, int $order_id, string $title, string $message, string $trigger): bool
    {
        if ($user_id <= 0) {
            $this->failure_logger->log_failure([
                'user_id' => null,
                'order_id' => $order_id,
                'device_token' => '',
                'message_title' => $title,
                'message_body' => $message,
                'http_status' => 0,
                'error_code' => 'missing_customer_user',
                'error_message' => 'Could not resolve a customer user for this order.',
            ]);
            return false;
        }

        $token = (string) get_user_meta($user_id, 'flutterflow_device_token', true);
        if ($token === '') {
            $this->failure_logger->log_failure([
                'user_id' => $user_id,
                'order_id' => $order_id,
                'device_token' => '',
                'message_title' => $title,
                'message_body' => $message,
                'http_status' => 0,
                'error_code' => 'missing_device_token',
                'error_message' => 'No device token found for user.',
            ]);
            return false;
        }

        $result = $this->fcm_service->send_to_token($token, $title, $message, [
            'trigger' => $trigger,
            'order_id' => (string) $order_id,
            'user_id' => (string) $user_id,
        ]);

        return (bool) ($result['success'] ?? false);
    }

    private function resolve_user_id(WC_Order $order): int
    {
        $user_id = (int) $order->get_user_id();
        if ($user_id > 0) {
            return $user_id;
        }

        $billing_email = (string) $order->get_billing_email();
        if ($billing_email === '') {
            return 0;
        }

        $user = get_user_by('email', $billing_email);
        return $user instanceof WP_User ? (int) $user->ID : 0;
    }
}
