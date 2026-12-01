<?php
namespace Tabby\Checkout\Gateway\Request\Payment\Order;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Tabby\Checkout\Gateway\Helper\Currency as CurrencyHelper;

class ItemsDataBuilder implements BuilderInterface
{
    public function __construct(
        private readonly CurrencyHelper $currencyHelper,
        private readonly ImageHelper $imageHelper
    ) {
    }


    /**
     * Build items array for request order object
     *
     * @param  array $buildSubject
     * @return array
     */
    public function build(array $buildSubject): array
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);

        $payment = $paymentDO->getPayment();
        assert($payment instanceof \Magento\Sales\Model\Order\Payment);

        $order = $payment->getOrder();

        return ['items' => $this->getOrderItemsData($order)];
    }

    /**
     * Creates order items array for given order.
     *
     * @param \Magento\Sales\Model\Order $order
     * @return array
     */
    protected function getOrderItemsData($order)
    {
        $items = [];
        $payment = $order->getPayment();
        assert($payment instanceof \Magento\Sales\Model\Order\Payment);

        foreach ($order->getAllVisibleItems() as $item) {
            $qty = $item->getQtyOrdered() * 1;
            $items[] = [
                'title'         => $item->getName(),
                'description'   => $item->getDescription(),
                'quantity'      => max(1, (int)round($qty)),
                'unit_price'    => $payment->formatAmount(
                    (float)$this->currencyHelper->getItemTabbyPrice($order, $item, 'price')
                        - (float)$this->currencyHelper->getItemTabbyPrice($order, $item, 'discount_amount') / $qty
                        + (float)$this->currencyHelper->getItemTabbyPrice($order, $item, 'tax_amount') / $qty
                ),
                'tax_amount'    => $this->currencyHelper->getItemTabbyPrice($order, $item, 'tax_amount'),
                'reference_id'  => $item->getSku(),
                'brand'         => $item->getProduct()->getAttributeText('manufacturer') ?: null,
                'image_url'     => $this->getItemImageUrl($item),
                'product_url'   => $item->getProduct()->getUrlInStore(),
                'category'      => $this->getItemCategoryName($item),
            ];
        }
        return $items;
    }

    /**
     * Generates order item image url.
     *
     * @param \Magento\Sales\Model\Order\Item $item
     * @return string
     */
    protected function getItemImageUrl($item)
    {
        $image = $this->imageHelper->init($item->getProduct(), 'product_page_image_large');

        return $image->getUrl();
    }

    /**
     * Generates order item category name.
     *
     * @param \Magento\Sales\Model\Order\Item $item
     * @return string
     */
    protected function getItemCategoryName($item)
    {
        $category_name = '';
        $collection = $item->getProduct()->getCategoryCollection();
        assert($collection instanceof \Magento\Catalog\Model\ResourceModel\Category\Collection);

        $collection->addNameToResult()->setOrder('level', 'DESC');
        if ($collection->getSize()) {
            $category_name = $collection->getFirstItem()->getName();
        }

        return $category_name;
    }
}
