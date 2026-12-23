import { defineStore } from 'pinia';
import useCustomerStore from '@/stores/CustomerStore';
import useGtmStore from '@/stores/ConfigStores/GtmStore';
import useCartStore from '@/stores/CartStore';
import useLoadingStore from '@/stores/LoadingStore';
import useStepsStore from '@/stores/StepsStore';

import deepClone from '@/helpers/addresses/deepClone';
import afterSubmittingShippingInformation from '@/helpers/addresses/afterSubmittingShippingInformation';
import setShippingMethodDataLayer from '@/helpers/dataLayer/setShippingMethodDataLayer';

import setShippingMethodOnCart from '@/services/addresses/setShippingMethodOnCart';
import setAddressesOnCart from '@/services/addresses/setAddressesOnCart';

const pendingShippingInfoRequests = new Map();
let shippingInfoRequestQueue = Promise.resolve();

export default defineStore('shippingMethodsStore', {
  state: () => ({
    shippingErrorMessage: '',
    shippingMethods: [],
    selectedMethod: {},
    cache: {},
    isSubmittingShippingInfo: false,
    isClickAndCollect: false,
    clickAndCollectLocation: {},
  }),
  getters: {
    getError: (state) => state.shippingMethods.filter((rate) => rate.error_message !== '')[0],
  },
  actions: {
    setData(data) {
      this.$patch(data);
    },

    /**
     * Set Shipping Methods
     * @param {*} shippingMethods
     * @returns
     */
    setShippingMethods(shippingMethods) {
      this.setData({
        shippingMethods,
      });

      return shippingMethods;
    },

    async setDefaultShippingMethod() {
      const cartStore = useCartStore();

      const availableMethods = cartStore.cart.shipping_addresses?.[0]?.available_shipping_methods || [];
      const filteredMethods = availableMethods.filter(({ available, isVisible }) => available && isVisible);

      /* eslint-disable camelcase */
      const {
        method_code: methodCode,
      } = cartStore.cart.shipping_addresses?.[0]?.selected_shipping_method || {};

      if (!filteredMethods.length) {
        return false;
      }

      if (methodCode
        && filteredMethods.some(({ method_code }) => methodCode === method_code)) {
        return true;
      }

      // Check if we have shipping methods but not one selected.
      const shippingMethod = filteredMethods[0];
      const result = this.submitShippingInfo(shippingMethod.carrier_code, shippingMethod.method_code);
      /* eslint-enable camelcase */
      return result;
    },

    selectShippingMethod(item) {
      if (item.carrier_code
        && this.$state.selectedMethod?.carrier_code
        && item.carrier_code !== this.$state.selectedMethod.carrier_code) {
        const gtmStore = useGtmStore();
        gtmStore.trackGtmEvent({
          event: 'checkoutOption',
          ecommerce: {
            checkout_option: {
              actionField: {
                step: 2,
                option: 'shipping',
              },
            },
          },
        });
      }
      const clonedMethod = deepClone(item);
      this.$patch({
        selectedMethod: clonedMethod,
      });
      this.clearSubmitShippingInfoCache();
    },

    async setShippingDataFromCartData(data) {
      this.setData({
        shippingErrorMessage: null,
      });

      this.setData({
        selectedMethod: data.shipping_addresses?.[0].selected_shipping_method,
      });

      this.setShippingMethods(data.shipping_addresses[0].available_shipping_methods);

      // If we're on the shipping step but no longer have a shipping method then go back to shipping.
      if (!data.shipping_addresses?.[0]?.selected_shipping_method) {
        const stepsStore = useStepsStore();
        if (stepsStore.paymentActive) {
          await stepsStore.goToShipping();
        } else if (stepsStore.shippingActive) {
          await this.setDefaultShippingMethod();
        }
      }
    },

    async setAddressesOnCart() {
      const customerStore = useCustomerStore();
      const cartStore = useCartStore();
      const { setLoadingState } = useLoadingStore();

      setLoadingState(true);
      try {
        const response = await setAddressesOnCart(customerStore.selected.shipping, customerStore.selected.billing);
        await cartStore.handleCartData(response.cart);
        cartStore.clearCaches(['getCart']);
        return response;
      } finally {
        setLoadingState(false);
      }
    },

    submitShippingInfo(carrierCode, methodCode) {
      const requestKey = `${carrierCode}:${methodCode}`;
      if (pendingShippingInfoRequests.has(requestKey)) {
        return pendingShippingInfoRequests.get(requestKey);
      }

      const { setLoadingState } = useLoadingStore();
      if (!pendingShippingInfoRequests.size) {
        this.setData({
          isSubmittingShippingInfo: true,
        });
        setLoadingState(true);
      }

      const request = shippingInfoRequestQueue
        .catch(() => false)
        .then(() => this.processShippingInfoRequest(carrierCode, methodCode))
        .finally(() => {
          pendingShippingInfoRequests.delete(requestKey);
          if (!pendingShippingInfoRequests.size) {
            this.setData({
              isSubmittingShippingInfo: false,
            });
            setLoadingState(false);
          }
        });

      pendingShippingInfoRequests.set(requestKey, request);
      shippingInfoRequestQueue = request;

      return request;
    },

    async processShippingInfoRequest(carrierCode, methodCode) {
      this.setData({
        shippingErrorMessage: null,
      });

      try {
        const cart = await setShippingMethodOnCart(carrierCode, methodCode);

        const cartStore = useCartStore();
        await cartStore.handleCartData(cart);

        // Allow custom behaviour after setting the shipping information.
        await afterSubmittingShippingInformation();

        // Track this event.
        setShippingMethodDataLayer(carrierCode, methodCode);
        return true;
      } catch (error) {
        this.setData({
          shippingErrorMessage: error.message,
        });
        return false;
      }
    },

    /**
     * Set the method to click and collect.
     */
    async setClickAndCollect() {
      // Only need to do this if we aren't on click and collect already.
      if (!this.isClickAndCollect) {
        const customerStore = useCustomerStore();

        customerStore.createNewAddress('shipping');
        customerStore.createNewAddress('billing');

        await customerStore.getCustomerInformation();
        customerStore.selected.billing.same_as_shipping = true;

        this.setData({
          isClickAndCollect: true,
        });
      }
    },

    /**
     * Set the method to non click and collect.
     */
    async setNotClickAndCollect() {
      // Only need to do this if we're on click and collect.
      if (this.isClickAndCollect) {
        const customerStore = useCustomerStore();
        const cartStore = useCartStore();

        await cartStore.getCart();

        this.$state.selectedMethod = {};

        customerStore.createNewAddress('shipping');
        customerStore.createNewAddress('billing');

        await customerStore.getCustomerInformation();
        customerStore.selected.billing.same_as_shipping = true;

        this.setData({
          isClickAndCollect: false,
        });
      }
    },

    /**
     * Set the click and collect location to store.
     */
    setClickAndCollectLocation(location) {
      this.setData({
        clickAndCollectLocation: {
          ...location,
          lat: parseFloat(location.lat),
          long: parseFloat(location.long),
        },
      });
    },

    getCachedResponse(request, cacheKey, args = {}) {
      if (typeof this.$state.cache[cacheKey] !== 'undefined') {
        return this.$state.cache[cacheKey];
      }

      const data = request(args);
      this.$patch({
        cache: {
          [cacheKey]: data,
        },
      });
      return data;
    },

    clearCaches(cacheKeys) {
      if (cacheKeys.length) {
        cacheKeys.forEach((cacheKey) => {
          this.setData({
            cache: {
              [cacheKey]: undefined,
            },
          });
        });
      }
    },

    clearShippingMethodCache() {
      this.clearCaches(['getShippingMethods']);
      this.clearSubmitShippingInfoCache();
    },

    clearSubmitShippingInfoCache() {
      this.clearCaches(['submitShippingInfo']);
    },
  },
});
