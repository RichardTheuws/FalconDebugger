<?php
/**
 * Custom Post Type: falcon_feedback
 *
 * Multisite-aware: feedback is always stored on the main site.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Falcon_CPT {

    public const POST_TYPE = 'falcon_feedback';

    /**
     * All meta keys used by feedback posts.
     */
    public const META_KEYS = [
        '_falcon_type',              // bug | feature
        '_falcon_priority',          // low | medium | high | critical
        '_falcon_status',            // new | in_progress | resolved | declined | needs_info
        '_falcon_page_url',
        '_falcon_user_agent',
        '_falcon_screen_size',
        '_falcon_wp_version',
        '_falcon_blog_id',           // multisite: originating blog
        '_falcon_site_url',
        '_falcon_site_name',
        '_falcon_locale',
        '_falcon_language',
        '_falcon_translation_group',
        '_falcon_language_plugin',
        '_falcon_pr_url',
        '_falcon_agent_response',
        '_falcon_resolved_at',
    ];

    public function __construct() {
        add_action( 'init', [ $this, 'register' ] );
    }

    /**
     * Register CPT on the main site (multisite) or current site (single).
     */
    public function register(): void {
        if ( is_multisite() ) {
            $main = get_main_site_id();
            if ( get_current_blog_id() !== $main ) {
                return; // Only register on main site.
            }
        }

        register_post_type( self::POST_TYPE, [
            'labels' => [
                'name'               => __( 'Feedback', 'falcon-debugger' ),
                'singular_name'      => __( 'Feedback', 'falcon-debugger' ),
                'add_new_item'       => __( 'Add New Feedback', 'falcon-debugger' ),
                'edit_item'          => __( 'Edit Feedback', 'falcon-debugger' ),
                'view_item'          => __( 'View Feedback', 'falcon-debugger' ),
                'search_items'       => __( 'Search Feedback', 'falcon-debugger' ),
                'not_found'          => __( 'No feedback found.', 'falcon-debugger' ),
                'not_found_in_trash' => __( 'No feedback found in Trash.', 'falcon-debugger' ),
            ],
            'public'       => false,
            'show_ui'      => false, // We handle the admin UI ourselves.
            'show_in_rest' => false, // Custom REST routes with API key auth.
            'supports'     => [ 'title', 'editor', 'comments' ],
            'capability_type' => 'post',
            'map_meta_cap'    => true,
        ] );
    }

    /**
     * Create a feedback entry on the main site.
     *
     * @param array $data {
     *     @type string $title       Feedback title.
     *     @type string $description Detailed description.
     *     @type string $type        'bug' or 'feature'.
     *     @type string $priority    'low', 'medium', 'high', 'critical'.
     *     @type array  $meta        Additional meta fields.
     * }
     * @return int|WP_Error Post ID on success, WP_Error on failure.
     */
    public function create( array $data ) {
        $switched = false;
        if ( is_multisite() ) {
            $main = get_main_site_id();
            if ( get_current_blog_id() !== $main ) {
                switch_to_blog( $main );
                $switched = true;
            }
        }

        $post_id = wp_insert_post( [
            'post_type'    => self::POST_TYPE,
            'post_title'   => sanitize_text_field( $data['title'] ?? '' ),
            'post_content' => wp_kses_post( $data['description'] ?? '' ),
            'post_status'  => 'publish',
        ], true );

        if ( is_wp_error( $post_id ) ) {
            if ( $switched ) {
                restore_current_blog();
            }
            return $post_id;
        }

        // Core meta.
        $type     = in_array( $data['type'] ?? '', [ 'bug', 'feature' ], true ) ? $data['type'] : 'bug';
        $priority = in_array( $data['priority'] ?? '', [ 'low', 'medium', 'high', 'critical' ], true ) ? $data['priority'] : 'medium';

        update_post_meta( $post_id, '_falcon_type', $type );
        update_post_meta( $post_id, '_falcon_priority', $priority );
        update_post_meta( $post_id, '_falcon_status', 'new' );

        // Auto-captured meta.
        $auto_meta = [
            '_falcon_page_url',
            '_falcon_user_agent',
            '_falcon_screen_size',
            '_falcon_wp_version',
            '_falcon_blog_id',
            '_falcon_site_url',
            '_falcon_site_name',
            '_falcon_locale',
            '_falcon_language',
            '_falcon_translation_group',
            '_falcon_language_plugin',
        ];

        $meta = $data['meta'] ?? [];
        foreach ( $auto_meta as $key ) {
            if ( isset( $meta[ $key ] ) ) {
                update_post_meta( $post_id, $key, sanitize_text_field( $meta[ $key ] ) );
            }
        }

        if ( $switched ) {
            restore_current_blog();
        }

        return $post_id;
    }

    /**
     * Get feedback by ID (switches to main site if multisite).
     */
    public function get( int $post_id ): ?array {
        $switched = false;
        if ( is_multisite() && get_current_blog_id() !== get_main_site_id() ) {
            switch_to_blog( get_main_site_id() );
            $switched = true;
        }

        $post = get_post( $post_id );
        if ( ! $post || $post->post_type !== self::POST_TYPE ) {
            if ( $switched ) {
                restore_current_blog();
            }
            return null;
        }

        $result = $this->format_feedback( $post );

        if ( $switched ) {
            restore_current_blog();
        }

        return $result;
    }

    /**
     * Query feedback with filters.
     */
    public function query( array $args = [] ): array {
        $switched = false;
        if ( is_multisite() && get_current_blog_id() !== get_main_site_id() ) {
            switch_to_blog( get_main_site_id() );
            $switched = true;
        }

        $query_args = [
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => min( (int) ( $args['per_page'] ?? 20 ), 100 ),
            'paged'          => max( (int) ( $args['page'] ?? 1 ), 1 ),
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => [ 'relation' => 'AND' ],
        ];

        if ( ! empty( $args['status'] ) ) {
            $query_args['meta_query'][] = [
                'key'   => '_falcon_status',
                'value' => sanitize_text_field( $args['status'] ),
            ];
        }
        if ( ! empty( $args['type'] ) ) {
            $query_args['meta_query'][] = [
                'key'   => '_falcon_type',
                'value' => sanitize_text_field( $args['type'] ),
            ];
        }
        if ( ! empty( $args['priority'] ) ) {
            $query_args['meta_query'][] = [
                'key'   => '_falcon_priority',
                'value' => sanitize_text_field( $args['priority'] ),
            ];
        }
        if ( ! empty( $args['blog_id'] ) ) {
            $query_args['meta_query'][] = [
                'key'   => '_falcon_blog_id',
                'value' => absint( $args['blog_id'] ),
            ];
        }
        if ( ! empty( $args['language'] ) ) {
            $query_args['meta_query'][] = [
                'key'   => '_falcon_language',
                'value' => sanitize_text_field( $args['language'] ),
            ];
        }

        $query   = new WP_Query( $query_args );
        $results = [];

        foreach ( $query->posts as $post ) {
            $results[] = $this->format_feedback( $post );
        }

        if ( $switched ) {
            restore_current_blog();
        }

        return [
            'items'       => $results,
            'total'       => $query->found_posts,
            'total_pages' => $query->max_num_pages,
        ];
    }

    /**
     * Update feedback status and agent fields.
     */
    public function update( int $post_id, array $data ): bool {
        $switched = false;
        if ( is_multisite() && get_current_blog_id() !== get_main_site_id() ) {
            switch_to_blog( get_main_site_id() );
            $switched = true;
        }

        $post = get_post( $post_id );
        if ( ! $post || $post->post_type !== self::POST_TYPE ) {
            if ( $switched ) {
                restore_current_blog();
            }
            return false;
        }

        $allowed_status = [ 'new', 'in_progress', 'resolved', 'declined', 'needs_info' ];
        if ( isset( $data['status'] ) && in_array( $data['status'], $allowed_status, true ) ) {
            update_post_meta( $post_id, '_falcon_status', $data['status'] );
            if ( $data['status'] === 'resolved' ) {
                update_post_meta( $post_id, '_falcon_resolved_at', current_time( 'mysql' ) );
            }
        }

        if ( isset( $data['pr_url'] ) ) {
            update_post_meta( $post_id, '_falcon_pr_url', esc_url_raw( $data['pr_url'] ) );
        }
        if ( isset( $data['agent_response'] ) ) {
            update_post_meta( $post_id, '_falcon_agent_response', sanitize_textarea_field( $data['agent_response'] ) );
        }

        if ( $switched ) {
            restore_current_blog();
        }

        return true;
    }

    /**
     * Format a WP_Post into a feedback array.
     */
    private function format_feedback( WP_Post $post ): array {
        $data = [
            'id'          => $post->ID,
            'title'       => $post->post_title,
            'description' => $post->post_content,
            'created_at'  => $post->post_date_gmt,
            'updated_at'  => $post->post_modified_gmt,
        ];

        foreach ( self::META_KEYS as $key ) {
            $short         = str_replace( '_falcon_', '', $key );
            $data[ $short ] = get_post_meta( $post->ID, $key, true );
        }

        return $data;
    }
}
