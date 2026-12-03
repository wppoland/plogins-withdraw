<?php

declare(strict_types=1);

namespace Withdraw;

defined('ABSPATH') || exit;

/**
 * Version-gated schema installer. Creates the withdrawal-requests table and
 * seeds default settings. Runs on activation and self-heals per-site on boot
 * (Multisite: activation only runs on the main site).
 */
final class Migrator
{
    private const OPTION_VERSION  = 'withdraw_schema_version';
    private const OPTION_SCHEMA_REV = 'withdraw_schema_rev';

    /**
     * Bumped whenever the table shape changes.
     *
     * The plugin VERSION gate alone is not enough: it only re-runs dbDelta when
     * the plugin version moves, so a shipped column change and a version bump
     * have to travel together or the column silently never appears and every
     * insert naming it fails. This revision is the column's own gate.
     */
    private const SCHEMA_REV = 5;

    public const OPTION_SETTINGS  = 'withdraw_settings';

    /** The draft form page seeded on a fresh install, until it is published. */
    public const OPTION_SETUP_PAGE = 'withdraw_setup_page';

    /** Set once the English placeholder texts have been swept, so it runs once. */
    private const OPTION_TEXTS_SWEPT = 'withdraw_texts_swept';

    /**
     * The English sentences that shipped as defaults up to 1.5.0 and were
     * printed to the customer word for word.
     *
     * Matched exactly, so only a shop that never touched them is cleared. A
     * cleared value means "use the generated, translatable text".
     *
     * @var array<string, string>
     */
    private const LEGACY_TEXTS = [
        'intro_text'      => 'Use this form to withdraw from your purchase. Select the items you want to withdraw from and submit the declaration.',
        'model_form_text' => 'Model withdrawal form. To [seller name and address]: I hereby give notice that I withdraw from my contract for the sale of the following goods. Ordered on / received on. Name of consumer. Date.',
    ];

    /**
     * A DRAFT page holding the form, for the shop to review and publish.
     *
     * Never published here: the page is the shop's legal surface, not ours.
     * A page left behind by an earlier install (uninstall keeps content) is
     * reused rather than duplicated.
     */
    private function seedFormPage(): int
    {
        $existing = get_posts([
            'post_type'      => 'page',
            'post_status'    => ['publish', 'draft', 'pending', 'private'],
            's'              => '[withdraw_form]',
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ]);
        if ($existing !== []) {
            return (int) $existing[0];
        }

        $id = wp_insert_post([
            'post_type'    => 'page',
            'post_status'  => 'draft',
            'post_title'   => __('Withdrawal', 'plogins-withdraw'),
            'post_content' => "<!-- wp:shortcode -->\n[withdraw_form]\n<!-- /wp:shortcode -->",
        ]);

        return is_int($id) ? $id : 0;
    }

    public static function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'withdraw_requests';
    }

    public function maybeMigrate(): void
    {
        if (get_option(self::OPTION_SETTINGS, null) === null) {
            /** @var array<string, mixed> $defaults */
            $defaults = require WITHDRAW_DIR . 'config/defaults.php';

            // A fresh install only: an existing install already has the option
            // and keeps every setting it has. Runs per site, because boot()
            // calls this on every site of a network.
            $pageId = $this->seedFormPage();
            if ($pageId > 0) {
                $defaults['form_page_id'] = $pageId;
                // Art. 11a(1) wants the function reachable throughout the
                // period. The link stays hidden while the page is a draft.
                $defaults['footer_link'] = true;
                update_option(self::OPTION_SETUP_PAGE, $pageId);
            }

            add_option(self::OPTION_SETTINGS, $defaults);
        }

        $this->sweepLegacyTexts();

        $revIsStale = (int) get_option(self::OPTION_SCHEMA_REV, 0) < self::SCHEMA_REV;

        if (! $revIsStale && version_compare((string) get_option(self::OPTION_VERSION, ''), VERSION, '>=')) {
            return;
        }

        $this->createTable();
        // Drop the stored rewrite rules instead of flushing now: this runs
        // before the My Account endpoint is registered (and on activation,
        // after init), so a flush here would rebuild the rules without it.
        // WordPress rebuilds them on the next request that reads them.
        delete_option('rewrite_rules');
        update_option(self::OPTION_VERSION, VERSION);
        update_option(self::OPTION_SCHEMA_REV, self::SCHEMA_REV);
    }

    /**
     * Clear the English placeholders a shop never edited.
     *
     * Only an exact match is cleared. A shop that wrote its own wording, or
     * translated the placeholder by hand, keeps every character of it; a shop
     * that left the default gets text in its own language instead of English.
     */
    private function sweepLegacyTexts(): void
    {
        if (get_option(self::OPTION_TEXTS_SWEPT, '') === '1') {
            return;
        }

        $stored = get_option(self::OPTION_SETTINGS, []);
        if (is_array($stored)) {
            $changed = false;
            foreach (self::LEGACY_TEXTS as $key => $legacy) {
                if (isset($stored[$key]) && trim((string) $stored[$key]) === $legacy) {
                    $stored[$key] = '';
                    $changed      = true;
                }
            }
            if ($changed) {
                update_option(self::OPTION_SETTINGS, $stored);
            }
        }

        update_option(self::OPTION_TEXTS_SWEPT, '1');
    }

    private function createTable(): void
    {
        global $wpdb;

        $table   = self::table();
        $charset = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        // dbDelta is intentionally strict about formatting (two spaces after KEY,
        // no backticks on the table name in the CREATE line).
        //
        // `declaration` holds the exact wording shown to the consumer when they
        // declared, so the art. 11a(4) acknowledgement repeats back what was
        // declared instead of words rebuilt later from a changed locale, a
        // renamed product or a reworded template. Same reasoning the plugin
        // already applies to the art. 16(m) consent text.
        //
        // `admin_note` is the shop's own note on the outcome. It is required
        // before a request can be rejected, and the rejection email prints it,
        // because "your withdrawal could not be accepted" with no reason is not
        // an answer the customer can do anything with.
        //
        // `late_submission` marks a declaration taken after the deadline while
        // the shop runs the deadline in advisory mode. `order_hint` is the
        // order number a consumer typed when no order matched (order_id 0).
        // `channel` is how a shop-recorded declaration arrived (phone, post,
        // email, in person); empty for the online form.
        //
        // dbDelta adds new columns to an existing table on the next run, which
        // SCHEMA_REV forces even when the plugin version has not moved.
        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            customer_name varchar(191) NOT NULL DEFAULT '',
            customer_email varchar(191) NOT NULL DEFAULT '',
            token varchar(64) NOT NULL DEFAULT '',
            items longtext NOT NULL,
            reason text NOT NULL,
            declaration longtext NOT NULL,
            admin_note text NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            late_submission tinyint(1) NOT NULL DEFAULT 0,
            order_hint varchar(191) NOT NULL DEFAULT '',
            channel varchar(20) NOT NULL DEFAULT '',
            created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
            PRIMARY KEY  (id),
            KEY order_id (order_id),
            KEY status (status),
            KEY token (token)
        ) {$charset};";

        dbDelta($sql);
    }
}
