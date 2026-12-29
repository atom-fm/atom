<?php

declare(strict_types=1);

if (PHP_SAPI !== "cli-server") {
    throw new RuntimeException("Use the PHP development server.");
}

$_SERVER["DATABASE_URL"] = $_ENV["DATABASE_URL"] = "sqlite:///%kernel.project_dir%/var/atom-browser.db";
$_SERVER["APP_DEBUG"] = $_ENV["APP_DEBUG"] = "0";
if (isset($_GET["checkMorph"])) {
    ob_start(static fn (string $html): string => str_replace("</body>", <<<'HTML'
<output id="morph-check"></output>
<script>
document.addEventListener("DOMContentLoaded", () => {
    const original = window.morphdom;
    const root = document.querySelector("[atom\\:update-root]");
    const status = document.getElementById("morph-check");
    status.textContent = "Client " + typeof window.Atom + ", MorphDOM " + typeof original;
    let calls = 0;
    window.morphdom = function (...args) {
        const result = original.apply(this, args);
        status.textContent = "MorphDOM updates " + (++calls) + ", same root " + (args[0] === root && root.isConnected);
        return result;
    };
});
</script>
</body>
HTML, $html));
}
require dirname(__DIR__) . "/public/index.php";
