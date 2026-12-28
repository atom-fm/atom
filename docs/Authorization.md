# Authorization

[Atom Framework](Index.md) · [Identity and Authentication](Identity.md)

Register authorization alongside your existing identity provider and session services in `Application::services()`.

```php
use Atom\Authorization\AuthorizationServices;
use Atom\Di\ServiceProviderRegistry;
use Atom\Identity\IdentityServices;
use Atom\Session\SessionServices;

protected function services(ServiceProviderRegistry $providers): void
{
    $providers->add(SessionServices::class)
        ->add(IdentityServices::class)
        ->add(AuthorizationServices::class);
}
```

The examples assume your identity provider returns an `App\Models\User` implementing `IdentityInterface`. Atom resolves the request's authenticator when creating the scoped `Gate` service. Each check reads the current identity, so logging out takes effect immediately. Guests are denied before any policy runs.

## Invokable gates

Create `app/Authorization/EditArticle.php`.

```php
<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Models\Article;
use App\Models\User;

final class EditArticle
{
    public function __invoke(User $user, Article $article): bool
    {
        return $user->isAdmin || $article->authorId === $user->id;
    }
}
```

Inject `Atom\Authorization\Gate` into the handler. Pass the gate class and the article loaded for this request. Choose the gate class and policy method in application code. Never take them from request input.

```php
$editable = $gate->allows(EditArticle::class, $article);
$readOnly = $gate->denies(EditArticle::class, $article);
$gate->authorize(EditArticle::class, $article);
```

Call `authorize()` before saving. Denial throws `Atom\Authorization\AuthorizationException`, which the default error handler renders as HTTP 403 with the code `permission_denied`.

To check another identity without changing the signed-in user, use `$gate->forUser($otherUser)->allows(EditArticle::class, $article)`.

## Policies

Use a policy to group related checks. Atom resolves gates and policies through the request's DI container, including constructor dependencies. Public methods receive the identity first, followed by the supplied arguments. They must return a boolean.

```php
final readonly class ArticlePolicy
{
    public function __construct(private EditArticle $edit) {}

    public function create(User $user): bool
    {
        return $user->verified;
    }

    public function update(User $user, Article $article): bool
    {
        return ($this->edit)($user, $article);
    }
}
```

```php
$gate->authorize([ArticlePolicy::class, "create"]);
$gate->authorize([ArticlePolicy::class, "update"], $article);
```

## Route middleware

```php
use Atom\Authorization\Authorize;
use Atom\Identity\AuthenticateMiddleware;
use Atom\Router\Route;

Route::get("/articles/new", $handler)
    ->middleware(AuthenticateMiddleware::class)
    ->middleware(Authorize::gate([ArticlePolicy::class, "create"]));
```

Use `Authorize::gate(AccessAdmin::class)` for an invokable class. Middleware arguments are fixed when registering the route. For a resource selected by a route parameter, load it in the handler and call `authorize()` there.

With this ordering guests receive 401 and signed-in users without permission receive 403. Using only `Authorize` returns 403 for both.

## Page templates

```html
@if($this->can(\App\Authorization\EditArticle::class, $this->article))
    <button type="submit">Save article</button>
@endif
```

This controls visibility. Enforce the same permission in the action that writes the article.

## Typed gate interfaces

A shared PHP interface can enforce one specific signature. If several gates operate on articles, define an application interface and have each gate implement it.

```php
interface ArticleGate
{
    public function __invoke(User $user, Article $article): bool;
}
```

To replace an implementation through DI, declare `EditArticle implements ArticleGate`, register `$bindings->bind(ArticleGate::class)->to(EditArticle::class)->scoped()` in a service provider and check `$gate->allows(ArticleGate::class, $article)`. Concrete gates need no registration.
