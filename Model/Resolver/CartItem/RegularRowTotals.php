<?php

declare(strict_types=1);

namespace BlueFinch\Checkout\Model\Resolver\CartItem;

use Magento\Catalog\Helper\Data as CatalogHelper;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Catalog\Pricing\Price\RegularPrice;
use Magento\Catalog\Pricing\Price\SpecialPrice;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Quote\Model\Quote\Item\Option as QuoteItemOption;

class RegularRowTotals implements ResolverInterface
{
    public function __construct(
        private readonly CatalogHelper $catalogHelper
    ) {
    }

    /**
     * Return the regular row totals for an item on special.
     *
     * @param Field $field
     * @param mixed $context
     * @param ResolveInfo $info
     * @param array<string,mixed>|null $value
     * @param array<string,mixed>|null $args
     * @return array{excluding_tax: float, including_tax: float}|null
     */
    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ): ?array {
        $item = $value['model'] ?? null;
        if (!$item instanceof QuoteItem || $item->getProductType() === 'giftcard') {
            return null;
        }

        /** @var QuoteItemOption|null $simpleProductOption */
        $simpleProductOption = $item->getOptionByCode('simple_product');
        $product = $simpleProductOption?->getProduct() ?? $item->getProduct();
        $priceInfo = $product->getPriceInfo();
        $specialPrice = $priceInfo->getPrice(SpecialPrice::PRICE_CODE)->getValue();
        if (!is_numeric($specialPrice)) {
            return null;
        }

        $regularPrice = (float) $priceInfo->getPrice(RegularPrice::PRICE_CODE)->getValue();
        $finalPrice = (float) $priceInfo->getPrice(FinalPrice::PRICE_CODE)->getValue();
        if ((float) $specialPrice >= $regularPrice || abs((float) $specialPrice - $finalPrice) >= 0.0001) {
            return null;
        }

        // Normalize prices to the same tax basis before carrying over quote option charges.
        $regularPriceInclTax = (float) $this->catalogHelper->getTaxPrice($product, $regularPrice, true);
        $finalPriceInclTax = (float) $this->catalogHelper->getTaxPrice($product, $finalPrice, true);
        $quotePriceInclTax = (float) $this->catalogHelper->getTaxPrice(
            $product,
            (float) $item->getCalculationPrice(),
            true,
            priceIncludesTax: false
        );
        $regularPriceInclTax += $quotePriceInclTax - $finalPriceInclTax;
        $regularPriceExclTax = (float) $this->catalogHelper->getTaxPrice(
            $product,
            $regularPriceInclTax,
            false,
            priceIncludesTax: true
        );
        $quantity = (float) $item->getQty();

        return [
            'excluding_tax' => $regularPriceExclTax * $quantity,
            'including_tax' => $regularPriceInclTax * $quantity,
        ];
    }
}
