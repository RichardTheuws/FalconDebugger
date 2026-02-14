<?php
/**
 * Frontend feedback widget — admin bar item + floating button + modal.
 * Submits via admin-ajax.php with nonce (not REST API).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Falcon_Widget {

    public function __construct() {
        add_action( 'admin_bar_menu', [ $this, 'add_admin_bar_item' ], 100 );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'wp_footer', [ $this, 'render_modal' ] );
        add_action( 'admin_footer', [ $this, 'render_modal' ] );
        add_action( 'wp_ajax_falcon_submit_feedback', [ $this, 'handle_submit' ] );
    }

    /**
     * Check if the current user can see the widget.
     */
    private function user_can_report(): bool {
        if ( ! is_user_logged_in() ) {
            return false;
        }

        $allowed_roles = get_option( 'falcon_widget_roles', [ 'administrator' ] );
        $user          = wp_get_current_user();

        return ! empty( array_intersect( $user->roles, (array) $allowed_roles ) );
    }

    /**
     * Add "Report Bug" to the admin bar.
     */
    public function add_admin_bar_item( WP_Admin_Bar $admin_bar ): void {
        if ( ! $this->user_can_report() ) {
            return;
        }

        $admin_bar->add_node( [
            'id'    => 'falcon-report-bug',
            'title' => '<span class="ab-icon dashicons dashicons-bug"></span>' . __( 'Report Bug', 'falcon-debugger' ),
            'href'  => '#',
            'meta'  => [
                'onclick' => 'document.getElementById("falcon-modal").classList.add("falcon-modal-open"); return false;',
                'title'   => __( 'Report a bug or request a feature (Ctrl+Shift+F)', 'falcon-debugger' ),
            ],
        ] );
    }

    /**
     * Enqueue widget assets.
     */
    public function enqueue_assets(): void {
        if ( ! $this->user_can_report() ) {
            return;
        }

        wp_enqueue_style(
            'falcon-widget',
            FALCON_PLUGIN_URL . 'public/css/widget.css',
            [ 'dashicons' ],
            FALCON_VERSION
        );

        wp_enqueue_script(
            'falcon-widget',
            FALCON_PLUGIN_URL . 'public/js/widget.js',
            [],
            FALCON_VERSION,
            true
        );

        // Gather auto-capture data.
        $lang_data = Falcon_Debugger::get_language_data();

        wp_localize_script( 'falcon-widget', 'falconWidget', [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( 'falcon_submit_feedback' ),
            'wpVersion' => get_bloginfo( 'version' ),
            'blogId'    => get_current_blog_id(),
            'siteUrl'   => get_site_url(),
            'siteName'  => get_bloginfo( 'name' ),
            'locale'    => $lang_data['locale'],
            'language'  => $lang_data['language'],
            'transGroup' => $lang_data['translation_group'],
            'langPlugin' => $lang_data['plugin'],
            'floating'  => get_option( 'falcon_widget_floating', '0' ),
            'i18n'      => [
                'title'       => __( 'Report Feedback', 'falcon-debugger' ),
                'typeLabel'   => __( 'Type', 'falcon-debugger' ),
                'bug'         => __( 'Bug', 'falcon-debugger' ),
                'feature'     => __( 'Feature Request', 'falcon-debugger' ),
                'priority'    => __( 'Priority', 'falcon-debugger' ),
                'low'         => __( 'Low', 'falcon-debugger' ),
                'medium'      => __( 'Medium', 'falcon-debugger' ),
                'high'        => __( 'High', 'falcon-debugger' ),
                'critical'    => __( 'Critical', 'falcon-debugger' ),
                'titleLabel'  => __( 'Title', 'falcon-debugger' ),
                'description' => __( 'Description', 'falcon-debugger' ),
                'submit'      => __( 'Submit', 'falcon-debugger' ),
                'cancel'      => __( 'Cancel', 'falcon-debugger' ),
                'success'     => __( 'Feedback submitted! Thank you.', 'falcon-debugger' ),
                'error'       => __( 'Failed to submit feedback. Please try again.', 'falcon-debugger' ),
                'sending'     => __( 'Sending...', 'falcon-debugger' ),
            ],
        ] );
    }

    /**
     * Render the modal HTML in the footer.
     */
    public function render_modal(): void {
        if ( ! $this->user_can_report() ) {
            return;
        }
        ?>
        <div id="falcon-modal" class="falcon-modal" role="dialog" aria-modal="true" aria-labelledby="falcon-modal-title">
            <div class="falcon-modal-backdrop"></div>
            <div class="falcon-modal-content">
                <div class="falcon-modal-header">
                    <h2 id="falcon-modal-title"></h2>
                    <button type="button" class="falcon-modal-close" aria-label="<?php esc_attr_e( 'Close', 'falcon-debugger' ); ?>">&times;</button>
                </div>
                <form id="falcon-feedback-form" class="falcon-modal-body">
                    <div class="falcon-field">
                        <label id="falcon-label-type"></label>
                        <div class="falcon-radio-group">
                            <label><input type="radio" name="falcon_type" value="bug" checked> <span id="falcon-opt-bug"></span></label>
                            <label><input type="radio" name="falcon_type" value="feature"> <span id="falcon-opt-feature"></span></label>
                        </div>
                    </div>
                    <div class="falcon-field">
                        <label for="falcon-priority" id="falcon-label-priority"></label>
                        <select id="falcon-priority" name="falcon_priority">
                            <option value="low" id="falcon-opt-low"></option>
                            <option value="medium" selected id="falcon-opt-medium"></option>
                            <option value="high" id="falcon-opt-high"></option>
                            <option value="critical" id="falcon-opt-critical"></option>
                        </select>
                    </div>
                    <div class="falcon-field">
                        <label for="falcon-title" id="falcon-label-title"></label>
                        <input type="text" id="falcon-title" name="falcon_title" required>
                    </div>
                    <div class="falcon-field">
                        <label for="falcon-description" id="falcon-label-description"></label>
                        <textarea id="falcon-description" name="falcon_description" rows="4"></textarea>
                    </div>
                    <div class="falcon-modal-footer">
                        <button type="button" class="falcon-btn falcon-btn-secondary falcon-modal-cancel"></button>
                        <button type="submit" class="falcon-btn falcon-btn-primary falcon-modal-submit"></button>
                    </div>
                </form>
                <div id="falcon-success-msg" class="falcon-success" style="display:none;" role="status" aria-live="polite"></div>
            </div>
        </div>

        <?php if ( get_option( 'falcon_widget_floating', '0' ) === '1' ) : ?>
            <button id="falcon-floating-btn" class="falcon-floating-btn" title="<?php esc_attr_e( 'Report Bug (Ctrl+Shift+F)', 'falcon-debugger' ); ?>" aria-label="<?php esc_attr_e( 'Report Bug', 'falcon-debugger' ); ?>">
                <span class="dashicons dashicons-bug"></span>
            </button>
        <?php endif; ?>
        <?php
    }

    /**
     * Handle AJAX form submission.
     */
    public function handle_submit(): void {
        check_ajax_referer( 'falcon_submit_feedback', 'nonce' );

        if ( ! $this->user_can_report() ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'falcon-debugger' ) ], 403 );
        }

        $lang_data = Falcon_Debugger::get_language_data();

        $cpt     = Falcon_Debugger::instance()->get_cpt();
        $data    = wp_unslash( $_POST );
        $post_id = $cpt->create( [
            'title'       => sanitize_text_field( $data['falcon_title'] ?? '' ),
            'description' => sanitize_textarea_field( $data['falcon_description'] ?? '' ),
            'type'        => sanitize_text_field( $data['falcon_type'] ?? 'bug' ),
            'priority'    => sanitize_text_field( $data['falcon_priority'] ?? 'medium' ),
            'meta'        => [
                '_falcon_page_url'           => esc_url_raw( $data['falcon_page_url'] ?? '' ),
                '_falcon_user_agent'         => sanitize_text_field( $data['falcon_user_agent'] ?? '' ),
                '_falcon_screen_size'        => sanitize_text_field( $data['falcon_screen_size'] ?? '' ),
                '_falcon_wp_version'         => sanitize_text_field( $data['falcon_wp_version'] ?? '' ),
                '_falcon_blog_id'            => absint( $data['falcon_blog_id'] ?? get_current_blog_id() ),
                '_falcon_site_url'           => esc_url_raw( $data['falcon_site_url'] ?? get_site_url() ),
                '_falcon_site_name'          => sanitize_text_field( $data['falcon_site_name'] ?? get_bloginfo( 'name' ) ),
                '_falcon_locale'             => $lang_data['locale'],
                '_falcon_language'           => $lang_data['language'],
                '_falcon_translation_group'  => $lang_data['translation_group'],
                '_falcon_language_plugin'    => $lang_data['plugin'],
            ],
        ] );

        if ( is_wp_error( $post_id ) ) {
            wp_send_json_error( [ 'message' => $post_id->get_error_message() ], 500 );
        }

        wp_send_json_success( [ 'id' => $post_id ] );
    }
}
