<?php
/**
 * 1.14.0: per-line decisions, shop-recorded declarations and the optional
 * "Withdrawal" order status.
 *
 * existing-checked: tests/partial-remaining-check.php - that one covers what the customer may still declare; this covers how the shop decides lines, records a declaration itself and moves the order.
 *
 * Run inside wp-env:  wp eval-file tests/item-resolution-check.php
 *
 * @package Withdraw/Tests
 */

use Withdraw\Migrator;
use Withdraw\Plugin;
use Withdraw\Service\OrderStatus;
use Withdraw\Service\RequestRepository;
use Withdraw\Service\WithdrawalService;

require __DIR__ . '/_gap-harness.php';

$savedSettings = get_option(Migrator::OPTION_SETTINGS);
wd_settings(['period_days' => 14]);

$a     = wd_product('Lines A');
$b     = wd_product('Lines B');
$order = wd_order([[$a, 2], [$b, 1]], time() - DAY_IN_SECONDS);
$ids   = wd_item_ids($order);
$repo  = Plugin::instance()->container()->get(RequestRepository::class);
$svc   = Plugin::instance()->container()->get(WithdrawalService::class);
$rows  = [];
$line  = static fn (string $n, int $q): array => ['item_id' => $ids[$n], 'product_id' => 0, 'name' => $n, 'qty' => $q];

echo "1. status slug fits the 20-character column\n";
wd_ok(strlen('wc-' . OrderStatus::SLUG) <= 20, 'wc-' . OrderStatus::SLUG . ' is at most 20 characters');

echo "2. per-line decisions\n";
$rows[] = $id = $repo->create($order->get_id(), 'gap@example.com', [$line('Lines A', 2), $line('Lines B', 1)], '', 'r1');
wd_ok($repo->resolveItems($id, [0 => ['resolution' => 'accepted', 'note' => ''], 1 => ['resolution' => 'rejected', 'note' => '']]) === '', 'a rejected line without a reason writes nothing');
wd_ok($repo->resolveItems($id, [0 => ['resolution' => 'accepted', 'note' => '']]) === '', 'an undecided line writes nothing');
wd_ok($repo->find($id)->status === 'pending', 'request still pending');
wd_ok($repo->resolveItems($id, [0 => ['resolution' => 'accepted', 'note' => ''], 1 => ['resolution' => 'rejected', 'note' => 'Seal broken']]) === 'partial', 'a mix makes it partial');
$row = $repo->find($id);
wd_ok($row->status === 'partial', 'stored status is partial');
$out = RequestRepository::itemOutcomes($row);
wd_ok(count($out) === 2 && $out[1]['note'] === 'Seal broken', 'outcomes carry the reason');
$committed = $repo->committedQuantities($order->get_id());
wd_ok(($committed[$ids['Lines A']] ?? 0) === 2 && ! isset($committed[$ids['Lines B']]), 'a rejected line covers nothing');
wd_ok(\Withdraw\Service\ReturnPolicy::refundDeadline($row) > 0, 'a partial acceptance still owes a refund');

echo "3. a whole-request decision rewrites every line\n";
$repo->updateStatus($id, 'accepted', '');
$out = json_decode((string) $repo->find($id)->items, true);
wd_ok($out[0]['resolution'] === 'accepted' && $out[1]['resolution'] === 'accepted' && empty($out[1]['resolution_note']), 'all lines accepted');
wd_ok(RequestRepository::itemOutcomes($repo->find($id)) === [], 'a whole decision shows no per-line list');
$repo->updateStatus($id, 'pending');
$out = json_decode((string) $repo->find($id)->items, true);
wd_ok(! isset($out[0]['resolution']), 'back to pending clears the lines');
wd_ok(RequestRepository::outcome([['resolution' => 'rejected'], ['resolution' => 'rejected']]) === 'rejected', 'all rejected adds up to rejected');

echo "4. shop-recorded declaration\n";
global $wpdb;
foreach ($rows as $r) {
    $wpdb->delete(Migrator::table(), ['id' => $r]); // phpcs:ignore
}
$rows     = [];
$received = gmdate('Y-m-d H:i:s', (int) current_time('timestamp') - 3 * DAY_IN_SECONDS);
$sent     = 0;
$count    = static function ($send) use (&$sent) {
    $sent += $send ? 1 : 0;
    return $send;
};
add_filter('withdraw/send_acknowledgement', $count, 100);
$rows[] = $id = $svc->recordForShop($order, [$ids['Lines A'] => 5], 'Jan Kowalski', 'gap@example.com', '', 'phone', $received, false);
$row = $repo->find($id);
wd_ok($id > 0 && $row->channel === 'phone', 'stored with its channel');
wd_ok($row->created_at === $received, 'created_at is the date received, not today');
wd_ok(json_decode((string) $row->items, true)[0]['qty'] === 2, 'quantity clamped to the open quantity');
wd_ok(str_contains((string) $row->declaration, 'received by the shop'), 'the declaration says the shop recorded it');
wd_ok($sent === 0, 'acknowledgement suppressed when unticked');
$rows[] = $id2 = $svc->recordForShop($order, [$ids['Lines B'] => 1], 'Jan Kowalski', 'gap@example.com', '', 'post', $received, true);
wd_ok($id2 > 0 && $sent === 1, 'acknowledgement sent when ticked');
wd_ok($svc->recordForShop($order, [$ids['Lines A'] => 1], 'Jan', 'gap@example.com', '', 'phone', $received, false) === 0, 'nothing left open: refused');
wd_ok($svc->recordForShop($order, [$ids['Lines A'] => 1], 'Jan', 'gap@example.com', '', 'pigeon', $received, false) === 0, 'unknown channel: refused');
remove_filter('withdraw/send_acknowledgement', $count, 100);

echo "5. order status moves on acceptance when enabled\n";
wd_settings(['period_days' => 14, 'order_status' => 'accepted']);
$status = new OrderStatus($repo);
$status->registerHooks();
$status->onStatusChanged($id, 'partial');
wd_ok(wc_get_order($order->get_id())->get_status() === 'completed', 'partial does not move the order');
$status->onStatusChanged($id, 'accepted');
wd_ok(wc_get_order($order->get_id())->get_status() === OrderStatus::SLUG, 'accepted moves it to withdrawal');
wd_ok(OrderStatus::registered(), 'the status stays registered once used');
$stored = (string) $wpdb->get_var($wpdb->prepare('SELECT status FROM ' . $wpdb->prefix . 'wc_orders WHERE id = %d', $order->get_id())); // phpcs:ignore
wd_ok($stored === '' || $stored === 'wc-' . OrderStatus::SLUG, 'raw stored status is not truncated (' . $stored . ')');
$order = wc_get_order($order->get_id());
$order->update_status('completed');
$order->save();
wd_settings(['period_days' => 14, 'order_status' => 'processed']);
$repo->resolveItems($id, [0 => ['resolution' => 'rejected', 'note' => 'Opened']]);
$rows[] = $mixed = $repo->create($order->get_id(), 'gap@example.com', [$line('Lines A', 1), $line('Lines B', 1)], '', 'r9');
$repo->resolveItems($mixed, [0 => ['resolution' => 'accepted', 'note' => ''], 1 => ['resolution' => 'rejected', 'note' => 'Worn']]);
$repo->updateStatus($mixed, 'processed');
$status->onStatusChanged($mixed, 'processed');
wd_ok(wc_get_order($order->get_id())->get_status() === 'completed', 'partial then processed does not move the order');

foreach ($rows as $r) {
    $wpdb->delete(Migrator::table(), ['id' => $r]); // phpcs:ignore
}
$order->delete(true);
$a->delete(true);
$b->delete(true);
delete_option('withdraw_order_status_used');
update_option(Migrator::OPTION_SETTINGS, $savedSettings);
wd_done();
