<?php
namespace Tabby\Checkout\Gateway\Request;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Tabby\Checkout\Gateway\Helper\Domain as DomainHelper;
use Tabby\Checkout\Gateway\Helper\Currency as CurrencyHelper;

class ApiDomainDataBuilder implements BuilderInterface
{
    public function __construct(
        private readonly CurrencyHelper $currencyHelper,
        private readonly DomainHelper $domainHelper
    ) {
    }

    /**
     * Build merchant code for request
     *
     * @param  array $buildSubject
     * @return array
     */
    public function build(array $buildSubject): array
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);

        $payment = $paymentDO->getPayment();
        assert($payment instanceof \Magento\Sales\Model\Order\Payment);

        return ['api_domain' => $this->domainHelper->getTabbyDomainByCurrencyCode(
            (string)$this->currencyHelper->getTabbyCurrency($payment->getOrder())
        )];
    }
}
