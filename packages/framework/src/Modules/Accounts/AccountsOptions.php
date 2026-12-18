<?php

declare(strict_types=1);

namespace Atom\Modules\Accounts;

use Atom\Config\Options;
use Atom\Page\Page;

#[Options("ACCOUNTS_")]
final readonly class AccountsOptions
{
    /**
     * @param class-string<Page>|null $loginPage
     * @param class-string<Page>|null $registerPage
     * @param class-string<Page>|null $forgotPasswordPage
     * @param class-string<Page>|null $resetPasswordPage
     */
    public function __construct(
        public string $title = "Sign in",
        public string $afterLogin = "/",
        public string $afterLogout = "/",
        public int $loginMaxAttempts = 5,
        public int $loginWindowSeconds = 60,
        public int $registerMaxAttempts = 5,
        public int $registerWindowSeconds = 60,
        public int $forgotPasswordMaxAttempts = 3,
        public int $forgotPasswordWindowSeconds = 60,
        public int $resetPasswordMaxAttempts = 5,
        public int $resetPasswordWindowSeconds = 60,
        public ?string $loginTemplate = null,
        public ?string $registerTemplate = null,
        public ?string $forgotPasswordTemplate = null,
        public ?string $resetPasswordTemplate = null,
        public string $themeStylesheet = "",
        public bool $pages = true,
        public ?string $loginPage = null,
        public ?string $registerPage = null,
        public ?string $forgotPasswordPage = null,
        public ?string $resetPasswordPage = null
    ) {
    }
}
