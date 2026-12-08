<?php

namespace Tabby\Checkout\Helper;

use Exception;
use Magento\Checkout\Model\Session;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\Area;
use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Lock\Backend\Database as LockManagerDatabase;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Service\OrderService;
use Tabby\Checkout\Exception\NotAuthorizedException;
use Tabby\Checkout\Exception\NotFoundException;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Data as DataHelper;
use Tabby\Checkout\Helper\Invoice as InvoiceHelper;
use Tabby\Checkout\Model\Api\DdLog;
use Tabby\Checkout\Model\Method\Checkout;

class Order extends AbstractHelper
{
    public function __construct(
        Context $context,
        private readonly Session $session,
        private readonly ManagerInterface $messageManager,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly OrderService $orderService,
        private readonly InvoiceHelper $invoiceHelper,
        private readonly ConfigInterface $moduleConfig,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly Cron $cronHelper,
        private readonly DdLog $ddlog,
        private readonly LockManagerDatabase $lockManager,
        private readonly UrlInterface $urlInterface,
        private readonly \Magento\Framework\App\State $state
    ) {
        parent::__construct($context);
    }

    /**
     * Cancel created order based on increment id
     *
     * @param string $incrementId
     * @param string $comment
     * @return bool
     */
    public function cancelCurrentOrderByIncrementId($incrementId, $comment = 'Customer canceled payment')
    {
        try {
            // order can be expired and deleted
            if ($order = $this->getOrderByIncrementId($incrementId)) {
                return $this->cancelOrder($order, $comment);
            }
        } catch (Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            $this->ddlog->log("error", "could not cancel current order", $e);
            return false;
        }
        return false;
    }

    /**
     * Get order by increment id
     *
     * @param string $incrementId
     * @return ?\Magento\Sales\Model\Order
     * @throws NoSuchEntityException
     */
    public function getOrderByIncrementId($incrementId)
    {
        $searchCriteria = $this->searchCriteriaBuilder
            ->addFilter('increment_id', $incrementId, 'eq')
            ->create();
        $orders = $this->orderRepository->getList($searchCriteria);

        if ($orders->getTotalCount() > 0) {
            foreach ($orders->getItems() as $order) {
                assert($order instanceof \Magento\Sales\Model\Order);
                return $order;
            }
        }
        return null;
    }

    /**
     * Expire given order in case transaction not authorized or not found
     *
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     */
    public function expireOrder($order)
    {
        try {
            $payment = $order->getPayment();
            assert($payment instanceof \Magento\Sales\Model\Order\Payment);

            if ($paymentId = $payment->getAdditionalInformation(DataHelper::PAYMENT_ID_FIELD)) {
                $payment = $order->getPayment();
                $data = ["payment.id" => $paymentId, "order.id" => $order->getIncrementId()];
                try {
                    //$payment->getMethodInstance()->authorizePayment($payment, $paymentId, 'expireOrder');
                    $this->authorizeOrder($order->getIncrementId(), $paymentId, 'expireOrder');
                } catch (NotAuthorizedException $e) {
                    // if payment not authorized just cancel order
                    $this->ddlog->log("info", "Order expired, transaction not authorized", null, $data);
                    $this->cancelOrder($order, __("Order expired, transaction not authorized."));
                } catch (NotFoundException $e) {
                    // if payment not found just cancel order
                    $this->ddlog->log("info", "Order expired, transaction not found", null, $data);
                    $this->cancelOrder($order, __("Order expired, transaction not found."));
                } catch (Exception $e) {
                    $this->ddlog->log("error", "could not expire order", $e, $data);
                }
            } else {
                // if no payment id provided
                $data = ["order.id" => $order->getIncrementId()];
                $this->ddlog->log("info", "Order not have payment id assigned", null, $data);
                $this->cancelOrder($order, __("Order expired, no transaction available."));
            }
        } catch (Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            $this->ddlog->log("error", "could not expire order", $e);
        }
    }

    /**
     * Cancel order in some case logic
     *
     * @param \Magento\Sales\Api\Data\OrderInterface $order
     * @param string $comment
     * @return bool
     * @throws LocalizedException
     */
    public function cancelOrder($order, $comment)
    {
        if (!empty($comment)) {
            $comment = 'Tabby Checkout :: ' . $comment;
        }
        /** @var \Magento\Sales\Model\Order $order */
        if ($order->getId() && $order->getState() != \Magento\Sales\Model\Order::STATE_CANCELED) {
            $order->registerCancellation($comment)->cancel();
            $this->orderRepository->save($order);
            // restore Quote when cancel order
            if ($this->state->getAreaCode() === Area::AREA_FRONTEND) {
                $this->restoreQuote();
            }

            // delete order if needed
            if ($this->moduleConfig->getValue('order_action_failed_payment') == 'delete') {
                $this->deleteOrder($order);
            }

            return true;
        }
        return false;
    }

    private function deleteOrder(\Magento\Sales\Api\Data\OrderInterface $order)
    {
        $this->state->emulateAreaCode(
            Area::AREA_ADMINHTML,
            $this->orderRepository->delete(...),
            [$order]
        );
    }

    /**
     * Check cron is runned for our tasks, log msg if not
     */
    public function checkCronActive()
    {
        if (!$this->cronHelper->isCronActive()) {
            $this->ddlog->log("error", "cron not active");
        }
    }

    /**
     * Add note about Rejected/Expired payment to order
     *
     * @param \StdClass $webhook
     * @return bool
     */
    public function noteRejectedOrExpired($webhook)
    {
        try {
            // order can be expired and deleted
            if ($order = $this->getOrderByIncrementId($webhook->order->reference_id)) {
                $order->addCommentToStatusHistory(
                    sprintf("Webhook payment %s status is %s.", $webhook->id, $webhook->status),
                    false,
                    false
                );
                return true;
            }
        } catch (Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());
            $this->ddlog->log("error", "could not add message about rejected/expired webhook for current order", $e);
            return false;
        }
        return false;
    }
    /**
     * Process payment authorization for order
     *
     * @param string $incrementId
     * @param string $paymentId
     * @param string $source
     * @return bool
     */
    public function authorizeOrder($incrementId, $paymentId, $source = 'checkout')
    {
        $result = true;
        // try to lock on order/transaction ID
        $lockName = hash('sha256', sprintf("%s-%s", $incrementId, $paymentId));
        // max 10 sec wait
        if (!$this->lockManager->lock($lockName, 10)) {
            $data = [
                "payment.id" => $paymentId,
                "payment.order.reference_id" => $incrementId,
                "auth.source" => $source,
            ];
            $this->ddlog->log("info", "could not get lock for order", null, $data);
            return false;
        }
        try {
            if ($order = $this->getOrderByIncrementId($incrementId)) {
                if (!in_array($order->getState(), [
                    \Magento\Sales\Model\Order::STATE_PENDING_PAYMENT,
                    \Magento\Sales\Model\Order::STATE_NEW
                ])) {
                    return true;
                }

                $payment = $order->getPayment();
                assert($payment instanceof \Magento\Sales\Model\Order\Payment);

                $payment->authorize(true, $order->getBaseGrandTotal());

                $order->setState(\Magento\Sales\Model\Order::STATE_PROCESSING);
                $order->setStatus($this->moduleConfig->getValue(DataHelper::AUTHORIZED_STATUS));

                $this->orderRepository->save($order);

                $this->invoiceHelper->createInvoiceForAutoCapture($order);

                $this->invoiceHelper->possiblyCreateInvoice($order);

                if ($this->moduleConfig->getValue(DataHelper::MARK_COMPLETE) == 1) {
                    $order->setState(\Magento\Sales\Model\Order::STATE_COMPLETE);
                    $order->setStatus($order->getConfig()->getStateDefaultStatus(
                        \Magento\Sales\Model\Order::STATE_COMPLETE
                    ));
                    $order->addCommentToStatusHistory(
                        "Autocomplete by Tabby",
                        $order->getConfig()->getStateDefaultStatus(\Magento\Sales\Model\Order::STATE_COMPLETE)
                    );

                    $this->orderRepository->save($order);
                }

                $this->orderService->notify($order->getId());
            } else {
                $data = [
                    "payment.id" => $paymentId,
                    "payment.order.reference_id" => $incrementId,
                    "auth.source" => $source,
                ];
                $this->ddlog->log("error", "could not find order", null, $data);
            }
        } catch (Exception $e) {
            $this->messageManager->addErrorMessage($e->getMessage());

            $data = ["payment.id" => $paymentId];
            $this->ddlog->log("error", "could not authorize payment", $e, $data);
            $result = false;
        } finally {
            $this->lockManager->unlock($lockName);
        }
        return $result;
    }

    /**
     * Quote object restore after order cancelled
     */
    public function restoreQuote()
    {
        try {
            $this->session->restoreQuote();
        } catch (Exception $e) {
            $this->ddlog->log("error", "could not restore quote", $e);
        }
    }

    /**
     * Write to DataDog
     *
     * @param string $status
     * @param string $message
     * @param ?\Exception $e
     * @param ?array $data
     */
    public function ddlog($status = "error", $message = "Something went wrong", $e = null, $data = null)
    {
        $this->ddlog->log($status, $message, $e, $data);
    }

    /**
     * Store id getter for given increment id
     *
     * @param string $incrementId
     * @return int|bool
     */
    public function getOrderStoreId($incrementId)
    {
        if ($order = $this->getOrderByIncrementId($incrementId)) {
            return $order->getStore()->getId();
        }
        return false;
    }

    /**
     * Getter for redirect url for order
     *
     * @param string $incrementId
     * @return string
     */
    public function getOrderRedirectUrl($incrementId)
    {
        $payment = $this->getOrderByIncrementId($incrementId)->getPayment();
        assert($payment instanceof \Magento\Sales\Model\Order\Payment);

        return $payment->getAdditionalInformation(DataHelper::TABBY_WEB_URL)
            ?: $this->urlInterface->getUrl('tabby/result/failure');
    }
}
