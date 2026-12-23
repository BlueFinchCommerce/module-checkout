<?php

declare(strict_types=1);

namespace BlueFinch\Checkout\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use BlueFinch\Checkout\Model\ConfigurationInterface;

class AddSuccessPageLayoutHandle implements ObserverInterface
{

    /**
     * Constructor
     *
     * @param ConfigurationInterface $configuration
     */
    public function __construct(
        private readonly ConfigurationInterface $configuration
    ) {
    }

    /**
     * @inheritDoc
     */
    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();

        if ($event->getFullActionName() !== 'checkout_onepage_success') {
            return;
        }

        if (!$this->configuration->getIsEnabled() || !$this->configuration->getIsSuccessPageEnabled()
        ) {
            return;
        }

        $event->getLayout()->getUpdate()->addHandle(
            'bluefinchcheckout_checkout_onepage_success'
        );
    }
}
