<?php

declare(strict_types=1);

namespace Tabby\Checkout\Gateway\Response;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Payment;

class RefundHandler extends CaptureHandler
{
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

        $refunds = is_array($response['refunds'] ?? null) ? $response['refunds'] : [];
        $txn = $this->getLatestItem($refunds);

        if (is_array($txn) && isset($txn['id'])) {
            $payment->setLastTransId((string) $txn['id'])
                ->setTransactionId((string) $txn['id'])
                ->setIsTransactionClosed(false)
                ->setParentTransactionId((string) ($txn['capture_id'] ?? ''));
        }

        $order = $payment->getOrder();
        $creditmemo = $payment->getCreditmemo();

        if ($creditmemo instanceof Creditmemo
            && $this->currencyHelper->getTabbyCurrency($order) !== $order->getBaseCurrencyCode()
        ) {
            $extensionAttributes = $payment->getExtensionAttributes();
            if ($extensionAttributes !== null) {
                $extensionAttributes->setNotificationMessage(__(
                    'We refunded %1 online.',
                    $order->getOrderCurrency()->formatTxt(
                        (float)$this->currencyHelper->getTabbyPrice($creditmemo, 'grand_total')
                    )
                )->render());
            }
        }
    }
}
