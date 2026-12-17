<?php
declare(strict_types=1);

namespace BlueFinch\Checkout\Plugin\QuoteGraphQl;

use Magento\QuoteGraphQl\Model\Resolver\ShippingAddress\AvailableShippingMethods;

class EnsureShippingMethodCarrierTitle
{
    /**
     * Ensure the non-nullable GraphQL field always contains a string.
     *
     * @param AvailableShippingMethods $subject
     * @param array $result
     * @return array
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterResolve(AvailableShippingMethods $subject, array $result): array
    {
        foreach ($result as &$shippingMethod) {
            $shippingMethod['carrier_title'] = $shippingMethod['carrier_title'] ?? '';
        }
        unset($shippingMethod);

        return $result;
    }
}
