<?php

namespace Tabby\Checkout\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\InvoiceInterface;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\ResourceModel\Order\Invoice as InvoiceResource;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Data as DataHelper;
use Tabby\Checkout\Helper\Invoice as InvoiceHelper;
use Tabby\Checkout\Helper\Order;

class ShipmentObserver implements ObserverInterface
{
    public function __construct(
        protected readonly ConfigInterface $moduleConfig,
        protected readonly InvoiceHelper $invoiceHelper,
        protected readonly InvoiceResource $invoiceResource,
        protected readonly Order $orderHelper
    ) {
    }

    /**
     * Main method, checks if we need to create invoice on shipment creation
     *
     * @param Observer $observer
     */
    public function execute(Observer $observer)
    {
        // capture on shipping creation
        if ($this->moduleConfig->getValue(DataHelper::CAPTURE_ON) == 'shipment') {
            /** @var Shipment $shipment */
            $shipment = $observer->getEvent()->getShipment();
            if (!$shipment->getOrder()->hasInvoices()) {
                $this->invoiceHelper->createInvoice(
                    $shipment->getOrder(),
                    Invoice::CAPTURE_ONLINE
                );
            } else {
                /** @var \Magento\Sales\Model\Order\Invoice $invoice */
                foreach ($shipment->getOrder()->getInvoiceCollection() as $invoice) {

                    if ($invoice->canCapture()) {
                        $invoice->capture();
                        $this->invoiceResource->save($invoice);
                    }
                }
            }
        }
    }
}
