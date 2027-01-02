function prefersReducedMotion() {
    return typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

/**
 * Contract §11: confirmation stays visible for two seconds.
 */
export const COPY_FEEDBACK_MS = 2000;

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

export function activeAnchorForScroll(entries, scrollY, offset = 96, atBottom = false) {
    if (! Array.isArray(entries) || entries.length === 0) {
        return null;
    }

    if (atBottom) {
        return entries[entries.length - 1]?.hash ?? null;
    }

    let active = null;

    for (const entry of entries) {
        if (Number.isFinite(entry.top) && entry.top <= scrollY + offset) {
            active = entry.hash;
        } else {
            break;
        }
    }

    return active ?? entries[0]?.hash ?? null;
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

                // Scroll only the tab track horizontally; scrollIntoView() can
                // also move the page vertically while a scroll-spy updates tabs.
                const targetLeft = Math.max(
                    0,
                    geometry.x - Math.max(0, (track.clientWidth - geometry.width) / 2),
                );

                if (typeof track.scrollTo === 'function') {
                    track.scrollTo({
                        left: targetLeft,
                        behavior: prefersReducedMotion() ? 'auto' : 'smooth',
                    });
                }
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

            const sections = anchorLinks
                .map((anchor) => {
                    const hash = anchor.getAttribute('href');
                    const element = hash ? document.getElementById(hash.slice(1)) : null;

                    return hash && element ? { hash, element } : null;
                })
                .filter(Boolean);

            if (sections.length > 0) {
                const raf = window.requestAnimationFrame?.bind(window)
                    ?? ((callback) => callback());
                let scheduled = false;

                const updateSpy = () => {
                    if (scheduled) {
                        return;
                    }

                    scheduled = true;
                    raf(() => {
                        scheduled = false;
                        const entries = sections.map(({ hash, element }) => ({
                            hash,
                            top: element.getBoundingClientRect().top,
                        }));
                        const doc = document.documentElement;
                        const atBottom = window.scrollY + window.innerHeight >= doc.scrollHeight - 2;
                        const active = activeAnchorForScroll(entries, 0, 96, atBottom);

                        if (active) {
                            syncAnchorTabs(tabset, active);
                        }
                    });
                };

                window.addEventListener('scroll', updateSpy, { passive: true });
                updateSpy();
            }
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
