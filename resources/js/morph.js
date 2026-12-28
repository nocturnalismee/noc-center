export function createMorphedHandler({
    fitSeriesCharts,
    updateSeriesCharts,
    initTabs,
    initLiveValues,
    initWaitingIndicators,
    requestAnimationFrame = (callback) => window.requestAnimationFrame(callback),
}) {
    return (el) => {
        requestAnimationFrame(() => {
            updateSeriesCharts(el);
            fitSeriesCharts(el);
            initTabs(el);
            initLiveValues(el);
            initWaitingIndicators(el);
        });
    };
}
