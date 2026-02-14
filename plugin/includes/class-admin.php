<?php
/**
 * Admin UI — menu pages, WP_List_Table, settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Falcon_Admin {

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register_menu' ] );
        if ( is_multisite() ) {
            add_action( 'network_admin_menu', [ $this, 'register_network_menu' ] );
        }
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_init', [ $this, 'handle_settings_save' ] );
    }

    public function register_menu(): void {
        add_menu_page(
            __( 'FalconDebugger', 'falcon-debugger' ),
            __( 'FalconDebugger', 'falcon-debugger' ),
            'manage_options',
            'falcon-debugger',
            [ $this, 'render_feedback_list' ],
            'dashicons-bug',
            80
        );

        add_submenu_page(
            'falcon-debugger',
            __( 'Feedback', 'falcon-debugger' ),
            __( 'Feedback', 'falcon-debugger' ),
            'manage_options',
            'falcon-debugger',
            [ $this, 'render_feedback_list' ]
        );

        add_submenu_page(
            'falcon-debugger',
            __( 'Settings', 'falcon-debugger' ),
            __( 'Settings', 'falcon-debugger' ),
            'manage_options',
            'falcon-settings',
            [ $this, 'render_settings' ]
        );
    }

    public function register_network_menu(): void {
        add_menu_page(
            __( 'FalconDebugger', 'falcon-debugger' ),
            __( 'FalconDebugger', 'falcon-debugger' ),
            'manage_network',
            'falcon-debugger-network',
            [ $this, 'render_feedback_list' ],
            'dashicons-bug',
            80
        );
    }

    public function enqueue_assets( string $hook ): void {
        if ( ! str_contains( $hook, 'falcon' ) ) {
            return;
        }

        wp_enqueue_style(
            'falcon-admin',
            FALCON_PLUGIN_URL . 'admin/css/admin.css',
            [],
            FALCON_VERSION
        );

        wp_enqueue_script(
            'falcon-admin',
            FALCON_PLUGIN_URL . 'admin/js/admin.js',
            [],
            FALCON_VERSION,
            true
        );
    }

    /**
     * Render feedback list page — detail view or list.
     */
    public function render_feedback_list(): void {
        $feedback_id = isset( $_GET['feedback_id'] ) ? absint( $_GET['feedback_id'] ) : 0;

        if ( $feedback_id ) {
            include FALCON_PLUGIN_DIR . 'admin/views/feedback-detail.php';
        } else {
            include FALCON_PLUGIN_DIR . 'admin/views/feedback-list.php';
        }
    }

    public function render_settings(): void {
        include FALCON_PLUGIN_DIR . 'admin/views/settings.php';
    }

    /**
     * Handle settings form submission.
     */
    public function handle_settings_save(): void {
        if ( ! isset( $_POST['falcon_settings_nonce'] ) ) {
            return;
        }

        if ( ! wp_verify_nonce( wp_unslash( $_POST['falcon_settings_nonce'] ), 'falcon_save_settings' ) ) {
            return;
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Regenerate API key.
        if ( isset( $_POST['falcon_regenerate_key'] ) ) {
            $new_key = Falcon_Security::generate_api_key();
            // User-specific transient to prevent other admins from reading the key.
            set_transient( 'falcon_new_api_key_' . get_current_user_id(), $new_key, 60 );
            wp_safe_redirect( add_query_arg( 'falcon_key_generated', '1', wp_get_referer() ) );
            exit;
        }

        // Save settings.
        if ( isset( $_POST['falcon_rate_limit'] ) ) {
            Falcon_Security::set_rate_limit( absint( $_POST['falcon_rate_limit'] ) );
        }

        if ( isset( $_POST['falcon_ip_whitelist'] ) ) {
            Falcon_Security::set_ip_whitelist( wp_unslash( $_POST['falcon_ip_whitelist'] ) );
        }

        if ( isset( $_POST['falcon_widget_roles'] ) && is_array( $_POST['falcon_widget_roles'] ) ) {
            $roles = array_map( 'sanitize_text_field', wp_unslash( $_POST['falcon_widget_roles'] ) );
            update_option( 'falcon_widget_roles', $roles );
        }

        $floating = isset( $_POST['falcon_widget_floating'] ) ? '1' : '0';
        update_option( 'falcon_widget_floating', $floating );

        wp_safe_redirect( add_query_arg( 'falcon_saved', '1', wp_get_referer() ) );
        exit;
    }
}

/**
 * WP_List_Table for feedback items.
 * Only load in admin context.
 */
if ( is_admin() && ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class Falcon_Feedback_List_Table extends WP_List_Table {

    public function __construct() {
        parent::__construct( [
            'singular' => 'feedback',
            'plural'   => 'feedbacks',
            'ajax'     => false,
        ] );
    }

    public function get_columns(): array {
        return [
            'cb'       => '<input type="checkbox" />',
            'title'    => __( 'Title', 'falcon-debugger' ),
            'type'     => __( 'Type', 'falcon-debugger' ),
            'priority' => __( 'Priority', 'falcon-debugger' ),
            'status'   => __( 'Status', 'falcon-debugger' ),
            'site'     => __( 'Site', 'falcon-debugger' ),
            'language' => __( 'Language', 'falcon-debugger' ),
            'pr_url'   => __( 'PR', 'falcon-debugger' ),
            'date'     => __( 'Date', 'falcon-debugger' ),
        ];
    }

    public function get_sortable_columns(): array {
        return [
            'title' => [ 'title', false ],
            'date'  => [ 'date', true ],
        ];
    }

    public function prepare_items(): void {
        $per_page = 20;
        $cpt      = Falcon_Debugger::instance()->get_cpt();

        // No switch_to_blog needed here — $cpt->query() handles it internally.

        $args = [
            'per_page' => $per_page,
            'page'     => $this->get_pagenum(),
        ];

        // Filters.
        if ( ! empty( $_GET['falcon_status'] ) ) {
            $args['status'] = sanitize_text_field( wp_unslash( $_GET['falcon_status'] ) );
        }
        if ( ! empty( $_GET['falcon_type'] ) ) {
            $args['type'] = sanitize_text_field( wp_unslash( $_GET['falcon_type'] ) );
        }
        if ( ! empty( $_GET['falcon_priority'] ) ) {
            $args['priority'] = sanitize_text_field( wp_unslash( $_GET['falcon_priority'] ) );
        }

        $result = $cpt->query( $args );

        $this->items = $result['items'];
        $this->set_pagination_args( [
            'total_items' => $result['total'],
            'per_page'    => $per_page,
            'total_pages' => $result['total_pages'],
        ] );
    }

    public function column_cb( $item ): string {
        return '<input type="checkbox" name="feedback_ids[]" value="' . esc_attr( $item['id'] ) . '" />';
    }

    public function column_title( $item ): string {
        $url = add_query_arg( [
            'page'        => 'falcon-debugger',
            'feedback_id' => $item['id'],
        ], admin_url( 'admin.php' ) );

        return '<a href="' . esc_url( $url ) . '"><strong>' . esc_html( $item['title'] ) . '</strong></a>';
    }

    public function column_type( $item ): string {
        $labels = [
            'bug'     => __( 'Bug', 'falcon-debugger' ),
            'feature' => __( 'Feature', 'falcon-debugger' ),
        ];
        return $labels[ $item['type'] ] ?? esc_html( $item['type'] );
    }

    public function column_priority( $item ): string {
        $classes = [
            'critical' => 'falcon-priority-critical',
            'high'     => 'falcon-priority-high',
            'medium'   => 'falcon-priority-medium',
            'low'      => 'falcon-priority-low',
        ];
        $class = $classes[ $item['priority'] ] ?? '';
        return '<span class="falcon-priority ' . esc_attr( $class ) . '">' . esc_html( ucfirst( $item['priority'] ) ) . '</span>';
    }

    public function column_status( $item ): string {
        $labels = [
            'new'         => __( 'New', 'falcon-debugger' ),
            'in_progress' => __( 'In Progress', 'falcon-debugger' ),
            'resolved'    => __( 'Resolved', 'falcon-debugger' ),
            'declined'    => __( 'Declined', 'falcon-debugger' ),
            'needs_info'  => __( 'Needs Info', 'falcon-debugger' ),
        ];
        return '<span class="falcon-status falcon-status-' . esc_attr( $item['status'] ) . '">' . ( $labels[ $item['status'] ] ?? esc_html( $item['status'] ) ) . '</span>';
    }

    public function column_site( $item ): string {
        return esc_html( $item['site_name'] ?: '—' );
    }

    public function column_language( $item ): string {
        return esc_html( $item['language'] ?: '—' );
    }

    public function column_pr_url( $item ): string {
        if ( empty( $item['pr_url'] ) ) {
            return '—';
        }
        return '<a href="' . esc_url( $item['pr_url'] ) . '" target="_blank" rel="noopener">PR ↗</a>';
    }

    public function column_date( $item ): string {
        return esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $item['created_at'] ) ) );
    }

    protected function extra_tablenav( $which ): void {
        if ( $which !== 'top' ) {
            return;
        }
        ?>
        <div class="alignleft actions">
            <select name="falcon_status">
                <option value=""><?php esc_html_e( 'All Statuses', 'falcon-debugger' ); ?></option>
                <?php foreach ( [ 'new', 'in_progress', 'resolved', 'declined', 'needs_info' ] as $s ) : ?>
                    <option value="<?php echo esc_attr( $s ); ?>" <?php selected( $_GET['falcon_status'] ?? '', $s ); ?>>
                        <?php echo esc_html( ucfirst( str_replace( '_', ' ', $s ) ) ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <select name="falcon_type">
                <option value=""><?php esc_html_e( 'All Types', 'falcon-debugger' ); ?></option>
                <option value="bug" <?php selected( $_GET['falcon_type'] ?? '', 'bug' ); ?>><?php esc_html_e( 'Bug', 'falcon-debugger' ); ?></option>
                <option value="feature" <?php selected( $_GET['falcon_type'] ?? '', 'feature' ); ?>><?php esc_html_e( 'Feature', 'falcon-debugger' ); ?></option>
            </select>
            <select name="falcon_priority">
                <option value=""><?php esc_html_e( 'All Priorities', 'falcon-debugger' ); ?></option>
                <?php foreach ( [ 'low', 'medium', 'high', 'critical' ] as $p ) : ?>
                    <option value="<?php echo esc_attr( $p ); ?>" <?php selected( $_GET['falcon_priority'] ?? '', $p ); ?>>
                        <?php echo esc_html( ucfirst( $p ) ); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php submit_button( __( 'Filter', 'falcon-debugger' ), '', 'filter_action', false ); ?>
        </div>
        <?php
    }

    public function column_default( $item, $column_name ): string {
        return esc_html( $item[ $column_name ] ?? '' );
    }
}
