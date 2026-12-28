<?php

declare(strict_types=1);

namespace Atom\Modules\MailPreview\Pages;

use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Modules\MailPreview\MailStore;
use Atom\Modules\Tabler\Tabler;
use Atom\Page\Page;
use Atom\Page\PageAction;

final class InboxPage extends Page
{
    private const int PAGE_SIZE = 20;

    public string $stylesheet;
    public string $base;
    public string $search;
    public int $number;
    public bool $more;
    public string $tab;
    /** @var list<array{id:int, sent:int, recipient:string, subject:string, unread:int}> */
    public array $messages;
    /** @var array<string, mixed>|null */
    public ?array $message;

    public function get(Request $request, MailStore $store): void
    {
        $this->stylesheet = $request->getBasePath() . Tabler::STYLESHEET;
        $this->base = rtrim($request->getBasePath() . $this->url(), "/");
        $query = $request->query();
        $this->search = trim($query->string("q"));
        $this->number = max(1, min($query->int("page", 1), intdiv(PHP_INT_MAX, self::PAGE_SIZE)));
        $id = $query->int("id");
        $this->message = $id > 0 ? $store->open($id) : null;
        $this->messages = $store->messages($this->search, ($this->number - 1) * self::PAGE_SIZE, self::PAGE_SIZE + 1);
        $this->more = count($this->messages) > self::PAGE_SIZE;
        if ($this->more) {
            array_pop($this->messages);
        }

        $tab = $query->string("tab");
        $this->tab = in_array($tab, ["text", "source"], true) ? $tab : "html";
        if (!isset($this->message["html"])) {
            $this->tab = "text";
        }
    }

    public function link(?int $id = null, ?string $tab = null, ?int $page = null): string
    {
        return "?" . http_build_query([
            "q" => $this->search === "" ? null : $this->search,
            "page" => $page ?? $this->number,
            "id" => $id,
            "tab" => $tab,
        ]);
    }

    public function preview(): string
    {
        return "<meta http-equiv=\"Content-Security-Policy\" content=\"default-src 'none'; style-src 'unsafe-inline'; img-src data:; base-uri 'none'; form-action 'none'\">"
            . $this->message["html"];
    }

    #[PageAction("delete")]
    public function delete(Request $request, MailStore $store): Response
    {
        $store->delete($request->post()->int("id"));
        return (new Response())->redirect($request->getBasePath() . $this->url(), HttpStatus::SeeOther);
    }

    #[PageAction("clear")]
    public function clear(Request $request, MailStore $store): Response
    {
        $store->clear();
        return (new Response())->redirect($request->getBasePath() . $this->url(), HttpStatus::SeeOther);
    }
}
