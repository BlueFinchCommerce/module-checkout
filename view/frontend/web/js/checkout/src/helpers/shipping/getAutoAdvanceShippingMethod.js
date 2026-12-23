/**
 * Return the sole core shipping method when it is safe to skip the shipping step.
 *
 * Legacy shipping method extensions only expose a component URL, so their number
 * of selectable methods is unknown and auto-advance must remain disabled. An
 * extension can opt into counting by registering an object with a methodCount.
 *
 * @param {Boolean} isEnabled
 * @param {Object} cart
 * @param {Array} coreMethods
 * @param {Array} extensionConfigs
 * @returns {Object|null}
 */
export default function getAutoAdvanceShippingMethod(
  isEnabled,
  cart,
  coreMethods = [],
  extensionConfigs = [],
) {
  if (!isEnabled || cart?.is_virtual || !Array.isArray(coreMethods) || coreMethods.length !== 1) {
    return null;
  }

  const extensionMethodCount = extensionConfigs.reduce((count, extensionConfig) => {
    if (count === null
      || typeof extensionConfig !== 'object'
      || !Number.isInteger(extensionConfig.methodCount)
      || extensionConfig.methodCount < 0) {
      return null;
    }

    return count + extensionConfig.methodCount;
  }, 0);

  return extensionMethodCount === 0 ? coreMethods[0] : null;
}
