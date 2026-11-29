const backdropSelector = ".atom-dialog-backdrop:not([data-atom-leaving]), .atom-drawer-backdrop:not([data-atom-leaving])";
const focusableSelector = "a[href], button, input, select, textarea, summary, [tabindex], [contenteditable=true]";
let activePanel = null;
let opener = null;
let lastTrigger = null;

function focusable(panel) {
    return [...panel.querySelectorAll(focusableSelector)].filter(element =>
        element.tabIndex >= 0 && !element.matches(":disabled, [aria-disabled=true]")
        && element.getClientRects().length > 0 && getComputedStyle(element).visibility === "visible"
    );
}

function focusPanel(panel) {
    const candidates = focusable(panel);
    const target = candidates.find(element => element.hasAttribute("autofocus")) ?? candidates[0] ?? panel;
    target.focus({ preventScroll: true });
}

function updateActivePanel() {
    const panels = [...document.querySelectorAll(backdropSelector)]
        .map(backdrop => backdrop.querySelector(":scope > [role=dialog][aria-modal=true]"))
        .filter(Boolean);
    const next = panels.at(-1) ?? null;
    if (next === activePanel) {
        if (next && !next.contains(document.activeElement)) focusPanel(next);
        return;
    }

    if (next && !activePanel) {
        opener = lastTrigger?.isConnected ? lastTrigger : document.activeElement;
        lastTrigger = null;
    }
    activePanel = next;
    if (next) {
        if (!next.contains(document.activeElement)) focusPanel(next);
    } else {
        if (opener?.isConnected) opener.focus({ preventScroll: true });
        opener = null;
    }
}

new MutationObserver(updateActivePanel).observe(document.body, {
    childList: true,
    subtree: true,
    attributes: true,
    attributeFilter: ["data-atom-leaving"],
});
updateActivePanel();

document.addEventListener("click", event => {
    if (activePanel) return;
    const trigger = event.target.closest?.("button, a[href], input[type=submit], [role=button]");
    const popover = trigger?.closest("[popover][id]");
    lastTrigger = popover
        ? document.querySelector(`[popovertarget="${CSS.escape(popover.id)}"]`) ?? trigger
        : trigger ?? null;
}, true);

document.addEventListener("focusin", event => {
    if (activePanel?.isConnected && !activePanel.contains(event.target)) focusPanel(activePanel);
});

document.addEventListener("keydown", event => {
    if (!activePanel || event.defaultPrevented || event.isComposing) return;
    if (event.key === "Escape" && !activePanel.querySelector(":popover-open")) {
        const close = activePanel.querySelector("[data-atom-overlay-close]");
        if (close && !close.disabled) {
            event.preventDefault();
            close.click();
        }
    }
    if (event.key !== "Tab") return;
    const candidates = focusable(activePanel);
    const first = candidates[0];
    const last = candidates.at(-1);
    const boundary = event.shiftKey ? first : last;
    if (!boundary || document.activeElement === boundary || !candidates.includes(document.activeElement)) {
        event.preventDefault();
        (event.shiftKey ? last ?? activePanel : first ?? activePanel).focus({ preventScroll: true });
    }
});
