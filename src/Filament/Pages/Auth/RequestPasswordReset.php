<?php

namespace Melasistema\MelaCms\Filament\Pages\Auth;

use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Melasistema\MelaCms\Labels;
use Melasistema\MelaCms\Mail\PasswordReset;
use SensitiveParameter;
use Throwable;

use function Illuminate\Support\defer;

/**
 * "Forgot password?" of the login page.
 *
 * Unlike Filament's own page it sends without a queue worker, which a shared
 * host does not have, and its answer is the same for every address: whether
 * an account exists is never told. A site replaces it in its panel provider,
 * or removes it with ->passwordReset(null, null).
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    #[Exposed]
    public function request(): void
    {
        try {
            $this->rateLimit(2);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        $credentials = $this->getCredentialsFromFormData($this->form->getState());

        if (! $this->canSendMail()) {
            Notification::make()
                ->title(Labels::get('password_reset.no_mail'))
                ->body(Labels::get('password_reset.no_mail_help'))
                ->danger()
                ->send();

            return;
        }

        $panel = Filament::getCurrentOrDefaultPanel();
        $locale = app()->getLocale();

        // After the response: the time it takes does not tell whether there
        // is an account, and nobody waits for the mail server.
        defer(fn () => $this->sendLink($credentials, $panel, $locale))->always();

        $this->getSentNotification(Password::RESET_LINK_SENT)?->send();

        $this->form->fill();
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    protected function sendLink(array $credentials, Panel $panel, string $locale): void
    {
        $broker = Password::broker($panel->getAuthPasswordBroker());
        $account = null;

        try {
            $broker->sendResetLink($credentials, function (CanResetPassword $user, #[SensitiveParameter] string $token) use ($panel, $locale, &$account): void {
                if ($user instanceof FilamentUser && ! $user->canAccessPanel($panel)) {
                    return;
                }

                $account = $user;

                // To the address of the account, never to the one that was typed.
                Mail::to($user->getEmailForPasswordReset())
                    ->locale($locale)
                    ->send(new PasswordReset($this->resetUrl($panel, $user, $token), $this->minutes($panel)));

                event(new PasswordResetLinkSent($user));
            });
        } catch (Throwable $exception) {
            report($exception);

            // The link did not leave: the next request must not be refused as
            // too early.
            if ($account !== null && $broker instanceof PasswordBroker) {
                rescue(fn () => $broker->deleteToken($account));
            }
        }
    }

    /**
     * The browser chooses the Host header, so a link is made with it only when
     * it is the address of the site. With any other the link leads to APP_URL:
     * it never takes the token to a server somebody else named.
     */
    protected function resetUrl(Panel $panel, CanResetPassword $user, #[SensitiveParameter] string $token): string
    {
        /** @var UrlGenerator $url */
        $url = clone app('url');
        $url->setRequest(request());

        $site = (string) config('app.url');
        $host = parse_url($site, PHP_URL_HOST).(($port = parse_url($site, PHP_URL_PORT)) ? ":{$port}" : '');

        if (! $this->isOwnComputer() && $this->withoutWww(request()->getHttpHost()) !== $this->withoutWww($host)) {
            $url->useOrigin($site);
            $url->forceScheme(parse_url($site, PHP_URL_SCHEME) ?: 'https');
        }

        return $url->signedRoute($panel->generateRouteName('auth.password-reset.reset'), [
            'email' => $user->getEmailForPasswordReset(),
            'token' => $token,
        ]);
    }

    /**
     * The address of `php artisan serve`, which is often not APP_URL. No other
     * host, for the case of a server left on APP_ENV=local.
     */
    private function isOwnComputer(): bool
    {
        return app()->isLocal() && in_array(request()->getHost(), ['localhost', '127.0.0.1'], true);
    }

    private function withoutWww(string $host): string
    {
        return Str::chopStart(Str::lower($host), 'www.');
    }

    private function minutes(Panel $panel): int
    {
        $broker = $panel->getAuthPasswordBroker() ?? config('auth.defaults.passwords');

        return (int) config("auth.passwords.{$broker}.expire", 60);
    }

    /**
     * On a server a mailer that writes to the log delivers nothing, and would
     * leave working links in a file.
     */
    protected function canSendMail(): bool
    {
        $mailer = config('mail.default');

        return ! app()->isProduction()
            || ! in_array(config("mail.mailers.{$mailer}.transport"), [null, 'log', 'array'], true);
    }

    protected function getSentNotification(string $status): ?Notification
    {
        return Notification::make()
            ->title(Labels::get('password_reset.sent'))
            ->body(Labels::get('password_reset.sent_help'))
            ->success()
            ->persistent();
    }
}
