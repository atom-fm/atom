function strengthLevel(password) {
    if (!password) return 0;
    const length = [...password].length;
    const unique = new Set(password).size;
    if (length < 8 || unique < 4) return 1;
    const normalized = password.toLowerCase();
    const sequences = ["abcdefghijklmnopqrstuvwxyz", "zyxwvutsrqponmlkjihgfedcba", "0123456789", "9876543210"];
    if (sequences.some(sequence => sequence.includes(normalized)) || /^([\s\S]{1,12})\1+$/u.test(normalized)) return 1;
    if (length < 12 || unique < 6) return 2;
    if (length < 16 || unique < 8) return 3;
    return 4;
}

const levels = ["", "weak", "fair", "good", "strong"];

class PasswordStrength extends HTMLElement {
    #markup = new MutationObserver(() => this.update());
    #snapshot = event => {
        if (event.target.id === this.dataset.atomStrengthTarget) this.update();
    };

    connectedCallback() {
        document.addEventListener("input", this.#snapshot);
        document.addEventListener("reset", this.#reset);
        this.#observeMarkup();
        this.update();
    }

    disconnectedCallback() {
        document.removeEventListener("input", this.#snapshot);
        document.removeEventListener("reset", this.#reset);
        this.#markup.disconnect();
    }

    #reset = () => requestAnimationFrame(() => this.update());

    #observeMarkup() {
        this.#markup.observe(this, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ["class", "data-atom-strength-target", "data-atom-strength-hint"],
        });
    }

    update() {
        const field = document.getElementById(this.dataset.atomStrengthTarget ?? "");
        const bar = this.querySelector(".strength");
        const status = this.querySelector(".strength-text");
        if (!(field instanceof HTMLInputElement) || !bar || !status) return;

        const level = strengthLevel(field.value);
        const label = levels[level];
        const segments = [...bar.children];
        const activeCount = Math.ceil(level * segments.length / 4);
        this.#markup.disconnect();
        segments.forEach((segment, index) => segment.classList.toggle("active", index < activeCount));
        bar.dataset.bsStrength = label;
        status.dataset.bsStrength = label;
        const message = label ? `Estimated strength: ${label}` : this.dataset.atomStrengthHint ?? "";
        if (status.textContent !== message) status.textContent = message;
        if (this.isConnected) this.#observeMarkup();
    }
}

customElements.define("atom-password-strength", PasswordStrength);
