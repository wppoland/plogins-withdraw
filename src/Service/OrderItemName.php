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
 * 2. The translation of the product, which the multilingual plugin knows by
 *    id. Used only when it is a different product, never as a fresh read of the
 *    same one: a product renamed after the order must not change the record of
 *    what was bought. A monolingual shop never reaches this step.
 *
 * A variation keeps the attribute suffix the order recorded ("Shirt - Blue,
 * XL"), so the translated parent name is only prefixed, never substituted.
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

        $productId = (int) $item->get_product_id();
        $translatedId = self::translatedId($productId);

        if ($translatedId <= 0 || $translatedId === $productId) {
            return $stored;
        }

        $translated = wc_get_product($translatedId);

        if (! $translated instanceof \WC_Product) {
            return $stored;
        }

        $name = trim((string) $translated->get_name());

        if ('' === $name) {
            return $stored;
        }

        if ((int) $item->get_variation_id() <= 0) {
            return $name;
        }

        // A variation: keep the attribute suffix the order recorded. The
        // parent is read by id, because the order line's own product is the
        // variation, whose name already carries the attributes.
        $parent = wc_get_product($productId);
        $originalName = $parent instanceof \WC_Product ? (string) $parent->get_name() : '';

        if ('' === $originalName || 0 !== strpos($stored, $originalName)) {
            return $stored;
        }

        return $name . substr($stored, strlen($originalName));
    }

    /**
     * The product id in the current language, or the same id when there is no
     * translation. Both WPML and Polylang answer for the current language.
     */
    private static function translatedId(int $productId): int
    {
        if ($productId <= 0) {
            return 0;
        }

        /**
         * WPML's lookup, also the filter its own `wpml_object_id` wrappers use.
         * Returns the original id when the product is not translated.
         */
        $translated = apply_filters('wpml_object_id', $productId, 'product', true);

        if (is_numeric($translated) && (int) $translated > 0) {
            return (int) $translated;
        }

        if (function_exists('pll_get_post')) {
            $polylang = pll_get_post($productId);

            if (is_numeric($polylang) && (int) $polylang > 0) {
                return (int) $polylang;
            }
        }

        return $productId;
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
