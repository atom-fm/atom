<?php

declare(strict_types=1);

namespace App;

use Atom\Config\Env;
use Atom\Identity\AuthenticatorInterface;
use Atom\Modules\Tabler\Tabler;
use Atom\Page\Page;
use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class Layout extends TemplateComponent
{
    public Page $page;
    public Fragment|TemplateFragment|null $content = null;
    public string $stylesheet = Tabler::STYLESHEET;
    public ?int $userId;
    public bool $preview;
    public bool $explorer;

    public function __construct(AuthenticatorInterface $auth)
    {
        $this->userId = $auth->identity()?->identifier();
        $this->preview = Application::localDebug();
        $this->explorer = $this->preview && Env::bool("ATOM_API_EXPLORER");
    }
}
