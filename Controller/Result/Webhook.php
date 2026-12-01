<?php

declare(strict_types=1);

namespace Tabby\Checkout\Controller\Result;

use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Tabby\Checkout\Api\WebhookProcessorInterface;
use Tabby\Checkout\Controller\CsrfCompatibility;

class Webhook extends CsrfCompatibility
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly WebhookProcessorInterface $webhookProcessor,
        private readonly JsonFactory $resultJsonFactory
    ) {
    }

    public function execute(): ResultInterface
    {
        $webhook = (string) $this->request->getContent();

        $json = $this->resultJsonFactory->create();
        $json->setData([
            'success' => $this->webhookProcessor->processPaymentUpdate($webhook),
        ]);

        return $json;
    }
}

