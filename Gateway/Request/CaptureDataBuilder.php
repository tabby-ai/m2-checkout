<?php

declare(strict_types=1);

namespace Tabby\Checkout\Gateway\Request;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use Tabby\Checkout\Gateway\Helper\Currency as CurrencyHelper;

class CaptureDataBuilder implements BuilderInterface
{
    public function __construct(
        protected readonly CurrencyHelper $currencyHelper,
        protected readonly RequestInterface $request,
        private readonly InvoiceRepositoryInterface $invoiceRepository
    ) {
    }

    /**
     * @param array<string, mixed> $buildSubject
     * @return array<string, mixed>
     */
    public function build(array $buildSubject): array
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);
        $payment = $paymentDO->getPayment();

        assert($payment instanceof Payment, "\$payment must be instance of \Magento\Sales\Model\Order\Payment");
        /** @var InvoiceInterface|null $invoice */
        $invoice = $buildSubject['invoice'] ?? null;

        if (!$invoice) {
            $invoice = $payment->getCreatedInvoice();
        }

        if (!$invoice) {
            $invoice = $this->resolveInvoiceFromRequest();
        }

        if (!$invoice instanceof Invoice) {
            $amount = SubjectReader::readAmount($buildSubject);
            return [
                'reference_id' => 'capture-' . $payment->getOrder()->getIncrementId(),
                'amount' => $payment->formatAmount($amount),
            ];
        }

        return [
            'amount' => $this->currencyHelper->getTabbyPrice($invoice, 'grand_total'),
            'reference_id' => $invoice->getIncrementId(),
            'tax_amount' => $this->currencyHelper->getTabbyPrice($invoice, 'tax_amount'),
            'shipping_amount' => $this->currencyHelper->getTabbyPrice($invoice, 'shipping_amount'),
            'discount_amount' => $this->currencyHelper->getTabbyPrice($invoice, 'discount_amount'),
            'items' => $this->getItems($invoice),
        ];
    }

    private function resolveInvoiceFromRequest(): ?InvoiceInterface
    {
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
     * @param Invoice|Creditmemo $document
     * @return array<int, array<string, mixed>>
     */
    protected function getItems(Invoice|Creditmemo $document): array
    {
        $items = [];

        foreach ($document->getAllItems() as $item) {
            $orderItem = $item->getOrderItem();
            if ($orderItem && !$orderItem->getParentItem()) {
                $items[] = [
                    'title' => $item->getName() ?: '',
                    'quantity' => (int) $item->getQty(),
                    'unit_price' => $this->currencyHelper->getItemTabbyPrice($document, $item, 'price_incl_tax'),
                    'reference_id' => $item->getProductId() . '|' . $item->getSku(),
                    'description' => $item->getName() ?: '',
                ];
            }
        }

        return $items;
    }
}
