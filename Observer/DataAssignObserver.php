<?php

declare(strict_types=1);

namespace Tabby\Checkout\Observer;

use Magento\Framework\Event\Observer;
use Magento\Payment\Observer\AbstractDataAssignObserver;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Currency as CurrencyHelper;
use Tabby\Checkout\Gateway\Helper\Data as DataHelper;

class DataAssignObserver extends AbstractDataAssignObserver
{
    public function __construct(
        private readonly ConfigInterface $moduleConfig
    ) {
    }

    public function execute(Observer $observer): void
    {
        if ($this->moduleConfig->getValue(DataHelper::KEY_LOCAL_CURRENCY)) {
            $paymentInfo = $this->readPaymentModelArgument($observer);
            $paymentInfo->setAdditionalInformation(CurrencyHelper::TABBY_CURRENCY_FIELD, 'order');
        }
    }
}
