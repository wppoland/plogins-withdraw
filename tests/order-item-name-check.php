<?php
/**
 * Order item names in the language the page is read in (1.15.3).
 *
 * Standalone, unlike the wp-env checks next to it: what is under test is one
 * pure function of an order item, and the three branches (a translation plugin
 * rewrites the name, no translation plugin, a translation plugin that rewrites
 * nothing) are cheaper to stub here than to set up in a live shop. The wp-env
 * checks cannot run on a machine without Docker; this one always can.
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

    /** @var list<string> */
    $GLOBALS['filters'] = [];

    function add_filter_for_check(string $hook, callable $callback): void
    {
        $GLOBALS['filters'][$hook] = $callback;
    }

    function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
    {
        return isset($GLOBALS['filters'][$hook]) ? $GLOBALS['filters'][$hook]($value, ...$args) : $value;
    }

    class WC_Order_Item_Product
    {
        public function __construct(
            private string $storedName,
            private ?WC_Product $product = null,
        ) {
        }

        public function get_name(): string
        {
            return $this->storedName;
        }

        public function get_product(): ?WC_Product
        {
            return $this->product;
        }
    }

    class WC_Product
    {
        public function __construct(private string $currentLanguageName)
        {
        }

        public function get_name(): string
        {
            return $this->currentLanguageName;
        }
    }
}

namespace {
    require __DIR__ . '/../src/Service/OrderItemName.php';

    use Withdraw\Service\OrderItemName;

    $item = new WC_Order_Item_Product('Kaffeetasse', new WC_Product('Filiżanka'));

    // 1. Monolingual: the name stored on the order wins, even after a rename.
    assert('Kaffeetasse' === OrderItemName::of($item), 'no translation plugin keeps the stored name');

    // 2. Core filter rewrites the name (WPML/Polylang): that answer wins.
    add_filter_for_check(
        'woocommerce_order_item_name',
        static function (string $name, WC_Order_Item_Product $line, bool $visible): string {
            assert(! $visible, 'the name is asked for plain, without a product link');

            return 'Kubek';
        },
    );
    assert('Kubek' === OrderItemName::of($item), 'the woocommerce_order_item_name filter wins');

    // 3. Translation plugin active but the name not rewritten by it: the
    //    product in the current language is used instead.
    $GLOBALS['filters'] = [];
    if (! defined('POLYLANG_VERSION')) {
        define('POLYLANG_VERSION', '3.6');
    }
    assert('Filiżanka' === OrderItemName::of($item), 'an active translation plugin falls back to the product name');

    // 4. A product deleted from the catalogue leaves the stored name intact.
    $orphan = new WC_Order_Item_Product('Kaffeetasse', null);
    assert('Kaffeetasse' === OrderItemName::of($orphan), 'a deleted product keeps the stored name');

    echo "order item name: OK\n";
}
