<?php

class Flutterflow_Push_API_Test extends WP_UnitTestCase
{
    public function test_save_token_requires_login(): void
    {
        $request = new WP_REST_Request('POST', '/flutterflow-push/v1/token');
        $request->set_param('device_token', 'abc123');
        $response = rest_do_request($request);

        $this->assertContains($response->get_status(), [401, 403]);
    }

    public function test_save_token_updates_user_meta(): void
    {
        $user_id = self::factory()->user->create();
        wp_set_current_user($user_id);

        $request = new WP_REST_Request('POST', '/flutterflow-push/v1/token');
        $request->set_param('device_token', 'test-device-token');
        $response = rest_do_request($request);

        $this->assertSame(200, $response->get_status());
        $this->assertSame('test-device-token', get_user_meta($user_id, 'flutterflow_device_token', true));
    }
}
