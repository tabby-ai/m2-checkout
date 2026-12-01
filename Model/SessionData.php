<?php

namespace Tabby\Checkout\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Checkout\Model\Session;
use Magento\Framework\Api\AttributeValueFactory;
use Magento\Framework\Api\ExtensionAttributesFactory;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Model\AbstractExtensibleModel;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Magento\Framework\Webapi\Rest\Request as RestRequest;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Quote\Model\ResourceModel\Quote as QuoteResource;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Store\Model\StoreManagerInterface;
use Tabby\Checkout\Api\SessionDataInterface;
use Tabby\Checkout\Gateway\ConfigInterface;
use Tabby\Checkout\Gateway\Helper\Meta as MetaHelper;
use Tabby\Checkout\Model\Api\DdLog;
use Tabby\Checkout\Model\Api\Tabby\Checkout as CheckoutApi;

class SessionData implements SessionDataInterface
{
    public function __construct(
        protected readonly ConfigInterface $moduleConfig,
        protected readonly RestRequest $request,
        protected readonly DdLog $ddlog,
        protected readonly StoreManagerInterface $storeManager,
        protected readonly CheckoutApi $checkoutApi,
        protected readonly MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId,
        protected readonly QuoteFactory $quoteFactory,
        protected readonly QuoteResource $quoteResource,
        protected readonly QuoteIdMaskFactory $quoteIdMaskFactory,
        protected readonly MerchantCodeProvider $merchantCodeProvider,
        protected readonly UserContextInterface $userContext,
        protected readonly MetaHelper $metaHelper,
    ) {
    }

    /**
     * @inheritdoc
     */
    public function createSessionForCustomer(string $cartId) : array
    {
        $quote = $this->getQuoteById($cartId);

        if (!$this->userContext->getUserId() || ($quote->getCustomerId() != $this->userContext->getUserId())) {
            return ['status' => 'Acceess denied.'];
        }
        return $this->createSession($quote);
    }

    /**
     * @inheritdoc
     */
    public function createSessionForGuest(string $cartId) : array
    {

        $quoteId = $this->maskedQuoteIdToQuoteId->execute($cartId);
        
        if (!$quoteId) {
            return ['status' => 'Wrong quote'];
        }

        $quote = $this->getQuoteById($quoteId);

        if (!$quote->getCustomerIsGuest()) {
            return ['status' => 'Acceess denied.'];
        }

        return $this->createSession($quote);
    }

    private function getQuoteById($quoteId) : \Magento\Quote\Model\Quote
    {
        $quote = $this->quoteFactory->create();
        $this->quoteResource->load($quote, $quoteId);

        return $quote;
    }

    private function getStore() : \Magento\Store\Model\Store
    {
        /** @var \Magento\Store\Model\Store $store */
        $store = $this->storeManager->getStore();

        return $store;
    }

    /**
     * @inheritdoc
     */
    public function createSession($quote) : array
    {
        $data = [];
        try {

            $data = json_decode($this->request->getContent(), true);
            // allow use local store currency
            $data['payment'] = array_merge($data['payment'], $this->getPaymentObject($quote));
            if (!array_key_exists('buyer', $data['payment'])) {
                $data['payment']['buyer'] = [];
            }
            if (!array_key_exists('phone', $data['payment']['buyer'])) {
                $data['payment']['buyer']['phone'] = '';
            }
            if (!array_key_exists('email', $data['payment']['buyer'])) {
                $data['payment']['buyer']['email'] = '';
            }

            $data['payment']['meta'] = $this->metaHelper->getPaymentObjectMetaFields();
            // get right merchant code
            $data['merchant_code'] = $this->merchantCodeProvider->getMerchantCodeForCart($quote);
            $session = $this->checkoutApi->createSession(
                (int)$this->getStore()->getStoreId(),
                $data
            );
            return [[
                "status"                => $session->status,
                "payment_id"            => $session->payment->id,
                "available_products"    => $session->configuration->available_products,
            ]];
        } catch (\Exception $e) {
            $this->ddlog->log(
                'error',
                'Error creating prescoring session',
                $e,
                ['data' => $data]
            );
        }

        return [[
            'status'    => 'rejected',
        ]];
    }

    /**
     * Returns payment object from quote provided
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @return array
     */
    protected function getPaymentObject($quote)
    {

        $address = $quote->getShippingAddress();
        $address->collectShippingRates();

        return [
            "amount"    => $this->getTabbyPrice($quote, 'grand_total'),
            "currency"  => $this->getIsInLocalCurrency()
                ? $quote->getQuoteCurrencyCode()
                : $quote->getBaseCurrencyCode(),
            "description" => $quote->getEntityId(),
            "order"     => [
                "tax_amount"        => $this->getTabbyPrice($address, 'tax_amount'),
                "shipping_amount"   => $this->getTabbyPrice($address, 'shipping_amount'),
                "discount_amount"   => $this->getTabbyPrice($quote, 'discount_amount'),
                "reference_id"      => $quote->getEntityId(),
                "items"             => $this->getQuoteItems($quote),
            ],
        ];
    }

    /**
     * Returns items from quote provided
     *
     * @param \Magento\Quote\Model\Quote $quote
     * @return array
     */
    private function getQuoteItems($quote)
    {
        $items = [];
        foreach ($quote->getAllVisibleItems() as $item) {
            $items[] = [
                'title'         => $item->getName(),
                'description'   => $item->getDescription(),
                'quantity'      => $item->getQty() * 1,
                'unit_price'    => (float)$this->getTabbyPrice($item, 'price')
                    - (float)$this->getTabbyPrice($item, 'discount_amount')
                    + (float)$this->getTabbyPrice($item, 'tax_amount'),
                'tax_amount'    => $this->getTabbyPrice($item, 'tax_amount'),
                'reference_id'  => $item->getSku(),
                'brand'         => $item->getProduct()->getAttributeText('manufacturer') ?: null,
                'product_url'   => $item->getProduct()->getUrlInStore(),
            ];
        }
        return $items;
    }

    /**
     * Returns formatted price field value from object
     *
     * @param mixed $object
     * @param string $field
     * @return string
     */
    private function getTabbyPrice($object, $field)
    {
        return number_format(
            $this->getIsInLocalCurrency()
                ? ($object->getData($field) ?: 0)
                : ($object->getData('base_' . $field) ?: 0),
            2,
            '.',
            ''
        );
    }
    /**
     * Returns use local currency setting
     *
     * @return bool
     */
    private function getIsInLocalCurrency()
    {
        return $this->moduleConfig->getValue('local_currency');
    }
}
