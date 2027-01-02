export function clampDragOffset(dx, width) {
    const max = Math.max(0, Number(width) || 0);

    const clamped = Math.min(0, Math.max(-max, Number(dx) || 0));

    return clamped === 0 ? 0 : clamped;
}

export function shouldCloseSidebar(offset, velocity, width = 240) {
    const max = Math.max(1, Number(width) || 240);
    const dx = Number(offset) || 0;
    const v = Number(velocity) || 0;

    if (dx >= 0) {
        return false;
    }

    return dx < -(max * 0.25) || (dx < -24 && v < -0.4);
}

/**
 * Add interruptible pointer drag-to-close to the mobile navigation drawer.
 * Horizontal movement is tracked 1:1 after a small directional threshold;
 * vertical movement stays a normal sidebar scroll.
 */
export function initSidebarDrag({
    sidebar,
    backdrop = null,
    isOpen = () => false,
    isMobile = () => false,
    onClose = () => {},
    prefersReducedMotion = () => false,
} = {}) {
    if (!sidebar || typeof sidebar.addEventListener !== 'function') {
        return () => {};
    }

    const THRESHOLD = 10;
    let pointerId = null;
    let startX = 0;
    let startY = 0;
    let lastX = 0;
    let lastTime = 0;
    let velocity = 0;
    let currentOffset = 0;
    let dragging = false;
    let suppressClick = false;

    const width = () => sidebar.getBoundingClientRect().width || 240;

    const resetVisuals = () => {
        sidebar.classList.remove('is-dragging');
        if (sidebar.style) {
            sidebar.style.transition = '';
        }
        if (typeof sidebar.getBoundingClientRect === 'function') {
            sidebar.getBoundingClientRect();
        }
        if (sidebar.style) {
            sidebar.style.transform = '';
        }
        if (backdrop?.style) {
            backdrop.style.opacity = '';
        }
    };

    const finish = (cancelled, event) => {
        if (pointerId === null) {
            return;
        }

        const id = pointerId;

        pointerId = null;

        try {
            if (sidebar.hasPointerCapture?.(id)) {
                sidebar.releasePointerCapture(id);
            }
        } catch {
            // Capture can already be lost after pointercancel.
        }

        if (!dragging) {
            return;
        }

        dragging = false;
        suppressClick = true;
        const finalOffset = event && Number.isFinite(event.clientX)
            ? clampDragOffset(event.clientX - startX, width())
            : currentOffset;
        const shouldClose = !cancelled && shouldCloseSidebar(finalOffset, velocity, width());

        resetVisuals();

        if (shouldClose) {
            onClose();
        }

        window.setTimeout(() => {
            suppressClick = false;
        }, 0);
    };

    const onPointerDown = (event) => {
        if (!isOpen() || !isMobile() || pointerId !== null) {
            return;
        }

        if (event.pointerType === 'mouse' && event.button !== 0) {
            return;
        }

        pointerId = event.pointerId;
        startX = event.clientX;
        startY = event.clientY;
        lastX = event.clientX;
        lastTime = event.timeStamp || performance.now();
        velocity = 0;
        currentOffset = 0;
        dragging = false;

        try {
            sidebar.setPointerCapture?.(pointerId);
        } catch {
            // Pointer capture is best-effort.
        }
    };

    const onPointerMove = (event) => {
        if (pointerId === null || event.pointerId !== pointerId) {
            return;
        }

        const dx = event.clientX - startX;
        const dy = event.clientY - startY;

        if (!dragging) {
            if (Math.abs(dy) > Math.abs(dx) && Math.abs(dy) > THRESHOLD) {
                // Vertical intent: let the sidebar scroll and drop this gesture.
                pointerId = null;
                return;
            }

            if (Math.abs(dx) < THRESHOLD || dx > 0) {
                return;
            }

            dragging = true;
            sidebar.classList.add('is-dragging');
            if (sidebar.style) {
                sidebar.style.transition = 'none';
            }
            if (backdrop?.style) {
                backdrop.style.transition = 'none';
            }
        }

        const widthNow = width();

        currentOffset = clampDragOffset(dx, widthNow);

        if (sidebar.style) {
            sidebar.style.transform = `translateX(${currentOffset}px)`;
        }

        if (backdrop?.style) {
            const progress = widthNow === 0 ? 1 : Math.min(1, Math.abs(currentOffset) / widthNow);
            backdrop.style.opacity = String(Math.max(0, 1 - progress));
        }

        const now = event.timeStamp || performance.now();
        const elapsed = now - lastTime;

        if (elapsed > 0) {
            velocity = (event.clientX - lastX) / elapsed;
        }

        lastX = event.clientX;
        lastTime = now;
    };

    const onPointerUp = (event) => {
        if (pointerId === null || event.pointerId !== pointerId) {
            return;
        }

        finish(false, event);
    };

    const onPointerCancel = (event) => {
        if (pointerId === null || event.pointerId !== pointerId) {
            return;
        }

        finish(true, event);
    };

    const onClickCapture = (event) => {
        if (!suppressClick) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();
        suppressClick = false;
    };

    sidebar.addEventListener('pointerdown', onPointerDown);
    sidebar.addEventListener('pointermove', onPointerMove);
    sidebar.addEventListener('pointerup', onPointerUp);
    sidebar.addEventListener('pointercancel', onPointerCancel);
    sidebar.addEventListener('click', onClickCapture, true);

    const cleanup = () => {
        sidebar.removeEventListener('pointerdown', onPointerDown);
        sidebar.removeEventListener('pointermove', onPointerMove);
        sidebar.removeEventListener('pointerup', onPointerUp);
        sidebar.removeEventListener('pointercancel', onPointerCancel);
        sidebar.removeEventListener('click', onClickCapture, true);
        resetVisuals();
    };

    return cleanup;
}
