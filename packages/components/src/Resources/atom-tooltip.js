export function positionPointerTooltip(tooltip, x, y) {
    tooltip.hidden = false;
    const gap = 12;
    const right = window.innerWidth - tooltip.offsetWidth - gap;
    const bottom = window.innerHeight - tooltip.offsetHeight - gap;
    tooltip.style.left = Math.max(gap, Math.min(x + gap, right)) + "px";
    tooltip.style.top = (y + gap <= bottom ? y + gap : Math.max(gap, y - tooltip.offsetHeight - gap)) + "px";
}
