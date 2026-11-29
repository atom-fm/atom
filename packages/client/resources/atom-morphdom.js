(function () {
    if (!window.Atom || typeof window.Atom.setUpdateEngine !== "function" || typeof window.morphdom !== "function") {
        return;
    }

    function isActiveFormElement(element) {
        return element === document.activeElement && element.matches("input, textarea, select");
    }

    window.Atom.setUpdateEngine({
        update: function (current, next, options) {
            var preserveFocusedValue = !options || options.preserveFocusedValue !== false;

            window.morphdom(current, next, {
                childrenOnly: true,
                onBeforeElChildrenUpdated: function (fromElement) {
                    return !fromElement[Symbol.for("atom.component")];
                },
                onBeforeElUpdated: function (fromElement, toElement) {
                    cancelExit(fromElement);

                    if (preserveFocusedValue && isActiveFormElement(fromElement)) {
                        copyFormState(fromElement, toElement);
                    }

                    return true;
                },
                onBeforeNodeDiscarded: window.Atom.beforeDiscard
            });
        }
    });

    function cancelExit(element) {
        if (typeof element.__atomCancelExit === "function") {
            element.__atomCancelExit();
        }
    }

    function copyFormState(fromElement, toElement) {
        if (fromElement.type !== "file") {
            toElement.value = fromElement.value;
        }

        if (typeof fromElement.checked === "boolean") {
            toElement.checked = fromElement.checked;
        }
    }
})();
