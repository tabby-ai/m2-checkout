<?php

declare(strict_types=1);

namespace Tabby\Checkout\Model;

use Magento\Quote\Api\CartItemRepositoryInterface;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;
use Tabby\Checkout\Api\QuoteItemDataInterface;

class QuoteItemData implements QuoteItemDataInterface
{
    public function __construct(
        private readonly QuoteIdMaskFactory $quoteIdMaskFactory,
        private readonly QuoteIdMaskResource $quoteIdMaskResource,
        private readonly CartItemRepositoryInterface $quoteItemRepository
    ) {
    }

    /**
     * Return Guest Quote Item Data by masked cart id
     *
     * @param string $maskedId
     * @return array<int|string, array<string, mixed>>
     */
    public function getGuestQuoteItemData($maskedId): array
    {
        $quoteIdMask = $this->quoteIdMaskFactory->create();
        $this->quoteIdMaskResource->load($quoteIdMask, $maskedId, 'masked_id');

        return $this->getQuoteItemData((string) $quoteIdMask->getQuoteId());
    }

    /**
     * Return Guest Quote Item Data by cart id
     *
     * @param string $quoteId
     * @return array<int|string, array<string, mixed>>
     */
    public function getQuoteItemData($quoteId): array
    {
        $quoteItemData = [];
        $cartId = (int) $quoteId;

        if ($cartId > 0) {
            $quoteItems = $this->quoteItemRepository->getList($cartId);
            foreach ($quoteItems as $index => $quoteItem) {
                if ($quoteItem instanceof QuoteItem) {
                    $quoteItemData[$index] = $quoteItem->toArray();
                }
            }
        }

        return $quoteItemData;
    }
}
