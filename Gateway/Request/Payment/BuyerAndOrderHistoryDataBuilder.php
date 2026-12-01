<?php
namespace Tabby\Checkout\Gateway\Request\Payment;

use Magento\Customer\Model\ResourceModel\CustomerRepository;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Tabby\Checkout\Model\Checkout\Payment\BuyerHistory;
use Tabby\Checkout\Model\Checkout\Payment\OrderHistory;


class BuyerAndOrderHistoryDataBuilder implements BuilderInterface
{
    public function __construct(
        private readonly CustomerRepository $customerRepository,
        private readonly BuyerHistory $buyerHistory,
        private readonly OrderHistory $orderHistory
    ) {
    }

    public function build(array $buildSubject): array
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);

        $payment = $paymentDO->getPayment();
        assert($payment instanceof \Magento\Sales\Model\Order\Payment);

        $order = $payment->getOrder();

        $address = $order->getShippingAddress() ?: $order->getBillingAddress();

        $customer = $order->getCustomer();
        if (!$order->getCustomerIsGuest()) {
            $customer = $this->customerRepository->getById($order->getCustomerId());
        }

        $orderHistory = $this->orderHistory->getOrderHistoryObject(
            $customer,
            $order->getCustomerEmail(),
            $address ? $address->getTelephone() : null
        );

        return [
            'buyer_history' => $this->buyerHistory->getBuyerHistoryObject($customer, $orderHistory),
            'order_history' => $this->orderHistory->limitOrderHistoryObject($orderHistory),
        ];
    }
}
