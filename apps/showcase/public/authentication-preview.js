class AuthenticationPreview extends HTMLElement {
    constructor() {
        super();
        this.addEventListener("submit", event => {
            event.preventDefault();
            const feedback = this.querySelector("[data-auth-preview-feedback]");
            if (!feedback) return;

            event.target.reset();
            feedback.hidden = false;
            feedback.textContent = "Example submitted locally.";
        });
    }

    connectedCallback() {
        this.querySelector("[data-auth-preview-submit]")?.removeAttribute("disabled");
    }
}

customElements.define("atom-auth-preview", AuthenticationPreview);
