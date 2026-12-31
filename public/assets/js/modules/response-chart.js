// Draws the response times of a monitor with uPlot. Outages are shaded.

const version = new URL(import.meta.url).search;
const vendor = (file) => new URL(`../../vendor/uplot/${file}${version}`, import.meta.url).href;

export async function init(element) {
    const styles = document.createElement('link');
    styles.rel = 'stylesheet';
    styles.href = vendor('uPlot.min.css');
    const isStyled = new Promise((resolve) => {
        styles.onload = resolve;
        styles.onerror = resolve;
    });
    document.head.append(styles);
    const [{ default: uPlot }] = await Promise.all([import(vendor('uPlot.esm.js')), isStyled]);

    const data = JSON.parse(element.dataset.chart);
    const color = (name) => getComputedStyle(element.querySelector(`.chart__${name}`)).color;
    // Plain "en" would mean American dates and a.m./p.m., unlike the rest of the page.
    const locale = data.locale === 'en' ? 'en-GB' : data.locale;
    const format = (options) => new Intl.DateTimeFormat(locale, { timeZone: data.timezone, ...options });
    const time = format({ hour: '2-digit', minute: '2-digit' });
    const day = format({ day: 'numeric', month: 'numeric' });
    const full = format({ dateStyle: 'medium', timeStyle: 'short' });
    const label = data.days === 1 ? time : day;
    const axis = {
        stroke: () => color('text'),
        font: `12px ${getComputedStyle(element).fontFamily}`,
        grid: { stroke: () => color('grid'), width: 1 },
        ticks: { show: false },
    };

    const shadeOutages = (plot) => {
        const { ctx, bbox } = plot;
        ctx.save();
        ctx.fillStyle = color('outage');
        ctx.globalAlpha = 0.3;
        for (const [start, end] of data.outages) {
            const left = Math.max(plot.valToPos(start, 'x', true), bbox.left);
            const right = Math.min(plot.valToPos(end, 'x', true), bbox.left + bbox.width);
            // Short outages would otherwise be too narrow to see.
            ctx.fillRect(left, bbox.top, Math.max(right - left, 2 * devicePixelRatio), bbox.height);
        }
        ctx.restore();
    };

    const size = () => ({ width: element.clientWidth, height: element.clientHeight - 32 });
    const plot = new uPlot({
        ...size(),
        tzDate: (seconds) => uPlot.tzDate(new Date(seconds * 1000), data.timezone),
        cursor: { y: false, drag: { x: false, y: false } },
        scales: {
            x: { range: () => [data.times[0], data.times.at(-1)] },
            y: { range: (_, min, max) => [0, Math.max(10, (max ?? 0) * 1.15)] },
        },
        axes: [
            { ...axis, space: 70, values: (_, ticks) => ticks.map((tick) => label.format(tick * 1000)) },
            { ...axis, size: 68, values: (_, ticks) => ticks.map((tick) => `${tick} ms`) },
        ],
        series: [
            { label: data.texts.time, value: (_, value) => (value === null ? '–' : full.format(value * 1000)) },
            {
                label: data.texts.value,
                stroke: () => color('line'),
                width: 2,
                points: { show: data.values.filter((value) => value !== null).length < 3 },
                // Longer pauses between checks are no gaps.
                spanGaps: false,
                value: (_, value) => (value === null ? '–' : `${value} ms`),
            },
        ],
        hooks: { drawClear: [shadeOutages] },
    }, [data.times, data.values], element);

    new ResizeObserver(() => plot.setSize(size())).observe(element);
    matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => plot.redraw());
}
