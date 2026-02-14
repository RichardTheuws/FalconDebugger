<?php
/**
 * Single feedback detail view.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$feedback_id = absint( $_GET['feedback_id'] ?? 0 );
$cpt         = Falcon_Debugger::instance()->get_cpt();
$feedback    = $cpt->get( $feedback_id );

if ( ! $feedback ) {
    echo '<div class="wrap"><h1>' . esc_html__( 'Feedback not found.', 'falcon-debugger' ) . '</h1></div>';
    return;
}

$back_url = admin_url( 'admin.php?page=falcon-debugger' );

// Get comments.
$switched = false;
if ( is_multisite() && get_current_blog_id() !== get_main_site_id() ) {
    switch_to_blog( get_main_site_id() );
    $switched = true;
}

$comments = get_comments( [
    'post_id' => $feedback_id,
    'type'    => 'falcon_agent',
    'orderby' => 'comment_date',
    'order'   => 'ASC',
] );

if ( $switched ) {
    restore_current_blog();
}
?>
<div class="wrap">
    <h1>
        <a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action">&larr; <?php esc_html_e( 'Back', 'falcon-debugger' ); ?></a>
        <?php echo esc_html( $feedback['title'] ); ?>
    </h1>
    <hr class="wp-header-end">

    <div class="falcon-detail-grid">
        <div class="falcon-detail-main">
            <div class="card">
                <h2><?php esc_html_e( 'Description', 'falcon-debugger' ); ?></h2>
                <div class="falcon-description"><?php echo wp_kses_post( $feedback['description'] ); ?></div>
            </div>

            <?php if ( ! empty( $feedback['agent_response'] ) ) : ?>
                <div class="card">
                    <h2><?php esc_html_e( 'Agent Response', 'falcon-debugger' ); ?></h2>
                    <pre class="falcon-agent-response"><?php echo esc_html( $feedback['agent_response'] ); ?></pre>
                </div>
            <?php endif; ?>

            <?php if ( ! empty( $comments ) ) : ?>
                <div class="card">
                    <h2><?php esc_html_e( 'Comments', 'falcon-debugger' ); ?></h2>
                    <?php foreach ( $comments as $comment ) : ?>
                        <div class="falcon-comment">
                            <strong><?php echo esc_html( $comment->comment_author ); ?></strong>
                            <span class="falcon-comment-date"><?php echo esc_html( $comment->comment_date ); ?></span>
                            <p><?php echo esc_html( $comment->comment_content ); ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="falcon-detail-sidebar">
            <div class="card">
                <h2><?php esc_html_e( 'Details', 'falcon-debugger' ); ?></h2>
                <table class="falcon-meta-table">
                    <tr>
                        <th><?php esc_html_e( 'Status', 'falcon-debugger' ); ?></th>
                        <td><span class="falcon-status falcon-status-<?php echo esc_attr( $feedback['status'] ); ?>"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $feedback['status'] ) ) ); ?></span></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Type', 'falcon-debugger' ); ?></th>
                        <td><?php echo esc_html( ucfirst( $feedback['type'] ) ); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Priority', 'falcon-debugger' ); ?></th>
                        <td><span class="falcon-priority falcon-priority-<?php echo esc_attr( $feedback['priority'] ); ?>"><?php echo esc_html( ucfirst( $feedback['priority'] ) ); ?></span></td>
                    </tr>
                    <?php if ( ! empty( $feedback['page_url'] ) ) : ?>
                        <tr>
                            <th><?php esc_html_e( 'Page URL', 'falcon-debugger' ); ?></th>
                            <td><a href="<?php echo esc_url( $feedback['page_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $feedback['page_url'] ); ?></a></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ( ! empty( $feedback['site_name'] ) ) : ?>
                        <tr>
                            <th><?php esc_html_e( 'Site', 'falcon-debugger' ); ?></th>
                            <td><?php echo esc_html( $feedback['site_name'] ); ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ( ! empty( $feedback['language'] ) ) : ?>
                        <tr>
                            <th><?php esc_html_e( 'Language', 'falcon-debugger' ); ?></th>
                            <td><?php echo esc_html( $feedback['language'] ); ?> (<?php echo esc_html( $feedback['locale'] ); ?>)</td>
                        </tr>
                    <?php endif; ?>
                    <?php if ( ! empty( $feedback['pr_url'] ) ) : ?>
                        <tr>
                            <th><?php esc_html_e( 'Pull Request', 'falcon-debugger' ); ?></th>
                            <td><a href="<?php echo esc_url( $feedback['pr_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $feedback['pr_url'] ); ?></a></td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th><?php esc_html_e( 'User Agent', 'falcon-debugger' ); ?></th>
                        <td><code><?php echo esc_html( $feedback['user_agent'] ?: '—' ); ?></code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Screen Size', 'falcon-debugger' ); ?></th>
                        <td><?php echo esc_html( $feedback['screen_size'] ?: '—' ); ?></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Submitted', 'falcon-debugger' ); ?></th>
                        <td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $feedback['created_at'] ) ) ); ?></td>
                    </tr>
                    <?php if ( ! empty( $feedback['resolved_at'] ) ) : ?>
                        <tr>
                            <th><?php esc_html_e( 'Resolved', 'falcon-debugger' ); ?></th>
                            <td><?php echo esc_html( $feedback['resolved_at'] ); ?></td>
                        </tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>
