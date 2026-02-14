<?php
/**
 * Settings page — API key, rate limit, IP whitelist, widget config.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$new_key    = get_transient( 'falcon_new_api_key_' . get_current_user_id() );
$saved      = isset( $_GET['falcon_saved'] );
$key_gen    = isset( $_GET['falcon_key_generated'] );
$has_key    = ! empty( get_option( 'falcon_api_key_hash', '' ) );
$rate_limit = Falcon_Security::get_rate_limit();
$whitelist  = Falcon_Security::get_ip_whitelist();
$roles      = get_option( 'falcon_widget_roles', [ 'administrator' ] );
$floating   = get_option( 'falcon_widget_floating', '0' );
$all_roles  = wp_roles()->get_names();

if ( $new_key ) {
    delete_transient( 'falcon_new_api_key_' . get_current_user_id() );
}
?>
<div class="wrap">
    <h1><?php esc_html_e( 'FalconDebugger — Settings', 'falcon-debugger' ); ?></h1>

    <?php if ( $saved ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'falcon-debugger' ); ?></p></div>
    <?php endif; ?>

    <?php if ( $new_key ) : ?>
        <div class="notice notice-warning">
            <p><strong><?php esc_html_e( 'Your new API key (shown once — copy it now):', 'falcon-debugger' ); ?></strong></p>
            <p><code id="falcon-api-key"><?php echo esc_html( $new_key ); ?></code>
                <button type="button" class="button button-small" onclick="navigator.clipboard.writeText(document.getElementById('falcon-api-key').textContent)">
                    <?php esc_html_e( 'Copy', 'falcon-debugger' ); ?>
                </button>
            </p>
        </div>
    <?php endif; ?>

    <form method="post">
        <?php wp_nonce_field( 'falcon_save_settings', 'falcon_settings_nonce' ); ?>

        <h2><?php esc_html_e( 'API Key', 'falcon-debugger' ); ?></h2>
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e( 'Status', 'falcon-debugger' ); ?></th>
                <td>
                    <?php if ( $has_key ) : ?>
                        <span class="dashicons dashicons-yes-alt" style="color: #46b450;"></span>
                        <?php esc_html_e( 'API key configured', 'falcon-debugger' ); ?>
                    <?php else : ?>
                        <span class="dashicons dashicons-warning" style="color: #dc3232;"></span>
                        <?php esc_html_e( 'No API key configured', 'falcon-debugger' ); ?>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Generate Key', 'falcon-debugger' ); ?></th>
                <td>
                    <button type="submit" name="falcon_regenerate_key" class="button button-secondary"
                        <?php echo $has_key ? 'onclick="return confirm(\'' . esc_js( __( 'This will invalidate the current key. Continue?', 'falcon-debugger' ) ) . '\')"' : ''; ?>>
                        <?php echo $has_key ? esc_html__( 'Regenerate API Key', 'falcon-debugger' ) : esc_html__( 'Generate API Key', 'falcon-debugger' ); ?>
                    </button>
                    <p class="description"><?php esc_html_e( 'The key is shown once upon generation. Store it in your agent .env file.', 'falcon-debugger' ); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e( 'Security', 'falcon-debugger' ); ?></h2>
        <table class="form-table">
            <tr>
                <th scope="row"><label for="falcon_rate_limit"><?php esc_html_e( 'Rate Limit (requests/hour)', 'falcon-debugger' ); ?></label></th>
                <td>
                    <input type="number" id="falcon_rate_limit" name="falcon_rate_limit" value="<?php echo esc_attr( $rate_limit ); ?>" min="1" max="1000" class="small-text">
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="falcon_ip_whitelist"><?php esc_html_e( 'IP Whitelist', 'falcon-debugger' ); ?></label></th>
                <td>
                    <textarea id="falcon_ip_whitelist" name="falcon_ip_whitelist" rows="4" cols="40"><?php echo esc_textarea( $whitelist ); ?></textarea>
                    <p class="description"><?php esc_html_e( 'One IP per line. Leave empty to allow all IPs.', 'falcon-debugger' ); ?></p>
                </td>
            </tr>
        </table>

        <h2><?php esc_html_e( 'Widget', 'falcon-debugger' ); ?></h2>
        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e( 'Allowed Roles', 'falcon-debugger' ); ?></th>
                <td>
                    <?php foreach ( $all_roles as $role_slug => $role_name ) : ?>
                        <label>
                            <input type="checkbox" name="falcon_widget_roles[]" value="<?php echo esc_attr( $role_slug ); ?>"
                                <?php checked( in_array( $role_slug, (array) $roles, true ) ); ?>>
                            <?php echo esc_html( translate_user_role( $role_name ) ); ?>
                        </label><br>
                    <?php endforeach; ?>
                    <p class="description"><?php esc_html_e( 'Which roles can see the feedback widget.', 'falcon-debugger' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Floating Button', 'falcon-debugger' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="falcon_widget_floating" value="1" <?php checked( $floating, '1' ); ?>>
                        <?php esc_html_e( 'Show floating "Report Bug" button on the frontend', 'falcon-debugger' ); ?>
                    </label>
                </td>
            </tr>
        </table>

        <?php submit_button(); ?>
    </form>

    <hr>
    <h2><?php esc_html_e( 'Agent Connection Test', 'falcon-debugger' ); ?></h2>
    <p><?php esc_html_e( 'Test the API connection from your agent:', 'falcon-debugger' ); ?></p>
    <pre><code>curl -s <?php echo esc_html( rest_url( 'falcon/v1/health' ) ); ?></code></pre>
    <p><?php esc_html_e( 'Authenticated request:', 'falcon-debugger' ); ?></p>
    <pre><code>curl -s -H "X-Falcon-Key: YOUR_KEY" <?php echo esc_html( rest_url( 'falcon/v1/feedback' ) ); ?></code></pre>
</div>
