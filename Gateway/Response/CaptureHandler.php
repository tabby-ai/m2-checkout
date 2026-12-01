<?php

declare(strict_types=1);

namespace Tabby\Checkout\Gateway\Response;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use Tabby\Checkout\Gateway\Helper\Currency as CurrencyHelper;

class CaptureHandler implements HandlerInterface
{
    public function __construct(
        protected readonly CurrencyHelper $currencyHelper,
        private readonly RequestInterface $request,
        private readonly InvoiceRepositoryInterface $invoiceRepository
    ) {
    }

    /**
     * @param array<string, mixed> $handlingSubject
     * @param array<string, mixed> $response
     */
    public function handle(array $handlingSubject, array $response): void
    {
        $paymentDO = SubjectReader::readPayment($handlingSubject);
        $payment = $paymentDO->getPayment();

        if (!$payment instanceof Payment) {
            return;
        }

        $captures = is_array($response['captures'] ?? null) ? $response['captures'] : [];
        $txn = $this->getLatestItem($captures);

        if (is_array($txn) && isset($txn['id'])) {
            $payment->setLastTransId((string) $txn['id']);
            $payment->setTransactionId((string) $txn['id'])
                ->setIsTransactionClosed(false)
                ->setParentTransactionId((string) ($response['id'] ?? ''));
        }

        $order = $payment->getOrder();
        $invoice = $this->resolveInvoice($handlingSubject, $payment);

        if ($invoice instanceof Invoice
            && $this->currencyHelper->getTabbyCurrency($order) !== $order->getBaseCurrencyCode()
        ) {
            $extensionAttributes = $payment->getExtensionAttributes();
            if ($extensionAttributes !== null) {
                $extensionAttributes->setNotificationMessage(__(
                    'Captured amount of %1 online.',
                    $order->getOrderCurrency()->formatTxt(
                        (float)$this->currencyHelper->getTabbyPrice($invoice, 'grand_total')
                    )
                )->render());
            }
        }
    }

    /**
     * @param array<string, mixed> $handlingSubject
     */
    private function resolveInvoice(array $handlingSubject, Payment $payment): ?InvoiceInterface
    {
        $invoice = $handlingSubject['invoice'] ?? $payment->getCreatedInvoice();
        if ($invoice instanceof InvoiceInterface) {
            return $invoice;
        }

        $invoiceId = (int) $this->request->getParam('invoice_id');
        if ($invoiceId <= 0) {
            return null;
        }

        try {
            return $this->invoiceRepository->get($invoiceId);
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /**
     * @param array<int|string, mixed> $items
     * @return array<string, mixed>|null
     */
    protected function getLatestItem(array $items): ?array
    {
        $item = array_pop($items);
        if (!is_array($item)) {
            return null;
        }

        foreach ($items as $temp) {
            if (is_array($temp) && ($temp['created_at'] ?? '') > ($item['created_at'] ?? '')) {
                $item = $temp;
            }
        }

        return $item;
    }
}
