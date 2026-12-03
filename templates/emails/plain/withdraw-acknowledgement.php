<?php
/**
 * Withdrawal acknowledgement email (plain text).
 *
 * Mirror of the HTML twin: the same art. 11a(4) record, the declaration as it
 * was made and the date and time it was submitted.
 *
 * Override at yourtheme/woocommerce/emails/plain/withdraw-acknowledgement.php.
 *
 * @var \WC_Order|null $order
 * @var object|null    $request
 * @var bool           $unverified   true when the declaration matched no order: nothing the visitor typed is shown
 * @var string         $order_number
 * @var string         $declaration
 * @var int            $submitted_at
 * @var string         $receipt_hash
 * @var string         $status_url
 * @var array<int, array{name:string, qty:int}> $items
 * @var string         $reason
 * @var string         $email_heading
 * @var string         $additional_content
 * @var bool           $plain_text
 * @var \WC_Email|null $email
 *
 * @package Withdraw/Templates/Emails
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$withdraw_submitted = $submitted_at > 0
    ? date_i18n((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $submitted_at)
    : '';

echo '= ' . esc_html(wp_strip_all_tags($email_heading)) . " =\n\n";

if (! empty($unverified)) {
    echo esc_html__('We received a withdrawal declaration sent with this email address. It did not match an order automatically, so we will match it by hand and reply to this address.', 'plogins-withdraw') . "\n\n";
    echo esc_html__('If you did not send it, you can ignore this message.', 'plogins-withdraw') . "\n\n";
} else {
    echo esc_html(sprintf(
        /* translators: %s: order number */
        __('We received your withdrawal declaration for order #%s.', 'plogins-withdraw'),
        $order_number,
    )) . "\n\n";
}

if ($withdraw_submitted !== '') {
    echo esc_html(sprintf(
        // A declaration the shop recorded was received, not submitted online.
        '' !== (string) ($request->channel ?? '')
            /* translators: %s: date and time the shop received the declaration */
            ? __('Received by us on %s.', 'plogins-withdraw')
            /* translators: %s: submission date and time */
            : __('Submitted on %s.', 'plogins-withdraw'),
        $withdraw_submitted,
    )) . "\n\n";
}

if (! empty($status_url)) {
    echo esc_html__('Follow or cancel this withdrawal', 'plogins-withdraw') . ': ' . esc_url_raw($status_url) . "\n\n";
}

if (! empty($receipt_hash)) {
    echo esc_html(sprintf(
        /* translators: %s: SHA-256 verification hash */
        __('Receipt verification code: %s', 'plogins-withdraw'),
        $receipt_hash,
    )) . "\n\n";
}

if ($declaration !== '') {
    echo esc_html__('Your declaration', 'plogins-withdraw') . ":\n";
    echo esc_html($declaration) . "\n\n";
}

if ($items !== []) {
    echo esc_html__('Items withdrawn from', 'plogins-withdraw') . ":\n";
    foreach ($items as $withdraw_item) {
        echo '- ' . esc_html($withdraw_item['name']) . ' x' . esc_html((string) $withdraw_item['qty']) . "\n";
    }
    echo "\n";
}

if (empty($unverified)) {
    echo esc_html(sprintf(
        /* translators: %s: the reason the customer gave, or a placeholder when none was given */
        __('Reason given: %s', 'plogins-withdraw'),
        $reason !== '' ? $reason : __('(none given)', 'plogins-withdraw'),
    )) . "\n\n";
}

if ($additional_content !== '') {
    echo esc_html(wp_strip_all_tags(wptexturize($additional_content))) . "\n\n";
}

echo esc_html(apply_filters('woocommerce_email_footer_text', get_option('woocommerce_email_footer_text'))); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email footer text.
