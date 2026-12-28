# Atom Starter

This app uses the local Framework package in the Atom monorepo. Use PHP 8.4 with PDO SQLite and Composer.

## First run

```powershell
composer install
Copy-Item .env.example .env
php atom migrate
php -S 127.0.0.1:8042 -t public
```

Open [Starter notes](http://127.0.0.1:8042/) or [create an account](http://127.0.0.1:8042/account/register). Accounts and the local mail inbox use SQLite. The notes come from [Notes.php](app/Notes.php).

## Where to edit

| Change | File or folder |
| --- | --- |
| Navigation and shared Tabler layout | [app/Layout.atom.html](app/Layout.atom.html) |
| Note list and detail pages | [app/Pages](app/Pages) |
| Sign in, registration and password recovery | [app/Accounts/Pages](app/Accounts/Pages) |
| Account configuration and page paths | [app/Accounts/AccountsModule.php](app/Accounts/AccountsModule.php) |
| Account storage and reset links | [app/Accounts/AccountManager.php](app/Accounts/AccountManager.php) |
| Profile ownership check | [app/Authorization/ViewProfile.php](app/Authorization/ViewProfile.php) |
| Email HTML | [app/Mail/PasswordResetMail.atom.html](app/Mail/PasswordResetMail.atom.html) |
| Shared email layout | [app/Mail/EmailLayout.atom.html](app/Mail/EmailLayout.atom.html) |
| Subject and plain-text email | [app/Mail/PasswordResetMail.php](app/Mail/PasswordResetMail.php) |
| Shared error layout | [app/Errors/ErrorLayout.atom.html](app/Errors/ErrorLayout.atom.html) |
| Error page content | [404](app/Errors/NotFoundPage.atom.html) and [default](app/Errors/DefaultErrorPage.atom.html) |
| API route, services and modules | [app/Application.php](app/Application.php) |

Accounts uses Atom's form actions, CSRF protection and rate limits. Keep the hidden inputs and field names when changing the forms.

## Try authorization

Sign in and choose **My profile** in the header. Edit your display name and choose **Save changes**. The form accepts a trimmed name of 1–100 characters. Email stays read-only because it identifies the account for sign-in and password recovery.

Change the numeric ID in `/profile/{id}` to a different number. You should get HTTP 403 even if the other account does not exist. Sign out and open the same URL to see HTTP 401.

[Application.php](app/Application.php) registers `AuthorizationServices`. The [layout](app/Layout.atom.html) uses `$this->page->can()` to show the link. The [ProfilePage](app/Pages/ProfilePage.php) constructor calls `$gate->authorize(ViewProfile::class, $id)` for both GET and POST. The [invokable gate](app/Authorization/ViewProfile.php) compares the signed-in user's ID with the ID bound from the route. The [form](app/Pages/ProfilePage.atom.html) includes a CSRF token, and the save action updates only the signed-in user's name. See [Authorization](../../docs/Authorization.md) for policies and route middleware.

## Local previews

Set `APP_ENV=local` and `APP_DEBUG=true` to enable the [mail inbox](http://127.0.0.1:8042/_atom/mail) and the [404](http://127.0.0.1:8042/preview/errors/404) and [500](http://127.0.0.1:8042/preview/errors/500) previews. The error previews return their actual HTTP status.

To try the inbox, [register an account](http://127.0.0.1:8042/account/register), sign out and [request a password reset](http://127.0.0.1:8042/account/forgot-password) for that address. Open the captured message in **Mail inbox**. Copy the link from **Plain text** into a new tab to complete the reset outside the sandbox.

To customize another status, copy the [NotFoundPage class](app/Errors/NotFoundPage.php) and its adjacent template, rename both, and add the new class to the `pages` map in [Application::errorPages()](app/Application.php). The previews use the same mapping. Normal errors show the Framework diagnostics while debugging.

Use `ATOM_DEVTOOLS` and `ATOM_API_EXPLORER` to switch the toolbar and [API Explorer](http://127.0.0.1:8042/atom/api/explorer) on or off independently in local debug mode. In Explorer, select **Try** and **Send** to call [GET /api/notes](http://127.0.0.1:8042/api/notes).

## Mail and deployment

In local debug mode, `MailPreviewModule` captures messages and attachments in `storage/mail.sqlite` regardless of `MAIL_DSN`. Keep this file private because it contains reset links. Messages expire after seven days and are removed on the next capture.

Outside local debug mode, the sample `MAIL_DSN=null://null` discards outgoing mail. Set `MAIL_DSN`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` for delivery. Set `APP_URL` to the site's trusted origin, including the port if needed, so password reset links reach the correct app.

Keep the development server on loopback. For deployment use `public/` as the document root, set `APP_ENV=production` and `APP_DEBUG=false`, and use an HTTPS origin.
