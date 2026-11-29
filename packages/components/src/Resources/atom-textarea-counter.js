class TextareaCounter extends HTMLElement {
    #observer = new MutationObserver(() => this.sync());

    constructor() {
        super();
        this.addEventListener("input", () => this.sync());
    }

    connectedCallback() {
        this.#observer.observe(this, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ["maxlength"],
        });
        this.sync();
    }

    disconnectedCallback() {
        this.#observer.disconnect();
    }

    sync() {
        const textarea = this.querySelector("textarea");
        const counter = this.querySelector("[data-atom-character-count]");
        if (!textarea || !counter) return;

        const count = textarea.value.length;
        const text = textarea.maxLength < 0 ? `${count} characters` : `${count}/${textarea.maxLength}`;
        if (counter.textContent !== text) counter.textContent = text;
    }
}

document.addEventListener("reset", event => {
    const fields = event.target.querySelectorAll?.("atom-textarea-counter");
    if (fields?.length) requestAnimationFrame(() => fields.forEach(field => field.sync()));
});

customElements.define("atom-textarea-counter", TextareaCounter);
