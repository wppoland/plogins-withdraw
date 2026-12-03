<?php

declare(strict_types=1);

namespace Withdraw\Service;

use Withdraw\Contract\HasHooks;
use Withdraw\Migrator;

defined('ABSPATH') || exit;

/**
 * The optional "Withdrawal" order status.
 *
 * existing-checked: src/Service/WithdrawalService.php - it owns the declaration, not the order lifecycle; src/Admin/RequestsAdmin.php - runs only in wp-admin, while a status has to be registered on every request or orders holding it drop out of the storefront, REST and cron.
 *
 * Off by default. Once a shop has used it, it stays registered even after the
 * setting is switched off, because an order holding a status nobody
 * registered disappears from WooCommerce - Orders. Nothing here touches
 * WooCommerce Analytics: the order keeps counting where its previous status
 * counted, and the refund made in the order screen is what moves the money.
 */
final class OrderStatus implements HasHooks
{
    /** `wc-withdrawal` is 13 characters; the status column holds 20. */
    public const SLUG = 'withdrawal';

    /** When the setting moves an order: on a full acceptance, or when processed. */
    public const TRIGGERS = ['accepted', 'processed'];

    private const USED = 'withdraw_order_status_used';

    public function __construct(private readonly RequestRepository $repository)
    {
    }

    public function registerHooks(): void
    {
        if (! self::registered()) {
            return;
        }

        // Called from boot(), which runs on init: WooCommerce has registered
        // its own statuses by now.
        register_post_status('wc-' . self::SLUG, [
            'label'                     => _x('Withdrawal', 'Order status', 'plogins-withdraw'),
            'public'                    => false,
            'exclude_from_search'       => false,
            'show_in_admin_all_list'    => true,
            'show_in_admin_status_list' => true,
            /* translators: %s: number of orders */
            'label_count'               => _n_noop('Withdrawal <span class="count">(%s)</span>', 'Withdrawal <span class="count">(%s)</span>', 'plogins-withdraw'),
        ]);
        add_filter('wc_order_statuses', [$this, 'addToList']);
        add_action('withdraw/status_changed', [$this, 'onStatusChanged'], 20, 2);
    }

    /** The setting value: '' (off) or one of TRIGGERS. */
    public static function trigger(): string
    {
        $stored  = get_option(Migrator::OPTION_SETTINGS, []);
        $trigger = is_array($stored) ? (string) ($stored['order_status'] ?? '') : '';

        return in_array($trigger, self::TRIGGERS, true) ? $trigger : '';
    }

    public static function registered(): bool
    {
        return self::trigger() !== '' || get_option(self::USED, '') === '1';
    }

    /**
     * @param array<string, string> $statuses
     * @return array<string, string>
     */
    public function addToList(array $statuses): array
    {
        $statuses['wc-' . self::SLUG] = _x('Withdrawal', 'Order status', 'plogins-withdraw');

        return $statuses;
    }

    public function onStatusChanged(int $id, string $status): void
    {
        $trigger = self::trigger();
        if ($trigger === '' || $status !== $trigger) {
            return;
        }

        $request = $this->repository->find($id);
        $order   = is_object($request) ? wc_get_order((int) $request->order_id) : false;
        if (! $order instanceof \WC_Order || $order->has_status(self::SLUG)) {
            return;
        }

        // A processed request that was only partly accepted leaves the
        // customer some of the goods, so the order stays where it is.
        $items = json_decode((string) $request->items, true);
        if (is_array($items) && RequestRepository::outcome($items) === 'partial') {
            return;
        }

        update_option(self::USED, '1', false);
        $order->update_status(
            self::SLUG,
            sprintf(
                /* translators: 1: withdrawal request id, 2: request status */
                __('Withdrawal declaration #%1$d is %2$s.', 'plogins-withdraw'),
                $id,
                RequestRepository::statusLabel($status),
            ),
        );
    }
}
