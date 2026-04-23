<?php

class Flutterflow_Failure_Logger_Test extends WP_UnitTestCase
{
    public function test_failure_is_logged(): void
    {
        Flutterflow_Push_Failure_Logger::create_table();
        $logger = new Flutterflow_Push_Failure_Logger();

        $logger->log_failure([
            'user_id' => 1,
            'order_id' => 123,
            'device_token' => 'bad-token',
            'message_title' => 'Order update',
            'message_body' => 'Body',
            'http_status' => 400,
            'error_code' => 'INVALID_ARGUMENT',
            'error_message' => 'Invalid token',
            'payload' => ['x' => 'y'],
        ]);

        $rows = $logger->get_recent_failures(1);

        $this->assertNotEmpty($rows);
        $this->assertSame('INVALID_ARGUMENT', $rows[0]['error_code']);
    }
}
