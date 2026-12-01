<?php

declare(strict_types=1);

namespace Tabby\Checkout\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Block\ArgumentInterface;

use Magento\Catalog\Helper\Data;
use Magento\Catalog\Helper\Product;
use Magento\Catalog\Model\ProductTypes\ConfigInterface;
use Magento\Customer\Model\Session;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\StringUtils;
use Magento\Framework\Url\EncoderInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Tabby\Checkout\Api\MerchantCodeProviderInterface;
use Tabby\Checkout\Gateway\Helper\Availability as AvailabilityHelper;
use Tabby\Checkout\Gateway\Helper\Domain as DomainHelper;

class Promotion implements ArgumentInterface
{
    protected \Magento\Store\Model\Store $store;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly RequestInterface $request,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly Json $jsonSerializer,
        private readonly AvailabilityHelper $availabilityHelper,
        private readonly DomainHelper $domainHelper,
        private readonly MerchantCodeProviderInterface $merchantCodeProvider,
        private readonly ResolverInterface $localeResolver,
        private readonly Data $catalogHelper,
        private readonly \Magento\Checkout\Model\Session $checkoutSession,
        private bool $onShoppingCartPage = false
    ) {
        /** @var \Magento\Store\Model\Store $store */
        $store = $this->storeManager->getStore();
        $this->store = $store;
    }

    public function getProduct(): ?\Magento\Catalog\Model\Product
    {
        $productId = (int) $this->request->getParam('id');
        if ($productId <= 0) {
            return null;
        }

        try {
            /** @var \Magento\Catalog\Model\Product $product */
            $product = $this->productRepository->getById($productId);

            return $product;
        } catch (NoSuchEntityException) {
            return null;
        }
    }
    /**
     * Setter for onShoppingCartPage
     *
     * @return void
     */
    public function setIsOnShoppingCartPage()
    {
        $this->onShoppingCartPage = true;
    }

    /**
     * Getter for onShoppingCartPage
     *
     * @return bool
     */
    public function getIsOnShoppingCartPage()
    {
        return $this->onShoppingCartPage;
    }

    /**
     * Get is promotions block active for current placement
     *
     * @return bool
     */
    public function isPromotionsActive()
    {
        return (bool)(
            ($this->isPromotionsActiveForProduct() || $this->isPromotionsActiveForCart())
            && (
                $this->isInstallmentsOrPayLaterActive() ||
                $this->isCreditCardInstallmentsActive()
            )
        );
    }

    /**
     * Get is promotions block active for shopping cart skus
     *
     * @return bool
     */
    public function isPromotionsActiveForCartSkus()
    {
        $quote = $this->checkoutSession->getQuote();

        return $this->availabilityHelper->isTabbyActiveForCart($quote);
    }

    /**
     * Get is promotions block active for product sku
     *
     * @return bool
     */
    public function isPromotionsActiveForProductSku()
    {
        return $this->availabilityHelper->isTabbyActiveForProduct($this->getProduct());
    }

    /**
     * Check if promotion block active for price limits
     *
     * @return bool
     */
    public function isPromotionsActiveForPrice()
    {
        $max_base_price = $this->scopeConfig->getValue(
            'tabby/tabby_api/promo_limit',
            ScopeInterface::SCOPE_STORE
        );
        if ($max_base_price > 0) {
            $max_price = $this->store->getBaseCurrency()->convert(
                $max_base_price,
                $this->getCurrencyCode()
            );
            $price = $this->onShoppingCartPage ? $this->getTabbyCartPrice() : $this->getTabbyProductPrice();
            return $price <= $max_price;
        }
        return true;
    }

    /**
     * Check if promotion block active for cart total limits
     *
     * @return bool
     */
    public function isPromotionsActiveForCartTotal()
    {
        $min_base_price = $this->scopeConfig->getValue(
            'tabby/tabby_api/promo_min_total',
            ScopeInterface::SCOPE_STORE
        );
        if ($min_base_price > 0) {
            $min_price = $this->store->getBaseCurrency()->convert(
                $min_base_price,
                $this->getCurrencyCode()
            );
            return $this->getTabbyCartPrice() >= $min_price;
        }
        return true;
    }

    /**
     * Check if promotion block active for product minimum price
     *
     * @return bool
     */
    public function isPromotionsActiveForProductMinPrice()
    {
        $min_base_price = $this->scopeConfig->getValue(
            'tabby/tabby_api/promo_min_price',
            ScopeInterface::SCOPE_STORE
        );
        if ($min_base_price > 0) {
            $min_price = $this->store->getBaseCurrency()->convert(
                $min_base_price,
                $this->getCurrencyCode()
            );
            return $this->getTabbyProductPrice() >= $min_price;
        }
        return true;
    }

    /**
     * Check if promotion block active for product
     *
     * @return bool
     */
    public function isPromotionsActiveForProduct()
    {
        return $this->scopeConfig->getValue(
            'tabby/tabby_api/product_promotions',
            ScopeInterface::SCOPE_STORE
        )
            && $this->isPromotionsActiveForPrice()
            && $this->isPromotionsActiveForProductMinPrice()
            && $this->isPromotionsActiveForProductSku();
    }

    /**
     * Check if promotion block active for shopping cart content
     *
     * @return bool
     */
    public function isPromotionsActiveForCart()
    {
        return $this->scopeConfig->getValue(
            'tabby/tabby_api/cart_promotions',
            ScopeInterface::SCOPE_STORE
        )
            && $this->isPromotionsActiveForPrice()
            && $this->isPromotionsActiveForCartTotal()
            && $this->isPromotionsActiveForCartSkus();
    }

    /**
     * Check if Tabby methods active for checkout
     *
     * @return bool
     */
    public function isInstallmentsOrPayLaterActive()
    {
        return $this->scopeConfig->getValue(
            'payment/tabby_installments/active',
            ScopeInterface::SCOPE_STORE
        )
            || $this->scopeConfig->getValue(
                'payment/tabby_checkout/active',
                ScopeInterface::SCOPE_STORE
            );
    }

    /**
     * Check if credit card installments active for checkout
     *
     * @return mixed
     */
    public function isCreditCardInstallmentsActive()
    {
        return $this->scopeConfig->getValue(
            'payment/tabby_cc_installments/active',
            ScopeInterface::SCOPE_STORE
        );
    }

    public function getPromoScriptDomain() : string
    {
        return $this->domainHelper->getTabbyCheckoutDomain($this->getCurrencyCode());
    }
    /**
     * Create json config for promotions block
     *
     * @param string $selector
     * @return string
     */
    public function getJsonConfigTabby($selector)
    {
        return $this->jsonSerializer->serialize($this->addPublicKeyToConfig([
            "selector" => $selector,
            "merchantCode" => $this->getMerchantCode(),
            "shouldInheritBg" => (bool)$this->scopeConfig->getValue('tabby/tabby_api/promo_inherit_bg', ScopeInterface::SCOPE_STORE),
            "lang" => $this->getLocaleCode(),
            "source" => $this->onShoppingCartPage ? 'cart' : 'product',
            "sourcePlugin" => "magento2",
            "currency" => $this->getCurrencyCode(),
            "currencyRate" => $this->getCurrencyRate(),
            // we do not set cart price, because we need to update snippet from quote totals in javascript
            "price" => (float)$this->formatAmount($this->onShoppingCartPage ? 0 : $this->getTabbyProductPrice()),
        ]));
    }

    /**
     * Getter for merchantCode
     *
     * @return string
     */
    public function getMerchantCode()
    {
        return $this->onShoppingCartPage
            ? $this->merchantCodeProvider->getMerchantCodeForCart($this->checkoutSession->getQuote())
            : $this->merchantCodeProvider->getMerchantCodeForProduct($this->getProduct());
    }

    /**
     * Getter for shopping cart total price
     *
     * @return mixed
     * @throws LocalizedException
     * @throws NoSuchEntityException
     */
    public function getTabbyCartPrice()
    {
        return $this->store->getBaseCurrency()->convert(
            $this->checkoutSession->getQuote()->getBaseGrandTotal(),
            $this->getCurrencyCode()
        );
    }

    /**
     * Getter for product price in base currency
     *
     * @return float
     * @throws NoSuchEntityException
     */
    public function getTabbyProductPrice()
    {
        return $this->catalogHelper->getTaxPrice(
            $this->getProduct(),
            $this->store->getBaseCurrency()->convert(
                $this->getProduct()->getFinalPrice(),
                $this->getCurrencyCode()
            ),
            true
        );
    }

    /**
     * Getter for currency rate related to base currency
     *
     * @return float|int
     * @throws NoSuchEntityException
     */
    public function getCurrencyRate()
    {
        $from = $this->getCurrencyCode();
        $to = $this->store->getCurrentCurrency()->getCode();
        return $from == $to ? 1 : 1 / $this->store->getBaseCurrency()->getRate($to);
    }

    /**
     * Getter for use local currency config option
     *
     * @return mixed
     */
    public function getUseLocalCurrency()
    {
        return $this->scopeConfig->getValue(
            'tabby/tabby_api/local_currency',
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * Getter for store code
     *
     * @return string
     * @throws NoSuchEntityException
     */
    public function getStoreCode()
    {
        return $this->storeManager->getStore()->getCode();
    }

    /**
     * Adds public key to config array
     *
     * @param array $config
     * @return array
     */
    public function addPublicKeyToConfig($config)
    {
        $plugin_mode = $this->scopeConfig->getValue(
            'tabby/tabby_api/plugin_mode',
            ScopeInterface::SCOPE_STORE
        );

        if ($plugin_mode != '1') {
            $config['publicKey'] = $this->getPublicKey();
        }

        return $config;
    }

    /**
     * Getter for public key
     *
     * @return string
     */
    public function getPublicKey()
    {
        return $this->scopeConfig->getValue(
            'tabby/tabby_api/public_key',
            ScopeInterface::SCOPE_STORE
        );
    }

    /**
     * Getter for locale code
     *
     * @return string
     */
    public function getLocaleCode()
    {
        return $this->localeResolver->getLocale();
    }

    /**
     * Getter for currency code
     *
     * @return string
     * @throws NoSuchEntityException
     */
    public function getCurrencyCode()
    {
        return $this->getUseLocalCurrency()
            ? $this->store->getCurrentCurrency()->getCode()
            : $this->store->getBaseCurrency()->getCode();
    }

    /**
     * Format price
     *
     * @param float $amount
     * @return string
     */
    protected function formatAmount($amount)
    {
        return number_format($amount, 2, '.', '');
    }
}
