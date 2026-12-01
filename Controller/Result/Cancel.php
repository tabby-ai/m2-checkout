<?php
declare(strict_types=1);

namespace Tabby\Checkout\Controller\Result;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Tabby\Checkout\Helper\Order as OrderHelper;

class Cancel implements HttpGetActionInterface
{
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderHelper $orderHelper,
        private readonly RedirectFactory $resultRedirectFactory
    ) {
    }

    public function execute(): ResultInterface
    {
        $incrementId = $this->checkoutSession->getLastRealOrderId();
        if ($incrementId) {
            $this->orderHelper->cancelCurrentOrderByIncrementId((string) $incrementId);
        }

        return $this->resultRedirectFactory->create()->setPath('checkout');
    }
}

