<?php

declare(strict_types=1);

namespace Withdraw\Admin;

use Withdraw\Contract\HasHooks;
use Withdraw\Service\OrderItemName;
use Withdraw\Service\RequestRepository;
use Withdraw\Service\ReturnPolicy;
use Withdraw\Service\WithdrawalService;

defined('ABSPATH') || exit;

/**
 * Admin log of withdrawal requests (WooCommerce > Withdrawal Requests) with a
 * per-row status control. Read-only on the money side: the merchant refunds in
 * the normal order screen; this tracks the request lifecycle.
 */
final class RequestsAdmin implements HasHooks
{
    public const PAGE = 'plogins-withdraw-requests';

    public function __construct(
        private readonly RequestRepository $repository,
        private readonly WithdrawalService $withdrawals,
    ) {
    }

    public function registerHooks(): void
    {
        add_action('admin_menu', [$this, 'addMenuPage']);
        add_action('admin_post_withdraw_set_status', [$this, 'handleStatusChange']);
        add_action('admin_post_withdraw_mark_cancelled', [$this, 'handleMarkCancelled']);
        add_action('admin_post_withdraw_export_csv', [$this, 'handleExportCsv']);
        add_action('admin_post_withdraw_resolve_items', [$this, 'handleResolveItems']);
        add_action('admin_post_withdraw_add_declaration', [$this, 'handleAddDeclaration']);
        add_action('add_meta_boxes', [$this, 'addOrderMetaBox']);
    }

    /**
     * The order screen's own box: the declarations on this order and the way
     * in to record one received by phone, post, email or in person.
     *
     * A link to the Add declaration screen rather than fields here, because
     * the box sits inside the order's own form and a nested form is invalid.
     * The screen id helper covers HPOS and posts alike.
     */
    public function addOrderMetaBox(): void
    {
        if (! function_exists('wc_get_page_screen_id') || ! current_user_can('manage_woocommerce')) {
            return;
        }
        add_meta_box('withdraw-declarations', __('Withdrawal declarations', 'plogins-withdraw'), [$this, 'renderOrderMetaBox'], wc_get_page_screen_id('shop-order'), 'side');
    }

    /** @param mixed $postOrOrder WP_Post on the posts screen, WC_Order under HPOS. */
    public function renderOrderMetaBox($postOrOrder): void
    {
        $order = $postOrOrder instanceof \WP_Post ? wc_get_order($postOrOrder->ID) : $postOrOrder;
        if (! $order instanceof \WC_Order) {
            return;
        }
        $rows = $this->repository->onOrder($order->get_id());
        if ($rows === []) {
            echo '<p>' . esc_html__('No withdrawal declarations on this order.', 'plogins-withdraw') . '</p>';
        } else {
            echo '<ul>';
            foreach ($rows as $r) {
                printf(
                    '<li><a href="%s">#%d</a> %s, %s</li>',
                    esc_url(add_query_arg(['page' => self::PAGE, 'request' => (int) $r->id], admin_url('admin.php'))),
                    (int) $r->id,
                    esc_html(RequestRepository::statusLabel((string) $r->status)),
                    esc_html((string) mysql2date((string) get_option('date_format'), (string) $r->created_at)),
                );
            }
            echo '</ul>';
        }
        printf(
            '<p><a class="button" href="%s">%s</a></p>',
            esc_url(add_query_arg(['page' => self::PAGE, 'view' => 'add', 'order' => $order->get_id()], admin_url('admin.php'))),
            esc_html__('Add declaration', 'plogins-withdraw'),
        );
    }

    /**
     * Record a declaration the shop received outside the form.
     */
    public function handleAddDeclaration(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Permission denied.', 'plogins-withdraw'));
        }
        check_admin_referer('withdraw_add_declaration');

        $orderId  = isset($_POST['order_id']) ? absint(wp_unslash($_POST['order_id'])) : 0;
        $order    = wc_get_order($orderId);
        $qty      = isset($_POST['qty']) && is_array($_POST['qty']) ? array_map('absint', wp_unslash($_POST['qty'])) : [];
        $name     = isset($_POST['customer_name']) ? sanitize_text_field(wp_unslash($_POST['customer_name'])) : '';
        $email    = isset($_POST['customer_email']) ? sanitize_email(wp_unslash($_POST['customer_email'])) : '';
        $reason   = isset($_POST['reason']) ? sanitize_textarea_field(wp_unslash($_POST['reason'])) : '';
        $channel  = isset($_POST['channel']) ? sanitize_key(wp_unslash($_POST['channel'])) : '';
        $received = isset($_POST['received_at']) ? sanitize_text_field(wp_unslash($_POST['received_at'])) : '';
        $ack      = ! empty($_POST['acknowledge']);

        // The moment it reached the shop, in site time, never in the future:
        // every deadline counts from here.
        $when = \DateTimeImmutable::createFromFormat('Y-m-d\\TH:i', $received, wp_timezone());
        $now  = new \DateTimeImmutable('now', wp_timezone());

        $error = match (true) {
            ! $order instanceof \WC_Order                       => 'order',
            $name === '' || ! is_email($email)                 => 'contact',
            ! in_array($channel, RequestRepository::CHANNELS, true) => 'channel',
            ! $when instanceof \DateTimeImmutable || $when > $now => 'date',
            default                                            => '',
        };

        $id = $error === '' && $order instanceof \WC_Order && $when instanceof \DateTimeImmutable
            ? $this->withdrawals->recordForShop($order, $qty, $name, $email, $reason, $channel, $when->format('Y-m-d H:i:s'), $ack)
            : 0;

        if ($id < 1) {
            wp_safe_redirect(add_query_arg(
                ['page' => self::PAGE, 'view' => 'add', 'order' => $orderId, 'wd_error' => $error !== '' ? $error : 'items'],
                admin_url('admin.php'),
            ));
            exit;
        }

        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'request' => $id, 'added' => '1'], admin_url('admin.php')));
        exit;
    }

    /**
     * Accept or reject each declared line, with a reason for every rejected
     * one. The request ends up accepted, rejected or partially accepted, and
     * the customer is told through the same status emails.
     */
    public function handleResolveItems(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Permission denied.', 'plogins-withdraw'));
        }
        $id = isset($_POST['request_id']) ? absint(wp_unslash($_POST['request_id'])) : 0;
        check_admin_referer('withdraw_resolve_items_' . $id);

        $resolutions = isset($_POST['resolution']) && is_array($_POST['resolution']) ? array_map('sanitize_key', wp_unslash($_POST['resolution'])) : [];
        $notes       = isset($_POST['line_note']) && is_array($_POST['line_note']) ? array_map('sanitize_textarea_field', wp_unslash($_POST['line_note'])) : [];
        $note        = isset($_POST['status_note']) ? sanitize_textarea_field(wp_unslash($_POST['status_note'])) : '';

        $decisions = [];
        foreach ($resolutions as $i => $resolution) {
            $decisions[(int) $i] = ['resolution' => (string) $resolution, 'note' => (string) ($notes[$i] ?? '')];
        }

        $before = $this->repository->find($id);
        $was    = is_object($before) ? (string) $before->status : '';
        $status = $this->repository->resolveItems($id, $decisions, $note);

        if ($status === '') {
            wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'request' => $id, 'wd_error' => 'lines'], admin_url('admin.php')));
            exit;
        }
        if ($status !== $was) {
            $this->announceStatusChange($id, $status, $was);
        }

        /**
         * Fires after the shop saved a decision on each declared item, also
         * when the request status stays the same (one partial acceptance
         * changed to another). Each line in the request's `items` carries
         * `resolution` (accepted or rejected) and `resolution_note`.
         *
         * @param int    $id     Request id.
         * @param string $status What the decisions add up to: accepted, partial or rejected.
         */
        do_action('withdraw/items_resolved', $id, $status);

        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'request' => $id, 'updated' => '1'], admin_url('admin.php')));
        exit;
    }

    public function addMenuPage(): void
    {
        add_submenu_page(
            'woocommerce',
            __('Withdrawal Requests', 'plogins-withdraw'),
            __('Withdrawal Requests', 'plogins-withdraw'),
            'manage_woocommerce',
            self::PAGE,
            [$this, 'renderPage'],
        );
    }

    /**
     * Announce a status change, and leave a trace on the order.
     *
     * The message itself is four WooCommerce emails listening on this action,
     * one per status, so a shop can reword a rejection without touching a
     * refund confirmation. WC()->mailer() is loaded on the same action at
     * priority 1 by EmailService, which is what makes those listeners exist by
     * the time this fires: admin-post.php never builds the mailer on its own.
     */
    private function announceStatusChange(int $id, string $status, string $previousStatus): void
    {
        $request = $this->repository->find($id);
        if (! is_object($request)) {
            return;
        }

        /**
         * Fires after a withdrawal request changes status.
         *
         * @param int    $id             Request id.
         * @param string $status         The status just saved.
         * @param string $previousStatus The status it had before.
         */
        do_action('withdraw/status_changed', $id, $status, $previousStatus);

        // Same reason the declaration writes a note: whoever opens the order
        // next should see what happened without knowing this plugin exists.
        $order = wc_get_order((int) $request->order_id);
        if ($order instanceof \WC_Order) {
            $order->add_order_note(
                sprintf(
                    /* translators: 1: request id, 2: new status */
                    __('Withdrawal declaration #%1$d marked as %2$s.', 'plogins-withdraw'),
                    $id,
                    RequestRepository::statusLabel($status),
                ),
            );
        }
    }

    /**
     * Link to an order in a way that survives HPOS.
     *
     * post.php?post=<id> only works while orders are posts. This plugin
     * declares HPOS compatibility, and with custom order tables switched on
     * every link in this log led to a 404.
     */
    private static function orderEditUrl(int $orderId): string
    {
        if (class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil')
            && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()) {
            return admin_url('admin.php?page=wc-orders&action=edit&id=' . $orderId);
        }

        return admin_url('post.php?post=' . $orderId . '&action=edit');
    }

    public function handleStatusChange(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Permission denied.', 'plogins-withdraw'));
        }
        check_admin_referer('withdraw_set_status');

        $id     = isset($_POST['request_id']) ? absint(wp_unslash($_POST['request_id'])) : 0;
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
        $note   = isset($_POST['status_note']) ? sanitize_textarea_field(wp_unslash($_POST['status_note'])) : '';

        // A rejection with no reason is not an answer. The customer is told their
        // declaration was refused and has nothing to act on, and the shop keeps
        // no record of why it refused, which is the half that matters if the
        // decision is ever questioned.
        if ($id > 0 && $status === 'rejected' && trim($note) === '') {
            wp_safe_redirect(add_query_arg(
                ['page' => self::PAGE, 'request' => $id, 'wd_error' => 'reason'],
                admin_url('admin.php'),
            ));
            exit;
        }

        // Partially accepted is the sum of per-line decisions, never a choice
        // on its own; re-saving it keeps the lines and only edits the note.
        $current = $id > 0 ? $this->repository->find($id) : null;
        if ($status === 'partial' && (! is_object($current) || $current->status !== 'partial')) {
            $id = 0;
        }

        if ($id > 0) {
            // Two things were wrong here. updateStatus() returns false for a
            // status outside its whitelist, and this ignored that, so an
            // invalid post still mailed the customer the generic "being
            // reviewed" body for a write that never happened. And saving the
            // same status twice sent a second identical email, because nothing
            // asked whether anything had actually changed.
            $before = $this->repository->find($id);
            $was    = is_object($before) && isset($before->status) ? (string) $before->status : '';

            if ($was !== $status) {
                if ($this->repository->updateStatus($id, $status, $note)) {
                    $this->announceStatusChange($id, $status, $was);
                }
            } else {
                // Same status, edited note: save it and say nothing to the
                // customer. Re-announcing would send them a second identical
                // message for a correction they never see.
                $this->repository->updateStatus($id, $status, $note);
            }
        }

        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'updated' => '1'], admin_url('admin.php')));
        exit;
    }

    /**
     * The customer cancelled outside the site (by post, by phone): the shop
     * records it. Same rule as the customer's own cancel, pending only and
     * atomic (RequestRepository::cancel()), and the same withdraw/cancelled,
     * so add-ons close what they opened. No email: no customer message answers
     * a cancellation, and the shop notice would tell the shop what it just did.
     */
    public function handleMarkCancelled(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Permission denied.', 'plogins-withdraw'));
        }

        $id = isset($_POST['request_id']) ? absint(wp_unslash($_POST['request_id'])) : 0;
        check_admin_referer('withdraw_mark_cancelled_' . $id);

        if ($id > 0 && $this->repository->cancel($id)) {
            $this->announceStatusChange($id, 'cancelled', 'pending');

            $request = $this->repository->find($id);
            $order   = is_object($request) ? wc_get_order((int) $request->order_id) : false;

            /** This action is documented in src/Frontend/RequestStatus.php */
            do_action('withdraw/cancelled', $id, $order instanceof \WC_Order ? $order : null, 'shop');
        }

        wp_safe_redirect(add_query_arg(['page' => self::PAGE, 'updated' => '1'], admin_url('admin.php')));
        exit;
    }

    public function handleExportCsv(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            wp_die(esc_html__('Permission denied.', 'plogins-withdraw'));
        }
        check_admin_referer('withdraw_export_csv');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked via check_admin_referer above.
        $filter = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';

        $query = ['status' => $filter, 'search' => $search];
        $rows  = $this->repository->all($query);

        $filename = sprintf('withdrawal-requests-%s.csv', gmdate('Y-m-d'));

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        if ($out === false) {
            exit;
        }

        fwrite($out, "\xEF\xBB\xBF"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php://output stream, WP_Filesystem has no equivalent.

        fputcsv($out, [
            'ID',
            'Order',
            'Customer Name',
            'Customer Email',
            'Status',
            'Items',
            'Reason',
            'Late Submission',
            'Receipt Hash',
            'Submitted At',
            'Updated At',
            'Admin Note',
            'Channel',
        ]);

        foreach ($rows as $r) {
            $items = json_decode((string) $r->items, true);
            $itemParts = [];
            if (is_array($items)) {
                foreach ($items as $it) {
                    $line = sprintf('%s x%d', (string) ($it['name'] ?? ''), (int) ($it['qty'] ?? 1));
                    if (! empty($it['resolution'])) {
                        $line .= ' (' . (string) $it['resolution'] . (! empty($it['resolution_note']) ? ': ' . (string) $it['resolution_note'] : '') . ')';
                    }
                    $itemParts[] = $line;
                }
            }

            $orderId = (int) $r->order_id;
            $orderNo = $orderId > 0 ? (string) $orderId : (string) ($r->order_hint ?? '');

            fputcsv($out, [
                (int) $r->id,
                self::escapeCsv($orderNo),
                self::escapeCsv((string) ($r->customer_name ?? '')),
                self::escapeCsv((string) ($r->customer_email ?? '')),
                (string) $r->status,
                self::escapeCsv(implode('; ', $itemParts)),
                self::escapeCsv((string) ($r->reason ?? '')),
                ! empty($r->late_submission) ? 'yes' : 'no',
                RequestRepository::receiptHash($r),
                (string) $r->created_at,
                (string) $r->updated_at,
                self::escapeCsv((string) ($r->admin_note ?? '')),
                (string) ($r->channel ?? '') !== '' ? (string) $r->channel : 'online',
            ]);
        }

        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes the php://output stream opened above.
        exit;
    }

    /**
     * Prevent CSV formula injection in spreadsheet applications.
     */
    public static function escapeCsv(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }

    /** Rows per page in the request log. */
    private const PER_PAGE = 25;

    public function renderPage(): void
    {
        if (! current_user_can('manage_woocommerce')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view param.
        if (isset($_GET['view']) && 'add' === $_GET['view']) {
            $this->renderAdd();

            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view param.
        $detail = isset($_GET['request']) ? absint(wp_unslash($_GET['request'])) : 0;
        if ($detail > 0) {
            $this->renderDetail($detail);

            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter param.
        $filter = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter param.
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter param.
        $paged  = isset($_GET['paged']) ? max(1, absint(wp_unslash($_GET['paged']))) : 1;

        $query = ['status' => $filter, 'search' => $search];
        $total = $this->repository->total($query);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));

        // A bookmarked page 9 of a list that has shrunk to 3 pages used to return
        // an empty table with no explanation.
        $paged = min($paged, $pages);

        $rows = $this->repository->all($query + [
            'limit'  => self::PER_PAGE,
            'offset' => ($paged - 1) * self::PER_PAGE,
        ]);

        $base   = ['page' => self::PAGE];
        $keep   = array_filter(['status' => $filter, 's' => $search], static fn ($v): bool => $v !== '');
        $listUrl = static fn (array $extra = []): string => add_query_arg($base + $keep + $extra, admin_url('admin.php'));
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php echo esc_html__('Withdrawal Requests', 'plogins-withdraw'); ?></h1>
            <a href="<?php echo esc_url(add_query_arg(['page' => self::PAGE, 'view' => 'add'], admin_url('admin.php'))); ?>" class="page-title-action"><?php echo esc_html__('Add declaration', 'plogins-withdraw'); ?></a>
            <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'withdraw_export_csv', 'status' => $filter, 's' => $search], admin_url('admin-post.php')), 'withdraw_export_csv')); ?>" class="page-title-action">
                <?php echo esc_html__('Export CSV', 'plogins-withdraw'); ?>
            </a>
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
            <?php if (isset($_GET['updated'])) : ?>
                <div class="notice notice-success is-dismissible"><p><?php echo esc_html__('Status updated.', 'plogins-withdraw'); ?></p></div>
            <?php endif; ?>

            <ul class="subsubsub">
                <?php $counts = $this->repository->counts(); ?>
                <li><a href="<?php echo esc_url(add_query_arg($base + array_filter(['s' => $search]), admin_url('admin.php'))); ?>" <?php echo $filter === '' ? 'class="current"' : ''; ?>><?php echo esc_html__('All', 'plogins-withdraw'); ?> <span class="count">(<?php echo (int) array_sum($counts); ?>)</span></a> |</li>
                <?php foreach (RequestRepository::STATUSES as $st) : ?>
                    <li><a href="<?php echo esc_url(add_query_arg($base + ['status' => $st] + array_filter(['s' => $search]), admin_url('admin.php'))); ?>" <?php echo $filter === $st ? 'class="current"' : ''; ?>><?php echo esc_html(RequestRepository::statusLabel($st)); ?> <span class="count">(<?php echo (int) ($counts[$st] ?? 0); ?>)</span></a> |</li>
                <?php endforeach; ?>
            </ul>

            <form method="get" class="search-form">
                <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE); ?>">
                <?php if ($filter !== '') : ?>
                    <input type="hidden" name="status" value="<?php echo esc_attr($filter); ?>">
                <?php endif; ?>
                <p class="search-box">
                    <label class="screen-reader-text" for="withdraw-search"><?php echo esc_html__('Search requests', 'plogins-withdraw'); ?></label>
                    <input type="search" id="withdraw-search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php echo esc_attr__('Email or order number', 'plogins-withdraw'); ?>">
                    <?php submit_button(__('Search requests', 'plogins-withdraw'), '', '', false); ?>
                </p>
            </form>

            <div class="tablenav top">
                <div class="tablenav-pages">
                    <span class="displaying-num">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: %s: number of withdrawal requests */
                            _n('%s request', '%s requests', $total, 'plogins-withdraw'),
                            number_format_i18n($total),
                        ));
                        ?>
                    </span>
                    <?php
                    echo wp_kses_post((string) paginate_links([
                        'base'      => $listUrl(['paged' => '%#%']),
                        'format'    => '',
                        'current'   => $paged,
                        'total'     => $pages,
                        'prev_text' => '&lsaquo;',
                        'next_text' => '&rsaquo;',
                    ]));
                    ?>
                </div>
            </div>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php echo esc_html__('ID', 'plogins-withdraw'); ?></th>
                        <th><?php echo esc_html__('Order', 'plogins-withdraw'); ?></th>
                        <th><?php echo esc_html__('Customer', 'plogins-withdraw'); ?></th>
                        <th><?php echo esc_html__('Items', 'plogins-withdraw'); ?></th>
                        <th><?php echo esc_html__('Date', 'plogins-withdraw'); ?></th>
                        <th><?php echo esc_html__('Refund due', 'plogins-withdraw'); ?></th>
                        <th><?php echo esc_html__('Status', 'plogins-withdraw'); ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($rows === []) : ?>
                    <tr><td colspan="7">
                        <?php
                        echo esc_html($search !== '' || $filter !== ''
                            ? __('No withdrawal requests match this filter.', 'plogins-withdraw')
                            : __('No withdrawal requests yet.', 'plogins-withdraw'));
                        ?>
                    </td></tr>
                <?php else : ?>
                    <?php foreach ($rows as $r) :
                        $items      = json_decode((string) $r->items, true);
                        $items      = is_array($items) ? $items : [];
                        $refundDue  = ReturnPolicy::refundDeadline($r);
                        $refundLate = ReturnPolicy::refundOverdue($r); ?>
                        <tr>
                            <td>
                                <strong><a href="<?php echo esc_url($listUrl(['request' => (int) $r->id])); ?>">#<?php echo (int) $r->id; ?></a></strong>
                            </td>
                            <td>
                                <?php if ((int) $r->order_id === 0) : ?>
                                    <?php echo esc_html((string) ($r->order_hint ?? '')); ?><br>
                                    <span style="color:#b32d2e"><?php echo esc_html__('Not matched', 'plogins-withdraw'); ?></span>
                                <?php else : ?>
                                    <a href="<?php echo esc_url(self::orderEditUrl((int) $r->order_id)); ?>">#<?php echo (int) $r->order_id; ?></a>
                                <?php endif; ?>
                            </td>
                            <td><?php echo esc_html((string) $r->customer_email); ?></td>
                            <td>
                                <?php foreach ($items as $it) : ?>
                                    <div><?php echo esc_html((string) ($it['name'] ?? '')); ?> &times;<?php echo (int) ($it['qty'] ?? 0); ?></div>
                                <?php endforeach; ?>
                            </td>
                            <td>
                                <?php echo esc_html(mysql2date(get_option('date_format') . ' H:i', (string) $r->created_at)); ?>
                                <?php if (! empty($r->late_submission)) : ?>
                                    <br><span style="color:#b32d2e"><?php echo esc_html__('After the deadline', 'plogins-withdraw'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($refundDue === 0) : ?>
                                    &mdash;
                                <?php elseif ($refundLate) : ?>
                                    <strong style="color:#b32d2e"><?php echo esc_html(date_i18n((string) get_option('date_format'), $refundDue)); ?></strong><br>
                                    <span style="color:#b32d2e"><?php echo esc_html__('Overdue', 'plogins-withdraw'); ?></span>
                                <?php else : ?>
                                    <?php echo esc_html(date_i18n((string) get_option('date_format'), $refundDue)); ?>
                                <?php endif; ?>
                            </td>
                            <td><?php $this->renderStatusForm($r); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>

            <?php if ($pages > 1) : ?>
                <div class="tablenav bottom">
                    <div class="tablenav-pages">
                        <?php
                        echo wp_kses_post((string) paginate_links([
                            'base'      => $listUrl(['paged' => '%#%']),
                            'format'    => '',
                            'current'   => $paged,
                            'total'     => $pages,
                            'prev_text' => '&lsaquo;',
                            'next_text' => '&rsaquo;',
                        ]));
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * One request, in full.
     *
     * The list cannot show everything the row holds, and the two fields it left
     * out are the ones that matter in a dispute: the reason the customer gave and
     * the declaration they confirmed. The token stays out of the page on purpose;
     * it is a credential, not a record.
     */
    private function renderDetail(int $id): void
    {
        $request = $this->repository->find($id);
        $backUrl = add_query_arg(['page' => self::PAGE], admin_url('admin.php'));

        if (! is_object($request)) {
            echo '<div class="wrap"><h1>' . esc_html__('Withdrawal request', 'plogins-withdraw') . '</h1>';
            echo '<div class="notice notice-error"><p>' . esc_html__('That request no longer exists.', 'plogins-withdraw') . '</p></div>';
            echo '<p><a href="' . esc_url($backUrl) . '">' . esc_html__('Back to the request log', 'plogins-withdraw') . '</a></p></div>';

            return;
        }

        $items = json_decode((string) $request->items, true);
        $items = is_array($items) ? $items : [];

        $order      = wc_get_order((int) $request->order_id);
        $orderNo    = $order instanceof \WC_Order ? $order->get_order_number() : (string) $request->order_id;
        $refundDue  = ReturnPolicy::refundDeadline($request);
        $refundLate = ReturnPolicy::refundOverdue($request);
        $dateFormat = (string) get_option('date_format') . ' ' . (string) get_option('time_format');
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">
                <?php
                echo esc_html(sprintf(
                    /* translators: %d: withdrawal request id */
                    __('Withdrawal request #%d', 'plogins-withdraw'),
                    (int) $request->id,
                ));
                ?>
            </h1>
            <a href="<?php echo esc_url($backUrl); ?>" class="page-title-action"><?php echo esc_html__('Back to the log', 'plogins-withdraw'); ?></a>

            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag. ?>
            <?php if (isset($_GET['wd_error']) && 'reason' === $_GET['wd_error']) : ?>
                <div class="notice notice-error"><p><?php echo esc_html__('Say why before rejecting. The reason is printed in the email the customer receives, and it is what your own records will show if the decision is ever questioned.', 'plogins-withdraw'); ?></p></div>
            <?php endif; ?>
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag. ?>
            <?php if (isset($_GET['wd_error']) && 'lines' === $_GET['wd_error']) : ?>
                <div class="notice notice-error"><p><?php echo esc_html__('Decide every item, and give a reason for each one you reject. Nothing was saved.', 'plogins-withdraw'); ?></p></div>
            <?php endif; ?>
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag. ?>
            <?php if (isset($_GET['added'])) : ?>
                <div class="notice notice-success"><p><?php echo esc_html__('Declaration recorded.', 'plogins-withdraw'); ?></p></div>
            <?php elseif (isset($_GET['updated'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
                <div class="notice notice-success"><p><?php echo esc_html__('Status updated.', 'plogins-withdraw'); ?></p></div>
            <?php endif; ?>

            <table class="widefat striped" style="margin-top:16px;max-width:900px">
                <tbody>
                    <tr>
                        <th style="width:220px"><?php echo esc_html__('Order', 'plogins-withdraw'); ?></th>
                        <?php if ((int) $request->order_id === 0) : ?>
                            <td>
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: %s: order number as the customer typed it */
                                    __('Not matched to an order. The customer gave: %s', 'plogins-withdraw'),
                                    (string) ($request->order_hint ?? ''),
                                ));
                                ?>
                            </td>
                        <?php else : ?>
                            <td><a href="<?php echo esc_url(self::orderEditUrl((int) $request->order_id)); ?>">#<?php echo esc_html($orderNo); ?></a></td>
                        <?php endif; ?>
                    </tr>
                    <?php if (! empty($request->late_submission)) : ?>
                        <tr>
                            <th><?php echo esc_html__('Deadline', 'plogins-withdraw'); ?></th>
                            <td style="color:#b32d2e"><?php echo esc_html__('Submitted after the withdrawal deadline. Check the delivery date before you decide.', 'plogins-withdraw'); ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if (! empty($request->customer_name)) : ?>
                        <tr>
                            <th><?php echo esc_html__('Name on the contract', 'plogins-withdraw'); ?></th>
                            <td><?php echo esc_html((string) $request->customer_name); ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <th><?php echo esc_html__('Customer', 'plogins-withdraw'); ?></th>
                        <td><a href="<?php echo esc_url('mailto:' . (string) $request->customer_email); ?>"><?php echo esc_html((string) $request->customer_email); ?></a></td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Received', 'plogins-withdraw'); ?></th>
                        <td><?php echo esc_html(RequestRepository::channelLabel((string) ($request->channel ?? ''))); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Declared on', 'plogins-withdraw'); ?></th>
                        <td><?php echo esc_html(mysql2date($dateFormat, (string) $request->created_at)); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Receipt hash', 'plogins-withdraw'); ?></th>
                        <td>
                            <code><?php echo esc_html(RequestRepository::receiptHash($request)); ?></code>
                            <p class="description"><?php echo esc_html__('SHA-256 digest of the declaration record for verification (Article 11a(4)).', 'plogins-withdraw'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Last updated', 'plogins-withdraw'); ?></th>
                        <td><?php echo esc_html(mysql2date($dateFormat, (string) $request->updated_at)); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Refund due', 'plogins-withdraw'); ?></th>
                        <td>
                            <?php if ($refundDue === 0) : ?>
                                <?php echo esc_html__('Nothing outstanding.', 'plogins-withdraw'); ?>
                            <?php else : ?>
                                <?php echo esc_html(date_i18n((string) get_option('date_format'), $refundDue)); ?>
                                <?php if ($refundLate) : ?>
                                    <strong style="color:#b32d2e"><?php echo esc_html__('Overdue', 'plogins-withdraw'); ?></strong>
                                <?php endif; ?>
                                <p class="description"><?php echo esc_html__('Article 13(1): 14 days from the day the customer told you, and the refund includes the standard delivery cost they paid.', 'plogins-withdraw'); ?></p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Items', 'plogins-withdraw'); ?></th>
                        <td><?php $this->renderLines($request, $items); ?></td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Reason given', 'plogins-withdraw'); ?></th>
                        <td>
                            <?php
                            $reason = trim((string) $request->reason);
                            echo $reason !== ''
                                ? esc_html($reason)
                                : '<em>' . esc_html__('None given. A reason is never required.', 'plogins-withdraw') . '</em>';
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Declaration', 'plogins-withdraw'); ?></th>
                        <td>
                            <?php
                            $declaration = trim((string) ($request->declaration ?? ''));
                            if ($declaration !== '') {
                                echo '<div style="white-space:pre-wrap">' . esc_html($declaration) . '</div>';
                            } else {
                                echo '<em>' . esc_html__('Recorded before 1.4.0, when the declaration was not stored. The acknowledgement email sent at the time carries it.', 'plogins-withdraw') . '</em>';
                            }
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php echo esc_html__('Status and your note', 'plogins-withdraw'); ?></th>
                        <td><?php $this->renderStatusForm($request, true); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * The declared lines, each with its decision, and the per-line form while
     * the request can still be decided. A request with no lines (one that
     * matched no order) is decided as a whole only.
     *
     * @param array<int, mixed> $items
     */
    private function renderLines(object $request, array $items): void
    {
        $open = in_array((string) $request->status, ['pending', 'accepted', 'partial', 'rejected'], true) && $items !== [];
        if (! $open) {
            foreach ($items as $it) {
                if (! is_array($it)) {
                    continue;
                }
                echo '<div>' . esc_html((string) ($it['name'] ?? '')) . ' &times;' . (int) ($it['qty'] ?? 0);
                if (! empty($it['resolution'])) {
                    echo ' <em>' . esc_html(RequestRepository::outcomeText((string) $it['resolution'], (string) ($it['resolution_note'] ?? ''))) . '</em>';
                }
                echo '</div>';
            }

            return;
        }
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('withdraw_resolve_items_' . (int) $request->id)); ?>">
            <input type="hidden" name="action" value="withdraw_resolve_items">
            <input type="hidden" name="request_id" value="<?php echo (int) $request->id; ?>">
            <table class="widefat" style="max-width:640px">
                <thead><tr>
                    <th><?php echo esc_html__('Item', 'plogins-withdraw'); ?></th>
                    <th><?php echo esc_html__('Decision', 'plogins-withdraw'); ?></th>
                    <th><?php echo esc_html__('Reason (required to reject)', 'plogins-withdraw'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach (array_values($items) as $i => $it) :
                    $it  = is_array($it) ? $it : [];
                    $res = (string) ($it['resolution'] ?? ''); ?>
                    <tr>
                        <td><?php echo esc_html((string) ($it['name'] ?? '')); ?> &times;<?php echo (int) ($it['qty'] ?? 0); ?></td>
                        <td>
                            <select name="resolution[<?php echo (int) $i; ?>]" aria-label="<?php echo esc_attr__('Decision', 'plogins-withdraw'); ?>">
                                <option value=""><?php echo esc_html__('Not decided', 'plogins-withdraw'); ?></option>
                                <option value="accepted" <?php selected($res, 'accepted'); ?>><?php echo esc_html__('Accept', 'plogins-withdraw'); ?></option>
                                <option value="rejected" <?php selected($res, 'rejected'); ?>><?php echo esc_html__('Reject', 'plogins-withdraw'); ?></option>
                            </select>
                        </td>
                        <td><input type="text" class="regular-text" name="line_note[<?php echo (int) $i; ?>]" value="<?php echo esc_attr((string) ($it['resolution_note'] ?? '')); ?>" aria-label="<?php echo esc_attr__('Reason (required to reject)', 'plogins-withdraw'); ?>"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p>
                <label for="withdraw-lines-note"><?php echo esc_html__('Note to the customer (optional)', 'plogins-withdraw'); ?></label><br>
                <textarea id="withdraw-lines-note" name="status_note" rows="2" class="large-text"><?php echo esc_textarea((string) ($request->admin_note ?? '')); ?></textarea>
            </p>
            <p class="description"><?php echo esc_html__('Accepting every item accepts the request, rejecting every item rejects it, and a mix marks it partially accepted. The customer gets the matching email with each item\'s decision.', 'plogins-withdraw'); ?></p>
            <button type="submit" class="button"><?php echo esc_html__('Save item decisions', 'plogins-withdraw'); ?></button>
        </form>
        <?php
    }

    /**
     * Record a declaration received by phone, post, email or in person: find
     * the order first, then the lines, the contact and the channel.
     */
    private function renderAdd(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view params; the write verifies its own nonce.
        $orderId = isset($_GET['order']) ? absint(wp_unslash($_GET['order'])) : 0;
        $number  = isset($_GET['order_number']) ? sanitize_text_field(wp_unslash($_GET['order_number'])) : '';
        $error   = isset($_GET['wd_error']) ? sanitize_key(wp_unslash($_GET['wd_error'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $order = $orderId > 0 ? wc_get_order($orderId) : ($number !== '' ? $this->withdrawals->findOrder($number) : null);

        $messages = [
            'order'   => __('No order with that number.', 'plogins-withdraw'),
            'contact' => __('Give the consumer\'s name and a valid email address.', 'plogins-withdraw'),
            'channel' => __('Choose how the declaration reached you.', 'plogins-withdraw'),
            'date'    => __('Give the date and time you received the declaration. It cannot be in the future.', 'plogins-withdraw'),
            'items'   => __('Enter a quantity for at least one item that is still open.', 'plogins-withdraw'),
        ];
        if ($number !== '' && ! $order instanceof \WC_Order) {
            $error = 'order';
        }
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php echo esc_html__('Add declaration', 'plogins-withdraw'); ?></h1>
            <a href="<?php echo esc_url(add_query_arg(['page' => self::PAGE], admin_url('admin.php'))); ?>" class="page-title-action"><?php echo esc_html__('Back to the log', 'plogins-withdraw'); ?></a>
            <p><?php echo esc_html__('Record a withdrawal declaration that reached you outside the online form. It is logged like any other request and written to the order notes. Your refund deadline counts from the date you received it (Directive 2011/83/EU, Article 13(1)).', 'plogins-withdraw'); ?></p>
            <?php if (isset($messages[$error])) : ?>
                <div class="notice notice-error"><p><?php echo esc_html($messages[$error]); ?></p></div>
            <?php endif; ?>

            <?php if (! $order instanceof \WC_Order) : ?>
                <form method="get">
                    <input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE); ?>">
                    <input type="hidden" name="view" value="add">
                    <p>
                        <label for="withdraw-add-number"><?php echo esc_html__('Order number', 'plogins-withdraw'); ?></label><br>
                        <input type="text" id="withdraw-add-number" name="order_number" value="<?php echo esc_attr($number); ?>" required>
                        <button type="submit" class="button"><?php echo esc_html__('Find order', 'plogins-withdraw'); ?></button>
                    </p>
                </form>
            </div>
                <?php
                return;
            endif;

            $committed = $this->repository->committedQuantities($order->get_id()) ?? [];
            $name      = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
            ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('withdraw_add_declaration')); ?>">
                <input type="hidden" name="action" value="withdraw_add_declaration">
                <input type="hidden" name="order_id" value="<?php echo (int) $order->get_id(); ?>">
                <h2>
                    <?php
                    echo esc_html(sprintf(
                        /* translators: %s: order number */
                        __('Order #%s', 'plogins-withdraw'),
                        $order->get_order_number(),
                    ));
                    ?>
                </h2>
                <table class="widefat striped" style="max-width:640px">
                    <thead><tr>
                        <th><?php echo esc_html__('Item', 'plogins-withdraw'); ?></th>
                        <th><?php echo esc_html__('Still open', 'plogins-withdraw'); ?></th>
                        <th><?php echo esc_html__('Quantity declared', 'plogins-withdraw'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($order->get_items() as $itemId => $item) :
                        if (! $item instanceof \WC_Order_Item_Product) {
                            continue;
                        }
                        $left = max(0, (int) $item->get_quantity() - ($committed[(int) $itemId] ?? 0)); ?>
                        <tr>
                            <td><label for="withdraw-qty-<?php echo (int) $itemId; ?>"><?php echo esc_html(OrderItemName::of($item)); ?></label></td>
                            <td><?php echo (int) $left; ?></td>
                            <td><input type="number" id="withdraw-qty-<?php echo (int) $itemId; ?>" name="qty[<?php echo (int) $itemId; ?>]" min="0" max="<?php echo (int) $left; ?>" value="0" <?php disabled($left, 0); ?>></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="withdraw-add-channel"><?php echo esc_html__('Received', 'plogins-withdraw'); ?></label></th>
                        <td>
                            <select id="withdraw-add-channel" name="channel" required>
                                <?php foreach (RequestRepository::CHANNELS as $ch) : ?>
                                    <option value="<?php echo esc_attr($ch); ?>"><?php echo esc_html(RequestRepository::channelLabel($ch)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="withdraw-add-date"><?php echo esc_html__('Date and time received', 'plogins-withdraw'); ?></label></th>
                        <td>
                            <input type="datetime-local" id="withdraw-add-date" name="received_at" required value="<?php echo esc_attr(current_time('Y-m-d\TH:i')); ?>" max="<?php echo esc_attr(current_time('Y-m-d\TH:i')); ?>">
                            <p class="description"><?php echo esc_html__('When the declaration reached you, for a letter the day it arrived. Your refund deadline counts from this moment (Article 13(1)). A declaration sent before the withdrawal period ended is in time (Article 11(2)), so if it is flagged as late, check when it was sent.', 'plogins-withdraw'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="withdraw-add-name"><?php echo esc_html__('Name of consumer', 'plogins-withdraw'); ?></label></th>
                        <td><input type="text" id="withdraw-add-name" class="regular-text" name="customer_name" required value="<?php echo esc_attr($name); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="withdraw-add-email"><?php echo esc_html__('Email', 'plogins-withdraw'); ?></label></th>
                        <td><input type="email" id="withdraw-add-email" class="regular-text" name="customer_email" required value="<?php echo esc_attr($order->get_billing_email()); ?>"></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="withdraw-add-reason"><?php echo esc_html__('Reason given', 'plogins-withdraw'); ?></label></th>
                        <td><textarea id="withdraw-add-reason" class="large-text" rows="2" name="reason"></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Acknowledgement', 'plogins-withdraw'); ?></th>
                        <td><label><input type="checkbox" name="acknowledge" value="1" checked> <?php echo esc_html__('Email the customer the usual acknowledgement with a copy of the declaration', 'plogins-withdraw'); ?></label></td>
                    </tr>
                </table>
                <?php submit_button(__('Record declaration', 'plogins-withdraw')); ?>
            </form>
        </div>
        <?php
    }

    /**
     * The status control, shared by the list and the detail screen.
     *
     * The note travels with the status rather than sitting on a screen of its
     * own, because the moment a shop rejects a request is the only moment it
     * reliably knows why.
     */
    private function renderStatusForm(object $request, bool $wide = false): void
    {
        $note = (string) ($request->admin_note ?? '');

        // A cancellation is final.
        if ($request->status === 'cancelled') {
            echo '<mark class="order-status status-cancelled"><span>' . esc_html(RequestRepository::statusLabel('cancelled')) . '</span></mark>';
            return;
        }
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex;gap:6px;flex-wrap:wrap;align-items:flex-start">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('withdraw_set_status')); ?>">
            <input type="hidden" name="action" value="withdraw_set_status">
            <input type="hidden" name="request_id" value="<?php echo (int) $request->id; ?>">
            <select name="status">
                <?php foreach (array_diff(RequestRepository::STATUSES, $request->status === 'partial' ? ['cancelled'] : ['cancelled', 'partial']) as $st) : ?>
                    <option value="<?php echo esc_attr($st); ?>" <?php selected($request->status, $st); ?>><?php echo esc_html(RequestRepository::statusLabel($st)); ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($wide) : ?>
                <textarea name="status_note" rows="3" class="large-text" placeholder="<?php echo esc_attr__('Why. Required to reject, and printed in the email the customer receives.', 'plogins-withdraw'); ?>"><?php echo esc_textarea($note); ?></textarea>
            <?php else : ?>
                <input type="text" name="status_note" value="<?php echo esc_attr($note); ?>" size="18" placeholder="<?php echo esc_attr__('Why (needed to reject)', 'plogins-withdraw'); ?>">
            <?php endif; ?>
            <button type="submit" class="button button-small"><?php echo esc_html__('Save', 'plogins-withdraw'); ?></button>
        </form>
        <?php if ($request->status === 'pending') : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:6px">
                <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('withdraw_mark_cancelled_' . (int) $request->id)); ?>">
                <input type="hidden" name="action" value="withdraw_mark_cancelled">
                <input type="hidden" name="request_id" value="<?php echo (int) $request->id; ?>">
                <button type="submit" class="button button-small button-link-delete" onclick="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__('Mark this request as cancelled by the customer? This cannot be undone.', 'plogins-withdraw'); ?>"><?php echo esc_html__('Customer cancelled (by post or phone)', 'plogins-withdraw'); ?></button>
            </form>
        <?php endif; ?>
        <?php
    }
}
