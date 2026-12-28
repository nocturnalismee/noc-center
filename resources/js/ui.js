function prefersReducedMotion() {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

export function tabIndicatorGeometry(active, container) {
    return {
        x: active.offsetLeft - container.clientLeft,
        width: active.offsetWidth,
    };
}

export function syncAnchorTabs(tabset, hash) {
    const anchors = Array.from(tabset?.querySelectorAll?.('a[href^="#"]') ?? []);
    const active = anchors.find((anchor) => anchor.getAttribute?.('href') === hash);

    if (!active) {
        return false;
    }

    anchors.forEach((anchor) => {
        if (anchor === active) {
            anchor.setAttribute?.('aria-current', 'location');
        } else {
            anchor.removeAttribute?.('aria-current');
        }
    });

    return true;
}

export function flashElement(element) {
    let timeout;

    const clear = () => {
        element.classList.remove('is-value-flash');
        element.removeEventListener?.('animationend', clear);
        globalThis.clearTimeout(timeout);
    };

    element.classList.add('is-value-flash');
    element.addEventListener?.('animationend', clear, { once: true });
    timeout = globalThis.setTimeout(clear, 400);
}

export function initTabs(root = document) {
    root.querySelectorAll('[data-tabs]').forEach((tabset) => {
        if (tabset.dataset.tabsReady === 'true') {
            return;
        }

        tabset.dataset.tabsReady = 'true';

        const track = tabset.querySelector('[data-tabs-track]') ?? tabset;
        const indicator = tabset.querySelector('[data-tab-indicator]');
        let lastActive = null;

        if (!indicator) {
            return;
        }

        const update = () => {
            const active = tabset.querySelector('[aria-current="page"], [aria-current="location"], [aria-pressed="true"]');

            if (!active) {
                indicator.style.opacity = '0';

                return;
            }

            const geometry = tabIndicatorGeometry(active, track);

            indicator.style.width = `${geometry.width}px`;
            indicator.style.transform = `translateX(${geometry.x}px)`;
            indicator.style.opacity = '1';

            if (active !== lastActive) {
                lastActive = active;
                active.scrollIntoView?.({
                    block: 'nearest',
                    inline: 'nearest',
                    behavior: prefersReducedMotion() ? 'auto' : 'smooth',
                });
            }
        };

        const observer = new MutationObserver(update);

        observer.observe(tabset, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ['aria-current', 'aria-pressed'],
        });

        if (typeof ResizeObserver === 'function') {
            new ResizeObserver(update).observe(tabset);
        }

        const anchorLinks = Array.from(tabset.querySelectorAll?.('a[href^="#"]') ?? []);

        if (anchorLinks.length > 0) {
            const syncFromHash = (hash = window.location?.hash) => {
                if (hash) {
                    syncAnchorTabs(tabset, hash);
                }
            };

            syncFromHash();
            window.addEventListener('hashchange', () => syncFromHash());
            tabset.addEventListener('click', (event) => {
                const link = event.target?.closest?.('a[href^="#"]');

                if (link && tabset.contains?.(link)) {
                    syncFromHash(link.getAttribute('href'));
                }
            });
        }

        window.addEventListener('resize', update);
        document.fonts?.ready?.then(update);
        update();
    });
}

export function initLiveValues(root = document) {
    root.querySelectorAll('[data-live-value]').forEach((element) => {
        if (element.dataset.liveValueReady === 'true') {
            return;
        }

        element.dataset.liveValueReady = 'true';
        let previous = element.textContent;

        const observer = new MutationObserver(() => {
            const current = element.textContent;

            if (current === previous) {
                return;
            }

            previous = current;
            flashElement(element);
        });

        observer.observe(element, {
            subtree: true,
            childList: true,
            characterData: true,
        });
    });
}
