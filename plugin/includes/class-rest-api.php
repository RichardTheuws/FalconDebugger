<?php
/**
 * REST API endpoints for the CLI agent.
 * Namespace: falcon/v1
 * Auth: X-Falcon-Key header (all endpoints except /health).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Falcon_REST_API {

    private const NAMESPACE = 'falcon/v1';

    private Falcon_Security $security;

    public function __construct( Falcon_Security $security ) {
        $this->security = $security;
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
    }

    public function register_routes(): void {
        // Health check — no auth required.
        register_rest_route( self::NAMESPACE, '/health', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'health' ],
            'permission_callback' => '__return_true',
        ] );

        // List feedback.
        register_rest_route( self::NAMESPACE, '/feedback', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'list_feedback' ],
            'permission_callback' => [ $this, 'check_auth' ],
            'args'                => $this->list_args(),
        ] );

        // Get single feedback.
        register_rest_route( self::NAMESPACE, '/feedback/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_feedback' ],
            'permission_callback' => [ $this, 'check_auth' ],
        ] );

        // Update feedback (agent sets status, PR url, response).
        register_rest_route( self::NAMESPACE, '/feedback/(?P<id>\d+)', [
            'methods'             => 'PATCH',
            'callback'            => [ $this, 'update_feedback' ],
            'permission_callback' => [ $this, 'check_auth' ],
        ] );

        // Add comment to feedback.
        register_rest_route( self::NAMESPACE, '/feedback/(?P<id>\d+)/comments', [
            [
                'methods'             => 'POST',
                'callback'            => [ $this, 'add_comment' ],
                'permission_callback' => [ $this, 'check_auth' ],
            ],
            [
                'methods'             => 'GET',
                'callback'            => [ $this, 'get_comments' ],
                'permission_callback' => [ $this, 'check_auth' ],
            ],
        ] );
    }

    /**
     * Permission callback — delegates to Falcon_Security.
     */
    public function check_auth( WP_REST_Request $request ) {
        return $this->security->authenticate( $request );
    }

    /**
     * GET /falcon/v1/health
     */
    public function health(): WP_REST_Response {
        return new WP_REST_Response( [
            'status'    => 'ok',
            'version'   => FALCON_VERSION,
            'multisite' => is_multisite(),
            'timestamp' => current_time( 'c' ),
        ] );
    }

    /**
     * GET /falcon/v1/feedback
     */
    public function list_feedback( WP_REST_Request $request ): WP_REST_Response {
        $cpt    = Falcon_Debugger::instance()->get_cpt();
        $result = $cpt->query( [
            'status'   => $request->get_param( 'status' ),
            'type'     => $request->get_param( 'type' ),
            'priority' => $request->get_param( 'priority' ),
            'blog_id'  => $request->get_param( 'blog_id' ),
            'language' => $request->get_param( 'language' ),
            'per_page' => $request->get_param( 'per_page' ),
            'page'     => $request->get_param( 'page' ),
        ] );

        $response = new WP_REST_Response( $result['items'] );
        $response->header( 'X-WP-Total', $result['total'] );
        $response->header( 'X-WP-TotalPages', $result['total_pages'] );

        return $response;
    }

    /**
     * GET /falcon/v1/feedback/{id}
     */
    public function get_feedback( WP_REST_Request $request ): WP_REST_Response {
        $cpt      = Falcon_Debugger::instance()->get_cpt();
        $feedback = $cpt->get( (int) $request['id'] );

        if ( ! $feedback ) {
            return new WP_REST_Response(
                [ 'message' => __( 'Feedback not found.', 'falcon-debugger' ) ],
                404
            );
        }

        return new WP_REST_Response( $feedback );
    }

    /**
     * PATCH /falcon/v1/feedback/{id}
     */
    public function update_feedback( WP_REST_Request $request ): WP_REST_Response {
        $cpt  = Falcon_Debugger::instance()->get_cpt();
        $data = [];

        if ( $request->get_param( 'status' ) ) {
            $data['status'] = sanitize_text_field( $request->get_param( 'status' ) );
        }
        if ( $request->get_param( 'pr_url' ) ) {
            $data['pr_url'] = esc_url_raw( $request->get_param( 'pr_url' ) );
        }
        if ( $request->get_param( 'agent_response' ) ) {
            $data['agent_response'] = sanitize_textarea_field( $request->get_param( 'agent_response' ) );
        }

        $updated = $cpt->update( (int) $request['id'], $data );

        if ( ! $updated ) {
            return new WP_REST_Response(
                [ 'message' => __( 'Feedback not found.', 'falcon-debugger' ) ],
                404
            );
        }

        return new WP_REST_Response( $cpt->get( (int) $request['id'] ) );
    }

    /**
     * POST /falcon/v1/feedback/{id}/comments
     */
    public function add_comment( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request['id'];
        $content = $request->get_param( 'content' );
        $author  = $request->get_param( 'author' ) ?: 'FalconAgent';

        if ( empty( $content ) ) {
            return new WP_REST_Response(
                [ 'message' => __( 'Comment content is required.', 'falcon-debugger' ) ],
                400
            );
        }

        // Switch to main site for multisite.
        $switched = false;
        if ( is_multisite() && get_current_blog_id() !== get_main_site_id() ) {
            switch_to_blog( get_main_site_id() );
            $switched = true;
        }

        $post = get_post( $post_id );
        if ( ! $post || $post->post_type !== Falcon_CPT::POST_TYPE ) {
            if ( $switched ) {
                restore_current_blog();
            }
            return new WP_REST_Response(
                [ 'message' => __( 'Feedback not found.', 'falcon-debugger' ) ],
                404
            );
        }

        $comment_id = wp_insert_comment( [
            'comment_post_ID' => $post_id,
            'comment_content' => sanitize_textarea_field( $content ),
            'comment_author'  => sanitize_text_field( $author ),
            'comment_type'    => 'falcon_agent',
            'comment_approved' => 1,
        ] );

        if ( $switched ) {
            restore_current_blog();
        }

        if ( ! $comment_id ) {
            return new WP_REST_Response(
                [ 'message' => __( 'Failed to add comment.', 'falcon-debugger' ) ],
                500
            );
        }

        return new WP_REST_Response( [
            'id'      => $comment_id,
            'author'  => $author,
            'content' => $content,
        ], 201 );
    }

    /**
     * GET /falcon/v1/feedback/{id}/comments
     */
    public function get_comments( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request['id'];

        $switched = false;
        if ( is_multisite() && get_current_blog_id() !== get_main_site_id() ) {
            switch_to_blog( get_main_site_id() );
            $switched = true;
        }

        $comments = get_comments( [
            'post_id' => $post_id,
            'type'    => 'falcon_agent',
            'orderby' => 'comment_date',
            'order'   => 'ASC',
        ] );

        $result = array_map( function ( $c ) {
            return [
                'id'         => (int) $c->comment_ID,
                'author'     => $c->comment_author,
                'content'    => $c->comment_content,
                'created_at' => $c->comment_date_gmt,
            ];
        }, $comments );

        if ( $switched ) {
            restore_current_blog();
        }

        return new WP_REST_Response( $result );
    }

    /**
     * Define query params for the list endpoint.
     */
    private function list_args(): array {
        return [
            'status' => [
                'type'    => 'string',
                'enum'    => [ 'new', 'in_progress', 'resolved', 'declined', 'needs_info' ],
                'default' => null,
            ],
            'type' => [
                'type'    => 'string',
                'enum'    => [ 'bug', 'feature' ],
                'default' => null,
            ],
            'priority' => [
                'type'    => 'string',
                'enum'    => [ 'low', 'medium', 'high', 'critical' ],
                'default' => null,
            ],
            'blog_id' => [
                'type'    => 'integer',
                'default' => null,
            ],
            'language' => [
                'type'    => 'string',
                'default' => null,
            ],
            'per_page' => [
                'type'    => 'integer',
                'default' => 20,
                'minimum' => 1,
                'maximum' => 100,
            ],
            'page' => [
                'type'    => 'integer',
                'default' => 1,
                'minimum' => 1,
            ],
        ];
    }
}
