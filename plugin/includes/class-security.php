<?php
/**
 * API key generation, hashing, and validation.
 * Rate limiting via WordPress transients.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Falcon_Security {

    private const OPTION_KEY_HASH = 'falcon_api_key_hash';
    private const OPTION_RATE_LIMIT = 'falcon_rate_limit';
    private const OPTION_IP_WHITELIST = 'falcon_ip_whitelist';
    private const DEFAULT_RATE_LIMIT = 60; // per hour

    public function __construct() {
        // No hooks needed — methods are called directly.
    }

    /**
     * Generate a new API key. Returns the plaintext key (shown once).
     * Stores the SHA-256 hash in wp_options on the main site.
     */
    public static function generate_api_key(): string {
        $switched = false;
        if ( is_multisite() && get_current_blog_id() !== get_main_site_id() ) {
            switch_to_blog( get_main_site_id() );
            $switched = true;
        }

        $key  = wp_generate_password( 48, false );
        $hash = hash( 'sha256', $key );
        update_option( self::OPTION_KEY_HASH, $hash );

        if ( $switched ) {
            restore_current_blog();
        }

        return $key;
    }

    /**
     * Validate an API key against the stored hash.
     * Uses hash_equals for timing-safe comparison.
     */
    public function validate_key( string $key ): bool {
        $switched = false;
        if ( is_multisite() && get_current_blog_id() !== get_main_site_id() ) {
            switch_to_blog( get_main_site_id() );
            $switched = true;
        }

        $stored_hash = get_option( self::OPTION_KEY_HASH, '' );

        if ( $switched ) {
            restore_current_blog();
        }

        if ( empty( $stored_hash ) || empty( $key ) ) {
            return false;
        }

        return hash_equals( $stored_hash, hash( 'sha256', $key ) );
    }

    /**
     * Check rate limit for the requesting IP.
     * Returns true if the request is allowed, false if rate-limited.
     */
    public function check_rate_limit( string $ip ): bool {
        $limit     = (int) get_option( self::OPTION_RATE_LIMIT, self::DEFAULT_RATE_LIMIT );
        $transient = 'falcon_rate_' . md5( $ip );
        $count     = (int) get_transient( $transient );

        if ( $count >= $limit ) {
            return false;
        }

        if ( $count === 0 ) {
            set_transient( $transient, 1, HOUR_IN_SECONDS );
        } else {
            // Use direct database update to increment without resetting TTL.
            global $wpdb;
            $wpdb->query( $wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s",
                '_transient_' . $transient
            ) );
            wp_cache_delete( $transient, 'transient' );
        }

        return true;
    }

    /**
     * Check if the requesting IP is in the whitelist (if whitelist is configured).
     * Empty whitelist = all IPs allowed.
     */
    public function check_ip_whitelist( string $ip ): bool {
        $whitelist = get_option( self::OPTION_IP_WHITELIST, '' );
        if ( empty( trim( $whitelist ) ) ) {
            return true; // No whitelist = allow all.
        }

        $allowed = array_map( 'trim', explode( "\n", $whitelist ) );
        $allowed = array_filter( $allowed );

        return in_array( $ip, $allowed, true );
    }

    /**
     * Full authentication check: API key + rate limit + IP whitelist.
     * Returns true or a WP_Error with the reason.
     *
     * @return true|WP_Error
     */
    public function authenticate( WP_REST_Request $request ) {
        $key = $request->get_header( 'X-Falcon-Key' );
        if ( empty( $key ) ) {
            return new WP_Error(
                'falcon_missing_key',
                __( 'Missing X-Falcon-Key header.', 'falcon-debugger' ),
                [ 'status' => 401 ]
            );
        }

        if ( ! $this->validate_key( $key ) ) {
            return new WP_Error(
                'falcon_invalid_key',
                __( 'Invalid API key.', 'falcon-debugger' ),
                [ 'status' => 403 ]
            );
        }

        // Use REMOTE_ADDR only — X-Forwarded-For is trivially spoofable.
        $ip = trim( $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1' );

        if ( ! $this->check_ip_whitelist( $ip ) ) {
            return new WP_Error(
                'falcon_ip_blocked',
                __( 'IP address not in whitelist.', 'falcon-debugger' ),
                [ 'status' => 403 ]
            );
        }

        if ( ! $this->check_rate_limit( $ip ) ) {
            return new WP_Error(
                'falcon_rate_limited',
                __( 'Rate limit exceeded. Try again later.', 'falcon-debugger' ),
                [ 'status' => 429 ]
            );
        }

        return true;
    }

    /**
     * Get the configured rate limit.
     */
    public static function get_rate_limit(): int {
        return (int) get_option( self::OPTION_RATE_LIMIT, self::DEFAULT_RATE_LIMIT );
    }

    /**
     * Set the rate limit.
     */
    public static function set_rate_limit( int $limit ): void {
        update_option( self::OPTION_RATE_LIMIT, max( 1, $limit ) );
    }

    /**
     * Get IP whitelist as string (newline-separated).
     */
    public static function get_ip_whitelist(): string {
        return get_option( self::OPTION_IP_WHITELIST, '' );
    }

    /**
     * Set IP whitelist.
     */
    public static function set_ip_whitelist( string $whitelist ): void {
        update_option( self::OPTION_IP_WHITELIST, sanitize_textarea_field( $whitelist ) );
    }
}
