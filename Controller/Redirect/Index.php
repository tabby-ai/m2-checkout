<?php

declare(strict_types=1);

namespace Tabby\Checkout\Controller\Redirect;

use Magento\Checkout\Model\DefaultConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Tabby\Checkout\Helper\Order as OrderHelper;

class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly DefaultConfigProvider $checkoutConfigProvider,
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderHelper $orderHelper,
        private readonly RedirectFactory $resultRedirectFactory
    ) {
    }

    public function execute(): ResultInterface
    {
        $redirectUrl = (string) $this->checkoutConfigProvider->getDefaultSuccessPageUrl();

        $incrementId = $this->checkoutSession->getLastRealOrderId();
        if ($incrementId) {
            $redirectUrl = (string) $this->orderHelper->getOrderRedirectUrl((string) $incrementId);
        }

        return $this->resultRedirectFactory->create()->setUrl($redirectUrl);
    }
}
