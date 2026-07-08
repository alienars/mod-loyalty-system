<?php

namespace LoyaltySystem\Http\Client\Controllers;

use LoyaltySystem\Exceptions\InsufficientCreditException;
use LoyaltySystem\Exceptions\InvoiceApplicationException;
use LoyaltySystem\Repositories\InvoiceRepository;
use LoyaltySystem\Services\InvoiceApplicator;
use LoyaltySystem\Support\Lang;

/**
 * POST handler for the "Use Loyalty Credit" form on the invoice page.
 *
 * - Verifies the client is logged in.
 * - Verifies CSRF.
 * - Calls InvoiceApplicator (which does all real validation atomically).
 * - Sets a session flash (read + rendered by ClientAreaViewInvoiceHook).
 * - Redirects back to viewinvoice.php?id=<invoiceId>.
 *
 * This controller never returns — every path ends in header()+exit.
 */
class InvoiceApplyController
{
    /** @var InvoiceApplicator */
    private $applicator;
    /** @var InvoiceRepository */
    private $invoices;

    public function __construct(InvoiceApplicator $applicator, InvoiceRepository $invoices)
    {
        $this->applicator = $applicator;
        $this->invoices = $invoices;
    }

    public function handle()
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        $clientId = isset($_SESSION['uid']) ? (int) $_SESSION['uid'] : 0;
        if ($clientId <= 0) {
            $this->redirect('index.php?rp=/login');
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->redirectClientArea();
        }

        $lang = new Lang('client');

        $invoiceId = isset($_POST['invoice_id']) ? (int) $_POST['invoice_id'] : 0;
        $amount = isset($_POST['amount']) ? (float) str_replace([',', ' '], '', (string) $_POST['amount']) : 0.0;

        try {
            $this->verifyCsrf();
        } catch (\Throwable $e) {
            $this->flashAndRedirect($invoiceId, 'danger', $lang->trans('wallet_csrf_failed'));
        }

        if ($invoiceId <= 0) {
            $this->flashAndRedirect(0, 'danger', $lang->trans('wallet_invalid_invoice'));
        }

        try {
            $result = $this->applicator->apply($clientId, $invoiceId, $amount);
            $currency = $this->invoices->currencyForClient($clientId);
            $formatted = $this->invoices->formatAmount($result->amount_applied, $currency);
            $this->flashAndRedirect(
                $invoiceId,
                'success',
                $lang->trans('wallet_success', ['amount' => $formatted])
            );
        } catch (InsufficientCreditException $e) {
            $this->flashAndRedirect(
                $invoiceId,
                'danger',
                $lang->trans('wallet_insufficient', [
                    'available' => number_format($e->available(), 2),
                    'requested' => number_format($e->requested(), 2),
                ])
            );
        } catch (InvoiceApplicationException $e) {
            $this->flashAndRedirect($invoiceId, 'danger', $e->getMessage());
        } catch (\Throwable $e) {
            $this->flashAndRedirect($invoiceId, 'danger', $lang->trans('wallet_unexpected'));
        }
    }

    // ────────────────────────────────────────────────────────────────

    private function verifyCsrf()
    {
        if (function_exists('check_token')) {
            check_token();
            return;
        }
        $submitted = isset($_POST['token']) ? (string) $_POST['token'] : '';
        $expected = isset($_SESSION['loyalty_csrf']) ? (string) $_SESSION['loyalty_csrf'] : '';
        if ($expected === '' || !hash_equals($expected, $submitted)) {
            throw new \RuntimeException('CSRF token mismatch.');
        }
    }

    private function flashAndRedirect($invoiceId, $type, $message)
    {
        $_SESSION['loyalty_client_flash'] = [
            'type' => $type,
            'message' => $message,
        ];
        if ($invoiceId > 0) {
            $this->redirect('viewinvoice.php?id=' . (int) $invoiceId);
        }
        $this->redirectClientArea();
    }

    private function redirect($url)
    {
        header('Location: ' . $url);
        exit;
    }

    private function redirectClientArea()
    {
        $this->redirect('clientarea.php');
    }
}
