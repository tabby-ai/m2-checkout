<?php

declare(strict_types=1);

namespace Tabby\Checkout\Gateway\Request;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\Data\CreditmemoInterface;
use Magento\Sales\Api\InvoiceRepositoryInterface;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Payment;
use Tabby\Checkout\Gateway\Helper\Currency as CurrencyHelper;

class RefundDataBuilder extends CaptureDataBuilder
{
    public function __construct(
        CurrencyHelper $currencyHelper,
        RequestInterface $request,
        InvoiceRepositoryInterface $invoiceRepository,
        private readonly CreditmemoRepositoryInterface $creditmemoRepository
    ) {
        parent::__construct($currencyHelper, $request, $invoiceRepository);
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
        /** @var CreditmemoInterface|null $creditmemo */
        $creditmemo = $buildSubject['creditmemo'] ?? null;

        if (!$creditmemo) {
            $creditmemo = $payment->getCreditmemo();
        }

        if (!$creditmemo) {
            $creditmemo = $this->resolveCreditmemoFromRequest();
        }

        if (!$creditmemo instanceof Creditmemo) {
            $amount = SubjectReader::readAmount($buildSubject);
            return [
                'reference_id' => 'refund-' . $payment->getOrder()->getIncrementId(),
                'amount' => $payment->formatAmount($amount),
            ];
        }

        $invoice = $creditmemo->getInvoice();

        return [
            'amount' => $this->currencyHelper->getTabbyPrice($creditmemo, 'grand_total'),
            'reference_id' => $creditmemo->getIncrementId(),
            'capture_id' => $invoice ? $invoice->getTransactionId() : null,
            'tax_amount' => $this->currencyHelper->getTabbyPrice($creditmemo, 'tax_amount'),
            'shipping_amount' => $this->currencyHelper->getTabbyPrice($creditmemo, 'shipping_amount'),
            'discount_amount' => ltrim((string) $this->currencyHelper->getTabbyPrice($creditmemo, 'discount_amount'), '-'),
            'created_at' => null,
            'items' => $this->getItems($creditmemo),
        ];
    }

    private function resolveCreditmemoFromRequest(): ?CreditmemoInterface
    {
        $creditmemoId = (int) $this->request->getParam('creditmemo_id');
        if ($creditmemoId <= 0) {
            return null;
        }

        try {
            return $this->creditmemoRepository->get($creditmemoId);
        } catch (NoSuchEntityException) {
            return null;
        }
    }
}
