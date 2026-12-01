<?php

declare(strict_types=1);

namespace Tabby\Checkout\Model;

use Exception;
use Magento\Framework\Webapi\Rest\Request as RestRequest;
use Magento\Sales\Model\Order as SalesOrder;
use Magento\Store\Model\App\Emulation;
use Magento\Store\Model\StoreManagerInterface;
use stdClass;
use Tabby\Checkout\Api\WebhookProcessorInterface;
use Tabby\Checkout\Helper\Order as OrderHelper;
use Tabby\Checkout\Model\Api\DdLog;

class WebhookProcessor implements WebhookProcessorInterface
{
    public function __construct(
        private readonly OrderHelper $orderHelper,
        private readonly RestRequest $request,
        private readonly DdLog $ddlog,
        private readonly StoreManagerInterface $storeManager,
        private readonly Emulation $emulation
    ) {
    }

    /**
     * @param string $id
     * @param string $status
     */
    public function process($id, $status): string
    {
        $webhook = (string) $this->request->getContent();

        return $this->processPaymentUpdate($webhook) ? 'success' : 'failed';
    }

    /**
     * @param string $webhook
     */
    public function processPaymentUpdate($webhook): bool
    {
        $emulation = false;
        $result = true;
        $decodedWebhook = null;

        try {
            $decodedWebhook = json_decode($webhook);

            if ($decodedWebhook instanceof stdClass) {
                $paymentId = property_exists($decodedWebhook, 'id') ? (string) $decodedWebhook->id : '';
                $data = [
                    'payment.id' => $paymentId,
                    'content' => $decodedWebhook,
                ];

                if (!property_exists($decodedWebhook, 'order')
                    || !$decodedWebhook->order instanceof stdClass
                    || !property_exists($decodedWebhook->order, 'reference_id')
                ) {
                    $this->ddlog->log('info', 'webhook received - no reference id - ignored', null, $data);
                    return false;
                }

                $referenceId = (string) $decodedWebhook->order->reference_id;
                $data['order.reference_id'] = $referenceId;
                $this->ddlog->log('info', 'webhook received', null, $data);

                $order = $this->orderHelper->getOrderByIncrementId($referenceId);
                if (!$order || !in_array($order->getState(), [
                    SalesOrder::STATE_PENDING_PAYMENT,
                    SalesOrder::STATE_NEW,
                ], true)) {
                    return true;
                }

                $storeId = (int) $this->orderHelper->getOrderStoreId($referenceId);
                if ($storeId !== (int) $this->storeManager->getStore()->getId()) {
                    $this->emulation->startEnvironmentEmulation($storeId);
                    $emulation = true;
                }

                if ($this->isAuthorized($decodedWebhook)) {
                    $this->orderHelper->authorizeOrder($referenceId, $paymentId, 'webhook');
                } elseif ($this->isRejectedOrExpired($decodedWebhook)) {
                    $this->orderHelper->noteRejectedOrExpired($decodedWebhook);
                } else {
                    $this->ddlog->log('error', 'webhook ignored', null, ['data' => $decodedWebhook]);
                }
            } else {
                $this->ddlog->log('error', 'webhook wrong', null, ['data' => $webhook]);
            }
        } catch (Exception $e) {
            $this->ddlog->log('error', 'webhook error', $e, ['data' => $decodedWebhook ?? $webhook]);
            $result = false;
        } finally {
            if ($emulation) {
                $this->emulation->stopEnvironmentEmulation();
            }
        }

        return $result;
    }

    protected function isRejectedOrExpired(stdClass $webhook): bool
    {
        return property_exists($webhook, 'status')
            && in_array(strtoupper((string) $webhook->status), ['REJECTED', 'EXPIRED'], true);
    }

    protected function isAuthorized(stdClass $webhook): bool
    {
        return property_exists($webhook, 'status')
            && in_array(strtoupper((string) $webhook->status), ['AUTHORIZED', 'CLOSED'], true);
    }
}
