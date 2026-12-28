<?php

declare(strict_types=1);

namespace App\Pages;

use App\Authorization\ViewProfile;
use App\Layout;
use App\Models\User;
use Atom\Authorization\Gate;
use Atom\Hydrator\Attributes\FromBody;
use Atom\Hydrator\Attributes\FromRoute;
use Atom\Identity\AuthenticateMiddleware;
use Atom\Identity\AuthenticatorInterface;
use Atom\Page\ActionResult;
use Atom\Page\Page;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Security\CsrfMiddleware;
use Atom\Validation\Rules\MaxLength;
use Atom\Validation\Rules\Required;

#[PageRoute("/profile/{id}", middleware: [AuthenticateMiddleware::class, CsrfMiddleware::class])]
final class ProfilePage extends Page
{
    public ?string $layout = Layout::class;
    public string $title = "My profile";
    public string $email;
    public string $joined;
    private readonly User $user;

    #[FromBody]
    #[Required("Enter a display name.")]
    #[MaxLength(100, "Use 100 characters or fewer.")]
    public string $name = "";

    public function __construct(#[FromRoute] int $id, Gate $gate, AuthenticatorInterface $auth)
    {
        // Both the page and its actions must authorize the ID from the URL.
        $gate->authorize(ViewProfile::class, $id);

        $this->user = $auth->identity();
        $this->email = $this->user->email;
        $this->joined = $this->user->createdAt->format("F j, Y");
    }

    public function get(): void
    {
        $this->name = $this->user->name;
    }

    #[PageAction("save")]
    public function save(): ?ActionResult
    {
        $this->name = trim($this->name);
        if (!$this->validate()) {
            return null;
        }

        User::updateById($this->user->id, ["name" => $this->name]);
        return ActionResult::saved("Profile updated.", $this->url());
    }
}
