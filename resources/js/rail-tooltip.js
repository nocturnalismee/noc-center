export function tooltipAnchor(rect) {
    return {
        left: Math.round(rect.right + 10),
        top: Math.round(rect.top + rect.height / 2),
    };
}

export function isRailMode() {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return false;
    }

    if (document.documentElement.getAttribute('data-sidebar') === 'collapsed') {
        return true;
    }

    return typeof window.matchMedia === 'function'
        && window.matchMedia('(min-width: 768px) and (max-width: 1023px)').matches;
}

export function initRailTooltips(root = document) {
    if (typeof document === 'undefined' || !document.body) {
        return;
    }

    if (document.querySelector('[data-nav-tooltip]')) {
        return;
    }

    const tooltip = document.createElement('div');

    tooltip.className = 'nav-tooltip';
    tooltip.dataset.navTooltip = 'true';
    tooltip.setAttribute('role', 'tooltip');
    tooltip.hidden = true;
    document.body.appendChild(tooltip);

    const hide = () => {
        tooltip.hidden = true;
    };

    const show = (link) => {
        if (!isRailMode()) {
            return;
        }

        const text = link.dataset.tooltip;

        if (!text) {
            return;
        }

        tooltip.textContent = text;
        tooltip.hidden = false;

        const position = tooltipAnchor(link.getBoundingClientRect());

        tooltip.style.left = `${position.left}px`;
        tooltip.style.top = `${position.top}px`;
    };

    root.querySelectorAll('.nav-link[data-tooltip]').forEach((link) => {
        link.addEventListener('pointerenter', () => show(link));
        link.addEventListener('pointerleave', hide);
        link.addEventListener('focus', () => show(link));
        link.addEventListener('blur', hide);
    });

    window.addEventListener('scroll', hide, { passive: true });
    window.addEventListener('resize', hide);
}
