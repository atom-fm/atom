<?php

declare(strict_types=1);

namespace App\Accounts;

use App\Identity\AppIdentityProvider;
use Atom\Identity\IdentityProviderInterface;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Modules\Accounts\AccountManagerInterface;
use Atom\Modules\Accounts\Accounts;
use Atom\Modules\Accounts\AccountsOptions;
use Atom\Modules\Tabler\Tabler;

final class AccountsModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        Tabler::register($context);
        $context->bind(IdentityProviderInterface::class)->to(AppIdentityProvider::class)->singleton();
        $context->bind(AccountManagerInterface::class)->to(AccountManager::class)->singleton();

        Accounts::module(new AccountsOptions(
            themeStylesheet: Tabler::STYLESHEET,
            loginTemplate: __DIR__ . "/Pages/login.atom.html",
            registerTemplate: __DIR__ . "/Pages/register.atom.html",
            forgotPasswordTemplate: __DIR__ . "/Pages/forgot-password.atom.html",
            resetPasswordTemplate: __DIR__ . "/Pages/reset-password.atom.html"
        ))->register($context);
    }
}
