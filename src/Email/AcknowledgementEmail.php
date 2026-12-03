<?php

declare(strict_types=1);

namespace Withdraw\Email;

use Withdraw\Plugin;
use Withdraw\Service\AcknowledgementPdf;
use Withdraw\Service\RequestRepository;

defined('ABSPATH') || exit;

/**
 * Art. 11a(4): the acknowledgement of a withdrawal declaration, on a durable
 * medium, sent to the consumer as soon as the declaration is recorded.
 *
 * It repeats the declaration back in the words that were on screen (read from
 * the row, not rebuilt) and states the date AND time it was submitted. A bare
 * "we got it" would not do that job.
 */
final class AcknowledgementEmail extends AbstractWithdrawEmail
{
    /** The PDF copy attached to the message being sent, deleted right after. */
    private string $pdfPath = '';

    public function __construct()
    {
        $this->id             = 'withdraw_acknowledgement';
        $this->customer_email = true;
        $this->title          = __('Withdrawal declaration received', 'plogins-withdraw');
        $this->description    = __('Sent to the customer the moment a withdrawal declaration is recorded. It repeats the declaration back and states when it was submitted, which is what Article 11a(4) asks for, so switch it off only if you already send an acknowledgement of your own.', 'plogins-withdraw');
        $this->template_base  = WITHDRAW_DIR . 'templates/';
        $this->template_html  = 'emails/withdraw-acknowledgement.php';
        $this->template_plain = 'emails/plain/withdraw-acknowledgement.php';
        $this->placeholders   = [
            '{order_number}' => '',
            '{request_id}'   => '',
        ];

        add_action('withdraw/declared', [$this, 'triggerFromDeclaration'], 10, 3);
        // Annex I(A) instruction 3: an online-form declaration is acknowledged on
        // a durable medium, matched to an order or not.
        add_action('withdraw/declared_unverified', [$this, 'triggerFromDeclaration'], 10, 1);

        parent::__construct();
    }

    /**
     * The request id is the only argument this message reads. The order and the
     * timestamp come off the row, so a re-send says what the first send said.
     */
    public function triggerFromDeclaration(int $id, ?\WC_Order $order = null, ?int $submittedAt = null): void
    {
        unset($order, $submittedAt);
        $this->trigger($id);
    }

    public function trigger(int $requestId): void
    {
        if (! $this->prepare($requestId)) {
            return;
        }
        if ($this->unverified()) {
            // Typed by the visitor, so it stays out of the subject too.
            $this->placeholders['{order_number}'] = '';
        }

        // A shop that switched this off has said it sends its own; only a
        // failure of a message we were meant to send is worth a note.
        if (! $this->is_enabled()) {
            return;
        }

        /**
         * Filters whether this declaration's acknowledgement is sent.
         *
         * False when the shop records a declaration and unticks "Send the
         * acknowledgement".
         *
         * @param bool   $send    Whether to send.
         * @param object $request The withdrawal request row.
         */
        if (! apply_filters('withdraw/send_acknowledgement', true, $this->request)) {
            return;
        }

        $this->pdfPath = $this->unverified() ? '' : $this->writePdf();
        $sent          = $this->dispatch();
        $this->deletePdf();

        if (! $sent) {
            // A statutory record that fails silently is the worst outcome here,
            // so whoever opens the order next sees it happened without knowing
            // this plugin exists.
            if ($this->object instanceof \WC_Order) {
                $this->object->add_order_note(
                    sprintf(
                        /* translators: %d: withdrawal request id */
                        __('The withdrawal acknowledgement for declaration #%d could not be delivered. The declaration itself is recorded.', 'plogins-withdraw'),
                        $requestId,
                    ),
                );
            }
        }
    }

    /**
     * A declaration that matched no order was sent to an unverified address, so
     * the message carries nothing the visitor typed: no order number, goods or
     * reason. Otherwise the form would deliver anyone's text, in the shop's
     * name, to any inbox. What is left (that a declaration arrived, when, and
     * its receipt code) is the acknowledgement instruction 3 asks for.
     */
    private function unverified(): bool
    {
        return is_object($this->request) && (int) ($this->request->order_id ?? 0) === 0;
    }

    /**
     * The declaration as a PDF, the customer's durable copy (Art. 11a(4)).
     *
     * @return array<int, string>
     */
    public function get_attachments()
    {
        $attachments = parent::get_attachments();
        $attachments = is_array($attachments) ? $attachments : [];
        if ($this->pdfPath !== '') {
            $attachments[] = $this->pdfPath;
        }

        return $attachments;
    }

    /**
     * Write the PDF to a fresh folder in the system temp directory, so the
     * attachment carries a readable file name. Never under uploads.
     */
    private function writePdf(): string
    {
        $filesystem = $this->filesystem();
        $pdf        = Plugin::instance()->container()->get(AcknowledgementPdf::class);
        $bytes      = $pdf instanceof AcknowledgementPdf && is_object($this->request) ? $pdf->render($this->request) : '';
        if ($filesystem === null || $bytes === '') {
            return '';
        }

        $dir = trailingslashit(get_temp_dir()) . 'withdraw-' . wp_generate_password(12, false);
        if (! $filesystem->mkdir($dir, 0700)) {
            return '';
        }
        $path = $dir . '/withdrawal-' . (int) $this->request->id . '.pdf';

        return $filesystem->put_contents($path, $bytes, 0600) ? $path : '';
    }

    private function deletePdf(): void
    {
        if ($this->pdfPath === '') {
            return;
        }
        $filesystem = $this->filesystem();
        if ($filesystem !== null) {
            $filesystem->delete(dirname($this->pdfPath), true);
        }
        $this->pdfPath = '';
    }

    /** Direct file access only: the temp directory is local, and no credentials prompt can run here. */
    private function filesystem(): ?\WP_Filesystem_Direct
    {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

        return class_exists(\WP_Filesystem_Direct::class) ? new \WP_Filesystem_Direct(null) : null;
    }

    public function get_subject(): string
    {
        return $this->unverified()
            ? $this->format_string(__('We received your withdrawal declaration', 'plogins-withdraw'))
            : (string) parent::get_subject();
    }

    public function get_default_subject(): string
    {
        return __('Your withdrawal request for order #{order_number}', 'plogins-withdraw');
    }

    public function get_default_heading(): string
    {
        return __('Withdrawal declaration received', 'plogins-withdraw');
    }

    public function get_default_additional_content(): string
    {
        return __('Keep this message: it is your confirmation that the declaration reached us, and the date above is the date it takes effect from.', 'plogins-withdraw');
    }

    /** @return array<string, mixed> */
    protected function templateVars(bool $plainText): array
    {
        unset($plainText);

        if ($this->unverified()) {
            return [
                'unverified'   => true,
                'order_number' => '',
                'declaration'  => '',
                'submitted_at' => $this->submittedAt(),
                'items'        => [],
                'reason'       => '',
                'receipt_hash' => RequestRepository::receiptHash($this->request),
            ];
        }

        return [
            'unverified'   => false,
            'declaration'  => (string) ($this->request->declaration ?? ''),
            'submitted_at' => $this->submittedAt(),
            'items'        => $this->items(),
            'reason'       => (string) ($this->request->reason ?? ''),
            'receipt_hash' => is_object($this->request) ? RequestRepository::receiptHash($this->request) : '',
            'status_url'   => $this->statusUrl(),
        ];
    }
}
