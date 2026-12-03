<?php

declare(strict_types=1);

namespace Withdraw\Service;

use Withdraw\Migrator;

defined('ABSPATH') || exit;

/**
 * Data access for withdrawal requests. All queries are prepared; the table name
 * comes from Migrator::table() (interpolated, not user input).
 */
final class RequestRepository
{
    /**
     * `cancelled` is set only by the customer (cancel()), while a request is
     * still pending. It covers nothing in committedQuantities(), so the same
     * goods can be declared again.
     */
    public const STATUSES = ['pending', 'accepted', 'partial', 'rejected', 'processed', 'cancelled'];

    /**
     * How a shop-recorded declaration reached the shop. An empty channel is
     * the online form, which is every row stored before 1.14.0.
     */
    public const CHANNELS = ['phone', 'post', 'email', 'in_person'];

    /** The translated name of a status, shared by the order column and My Account. */
    public static function statusLabel(string $status): string
    {
        $labels = [
            'pending'   => _x('Pending', 'withdrawal request status', 'plogins-withdraw'),
            'accepted'  => _x('Accepted', 'withdrawal request status', 'plogins-withdraw'),
            'partial'   => _x('Partially accepted', 'withdrawal request status', 'plogins-withdraw'),
            'rejected'  => _x('Rejected', 'withdrawal request status', 'plogins-withdraw'),
            'processed' => _x('Processed', 'withdrawal request status', 'plogins-withdraw'),
            'cancelled' => _x('Cancelled', 'withdrawal request status', 'plogins-withdraw'),
        ];

        return $labels[$status] ?? ucfirst($status);
    }

    /** The translated name of a declaration channel; the online form for ''. */
    public static function channelLabel(string $channel): string
    {
        $labels = [
            'phone'     => __('By phone', 'plogins-withdraw'),
            'post'      => __('By post', 'plogins-withdraw'),
            'email'     => __('By email', 'plogins-withdraw'),
            'in_person' => __('In person', 'plogins-withdraw'),
        ];

        return $labels[$channel] ?? __('Online form', 'plogins-withdraw');
    }

    /** One line's decision in a sentence: "Accepted", or "Not accepted: <reason>". */
    public static function outcomeText(string $resolution, string $note): string
    {
        return match ($resolution) {
            'accepted' => __('Accepted', 'plogins-withdraw'),
            /* translators: %s: the shop's reason for not accepting this item */
            'rejected' => sprintf(__('Not accepted: %s', 'plogins-withdraw'), $note),
            default    => __('Not decided yet', 'plogins-withdraw'),
        };
    }

    /**
     * The status a set of per-line decisions adds up to: every line accepted,
     * every line rejected, or a mix. '' while any line is undecided.
     *
     * @param array<int, mixed> $items Decoded `items` column.
     */
    public static function outcome(array $items): string
    {
        $seen = [];
        foreach ($items as $item) {
            $resolution = is_array($item) ? (string) ($item['resolution'] ?? '') : '';
            if (! in_array($resolution, ['accepted', 'rejected'], true)) {
                return '';
            }
            $seen[$resolution] = true;
        }

        if (count($seen) !== 1) {
            return $seen === [] ? '' : 'partial';
        }

        return (string) array_key_first($seen);
    }

    /**
     * The declared lines with their per-line decision, for the customer and
     * the shop. Empty unless the request was decided line by line (a mix, or
     * a reason on a line): a whole-request decision says it once, above.
     *
     * @return list<array{name:string, qty:int, resolution:string, note:string}>
     */
    public static function itemOutcomes(object $request): array
    {
        $items = json_decode((string) ($request->items ?? ''), true);
        if (! is_array($items) || $items === []) {
            return [];
        }

        $out      = [];
        $perLine  = false;
        $resolved = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $resolution = (string) ($item['resolution'] ?? '');
            $note       = (string) ($item['resolution_note'] ?? '');
            $resolved[$resolution] = true;
            $perLine = $perLine || $note !== '';
            $out[]   = [
                'name'       => (string) ($item['name'] ?? ''),
                'qty'        => (int) ($item['qty'] ?? 0),
                'resolution' => $resolution,
                'note'       => $note,
            ];
        }

        return $perLine || count($resolved) > 1 ? $out : [];
    }

    /**
     * Store a declaration.
     *
     * `$declaration` is the exact text the consumer was shown and confirmed. It
     * is frozen here rather than rebuilt at send time, because art. 11a(4) makes
     * the acknowledgement the consumer's proof: it has to repeat back the words
     * that were on screen, not words a later locale, a renamed product or a
     * reworded template would produce.
     *
     * @param array<int, array{product_id:int, name:string, qty:int}> $items
     */
    public function create(int $orderId, string $email, array $items, string $reason, string $token, string $name = '', string $declaration = '', bool $late = false, string $orderHint = '', string $channel = '', string $receivedAt = ''): int
    {
        global $wpdb;

        $now = current_time('mysql');
        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            Migrator::table(),
            [
                'order_id'       => $orderId,
                'customer_name'  => $name,
                'customer_email' => $email,
                'token'          => $token,
                'items'          => (string) wp_json_encode(array_values($items)),
                'reason'         => $reason,
                'declaration'    => $declaration,
                'status'         => 'pending',
                'late_submission' => $late ? 1 : 0,
                // The order number as typed, kept only when no order matched
                // (order_id 0), so the shop can match it by hand.
                'order_hint'     => $orderHint,
                // '' is the online form. A shop-recorded declaration also
                // carries the moment the shop received it as created_at,
                // because every deadline counts from that moment, not from
                // when someone typed it in.
                'channel'        => $channel,
                'created_at'     => $receivedAt !== '' ? $receivedAt : $now,
                'updated_at'     => $now,
            ],
            ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s'],
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * Move a request to a new status, with the shop's note on the outcome.
     *
     * The note is written whenever one is supplied, and left alone when it is
     * not, so re-saving a status without retyping the note does not wipe it.
     */
    public function updateStatus(int $id, string $status, ?string $note = null): bool
    {
        // Cancelled only goes through cancel(), from pending, so
        // withdraw/cancelled always fires; it is never undone, which would
        // count the cancelled goods again.
        if ($status === 'cancelled' || ! in_array($status, self::STATUSES, true)) {
            return false;
        }
        $current = $this->find($id);
        if (is_object($current) && $current->status === 'cancelled') {
            return false;
        }
        global $wpdb;

        $data    = ['status' => $status, 'updated_at' => current_time('mysql')];
        $formats = ['%s', '%s'];

        if ($note !== null) {
            $data['admin_note'] = $note;
            $formats[]          = '%s';
        }

        // A whole-request decision is a decision on every line, so the lines
        // never disagree with the request. Back to pending clears them;
        // processed keeps whatever was decided.
        if (is_object($current) && in_array($status, ['pending', 'accepted', 'rejected'], true)) {
            $items = json_decode((string) $current->items, true);
            if (is_array($items) && $items !== []) {
                foreach ($items as $i => $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    unset($item['resolution'], $item['resolution_note']);
                    if ($status !== 'pending') {
                        $item['resolution'] = $status;
                    }
                    $items[$i] = $item;
                }
                $data['items'] = (string) wp_json_encode(array_values($items));
                $formats[]     = '%s';
            }
        }

        return false !== $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            Migrator::table(),
            $data,
            ['id' => $id],
            $formats,
            ['%d'],
        );
    }

    /**
     * The customer's cancellation: pending to cancelled, and nothing else.
     *
     * The status test sits in the UPDATE itself, so a shop decision saved a
     * moment earlier wins and the cancel changes no row. True only when this
     * call made the change.
     */
    public function cancel(int $id): bool
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $changed = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = 'cancelled', updated_at = %s WHERE id = %d AND status = 'pending'",
            Migrator::table(),
            current_time('mysql'),
            $id,
        ));

        return $changed === 1;
    }

    /**
     * Decide each declared line: accepted, or rejected with its reason.
     *
     * Writes the lines and the status they add up to in one UPDATE, and only
     * when every line is decided. Returns that status, or '' when nothing was
     * written (unknown or cancelled request, a line left undecided, a
     * rejected line with no reason).
     *
     * @param array<int, array{resolution:string, note:string}> $decisions Keyed by the line's position in `items`.
     */
    public function resolveItems(int $id, array $decisions, string $note = ''): string
    {
        $current = $this->find($id);
        if (! is_object($current) || $current->status === 'cancelled') {
            return '';
        }
        $items = json_decode((string) $current->items, true);
        if (! is_array($items) || $items === []) {
            return '';
        }

        foreach (array_values($items) as $i => $item) {
            $resolution = (string) ($decisions[$i]['resolution'] ?? '');
            $reason     = trim((string) ($decisions[$i]['note'] ?? ''));
            if (! is_array($item) || ! in_array($resolution, ['accepted', 'rejected'], true) || ($resolution === 'rejected' && $reason === '')) {
                return '';
            }
            $item['resolution']      = $resolution;
            $item['resolution_note'] = $resolution === 'rejected' ? $reason : '';
            $items[$i]               = $item;
        }

        $status = self::outcome($items);
        global $wpdb;
        $written = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            Migrator::table(),
            [
                'items'      => (string) wp_json_encode(array_values($items)),
                'status'     => $status,
                'admin_note' => $note,
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $id],
            ['%s', '%s', '%s', '%s'],
            ['%d'],
        );

        return $written === false ? '' : $status;
    }

    /**
     * Every request on one order, newest first, for the order screen.
     *
     * @return list<object>
     */
    public function onOrder(int $orderId): array
    {
        if ($orderId < 1) {
            return [];
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE order_id = %d ORDER BY id DESC LIMIT 50',
            Migrator::table(),
            $orderId,
        ));

        return is_array($rows) ? array_values($rows) : [];
    }

    /** @return object|null */
    public function find(int $id): ?object
    {
        global $wpdb;
        $table = Migrator::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id = %d", $table, $id));

        return $row ?: null;
    }

    /**
     * Id of a pending declaration with exactly this order, address and text, or 0.
     *
     * A confirm POST can arrive twice (refresh, double click, back and resubmit).
     * Before 1.8.0 any open request blocked the order, so the replay was refused;
     * with partial withdrawals it would declare the same goods a second time.
     */
    public function pendingDuplicate(int $orderId, string $email, string $declaration): int
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE order_id = %d AND customer_email = %s AND declaration = %s AND status = 'pending' ORDER BY id DESC LIMIT 1",
            Migrator::table(),
            $orderId,
            $email,
            $declaration,
        ));
    }

    /**
     * Quantity per order line already covered by a pending, accepted, partly
     * accepted or processed declaration. Rejected ones cover nothing, and
     * neither does a line rejected inside a partly accepted one.
     *
     * Rows stored before 1.6.0 carry no line id. An open one of those makes the
     * answer unknown (null), and the caller then refuses as it always did;
     * a processed one is ignored, as it always was.
     *
     * @return array<int,int>|null
     */
    public function committedQuantities(int $orderId): ?array
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT items, status FROM %i WHERE order_id = %d AND status IN ('pending','accepted','partial','processed')",
            Migrator::table(),
            $orderId,
        ));

        $out = [];
        foreach ((array) $rows as $row) {
            $items = json_decode((string) $row->items, true);
            foreach (is_array($items) ? $items : [] as $item) {
                if (! is_array($item) || ! isset($item['item_id'])) {
                    if ($row->status !== 'processed') {
                        return null;
                    }
                    continue;
                }
                if (($item['resolution'] ?? '') === 'rejected') {
                    continue;
                }
                $id       = (int) $item['item_id'];
                $out[$id] = ($out[$id] ?? 0) + (int) ($item['qty'] ?? 0);
            }
        }

        return $out;
    }

    /**
     * @param array{status?:string, search?:string, limit?:int, offset?:int} $args
     * @return array<int, object>
     */
    public function all(array $args = []): array
    {
        global $wpdb;
        $table  = Migrator::table();
        $limit  = max(1, min(200, (int) ($args['limit'] ?? 50)));
        $offset = max(0, (int) ($args['offset'] ?? 0));

        $where  = '1=1';
        $params = [];
        if (! empty($args['status']) && in_array($args['status'], self::STATUSES, true)) {
            $where   .= ' AND status = %s';
            $params[] = $args['status'];
        }
        if (! empty($args['search'])) {
            $where   .= ' AND (customer_email LIKE %s OR order_id = %d)';
            $params[] = '%' . $wpdb->esc_like((string) $args['search']) . '%';
            $params[] = (int) $args['search'];
        }
        $params[] = $limit;
        $params[] = $offset;
        array_unshift($params, $table);

        // $where is built only from hard-coded SQL fragments (' AND status = %s', ' AND (customer_email LIKE %s OR order_id = %d)') with placeholders; every bound value goes through $params into $wpdb->prepare(). No user input is interpolated.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where contains only trusted hard-coded fragments with placeholders; values bound via $params.
        $sql = "SELECT * FROM %i WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where is trusted hard-coded SQL with placeholders only.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- $sql is trusted hard-coded SQL with placeholders; values bound via $params through prepare().
        $rows = $wpdb->get_results($wpdb->prepare($sql, $params));

        return is_array($rows) ? $rows : [];
    }

    /**
     * How many rows a given all() call would match, ignoring limit and offset.
     *
     * Same WHERE, built the same way, because a pager that counts something
     * other than what the list shows sends people to empty pages.
     *
     * @param array{status?:string, search?:string} $args
     */
    public function total(array $args = []): int
    {
        global $wpdb;
        $table  = Migrator::table();
        $where  = '1=1';
        $params = [];

        if (! empty($args['status']) && in_array($args['status'], self::STATUSES, true)) {
            $where   .= ' AND status = %s';
            $params[] = $args['status'];
        }
        if (! empty($args['search'])) {
            $where   .= ' AND (customer_email LIKE %s OR order_id = %d)';
            $params[] = '%' . $wpdb->esc_like((string) $args['search']) . '%';
            $params[] = (int) $args['search'];
        }
        array_unshift($params, $table);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where contains only trusted hard-coded fragments with placeholders; values bound via $params.
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE {$where}", $params));
    }

    /** @return array<string, int> status => count */
    public function counts(): array
    {
        global $wpdb;
        $table = Migrator::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results($wpdb->prepare("SELECT status, COUNT(*) AS n FROM %i GROUP BY status", $table));

        $out = array_fill_keys(self::STATUSES, 0);
        foreach ((array) $rows as $r) {
            $out[$r->status] = (int) $r->n;
        }
        return $out;
    }

    /**
     * @return list<object>
     */
    public function findByEmail(string $email, int $limit = 100, int $offset = 0): array
    {
        global $wpdb;
        $table  = Migrator::table();
        $limit  = max(1, $limit);
        $offset = max(0, $offset);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE customer_email = %s ORDER BY id ASC LIMIT %d OFFSET %d',
                $table,
                $email,
                $limit,
                $offset,
            ),
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * Strip a person out of their declarations.
     *
     * The declaration text quotes the consumer's name and email address back
     * (Art. 11a(2)), so blanking the two columns alone left both readable in
     * the stored statement while the eraser reported the email as cleared.
     * Order id, items, status and dates stay as the trader's record.
     */
    public function anonymizeByEmail(string $email): int
    {
        global $wpdb;
        $table = Migrator::table();

        $count = 0;
        foreach ($this->findByEmail($email, PHP_INT_MAX) as $row) {
            // Whole words only, so a short name cannot eat letters out of the
            // surrounding sentence.
            $declaration = (string) $row->declaration;
            foreach ([(string) $row->customer_email, (string) $row->customer_name] as $needle) {
                if (trim($needle) !== '') {
                    $declaration = (string) preg_replace('/(?<![\\w@.])' . preg_quote(trim($needle), '/') . '(?![\\w@])/iu', '[removed]', $declaration);
                }
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $updated = $wpdb->update(
                $table,
                [
                    'customer_email' => 'anonymized@privacy.invalid',
                    'customer_name'  => '',
                    'reason'         => '',
                    'declaration'    => $declaration,
                ],
                ['id' => (int) $row->id],
                ['%s', '%s', '%s', '%s'],
                ['%d'],
            );
            if ($updated !== false) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * A signed-in customer's requests, newest first, for the My Account list.
     *
     * Scoped by the orders the user owns (customer_id), never by email: a guest
     * order or a declaration typed with the same address was never theirs to
     * read. User 0 would select every guest order, so it gets nothing.
     *
     * shortcut: only the newest 500 orders are looked at, raise it if a shop
     * has customers with more orders than that still inside a withdrawal period.
     *
     * @return list<object>
     */
    public function forCustomer(int $userId, int $limit = 20, int $offset = 0): array
    {
        if ($userId < 1) {
            return [];
        }

        /** @var array<int|string>|\stdClass $orderIds 'return' => 'ids' gives ids, not orders. */
        $orderIds = wc_get_orders([
            'customer_id' => $userId,
            'type'        => 'shop_order',
            'status'      => array_keys(wc_get_order_statuses()),
            'limit'       => 500,
            'return'      => 'ids',
        ]);
        $clean = array_values(array_filter(array_map('intval', is_array($orderIds) ? $orderIds : []), static fn (int $id): bool => $id > 0));
        if ($clean === []) {
            return [];
        }

        global $wpdb;
        $placeholders = implode(',', array_fill(0, count($clean), '%d'));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one array holds every replacement.
                "SELECT * FROM %i WHERE order_id IN ($placeholders) ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is only '%d' repeated and joined by commas, every value goes through prepare().
                array_merge([Migrator::table()], $clean, [max(1, $limit), max(0, $offset)]),
            ),
        );

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * Every request on one order made from its billing address, newest first:
     * what a one-time order link may open the status page for.
     *
     * @return list<object>
     */
    public function forOrder(int $orderId, string $email): array
    {
        if ($orderId < 1 || $email === '') {
            return [];
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE order_id = %d AND LOWER(customer_email) = %s ORDER BY id DESC LIMIT 50',
            Migrator::table(),
            $orderId,
            strtolower(trim($email)),
        ));

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * Read the newest withdrawal request for each order in the given list.
     *
     * @param list<int> $orderIds
     * @return array<int, array{id:int, status:string, late_submission:int}>
     */
    public function forOrders(array $orderIds): array
    {
        $clean = array_values(array_filter(array_map('intval', $orderIds), static fn (int $id): bool => $id > 0));
        if ($clean === []) {
            return [];
        }

        global $wpdb;
        $table        = Migrator::table();
        $placeholders = implode(',', array_fill(0, count($clean), '%d'));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, order_id, status, late_submission FROM %i WHERE order_id IN ($placeholders) ORDER BY id DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is only '%d' repeated and joined by commas, every value goes through prepare().
                array_merge([$table], $clean),
            ),
        );

        $out = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $oid = (int) $r->order_id;
                if (! isset($out[$oid])) {
                    $out[$oid] = [
                        'id'              => (int) $r->id,
                        'status'          => (string) $r->status,
                        'late_submission' => (int) $r->late_submission,
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Verifiable SHA-256 receipt hash over the declaration record.
     *
     * Art. 11a(4) makes the acknowledgement the consumer's proof: a SHA-256
     * digest over the declaration fields provides an immutable verification code
     * for both consumer and merchant records.
     *
     * @param object|array<string, mixed> $request
     */
    public static function receiptHash(object|array $request): string
    {
        $token = is_object($request) ? (string) ($request->token ?? '') : (string) ($request['token'] ?? '');
        if (strlen($token) === 64 && ctype_xdigit($token)) {
            return $token;
        }

        $orderId     = is_object($request) ? (int) ($request->order_id ?? 0) : (int) ($request['order_id'] ?? 0);
        $email       = is_object($request) ? (string) ($request->customer_email ?? '') : (string) ($request['customer_email'] ?? '');
        $declaration = is_object($request) ? (string) ($request->declaration ?? '') : (string) ($request['declaration'] ?? '');
        $createdAt   = is_object($request) ? (string) ($request->created_at ?? '') : (string) ($request['created_at'] ?? '');

        return hash('sha256', $orderId . '|' . $email . '|' . $declaration . '|' . $createdAt);
    }
}
