const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
const defaultColors = ["#066fd1", "#2fb344", "#f59f00", "#d63939", "#ae3ec9", "#0ca678"];
let activeOverlay = null;

function clearConfetti(overlay) {
    overlay.getAnimations({ subtree: true }).forEach(animation => animation.cancel());
    overlay.remove();
    if (activeOverlay === overlay) activeOverlay = null;
}

reducedMotion.addEventListener("change", () => {
    if (reducedMotion.matches && activeOverlay) clearConfetti(activeOverlay);
});

export function showConfetti(trigger) {
    if (reducedMotion.matches || typeof HTMLElement.prototype.animate !== "function") return;
    if (activeOverlay) clearConfetti(activeOverlay);

    const count = Math.min(240, Math.max(1, Number(trigger.dataset.atomConfettiCount) || 80));
    const duration = Math.min(6000, Math.max(300, Number(trigger.dataset.atomConfettiDuration) || 1800));
    const colors = (trigger.dataset.atomConfettiColors ?? "").split(",")
        .map(color => color.trim()).filter(color => CSS.supports("color", color));
    const palette = colors.length > 0 ? colors : defaultColors;

    const overlay = document.createElement("div");
    overlay.setAttribute("aria-hidden", "true");
    overlay.setAttribute("data-atom-confetti-overlay", "");
    Object.assign(overlay.style, {
        position: "fixed",
        inset: "0",
        overflow: "hidden",
        pointerEvents: "none",
        zIndex: "1080",
    });
    document.body.append(overlay);
    activeOverlay = overlay;

    const animations = [];
    for (let index = 0; index < count; index++) {
        const piece = document.createElement("span");
        Object.assign(piece.style, {
            position: "absolute",
            top: "-12px",
            left: `${Math.random() * 100}%`,
            width: `${4 + Math.random() * 6}px`,
            height: `${6 + Math.random() * 6}px`,
            backgroundColor: palette[index % palette.length],
        });
        overlay.append(piece);
        const drift = (Math.random() - 0.5) * 30;
        const rotation = (Math.random() - 0.5) * 1440;
        animations.push(piece.animate([
            { transform: "translate(0, 0) rotate(0deg)" },
            { transform: `translate(${drift}vw, calc(100vh + 24px)) rotate(${rotation}deg)` },
        ], {
            duration: duration * (0.65 + Math.random() * 0.25),
            delay: duration * Math.random() * 0.1,
            fill: "forwards",
        }).finished);
    }

    void Promise.allSettled(animations).then(() => {
        if (activeOverlay === overlay) clearConfetti(overlay);
    });
}
