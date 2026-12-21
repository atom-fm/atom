<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages\Views;

use Atom\Modules\DiagnosticPath;
use Atom\Modules\ErrorPages\ErrorPage;
use Atom\Page\Page;
use Atom\View\Html;
use Atom\View\Render\HtmlString;
use PhpToken;
use SplFileObject;
use Throwable;

final class ErrorPageView extends Page
{
    private const MAX_FRAME_PREVIEWS = 20;

    public ?string $layout = "ErrorPages.Layout";

    /** @var array<int, string|HtmlString> */
    public readonly array $source;

    /** @var array<int, string|HtmlString> */
    public readonly array $templateSource;

    /** @var list<array{call: string, location: string, file: string, line: int, source: array<int, string|HtmlString>, application: bool}> */
    public readonly array $frames;

    /** @var list<array<string, mixed>> */
    public readonly array $causes;

    /** @param array<string, mixed> $diagnostics */
    public function __construct(
        public readonly ErrorPage $error,
        public readonly array $diagnostics,
        public readonly ?string $root = null
    ) {
        $exception = $diagnostics !== [] ? $error->exception : null;
        $template = $diagnostics["template"] ?? null;
        $this->templateSource = $template === null ? [] : self::sourceLines($template["file"], $template["line"]);
        if ($exception === null) {
            $this->source = [];
            $this->frames = [];
            $this->causes = [];
            return;
        }

        $this->source = $exception->getFile() === ($template["file"] ?? null)
            ? [] : self::sourceLines($exception->getFile(), $exception->getLine());
        $causes = $error->causes();
        $budget = intdiv(self::MAX_FRAME_PREVIEWS, count($causes) + 1);
        $this->frames = self::traceFrames($exception, $root, $budget);
        $chain = [];
        foreach ($causes as $index => $cause) {
            $chain[] = [
                "message" => $cause->getMessage(),
                "fields" => [
                    "exception" => $cause::class,
                    "file" => $cause->getFile(),
                    "line" => $cause->getLine(),
                ],
                "source" => $index < self::MAX_FRAME_PREVIEWS && $cause->getFile() !== ($template["file"] ?? null)
                    ? self::sourceLines($cause->getFile(), $cause->getLine()) : [],
                "frames" => self::traceFrames($cause, $root, $budget),
            ];
        }
        $this->causes = $chain;
    }

    public function editorScript(): HtmlString
    {
        $script = @file_get_contents(__DIR__ . "/../../editor-links.js");
        return new HtmlString($script === false ? "" : Html::tag("script", ["data-atom-editor-links" => true],
            "(() => {\n" . $script . "\nprepareSources(document.currentScript.closest('.atom-error'));\n})();"
        ));
    }

    /** Only include explicitly selected metadata. Never copy the rendered page. */
    public function shareableDetails(): string
    {
        if ($this->diagnostics === []) {
            return "";
        }

        $lines = ["HTTP {$this->error->status} — {$this->error->title}"];
        if ($this->error->id !== null) {
            $lines[] = "Reference: " . $this->error->id;
        }
        $method = $this->error->request->getMethod();
        $request = $this->diagnostics["request"] ?? [];
        $lines[] = "Request: " . (preg_match('/^[A-Z]{1,16}$/D', $method) ? $method : "[unknown]")
            . " " . ($request["route"] ?? "[no matched route]");
        foreach (["name" => "Route name", "controller" => "Controller"] as $key => $label) {
            if (isset($request[$key]) && !str_contains($request[$key], "\0")) {
                $lines[] = $label . ": " . $request[$key];
            }
        }
        foreach ($request["middleware"] ?? [] as $scope => $names) {
            if ($names !== []) {
                $lines[] = ucfirst($scope) . " middleware: " . implode(", ", array_map(self::typeName(...), $names));
            }
        }
        foreach ($this->causes as $index => $cause) {
            $lines[] = ($index === 0 ? "Root cause: " : "Wrapped by: ") . self::exceptionLocation($cause["fields"]);
        }
        if ($this->error->exception !== null) {
            $lines[] = "Exception: " . self::exceptionLocation($this->diagnostics);
        }
        foreach ($this->frames as $index => $frame) {
            if ($frame["application"]) {
                $lines[] = "#{$index} " . basename(str_replace("\\", "/", $frame["location"]));
            }
        }
        return implode("\n", $lines);
    }

    private static function typeName(string $class): string
    {
        return str_contains($class, "\0") ? "[anonymous]" : $class;
    }

    /** @param array<string, mixed> $fields */
    private static function exceptionLocation(array $fields): string
    {
        $file = basename(DiagnosticPath::normalize($fields["file"]));
        return self::typeName($fields["exception"]) . " at " . $file . ":" . $fields["line"];
    }

    /** @return list<array{call: string, location: string, file: string, line: int, source: array<int, string|HtmlString>, application: bool}> */
    private static function traceFrames(Throwable $exception, ?string $root, int $budget): array
    {
        $frames = [];
        $application = [];
        $dependencies = [];
        foreach ($exception->getTrace() as $index => $frame) {
            $file = $frame["file"] ?? "";
            $line = $frame["line"] ?? 0;
            $isApp = (new DiagnosticPath($file, $root))->isApplicationFile();
            if ($isApp) {
                $application[$index] = $file;
            } elseif ($file !== "") {
                $dependencies[$index] = $file;
            }
            $frames[] = [
                "call" => ($frame["class"] ?? "") . ($frame["type"] ?? "") . $frame["function"] . "()",
                "location" => $file === "" ? "Internal call" : $file . ":" . $line,
                "file" => $file,
                "line" => $line,
                "source" => [],
                "application" => $isApp,
            ];
        }

        // Spend the preview budget on application calls first, without reordering the trace.
        $previews = [];
        foreach (array_slice($application + $dependencies, 0, $budget, true) as $index => $file) {
            $location = $frames[$index]["location"];
            $frames[$index]["source"] = $previews[$location] ??= self::sourceLines($file, $frames[$index]["line"]);
        }
        return $frames;
    }

    /** @return array<int, string|HtmlString> */
    private static function sourceLines(string $path, int $line): array
    {
        $template = str_ends_with($path, ".atom.html");
        if ($line < 1 || str_contains($path, "://") || (!$template && !str_ends_with(strtolower($path), ".php"))) {
            return [];
        }

        try {
            if (!is_file($path) || !is_readable($path)) {
                return [];
            }
            $file = new SplFileObject($path);
            if ($file->getSize() > 2 * 1024 * 1024) {
                return [];
            }
            $lines = [];
            $file->seek(max(0, $line - 4));
            while (!$file->eof() && $file->key() < $line + 3) {
                $number = $file->key() + 1;
                $text = $file->current();
                if ($text === false || $text === "") {
                    break;
                }
                $text = rtrim($text, "\r\n");
                $lines[$number] = strlen($text) > 1000 ? substr($text, 0, 1000) . "…" : $text;
                $file->next();
            }
            if (!isset($lines[$line])) {
                return [];
            }
            if ($template) {
                return $lines;
            }
            // Tokenize from the opening tag so multiline tokens keep their context.
            $length = $file->ftell();
            if (!class_exists(PhpToken::class) || $length <= 0 || $length > 131072) {
                return $lines;
            }
            $file->rewind();
            return self::highlight($file->fread($length), $lines);
        } catch (Throwable) {
            // Source previews must never hide the original error.
            return [];
        }
    }

    /**
     * @param array<int, string> $lines
     * @return array<int, string|HtmlString>
     */
    private static function highlight(string $source, array $lines): array
    {
        $markup = [];
        foreach (PhpToken::tokenize(str_replace("\r\n", "\n", $source)) as $token) {
            $number = $token->line;
            if (!isset($lines[$number]) && !str_contains($token->text, "\n")) {
                continue;
            }
            $class = match ($token->id) {
                T_COMMENT, T_DOC_COMMENT => "comment",
                T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_START_HEREDOC, T_END_HEREDOC => "string",
                T_VARIABLE => "variable",
                T_LNUMBER, T_DNUMBER => "number",
                T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE => "name",
                T_WHITESPACE, T_INLINE_HTML => null,
                default => $token->id >= 256 ? "keyword" : null,
            };
            foreach (explode("\n", $token->text) as $offset => $text) {
                $index = $number + $offset;
                if ($text === "" || !isset($lines[$index]) || strlen($lines[$index]) > 1000) {
                    continue;
                }
                $escaped = Html::escape($text);
                $markup[$index] = ($markup[$index] ?? "") . ($class === null
                    ? $escaped
                    : '<span class="php-' . $class . '">' . $escaped . '</span>');
            }
        }
        foreach ($markup as $number => $html) {
            $lines[$number] = new HtmlString($html);
        }
        return $lines;
    }
}
