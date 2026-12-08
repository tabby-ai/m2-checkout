<?php
declare(strict_types=1);

namespace Tabby\Checkout\Gateway\Command;

use Magento\Payment\Gateway\Command\CommandPoolInterface;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Data as DataHelper;

class CaptureStrategyCommand implements CommandInterface
{
    public function __construct(
        private readonly ConfigInterface $moduleConfig,
        private readonly CommandPoolInterface $commandPool
    ) {
    }

    public function execute(array $commandSubject)
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $payment = $paymentDO->getPayment();

        if ($this->moduleConfig->getValue(DataHelper::CAPTURE_ON) == 'nocapture') {
            if ($payment instanceof \Magento\Sales\Model\Order\Payment) {
                $payment->setIsTransactionClosed(true);
            }
            return null;
        }

        return $this->commandPool
            ->get('gateway_capture')
            ->execute($commandSubject);
    }
}

