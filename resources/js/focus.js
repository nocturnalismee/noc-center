const FOCUSABLE_SELECTOR = [
    'a[href]',
    'area[href]',
    'button',
    'input',
    'select',
    'textarea',
    'iframe',
    'object',
    'embed',
    '[tabindex]',
    '[contenteditable]',
].join(', ');

/**
 * Return the keyboard-focusable elements inside a container, in DOM order.
 * Disabled, hidden, inert, and negative-tabindex elements are excluded.
 *
 * @param {ParentNode|null|undefined} container
 * @returns {HTMLElement[]}
 */
export function focusableElements(container) {
    if (!container || typeof container.querySelectorAll !== 'function') {
        return [];
    }

    return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter((element) => {
        if (element.disabled || element.hidden) {
            return false;
        }

        if (element.getAttribute?.('tabindex') === '-1') {
            return false;
        }

        if (element.getAttribute?.('aria-hidden') === 'true') {
            return false;
        }

        if (element.hasAttribute?.('hidden') || element.hasAttribute?.('inert')) {
            return false;
        }

        if (typeof element.closest === 'function' && element.closest('[inert], [hidden]')) {
            return false;
        }

        const view = element.ownerDocument?.defaultView
            ?? (typeof globalThis.getComputedStyle === 'function' ? globalThis : null);

        if (view && typeof view.getComputedStyle === 'function') {
            const style = view.getComputedStyle(element);

            if (style?.display === 'none' || style?.visibility === 'hidden' || style?.visibility === 'collapse') {
                return false;
            }
        }

        if (typeof element.getClientRects === 'function' && element.getClientRects().length === 0) {
            return false;
        }

        return true;
    });
}

/**
 * Move one step through a focus list with wrap-around in both directions.
 *
 * @param {number} current
 * @param {number} direction
 * @param {number} length
 * @returns {number}
 */
export function nextFocusIndex(current, direction, length) {
    if (!Number.isFinite(length) || length <= 0) {
        return -1;
    }

    const step = direction < 0 ? -1 : 1;

    if (!Number.isFinite(current) || current < 0 || current >= length) {
        return step < 0 ? length - 1 : 0;
    }

    return (Math.trunc(current) + step + length) % length;
}
