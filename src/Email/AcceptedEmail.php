<?php

declare(strict_types=1);

namespace Withdraw\Email;

use Withdraw\Service\ReturnPolicy;

defined('ABSPATH') || exit;

/**
 * Sent when the shop accepts a withdrawal.
 *
 * The only status message with a template of its own, because it is the only one
 * that has to carry art. 14(1) information: by when the goods go back, where
 * they go, and who pays for sending them.
 */
final class AcceptedEmail extends AbstractStatusEmail
{
    /**
     * Art. 14(1): 14 days from the day the consumer communicated the
     * withdrawal.
     *
     * Deliberately not the `period_days` setting. That measures the withdrawal
     * window, a different clock that starts at delivery, and reusing it here
     * would state a return deadline the law does not give.
     */
    private const RETURN_DAYS = 14;

    public function __construct()
    {
        $this->id             = 'withdraw_accepted';
        $this->title          = __('Withdrawal accepted', 'plogins-withdraw');
        $this->description    = __('Sent to the customer when you accept a withdrawal, in full or in part. It states the return deadline, the return address and who bears the cost of sending the goods back, which is what Article 14(1) asks for. Set the address and the cost rule under WooCommerce, Withdrawal.', 'plogins-withdraw');
        $this->template_html  = 'emails/withdraw-accepted.php';
        $this->template_plain = 'emails/plain/withdraw-accepted.php';

        parent::__construct();
    }

    protected function status(): string
    {
        return 'accepted';
    }

    protected function answers(): array
    {
        return ['accepted', 'partial'];
    }

    private function partial(): bool
    {
        return is_object($this->request) && (string) ($this->request->status ?? '') === 'partial';
    }

    protected function get_default_body(): string
    {
        return $this->partial()
            ? __('Your withdrawal has been partly accepted. The list below shows which items were accepted and, for any that were not, why.', 'plogins-withdraw')
            : __('Your withdrawal has been accepted.', 'plogins-withdraw');
    }

    /**
     * A partial acceptance gets its own subject and heading, because a shop's
     * saved "has been accepted" wording would tell the customer more than the
     * shop decided.
     */
    public function get_subject(): string
    {
        return $this->partial()
            ? $this->format_string(__('Your withdrawal for order #{order_number} has been partly accepted', 'plogins-withdraw'))
            : (string) parent::get_subject();
    }

    public function get_heading(): string
    {
        return $this->partial()
            ? $this->format_string(__('Withdrawal partly accepted', 'plogins-withdraw'))
            : (string) parent::get_heading();
    }

    public function get_default_subject(): string
    {
        return __('Your withdrawal for order #{order_number} has been accepted', 'plogins-withdraw');
    }

    public function get_default_heading(): string
    {
        return __('Withdrawal accepted', 'plogins-withdraw');
    }

    /**
     * The return deadline, counted from the declaration and never from the send.
     *
     * The 14 days run from the day the consumer said they were withdrawing, not
     * from the day the shop got around to accepting it, so a message sent a week
     * later still names the real date. 0 when the row carries no timestamp,
     * which suppresses the sentence rather than inventing a date.
     */
    public function returnDeadline(): int
    {
        $submitted = $this->submittedAt();

        return $submitted > 0 ? $submitted + (self::RETURN_DAYS * DAY_IN_SECONDS) : 0;
    }

    /** @return array<string, mixed> */
    protected function templateVars(bool $plainText): array
    {
        return array_merge(parent::templateVars($plainText), [
            'declaration'      => (string) ($this->request->declaration ?? ''),
            'submitted_at'     => $this->submittedAt(),
            'items'            => $this->items(),
            'return_deadline'  => $this->returnDeadline(),
            'return_days'      => self::RETURN_DAYS,
            // Resolved here so a theme override of the template receives exactly
            // what the shop was shown on the settings screen.
            'return_address'   => ReturnPolicy::address(),
            'return_cost_text' => ReturnPolicy::costSentence(),
            'goods_back'       => $this->goodsBack(),
        ]);
    }

    /**
     * Whether anything withdrawn has to be sent back: false only when every
     * withdrawn line is a virtual product, which has no goods to return.
     * A deleted product or an unknown line counts as goods.
     */
    public function goodsBack(): bool
    {
        $decoded = json_decode((string) ($this->request->items ?? ''), true);
        if (! $this->object instanceof \WC_Order || ! is_array($decoded) || $decoded === []) {
            return true;
        }

        foreach ($decoded as $item) {
            // A rejected line stays with the customer.
            if (is_array($item) && ($item['resolution'] ?? '') === 'rejected') {
                continue;
            }
            $line    = is_array($item) ? $this->object->get_item((int) ($item['item_id'] ?? 0)) : false;
            $product = $line instanceof \WC_Order_Item_Product ? $line->get_product() : null;
            if (! $product instanceof \WC_Product || ! $product->is_virtual()) {
                return true;
            }
        }

        return false;
    }
}
