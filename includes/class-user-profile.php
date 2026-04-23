<?php

if (! defined('ABSPATH')) {
    exit;
}

class Flutterflow_Push_User_Profile
{
    public function register(): void
    {
        add_action('show_user_profile', [$this, 'render_token_field']);
        add_action('edit_user_profile', [$this, 'render_token_field']);
    }

    public function render_token_field(WP_User $user): void
    {
        $token = (string) get_user_meta($user->ID, 'flutterflow_device_token', true);
        ?>
        <h2>Flutterflow Firebase Notifications</h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="flutterflow_device_token">Firebase Token</label></th>
                <td>
                    <textarea
                        id="flutterflow_device_token"
                        class="large-text code"
                        rows="3"
                        readonly
                    ><?php echo esc_textarea($token); ?></textarea>
                    <p class="description">Saved from the Flutterflow token API endpoint.</p>
                </td>
            </tr>
        </table>
        <?php
    }
}
