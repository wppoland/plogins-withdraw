<?php
/**
 * Order item names in the language the page is read in (1.15.3).
 *
 * Standalone, unlike the wp-env checks next to it: what is under test is one
 * pure function of an order item, and the branches (a translation plugin
 * rewrites the name, no translation plugin, no translation for the product, a
 * translated variation) are cheaper to stub here than to set up in a live
 * shop. The wp-env checks cannot run on a machine without Docker; this one
 * always can.
 *
 * Run:  php tests/order-item-name-check.php
 *
 * existing-checked: tests/item-resolution-check.php - that one needs a live order and asserts what may still be declared; this asserts the rendered name only.
 *
 * @package Withdraw/Tests
 */

declare(strict_types=1);

namespace {
    define('ABSPATH', __DIR__);

    ini_set('zend.assertions', '1');
    ini_set('assert.exception', '1');

    /** @var array<string, callable> */
    $GLOBALS['filters'] = [];

    /** @var array<int, WC_Product> */
    $GLOBALS['products'] = [];

    function add_filter_for_check(string $hook, callable $callback): void
    {
        $GLOBALS['filters'][$hook] = $callback;
    }

    function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
    {
        return isset($GLOBALS['filters'][$hook]) ? $GLOBALS['filters'][$hook]($value, ...$args) : $value;
    }

    function wc_get_product(int $id): WC_Product|false
    {
        return $GLOBALS['products'][$id] ?? false;
    }

    class WC_Order_Item_Product
    {
        public function __construct(
            private string $storedName,
            private int $productId,
            private int $variationId = 0,
            private ?WC_Product $original = null,
        ) {
        }

        public function get_name(): string
        {
            return $this->storedName;
        }

        public function get_product_id(): int
        {
            return $this->productId;
        }

        public function get_variation_id(): int
        {
            return $this->variationId;
        }

        public function get_product(): ?WC_Product
        {
            return $this->original;
        }
    }

    class WC_Product
    {
        public function __construct(private string $name)
        {
        }

        public function get_name(): string
        {
            return $this->name;
        }
    }
}

namespace {
    require __DIR__ . '/../src/Service/OrderItemName.php';

    use Withdraw\Service\OrderItemName;

    // A shop with no translation plugin, an order placed in German, product
    // since renamed to "Kanne".
    $GLOBALS['products'][10] = new WC_Product('Kanne');
    $plain = new WC_Order_Item_Product('Kaffeetasse', 10, 0, new WC_Product('Kanne'));

    assert('Kaffeetasse' === OrderItemName::of($plain), 'no translation plugin keeps the stored name');

    // 2. The core filter rewrites the name (WPML or Polylang): that answer wins.
    add_filter_for_check(
        'woocommerce_order_item_name',
        static function (string $name, WC_Order_Item_Product $line, bool $visible): string {
            assert(! $visible, 'the name is asked for plain, without a product link');

            return 'Kubek';
        },
    );
    assert('Kubek' === OrderItemName::of($plain), 'the woocommerce_order_item_name filter wins');

    // 3. A translation plugin that rewrites nothing, and no translation:
    //    the stored name stays, even though the product was renamed.
    $GLOBALS['filters'] = [];
    if (! defined('POLYLANG_VERSION')) {
        define('POLYLANG_VERSION', '3.6');
    }
    assert('Kaffeetasse' === OrderItemName::of($plain), 'no translation for the product keeps the stored name');

    // 4. The product has a translation in the current language.
    $GLOBALS['products'][20] = new WC_Product('Filiżanka');
    add_filter_for_check(
        'wpml_object_id',
        static fn (int $id): int => 10 === $id ? 20 : $id,
    );
    assert('Filiżanka' === OrderItemName::of($plain), 'the translated product name is used');

    // 5. A variation keeps the attribute suffix the order recorded. The order
    //    line's own product is the variation, whose name already carries the
    //    attributes, so the parent has to be read by id.
    $GLOBALS['products'][10] = new WC_Product('Tasse');
    $variation = new WC_Order_Item_Product('Tasse - Blau, XL', 10, 55, new WC_Product('Tasse - Blau, XL'));
    assert('Filiżanka - Blau, XL' === OrderItemName::of($variation), 'a translated variation keeps its attributes');

    // 6. A stored name that does not start with the product name is left alone,
    //    rather than replacing what the order says with a guess.
    $GLOBALS['products'][10] = new WC_Product('Neue Tasse');
    $renamed = new WC_Order_Item_Product('Alte Tasse - Blau', 10, 55, new WC_Product('Alte Tasse - Blau'));
    assert('Alte Tasse - Blau' === OrderItemName::of($renamed), 'an unrebuildable variation keeps the stored name');

    // 7. A product deleted from the catalogue falls back to the stored name.
    $GLOBALS['products'][20] = null;
    unset($GLOBALS['products'][20]);
    assert('Kaffeetasse' === OrderItemName::of($plain), 'a missing translation keeps the stored name');

    echo "order item name: OK\n";
}
