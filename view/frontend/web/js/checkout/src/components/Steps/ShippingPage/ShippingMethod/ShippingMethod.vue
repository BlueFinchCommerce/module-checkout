<template>
  <section>
    <div class="checkout-section checkout-shipping">
      <ProgressBar />

      <component
        :is="ageCheckerExtension"
        v-for="ageCheckerExtension in ageCheckerExtensions"
        :key="ageCheckerExtension"
      />
      <div class="checkout-shipping-methods">
        <div class="checkout-shipping-methods__title">
          <div class="checkout-shipping-methods__title-icon">
            <Shipping
              fill="black"
              :data-cy="'select-shipping-icon'"
            />
          </div>
          <div class="title">
            <TextField
              class="main-text"
              :text="shippingStepText"
              :data-cy="'select-shipping-title'"
            />
          </div>
          <div class="divider-line" />
        </div>
        <ErrorMessage
          v-if="shippingErrorMessage"
          :message="shippingErrorMessage"
          :attached="false"
        />
        <component
          :is="shippingMethodAdditionalContainer"
          v-for="shippingMethodAdditionalContainer in shippingMethodAdditionalContainers"
          :key="shippingMethodAdditionalContainer"
        />
        <div
          v-if="hasAnyShippingMethod"
          class="shipping-method__container"
        >
          <template
            v-for="(item) in getShippingMethods"
            :key="item.carrier_code"
          >
            <span
              class="shipping-method__label"
              :class="{
                'selected': (
                  item.method_code === cart.shipping_addresses?.[0]?.selected_shipping_method?.method_code
                )
              }"
              @click="handleChange(item)"
              @keydown.enter="handleChange(item)"
            >
              <span class="shipping-method__input">
                <RadioButton
                  :id="item.method_code"
                  :data-cy="`${item.method_code}-radio-input`"
                  :checked="item.method_code === cart.shipping_addresses?.[0]?.selected_shipping_method?.method_code"
                  name="shipping-option"
                />
              </span>
              <span class="shipping-method__content">
                <TextField
                  v-if="item.method_title"
                  :text="item.method_title"
                  :data-cy="`${item.method_code}-method-title`"
                />
                <TextField
                  v-if="item.carrier_title"
                  :text="item.carrier_title"
                  :data-cy="`${item.method_code}-carrier-title`"
                />
              </span>
              <TextField
                class="shipping-method__price"
                :text="Number(taxCartDisplayShipping) === 2 || Number(taxCartDisplayShipping) === 3
                  ? formatPrice(item.price_incl_tax.value)
                  : formatPrice(item.price_excl_tax.value)"
                :data-cy="`${item.method_code}-price`"
              />
            </span>
          </template>
          <component
            :is="additionalShippingMethod"
            v-for="additionalShippingMethod in additionalShippingMethods"
            :key="additionalShippingMethod"
          />
        </div>
        <TextField
          v-else-if="!hasAnyShippingMethod"
          class="checkout-shipping-methods__error"
          :text="noShippingMethodsMessage"
          :data-cy="'no-shipping-methods-text'"
        />
        <span
          v-else-if="getError"
          v-html="getError"
        />
      </div>
      <component
        :is="belowShippingMethodsExtension"
        v-for="belowShippingMethodsExtension in belowShippingMethodsExtensions"
        :key="belowShippingMethodsExtension"
      />
      <MyButton
        type="submit"
        primary
        :data-cy="'proceed-to-payment-button'"
        :label="proceedToPayText"
        :disabled="(!hasAnyShippingMethod
          || !cart.shipping_addresses?.[0]?.selected_shipping_method?.method_code)
          || (typeof ageCheckRequired !== 'undefined' && ageCheckRequired && ageCheckerErrors)"
        @click="goToPayment"
      />
    </div>
  </section>
</template>

<script>
// Stores
import { mapState, mapActions } from 'pinia';
import useCustomerStore from '@/stores/CustomerStore';
import useShippingMethodsStore from '@/stores/ShippingMethodsStore';
import useCartStore from '@/stores/CartStore';
import useConfigStore from '@/stores/ConfigStores/ConfigStore';
import useStepsStore from '@/stores/StepsStore';

// Helpers
import formatPrice from '@/helpers/payment/formatPrice';
import getShippingMethodsRecoveryMessage from '@/helpers/shipping/getShippingMethodsRecoveryMessage';
import getAutoAdvanceShippingMethod from '@/helpers/shipping/getAutoAdvanceShippingMethod';

// Components
import ErrorMessage from '@/components/Core/ContentComponents/Messages/ErrorMessage/ErrorMessage.vue';
import TextField from '@/components/Core/ContentComponents/TextField/TextField.vue';
import MyButton from '@/components/Core/ActionComponents/Button/Button.vue';
import ProgressBar from '@/components/Steps/GlobalComponents/ProgressBar/ProgressBar.vue';
import RadioButton from '@/components/Core/ActionComponents/Inputs/RadioButton/RadioButton.vue';

// Icons
import Shipping from '@/components/Core/Icons/Shipping/Shipping.vue';

// Extensions
import shippingMethods from '@/extensions/shippingMethods';
import belowShippingMethodsExtensions from '@/extensions/belowShippingMethodsExtensions';
import ageCheckerExtensions from '@/extensions/ageCheckerExtensions';
import shippingMethodAdditionalContainers from '@/extensions/shippingMethodAdditionalContainers';

export default {
  name: 'ShippingMethod',
  components: {
    ErrorMessage,
    TextField,
    Shipping,
    MyButton,
    ProgressBar,
    RadioButton,
    ...shippingMethods(),
    ...belowShippingMethodsExtensions(),
    ...ageCheckerExtensions(),
    ...shippingMethodAdditionalContainers(),
  },
  props: {
    buttonText: {
      type: String,
      default: 'Continue to Payment',
    },
  },
  data() {
    return {
      additionalShippingMethods: [],
      belowShippingMethodsExtensions: [],
      ageCheckerExtensions: [],
      shippingMethodAdditionalContainers: [],
      hasSubmitted: false,
      shippingStepText: '',
      shippingStepTextId: 'bluefinch-checkout-shippingstep-text',
      proceedToPayText: '',
      proceedToPayTextId: 'bluefinch-checkout-proceedtopay-text',
      noShippingMethodsText: '',
      hasAttemptedAutoAdvance: false,
    };
  },
  computed: {
    ...mapState(useCartStore, ['cart', 'getShippingMethods']),
    ...mapState(useConfigStore, ['locale', 'taxCartDisplayShipping', 'ageCheckRequired', 'ageCheckerErrors']),
    ...mapState(useCustomerStore, ['selected']),
    ...mapState(useStepsStore, ['autoAdvanceSingleShippingMethodAllowed', 'paymentActive']),
    ...mapState(useShippingMethodsStore, [
      'getError',
      'selectedMethod',
      'shippingErrorMessage',
    ]),
    hasAnyShippingMethod() {
      const hasCore = Array.isArray(this.getShippingMethods) && this.getShippingMethods.length > 0;
      const hasAdditional = Array.isArray(this.additionalShippingMethods) && this.additionalShippingMethods.length > 0;
      return hasCore || hasAdditional;
    },
    noShippingMethodsMessage() {
      return getShippingMethodsRecoveryMessage(
        this.noShippingMethodsText,
        this.$t('errorMessages.noShippingMethods'),
      );
    },
    autoAdvanceShippingMethod() {
      return getAutoAdvanceShippingMethod(
        window.bluefinchCheckout?.autoAdvanceSingleShippingMethod === true,
        this.cart,
        this.getShippingMethods,
        Object.values(window.bluefinchCheckout?.shippingMethods || {}),
      );
    },
    canAutoAdvance() {
      return this.autoAdvanceShippingMethod
        && this.autoAdvanceSingleShippingMethodAllowed
        && !this.paymentActive
        && !(typeof this.ageCheckRequired !== 'undefined'
          && this.ageCheckRequired
          && this.ageCheckerErrors);
    },
  },
  async created() {
    if (!this.locale) {
      await this.getInitialConfig();
    }
    this.additionalShippingMethods = Object.keys(shippingMethods());
    this.belowShippingMethodsExtensions = Object.keys(belowShippingMethodsExtensions());
    this.ageCheckerExtensions = Object.keys(ageCheckerExtensions());
    this.shippingMethodAdditionalContainers = Object.keys(shippingMethodAdditionalContainers());
    this.shippingStepText = window.bluefinchCheckout?.[this.shippingStepTextId] || this.$t('shippingStep.stepTitle');
    this.proceedToPayText = window.bluefinchCheckout?.[this.proceedToPayTextId] || this.$t('shippingStep.proceedToPay');
    this.noShippingMethodsText = window.bluefinchCheckout?.noShippingMethodsMessage || '';

    const shippingMethodWasSet = await this.setDefaultShippingMethod();
    if (shippingMethodWasSet && this.canAutoAdvance && !this.hasAttemptedAutoAdvance) {
      this.hasAttemptedAutoAdvance = true;
      this.goToPayment();
    }
  },
  methods: {
    ...mapActions(useShippingMethodsStore, [
      'submitShippingInfo',
      'selectShippingMethod',
      'setDefaultShippingMethod',
    ]),
    ...mapActions(useStepsStore, ['goToPayment']),
    ...mapActions(useConfigStore, ['getInitialConfig']),

    formatPrice(price) {
      if (price === 0) {
        return 'FREE';
      }
      return formatPrice(price);
    },

    async handleChange(item) {
      this.selectShippingMethod(item);
      await this.submitShippingInfo(item.carrier_code, item.method_code);
    },
  },
};
</script>

<style lang="scss">
@import "./styles.scss";
</style>
