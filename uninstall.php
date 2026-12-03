<?php

declare(strict_types=1);

/**
 * Withdraw uninstall: drop the requests table and delete options.
 *
 * @package Withdraw
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

/**
 * Remove the requests table, the options and the access-link transients from the current site.
 */
function withdraw_uninstall_site(): void
{
    global $wpdb;

    delete_option('withdraw_settings');
    delete_option('withdraw_schema_version');
    delete_option('withdraw_schema_rev');
    delete_option('withdraw_texts_swept');
    delete_option('withdraw_setup_page');
    delete_option('withdraw_order_status_used');

    // Nothing registers "Withdrawal" once the plugin is gone, and an order in
    // a status nobody registered drops out of WooCommerce - Orders. Hand those
    // orders back to Completed, with a note saying why.
    if (function_exists('wc_get_orders')) {
        // The customer already had the "order complete" email once; a status
        // tidy-up on uninstall must not send it again.
        add_filter('woocommerce_email_enabled_customer_completed_order', '__return_false');
        // Registered for this run only, so WooCommerce reads the move as
        // Withdrawal to Completed and not as a pending order being paid,
        // which would mail the shop a "New order".
        register_post_status('wc-withdrawal', ['label' => 'Withdrawal', 'public' => false]);
        add_filter('wc_order_statuses', static fn (array $statuses): array => $statuses + ['wc-withdrawal' => 'Withdrawal']);
        // Batches of 100: each moved order leaves the status, so the first page is
        // always the next batch. The pass cap stops a loop if an update fails.
        for ($withdraw_pass = 0; $withdraw_pass < 1000; $withdraw_pass++) {
            $withdraw_batch = wc_get_orders(['status' => 'wc-withdrawal', 'limit' => 100]);
            if ($withdraw_batch === []) {
                break;
            }
            foreach ($withdraw_batch as $withdraw_order) {
                if ($withdraw_order instanceof WC_Order) {
                    $withdraw_order->update_status('completed', __('Withdraw was uninstalled, so the Withdrawal order status no longer exists. Status set back to Completed.', 'plogins-withdraw'));
                }
            }
        }
    }

    // WooCommerce stores each email's settings screen under its own option.
    foreach (['acknowledgement', 'new_request', 'accepted', 'rejected', 'processed', 'under_review', 'access_link', 'cancelled'] as $withdraw_email_id) {
        delete_option('woocommerce_withdraw_' . $withdraw_email_id . '_settings');
    }

    // The Art. 16 marking on products and product categories.
    foreach ([$wpdb->postmeta, $wpdb->termmeta] as $withdraw_meta_table) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE meta_key = %s', $withdraw_meta_table, '_withdraw_exclusion'));
    }

    $withdraw_table = $wpdb->prefix . 'withdraw_requests';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $withdraw_table));

    // Access-link tokens and their rate counters are transients, so their option
    // names are derived from a hash and cannot be deleted by name. The timeout twin
    // goes with each of them.
    $withdraw_link_like  = $wpdb->esc_like('_transient_wd_link_') . '%';
    $withdraw_link_tmout = $wpdb->esc_like('_transient_timeout_wd_link_') . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $withdraw_link_like,
        $withdraw_link_tmout
    ));

    $withdraw_rl_like  = $wpdb->esc_like('_transient_wd_rl_') . '%';
    $withdraw_rl_tmout = $wpdb->esc_like('_transient_timeout_wd_rl_') . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $withdraw_rl_like,
        $withdraw_rl_tmout
    ));
}

// Everything above is stored per site, so a network uninstall has to visit
// every site.
if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $withdraw_site_id) {
        switch_to_blog((int) $withdraw_site_id);
        withdraw_uninstall_site();
        restore_current_blog();
    }
    unset($withdraw_site_id);
} else {
    withdraw_uninstall_site();
}
