const numberAction = "data-bs-number-input-action";

class NumberInput extends HTMLElement {
    #observer = new MutationObserver(records => {
        if (records.some(record => record.type === "childList"
            || record.target.matches("input")
            || (record.target === this && !this.classList.contains("number-input"))
            || (record.attributeName === "class" && record.target.matches("button.d-none")))) {
            this.sync();
        }
    });

    constructor() {
        super();
        this.addEventListener("input", () => this.sync());
        this.addEventListener("click", event => {
            const input = this.querySelector(":scope > input[type=number]");
            const button = event.target.closest?.(`button[${numberAction}]`);
            if (!input || !button || button.disabled || input.readOnly || input.step === "any" || event.defaultPrevented) return;

            const previous = input.value;
            if (button.getAttribute(numberAction) === "increment") input.stepUp();
            else input.stepDown();
            if (input.value !== previous) {
                input.dispatchEvent(new Event("input", { bubbles: true }));
                input.dispatchEvent(new Event("change", { bubbles: true }));
            }
            this.sync();
        });
    }

    connectedCallback() {
        this.#observer.observe(this, {
            subtree: true,
            childList: true,
            attributes: true,
            attributeFilter: ["class", "disabled", "readonly", "value", "min", "max", "step"],
        });
        this.sync();
    }

    disconnectedCallback() {
        this.#observer.disconnect();
    }

    sync() {
        const input = this.querySelector(":scope > input[type=number]");
        if (!input) return;
        this.classList.add("number-input");
        const value = input.valueAsNumber;
        const locked = input.matches(":disabled") || input.readOnly || input.step === "any";
        this.querySelectorAll(`:scope > button[${numberAction}]`).forEach(button => {
            const direction = button.getAttribute(numberAction);
            const atLimit = direction === "increment"
                ? input.max !== "" && value >= Number(input.max)
                : input.min !== "" && value <= Number(input.min);
            button.classList.remove("d-none");
            if (button.disabled !== (locked || atLimit)) button.disabled = locked || atLimit;
        });
    }
}

document.addEventListener("reset", event => {
    const fields = event.target.querySelectorAll?.("atom-number-input");
    if (fields?.length) requestAnimationFrame(() => fields.forEach(field => field.sync()));
});

customElements.define("atom-number-input", NumberInput);
