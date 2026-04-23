<?php

class Flutterflow_Order_Notifier_Test extends WP_UnitTestCase
{
    public function test_missing_token_creates_failure_log(): void
    {
        Flutterflow_Push_Failure_Logger::create_table();
        $logger = new Flutterflow_Push_Failure_Logger();
        $fcm = new Flutterflow_Push_FCM_Service($logger);
        $notifier = new Flutterflow_Order_Notifier($fcm, $logger);

        $user_id = self::factory()->user->create();
        $reflection = new ReflectionClass($notifier);
        $method = $reflection->getMethod('notify_customer');
        $method->setAccessible(true);
        $result = $method->invoke($notifier, $user_id, 999, 'Title', 'Message', 'unit_test');

        $rows = $logger->get_recent_failures(1);
        $this->assertNotEmpty($rows);
        $this->assertFalse($result);
        $this->assertSame('missing_device_token', $rows[0]['error_code']);
    }

    public function test_notify_customer_returns_true_when_send_succeeds(): void
    {
        Flutterflow_Push_Failure_Logger::create_table();
        $logger = new Flutterflow_Push_Failure_Logger();
        $fcm = new Flutterflow_Test_FCM_Service_Success($logger);
        $notifier = new Flutterflow_Order_Notifier($fcm, $logger);

        $user_id = self::factory()->user->create();
        update_user_meta($user_id, 'flutterflow_device_token', 'test-token');

        $reflection = new ReflectionClass($notifier);
        $method = $reflection->getMethod('notify_customer');
        $method->setAccessible(true);
        $result = $method->invoke($notifier, $user_id, 1001, 'Title', 'Message', 'unit_test');

        $this->assertTrue($result);
    }
}

class Flutterflow_Test_FCM_Service_Success extends Flutterflow_Push_FCM_Service
{
    public function send_to_token(string $device_token, string $title, string $message, array $meta = []): array
    {
        return ['success' => true, 'response' => []];
    }
}
