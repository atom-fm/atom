const editorKey = "atom.devtools.editor";
let editor = "vscode";
try {
    if (localStorage.getItem(editorKey) === "phpstorm") editor = "phpstorm";
} catch { /* Storage may be disabled. */ }

function prepareSources(panel) {
    const select = panel.querySelector(".atom-dev-editor");
    if (!select?.hidden) return;
    const links = panel.querySelectorAll("a[data-file][data-line]");
    if (!links.length) return;
    const root = select.dataset.root.replaceAll("\\", "/");
    select.replaceChildren(new Option("VS Code", "vscode"), new Option("PhpStorm", "phpstorm"));
    function updateLinks() {
        for (const link of links) {
            const file = link.dataset.file.replaceAll("\\", "/");
            const line = link.dataset.line;
            if (!/^(?:[a-z]:)?\//i.test(file) || !/^[1-9]\d*$/.test(line)) continue;
            if (editor === "phpstorm") {
                const project = root.split("/").pop();
                const path = file.startsWith(root + "/") ? file.slice(root.length + 1) : file;
                link.href = "jetbrains://php-storm/navigate/reference?project=" + encodeURIComponent(project)
                    + "&path=" + encodeURIComponent(path) + ":" + line + ":1";
            } else {
                const path = file.split("/").map(encodeURIComponent).join("/").replace(/^([A-Za-z])%3A\//, "$1:/");
                link.href = "vscode://file/" + path.replace(/^\//, "") + ":" + line + ":1";
            }
            link.title = "Open in " + select.selectedOptions[0].textContent;
        }
    }
    select.hidden = false;
    select.value = editor;
    select.onchange = () => {
        editor = select.value;
        updateLinks();
        try { localStorage.setItem(editorKey, editor); } catch { /* Keep the in-memory choice. */ }
    };
    updateLinks();
}
