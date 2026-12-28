<?php

declare(strict_types=1);

namespace Atom\Tests\Authorization;

use Atom\Application;
use Atom\Authorization\AuthorizationException;
use Atom\Authorization\AuthorizationServices;
use Atom\Authorization\Authorize;
use Atom\Authorization\Gate;
use Atom\Di\Exception\DependencyResolutionException;
use Atom\Di\ServiceProviderRegistry;
use Atom\Http\AccessFailure;
use Atom\Http\Request;
use Atom\Identity\AuthenticateMiddleware;
use Atom\Identity\AuthenticatorInterface;
use Atom\Identity\IdentityInterface;
use Atom\Identity\IdentityProviderInterface;
use Atom\Identity\IdentityServices;
use Atom\Identity\SessionAuthenticator;
use Atom\Page\Page;
use Atom\Router\Route;
use Atom\Session\ArraySession;
use Atom\Session\SessionInterface;
use Atom\View\Render\ViewRenderer;
use LogicException;
use PHPUnit\Framework\TestCase;

final class AuthorizationTest extends TestCase
{
    private ArraySession $session;

    protected function tearDown(): void
    {
        Application::$app = null;
        Route::clearRouter();
    }

    private function app(): Application
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(IdentityServices::class)->add(AuthorizationServices::class);
            }
        };
        $app->initialize();
        $users = $this->createStub(IdentityProviderInterface::class);
        $users->method("findByIdentifier")->willReturnCallback(static fn(int $id) => new User($id));
        $this->session = new ArraySession();
        $app->getBindings()->value(SessionInterface::class, $this->session);
        $app->getBindings()->value(IdentityProviderInterface::class, $users);
        return $app;
    }

    public function testGateReadsTheCurrentIdentityAndCanCheckAnotherUserWithoutChangingIt(): void
    {
        $gate = $this->app()->getGate();
        $article = new Article(2);
        self::assertTrue($gate->denies(EditArticle::class, $article));
        $owner = $gate->forUser(new User(2));
        self::assertTrue($owner->allows(EditArticle::class, $article));
        self::assertFalse($gate->allows(EditArticle::class, $article));
        self::assertFalse($owner->allows([ArticlePolicy::class, "create"]));
        $owner->authorize([ArticlePolicy::class, "update"], $article);
        self::assertFalse($owner->allows([ArticlePolicy::class, "update"], new Article(3)));
    }

    public function testAuthorizeThrowsForbidden(): void
    {
        $gate = $this->app()->getGate();
        try {
            $gate->authorize([ArticlePolicy::class, "create"]);
            self::fail("Expected an authorization failure.");
        } catch (AuthorizationException $exception) {
            self::assertSame(403, $exception->status());
        }
    }

    public function testApplicationCanBindATypedGateInterface(): void
    {
        $app = $this->app();
        $app->getBindings()->bind(ArticleGate::class)->to(EditArticle::class)->scoped();
        $gate = $app->getGate()->forUser(new User(2));
        self::assertTrue($gate->allows(ArticleGate::class, new Article(2)));
        self::assertFalse($gate->allows(ArticleGate::class, new Article(3)));
    }

    public function testProviderIsOptionalAndMissingRegistrationIsActionable(): void
    {
        $app = new Application();
        $app->initialize();
        self::assertFalse($app->getBindings()->has(Gate::class));
        $app->getBindings()->value(AuthenticatorInterface::class, $this->createStub(AuthenticatorInterface::class));
        $this->expectException(DependencyResolutionException::class);
        $this->expectExceptionMessage("Register AuthorizationServices");
        $app->getGate();
    }

    public function testMiddlewareAndHandlerShareRequestScopeAndDoNotRetainThePreviousIdentity(): void
    {
        $app = $this->app();
        Route::get("/articles", static function (Gate $gate, AuthenticatorInterface $auth): string {
            $gate->authorize([ArticlePolicy::class, "create"]);
            $auth->logout();
            return $gate->denies([ArticlePolicy::class, "create"]) ? "logged out" : "stale";
        })->middleware(AuthenticateMiddleware::class)
            ->middleware(Authorize::gate([ArticlePolicy::class, "create"]));

        $request = new Request("GET", "/articles", headers: ["Accept" => "application/json"]);
        self::assertSame(401, $app->handle($request)->getStatus());
        $this->session->put(SessionAuthenticator::SESSION_KEY, 2);
        $denied = $app->handle($request);
        self::assertSame(403, $denied->getStatus());
        self::assertSame("permission_denied", $denied->headers()->get(AccessFailure::HEADER));
        self::assertSame("permission_denied", json_decode($denied->getContent(), true)["error"]["code"]);
        $this->session->put(SessionAuthenticator::SESSION_KEY, 1);
        self::assertSame("logged out", $app->handle($request)->getContent());
        self::assertSame(401, $app->handle($request)->getStatus());
    }

    public function testInvokableMiddlewareAndPageCheckUseTheSameGate(): void
    {
        $app = $this->app();
        Route::get("/edit", static function (): string {
            $page = new class extends Page {};
            return (new ViewRenderer())->renderString(
                '@if($this->can(\Atom\Tests\Authorization\EditArticle::class, $article))<button>Edit</button>@endif',
                ["this" => $page, "article" => new Article(2)]
            );
        })->middleware(Authorize::gate(EditArticle::class, new Article(2)));

        self::assertSame(403, $app->handle(new Request("GET", "/edit"))->getStatus());
        $this->session->put(SessionAuthenticator::SESSION_KEY, 2);
        self::assertSame("<button>Edit</button>", $app->handle(new Request("GET", "/edit"))->getContent());
    }

    public function testDeniedControllerCheckProducesJsonForbidden(): void
    {
        $app = $this->app();
        Route::get("/admin", static function (Gate $gate): string {
            $gate->authorize([ArticlePolicy::class, "create"]);
            return "secret";
        });
        $response = $app->handle(new Request("GET", "/admin", headers: ["Accept" => "application/json"]));
        self::assertSame(403, $response->getStatus());
        self::assertSame("permission_denied", $response->headers()->get(AccessFailure::HEADER));
    }

    public function testMissingPolicyMethodProducesActionableError(): void
    {
        $gate = $this->app()->getGate()->forUser(new User(1));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("ArticlePolicy::missing must be public and callable");
        $gate->allows([ArticlePolicy::class, "missing"]);
    }

    public function testNonBooleanPolicyResultsCannotGrantAccess(): void
    {
        $gate = $this->app()->getGate()->forUser(new User(1));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("must return a boolean");
        $gate->allows([ArticlePolicy::class, "invalid"]);
    }

    public function testPrivateMethodsCannotBeAuthorizedThroughMagicDispatch(): void
    {
        $gate = $this->app()->getGate()->forUser(new User(1));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("ArticlePolicy::internal must be public and callable");
        $gate->allows([ArticlePolicy::class, "internal"]);
    }
}

final readonly class User implements IdentityInterface
{
    public function __construct(public int $id) {}

    public function identifier(): int
    {
        return $this->id;
    }
}

final readonly class Article
{
    public function __construct(public int $authorId) {}
}

interface ArticleGate
{
    public function __invoke(User $user, Article $article): bool;
}

final class EditArticle implements ArticleGate
{
    public function __invoke(User $user, Article $article): bool
    {
        return $user->id === $article->authorId;
    }
}

final readonly class ArticlePolicy
{
    public function __construct(private EditArticle $edit) {}

    public function create(User $user): bool
    {
        return $user->id === 1;
    }

    public function update(User $user, Article $article): bool
    {
        return $this->create($user) || ($this->edit)($user, $article);
    }

    public function invalid(User $user): int
    {
        return $user->id;
    }

    private function internal(User $user): bool
    {
        return false;
    }

    public function __call(string $method, array $arguments): bool
    {
        return true;
    }
}
