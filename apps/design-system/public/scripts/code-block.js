document.querySelectorAll("[data-copy-code]").forEach((button) => {
    const code = document.getElementById(button.dataset.copyCode);
    const status = button.closest(".atom-code-block").querySelector("[role='status']");

    button.addEventListener("click", async () => {
        try {
            if (navigator.clipboard) {
                await navigator.clipboard.writeText(code.textContent);
            } else {
                const selection = window.getSelection();
                if (!selection) throw new Error("Selection unavailable");

                const previousRanges = Array.from({ length: selection.rangeCount },
                    (_, index) => selection.getRangeAt(index).cloneRange());
                const range = document.createRange();
                range.selectNodeContents(code);
                try {
                    selection.removeAllRanges();
                    selection.addRange(range);
                    if (!document.execCommand("copy")) {
                        throw new Error("Clipboard unavailable");
                    }
                } finally {
                    selection.removeAllRanges();
                    for (const previousRange of previousRanges) selection.addRange(previousRange);
                }
            }
            status.textContent = "Copied to clipboard.";
        } catch {
            status.textContent = "Copy unavailable. Select the code to copy it manually.";
        }
    });
});
