<?php

declare(strict_types=1);

namespace Withdraw\Service;

defined('ABSPATH') || exit;

/**
 * The product name of an order line, in the language the page is viewed in.
 *
 * WooCommerce stores the product name on the order line at the moment the
 * order is placed, so an order placed in German keeps a German item name even
 * when the customer opens the withdrawal form on the Polish site. The name is
 * not wrong, it is only frozen in one language.
 *
 * Two routes back to the current language, in this order:
 *
 * 1. `woocommerce_order_item_name`, the filter WooCommerce core itself applies
 *    when it prints an item, and the one WPML and Polylang for WooCommerce
 *    hook. When one of them rewrites the name, that answer wins.
 * 2. The product itself, read again in the current language. Only done when a
 *    multilingual plugin is active, so a monolingual shop always keeps exactly
 *    the name stored on the order (a product renamed after the order must not
 *    rewrite the record of what was bought).
 *
 * existing-checked: src/Service/WithdrawalService.php - the name is read there
 * and printed in templates, admin and emails, so a per-call-site copy of this
 * logic would be six copies that drift apart.
 */
final class OrderItemName
{
    public static function of(\WC_Order_Item_Product $item): string
    {
        $stored = (string) $item->get_name();

        /**
         * Filters the order item name, as WooCommerce does when it prints one.
         *
         * @param string                 $name      The name stored on the order line.
         * @param \WC_Order_Item_Product $item      The order line.
         * @param bool                   $is_visible Whether the product is visible; false keeps the name plain.
         */
        $filtered = (string) apply_filters('woocommerce_order_item_name', $stored, $item, false);

        if ($filtered !== $stored || ! self::multilingual()) {
            return $filtered;
        }

        $product = $item->get_product();

        if ($product instanceof \WC_Product) {
            $translated = trim((string) $product->get_name());

            if ('' !== $translated) {
                return $translated;
            }
        }

        return $stored;
    }

    /**
     * Whether a plugin that can serve the same product in more than one
     * language is active.
     */
    private static function multilingual(): bool
    {
        return defined('ICL_SITEPRESS_VERSION')
            || defined('POLYLANG_VERSION')
            || function_exists('pll_current_language')
            || function_exists('wpml_get_current_language');
    }
}
