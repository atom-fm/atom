<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\BoundForm;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageAction;
use Atom\Page\PageDescriptor;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRouteCompiler;
use Atom\Page\Uri;
use Atom\Page\PageRequest;
use PHPUnit\Framework\TestCase;
use stdClass;

final class BoundFormTest extends TestCase
{
    public function testUriNavigationIsSkippedForValidationErrors(): void
    {
        $page = new class {
            #[Uri]
            public int $page = 1;
            public SampleInput $form;
        };
        $page->form = new SampleInput();
        [$plan] = (new PageRouteCompiler())->compile([new PageDescriptor("/form", $page::class)]);
        $lifecycle = new PageLifecycle($page, parameters: $plan->parameters($page, [], ["page" => "2"]));
        $submit = fn(string $name) => $lifecycle->run(
            new PageRequest("POST", "form.submit", ["name" => $name]),
            null,
            stdClass::class,
            fn() => "form",
            static function (): void {},
            onUri: fn(array $values, string $state) => "page " . $values["page"],
        );

        self::assertSame("form", $submit(""));
        self::assertSame("page 2", $submit("Alice"));
    }

    public function testOnlyTheTargetFormBindsListedFieldsBeforeValidation(): void
    {
        $form = new SampleInput();
        $page = (object) ["other" => (object) ["input" => $form], "form" => new SampleInput()];
        $lifecycle = new PageLifecycle($page);
        $status = 200;
        $run = static function (PageRequest $request) use ($lifecycle, $form, &$status) {
            return $lifecycle->run(
                $request,
                null,
                stdClass::class,
                fn() => $form->name,
                static function (): void {},
                static function () use (&$status): void {
                    $status = 422;
                },
            );
        };

        self::assertSame("initial", $run(new PageRequest("GET", body: ["name" => "ignored"])));
        try {
            $run(new PageRequest("POST", "other.input.submit(true)", ["name" => "ignored"]));
            self::fail("Unexpected argument accepted.");
        } catch (InvalidPageActionInputException) {
            self::assertSame("initial", $form->name);
        }
        self::assertSame("", $run(new PageRequest("POST", "other.input.submit", ["name" => [], "id" => "9"])));
        self::assertSame(422, $status);
        self::assertSame("Required", $form->errors()->first("name"));
        self::assertSame("1", $form->id);
        self::assertSame("initial", $page->form->name);

        $status = 200;
        self::assertSame("Alice", $run(new PageRequest("POST", "other.input.submit", ["name" => " Alice "])));
        self::assertSame(200, $status);
        self::assertFalse($form->errors()->failed());
    }
}

final class SampleInput extends BoundForm
{
    public string $id = "1";
    public string $name = "initial";

    protected function fields(): array
    {
        return ["name"];
    }

    #[PageAction]
    public function submit(): void
    {
        $this->validationResult($this->name === "" ? ["name" => ["Required"]] : []);
    }
}
