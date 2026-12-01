<?php

declare(strict_types=1);

namespace Tabby\Checkout\Model;

use Tabby\Checkout\Api\GuestOrderHistoryInformationInterface;
use Tabby\Checkout\Model\Checkout\Payment\OrderHistory;

class GuestOrderHistoryInformation implements GuestOrderHistoryInformationInterface
{
    public function __construct(
        private readonly OrderHistory $orderHistory
    ) {
    }

    /**
     * Returns order history limited to 10 latest records
     *
     * @param string $email
     * @param string|null $phone
     * @return array<int, array<string, mixed>>
     */
    public function getOrderHistory($email, $phone = null): array
    {
        return $this->orderHistory->getOrderHistoryLimited(null, $email, $phone);
    }
}
