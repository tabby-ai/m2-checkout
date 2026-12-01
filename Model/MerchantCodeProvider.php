<?php

namespace Tabby\Checkout\Model;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Store\Model\StoreManagerInterface;
use Tabby\Checkout\Api\MerchantCodeProviderInterface;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Data as DataHelper;

class MerchantCodeProvider implements MerchantCodeProviderInterface
{
    protected \Magento\Store\Model\Store $store;

    public function __construct(
        protected readonly StoreManagerInterface $storeManager,
        protected readonly ConfigInterface $moduleConfig
    ) {
        /** @var \Magento\Store\Model\Store $store */
        $store = $this->storeManager->getStore();
        $this->store = $store;
    }

    /**
     * @inheritdoc
     */
    public function getMerchantCodeForProduct(ProductInterface $product) : string
    {
        return $this->getMerchantCode();
    }

    /**
     * @inheritdoc
     */
    public function getMerchantCodeForCart(CartInterface $quote) : string
    {
        return $this->getMerchantCode();
    }

    /**
     * @inheritdoc
     */
    public function getMerchantCodeForOrder(OrderInterface $order) : string
    {
        return $this->getMerchantCode();
    }

    public function getMerchantCodeByCurrency($currencyCode) : string
    {
        return substr($currencyCode, 0, 2);
    }

    protected function getBaseMerchantCode() : string
    {
        return $this->moduleConfig->getValue(DataHelper::KEY_AGGREGATE_CODE)
            ? $this->getMerchantCodeByCurrency($this->store->getBaseCurrencyCode())
            : $this->store->getGroup()->getCode();
    }

    protected function getMerchantCode() : string
    {
        $merchantCode = $this->getBaseMerchantCode() . (
            $this->getUseLocalCurrency()
                ? '_' . $this->getCurrencyCode()
                : ''
        );
        return $merchantCode;
    }

    public function getCurrencyCode() : string
    {
        return $this->getUseLocalCurrency()
            ? $this->store->getCurrentCurrency()->getCode()
            : $this->store->getBaseCurrency()->getCode();
    }

    public function getUseLocalCurrency() : string
    {
        return $this->moduleConfig->getValue(DataHelper::KEY_LOCAL_CURRENCY);
    }
}
