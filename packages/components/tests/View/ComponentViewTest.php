<?php

declare(strict_types=1);

namespace Atom\Tests\View;

use Atom\Di\Bindings;
use Atom\Di\Injector;
use Atom\Collections\PagedCollection;
use Atom\Modules\Client\Client;
use Atom\Modules\Client\ClientScripts;
use Atom\Components\FieldError;
use Atom\Components\Alert;
use Atom\Components\AppShell;
use Atom\Components\Avatar;
use Atom\Components\Badge;
use Atom\Components\Breadcrumb;
use Atom\Components\Breadcrumbs;
use Atom\Components\Button;
use Atom\Components\ButtonGroup;
use Atom\Components\Card;
use Atom\Components\CheckField;
use Atom\Components\Column;
use Atom\Components\ControlGroup;
use Atom\Components\ComponentsStyles;
use Atom\Components\Dialog;
use Atom\Components\Details;
use Atom\Components\Divider;
use Atom\Components\DialogModel;
use Atom\Components\Drawer;
use Atom\Components\DrawerModel;
use Atom\Components\EmptyState;
use Atom\Components\Field;
use Atom\Components\FileField;
use Atom\Components\Form;
use Atom\Components\HiddenField;
use Atom\Components\FormRow;
use Atom\Components\FormSection;
use Atom\Components\Panel;
use Atom\Components\PageHeader;
use Atom\Components\Pagination;
use Atom\Components\PasswordField;
use Atom\Components\Progress;
use Atom\Components\RadioField;
use Atom\Components\SelectField;
use Atom\Components\Skeleton;
use Atom\Components\Spinner;
use Atom\Components\Sidebar;
use Atom\Components\SidebarGroup;
use Atom\Components\SidebarItem;
use Atom\Components\SidePanelModel;
use Atom\Components\SnackBar;
use Atom\Components\SplitView;
use Atom\Components\FormActions;
use Atom\Components\Inline;
use Atom\Components\Icon;
use Atom\View\Icons\IconRegistry;
use Atom\View\Icons\IconResolverInterface;
use Atom\Components\InputGroup;
use Atom\Components\Kbd;
use Atom\Components\ListComponent;
use Atom\Components\ListItem;
use Atom\Components\Stack;
use Atom\Components\Stats;
use Atom\Components\StatusDot;
use Atom\Components\SwitchField;
use Atom\Components\Tab;
use Atom\Components\Tabs;
use Atom\Components\TabsModel;
use Atom\Components\Table;
use Atom\Components\Tag;
use Atom\Components\TextArea;
use Atom\Components\TextAreaField;
use Atom\Components\TextField;
use Atom\Components\TextInput;
use Atom\Components\Toast;
use Atom\Components\ToastModel;
use Atom\Components\Toolbar;
use Atom\Components\ValidationSummary;
use Atom\Page\Page;
use Atom\Page\Uri;
use Atom\Router\MatchedRoute;
use Atom\Router\RouteEntry;
use Atom\Support\Paths;
use Atom\Validation\Rules\MaxLength;
use Atom\Validation\Rules\Required;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Component\ComponentView;
use Atom\View\Component\Fragment;
use Atom\Integration\View\InjectorComponentFactory;
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ViewRenderer;
use PHPUnit\Framework\TestCase;

final class ComponentViewTest extends TestCase
{
    public function testAssetComponentsRenderInsideAtomTemplate(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("ClientScripts", ClientScripts::class);
        $registry->register("ComponentsStyles", ComponentsStyles::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<head><ComponentsStyles /></head><body><ClientScripts morphdom /></body>')
        );

        $this->assertStringContainsString(
            '<link rel="stylesheet" href="/atom/components/resources/atom.css?v=45">',
            $html
        );
        $this->assertStringContainsString('<script src="/atom/client/resources/atom.js?v=' . Client::ATOM_VERSION . '"></script>', $html);
        $this->assertStringContainsString(
            '<script src="/atom/client/resources/morphdom.js?v=' . Client::MORPHDOM_VERSION . '"></script>',
            $html
        );
        $this->assertStringContainsString(
            '<script src="/atom/client/resources/atom-morphdom.js?v=' . Client::MORPHDOM_ADAPTER_VERSION . '"></script>',
            $html
        );
    }

    public function testRendersTemplateNextToComponentClass(): void
    {
        $component = new TemplateBackedComponent();
        $component->title = 'Hello <Atom>';
        $component->content = new Fragment(static fn(array $variables = []): string => "Content for " . $variables["name"]);

        $html = $component->render();

        $this->assertSame("<section><h1>Hello &lt;Atom&gt;</h1>Content for Ada</section>\n", $html);
    }

    public function testTemplateContextProvidesHelpers(): void
    {
        $component = new ContextBackedComponent();
        $component->title = 'Hello <Atom>';
        $component->content = new Fragment(static fn(): string => "Body");

        $html = $component->render();

        $this->assertSame('<article class="card is-active" data-id="42"><h1>Hello &lt;Atom&gt;</h1>Body</article>' . "\n", $html);
    }

    public function testComponentsValidationComponentsRenderPageErrors(): void
    {
        $page = new ValidationComponentPage();
        $page->title = "";
        $page->validate();

        $registry = new ComponentRegistry();
        $registry->register("FieldError", FieldError::class);
        $registry->register("ValidationSummary", ValidationSummary::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<FieldError name="title" data-field="title" /><ValidationSummary data-context="validation" />'),
            ["page" => $page]
        );

        $this->assertStringContainsString('<p id="title-error" class="invalid-feedback d-block" data-field="title">The field is required.</p>', $html);
        $this->assertStringContainsString('<div class="alert alert-danger mb-0" data-context="validation"><ul class="mb-0"><li>The field is required.</li></ul></div>', $html);
    }

    public function testComponentsValidationComponentsRenderNothingWithoutErrors(): void
    {
        $page = new ValidationComponentPage();

        $registry = new ComponentRegistry();
        $registry->register("FieldError", FieldError::class);
        $registry->register("ValidationSummary", ValidationSummary::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<FieldError name="title" /><ValidationSummary />'),
            ["page" => $page]
        );

        $this->assertSame("", $html);
    }

    public function testComponentsValidationSummaryCanFilterFieldsAndRenderTitle(): void
    {
        $page = new ValidationSummaryComponentPage();
        $page->validate();

        $registry = new ComponentRegistry();
        $registry->register("ValidationSummary", ValidationSummary::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<ValidationSummary title="Fix this form" only="title" />'),
            ["page" => $page]
        );

        $this->assertStringContainsString('<p class="alert-heading fw-semibold">Fix this form</p>', $html);
        $this->assertStringContainsString('<li>Title is required.</li>', $html);
        $this->assertStringNotContainsString('<li>Summary is required.</li>', $html);

        $empty = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<ValidationSummary only="missing" />'),
            ["page" => $page]
        );

        $this->assertSame("", $empty);
    }

    public function testComponentsInputComponentsBindPageValuesAndValidationState(): void
    {
        $page = new ValidationComponentPage();
        $page->title = "";
        $page->body = "Hello <Atom>";
        $page->validate();

        $registry = new ComponentRegistry();
        $registry->register("TextInput", TextInput::class);
        $registry->register("TextArea", TextArea::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<TextInput name="title" maxlength="120" /><TextArea name="body" rows="5" />'),
            ["page" => $page]
        );

        $this->assertStringContainsString(
            '<input type="text" id="title" name="title" class="form-control is-invalid" aria-invalid="true" aria-describedby="title-error" maxlength="120">',
            $html
        );
        $this->assertStringContainsString(
            '<textarea id="body" name="body" class="form-control" rows="5">Hello &lt;Atom&gt;</textarea>',
            $html
        );
    }

    public function testComponentsInputComponentsRenderWithoutExtraAttributes(): void
    {
        $page = new ValidationComponentPage();
        $page->title = "Atom";
        $page->body = "Body";

        $registry = new ComponentRegistry();
        $registry->register("TextInput", TextInput::class);
        $registry->register("TextArea", TextArea::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<TextInput name="title" /><TextArea name="body" />'),
            ["page" => $page]
        );

        $this->assertStringContainsString('<input type="text" id="title" name="title" value="Atom" class="form-control">', $html);
        $this->assertStringContainsString('<textarea id="body" name="body" class="form-control">Body</textarea>', $html);
    }

    public function testComponentsButtonComponentRendersButtonAndLink(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Button variant="primary">Primary</Button>' .
                '<Button variant="danger" class="compact" atom:action="delete(12)">Delete</Button>' .
                '<Button variant="success">Success</Button>' .
                '<Button variant="warning">Warning</Button>' .
                '<Button variant="info">Info</Button>' .
                '<Button shape="square" aria-label="Edit">E</Button>' .
                '<Button icon="fa-solid fa-plus" icon-right="fa-solid fa-arrow-right">Next</Button>' .
                '<Button disabled>Disabled</Button>' .
                '<Button loading variant="primary" icon="fa-solid fa-save">Saving</Button>' .
                '<Button href="/articles" disabled atom:navigate>Disabled link</Button>' .
                '<Button href="/articles" variant="ghost">Articles</Button>' .
                '<Button variant="link-danger" atom:action="askDelete(12)">Delete link</Button>'
            )
        );

        $this->assertStringContainsString('<button type="button" class="btn btn-primary" data-variant="primary">Primary</button>', $html);
        $this->assertStringContainsString(
            '<button type="button" class="btn btn-danger compact" data-variant="danger" atom:action="delete(12)">Delete</button>',
            $html
        );
        $this->assertStringContainsString('<button type="button" class="btn btn-success" data-variant="success">Success</button>', $html);
        $this->assertStringContainsString('<button type="button" class="btn btn-warning" data-variant="warning">Warning</button>', $html);
        $this->assertStringContainsString('<button type="button" class="btn btn-info" data-variant="info">Info</button>', $html);
        $this->assertStringContainsString('<button type="button" class="btn btn-icon btn-square" data-shape="square" aria-label="Edit">E</button>', $html);
        $this->assertStringContainsString(
            '<button type="button" class="btn"><span class="atom-icon icon"><i class="fa-solid fa-plus" aria-hidden="true"></i></span>Next<span class="atom-icon icon"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></button>',
            $html
        );
        $this->assertStringContainsString('<button type="button" class="btn" disabled>Disabled</button>', $html);
        $this->assertStringContainsString(
            '<button type="button" class="btn btn-primary" data-variant="primary" data-loading="true" disabled aria-busy="true"><span class="atom-button__spinner" aria-hidden="true"></span>Saving</button>',
            $html
        );
        $this->assertStringContainsString(
            '<a class="btn disabled" aria-disabled="true" tabindex="-1" atom:navigate>Disabled link</a>',
            $html
        );
        $this->assertStringContainsString(
            '<a href="/articles" class="btn btn-ghost-secondary" data-variant="ghost">Articles</a>',
            $html
        );
        $this->assertStringContainsString(
            '<button type="button" class="btn btn-link link-danger" data-variant="link-danger" atom:action="askDelete(12)">Delete link</button>',
            $html
        );
    }

    public function testSubmitActionSuppliesNativeButtonValueUnlessExplicitlySet(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Button", Button::class);
        $html = (new ViewRenderer(components: $registry))->render((new ViewParser())->parse(
            '<Button type="submit" atom:action="edit(12)">Edit</Button>' .
            '<Button type="submit" atom:action="save" name="intent" value="draft">Draft</Button>'
        ));

        self::assertStringContainsString('name="_action" value="edit(12)"', $html);
        self::assertStringContainsString('name="intent" value="draft"', $html);
        self::assertSame(1, substr_count($html, 'name="_action"'));
    }

    public function testComponentsButtonGroupRendersJoinedButtons(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Button", Button::class);
        $registry->register("ButtonGroup", ButtonGroup::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<ButtonGroup aria-label="View mode">' .
                '<Button icon="fa-solid fa-list">List</Button>' .
                '<Button icon="fa-solid fa-table-cells">Table</Button>' .
                '</ButtonGroup>' .
                '<ButtonGroup orientation="vertical"><Button>Top</Button><Button>Bottom</Button></ButtonGroup>'
            )
        );

        $this->assertStringContainsString('<div class="btn-group" role="group" aria-label="View mode">', $html);
        $this->assertStringContainsString('<button type="button" class="btn"><span class="atom-icon icon"><i class="fa-solid fa-list" aria-hidden="true"></i></span>List</button>', $html);
        $this->assertStringContainsString('<button type="button" class="btn"><span class="atom-icon icon"><i class="fa-solid fa-table-cells" aria-hidden="true"></i></span>Table</button>', $html);
        $this->assertStringContainsString('<div class="btn-group-vertical" role="group"><button type="button" class="btn">Top</button><button type="button" class="btn">Bottom</button></div>', $html);
    }

    public function testComponentsAlertComponentRendersEscapedContent(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Alert", Alert::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Alert variant="danger" icon="fa-solid fa-triangle-exclamation" text="Careful &lt;Atom&gt;" />')
        );

        $this->assertStringContainsString(
            '<div class="alert alert-danger" data-variant="danger" data-appearance="soft" role="status"><span class="atom-alert__icon"><span class="atom-icon icon text-danger-emphasis" data-variant="danger"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>',
            $html
        );
        $this->assertStringContainsString(
            '<div class="atom-alert__content"><div class="atom-alert__body">Careful &lt;Atom&gt;</div></div></div>',
            $html
        );
    }

    public function testComponentsAlertComponentRendersTitleDescriptionAndActions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Alert", Alert::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Alert title="Saved" description="Article was published." variant="success" appearance="outline" size="lg" icon="fa-solid fa-check">' .
                '<Alert.Actions><Button size="sm">Undo</Button></Alert.Actions>' .
                '</Alert>'
            )
        );

        $this->assertStringContainsString(
            '<div class="alert alert-success" data-variant="success" data-appearance="outline" data-size="lg" role="status">',
            $html
        );
        $this->assertStringContainsString('<span class="atom-alert__icon"><span class="atom-icon icon text-success-emphasis" data-variant="success"><i class="fa-solid fa-check" aria-hidden="true"></i></span></span>', $html);
        $this->assertStringContainsString('<strong class="atom-alert__title alert-heading">Saved</strong>', $html);
        $this->assertStringContainsString('<p class="atom-alert__description">Article was published.</p>', $html);
        $this->assertStringContainsString('<div class="atom-alert__actions"><button type="button" class="btn btn-sm" data-size="sm">Undo</button></div>', $html);
    }

    public function testComponentsBadgeComponentRendersVariantAndContent(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Badge", Badge::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Badge variant="danger" class="compact" data-context="editorial">Draft</Badge><Badge variant="success" appearance="soft">Live</Badge>')
        );

        $this->assertStringContainsString(
            '<span class="badge bg-transparent text-danger-emphasis compact" data-context="editorial">Draft</span>',
            $html
        );
        $this->assertStringContainsString(
            '<span class="badge bg-success-subtle text-success-emphasis">Live</span>',
            $html
        );
    }

    public function testComponentsBadgeCssUsesCompactDaisyLikeRhythm(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/badge.css");

        $this->assertIsString($css);
        $this->assertStringContainsString("justify-content: center;", $css);
        $this->assertStringContainsString("height: 1.5rem;", $css);
        $this->assertStringContainsString("padding: 0 calc(0.75rem - 1px);", $css);
        $this->assertStringContainsString("font-size: 0.875rem;", $css);
        $this->assertStringContainsString("font-weight: 500;", $css);
        $this->assertStringContainsString('.atom-badge[data-size="xs"]', $css);
        $this->assertStringContainsString('.atom-badge[data-size="xl"]', $css);
        $this->assertStringContainsString('.atom-badge[data-appearance="soft"]', $css);
        $this->assertStringContainsString('.atom-badge[data-appearance="solid"]', $css);
    }

    public function testComponentsPrimitiveComponentsRenderContentAndAccessibleDefaults(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Avatar", Avatar::class);
        $registry->register("Details", Details::class);
        $registry->register("Divider", Divider::class);
        $registry->register("Kbd", Kbd::class);
        $registry->register("StatusDot", StatusDot::class);
        $registry->register("Tag", Tag::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Avatar name="Ada Lovelace" size="lg" data-context="author" />' .
                '<Avatar src="/ada.jpg" name="Ada Lovelace" shape="square" />' .
                '<StatusDot variant="success" label="Online" />' .
                '<StatusDot />' .
                '<Tag variant="primary">Framework</Tag>' .
                '<Kbd size="sm">Ctrl</Kbd>' .
                '<Divider>or</Divider>' .
                '<Details summary="Advanced options" open><p>Optional settings.</p></Details>'
            )
        );

        $this->assertStringContainsString('<span class="avatar overflow-hidden avatar-lg avatar-rounded" role="img" aria-label="Ada Lovelace" data-context="author"><span>AL</span></span>', $html);
        $this->assertStringContainsString('<span class="avatar overflow-hidden avatar-square"><img class="w-100 h-100 object-fit-cover" src="/ada.jpg" alt="Ada Lovelace"></span>', $html);
        $this->assertStringContainsString('<span class="status-dot bg-success" role="img" aria-label="Online"></span>', $html);
        $this->assertStringContainsString('<span class="status-dot" aria-hidden="true"></span>', $html);
        $this->assertStringContainsString('<span class="tag bg-primary-subtle text-primary-emphasis">Framework</span>', $html);
        $this->assertStringContainsString('<kbd class="small">Ctrl</kbd>', $html);
        $this->assertStringContainsString('<div class="hr-text my-0" role="separator" aria-orientation="horizontal">or</div>', $html);
        $this->assertStringContainsString('<details class="card d-block" open><summary class="atom-disclosure-summary px-3 py-2 fw-semibold cursor-pointer">Advanced options</summary><div class="card-body border-top"><p>Optional settings.</p></div></details>', $html);
    }

    public function testComponentsPrimitiveCssDefinesVariantsSizesAndFocusState(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/primitives.css");
        $entry = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/atom.css");

        $this->assertIsString($css);
        $this->assertIsString($entry);
        $this->assertStringContainsString('.atom-divider[data-orientation="vertical"]', $css);
        $this->assertStringContainsString('.atom-avatar[data-size="xl"]', $css);
        $this->assertStringContainsString('.atom-status-dot[data-variant="success"]', $css);
        $this->assertStringContainsString('.atom-tag[data-variant="danger"]', $css);
        $this->assertStringContainsString('.atom-kbd[data-size="lg"]', $css);
        $this->assertStringContainsString('.atom-details__summary:focus-visible', $css);
        $this->assertStringContainsString('@import url("./css/primitives.css");', $entry);
    }

    public function testComponentsPanelComponentRendersTitleAndBody(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Panel", Panel::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Panel title="Stats"><p>Hello</p></Panel>')
        );

        $this->assertStringContainsString('<section class="card">', $html);
        $this->assertStringContainsString('<header class="card-header align-items-start flex-wrap gap-2"><div><h2 class="card-title mb-0">Stats</h2></div></header>', $html);
        $this->assertStringContainsString('<div class="card-body"><p>Hello</p></div>', $html);
    }

    public function testComponentsTableCollectsColumnChildren(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Badge", Badge::class);
        $registry->register("Button", Button::class);
        $registry->register("Table", Table::class);
        $registry->register("Column", Column::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Table :items="$users" as="user" data-context="users" sort="name" direction="asc" sortAction="setSort(\'{sort}\', \'{direction}\')">' .
                '<Column label="Name" field="name" sort data-field="name" />' .
                '<Column label="Role"><Badge>{{ $user["role"] }}</Badge></Column>' .
                '<Column label="Actions"><Column.Actions><Button size="sm" atom:action="edit({{ $row[\'id\'] }})">Edit</Button></Column.Actions></Column>' .
                '</Table>'
            ),
            ["users" => [
                ["id" => 1, "name" => "Ada", "role" => "Admin"],
                ["id" => 2, "name" => "Linus", "role" => "User"],
            ]]
        );

        $this->assertStringContainsString('<table class="table table-vcenter mb-0" data-context="users">', $html);
        $this->assertStringContainsString('<th aria-sort="ascending"><button type="button" class="atom-table__sort" atom:action="setSort(\'name\', \'desc\')"><span>Name</span><span class="atom-table__sort-indicator" data-direction="asc" aria-hidden="true"></span></button></th>', $html);
        $this->assertStringContainsString('<th class="text-end w-1 text-nowrap">Actions</th>', $html);
        $this->assertStringContainsString('<td data-field="name">Ada</td>', $html);
        $this->assertStringContainsString('<td><span class="badge bg-transparent text-primary-emphasis">Admin</span></td>', $html);
        $this->assertStringContainsString('<td class="text-end w-1 text-nowrap"><div class="atom-table__actions"><button type="button" class="btn btn-sm" data-size="sm" atom:action="edit(1)">Edit</button></div></td>', $html);
        $this->assertStringContainsString('<td data-field="name">Linus</td>', $html);
    }

    public function testComponentsTableRendersEmptyAndPaginationFragmentsWithSourceContext(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("EmptyState", EmptyState::class);
        $registry->register("Pagination", Pagination::class);
        $registry->register("Table", Table::class);
        $registry->register("Column", Column::class);

        $source = PagedCollection::fromPage([], 10, 2, 5);
        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Table :items="$source">' .
                '<Column label="Name" field="name" />' .
                '<Table.Toolbar><span>Total {{ $total }}</span></Table.Toolbar>' .
                '<Table.Empty><EmptyState title="No users" description="Try another filter." /></Table.Empty>' .
                '<Table.Summary>Showing {{ $from }}-{{ $to }} of {{ $total }} on page {{ $currentPage }} with {{ $pageSize }} per page.</Table.Summary>' .
                '<Table.Pagination><Pagination action="setPage({page})" /></Table.Pagination>' .
                '</Table>'
            ),
            ["source" => $source]
        );

        $this->assertStringContainsString('<div class="atom-table-stack">', $html);
        $this->assertStringContainsString('<div class="atom-table__toolbar"><span>Total 10</span></div>', $html);
        $this->assertStringContainsString('<td class="atom-table__empty" colspan="1"><section class="empty">', $html);
        $this->assertStringContainsString('<h2 class="empty-title">No users</h2>', $html);
        $this->assertStringContainsString('<div class="atom-table__footer">', $html);
        $this->assertStringContainsString('<div class="atom-table__summary">Showing 6-10 of 10 on page 2 with 5 per page.</div>', $html);
        $this->assertStringContainsString('<button class="page-link" aria-current="page" type="button" atom:action="setPage(2)">2</button>', $html);
    }

    public function testComponentsTableHidesSummaryAndPaginationWhenSourceIsEmpty(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("EmptyState", EmptyState::class);
        $registry->register("Pagination", Pagination::class);
        $registry->register("Table", Table::class);
        $registry->register("Column", Column::class);

        $source = PagedCollection::fromPage([], 0, 1, 5);
        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Table :items="$source">' .
                '<Column label="Name" field="name" />' .
                '<Table.Empty><EmptyState title="No users" /></Table.Empty>' .
                '<Table.Summary>Showing {{ $from }}-{{ $to }} of {{ $total }}.</Table.Summary>' .
                '<Table.Pagination><Pagination action="setPage({page})" /></Table.Pagination>' .
                '</Table>'
            ),
            ["source" => $source]
        );

        $this->assertStringContainsString('<th>Name</th>', $html);
        $this->assertStringContainsString('<td class="atom-table__empty" colspan="1"><section class="empty">', $html);
        $this->assertStringNotContainsString('<div class="atom-table__footer">', $html);
        $this->assertStringNotContainsString('<div class="atom-table__summary">', $html);
        $this->assertStringNotContainsString('<ul class="pagination flex-wrap mb-0"', $html);
    }

    public function testPaginationBuildsPageUrlsUsingTableSourceAndUriState(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Pagination", Pagination::class);
        $registry->register("Table", Table::class);
        $registry->register("Column", Column::class);

        $page = new class extends Page {
            #[Uri("q")]
            public string $search = "";
            #[Uri("imagepage")]
            public int $imagePage = 1;
            #[Uri]
            public int $selection = 0;
        };
        $page->search = "cake & tea";
        $page->selection = 42;
        $page->useUriRoute(new MatchedRoute(
            RouteEntry::get("/catalog/{category}", static fn() => null),
            ["category" => "tea & cake"],
        ));
        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Table :items="$items"><Column label="Name" field="name" />' .
                '<Table.Pagination><Pagination query-key="imagePage" :uri-overrides="[\'selection\' => null]" navigate /></Table.Pagination>' .
                '</Table>'
            ),
            ["page" => $page, "items" => PagedCollection::fromPage([(object) ["name" => "Tea"]], 3, 2, 1)]
        );

        $base = '/catalog/tea%20%26%20cake?q=cake%20%26%20tea';
        self::assertStringContainsString('href="' . $base . '" atom:navigate>Previous</a>', $html);
        self::assertStringContainsString('aria-current="page" href="' . $base . '&amp;imagepage=2" atom:navigate>2</a>', $html);
        self::assertStringContainsString('href="' . $base . '&amp;imagepage=3" atom:navigate>Next</a>', $html);
        self::assertStringNotContainsString('selection=', $html);
    }

    public function testComponentsLayoutComponentsRenderContentAndOptions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Stack", Stack::class);
        $registry->register("Inline", Inline::class);
        $registry->register("Toolbar", Toolbar::class);
        $registry->register("Button", Button::class);
        $registry->register("ButtonGroup", ButtonGroup::class);
        $registry->register("FormActions", FormActions::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Stack gap="sm"><p>A</p></Stack>' .
                '<Inline gap="lg" align="center" justify="between"><span>B</span></Inline>' .
                '<Toolbar gap="sm" justify="end" appearance="flat"><button>Filter</button></Toolbar>' .
                '<Toolbar><Toolbar.Start><input class="atom-input"></Toolbar.Start><Toolbar.End><ButtonGroup><Button>A</Button><Button>B</Button></ButtonGroup></Toolbar.End></Toolbar>' .
                '<FormActions align="end"><button>Save</button></FormActions>'
            )
        );

        $this->assertStringContainsString('<div class="d-grid gap-2"><p>A</p></div>', $html);
        $this->assertStringContainsString(
            '<div class="d-flex flex-wrap gap-4 align-items-center justify-content-between"><span>B</span></div>',
            $html
        );
        $this->assertStringContainsString(
            '<div class="atom-toolbar btn-toolbar gap-2 align-items-center justify-content-end" data-appearance="flat"><button>Filter</button></div>',
            $html
        );
        $this->assertStringContainsString(
            '<div class="atom-toolbar btn-toolbar gap-3 align-items-center justify-content-between"><div class="atom-toolbar__section atom-toolbar__section--start"><input class="atom-input" /></div><div class="atom-toolbar__section atom-toolbar__section--end"><div class="btn-group" role="group"><button type="button" class="btn">A</button><button type="button" class="btn">B</button></div></div></div>',
            $html
        );
        $this->assertStringContainsString(
            '<div class="d-flex flex-wrap align-items-center gap-3 justify-content-end"><button>Save</button></div>',
            $html
        );
    }

    public function testComponentsControlGroupAlignsControlsWithFieldLabels(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Button", Button::class);
        $registry->register("ControlGroup", ControlGroup::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<ControlGroup><Button>Filter</Button></ControlGroup>' .
                '<ControlGroup label="Actions"><Button>Save</Button></ControlGroup>' .
                '<ControlGroup spacer="0"><Button>Plain</Button></ControlGroup>'
            )
        );

        $this->assertStringContainsString('<div class="atom-control-group d-flex flex-column"><span class="form-label atom-control-group__label" aria-hidden="true">&nbsp;</span><div class="atom-control-group__controls"><button type="button" class="btn">Filter</button></div></div>', $html);
        $this->assertStringContainsString('<div class="atom-control-group d-flex flex-column"><span class="form-label atom-control-group__label">Actions</span><div class="atom-control-group__controls"><button type="button" class="btn">Save</button></div></div>', $html);
        $this->assertStringContainsString('<div class="atom-control-group d-flex flex-column"><div class="atom-control-group__controls"><button type="button" class="btn">Plain</button></div></div>', $html);
    }

    public function testComponentsSplitViewRendersOptionalSidePane(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("SplitView", SplitView::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<SplitView :showSide="$editing" sideWidth="420px">' .
                '<table><tbody><tr><td>Article</td></tr></tbody></table>' .
                '<SplitView.Side><form>Edit</form></SplitView.Side>' .
                '</SplitView>'
            ),
            ["editing" => true]
        );

        $this->assertStringContainsString('<div class="atom-split-view d-grid gap-3 has-side" style="--atom-split-side-width: 420px;">', $html);
        $this->assertStringContainsString('<div class="atom-split-view__main"><table><tbody><tr><td>Article</td></tr></tbody></table></div>', $html);
        $this->assertStringContainsString('<aside class="atom-split-view__side"><form>Edit</form></aside>', $html);

        $closed = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<SplitView :showSide="$editing">' .
                '<p>Main</p>' .
                '<SplitView.Side><p>Side</p></SplitView.Side>' .
                '</SplitView>'
            ),
            ["editing" => false]
        );

        $this->assertStringContainsString('<div class="atom-split-view d-grid gap-3" style="--atom-split-side-width: 380px;">', $closed);
        $this->assertStringContainsString('<div class="atom-split-view__main"><p>Main</p></div>', $closed);
        $this->assertStringNotContainsString('atom-split-view__side', $closed);
    }

    public function testComponentsSplitViewCanBindSidePanelModel(): void
    {
        $model = new SidePanelModel();
        $model->open(12);

        $registry = new ComponentRegistry();
        $registry->register("SplitView", SplitView::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<SplitView :model="$editor">' .
                '<p>Main</p>' .
                '<SplitView.Side><form>Edit {{ $editor->value }}</form></SplitView.Side>' .
                '</SplitView>'
            ),
            ["editor" => $model]
        );

        $this->assertStringContainsString('<div class="atom-split-view d-grid gap-3 has-side" style="--atom-split-side-width: 380px;">', $html);
        $this->assertStringContainsString('<aside class="atom-split-view__side"><form>Edit 12</form></aside>', $html);

        $model->close();
        $closed = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<SplitView :model="$editor"><p>Main</p><SplitView.Side><p>Side</p></SplitView.Side></SplitView>'
            ),
            ["editor" => $model]
        );

        $this->assertStringContainsString('<div class="atom-split-view d-grid gap-3" style="--atom-split-side-width: 380px;">', $closed);
        $this->assertStringNotContainsString('atom-split-view__side', $closed);
    }

    public function testComponentsAppShellRendersNavbarAndLabeledSidebar(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("AppShell", AppShell::class);
        $registry->register("Navbar", \Atom\Components\Navbar::class);
        $registry->register("Sidebar", Sidebar::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<AppShell><AppShell.Navbar><Navbar label="Workspace" data-test="navbar">' .
                '<Navbar.Brand><a href="/">Support Desk</a></Navbar.Brand>Inbox' .
                '<Navbar.Actions><button>Account</button></Navbar.Actions></Navbar></AppShell.Navbar>' .
                '<AppShell.Sidebar><Sidebar label="Queues"><a href="/open">Open</a></Sidebar></AppShell.Sidebar>' .
                '<p>Tickets</p></AppShell>'
            )
        );

        $this->assertStringContainsString('aria-label="Workspace" data-test="navbar"', $html);
        $this->assertStringContainsString('<div class="navbar-brand d-flex flex-wrap align-items-center gap-2 m-0"><a href="/">Support Desk</a></div>', $html);
        $this->assertStringContainsString('<div class="d-flex flex-wrap align-items-center flex-grow-1 gap-2 text-secondary">Inbox</div>', $html);
        $this->assertStringContainsString('<div class="atom-navbar__actions d-flex flex-wrap align-items-center gap-2"><button>Account</button></div>', $html);
        $this->assertStringContainsString('aria-label="Queues"', $html);
        $this->assertLessThan(strpos($html, 'atom-app-shell__sidebar'), strpos($html, 'atom-app-shell__navbar'));
        $this->assertStringContainsString('<main class="atom-app-shell__main"><p>Tickets</p></main>', $html);
    }

    public function testComponentsAppShellAndSidebarRenderNavigationSlots(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("AppShell", AppShell::class);
        $registry->register("Sidebar", Sidebar::class);
        $registry->register("SidebarGroup", SidebarGroup::class);
        $registry->register("SidebarItem", SidebarItem::class);
        $registry->register("Icon", Icon::class);
        $registry->register("Badge", Badge::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<AppShell title="Dashboard" data-context="admin-layout">' .
                '<AppShell.Sidebar>' .
                '<Sidebar brand="Atom Admin" href="/" current="/articles" data-context="admin">' .
                '<SidebarGroup label="Content">' .
                '<SidebarItem href="/articles" icon="fa-solid fa-file">Articles</SidebarItem>' .
                '<SidebarItem href="/comments" data-section="comments">Comments</SidebarItem>' .
                '</SidebarGroup>' .
                '<Sidebar.Footer><Badge variant="success">Online</Badge></Sidebar.Footer>' .
                '</Sidebar>' .
                '</AppShell.Sidebar>' .
                '<p>Main</p>' .
                '</AppShell>'
            )
        );

        $this->assertStringContainsString('<div class="atom-app-shell card" data-context="admin-layout">', $html);
        $this->assertStringContainsString('<aside class="atom-app-shell__sidebar"><section class="d-flex flex-column h-100" data-context="admin">', $html);
        $this->assertStringContainsString('<a href="/" class="link-primary">Atom Admin</a>', $html);
        $this->assertStringContainsString('<div class="px-2 text-secondary text-uppercase small fw-semibold">Content</div>', $html);
        $this->assertStringContainsString('<a href="/articles" class="nav-link d-flex align-items-center gap-2 active" aria-current="page">', $html);
        $this->assertStringContainsString('<a href="/comments" class="nav-link d-flex align-items-center gap-2" data-section="comments"><span class="atom-sidebar-item__label">Comments</span></a>', $html);
        $this->assertStringContainsString('<span class="atom-sidebar-item__icon"><span class="atom-icon icon"><i class="fa-solid fa-file" aria-hidden="true"></i></span></span>', $html);
        $this->assertStringContainsString('<footer class="border-top p-2"><span class="badge bg-transparent text-success-emphasis">Online</span></footer>', $html);
        $this->assertStringContainsString('<header class="atom-app-shell__header"><h1 class="page-title">Dashboard</h1></header>', $html);
        $this->assertStringContainsString('<main class="atom-app-shell__main"><p>Main</p></main>', $html);
    }

    public function testComponentsSidebarCanUseAutoCurrentPathFromContext(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Sidebar", Sidebar::class);
        $registry->register("SidebarGroup", SidebarGroup::class);
        $registry->register("SidebarItem", SidebarItem::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Sidebar current="auto">' .
                '<SidebarGroup><SidebarItem href="/articles">Articles</SidebarItem><SidebarItem href="/comments">Comments</SidebarItem></SidebarGroup>' .
                '</Sidebar>'
            ),
            ["currentPath" => "/comments"]
        );

        $this->assertStringContainsString('<a href="/articles" class="nav-link d-flex align-items-center gap-2"><span class="atom-sidebar-item__label">Articles</span></a>', $html);
        $this->assertStringContainsString('<a href="/comments" class="nav-link d-flex align-items-center gap-2 active" aria-current="page"><span class="atom-sidebar-item__label">Comments</span></a>', $html);
    }

    public function testComponentsSidebarItemCanUsePrefixMatch(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Sidebar", Sidebar::class);
        $registry->register("SidebarItem", SidebarItem::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Sidebar current="/articles/12/edit">' .
                '<SidebarItem href="/articles" match="prefix">Articles</SidebarItem>' .
                '<SidebarItem href="/articles-old" match="prefix">Old articles</SidebarItem>' .
                '<SidebarItem href="/articles/12">Article detail</SidebarItem>' .
                '</Sidebar>'
            )
        );

        $this->assertStringContainsString('<a href="/articles" class="nav-link d-flex align-items-center gap-2 active" aria-current="page"><span class="atom-sidebar-item__label">Articles</span></a>', $html);
        $this->assertStringContainsString('<a href="/articles-old" class="nav-link d-flex align-items-center gap-2"><span class="atom-sidebar-item__label">Old articles</span></a>', $html);
        $this->assertStringContainsString('<a href="/articles/12" class="nav-link d-flex align-items-center gap-2"><span class="atom-sidebar-item__label">Article detail</span></a>', $html);
    }

    public function testComponentsPageHeaderAndEmptyStateRenderNamedActions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("PageHeader", PageHeader::class);
        $registry->register("EmptyState", EmptyState::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<PageHeader title="Articles" description="Manage blog content">' .
                '<PageHeader.Actions><Button>New article</Button></PageHeader.Actions>' .
                '</PageHeader>' .
                '<EmptyState title="No articles" data-context="articles" description="Create the first article.">' .
                '<EmptyState.Actions><Button>New article</Button></EmptyState.Actions>' .
                '</EmptyState>'
            )
        );

        $this->assertStringContainsString('<header class="page-header m-0">', $html);
        $this->assertStringContainsString('<h1 class="page-title">Articles</h1>', $html);
        $this->assertStringContainsString('<div class="col-auto ms-auto atom-page-header__actions"><button type="button" class="btn">New article</button></div>', $html);
        $this->assertStringContainsString('<section class="empty" data-context="articles">', $html);
        $this->assertStringContainsString('<h2 class="empty-title">No articles</h2>', $html);
        $this->assertStringContainsString('<div class="empty-action d-flex flex-wrap justify-content-center gap-2"><button type="button" class="btn">New article</button></div>', $html);
    }

    public function testComponentsPanelAndCardRenderSurfaceFragments(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Panel", Panel::class);
        $registry->register("Card", Card::class);
        $registry->register("Button", Button::class);
        $registry->register("Table", Table::class);
        $registry->register("Column", Column::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Panel title="Article settings" description="Publishing options">' .
                '<Panel.Actions><Button size="sm">Preview</Button></Panel.Actions>' .
                '<p>Panel body</p>' .
                '<Panel.Footer><Button>Save</Button></Panel.Footer>' .
                '</Panel>' .
                '<Panel title="Recent" padding="none" data-context="recent"><Table :items="$items"><Column label="Title" field="title" /></Table></Panel>' .
                '<Card title="Drafts" description="12 waiting" href="/drafts" data-context="drafts">' .
                '<p>Card body</p>' .
                '<Card.Actions><Button size="sm">Open</Button></Card.Actions>' .
                '</Card>'
            ),
            ["items" => [["title" => "Building Atom"]]]
        );

        $this->assertStringContainsString('<section class="card">', $html);
        $this->assertStringContainsString('<p class="text-secondary mb-0">Publishing options</p>', $html);
        $this->assertStringContainsString('<div class="ms-auto d-flex flex-wrap align-items-center gap-2"><button type="button" class="btn btn-sm" data-size="sm">Preview</button></div>', $html);
        $this->assertStringContainsString('<footer class="card-footer d-flex flex-wrap justify-content-end gap-2"><button type="button" class="btn">Save</button></footer>', $html);
        $this->assertStringContainsString('<section class="card" data-context="recent">', $html);
        $this->assertStringContainsString('<div class="card-body p-0 atom-panel-flush"><div class="atom-table-wrap table-responsive">', $html);
        $this->assertStringContainsString('<article class="card" data-context="drafts">', $html);
        $this->assertStringContainsString('<h3 class="card-title mb-0"><a href="/drafts" class="link-primary">Drafts</a></h3>', $html);
        $this->assertStringContainsString('<footer class="card-footer d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm" data-size="sm">Open</button></footer>', $html);
    }

    public function testComponentsStatsRenderValueTrendHrefAndIcon(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Stats", Stats::class);
        $registry->register("Icon", Icon::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                "<Stats label=\"Published\" value=\"48\" description=\"Live articles\" trend=\"+4 this week\" href=\"/articles\" data-context=\"published\">\n" .
                "    <Stats.Icon><Icon variant=\"success\">A</Icon></Stats.Icon>\n" .
                "</Stats>"
            )
        );

        $this->assertStringContainsString('<a href="/articles" class="card text-reset text-decoration-none" data-context="published">', $html);
        $this->assertStringContainsString('<div class="subheader">Published</div>', $html);
        $this->assertStringContainsString('<div class="h1 mb-0">48</div>', $html);
        $this->assertStringContainsString('<span>Live articles</span>', $html);
        $this->assertStringContainsString('<span class="text-success-emphasis fw-semibold">+4 this week</span>', $html);
        $this->assertStringContainsString('<div class="flex-shrink-0"><span class="atom-icon icon text-success-emphasis" data-variant="success">A</span></div>', $html);
    }

    public function testComponentsStatsCanRenderIconAttribute(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Stats", Stats::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Stats label="Views" value="12k" icon="fa-solid fa-chart-line" />')
        );

        $this->assertStringContainsString(
            '<div class="flex-shrink-0"><span class="atom-icon icon"><i class="fa-solid fa-chart-line" aria-hidden="true"></i></span></div>',
            $html
        );
    }

    public function testComponentsToastRendersWhenShownWithActions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Toast", Toast::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Toast :show="$show" data-context="saved" variant="success" position="bottom-end" title="Saved" description="Article updated.">' .
                '<Toast.Actions><Button size="sm" variant="ghost">Dismiss</Button></Toast.Actions>' .
                '</Toast>'
            ),
            ["show" => true]
        );

        $this->assertStringContainsString('<div class="atom-toast-region" data-position="bottom-end" atom:transition>', $html);
        $this->assertStringContainsString('<div class="atom-toast toast show w-100 d-flex flex-wrap align-items-start bg-success-subtle text-success-emphasis" role="status" data-context="saved">', $html);
        $this->assertStringContainsString('<strong class="d-block fw-bold">Saved</strong>', $html);
        $this->assertStringContainsString('<p class="mb-0 text-reset">Article updated.</p>', $html);
        $this->assertStringContainsString('<div class="atom-toast__actions d-flex flex-wrap align-items-center gap-2 p-2 ms-auto"><button type="button" class="btn btn-ghost-secondary btn-sm" data-variant="ghost" data-size="sm">Dismiss</button></div>', $html);

        $closed = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Toast :show="$show" title="Closed" />'),
            ["show" => false]
        );

        $this->assertSame("", $closed);
    }

    public function testComponentsToastCanBindPageFlashAutomatically(): void
    {
        $page = new ValidationComponentPage();
        $page->flash("Article was saved.", "success", "Saved");

        $registry = new ComponentRegistry();
        $registry->register("Toast", Toast::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Toast><Toast.Actions><Button size="sm" variant="ghost" atom:action="clearFlash">Dismiss</Button></Toast.Actions></Toast>'
            ),
            ["page" => $page]
        );

        $this->assertStringContainsString('<div class="atom-toast toast show w-100 d-flex flex-wrap align-items-start bg-success-subtle text-success-emphasis" role="status">', $html);
        $this->assertStringContainsString('<strong class="d-block fw-bold">Saved</strong>', $html);
        $this->assertStringContainsString('<p class="mb-0 text-reset">Article was saved.</p>', $html);
        $this->assertStringContainsString('atom:action="clearFlash"', $html);

        $empty = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Toast />'),
            ["page" => new ValidationComponentPage()]
        );

        $this->assertSame("", $empty);
    }

    public function testComponentsToastCanBindToastModel(): void
    {
        $model = new ToastModel();
        $model->open("Article was saved.", "success", "Saved");

        $registry = new ComponentRegistry();
        $registry->register("Toast", Toast::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Toast :model="$toast"><Toast.Actions><Button size="sm" variant="ghost" atom:action="toast.close()">Dismiss</Button></Toast.Actions></Toast>'
            ),
            ["toast" => $model]
        );

        $this->assertStringContainsString('<div class="atom-toast toast show w-100 d-flex flex-wrap align-items-start bg-success-subtle text-success-emphasis" role="status">', $html);
        $this->assertStringContainsString('<strong class="d-block fw-bold">Saved</strong>', $html);
        $this->assertStringContainsString('<p class="mb-0 text-reset">Article was saved.</p>', $html);
        $this->assertStringContainsString('atom:action="toast.close()"', $html);

        $model->close();
        $empty = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Toast :model="$toast" />'),
            ["toast" => $model]
        );

        $this->assertSame("", $empty);
    }

    public function testComponentsSnackBarRendersMessageAndActions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("SnackBar", SnackBar::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<SnackBar :show="$show" data-context="deleted" variant="danger" position="bottom-end" text="Article deleted.">' .
                '<SnackBar.Actions><Button size="sm" variant="ghost">Undo</Button></SnackBar.Actions>' .
                '</SnackBar>'
            ),
            ["show" => true]
        );

        $this->assertStringContainsString('<div class="atom-snackbar-region" data-position="bottom-end" atom:transition>', $html);
        $this->assertStringContainsString('<div class="atom-snackbar toast show w-100 d-flex align-items-center justify-content-between bg-danger text-danger-fg" role="status" data-context="deleted">', $html);
        $this->assertStringContainsString('<div class="toast-body">Article deleted.</div>', $html);
        $this->assertStringContainsString('<div class="atom-snackbar__actions d-flex flex-wrap align-items-center gap-2 p-2"><button type="button" class="btn btn-ghost-secondary btn-sm" data-variant="ghost" data-size="sm">Undo</button></div>', $html);

        $closed = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<SnackBar :show="$show" text="Closed" />'),
            ["show" => false]
        );

        $this->assertSame("", $closed);
    }

    public function testComponentsSnackBarCanBindPageFlashAutomatically(): void
    {
        $page = new ValidationComponentPage();
        $page->flash("Article was deleted.", "danger", "Deleted");

        $registry = new ComponentRegistry();
        $registry->register("SnackBar", SnackBar::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<SnackBar><SnackBar.Actions><Button size="sm" variant="ghost" atom:action="clearFlash">Dismiss</Button></SnackBar.Actions></SnackBar>'
            ),
            ["page" => $page]
        );

        $this->assertStringContainsString('<div class="atom-snackbar toast show w-100 d-flex align-items-center justify-content-between bg-danger text-danger-fg" role="status">', $html);
        $this->assertStringContainsString('<div class="toast-body">Article was deleted.</div>', $html);
        $this->assertStringContainsString('atom:action="clearFlash"', $html);

        $empty = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<SnackBar />'),
            ["page" => new ValidationComponentPage()]
        );

        $this->assertSame("", $empty);
    }

    public function testComponentsAlertCssDefinesToastAndSnackBarSurfaces(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/alert.css");

        $this->assertIsString($css);
        $this->assertStringContainsString("--atom-alert-color: var(--atom-color-base-content);", $css);
        $this->assertStringContainsString("--atom-alert-bg: var(--atom-color-base-200);", $css);
        $this->assertStringContainsString("--atom-alert-soft-fg: var(--atom-color-text);", $css);
        $this->assertStringContainsString("border-radius: var(--atom-radius-box);", $css);
        $this->assertStringContainsString("justify-content: flex-start;", $css);
        $this->assertStringContainsString(".atom-alert__icon", $css);
        $this->assertStringContainsString("margin-left: auto;", $css);
        $this->assertStringContainsString('.atom-alert[data-variant="success"]', $css);
        $this->assertStringContainsString('.atom-alert[data-appearance="soft"]', $css);
        $this->assertStringContainsString("color-mix(in oklab, var(--atom-alert-color) 10%", $css);
        $this->assertStringContainsString("color: var(--atom-alert-soft-fg);", $css);
        $this->assertStringContainsString('.atom-alert[data-appearance="outline"]', $css);
        $this->assertStringContainsString(".atom-toast-region", $css);
        $this->assertStringContainsString(".atom-toast__actions", $css);
        $this->assertStringContainsString(".atom-snackbar-region", $css);
        $this->assertStringContainsString(".atom-snackbar__actions", $css);
        $this->assertStringContainsString(".atom-toast-region[data-atom-leaving]", $css);
        $this->assertStringContainsString(".atom-snackbar-region[data-atom-leaving]", $css);
    }

    public function testComponentsButtonCssDefinesSemanticVariants(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/button.css");

        $this->assertIsString($css);
        $this->assertStringContainsString("--atom-button-color: var(--atom-color-base-content);", $css);
        $this->assertStringContainsString("--atom-button-bg: var(--atom-color-base-200);", $css);
        $this->assertStringContainsString("border-radius: var(--atom-radius-field);", $css);
        $this->assertStringContainsString("translate: 0 0.5px;", $css);
        $this->assertStringContainsString("user-select: none;", $css);
        $this->assertStringContainsString("box-shadow: none;", $css);
        $this->assertStringContainsString(".atom-button__spinner", $css);
        $this->assertStringContainsString("@keyframes atom-button-spin", $css);
        $this->assertStringContainsString("text-decoration: none;", $css);
        $this->assertStringContainsString('.atom-button[data-variant="primary"]', $css);
        $this->assertStringContainsString('.atom-button[data-variant="success"]', $css);
        $this->assertStringContainsString('.atom-button[data-variant="warning"]', $css);
        $this->assertStringContainsString('.atom-button[data-variant="info"]', $css);
        $this->assertStringContainsString('.atom-button[data-shape="square"]', $css);
        $this->assertStringContainsString('.atom-button[data-shape="rounded"]', $css);
        $this->assertStringContainsString('.atom-button[data-shape="circle"]', $css);
        $this->assertStringContainsString("border-radius: 9999px;", $css);
        $this->assertStringContainsString(".atom-button-group", $css);
        $this->assertStringContainsString('.atom-button-group[data-orientation="vertical"]', $css);
        $this->assertStringContainsString(".atom-button-group > :is(.atom-button, .btn)", $css);
    }

    public function testComponentsListRendersItemsIconsAndActions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("List", ListComponent::class);
        $registry->register("ListItem", ListItem::class);
        $registry->register("Icon", Icon::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<List data-context="activity">' .
                '<ListItem data-entry="new" title="Article created" description="Saved as draft" icon="fa-solid fa-file">' .
                '<ListItem.Actions><Button size="sm">Open</Button></ListItem.Actions>' .
                '</ListItem>' .
                '<ListItem title="Comment" href="/comments">' .
                '<ListItem.Icon><Icon variant="secondary">C</Icon></ListItem.Icon>' .
                '</ListItem>' .
                '</List>'
            )
        );

        $this->assertStringContainsString('<ul class="list-group atom-list-undivided" data-context="activity">', $html);
        $this->assertStringContainsString('<li class="list-group-item d-flex align-items-center gap-3" data-entry="new">', $html);
        $this->assertStringContainsString('<div class="flex-shrink-0"><span class="atom-icon icon"><i class="fa-solid fa-file" aria-hidden="true"></i></span></div>', $html);
        $this->assertStringContainsString('<div class="fw-semibold">Article created</div>', $html);
        $this->assertStringContainsString('<div class="text-secondary">Saved as draft</div>', $html);
        $this->assertStringContainsString('<div class="d-flex flex-wrap flex-shrink-0 align-items-center gap-2"><button type="button" class="btn btn-sm" data-size="sm">Open</button></div>', $html);
        $this->assertStringContainsString('<div class="fw-semibold"><a href="/comments" class="link-primary">Comment</a></div>', $html);
        $this->assertStringContainsString('<div class="flex-shrink-0"><span class="atom-icon icon text-secondary-emphasis" data-variant="secondary">C</span></div>', $html);
    }

    public function testComponentsListCanRenderItemsFromSource(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("List", ListComponent::class);
        $registry->register("ListItem", ListItem::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<List :items="$articles" as="article">' .
                '<ListItem :title="$article[\'title\']" :description="$article[\'status\']" />' .
                '</List>'
            ),
            ["articles" => [
                ["title" => "Building Atom", "status" => "Draft"],
                ["title" => "Component showcase", "status" => "Published"],
            ]]
        );

        $this->assertSame(2, substr_count($html, '<li class="list-group-item d-flex align-items-center gap-3">'));
        $this->assertStringContainsString('<div class="fw-semibold">Building Atom</div>', $html);
        $this->assertStringContainsString('<div class="text-secondary">Published</div>', $html);
    }

    public function testComponentsIconRendersContentAndOptions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Icon", Icon::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Icon variant="warning" appearance="soft" size="sm">!</Icon>')
        );

        $this->assertSame('<span class="atom-icon icon text-warning-emphasis bg-warning-subtle" data-variant="warning" data-appearance="soft" data-size="sm">!</span>', $html);
    }

    public function testComponentsIconRendersPublicSourceAsImage(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Icon", Icon::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Icon icon="/icons/article.svg" />')
        );

        $this->assertSame('<span class="atom-icon icon"><img src="/icons/article.svg" alt=""></span>', $html);
    }

    public function testComponentsIconRendersFontIconClass(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Icon", Icon::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Icon icon="fa-solid fa-file" />')
        );

        $this->assertSame('<span class="atom-icon icon"><i class="fa-solid fa-file" aria-hidden="true"></i></span>', $html);
    }

    public function testComponentsIconRendersRegisteredPrefix(): void
    {
        $icons = new IconRegistry();
        $icons->register("test", new class implements IconResolverInterface {
            public function resolve(string $name): string
            {
                return '<svg data-name="' . $name . '"></svg>';
            }
        });

        $html = Icon::from("test:search", icons: $icons)->render();

        $this->assertSame('<span class="atom-icon icon"><svg data-name="search"></svg></span>', $html);
    }

    public function testComponentsIconFactoryUsesSingleIconValue(): void
    {
        $source = Icon::from("@app/Resources/icons/article.svg");
        $font = Icon::from("fa-solid fa-file");
        $prefixed = Icon::from("test:search");

        $this->assertSame("@app/Resources/icons/article.svg", $source->icon);
        $this->assertSame("fa-solid fa-file", $font->icon);
        $this->assertSame("test:search", $prefixed->icon);
    }

    public function testComponentsIconCssKeepsDefaultIconsPlainAndFramesOnlySoftAppearance(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/panel.css");

        $this->assertIsString($css);
        $this->assertStringContainsString("gap: 2px;", $css);
        $this->assertStringContainsString("line-height: 1.4;", $css);
        $this->assertStringContainsString("width: 1.1em;", $css);
        $this->assertStringContainsString("background: transparent;", $css);
        $this->assertStringContainsString("color: currentColor;", $css);
        $this->assertStringContainsString('.atom-icon[data-appearance="soft"]', $css);
        $this->assertStringContainsString("width: 44px;", $css);
        $this->assertStringContainsString("background: var(--atom-color-soft);", $css);
        $this->assertStringContainsString("color: var(--atom-color-text);", $css);
        $this->assertStringContainsString(".atom-icon > svg:not([fill])", $css);
        $this->assertStringContainsString(".atom-icon[data-variant=\"primary\"] {\n    color: var(--atom-color-primary-text);\n}", $css);
        $this->assertStringContainsString(".atom-icon[data-variant=\"info\"] {\n    color: var(--atom-color-info-text);\n}", $css);
        $this->assertStringContainsString('.atom-icon[data-appearance="soft"][data-variant="primary"]', $css);
        $this->assertStringContainsString('.atom-icon[data-size="sm"]', $css);
    }

    public function testComponentsIconInlinesSvgSourceResolvedFromPaths(): void
    {
        $root = str_replace("\\", "/", dirname(__DIR__, 2));
        $registry = new ComponentRegistry();
        $registry->register("Icon", Icon::class);
        $bindings = Bindings::create();
        $bindings->value(Paths::class, new Paths($root));
        $injector = new Injector($bindings);

        $html = (new ViewRenderer(
            components: $registry,
            componentFactory: new InjectorComponentFactory($injector)
        ))->render((new ViewParser())->parse('<Icon icon="@root/tests/View/ComponentFixtures/article.svg" />'));

        $this->assertStringContainsString('<span class="atom-icon icon"><svg viewBox="0 0 16 16" aria-hidden="true">', $html);
        $this->assertStringContainsString('<path d="M3 2h7l3 3v9H3z" />', $html);
    }

    public function testComponentsDialogRendersWhenShownWithNamedActions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Dialog", Dialog::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Dialog :show="$show" size="lg" data-context="delete" title="Delete article?" description="This cannot be undone.">' .
                '<p>Delete the draft article.</p>' .
                '<Dialog.Actions><Button variant="ghost">Cancel</Button><Button variant="danger">Delete</Button></Dialog.Actions>' .
                '</Dialog>'
            ),
            ["show" => true]
        );

        $this->assertStringContainsString('<div class="atom-dialog-backdrop modal" atom:transition>', $html);
        $this->assertStringContainsString('<section class="atom-dialog modal-content" role="dialog" aria-modal="true"', $html);
        $this->assertStringContainsString('aria-describedby="dialog-', $html);
        $this->assertStringContainsString('data-size="lg" data-context="delete"', $html);
        $this->assertStringContainsString('<h2 id="dialog-', $html);
        $this->assertStringContainsString('class="modal-title">Delete article?</h2>', $html);
        $this->assertStringContainsString('<footer class="modal-footer"><button type="button" class="btn btn-ghost-secondary" data-variant="ghost">Cancel</button><button type="button" class="btn btn-danger" data-variant="danger">Delete</button></footer>', $html);

        $closed = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Dialog :show="$show" title="Closed">Hidden</Dialog>'),
            ["show" => false]
        );

        $this->assertSame("", $closed);
    }

    public function testComponentsDialogCanRenderHeaderCloseAction(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Dialog", Dialog::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Dialog show title="Saved" closable closeAction="closeDialog">Stored.</Dialog>')
        );

        $this->assertStringContainsString(
            '<button type="button" class="btn-close flex-shrink-0" aria-label="Close dialog" atom:action="closeDialog" data-atom-overlay-close></button>',
            $html
        );
    }

    public function testComponentsDialogCanBindDialogModel(): void
    {
        $model = new DialogModel();
        $model->open(12);

        $registry = new ComponentRegistry();
        $registry->register("Dialog", Dialog::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Dialog :model="$dialog" title="Delete article?" closable closeAction="dialog.close()">' .
                '<p>Selected id: {{ $dialog->value }}</p>' .
                '<Dialog.Actions><Button atom:action="dialog.close()">Cancel</Button></Dialog.Actions>' .
                '</Dialog>'
            ),
            ["dialog" => $model]
        );

        $this->assertStringContainsString('<div class="atom-dialog-backdrop modal" atom:transition>', $html);
        $this->assertStringContainsString('<h2 id="dialog-', $html);
        $this->assertStringContainsString('<p>Selected id: 12</p>', $html);
        $this->assertStringContainsString('atom:action="dialog.close()"', $html);

        $model->close();
        $empty = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Dialog :model="$dialog" title="Closed">Hidden</Dialog>'),
            ["dialog" => $model]
        );

        $this->assertSame("", $empty);
    }

    public function testComponentsDrawerRendersPlacementSizeAndNamedActions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Drawer", Drawer::class);
        $registry->register("Button", Button::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Drawer show position="start" size="lg" data-context="filters" title="Filters" description="Narrow the results." closable closeAction="closeFilters">' .
                '<p>Filter fields</p>' .
                '<Drawer.Actions><Button variant="ghost">Reset</Button><Button>Apply</Button></Drawer.Actions>' .
                '</Drawer>'
            )
        );

        $this->assertStringContainsString('<div class="atom-drawer-backdrop" data-position="start" atom:transition>', $html);
        $this->assertStringContainsString('<section class="atom-drawer offcanvas show position-relative" role="dialog" aria-modal="true"', $html);
        $this->assertStringContainsString('data-size="lg" data-context="filters"', $html);
        $this->assertStringContainsString('class="offcanvas-title">Filters</h2>', $html);
        $this->assertStringContainsString('aria-label="Close drawer" atom:action="closeFilters"', $html);
        $this->assertStringContainsString('<footer class="border-top p-3 d-flex flex-wrap justify-content-end gap-2">', $html);

        $closed = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Drawer :show="$show" title="Closed">Hidden</Drawer>'),
            ["show" => false]
        );

        $this->assertSame("", $closed);
    }

    public function testComponentsDrawerCanBindDrawerModel(): void
    {
        $model = new DrawerModel();
        $model->open(24);

        $registry = new ComponentRegistry();
        $registry->register("Drawer", Drawer::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Drawer :model="$drawer" title="Article" closeAction="drawer.close()">' .
                '<p>Selected id: {{ $drawer->value }}</p>' .
                '</Drawer>'
            ),
            ["drawer" => $model]
        );

        $this->assertStringContainsString('<div class="atom-drawer-backdrop" data-position="end" atom:transition>', $html);
        $this->assertStringContainsString('<p>Selected id: 24</p>', $html);
        $this->assertStringContainsString('atom:action="drawer.close()"', $html);

        $model->close();

        $empty = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Drawer :model="$drawer" title="Closed">Hidden</Drawer>'),
            ["drawer" => $model]
        );

        $this->assertSame("", $empty);
    }

    public function testComponentsNavigationComponentsRenderItems(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Breadcrumbs", Breadcrumbs::class);
        $registry->register("Breadcrumb", Breadcrumb::class);
        $registry->register("Tabs", Tabs::class);
        $registry->register("Tab", Tab::class);
        $registry->register("Pagination", Pagination::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Breadcrumbs><Breadcrumb href="/">Home</Breadcrumb><Breadcrumb>Articles</Breadcrumb></Breadcrumbs>' .
                '<Tabs active="drafts" data-context="content"><Tab name="articles" label="Articles" href="/articles" data-section="articles">Article content</Tab><Tab name="drafts" label="Drafts" href="/drafts">Draft content</Tab></Tabs>' .
                '<Pagination page="3" total="8" data-context="articles" href="/articles?page={page}" navigate preserve-state preserve-scroll />' .
                '<Pagination page="2" total="4" action="setPage({page})" />'
            )
        );

        $this->assertStringContainsString('<nav aria-label="Breadcrumb"><ol class="breadcrumb">', $html);
        $this->assertStringContainsString('<li class="breadcrumb-item"><a href="/">Home</a></li>', $html);
        $this->assertStringContainsString('<li class="breadcrumb-item"><span>Articles</span></li>', $html);
        $this->assertStringContainsString('<nav class="nav nav-tabs" aria-label="Tabs" data-context="content">', $html);
        $this->assertStringContainsString('<a href="/articles" class="nav-link d-inline-flex align-items-center gap-2" data-tab="articles" data-section="articles">Articles</a>', $html);
        $this->assertStringContainsString('<a href="/drafts" class="nav-link d-inline-flex align-items-center gap-2 active" aria-current="page" data-tab="drafts">Drafts</a>', $html);
        $this->assertStringContainsString('<div class="atom-tabs__panel">Draft content</div>', $html);
        $this->assertStringNotContainsString('<div class="atom-tabs__panel">Article content</div>', $html);
        $this->assertStringContainsString('<nav aria-label="Pagination" data-context="articles"><ul class="pagination flex-wrap mb-0">', $html);
        $this->assertStringContainsString('<li class="page-item active"><a class="page-link" aria-current="page" href="/articles?page=3" atom:navigate atom:preserve-state atom:preserve-scroll>3</a>', $html);
        $this->assertStringContainsString('<a class="page-link" href="/articles?page=4" atom:navigate atom:preserve-state atom:preserve-scroll>Next</a>', $html);
        $this->assertStringContainsString('<button class="page-link" aria-current="page" type="button" atom:action="setPage(2)">2</button>', $html);
        $this->assertStringContainsString('<button class="page-link" type="button" atom:action="setPage(3)">Next</button>', $html);
    }

    public function testComponentsTabsCanBindTabsModelAndGenerateActions(): void
    {
        $model = new TabsModel("source");

        $registry = new ComponentRegistry();
        $registry->register("Tabs", Tabs::class);
        $registry->register("Tab", Tab::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Tabs :model="$tabs" action="tabs.select(\'{name}\')">' .
                '<Tab name="preview" label="Preview">Preview content</Tab>' .
                '<Tab name="source" label="Source">Source content</Tab>' .
                '</Tabs>'
            ),
            ["tabs" => $model]
        );

        $this->assertStringContainsString('<button type="button" class="nav-link d-inline-flex align-items-center gap-2" data-tab="preview" atom:action="tabs.select(\'preview\')">Preview</button>', $html);
        $this->assertStringContainsString('<button type="button" class="nav-link d-inline-flex align-items-center gap-2 active" aria-current="page" data-tab="source" atom:action="tabs.select(\'source\')">Source</button>', $html);
        $this->assertStringContainsString('<div class="atom-tabs__panel">Source content</div>', $html);
        $this->assertStringNotContainsString('<div class="atom-tabs__panel">Preview content</div>', $html);
    }

    public function testComponentsTabsRenderOptionalIconsAndBadges(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Tabs", Tabs::class);
        $registry->register("Tab", Tab::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Tabs active="inbox">' .
                '<Tab name="inbox" label="Inbox" icon="fa-solid fa-inbox" badge="12" badgeVariant="danger">Messages</Tab>' .
                '<Tab name="settings" label="Settings" icon="fa-solid fa-gear">Preferences</Tab>' .
                '</Tabs>'
            )
        );

        $this->assertStringContainsString('class="atom-icon icon atom-tab__icon"', $html);
        $this->assertStringContainsString('<span class="atom-tab__label">Inbox</span>', $html);
        $this->assertStringContainsString(
            '<span class="badge bg-danger-subtle text-danger-emphasis badge-sm atom-tab__badge">12</span>',
            $html
        );
        $this->assertStringContainsString('<span class="atom-tab__label">Settings</span>', $html);
        $this->assertStringContainsString('<div class="atom-tabs__panel">Messages</div>', $html);
    }

    public function testDisabledTabsCannotBecomeCurrentOrEmitActions(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Tabs", Tabs::class);
        $registry->register("Tab", Tab::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Tabs active="archive" action="tabs.select(\'{name}\')">' .
                '<Tab name="archive" label="Archive" disabled>Archived content</Tab>' .
                '<Tab name="inbox" label="Inbox">Inbox content</Tab>' .
                '</Tabs>'
            )
        );

        $this->assertStringContainsString('data-tab="archive" disabled aria-disabled="true"', $html);
        $this->assertStringNotContainsString("tabs.select('archive')", $html);
        $this->assertStringNotContainsString("Archived content", $html);
        $this->assertStringContainsString('<div class="atom-tabs__panel">Inbox content</div>', $html);
    }

    public function testComponentsPaginationCanBindPagedSource(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Pagination", Pagination::class);

        $source = PagedCollection::fromPage([1, 2], 9, 2, 2);
        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Pagination :source="$source" action="setPage({page})" />'),
            ["source" => $source]
        );

        $this->assertStringContainsString('<button class="page-link" type="button" atom:action="setPage(1)">Previous</button>', $html);
        $this->assertStringContainsString('<button class="page-link" aria-current="page" type="button" atom:action="setPage(2)">2</button>', $html);
        $this->assertStringContainsString('<button class="page-link" type="button" atom:action="setPage(5)">5</button>', $html);
        $this->assertStringContainsString('<button class="page-link" type="button" atom:action="setPage(3)">Next</button>', $html);
    }

    public function testComponentsFormAndFieldComponentsRenderStructure(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Form", Form::class);
        $registry->register("FormRow", FormRow::class);
        $registry->register("FormSection", FormSection::class);
        $registry->register("Field", Field::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Form submit="save" class="compact">' .
                '<FormSection title="Details" description="Main fields">' .
                '<FormRow columns="2"><Field label="Title" name="title"><input id="title"></Field></FormRow>' .
                '</FormSection>' .
                '</Form>'
            )
        );

        $this->assertStringContainsString('<form method="post" atom:submit="save" class="atom-form d-grid gap-3 compact">', $html);
        $this->assertStringContainsString('<section class="atom-form-section d-grid gap-3">', $html);
        $this->assertStringContainsString('<h3 class="h3 mb-0">Details</h3>', $html);
        $this->assertStringContainsString('<p class="text-secondary mb-0">Main fields</p>', $html);
        $this->assertStringContainsString('<div class="atom-form-row d-grid gap-3" data-columns="2">', $html);
        $this->assertStringContainsString('<label class="atom-field d-grid gap-1" for="title"><span class="form-label">Title</span><input id="title" /></label>', $html);
    }

    public function testComponentsCompositeFieldComponentsRenderInputsAndErrors(): void
    {
        $page = new ValidationComponentPage();
        $page->title = "";
        $page->body = "Hello <Atom>";
        $page->validate();

        $registry = new ComponentRegistry();
        $registry->register("TextField", TextField::class);
        $registry->register("TextAreaField", TextAreaField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<TextField label="Title" name="title" help="Use a short title." maxlength="120" />' .
                '<TextAreaField label="Body" name="body" help="Markdown is supported." rows="4" />'
            ),
            ["page" => $page]
        );

        $this->assertStringContainsString(
            '<label class="d-block" for="title"><span class="form-label">Title</span><input type="text" id="title" name="title" class="form-control is-invalid" aria-invalid="true" aria-describedby="title-help title-error" maxlength="120"><p id="title-help" class="form-text">Use a short title.</p><p id="title-error" class="invalid-feedback d-block">The field is required.</p></label>',
            $html
        );
        $this->assertStringContainsString(
            '<label class="d-block" for="body"><span class="form-label">Body</span><textarea id="body" name="body" class="form-control" aria-describedby="body-help" rows="4">Hello &lt;Atom&gt;</textarea><p id="body-help" class="form-text">Markdown is supported.</p></label>',
            $html
        );
    }

    public function testTextFieldsCanInferMaxLengthFromTheBoundProperty(): void
    {
        $page = new class extends Page {
            #[MaxLength(80)]
            public string $title = "Page title";
        };
        $form = new class extends \Atom\Page\Form {
            #[Required, MaxLength(12)]
            public string $title = "Form title";

            #[MaxLength(24)]
            public ?string $body = null;

            public string $plain = "";
        };
        $registry = new ComponentRegistry();
        $registry->register("Form", Form::class);
        $registry->register("TextField", TextField::class);
        $registry->register("TextAreaField", TextAreaField::class);
        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(<<<'HTML'
                <TextField name="title" id="page-title" infer-max-length />
                <Form :model="$form">
                    <TextField name="heading" bind="title" infer-max-length />
                    <TextAreaField name="body" infer-max-length />
                    <TextField name="title" id="opt-out" />
                    <TextField name="title" id="override" infer-max-length maxlength="7" />
                    <TextAreaField name="body" id="zero-limit" infer-max-length maxlength="0" />
                    <TextField name="title" id="uppercase" infer-max-length MAXLENGTH="8" />
                    <TextAreaField name="body" id="no-limit" infer-max-length :maxlength="null" />
                    <TextField name="plain" infer-max-length />
                    <TextField name="title" id="numeric" type="number" infer-max-length />
                </Form>
                HTML),
            ["page" => $page, "form" => $form]
        );

        $this->assertStringContainsString('id="page-title" name="title" value="Page title" class="form-control" maxlength="80">', $html);
        $this->assertStringContainsString('id="heading" name="heading" value="Form title" class="form-control" maxlength="12">', $html);
        $this->assertStringContainsString('<textarea id="body" name="body" class="form-control" maxlength="24">', $html);
        $this->assertStringContainsString('id="opt-out" name="title" value="Form title" class="form-control">', $html);
        $this->assertStringContainsString('id="override" name="title" value="Form title" class="form-control" maxlength="7">', $html);
        $this->assertStringContainsString('<textarea id="zero-limit" name="body" class="form-control" maxlength="0">', $html);
        $this->assertStringContainsString('id="uppercase" name="title" value="Form title" class="form-control" MAXLENGTH="8">', $html);
        $this->assertStringContainsString('<textarea id="no-limit" name="body" class="form-control">', $html);
        $this->assertStringContainsString('id="plain" name="plain" class="form-control">', $html);
        $this->assertStringContainsString('type="number" id="numeric" name="title" value="Form title" class="form-control">', $html);
        $this->assertStringNotContainsString("infer-max-length", $html);
    }

    public function testComponentsSelectFieldRendersOptionsFromObjects(): void
    {
        $page = new ValidationComponentPage();
        $page->categoryId = 2;
        $page->categories = [
            (object) ["id" => 1, "name" => "News"],
            (object) ["id" => 2, "name" => "Updates"],
        ];

        $registry = new ComponentRegistry();
        $registry->register("SelectField", SelectField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<SelectField label="Category" name="category_id" bind="categoryId" optionValue="id" optionText="name" :options="$page->categories" />'
            ),
            ["page" => $page]
        );

        $this->assertStringContainsString(
            '<label class="d-block" for="category_id"><span class="form-label">Category</span><select id="category_id" name="category_id" class="form-select">',
            $html
        );
        $this->assertStringContainsString('<option value="1">News</option>', $html);
        $this->assertStringContainsString('<option value="2" selected>Updates</option>', $html);
    }

    public function testSelectFieldReadsMultipleValuesFromItsModel(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("SelectField", SelectField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<SelectField name="formats" label="Formats" :model="$model" :options="$options" multiple />'),
            [
                "model" => ["formats" => ["csv", "pdf"]],
                "options" => ["csv", "pdf", ["value" => "xlsx", "text" => "Excel", "disabled" => true]],
            ]
        );

        $this->assertStringContainsString('name="formats[]" multiple', $html);
        $this->assertStringContainsString('<option value="csv" selected>', $html);
        $this->assertStringContainsString('<option value="pdf" selected>', $html);
        $this->assertStringContainsString('<option value="xlsx" disabled>', $html);
    }

    public function testComponentsSelectFieldRendersExplicitEmptyOptionValue(): void
    {
        $page = new ValidationComponentPage();
        $page->status = "";
        $page->statuses = [
            ["value" => "", "text" => "All statuses"],
            ["value" => "Published", "text" => "Published"],
        ];

        $registry = new ComponentRegistry();
        $registry->register("SelectField", SelectField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<SelectField label="Status" name="status" :options="$page->statuses" />'),
            ["page" => $page]
        );

        $this->assertStringContainsString('<option value="" selected>All statuses</option>', $html);
        $this->assertStringContainsString('<option value="Published">Published</option>', $html);
    }

    public function testComponentsCheckFieldRendersBooleanState(): void
    {
        $page = new ValidationComponentPage();
        $page->published = true;

        $registry = new ComponentRegistry();
        $registry->register("CheckField", CheckField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<CheckField label="Published" name="published" />'),
            ["page" => $page]
        );

        $this->assertSame(
            '<div class="d-block"><label class="form-check" for="published">' .
            '<input type="hidden" name="published" value="0">' .
            '<input type="checkbox" id="published" name="published" value="1" checked class="form-check-input">' .
            '<span class="form-check-label">Published</span></label></div>',
            $html
        );
    }

    public function testComponentsCheckFieldRendersHelpText(): void
    {
        $page = new ValidationComponentPage();

        $registry = new ComponentRegistry();
        $registry->register("CheckField", CheckField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<CheckField label="Published" name="published" help="Visible to readers." />'),
            ["page" => $page]
        );

        $this->assertStringContainsString('<div class="d-block"><label class="form-check" for="published">', $html);
        $this->assertStringContainsString('<p id="published-help" class="form-text">Visible to readers.</p>', $html);
    }

    public function testComponentsCheckFieldReadsModelContextAndRendersErrors(): void
    {
        $page = new ValidationComponentPage();
        $page->edit = (object) ["published" => false];
        $page->validate();

        $registry = new ComponentRegistry();
        $registry->register("Form", Form::class);
        $registry->register("CheckField", CheckField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<Form :model="$page->edit"><CheckField label="Published" name="published" bind="title" /></Form>'),
            ["page" => $page]
        );

        $this->assertStringContainsString('<input type="checkbox" id="published" name="published" value="1" class="form-check-input is-invalid" aria-invalid="true" aria-describedby="published-error">', $html);
        $this->assertStringContainsString('<p id="published-error" class="invalid-feedback d-block">The field is required.</p>', $html);
    }

    public function testComponentsRadioFieldRendersOptionsAndSelectedModelValue(): void
    {
        $page = new ValidationComponentPage();
        $page->edit = (object) ["visibility" => "team"];
        $page->visibilityOptions = [
            ["value" => "private", "text" => "Private"],
            ["value" => "team", "text" => "Team"],
            ["value" => "public", "text" => "Public"],
        ];

        $registry = new ComponentRegistry();
        $registry->register("Form", Form::class);
        $registry->register("RadioField", RadioField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Form :model="$page->edit"><RadioField label="Visibility" name="visibility" orientation="horizontal" help="Choose an audience." :options="$page->visibilityOptions" /></Form>'
            ),
            ["page" => $page]
        );

        $this->assertStringContainsString('<fieldset class="d-block" aria-describedby="visibility-help">', $html);
        $this->assertStringContainsString('<legend class="form-label">Visibility</legend>', $html);
        $this->assertStringContainsString('class="atom-radio-field__options" data-orientation="horizontal"', $html);
        $this->assertStringContainsString('id="visibility-1" name="visibility" value="team" checked class="form-check-input"', $html);
        $this->assertStringContainsString('<span class="form-check-label">Team</span>', $html);
        $this->assertStringContainsString('<p id="visibility-help" class="form-text">Choose an audience.</p>', $html);
    }

    public function testComponentsSwitchFieldRendersBooleanStateHelpAndHiddenFallback(): void
    {
        $page = new ValidationComponentPage();
        $page->published = true;

        $registry = new ComponentRegistry();
        $registry->register("SwitchField", SwitchField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse('<SwitchField label="Published" name="published" help="Visible to readers." />'),
            ["page" => $page]
        );

        $this->assertStringContainsString(
            '<div class="d-block"><label class="form-check form-switch" for="published">',
            $html
        );
        $this->assertStringContainsString('<input type="hidden" name="published" value="0">', $html);
        $this->assertStringContainsString('type="checkbox" role="switch" id="published" name="published" value="1" checked class="form-check-input"', $html);
        $this->assertStringContainsString('<span class="form-check-label">Published</span>', $html);
        $this->assertStringContainsString('<p id="published-help" class="form-text">Visible to readers.</p>', $html);
    }

    public function testComponentsInputGroupRendersNamedAdornmentsAroundContent(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("InputGroup", InputGroup::class);
        $registry->register("TextInput", TextInput::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<InputGroup class="website-input">' .
                '<InputGroup.Prefix>https://</InputGroup.Prefix>' .
                '<TextInput name="website" placeholder="example" />' .
                '<InputGroup.Suffix>.com</InputGroup.Suffix>' .
                '</InputGroup>'
            ),
            ["page" => new ValidationComponentPage()]
        );

        $this->assertSame(
            '<div class="input-group website-input">' .
            '<span class="input-group-text">https://</span>' .
            '<input type="text" id="website" name="website" class="form-control" placeholder="example">' .
            '<span class="input-group-text">.com</span>' .
            '</div>',
            $html
        );
    }

    public function testComponentsPasswordFieldRendersProgressiveRevealControl(): void
    {
        $page = new ValidationComponentPage();
        $page->password = "server-secret";

        $registry = new ComponentRegistry();
        $registry->register("PasswordField", PasswordField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<PasswordField label="Password" name="password" autocomplete="new-password" help="Use eight characters." />'
            ),
            ["page" => $page]
        );

        $this->assertStringNotContainsString("server-secret", $html);
        $this->assertStringContainsString(
            '<input type="password" id="password" name="password" class="form-control" aria-describedby="password-help" data-atom-password-input autocomplete="new-password">',
            $html
        );
        $this->assertStringContainsString(
            '<button type="button" class="btn btn-outline-secondary atom-password-reveal" aria-controls="password" aria-pressed="false" aria-label="Show password" data-atom-password-toggle data-show-label="Show password" data-hide-label="Hide password">Show password</button>',
            $html
        );
    }

    public function testComponentsFileFieldForwardsNativeUploadAttributes(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("FileField", FileField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<FileField label="Attachment" name="attachment" accept=".pdf,image/*" multiple data-context="documents" help="PDF or images." />'
            ),
            ["page" => new ValidationComponentPage()]
        );

        $this->assertStringContainsString(
            '<input type="file" id="attachment" name="attachment" class="form-control" aria-describedby="attachment-help" accept=".pdf,image/*" multiple data-context="documents">',
            $html
        );
        $this->assertStringContainsString(
            '<p id="attachment-help" class="form-text">PDF or images.</p>',
            $html
        );
    }

    public function testComponentsLoadingComponentsRenderAccessibleStates(): void
    {
        $registry = new ComponentRegistry();
        $registry->register("Progress", Progress::class);
        $registry->register("Spinner", Spinner::class);
        $registry->register("Skeleton", Skeleton::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Progress label="Uploading" data-context="upload" value="68" showValue variant="success" size="sm" />' .
                '<Progress label="Waiting" />' .
                '<Spinner label="Loading results" size="lg" />' .
                '<Skeleton data-context="preview" width="75%" height="2rem" shape="circle" style="margin: 1rem;" />'
            )
        );

        $this->assertStringContainsString('<span class="atom-progress__label">Uploading</span>', $html);
        $this->assertStringContainsString('<span class="atom-progress__value">68%</span>', $html);
        $this->assertStringContainsString('<div class="progress progress-sm" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="68" aria-label="Uploading" data-context="upload"><div class="progress-bar bg-success" style="width: 68%;"></div></div>', $html);
        $this->assertStringContainsString('<div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-label="Waiting"><div class="progress-bar bg-primary progress-bar-indeterminate"></div></div>', $html);
        $this->assertStringContainsString('<span class="spinner-border atom-spinner-motion text-primary atom-spinner-lg" role="status"><span class="visually-hidden">Loading results</span></span>', $html);
        $this->assertStringContainsString('class="placeholder atom-skeleton-size rounded-circle" style="--atom-skeleton-width: 75%; --atom-skeleton-height: 2rem; margin: 1rem;" aria-hidden="true" data-context="preview"', $html);
    }

    public function testComponentsLoadingAndChoiceCssDefinesStatesAndReducedMotion(): void
    {
        $form = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/form.css");
        $loading = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/loading.css");

        $this->assertIsString($form);
        $this->assertIsString($loading);
        $this->assertStringContainsString(".atom-radio-field", $form);
        $this->assertStringContainsString(".atom-radio::before", $form);
        $this->assertStringContainsString(".atom-radio:checked", $form);
        $this->assertStringContainsString(".atom-checkbox::before", $form);
        $this->assertStringContainsString(".atom-checkbox:checked", $form);
        $this->assertStringContainsString(".atom-switch:checked", $form);
        $this->assertStringContainsString(".atom-progress:not([value])", $loading);
        $this->assertStringContainsString(".atom-spinner", $loading);
        $this->assertStringContainsString(".atom-skeleton", $loading);
        $this->assertStringContainsString("prefers-reduced-motion: reduce", $loading);
    }

    public function testComponentsHiddenFieldBindsPageAndModelValues(): void
    {
        $page = new ValidationComponentPage();
        $page->id = 42;
        $page->edit = (object) ["token" => "abc"];

        $registry = new ComponentRegistry();
        $registry->register("Form", Form::class);
        $registry->register("HiddenField", HiddenField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<HiddenField name="id" />' .
                '<Form :model="$page->edit"><HiddenField name="token" /></Form>'
            ),
            ["page" => $page]
        );

        $this->assertStringContainsString('<input type="hidden" name="id" value="42">', $html);
        $this->assertStringContainsString('<input type="hidden" name="token" value="abc">', $html);
    }

    public function testFieldAcceptsStructuralErrorProviderWithoutAtomPage(): void
    {
        $model = new class {
            public string $note = "Hi";

            public function errors(): object
            {
                return new class {
                    public function has(string $field): bool
                    {
                        return $field === "note";
                    }

                    public function first(string $field): ?string
                    {
                        return $this->has($field) ? "Too short." : null;
                    }
                };
            }
        };

        $registry = (new ComponentRegistry())->register("TextAreaField", TextAreaField::class);
        $renderer = new ViewRenderer(components: $registry);
        $template = (new ViewParser())->parse('<TextAreaField name="note" />');
        foreach (["model", "page"] as $source) {
            $html = $renderer->render($template, [$source => $model]);
            $this->assertStringContainsString(">Hi</textarea>", $html);
            $this->assertStringContainsString('aria-invalid="true"', $html);
            $this->assertStringContainsString("Too short.", $html);
        }

        $html = $renderer->render($template, ["model" => []]);
        $this->assertStringContainsString("></textarea>", $html);
        $this->assertStringNotContainsString("aria-invalid", $html);
    }

    public function testComponentsFormProvidesModelContextToFields(): void
    {
        $page = new ValidationComponentPage();
        $page->edit = (object) [
            "title" => "Model title",
            "body" => "Model body",
        ];

        $registry = new ComponentRegistry();
        $registry->register("Form", Form::class);
        $registry->register("TextField", TextField::class);
        $registry->register("TextAreaField", TextAreaField::class);

        $html = (new ViewRenderer(components: $registry))->render(
            (new ViewParser())->parse(
                '<Form :model="$page->edit">' .
                '<TextField label="Title" name="title" />' .
                '<TextAreaField label="Body" name="body" />' .
                '</Form>'
            ),
            ["page" => $page]
        );

        $this->assertStringContainsString('name="title" value="Model title" class="form-control"', $html);
        $this->assertStringContainsString('<textarea id="body" name="body" class="form-control">Model body</textarea>', $html);
    }

    public function testComponentsFormCssDefinesControlStates(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/form.css");

        $this->assertIsString($css);
        $this->assertStringContainsString(".atom-form {\n    display: grid;\n    gap: var(--atom-space-4);\n}", $css);
        $this->assertStringNotContainsString("padding: 18px;", $css);
        $this->assertStringContainsString(".atom-field-label", $css);
        $this->assertStringContainsString("gap: 4px;", $css);
        $this->assertStringContainsString("font-size: 0.86rem;", $css);
        $this->assertStringContainsString("line-height: 1.25;", $css);
        $this->assertStringContainsString(".atom-control-group", $css);
        $this->assertStringContainsString(".atom-control-group__label", $css);
        $this->assertStringContainsString(".atom-control-group__controls", $css);
        $this->assertStringContainsString(".atom-field-help", $css);
        $this->assertStringContainsString(".atom-form-section", $css);
        $this->assertStringContainsString(".atom-form-row", $css);
        $this->assertStringContainsString(".atom-input:focus", $css);
        $this->assertStringContainsString("outline: 1px solid var(--atom-color-primary);", $css);
        $this->assertStringContainsString("outline-offset: 0;", $css);
        $this->assertStringNotContainsString("padding: 9px 11px;", $css);
        $this->assertStringContainsString(".atom-select {\n    appearance: none;", $css);
        $this->assertStringContainsString("background-size: 16px 16px;", $css);
        $this->assertStringContainsString(".atom-select:focus", $css);
        $this->assertStringContainsString('.atom-input[aria-invalid="true"]', $css);
        $this->assertStringContainsString(".atom-input:disabled", $css);
        $this->assertStringContainsString(".atom-checkbox", $css);
        $this->assertStringContainsString(".atom-field-error", $css);
        $this->assertStringContainsString(".atom-validation-summary", $css);
        $this->assertStringContainsString(".atom-validation-summary__title", $css);
    }

    public function testComponentsTokensDefineDaisyLikeSemanticPalette(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/tokens.css");

        $this->assertIsString($css);
        $this->assertStringContainsString("--atom-color-base-100: oklch(100% 0 0);", $css);
        $this->assertStringContainsString("--atom-color-primary-content:", $css);
        $this->assertStringContainsString("--atom-color-secondary-content:", $css);
        $this->assertStringContainsString("--atom-color-accent:", $css);
        $this->assertStringContainsString("--atom-color-error:", $css);
        $this->assertStringContainsString("--atom-color-danger: var(--atom-color-error);", $css);
        $this->assertStringContainsString("--atom-color-surface: var(--atom-color-base-100);", $css);
    }

    public function testComponentsLayoutCssKeepsToolbarControlsInline(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/layout.css");

        $this->assertIsString($css);
        $this->assertStringContainsString(".atom-page-header__main", $css);
        $this->assertStringContainsString("gap: 2px;", $css);
        $this->assertStringContainsString(".atom-page-header__actions > .atom-form", $css);
        $this->assertStringContainsString("margin: 0;", $css);
        $this->assertStringContainsString("line-height: 1.4;", $css);
        $this->assertStringContainsString(".atom-toolbar > .atom-input", $css);
        $this->assertStringContainsString(".atom-toolbar__section", $css);
        $this->assertStringContainsString('.atom-toolbar[data-appearance="flat"]', $css);
        $this->assertStringContainsString("border-radius: 0;", $css);
        $this->assertStringContainsString('.atom-toolbar[data-appearance="plain"]', $css);
        $this->assertStringContainsString("background: transparent;", $css);
        $this->assertStringContainsString(".atom-toolbar__section--end", $css);
        $this->assertStringContainsString(".atom-toolbar__section > .atom-input", $css);
        $this->assertStringContainsString(".atom-toolbar__section > .atom-field", $css);
        $this->assertStringContainsString("width: auto", $css);
        $this->assertStringContainsString(".atom-toolbar > :is(.atom-button, .btn)", $css);
        $this->assertStringContainsString(".atom-toolbar > .atom-button-group", $css);
        $this->assertStringContainsString(".atom-toolbar > .atom-control-group", $css);
        $this->assertStringContainsString(".atom-split-view.has-side", $css);
        $this->assertStringContainsString(".atom-split-view__side", $css);
    }

    public function testComponentsTableCssDefinesActionColumnLayout(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/table.css");

        $this->assertIsString($css);
        $this->assertStringContainsString(".atom-table-stack", $css);
        $this->assertStringContainsString(".atom-table-wrap + .atom-table__footer", $css);
        $this->assertStringContainsString(".atom-table__toolbar", $css);
        $this->assertStringContainsString(".atom-table__toolbar > .atom-form", $css);
        $this->assertStringContainsString(".atom-table__toolbar .atom-toolbar", $css);
        $this->assertStringContainsString("background: transparent;", $css);
        $this->assertStringContainsString(".atom-table__footer", $css);
        $this->assertStringContainsString(".atom-table__summary", $css);
        $this->assertStringContainsString(".atom-table__sort", $css);
        $this->assertStringContainsString('.atom-table__sort-indicator[data-direction="asc"]', $css);
        $this->assertStringContainsString(".atom-table__actions", $css);
        $this->assertStringContainsString('.atom-table__cell[data-align="end"]', $css);
        $this->assertStringContainsString(".atom-table__cell--actions", $css);
    }

    public function testComponentsNavigationCssKeepsLinkTabsUnadorned(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/css/navigation.css");

        $this->assertIsString($css);
        $this->assertStringContainsString("a.atom-tab:hover", $css);
        $this->assertStringContainsString("text-decoration: none", $css);
        $this->assertStringContainsString("font: inherit;", $css);
        $this->assertStringContainsString("font-size: 0.92rem;", $css);
        $this->assertStringContainsString("font-weight: 500;", $css);
        $this->assertStringContainsString("appearance: none;", $css);
    }

    public function testComponentsJavascriptSupportsPasswordRevealControls(): void
    {
        $script = file_get_contents(dirname(__DIR__, 2) . "/src/Resources/atom-controls.js");

        $this->assertIsString($script);
        $this->assertStringContainsString("function togglePassword(button)", $script);
        $this->assertStringContainsString("data-atom-password-input", $script);
        $this->assertStringContainsString("data-atom-password-toggle", $script);
        $this->assertStringContainsString('field.type = reveal ? "text" : "password";', $script);
        $this->assertStringContainsString('button.setAttribute("aria-pressed", reveal ? "true" : "false");', $script);
    }

}

final class TemplateBackedComponent implements ComponentInterface
{
    public string $title = "";

    public ?Fragment $content = null;

    public function render(): string
    {
        return ComponentView::render($this, "ComponentFixtures/TemplateBackedComponent.atom.php");
    }
}

final class ContextBackedComponent implements ComponentInterface
{
    public string $title = "";

    public ?Fragment $content = null;

    public function render(): string
    {
        return ComponentView::render($this, "ComponentFixtures/ContextBackedComponent.atom.php");
    }
}

final class ValidationComponentPage extends Page
{
    #[Required]
    public string $title = "";

    public string $body = "";

    public int $categoryId = 0;

    public array $categories = [];

    public string $status = "";

    public array $statuses = [];

    /** @var list<array{value: string, text: string}> */
    public array $visibilityOptions = [];

    public int $id = 0;

    public bool $published = false;

    public string $password = "";

    public object $edit;
}

final class ValidationSummaryComponentPage extends Page
{
    #[Required("Title is required.")]
    public string $title = "";

    #[Required("Summary is required.")]
    public string $summary = "";
}
