<?php
namespace Tabby\Checkout\Gateway\Request\Payment\Order;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
//use Tabby\Checkout\Gateway\Helper\Currency as CurrencyHelper;

class TaxAmountDataBuilder implements BuilderInterface
{
/*
    public function __construct(
        private readonly CurrencyHelper $currencyHelper
    ) {
    }
*/
    /**
     * Build tax amount array for request order object
     *
     * @param  array $buildSubject
     * @return array
     */
    public function build(array $buildSubject): array
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);

        $payment = $paymentDO->getPayment();
        assert($payment instanceof \Magento\Sales\Model\Order\Payment);

        $order = $payment->getOrder();

        //tax included in shipping and line items
        //return ['tax_amount' => (string)$this->currencyHelper->getTabbyPrice($order, 'tax_amount')];
        return ['tax_amount' => $payment->formatAmount(0)];
    }
}
