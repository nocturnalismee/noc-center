import '@fontsource-variable/inter';
import '@fontsource/jetbrains-mono/400.css';

import { Alpine, Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { initAlertSound } from './alert-sound';
import { fitSeriesCharts, initSeriesCharts, refreshSeriesCharts, updateSeriesCharts } from './charts';
import { focusableElements, nextFocusIndex } from './focus';
import { createMorphedHandler } from './morph';
import { bootRealtime } from './realtime';
import { registerRealtimeRefresh } from './realtime-refresh';
import { registerLivewireConnectionStatus, realtimeFailure } from './connection-status';
import { registerLivewireProgress } from './refresh-progress';
import { COPY_FEEDBACK_MS, initLiveValues, initTabs } from './ui';
import { initInstallChecklists } from './install-checklist';
import { initRailTooltips } from './rail-tooltip';
import { initSidebarDrag } from './sidebar-drag';

window.Alpine = Alpine;
window.NocCharts = { fitSeriesCharts, refreshSeriesCharts, updateSeriesCharts };

registerRealtimeRefresh(Alpine);

const connectionStatus = registerLivewireConnectionStatus(Livewire, document.querySelector('[data-connection-banner]'));

window.addEventListener('noc:realtime-status', (event) => {
    connectionStatus.set(
        'realtime',
        realtimeFailure(Boolean(window.__NOC_REALTIME__?.enabled), event?.detail?.status),
    );
});

bootRealtime();

const handleMorphed = createMorphedHandler({
    fitSeriesCharts,
    updateSeriesCharts,
    initTabs,
    initLiveValues,
    initWaitingIndicators,
});

Livewire.hook('morphed', ({ el }) => handleMorphed(el));
registerLivewireProgress(Livewire, document.querySelector('[data-refresh-progress]'));

Livewire.start();

const root = document.documentElement;
const mobileQuery = window.matchMedia('(max-width: 767px)');

function prefersReducedMotion() {
    return typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function sidebarElement() {
    return document.getElementById('sidebar');
}

function backdropElement() {
    return document.querySelector('[data-sidebar-backdrop]');
}

function appContentElement() {
    return document.querySelector('[data-app-content]');
}

let sidebarOpener = null;

function setBackgroundInert(inert) {
    [appContentElement(), document.querySelector('.skip-link')].forEach((element) => {
        if (!element) {
            return;
        }

        if (inert) {
            element.setAttribute('inert', '');
        } else {
            element.removeAttribute('inert');
        }
    });
}

function openSidebar() {
    const sidebar = sidebarElement();
    const backdrop = backdropElement();

    if (!sidebar) {
        return;
    }

    sidebarOpener = document.activeElement instanceof HTMLElement
        ? document.activeElement
        : document.querySelector('[data-sidebar-open]');

    sidebar.classList.add('is-open');
    sidebar.setAttribute('role', 'dialog');
    sidebar.setAttribute('aria-modal', 'true');

    if (backdrop) {
        backdrop.hidden = false;
        backdrop.classList.add('is-open');
    }

    setBackgroundInert(true);
    document.querySelector('[data-sidebar-open]')?.setAttribute('aria-expanded', 'true');
    sidebar.focus();
}

function closeSidebar({ restoreFocus = true } = {}) {
    const sidebar = sidebarElement();
    const backdrop = backdropElement();

    if (!sidebar?.classList.contains('is-open')) {
        return;
    }

    sidebar.classList.remove('is-open');
    sidebar.removeAttribute('role');
    sidebar.removeAttribute('aria-modal');

    if (backdrop) {
        backdrop.classList.remove('is-open');
        backdrop.hidden = true;
    }

    setBackgroundInert(false);
    document.querySelector('[data-sidebar-open]')?.setAttribute('aria-expanded', 'false');

    const opener = sidebarOpener ?? document.querySelector('[data-sidebar-open]');

    sidebarOpener = null;

    if (restoreFocus) {
        opener?.focus();
    }
}

initSidebarDrag({
    sidebar: sidebarElement(),
    backdrop: backdropElement(),
    isOpen: () => sidebarElement()?.classList.contains('is-open') ?? false,
    isMobile: () => mobileQuery.matches,
    onClose: () => closeSidebar(),
    prefersReducedMotion,
});

let accountMenuOpen = false;
let accountMenuHideTimer = null;

function accountMenuTrigger() {
    return document.querySelector('[data-account-trigger]');
}

function accountMenuPanel() {
    return document.getElementById('account-menu');
}

function accountMenuItems() {
    return Array.from(accountMenuPanel()?.querySelectorAll('[role="menuitem"]') ?? [])
        .filter((item) => !item.disabled && !item.hidden);
}

function setAccountMenuOpen(open, { restoreFocus = false } = {}) {
    const trigger = accountMenuTrigger();
    const panel = accountMenuPanel();

    if (!trigger || !panel) {
        return;
    }

    window.clearTimeout(accountMenuHideTimer);
    accountMenuOpen = open;
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');

    if (open) {
        panel.hidden = false;
        window.requestAnimationFrame(() => panel.classList.add('is-open'));
    } else {
        panel.classList.remove('is-open');

        if (prefersReducedMotion()) {
            panel.hidden = true;
        } else {
            accountMenuHideTimer = window.setTimeout(() => {
                panel.hidden = true;
            }, 140);
        }
    }

    if (restoreFocus) {
        trigger.focus();
    }
}

function closeAccountMenu(options = {}) {
    if (!accountMenuOpen) {
        return;
    }

    setAccountMenuOpen(false, options);
}

function moveMenuFocus(direction, edge = null) {
    const items = accountMenuItems();

    if (items.length === 0) {
        return;
    }

    let index;

    if (edge === 'first') {
        index = 0;
    } else if (edge === 'last') {
        index = items.length - 1;
    } else {
        index = nextFocusIndex(items.indexOf(document.activeElement), direction, items.length);
    }

    items[index]?.focus();
}

function applyTheme(theme) {
    const dark = theme === 'dark';

    root.classList.toggle('dark', dark);
    root.setAttribute('data-theme', dark ? 'dark' : 'light');

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute('aria-pressed', dark ? 'true' : 'false');
    });

    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { theme } }));
}

function toggleTheme() {
    const next = root.classList.contains('dark') ? 'light' : 'dark';

    try {
        localStorage.setItem('theme', next);
    } catch (error) {
        // Storage can be unavailable; the in-page theme still changes.
    }

    applyTheme(next);
}

function applySidebar(state) {
    const collapsed = state === 'collapsed';

    root.setAttribute('data-sidebar', collapsed ? 'collapsed' : 'expanded');

    document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
        button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        button.setAttribute('aria-label', collapsed ? 'Expand sidebar' : 'Collapse sidebar');
    });
}

function applyPlatformHints() {
    const isApple = /Mac|iPhone|iPad|iPod/.test(navigator.platform);

    document.querySelectorAll('[data-search-hint]').forEach((hint) => {
        hint.textContent = isApple ? '⌘K' : 'Ctrl K';
    });
}

function toggleSidebar() {
    const next = root.getAttribute('data-sidebar') === 'collapsed' ? 'expanded' : 'collapsed';

    try {
        localStorage.setItem('sidebar', next);
    } catch (error) {
        // Storage can be unavailable; the in-page state still changes.
    }

    applySidebar(next);
}

function togglePassword(button) {
    const input = button.closest('[data-password-field]')?.querySelector('input');

    if (!input) {
        return;
    }

    const reveal = input.type === 'password';

    input.type = reveal ? 'text' : 'password';
    button.setAttribute('aria-pressed', reveal ? 'true' : 'false');
    button.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
}

function copyStatus(message) {
    const status = document.getElementById('copy-status');

    if (status) {
        status.textContent = message;
    }
}

async function copyText(text) {
    if (window.isSecureContext && navigator.clipboard?.writeText) {
        try {
            await navigator.clipboard.writeText(text);

            return true;
        } catch (error) {
            // Fall through to the selection-based fallback.
        }
    }

    const helper = document.createElement('textarea');

    helper.value = text;
    helper.setAttribute('readonly', '');
    helper.style.position = 'fixed';
    helper.style.top = '0';
    helper.style.opacity = '0';
    document.body.appendChild(helper);
    helper.select();

    let copied = false;

    try {
        copied = document.execCommand('copy');
    } catch (error) {
        copied = false;
    }

    helper.remove();

    return copied;
}

const copyFeedbackTimers = new WeakMap();

async function copyFrom(button) {
    const target = document.getElementById(button.dataset.copyTarget);

    if (!target) {
        return;
    }

    const copied = await copyText(target.textContent.trim());

    copyStatus(copied ? 'Copied to clipboard.' : 'Copy failed. Select the text and copy it manually.');

    if (!copied) {
        return;
    }

    const label = button.querySelector('[data-copy-label]') ?? button;
    const original = label.dataset.copyOriginal ?? label.textContent;

    label.dataset.copyOriginal = original;
    window.clearTimeout(copyFeedbackTimers.get(label));
    label.textContent = 'Copied';
    label.classList.add('is-copied');
    copyFeedbackTimers.set(label, window.setTimeout(() => {
        label.textContent = original;
        label.classList.remove('is-copied');
        copyFeedbackTimers.delete(label);
    }, COPY_FEEDBACK_MS));

    document.dispatchEvent(new CustomEvent('noc:copied', { detail: { targetId: target.id } }));
}

function initWaitingIndicators(root = document) {
    root.querySelectorAll('[data-waiting-indicator]').forEach((indicator) => {
        if (indicator.dataset.waitingReady === 'true') {
            return;
        }

        indicator.dataset.waitingReady = 'true';
        const reduceQuery = typeof window.matchMedia === 'function'
            ? window.matchMedia('(prefers-reduced-motion: reduce)')
            : null;
        let offscreen = false;
        let observer = null;

        const update = () => {
            if (!indicator.isConnected) {
                document.removeEventListener('visibilitychange', update);
                reduceQuery?.removeEventListener?.('change', update);
                observer?.disconnect();

                return;
            }

            const breathing = !offscreen
                && !document.hidden
                && !(reduceQuery?.matches ?? false);

            indicator.classList.toggle('is-breathing', breathing);
        };

        if (typeof IntersectionObserver === 'function') {
            observer = new IntersectionObserver((entries) => {
                offscreen = !entries[0]?.isIntersecting;
                update();
            });
            observer.observe(indicator);
        }

        document.addEventListener('visibilitychange', update);
        reduceQuery?.addEventListener?.('change', update);
        update();
    });
}

document.addEventListener('click', (event) => {
    const target = event.target;

    if (!(target instanceof Element)) {
        return;
    }

    if (target.closest('[data-theme-toggle]')) {
        toggleTheme();
        return;
    }

    if (target.closest('[data-sidebar-toggle]')) {
        toggleSidebar();
        return;
    }

    if (target.closest('[data-sidebar-open]')) {
        openSidebar();
        return;
    }

    if (target.closest('[data-sidebar-close]') || target.closest('[data-sidebar-backdrop]')) {
        closeSidebar();
        return;
    }

    if (target.closest('[data-account-trigger]')) {
        if (accountMenuOpen) {
            closeAccountMenu({ restoreFocus: true });
        } else {
            setAccountMenuOpen(true);
        }

        return;
    }

    if (accountMenuOpen && !target.closest('[data-account-menu]')) {
        closeAccountMenu();
    }

    const passwordButton = target.closest('[data-password-toggle]');

    if (passwordButton) {
        togglePassword(passwordButton);
        return;
    }

    const copyButton = target.closest('[data-copy-target]');

    if (copyButton) {
        copyFrom(copyButton);
    }
});

document.addEventListener('keydown', (event) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        const search = document.getElementById('global-search');

        if (search && search.getClientRects().length > 0) {
            event.preventDefault();
            search.focus();
            search.select();
        }

        return;
    }

    if (event.key === 'Escape') {
        if (accountMenuOpen) {
            closeAccountMenu({ restoreFocus: true });
        } else {
            closeSidebar();
        }

        return;
    }

    const trigger = event.target instanceof Element
        ? event.target.closest('[data-account-trigger]')
        : null;

    if (trigger && (event.key === 'ArrowDown' || event.key === 'ArrowUp')) {
        event.preventDefault();
        setAccountMenuOpen(true);
        moveMenuFocus(0, event.key === 'ArrowDown' ? 'first' : 'last');

        return;
    }

    if (event.target instanceof Element && event.target.closest('#account-menu')) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            moveMenuFocus(1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            moveMenuFocus(-1);
        } else if (event.key === 'Home') {
            event.preventDefault();
            moveMenuFocus(0, 'first');
        } else if (event.key === 'End') {
            event.preventDefault();
            moveMenuFocus(0, 'last');
        } else if (event.key === 'Tab') {
            closeAccountMenu();
        }

        return;
    }

    if (event.key === 'Tab') {
        const sidebar = sidebarElement();

        if (sidebar?.classList.contains('is-open') && mobileQuery.matches) {
            const focusables = focusableElements(sidebar);

            if (focusables.length === 0) {
                event.preventDefault();

                return;
            }

            const index = nextFocusIndex(
                focusables.indexOf(document.activeElement),
                event.shiftKey ? -1 : 1,
                focusables.length,
            );

            event.preventDefault();
            focusables[index]?.focus();
        }
    }
});

mobileQuery.addEventListener('change', (event) => {
    const sidebar = sidebarElement();

    if (!event.matches) {
        closeSidebar({ restoreFocus: false });
    }

    if (sidebar && !sidebar.classList.contains('is-open')) {
        sidebar.removeAttribute('role');
        sidebar.removeAttribute('aria-modal');
    }
});

applyTheme(root.classList.contains('dark') ? 'dark' : 'light');
applySidebar(root.getAttribute('data-sidebar') === 'collapsed' ? 'collapsed' : 'expanded');
applyPlatformHints();

if (!mobileQuery.matches) {
    sidebarElement()?.removeAttribute('role');
    sidebarElement()?.removeAttribute('aria-modal');
}

document.addEventListener('DOMContentLoaded', () => {
    initTabs();
    initLiveValues();
    initWaitingIndicators();
    initSeriesCharts();
    initInstallChecklists();
    initRailTooltips();
    initAlertSound();
});
document.addEventListener('livewire:navigated', () => {
    initTabs();
    initLiveValues();
    initWaitingIndicators();
    initSeriesCharts();
    initInstallChecklists();
    initAlertSound();
});
