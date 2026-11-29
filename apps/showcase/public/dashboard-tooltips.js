import { positionPointerTooltip } from "/atom/components/resources/atom-tooltip.js";

const trafficCounts = new Intl.NumberFormat();
const renderedTrafficPoints = new WeakMap();

document.addEventListener("pointermove", event => {
    const bar = event.target.closest?.("rect[data-chart-index]");
    const chart = bar?.closest("[data-chart-tooltip]");
    const tooltip = chart?.nextElementSibling;
    if (!tooltip?.matches(".dashboard-traffic-tooltip")) {
        return;
    }

    const index = Number(bar.dataset.chartIndex);
    const data = chart.dataset.chartTooltip;
    const previous = renderedTrafficPoints.get(tooltip);
    if (previous?.index !== index || previous.data !== data || tooltip.hidden) {
        const { labels, series } = JSON.parse(data);
        tooltip.querySelector("[data-traffic-date]").textContent = labels[index] ?? "Point " + (index + 1);
        const items = series.map(source => {
            const item = document.createElement("div");
            item.className = "d-flex align-items-center justify-content-between gap-2";
            const label = document.createElement("span");
            label.className = "legend legend-" + source.color;
            const dot = document.createElement("span");
            dot.className = "legend-dot";
            label.append(dot, source.label);
            const count = document.createElement("span");
            count.className = "fw-semibold";
            count.textContent = trafficCounts.format(source.values[index] ?? 0);
            item.append(label, count);
            return item;
        });
        tooltip.querySelector("[data-traffic-series]").replaceChildren(...items);
        renderedTrafficPoints.set(tooltip, { index, data });
    }

    positionPointerTooltip(tooltip, event.clientX, event.clientY);
});

document.addEventListener("pointerout", event => {
    const bar = event.target.closest?.("rect[data-chart-index]");
    const tooltip = bar?.closest("[data-chart-tooltip]")?.nextElementSibling;
    if (tooltip?.matches(".dashboard-traffic-tooltip")) {
        tooltip.hidden = true;
    }
});

window.addEventListener("scroll", () => {
    if (!document.querySelector("rect[data-chart-index]:hover")) {
        document.querySelectorAll(".dashboard-traffic-tooltip:not([hidden])").forEach(tooltip => { tooltip.hidden = true; });
    }
}, true);
