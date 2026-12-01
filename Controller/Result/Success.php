<?php

declare(strict_types=1);

namespace Tabby\Checkout\Controller\Result;

use Magento\Checkout\Model\DefaultConfigProvider;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Tabby\Checkout\Helper\Order as OrderHelper;

class Success implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly DefaultConfigProvider $checkoutConfigProvider,
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderHelper $orderHelper,
        private readonly RedirectFactory $resultRedirectFactory
    ) {
    }

    public function execute(): ResultInterface
    {
        $incrementId = $this->checkoutSession->getLastRealOrderId();
        $paymentId = $this->request->getParam('payment_id');

        if ($incrementId && $paymentId) {
            $this->orderHelper->authorizeOrder(
                (string) $incrementId,
                (string) $paymentId,
                'success page'
            );
        }

        return $this->resultRedirectFactory->create()->setUrl(
            (string) $this->checkoutConfigProvider->getDefaultSuccessPageUrl()
        );
    }
}
