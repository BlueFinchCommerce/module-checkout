import { defineAsyncComponent } from 'vue';

export default () => {
  const shippingMethods = {};
  // Look at window.bluefinchCheckout.shippingMethods object to trigger the loading of all shipping methods.
  if (window.bluefinchCheckout?.shippingMethods) {
    Object.keys(window.bluefinchCheckout.shippingMethods).forEach((shippingMethod) => {
      const shippingMethodConfig = window.bluefinchCheckout.shippingMethods[shippingMethod];
      const component = typeof shippingMethodConfig === 'string'
        ? shippingMethodConfig
        : shippingMethodConfig.component;

      shippingMethods[shippingMethod] = defineAsyncComponent(() => (
        import(
          /* @vite-ignore */
          component
        )));
    });
  }

  return shippingMethods;
};
