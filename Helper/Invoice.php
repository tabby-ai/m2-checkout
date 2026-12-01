<?php

declare(strict_types=1);

namespace Tabby\Checkout\Helper;

use Exception;
use Magento\Framework\DB\TransactionFactory;
use Magento\Sales\Helper\Data as SalesData;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Invoice as OrderInvoice;
use Magento\Sales\Model\Order\Payment;
use Magento\Sales\Model\Order\Payment\Transaction;
use Magento\Sales\Model\Service\InvoiceService;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Data as DataHelper;
use Tabby\Checkout\Model\Api\DdLog;

class Invoice
{
    public function __construct(
        private readonly ConfigInterface $moduleConfig,
        private readonly TransactionFactory $transactionFactory,
        private readonly SalesData $salesData,
        private readonly InvoiceSender $invoiceSender,
        private readonly InvoiceService $invoiceService,
        private readonly DdLog $ddlog
    ) {
    }

    public function possiblyCreateInvoice(Order $order): ?bool
    {
        try {
            if ($order->getState() === Order::STATE_PROCESSING && !$order->hasInvoices()) {
                if ($this->moduleConfig->getValue(DataHelper::CAPTURE_ON) === 'order') {
                    $this->createInvoice($order, OrderInvoice::CAPTURE_ONLINE);
                } elseif ($this->moduleConfig->getValue(DataHelper::CREATE_PENDING_INVOICE)) {
                    $this->createInvoice($order);
                }
            }
        } catch (Exception $e) {
            $this->ddlog->log('warn', 'could not possibly create invoice', $e);
            return false;
        }

        return null;
    }

    public function createInvoice(Order $order, string $captureCase = OrderInvoice::NOT_CAPTURE): void
    {
        try {
            $payment = $order->getPayment();
            if ($order->canInvoice() && $payment instanceof Payment) {
                if (!$order->hasInvoices()) {
                    $invoice = $this->invoiceService->prepareInvoice($order);
                    $invoice->setRequestedCaptureCase($captureCase);
                    $invoice->register();

                    $invoiceOrder = $invoice->getOrder();
                    $invoiceOrder->setCustomerNoteNotify(0);
                    $invoiceOrder->setIsInProcess(true);

                    if ($captureCase === OrderInvoice::CAPTURE_ONLINE) {
                        $invoiceOrder->setStatus((string) $this->moduleConfig->getValue(DataHelper::CAPTURED_STATUS));
                    }

                    $transactionSave = $this->transactionFactory
                        ->create()
                        ->addObject($invoice)
                        ->addObject($payment)
                        ->addObject($invoiceOrder);
                    $transactionSave->save();

                    $this->sendInvoice($invoice);
                }
            } else {
                $this->ddlog->log('warn', 'could not create invoice for order');
            }
        } catch (Exception $e) {
            $this->ddlog->log('warn', 'could not create invoice', $e);
        }
    }

    /**
     * @throws Exception
     */
    public function createInvoiceForAutoCapture(Order $order): void
    {
        $payment = $order->getPayment();
        if (!$payment instanceof Payment) {
            return;
        }

        $txn = $payment->getAuthorizationTransaction();
        if (!$txn instanceof Transaction) {
            return;
        }

        $response = $txn->getAdditionalInformation(Transaction::RAW_DETAILS);
        if (!is_array($response) || !array_key_exists('status', $response)) {
            return;
        }

        array_walk_recursive($response, static function (mixed &$value): void {
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $value = $decoded;
                }
            }
        });

        $captures = is_array($response['captures'] ?? null) ? $response['captures'] : [];

        if (($response['status'] ?? '') === 'CLOSED' && count($captures) > 0 && $order->canInvoice()) {
            $txnId = (string) ($captures[0]['id'] ?? '');
            $invoice = $this->invoiceService->prepareInvoice($order);
            $invoice->setRequestedCaptureCase(OrderInvoice::CAPTURE_ONLINE);
            $invoice->setTransactionId($txnId);

            $invoice->pay();
            $invoice->register();

            $payment->setParentTransactionId((string) ($response['id'] ?? ''));
            $payment->setTransactionId($txnId);
            $payment->setShouldCloseParentTransaction(true);

            $captureTxn = $payment->addTransaction(
                Transaction::TYPE_CAPTURE,
                $invoice,
                true
            );

            $formattedPrice = $order->getBaseCurrency()->formatTxt(
                $invoice->getOrder()->getGrandTotal()
            );

            $message = __('The Captured amount is %1.', $formattedPrice)->render();
            if ($captureTxn instanceof Transaction) {
                $payment->addTransactionCommentsToOrder($captureTxn, $message);
            }

            $transactionSave = $this->transactionFactory
                ->create()
                ->addObject($invoice)
                ->addObject($payment)
                ->addObject($order);

            $transactionSave->save();

            $this->sendInvoice($invoice);
        }
    }

    public function sendInvoice(OrderInvoice $invoice): void
    {
        try {
            if ($this->salesData->canSendNewInvoiceEmail((int) $invoice->getOrder()->getStoreId())) {
                $this->ddlog->log('info', 'sending invoice email');
                $this->invoiceSender->send($invoice);
            }
        } catch (Exception $e) {
            $this->ddlog->log('error', 'could not send invoice email', $e);
        }
    }
}
