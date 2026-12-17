const ALLOWED_TAGS = new Set(['A', 'BR', 'EM', 'LI', 'OL', 'P', 'STRONG', 'UL']);
const BLOCKED_TAGS = new Set([
  'BUTTON',
  'EMBED',
  'FORM',
  'IFRAME',
  'INPUT',
  'MATH',
  'OBJECT',
  'SCRIPT',
  'STYLE',
  'SVG',
]);

const isSafeUrl = (value) => {
  try {
    const url = new URL(value, window.location.origin);
    return ['http:', 'https:', 'mailto:', 'tel:'].includes(url.protocol);
  } catch (error) {
    return false;
  }
};

const sanitizeElement = (element) => {
  Array.from(element.children).forEach(sanitizeElement);

  if (BLOCKED_TAGS.has(element.tagName)) {
    element.remove();
    return;
  }

  if (!ALLOWED_TAGS.has(element.tagName)) {
    element.replaceWith(...element.childNodes);
    return;
  }

  Array.from(element.attributes).forEach((attribute) => {
    const isAllowedLinkAttribute = element.tagName === 'A'
      && ['href', 'target', 'title'].includes(attribute.name);

    if (!isAllowedLinkAttribute) {
      element.removeAttribute(attribute.name);
    }
  });

  if (element.tagName !== 'A') {
    return;
  }

  const href = element.getAttribute('href');
  if (href && !isSafeUrl(href)) {
    element.removeAttribute('href');
  }

  const target = element.getAttribute('target');
  if (target && !['_blank', '_self'].includes(target)) {
    element.removeAttribute('target');
  }

  if (element.getAttribute('target') === '_blank') {
    element.setAttribute('rel', 'noopener noreferrer');
  }
};

export const sanitizeRecoveryMessage = (message) => {
  const template = document.createElement('template');
  template.innerHTML = message;
  Array.from(template.content.children).forEach(sanitizeElement);
  return template.innerHTML;
};

export default (configuredValue, fallback) => {
  const message = configuredValue?.trim() || fallback;
  return sanitizeRecoveryMessage(message);
};
