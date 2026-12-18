document.querySelectorAll("[data-open-dialog]").forEach(button => {
    const dialog = document.getElementById(button.dataset.openDialog);
    const status = button.parentElement.querySelector(".atom-toast");

    button.addEventListener("click", () => {
        dialog.returnValue = "";
        status.textContent = "";
        dialog.showModal();
    });

    dialog.addEventListener("close", () => {
        if (dialog.returnValue === "confirm") {
            status.textContent = "Draft archived in this example.";
        }
    });
});

const tooltips = document.querySelectorAll(".atom-tooltip");

document.addEventListener("keydown", event => {
    if (event.key !== "Escape" || event.defaultPrevented) return;

    for (const tooltip of tooltips) {
        if (tooltip.matches(":hover, :focus-within")) tooltip.dataset.dismissed = "";
    }
});

tooltips.forEach(tooltip => {
    tooltip.addEventListener("focusout", () => {
        if (!tooltip.matches(":hover")) delete tooltip.dataset.dismissed;
    });
    tooltip.addEventListener("pointerleave", () => {
        if (!tooltip.matches(":focus-within")) delete tooltip.dataset.dismissed;
    });
});
