class ScrollSpy extends HTMLElement {
    #resize = new ResizeObserver(() => this.#update());
    #mutations = new MutationObserver(() => this.#update());
    #onScroll = event => {
        if (event.target.hasAttribute?.("data-atom-spy-body")) this.#update();
    };

    connectedCallback() {
        this.#resize.observe(this);
        this.#observeMarkup();
        this.addEventListener("scroll", this.#onScroll, true);
        this.#update();
    }

    disconnectedCallback() {
        this.#resize.disconnect();
        this.#mutations.disconnect();
        this.removeEventListener("scroll", this.#onScroll, true);
    }

    #observeMarkup() {
        this.#mutations.observe(this, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ["aria-current", "class", "id", "data-atom-spy-target"],
        });
    }

    #update() {
        const body = this.querySelector("[data-atom-spy-body]");
        if (!body) return;
        const links = [...this.querySelectorAll("[data-atom-spy-target]")];
        const targets = new Map([...body.querySelectorAll("[id]")].map(target => [target.id, target]));
        const cutoff = body.getBoundingClientRect().top + 16;
        const atEnd = body.scrollTop > 0 && body.scrollTop + body.clientHeight >= body.scrollHeight - 1;
        let current = null;
        for (const link of links) {
            const target = targets.get(link.dataset.atomSpyTarget);
            if (!target) continue;
            if (current === null || atEnd || target.getBoundingClientRect().top <= cutoff) current = link;
        }

        this.#mutations.disconnect();
        links.forEach(link => {
            link.classList.toggle("active", link === current);
            if (link === current) link.setAttribute("aria-current", "location");
            else link.removeAttribute("aria-current");
        });
        this.#observeMarkup();
    }
}

customElements.define("atom-scroll-spy", ScrollSpy);
