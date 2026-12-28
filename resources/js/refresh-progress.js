export function createRefreshProgress(bar) {
    let pending = 0;

    const render = () => {
        if (!bar) {
            return;
        }

        const active = pending > 0;

        bar.hidden = !active;
        bar.classList?.toggle('is-active', active);
        bar.setAttribute?.('aria-hidden', active ? 'false' : 'true');
    };

    return {
        start() {
            pending += 1;
            render();
        },
        finish() {
            pending = Math.max(0, pending - 1);
            render();
        },
    };
}

export function registerLivewireProgress(livewire, bar) {
    const progress = createRefreshProgress(bar);

    livewire?.hook?.('commit', ({ respond, succeed, fail }) => {
        progress.start();

        let finished = false;
        const finish = () => {
            if (finished) {
                return;
            }

            finished = true;
            progress.finish();
        };

        respond?.(finish);
        succeed?.(finish);
        fail?.(finish);
    });

    return progress;
}
