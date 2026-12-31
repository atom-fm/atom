<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\BoundForm;
use Atom\Page\FormModel;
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
    public function testExplicitModelsBindAfterInitializationAndBeforePageAction(): void
    {
        $page = new class {
            #[FormModel]
            public readonly SampleInput $filters;
            #[FormModel]
            public ?SampleInput $optional = null;
            public SampleInput $form;
            public string $seen;

            public function init(): void
            {
                $this->filters = new SampleInput();
                $this->form = new SampleInput();
            }

            #[PageAction]
            public function apply(): void
            {
                $this->seen = $this->filters->name;
            }
        };
        (new PageLifecycle($page))->run(
            new PageRequest("POST", "apply", ["name" => " Alice ", "id" => "7"]),
            null, stdClass::class, fn() => "ok", static function (): void {},
            initialize: $page->init(...),
        );
        self::assertSame("Alice", $page->seen);
        self::assertSame("1", $page->filters->id);
        self::assertSame("initial", $page->form->name);
        self::assertNull($page->optional);
    }

    public function testPageActionReportsErrorsOnAnyModelAndNestedActionBindsOnlyItsTarget(): void
    {
        $page = new class {
            #[FormModel]
            public SampleInput $first;
            #[FormModel]
            public SampleInput $second;

            #[PageAction]
            public function apply(): void
            {
                $this->second->submit();
            }
        };
        $page->first = new SampleInput();
        $page->second = new SampleInput();
        $invalid = false;
        $run = static function (string $action, string $name) use ($page, &$invalid): void {
            (new PageLifecycle($page))->run(
                new PageRequest("POST", $action, ["name" => $name]),
                null, stdClass::class, fn() => "ok", static function (): void {},
                onInvalidForm: static function () use (&$invalid): void { $invalid = true; },
            );
        };
        $run("first.submit", "Alice");
        self::assertSame("Alice", $page->first->name);
        self::assertSame("initial", $page->second->name);
        self::assertFalse($invalid);
        $run("apply", "");
        self::assertSame("", $page->first->name);
        self::assertTrue($invalid);
    }

    public function testBadDeclarationsFailBeforeBindingAnyModels(): void
    {
        $page = new class {
            #[FormModel]
            public SampleInput $filters;
            #[FormModel]
            public object $editor;

            #[PageAction]
            public function apply(): void {}
        };
        $page->filters = new SampleInput();
        $attribute = (new \ReflectionProperty($page, "filters"))->getAttributes(FormModel::class)[0];
        self::assertInstanceOf(FormModel::class, $attribute->newInstance());

        foreach (["Initialize form model", "must extend BoundForm"] as $expected) {
            try {
                (new PageLifecycle($page))->run(
                    new PageRequest("POST", "apply", ["name" => "changed"]),
                    null, stdClass::class, fn() => "ok", static function (): void {},
                );
                self::fail("Invalid form declaration accepted.");
            } catch (\LogicException $error) {
                self::assertStringContainsString($expected, $error->getMessage());
                self::assertSame("initial", $page->filters->name);
            }
            $page->editor = new stdClass();
        }
    }

    public function testLegacyPageActionBindsFormOnlyAfterArgumentChecks(): void
    {
        $page = new class {
            public SampleInput $form;
            #[PageAction]
            public function apply(): void {}
        };
        $page->form = new SampleInput();
        $run = fn(string $action) => (new PageLifecycle($page))->run(
            new PageRequest("POST", $action, ["name" => "Alice"]),
            null, stdClass::class, fn() => "ok", static function (): void {},
        );
        try {
            $run("apply(1)");
            self::fail("Unexpected argument accepted.");
        } catch (InvalidPageActionInputException) {
            self::assertSame("initial", $page->form->name);
        }
        $run("apply");
        self::assertSame("Alice", $page->form->name);
    }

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
