<?php
namespace Tabby\Checkout\Gateway\Request;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Data as DataHelper;

class SecretKeyDataBuilder implements BuilderInterface
{
    public function __construct(
        private readonly ConfigInterface $moduleConfig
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

        $order = $payment->getOrder();

        return ['secret_key' => $this->moduleConfig->getValue(
            DataHelper::KEY_SECRET_KEY,
            $order->getStoreId()
        )];
    }
}
