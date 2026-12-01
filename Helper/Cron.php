<?php
namespace Tabby\Checkout\Helper;

use Magento\Cron\Model\Schedule;
use Magento\Cron\Model\ResourceModel\Schedule\CollectionFactory;
use Magento\Framework\Intl\DateTimeFactory;

class Cron
{
    public function __construct(
        protected readonly CollectionFactory $scheduleCollectionFactory,
        protected readonly DateTimeFactory $dateTimeFactory
    ) {
    }

    public function isCronActive() : bool
    {
        // check tasks success runs last hour
        $DatabaseDateTime = $this->dateTimeFactory->create('3 hour ago', new \DateTimeZone('GMT'));

        $pendingJobs = $this->scheduleCollectionFactory->create();
        $pendingJobs->addFieldToFilter('status', Schedule::STATUS_SUCCESS);
        $pendingJobs->addFieldToFilter('executed_at', ['gt' => $DatabaseDateTime]);
        $pendingJobs->addFieldToFilter('job_code', 'tabby_order_service');

        return $pendingJobs->count() > 0;
    }
}
