const keywords = new Set((
    "ADD ALL ALTER AND AS ASC BETWEEN BY CASE CAST CHECK COLUMN CONFLICT CONSTRAINT CREATE CROSS " +
    "DEFAULT DELETE DESC DISTINCT DROP ELSE END EXISTS FALSE FETCH FIRST FOREIGN FROM FULL GROUP " +
    "HAVING IF IN INDEX INNER INSERT INTERSECT INTO IS JOIN KEY LEFT LIKE LIMIT NOT NULL OFFSET " +
    "ON OR ORDER OUTER OVER PARTITION PRIMARY RECURSIVE REFERENCES REPLACE RETURNING RIGHT " +
    "SELECT SET TABLE THEN TRUE UNION UNIQUE UPDATE USING VALUES WHEN WHERE WITH"
).split(" "));
const tokens = new RegExp([
    /(?<comment>--[^\r\n]*|\/\*[\s\S]*?\*\/)/,
    /(?<string>'(?:''|\\.|[^'\\])*')/,
    /(?<identifier>"(?:""|[^"])*"|\x60(?:\x60\x60|[^\x60])*\x60|\[[^\]]*\])/,
    /(?<parameter>(?<!:):\w+|\$\d+|\?\d*)/,
    /(?<number>\b\d+(?:\.\d+)?(?:e[+-]?\d+)?\b)/,
    /(?<word>[a-z_][\w$]*)/
].map(pattern => pattern.source).join("|"), "gi");

function highlight(code) {
    const sql = code.textContent;
    const fragment = document.createDocumentFragment();
    let offset = 0;
    for (const match of sql.matchAll(tokens)) {
        const text = match[0];
        let kind = Object.keys(match.groups).find(key => match.groups[key] !== undefined);
        if (kind === "word") {
            if (keywords.has(text.toUpperCase())) kind = "keyword";
            else if (sql[match.index + text.length] === "(") kind = "function";
            else continue;
        }
        const span = document.createElement("span");
        span.dataset.sql = kind;
        span.textContent = text;
        fragment.append(sql.slice(offset, match.index), span);
        offset = match.index + text.length;
    }
    fragment.append(sql.slice(offset));
    code.replaceChildren(fragment);
}

function prepareQuery(button) {
    const code = button.closest(".atom-dev-query").querySelector("code");
    highlight(code);
    button.hidden = false;
    let reset;
    button.onclick = async () => {
        clearTimeout(reset);
        try {
            await navigator.clipboard.writeText(code.textContent);
            button.textContent = "Copied";
        } catch {
            window.getSelection().selectAllChildren(code);
            button.textContent = "Copy manually";
        }
        reset = setTimeout(() => { button.textContent = "Copy SQL"; }, 2000);
    };
}

// The toolbar can be replaced by Atom navigation without reloading the document.
document.addEventListener("toggle", event => {
    const panel = event.target;
    if (!panel.open || !panel.matches("#atom-devtools .atom-dev-queries")) return;
    panel.querySelectorAll(".atom-dev-copy[hidden]").forEach(prepareQuery);
    prepareSources(panel);
}, true);
