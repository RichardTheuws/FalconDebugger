<?php
/**
 * Feedback list view using WP_List_Table.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e( 'FalconDebugger — Feedback', 'falcon-debugger' ); ?></h1>
    <hr class="wp-header-end">

    <?php
    $table = new Falcon_Feedback_List_Table();
    $table->prepare_items();
    ?>

    <form method="get">
        <input type="hidden" name="page" value="falcon-debugger">
        <?php $table->display(); ?>
    </form>
</div>
