import functionExtension from '@/extensions/functionExtension';
import getMagentoSolutionType from '@/helpers/getMagentoSolutionType';

export default async () => {
  // Initialize the gift_wrapping query part based on Magento edition
  let giftWrappingQuerySimple = '';
  let giftWrappingQueryBundle = '';
  let giftWrappingQuery = '';
  let giftCardItemQuery = '';

  if (getMagentoSolutionType()) {
    giftWrappingQuerySimple = `
    ... on SimpleCartItem {
        gift_wrapping {
          price {
            value
          }
        }
      }
    `;

    giftWrappingQueryBundle = `
    ... on BundleCartItem {
        gift_wrapping {
          price {
            value
          }
        }
      }
    `;

    giftWrappingQuery = `
       gift_wrapping {
         price {
           value
         }
       }
    `;

    giftCardItemQuery = `
     ... on GiftCardCartItem {
        recipient_name
        sender_name
        message
        amount {
          value
        }
      }
    `;
  }

  const [additionalItemFields = ''] = await functionExtension(
    'getCartItemAdditionalFields',
    [''],
  );

  // Build the full cart items query string
  const items = `
    items {
      __typename
      id
      uid
      ${giftWrappingQuerySimple}
      ${giftWrappingQueryBundle}
      ... on ConfigurableCartItem {
        configurable_options {
          option_label
          value_label
        }
        configured_variant {
          thumbnail {
            url
            label
          }
        }
        ${giftWrappingQuery}
      }
      ${giftCardItemQuery}
      prices {
        row_total {
          value
        }
        row_total_including_tax {
          value
        }
        regular_row_totals {
          excluding_tax
          including_tax
        }
      }
      product {
        name
        sku
        id
        thumbnail {
          url
          label
        }
        price_range {
          minimum_price {
            final_price {
              value
            }
          }
        }
        special_price
        ... on SimpleProduct {
          weight
        }
      }
      quantity
      quantity_constraints {
        minimum
        maximum
        increment
      }
      ${additionalItemFields}
      errors {
        code
        message
      }
    }
  `;

  // Perform the function extension with the built query
  const [modifiedCart] = await functionExtension('getItems', [items]);

  return modifiedCart;
};
