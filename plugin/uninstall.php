<?php
/**
 * Clean uninstall — remove all plugin data.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

/**
 * Delete all falcon_feedback posts and their meta.
 */
function falcon_debugger_uninstall_site(): void {
    $posts = get_posts( [
        'post_type'      => 'falcon_feedback',
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'fields'         => 'ids',
    ] );

    foreach ( $posts as $post_id ) {
        wp_delete_post( $post_id, true );
    }

    // Remove options.
    delete_option( 'falcon_api_key_hash' );
    delete_option( 'falcon_rate_limit' );
    delete_option( 'falcon_ip_whitelist' );
    delete_option( 'falcon_widget_roles' );
    delete_option( 'falcon_widget_floating' );
}

if ( is_multisite() ) {
    $sites = get_sites( [ 'fields' => 'ids' ] );
    foreach ( $sites as $site_id ) {
        switch_to_blog( $site_id );
        falcon_debugger_uninstall_site();
        restore_current_blog();
    }
} else {
    falcon_debugger_uninstall_site();
}
