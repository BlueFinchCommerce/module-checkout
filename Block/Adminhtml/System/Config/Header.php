<?php

declare(strict_types=1);

namespace BlueFinch\Checkout\Block\Adminhtml\System\Config;

use Magento\Backend\Block\Template;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Renderer\RendererInterface;

class Header extends Template implements RendererInterface
{
    protected $_template = 'BlueFinch_Checkout::system/config/header.phtml';

    public function render(AbstractElement $element): string
    {
        return $this->toHtml();
    }
}
