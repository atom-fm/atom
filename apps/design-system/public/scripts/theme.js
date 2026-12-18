(() => {
    const root = document.documentElement;
    const preference = matchMedia("(prefers-color-scheme: dark)");
    const storageKey = "atom-theme";

    function readSavedTheme() {
        try {
            const theme = localStorage.getItem(storageKey);
            return theme === "light" || theme === "dark" ? theme : null;
        } catch {
            return null;
        }
    }

    let savedTheme = readSavedTheme();
    const apply = () => {
        root.dataset.theme = savedTheme || (preference.matches ? "dark" : "light");
        const toggle = document.querySelector("[data-theme-toggle]");
        toggle?.setAttribute("aria-pressed", String(root.dataset.theme === "dark"));
    };

    apply();
    preference.addEventListener("change", apply);
    window.addEventListener("storage", event => {
        if (event.key !== storageKey && event.key !== null) return;

        const theme = readSavedTheme();
        if (theme === savedTheme) return;

        savedTheme = theme;
        apply();
    });

    document.addEventListener("DOMContentLoaded", () => {
        apply();
        document.querySelector("[data-theme-toggle]")?.addEventListener("click", () => {
            savedTheme = root.dataset.theme === "dark" ? "light" : "dark";
            try { localStorage.setItem(storageKey, savedTheme); } catch {}
            apply();
        });
    });
})();
