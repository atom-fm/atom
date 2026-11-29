function applyInputMask(event) {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.dataset.atomInputMask || event.isComposing) return;

    const raw = input.value;
    const digits = raw.replace(/\D/g, "");
    const slots = [...input.dataset.atomInputMask.matchAll(/([^0]*)0/g)];
    const formatted = slots.slice(0, digits.length).map((slot, index) => slot[1] + digits[index]).join("");
    if (formatted === raw) return;

    const selection = input.selectionStart;
    const preceding = raw.slice(0, selection ?? raw.length).replace(/\D/g, "").length;
    let caret = selection === raw.length ? formatted.length : 0;
    if (caret === 0 && preceding > 0) {
        caret = slots.slice(0, Math.min(preceding, digits.length))
            .reduce((length, slot) => length + slot[0].length, 0);
    }
    if (event.inputType === "deleteContentForward") {
        while (caret < formatted.length && /\D/.test(formatted[caret])) caret++;
    }

    input.value = formatted;
    if (selection !== null) input.setSelectionRange(caret, caret);
}

document.addEventListener("input", applyInputMask, true);
document.addEventListener("compositionend", applyInputMask, true);
