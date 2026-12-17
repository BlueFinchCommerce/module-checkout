import { mount } from '@vue/test-utils';
import { createTestingPinia } from '@pinia/testing';
import getShippingMethodsRecoveryMessage from '@/helpers/shipping/getShippingMethodsRecoveryMessage';
import ShippingMethod from './ShippingMethod.vue';

describe('ShippingMethod.vue', () => {
  it('ShippingMethod exist', () => {
    const wrapper = mount(ShippingMethod, {
      global: {
        plugins: [createTestingPinia()],
      },
    });
    expect(wrapper.isVisible()).toBe(true);
    expect(wrapper.findComponent(ShippingMethod).exists()).toBe(true);
  });

  it('uses the current translation when recovery guidance is empty', () => {
    expect(getShippingMethodsRecoveryMessage('', 'Default recovery message')).toBe('Default recovery message');
  });

  it('uses configured recovery guidance and sanitises its HTML', () => {
    const configuredValue = '<strong>Try another address.</strong><script>alert(1)</script>';

    expect(getShippingMethodsRecoveryMessage(configuredValue, 'Default recovery message'))
      .toBe('<strong>Try another address.</strong>');
  });
});
