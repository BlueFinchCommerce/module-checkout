<?php

declare(strict_types=1);

namespace BlueFinch\Checkout\Test\Unit\Observer;

use BlueFinch\Checkout\Model\ConfigurationInterface;
use BlueFinch\Checkout\Observer\AddSuccessPageLayoutHandle;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AddSuccessPageLayoutHandleTest extends TestCase
{
    private ConfigurationInterface&MockObject $configuration;
    private LayoutInterface&MockObject $layout;
    private Observer&MockObject $eventObserver;
    private AddSuccessPageLayoutHandle $observer;

    protected function setUp(): void
    {
        $this->configuration = $this->createMock(ConfigurationInterface::class);
        $this->layout = $this->createMock(LayoutInterface::class);
        $this->eventObserver = $this->createMock(Observer::class);

        $this->observer = new AddSuccessPageLayoutHandle($this->configuration);
    }

    public function testExecuteAddsHandle(): void
    {
        $this->setEvent();

        $this->configuration->method('getIsEnabled')->willReturn(true);
        $this->configuration->method('getIsSuccessPageEnabled')->willReturn(true);

        $processor = $this->createMock(ProcessorInterface::class);
        $processor->expects($this->once())
            ->method('addHandle')
            ->with('bluefinchcheckout_checkout_onepage_success');

        $this->layout->expects($this->once())
            ->method('getUpdate')
            ->willReturn($processor);

        $this->observer->execute($this->eventObserver);
    }

    public function testExecuteDoesNotAddHandleWhenNotSuccessPage(): void
    {
        $this->setEvent('catalog_product_view');

        $this->configuration->expects($this->never())
            ->method('getIsEnabled');

        $this->configuration->expects($this->never())
            ->method('getIsSuccessPageEnabled');

        $this->layout->expects($this->never())
            ->method('getUpdate');

        $this->observer->execute($this->eventObserver);
    }

    public function testExecuteDoesNotAddHandleWhenCheckoutDisabled(): void
    {
        $this->setEvent();

        $this->configuration->method('getIsEnabled')->willReturn(false);

        $this->configuration->expects($this->never())
            ->method('getIsSuccessPageEnabled');

        $this->layout->expects($this->never())
            ->method('getUpdate');

        $this->observer->execute($this->eventObserver);
    }

    public function testExecuteDoesNotAddHandleWhenSuccessPageDisabled(): void
    {
        $this->setEvent();

        $this->configuration->method('getIsEnabled')->willReturn(true);
        $this->configuration->method('getIsSuccessPageEnabled')->willReturn(false);

        $this->layout->expects($this->never())
            ->method('getUpdate');

        $this->observer->execute($this->eventObserver);
    }

    private function setEvent(string $fullActionName = 'checkout_onepage_success'): void
    {
        $event = new Event([
            'full_action_name' => $fullActionName,
            'layout' => $this->layout,
        ]);

        $this->eventObserver->method('getEvent')->willReturn($event);
    }
}
