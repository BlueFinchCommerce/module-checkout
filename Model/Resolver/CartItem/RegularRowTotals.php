<?php

declare(strict_types=1);

namespace BlueFinch\Checkout\Model\Resolver\CartItem;

use Magento\Bundle\Model\Product\Price as BundlePrice;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\BasePrice;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Catalog\Pricing\Price\RegularPrice;
use Magento\Catalog\Pricing\Price\SpecialPrice;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use Magento\Quote\Model\Quote\Item\Option as QuoteItemOption;
use Magento\Tax\Api\Data\QuoteDetailsInterfaceFactory;
use Magento\Tax\Api\Data\QuoteDetailsItemInterfaceFactory;
use Magento\Tax\Api\Data\TaxClassKeyInterface;
use Magento\Tax\Api\Data\TaxClassKeyInterfaceFactory;
use Magento\Tax\Api\TaxCalculationInterface;
use Magento\Tax\Model\Config as TaxConfig;
use Magento\Tax\Model\Sales\Total\Quote\CommonTaxCollector;

class RegularRowTotals implements ResolverInterface
{
    public function __construct(
        private readonly TaxConfig $taxConfig,
        private readonly CommonTaxCollector $taxCollector,
        private readonly TaxCalculationInterface $taxCalculation,
        private readonly QuoteDetailsInterfaceFactory $quoteDetailsFactory,
        private readonly QuoteDetailsItemInterfaceFactory $quoteDetailsItemFactory,
        private readonly TaxClassKeyInterfaceFactory $taxClassKeyFactory,
        private readonly PriceCurrencyInterface $priceCurrency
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
        $quoteProduct = $item->getProduct();
        $product = $simpleProductOption?->getProduct() ?? $quoteProduct;
        $priceInfo = $product->getPriceInfo();
        $specialPrice = $priceInfo->getPrice(SpecialPrice::PRICE_CODE)->getValue();
        if (!is_numeric($specialPrice)) {
            return null;
        }

        $regularPrice = (float) $priceInfo->getPrice(RegularPrice::PRICE_CODE)->getValue();
        $priceModel = $product->getPriceModel();
        // Bundle final prices already include selections, while bundle special prices only describe the base.
        $basePriceCode = $priceModel instanceof BundlePrice ? BasePrice::PRICE_CODE : FinalPrice::PRICE_CODE;
        $finalPrice = (float) $priceInfo->getPrice($basePriceCode)->getValue();
        if ((float) $specialPrice >= $regularPrice || abs((float) $specialPrice - $finalPrice) >= 0.0001) {
            return null;
        }

        $optionAdjustment = $this->getOptionPriceAdjustment($quoteProduct, $regularPrice, $finalPrice);
        if ($product !== $quoteProduct) {
            $optionAdjustment += $this->getOptionPriceAdjustment($product, $regularPrice, $finalPrice);
        }
        if ($priceModel instanceof BundlePrice && (int) $product->getPriceType() === BundlePrice::PRICE_TYPE_FIXED) {
            $optionAdjustment += $this->getBundleSelectionAdjustment($item, $product, $priceModel);
        }

        // Use the same unit price input as quote tax collection so it retains its original tax basis.
        $quoteUnitPrice = (float) ($item->getTaxCalculationPrice() ?? $item->getCalculationPriceOriginal());
        $regularUnitPrice = $quoteUnitPrice + ($regularPrice - $finalPrice) + $optionAdjustment;

        return $this->calculateRowTotals($item, $quoteProduct, $regularUnitPrice);
    }

    /**
     * Calculate how selected options change the price difference between regular and sale prices.
     *
     * @param Product $product
     * @param float $regularPrice
     * @param float $finalPrice
     * @return float
     */
    private function getOptionPriceAdjustment(Product $product, float $regularPrice, float $finalPrice): float
    {
        $optionIds = $product->getCustomOption('option_ids');
        if (!$optionIds) {
            return 0.0;
        }

        $adjustment = 0.0;
        foreach (explode(',', (string) $optionIds->getValue()) as $optionId) {
            $option = $product->getOptionById($optionId);
            $selection = $product->getCustomOption('option_' . $optionId);
            if (!$option || !$selection) {
                continue;
            }

            $optionType = $option->groupFactory($option->getType())
                ->setOption($option)
                ->setConfigurationItemOption($selection);
            $selectionValue = $selection->getValue();
            $adjustment += $optionType->getOptionPrice($selectionValue, $regularPrice)
                - $optionType->getOptionPrice($selectionValue, $finalPrice);
        }

        return $adjustment;
    }

    /**
     * Reprice the actual bundle selections with Magento's bundle price model.
     *
     * @param QuoteItem $item
     * @param Product $product
     * @param BundlePrice $priceModel
     * @return float
     */
    private function getBundleSelectionAdjustment(QuoteItem $item, Product $product, BundlePrice $priceModel): float
    {
        $quantity = $item->getQty();
        $saleSelectionPrice = $priceModel->getTotalBundleItemsPrice($product, $quantity);
        $regularBundle = clone $product;
        $regularBundle->setSpecialPrice(null);
        $regularBundle->setTierPrice([]);
        $regularSelectionPrice = $priceModel->getTotalBundleItemsPrice($regularBundle, $quantity);
        $quote = $item->getQuote();

        return $this->priceCurrency->convert(
            $regularSelectionPrice - $saleSelectionPrice,
            $quote->getStore(),
            $quote->getQuoteCurrencyCode()
        );
    }

    /**
     * Calculate regular row totals with the cart's address, customer, and store tax context.
     *
     * @param QuoteItem $item
     * @param Product $quoteProduct
     * @param float $regularUnitPrice
     * @return array{excluding_tax: float, including_tax: float}
     */
    private function calculateRowTotals(QuoteItem $item, Product $quoteProduct, float $regularUnitPrice): array
    {
        $quote = $item->getQuote();
        $storeId = (int) $quote->getStoreId();
        // Give Magento's tax collector a copy so the live quote keeps its sale price.
        $regularItem = clone $item;
        $regularItem->setQuote($quote)
            ->setData('product', clone $quoteProduct)
            ->setDiscountAmount(0.0)
            ->setOriginalPrice($regularUnitPrice)
            ->setCalculationPrice($regularUnitPrice)
            ->setTaxCalculationPrice($regularUnitPrice);
        $taxItem = $this->taxCollector->mapItem(
            $this->quoteDetailsItemFactory,
            $regularItem,
            $this->taxConfig->priceIncludesTax($storeId),
            false
        );

        $quoteDetails = $this->quoteDetailsFactory->create()
            ->setCustomerId($quote->getCustomerId())
            ->setCustomerTaxClassKey(
                $this->taxClassKeyFactory->create()
                    ->setType(TaxClassKeyInterface::TYPE_ID)
                    ->setValue($quote->getCustomerTaxClassId())
            )
            ->setItems([$taxItem]);
        $this->taxCollector->populateAddressData($quoteDetails, $item->getAddress());

        $taxItemDetails = $this->taxCalculation->calculateTax($quoteDetails, $storeId)->getItems()[$taxItem->getCode()];

        return [
            'excluding_tax' => $taxItemDetails->getRowTotal(),
            'including_tax' => $taxItemDetails->getRowTotalInclTax(),
        ];
    }
}
