import { Component, html } from "./atom-component.js";
import { positionPointerTooltip } from "./atom-tooltip.js";
import { showConfetti } from "./atom-confetti.js";
import "./atom-nav-overflow.js";
import "./atom-scroll-spy.js";
import "./atom-number-input.js";
import "./atom-password-strength.js";
import "./atom-overlays.js";
import "./atom-textarea-counter.js";
import "./atom-input-mask.js";

let sequence = 0;

export class LookupSearch extends Component {
    static observedAttributes = ["name", "value", "disabled", "placeholder", "label", "input-id", "input-class", "aria-label", "aria-labelledby", "aria-describedby", "aria-invalid", "data-options"];
    state = { query: "", results: [], open: false, active: -1, loading: false, error: "" };
    #options;
    #attributeOptions = [];
    #currentValue;
    #search;
    #timer;
    #revision = 0;
    #id = `atom-lookup-${++sequence}`;
    #provider;

    /** Optional async (query, { signal }) => [{ value, label }]. */
    get search() { return this.#provider; }
    set search(provider) {
        this.#provider = provider;
        this.cancelSearch();
        if (this.isConnected && this.state.open) this.load();
    }
    get options() { return this.#options ?? this.#attributeOptions; }
    set options(options) {
        this.#options = options;
        if (this.#currentValue === undefined) {
            this.restoreSelection();
            this.requestUpdate();
        }
        if (this.isConnected && this.state.open) this.load();
    }
    get value() { return this.#currentValue ?? this.getAttribute("value") ?? ""; }
    set value(value) {
        this.#currentValue = String(value ?? "");
        const input = this.querySelector('input[type="hidden"]');
        if (input) input.value = this.value;
        const label = this.value === this.getAttribute("value") ? this.getAttribute("label") : null;
        this.setState({ query: label || this.options.find(item => String(item.value) === this.value)?.label || "" });
    }
    get disabled() { return this.hasAttribute("disabled"); }
    set disabled(value) { this.toggleAttribute("disabled", Boolean(value)); }

    attributeChangedCallback(name, previous, value) {
        if (previous !== value && name === "data-options") {
            try {
                const options = JSON.parse(value ?? "[]");
                this.#attributeOptions = Array.isArray(options)
                    ? options.filter(item => item && ["string", "number"].includes(typeof item.value) && typeof item.label === "string")
                    : [];
            } catch {
                this.#attributeOptions = [];
            }
            if (this.#currentValue === undefined) this.restoreSelection();
        }
        if (previous !== value && (name === "value" || name === "label")) this.restoreSelection();
        if (name === "disabled" && value !== null) this.close();
        super.attributeChangedCallback();
    }

    restoreSelection() {
        this.#currentValue = undefined;
        this.state.query = this.getAttribute("label") ||
            this.options.find(item => String(item.value) === this.value)?.label || "";
    }

    connect() {
        if (this.#currentValue === undefined) this.restoreSelection();
        this.on("input", "[data-search]", (event, input) => {
            this.cancelSearch();
            this.value = "";
            this.setState({ query: input.value, open: true, active: -1, results: [], loading: true, error: "" });
            this.#timer = setTimeout(() => this.load(), 200);
        });
        this.on("focusin", "[data-search]", () => {
            if (!this.disabled) this.load();
        });
        this.on("keydown", "[data-search]", event => {
            if (this.disabled) return;
            if (event.key === "Escape" || event.key === "Tab") {
                this.close();
                return;
            }
            if (event.key === "Enter" && this.state.open && this.state.active >= 0) {
                event.preventDefault();
                this.select(this.state.active);
            }
            if (event.key === "ArrowDown" || event.key === "ArrowUp") {
                event.preventDefault();
                if (!this.state.open) { this.load(); return; }
                const count = this.state.results.length;
                const direction = event.key === "ArrowDown" ? 1 : -1;
                this.setState({ active: count ? (this.state.active + direction + count) % count : -1 });
            }
        });
        this.on("pointerdown", "[data-option]", event => event.preventDefault());
        this.on("click", "[data-option]", (event, option) => this.select(Number(option.dataset.option)));
        this.listen(this.ownerDocument, "pointerdown", event => {
            if (!this.contains(event.target)) this.close();
        });
        this.listen(this, "focusout", event => {
            if (!this.contains(event.relatedTarget)) this.close();
        });
        const form = this.closest("form");
        if (form) this.listen(form, "reset", event => queueMicrotask(() => {
            if (event.defaultPrevented || !this.isConnected) return;
            this.restoreSelection();
            this.close();
        }));
    }

    disconnect() { this.cancelSearch(); }

    cancelSearch() {
        clearTimeout(this.#timer);
        this.#search?.abort();
        this.#revision++;
    }

    close() {
        this.cancelSearch();
        this.setState({ open: false, loading: false, active: -1 });
    }

    async load() {
        if (this.disabled || !this.isConnected) return;
        this.cancelSearch();
        const revision = this.#revision;
        const controller = this.#search = new AbortController();
        this.setState({ open: true, loading: true, error: "", results: [], active: -1 });
        try {
            const results = this.search
                ? await this.search(this.state.query, { signal: controller.signal })
                : this.options.filter(item => String(item.label).toLocaleLowerCase().includes(this.state.query.toLocaleLowerCase()));
            if (revision !== this.#revision || controller.signal.aborted || !this.isConnected) return;
            this.setState({ results, loading: false, active: results.length ? 0 : -1 });
        } catch (error) {
            if (revision !== this.#revision || controller.signal.aborted || !this.isConnected) return;
            this.setState({ results: [], loading: false, error: "Unable to load results." });
        }
    }

    select(index) {
        if (this.disabled) return;
        const item = this.state.results[index];
        if (!item) return;
        this.value = item.value;
        this.setState({ query: String(item.label) });
        this.close();
        this.emit("select", { value: this.value, label: item.label, item });
        this.emit("change", { value: this.value });
    }

    rendered() {
        if (this.state.open) this.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: "nearest" });
    }

    render() {
        const state = this.state;
        return html`
            <input type="hidden" name=${this.getAttribute("name")} value=${this.value} disabled=${this.disabled}>
            <input id=${this.getAttribute("input-id") || `${this.#id}-input`} class=${this.getAttribute("input-class") || "form-control"} data-search type="text" role="combobox" autocomplete="off"
                aria-label=${this.getAttribute("aria-label") || (this.hasAttribute("input-id") ? null : "Search options")}
                aria-labelledby=${this.getAttribute("aria-labelledby")} aria-describedby=${this.getAttribute("aria-describedby")}
                aria-invalid=${this.getAttribute("aria-invalid")} aria-autocomplete="list"
                aria-controls=${`${this.#id}-list`} aria-expanded=${String(state.open)}
                aria-activedescendant=${state.open && state.active >= 0 ? `${this.#id}-${state.active}` : null}
                placeholder=${this.getAttribute("placeholder") || "Search…"} value=${state.query} disabled=${this.disabled}>
            <div class=${state.open ? "atom-control-panel dropdown-menu show w-100" : "atom-control-panel"} hidden=${!state.open}>
                <div class="px-2" role="status">${state.loading ? "Searching…" : state.error || (!state.results.length ? "No results." : "")}</div>
                <div id=${`${this.#id}-list`} role="listbox" aria-label="Search results" aria-busy=${String(state.loading)}>
                    ${state.results.map((item, index) => html`
                        <div role="option" id=${`${this.#id}-${index}`} data-option=${index} class=${index === state.active ? "dropdown-item active" : "dropdown-item"}
                            aria-selected=${String(index === state.active)}>${item.label}</div>
                    `)}
                </div>
            </div>`;
    }
}

function dateValue(date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

function parseDate(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value || "")) return null;
    const date = new Date(`${value}T12:00:00`);
    return !Number.isNaN(date.getTime()) && dateValue(date) === value ? date : null;
}

export class DatePicker extends Component {
    static observedAttributes = ["value", "name", "disabled", "min", "max"];
    state = { open: false, month: new Date(new Date().getFullYear(), new Date().getMonth(), 1, 12) };
    #focus;

    get value() { return this.getAttribute("value") || ""; }
    set value(value) {
        if (value && !parseDate(String(value))) throw new TypeError("Expected a date in YYYY-MM-DD format.");
        this.setAttribute("value", value || "");
    }
    get disabled() { return this.hasAttribute("disabled"); }
    set disabled(value) { this.toggleAttribute("disabled", Boolean(value)); }

    attributeChangedCallback(name, previous, value) {
        if (name === "disabled" && value !== null) this.state.open = false;
        super.attributeChangedCallback();
    }

    connect() {
        this.defaultValue = this.value;
        this.on("click", "[data-toggle]", () => {
            if (this.disabled) return;
            if (this.state.open) this.close();
            else this.open();
        });
        this.on("click", "[data-month]", (event, button) => {
            if (this.disabled) return;
            const month = new Date(this.state.month);
            month.setMonth(month.getMonth() + Number(button.dataset.month));
            this.setState({ month });
        });
        this.on("click", "[data-date]", (event, button) => {
            const value = button.dataset.date;
            if (this.disabled || !this.allowed(value)) return;
            this.value = value;
            this.close(true);
            this.emit("change", { value });
        });
        this.on("keydown", "button", (event, button) => {
            if (event.key === "Escape") { event.preventDefault(); this.close(true); return; }
            if (!button.dataset.date) return;
            const moves = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
            if (!(event.key in moves)) return;
            event.preventDefault();
            const date = parseDate(button.dataset.date);
            date.setDate(date.getDate() + moves[event.key]);
            const value = dateValue(date);
            if (!this.allowed(value)) return;
            this.#focus = value;
            this.setState({ month: new Date(date.getFullYear(), date.getMonth(), 1, 12) });
        });
        this.listen(this.ownerDocument, "pointerdown", event => {
            if (!this.contains(event.target)) this.close();
        });
        this.listen(this, "focusout", event => {
            if (!this.contains(event.relatedTarget)) this.close();
        });
        const form = this.closest("form");
        if (form) this.listen(form, "reset", event => queueMicrotask(() => {
            if (event.defaultPrevented || !this.isConnected) return;
            this.value = this.defaultValue;
            this.close();
        }));
    }

    allowed(value) {
        const min = this.getAttribute("min");
        const max = this.getAttribute("max");
        return (!parseDate(min) || value >= min) && (!parseDate(max) || value <= max);
    }

    open() {
        let date = parseDate(this.value) || new Date();
        if (parseDate(this.getAttribute("min")) && dateValue(date) < this.getAttribute("min")) date = parseDate(this.getAttribute("min"));
        if (parseDate(this.getAttribute("max")) && dateValue(date) > this.getAttribute("max")) date = parseDate(this.getAttribute("max"));
        this.#focus = dateValue(date);
        this.setState({ open: true, month: new Date(date.getFullYear(), date.getMonth(), 1, 12) });
    }

    close(focus = false) {
        this.#focus = null;
        this.setState({ open: false });
        if (focus) this.querySelector("[data-toggle]")?.focus();
    }

    rendered() {
        if (!this.#focus) return;
        const button = this.querySelector(`[data-date="${this.#focus}"]`);
        this.#focus = null;
        button?.focus();
    }

    renderCalendar() {
        const month = this.state.month;
        const count = new Date(month.getFullYear(), month.getMonth() + 1, 0).getDate();
        const title = month.toLocaleDateString(undefined, { month: "long", year: "numeric" });
        return html`<div class="atom-control-panel" role="group" aria-label="Choose a date">
            <div class="atom-calendar-heading">
                <button type="button" data-month="-1" aria-label="Previous month">‹</button>
                <span aria-live="polite">${title}</span>
                <button type="button" data-month="1" aria-label="Next month">›</button>
            </div>
            <div class="atom-calendar-days">
                ${["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"].map(day => html`<span aria-hidden="true">${day}</span>`)}
                ${Array.from({ length: month.getDay() }, () => html`<span></span>`)}
                ${Array.from({ length: count }, (_, index) => {
                    const date = new Date(month.getFullYear(), month.getMonth(), index + 1, 12);
                    const value = dateValue(date);
                    return html`<button type="button" data-date=${value} disabled=${!this.allowed(value)}
                        aria-label=${date.toLocaleDateString(undefined, { dateStyle: "full" })}
                        aria-pressed=${String(value === this.value)}
                        aria-current=${value === dateValue(new Date()) ? "date" : null}>${index + 1}</button>`;
                })}
            </div>
        </div>`;
    }

    render() {
        return html`
            <input type="hidden" name=${this.getAttribute("name")} value=${this.value} disabled=${this.disabled}>
            <button type="button" data-toggle aria-label=${this.getAttribute("aria-label") || "Choose a date"}
                aria-expanded=${String(this.state.open)} disabled=${this.disabled}>${this.value || "Choose a date"}</button>
            ${this.state.open ? this.renderCalendar() : null}`;
    }
}

customElements.define("atom-lookup", LookupSearch);
customElements.define("atom-datepicker", DatePicker);

function togglePassword(button) {
    const fieldId = button.getAttribute("aria-controls") || "";
    const field = fieldId === "" ? null : document.getElementById(fieldId);

    if (field === null || !field.hasAttribute("data-atom-password-input")) {
        return;
    }

    const reveal = field.type === "password";
    const label = button.getAttribute(reveal ? "data-hide-label" : "data-show-label") || "";

    field.type = reveal ? "text" : "password";
    button.setAttribute("aria-pressed", reveal ? "true" : "false");

    if (label !== "") {
        button.textContent = label;
        button.setAttribute("aria-label", label);
    }
}

function collapseTargets(trigger) {
    const ids = trigger.getAttribute("aria-controls")?.match(/\S+/g) ?? [];
    return ids.map(id => document.getElementById(id)).filter(panel => panel?.hasAttribute("data-atom-collapse"));
}

function syncCollapseTriggers() {
    document.querySelectorAll("[data-atom-collapse-trigger]").forEach(trigger => {
        const panels = collapseTargets(trigger);
        trigger.setAttribute("aria-expanded", String(panels.length > 0 && panels.every(panel => !panel.hidden)));
    });
}

function moveCarousel(button) {
    const carousel = button.closest("[data-atom-carousel]");
    if (!carousel) return;

    const slides = Array.from(carousel.querySelectorAll(":scope > .carousel-inner > .carousel-item"));
    const current = slides.findIndex(slide => slide.classList.contains("active"));
    if (current < 0) return;

    const target = button.hasAttribute("data-atom-carousel-to")
        ? Number(button.dataset.atomCarouselTo)
        : (current + Number(button.dataset.atomCarouselStep) + slides.length) % slides.length;
    if (!slides[target] || current === target) return;

    slides[current].classList.remove("active");
    slides[target].classList.add("active");
    carousel.querySelectorAll(":scope > .carousel-indicators > button").forEach((indicator, index) => {
        const active = index === target;
        indicator.classList.toggle("active", active);
        if (active) {
            indicator.setAttribute("aria-current", "true");
        } else {
            indicator.removeAttribute("aria-current");
        }
    });
}

const copyTimers = new WeakMap();
const pendingCopies = new WeakSet();

async function copyToClipboard(button) {
    if (pendingCopies.has(button)) return;

    const label = button.querySelector("[data-atom-copy-label]");
    const success = button.querySelector("[data-atom-copy-success]");
    const error = button.querySelector("[data-atom-copy-error]");
    const status = button.previousElementSibling;
    if (!label || !success || !error || !status?.hasAttribute("data-atom-copy-status")) return;

    pendingCopies.add(button);
    clearTimeout(copyTimers.get(button));
    status.textContent = "";

    let copied = false;
    try {
        const target = document.getElementById(button.dataset.atomCopyTarget ?? "");
        const text = button.dataset.atomCopyValue ?? (target && ("value" in target ? target.value : target.textContent));
        if (typeof text !== "string") throw new Error("Copy source unavailable");
        await navigator.clipboard.writeText(text);
        copied = true;
    } catch {
        copied = false;
    } finally {
        pendingCopies.delete(button);
    }

    label.hidden = true;
    success.hidden = !copied;
    error.hidden = copied;
    status.textContent = copied ? button.dataset.atomCopyCopied : error.textContent;
    copyTimers.set(button, setTimeout(() => {
        label.hidden = false;
        success.hidden = true;
        error.hidden = true;
        status.textContent = "";
        copyTimers.delete(button);
    }, Number(button.dataset.atomCopyDelay)));
}

document.addEventListener("click", event => {
    const switchIcon = event.target.closest?.("[data-atom-switch-icon]");
    if (switchIcon && !event.defaultPrevented && !switchIcon.disabled
        && !switchIcon.hasAttribute("atom:action") && switchIcon.getAttribute("aria-disabled") !== "true") {
        const pressed = switchIcon.getAttribute("aria-pressed") !== "true";
        switchIcon.setAttribute("aria-pressed", String(pressed));
        switchIcon.classList.toggle("active", pressed);
    }

    const confettiTrigger = event.target.closest?.("[data-atom-confetti]");
    if (confettiTrigger && !event.defaultPrevented && !confettiTrigger.disabled && confettiTrigger.getAttribute("aria-disabled") !== "true") {
        showConfetti(confettiTrigger);
    }

    const copyButton = event.target.closest?.("[data-atom-copy]");
    if (copyButton && !event.defaultPrevented && !copyButton.disabled && copyButton.getAttribute("aria-disabled") !== "true") {
        void copyToClipboard(copyButton);
    }

    const alertDismiss = event.target.closest?.("[data-atom-alert-dismiss]");
    if (alertDismiss && !event.defaultPrevented) {
        alertDismiss.closest("[data-atom-dismissible-alert]")?.remove();
    }

    const carouselButton = event.target.closest?.("[data-atom-carousel-step], [data-atom-carousel-to]");
    if (carouselButton && !event.defaultPrevented) {
        moveCarousel(carouselButton);
    }

    const trigger = event.target.closest?.("[data-atom-collapse-trigger]");
    if (trigger && !event.defaultPrevented && trigger.getAttribute("aria-disabled") !== "true") {
        const panels = collapseTargets(trigger);
        const expand = panels.some(panel => panel.hidden);
        panels.forEach(panel => {
            panel.hidden = !expand;
            panel.classList.toggle("show", expand);
        });
        syncCollapseTriggers();
    }

    const dropdownItem = event.target.closest?.("button.dropdown-item, a.dropdown-item");
    if (dropdownItem && dropdownItem.getAttribute("aria-disabled") !== "true") {
        dropdownItem.closest(".atom-dropdown-menu:popover-open")?.hidePopover();
    }

    const button = event.target.closest?.("[data-atom-password-toggle]");
    if (button && !event.defaultPrevented) {
        event.preventDefault();
        togglePassword(button);
    }
});
document.addEventListener("pointermove", event => {
    const country = event.target.closest?.(".atom-traffic-map__plot [data-country]");
    const tooltip = country?.closest(".atom-traffic-map")?.querySelector(".atom-traffic-map__tooltip");
    if (tooltip) {
        tooltip.querySelector("[data-country-name]").textContent = country.dataset.name;
        tooltip.querySelector("[data-country-visits]").textContent = country.dataset.visits;
        positionPointerTooltip(tooltip, event.clientX, event.clientY);
    }
});

document.addEventListener("pointerout", event => {
    const country = event.target.closest?.(".atom-traffic-map__plot [data-country]");
    const tooltip = country?.closest(".atom-traffic-map")?.querySelector(".atom-traffic-map__tooltip");
    if (tooltip) {
        tooltip.hidden = true;
    }
});

window.addEventListener("scroll", () => {
    if (!document.querySelector(".atom-traffic-map__plot [data-country]:hover")) {
        document.querySelectorAll(".atom-traffic-map__tooltip:not([hidden])").forEach(tooltip => { tooltip.hidden = true; });
    }
}, true);

let openTooltip = null;
let tooltipTimer = null;

function closeTooltip() {
    clearTimeout(tooltipTimer);
    if (openTooltip?.matches(":popover-open")) {
        openTooltip.hidePopover();
    }
    openTooltip = null;
}

function showTooltip(owner) {
    const tooltip = owner.querySelector(":scope > .atom-tooltip");
    if (!tooltip || typeof tooltip.showPopover !== "function") {
        return;
    }
    clearTimeout(tooltipTimer);
    if (openTooltip === tooltip) {
        return;
    }

    closeTooltip();
    tooltip.showPopover();
    openTooltip = tooltip;
    const anchor = owner.getBoundingClientRect();
    const width = tooltip.offsetWidth;
    const height = tooltip.offsetHeight;
    const gap = 6;
    const centerX = (anchor.left + anchor.right - width) / 2;
    const centerY = (anchor.top + anchor.bottom - height) / 2;
    const positions = {
        top: [centerX, anchor.top - height - gap],
        right: [anchor.right + gap, centerY],
        bottom: [centerX, anchor.bottom + gap],
        left: [anchor.left - width - gap, centerY],
    };
    const requested = owner.dataset.atomTooltip;
    const placement = ["top", "right", "bottom", "left"].includes(requested) ? requested : "top";
    const [x, y] = positions[placement];
    const opposite = { top: "bottom", right: "left", bottom: "top", left: "right" };
    const fits = x >= 8 && x + width <= window.innerWidth - 8 && y >= 8 && y + height <= window.innerHeight - 8;
    const side = fits ? placement : opposite[placement];
    const [left, top] = positions[side];
    const actualLeft = Math.max(8, Math.min(left, window.innerWidth - width - 8));
    const actualTop = Math.max(8, Math.min(top, window.innerHeight - height - 8));
    const vertical = side === "top" || side === "bottom";
    const offset = vertical ? centerX + width / 2 - actualLeft : centerY + height / 2 - actualTop;
    tooltip.dataset.popperPlacement = side;
    tooltip.style.left = actualLeft + "px";
    tooltip.style.top = actualTop + "px";
    tooltip.style.setProperty("--atom-tooltip-arrow-offset", Math.max(8, Math.min(offset, (vertical ? width : height) - 8)) + "px");
}

for (const eventName of ["pointerover", "focusin"]) {
    document.addEventListener(eventName, event => {
        const owner = event.target.closest?.("[data-atom-tooltip]");
        if (owner && !owner.contains(event.relatedTarget)) {
            showTooltip(owner);
        }
    });
}

for (const eventName of ["pointerout", "focusout"]) {
    document.addEventListener(eventName, event => {
        const owner = event.target.closest?.("[data-atom-tooltip]");
        if (owner && owner.contains(openTooltip) && !owner.contains(event.relatedTarget)) {
            clearTimeout(tooltipTimer);
            tooltipTimer = setTimeout(() => {
                if (!owner.matches(":hover, :focus-within")) {
                    closeTooltip();
                }
            }, 120);
        }
    });
}

document.addEventListener("keydown", event => {
    if (event.key === "Escape" && openTooltip) {
        closeTooltip();
    }
});

syncCollapseTriggers();
document.documentElement.classList.add("atom-components-enhanced");
