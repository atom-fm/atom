class NavOverflow extends HTMLElement {
    #resize = new ResizeObserver(() => this.#update());
    #mutations = new MutationObserver(() => this.#update());

    connectedCallback() {
        this.#resize.observe(this);
        this.#observeMarkup();
        document.fonts?.ready.then(() => {
            if (this.isConnected) this.#update();
        });
    }

    disconnectedCallback() {
        this.#resize.disconnect();
        this.#mutations.disconnect();
    }

    #setHidden(element, hidden) {
        element.hidden = hidden;
        element.classList.toggle("d-none", hidden);
    }

    #observeMarkup() {
        this.#mutations.observe(this, {
            childList: true,
            subtree: true,
            characterData: true,
            attributes: true,
            attributeFilter: ["hidden", "class", "data-atom-nav-keep"],
        });
    }

    #update() {
        const nav = this.querySelector(":scope > nav");
        const menu = nav?.querySelector(":scope > [popover]");
        const more = nav?.querySelector(":scope > button");
        if (!nav || !menu || !more) return;

        const links = [...nav.querySelectorAll(":scope > a")];
        const entries = [...menu.querySelectorAll(":scope > a")];
        const width = nav.clientWidth;
        if (!width) return;
        const focused = document.activeElement;
        const focusedMenuIndex = entries.indexOf(focused);

        this.#mutations.disconnect();
        nav.classList.add("flex-nowrap");
        links.forEach(link => this.#setHidden(link, false));
        this.#setHidden(more, false);
        const widths = links.map(link => link.getBoundingClientRect().width);
        const overflow = widths.reduce((sum, item) => sum + item, 0) > width;
        const visible = new Set();
        if (overflow) {
            let remaining = width - more.getBoundingClientRect().width;
            for (const keep of [true, false]) {
                links.forEach((link, index) => {
                    if (link.hasAttribute("data-atom-nav-keep") === keep && widths[index] <= remaining) {
                        visible.add(index);
                        remaining -= widths[index];
                    }
                });
            }
        }

        links.forEach((link, index) => {
            this.#setHidden(link, overflow && !visible.has(index));
            if (entries[index]) this.#setHidden(entries[index], !link.hidden);
        });
        this.#setHidden(more, !overflow);
        if (menu.matches(":popover-open") && (!overflow || entries[focusedMenuIndex]?.hidden)) {
            menu.hidePopover();
            const link = links[focusedMenuIndex];
            if (link && !link.hidden) link.focus({ preventScroll: true });
        } else if (links.includes(focused) && focused.hidden && !more.hidden) {
            more.focus({ preventScroll: true });
        }
        this.#observeMarkup();
    }
}

customElements.define("atom-nav-overflow", NavOverflow);
