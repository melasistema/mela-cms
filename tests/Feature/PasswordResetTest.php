<?php

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Panel;
use Illuminate\Auth\Events\PasswordReset as PasswordChanged;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Melasistema\MelaCms\Filament\AdminPanelProvider;
use Melasistema\MelaCms\Filament\Pages\Auth\RequestPasswordReset;
use Melasistema\MelaCms\Filament\Pages\Auth\ResetPassword;
use Melasistema\MelaCms\Labels;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Mail\PasswordReset;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\User;

beforeEach(function () {
    $this->install();
    Filament::setCurrentPanel('admin');
    config(['mail.default' => 'array', 'app.url' => 'http://localhost']);
    app('cache')->flush();
});

/** Ask for a link; what is deferred waits until afterResponse(). */
function ask(string $email = 'luca@example.com'): Testable
{
    app('cache')->flush();
    test()->withoutExceptionHandling();

    $page = Livewire::test(RequestPasswordReset::class)->set('data.email', $email)->call('request')->assertHasNoFormErrors();

    afterResponse();

    return $page;
}

function afterResponse(): void
{
    app(DeferredCallbackCollection::class)->invoke();
}

/** The address of a link, as the email of a request from this host holds it. */
function linkFrom(string $root): string
{
    Mail::fake();
    DB::table('password_reset_tokens')->delete();

    $request = Request::create($root.'/livewire/update', 'POST');
    $page = new class extends RequestPasswordReset
    {
        public function link(array $credentials): void
        {
            $this->sendLink($credentials, Filament::getPanel('admin'), 'en');
        }
    };

    $before = request();
    app()->instance('request', $request);
    // As in a request that has made other addresses before and makes more after.
    $login = route('filament.admin.auth.login');
    $page->link(['email' => 'luca@example.com']);
    expect(route('filament.admin.auth.login'))->toBe($login);
    app()->instance('request', $before);

    return Mail::sent(PasswordReset::class)->first()->url;
}

/** @return array{email: string, token: string} */
function parameters(string $url): array
{
    parse_str(parse_url($url, PHP_URL_QUERY), $parameters);

    return ['email' => $parameters['email'], 'token' => $parameters['token']];
}

function choose(string $url, string $password = 'new-password'): Testable
{
    app('cache')->flush();

    return Livewire::test(ResetPassword::class, parameters($url))
        ->fillForm(['password' => $password, 'passwordConfirmation' => $password])
        ->call('resetPassword');
}

it('offers the link on the login page', function () {
    $this->get('/admin/login')->assertOk()->assertSee('/admin/password-reset/request');
    $this->get('/admin/password-reset/request')->assertOk();
});

it('sends a link that changes the password, once', function () {
    Mail::fake();
    Event::fake([PasswordChanged::class]);
    $user = User::first();
    $user->forceFill(['remember_token' => 'old'])->save();

    ask();

    Mail::assertSentCount(1);
    $mail = Mail::sent(PasswordReset::class)->first();
    expect($mail->hasTo('luca@example.com'))->toBeTrue();

    $this->get($mail->url)->assertOk();
    choose($mail->url)->assertHasNoFormErrors()->assertRedirect('/admin/login');

    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe('old');
    Event::assertDispatched(PasswordChanged::class);

    choose($mail->url, 'third-password')->assertNoRedirect();
    expect(Hash::check('new-password', $user->refresh()->password))->toBeTrue();
});

it('asks for a password as long as the rules want, written twice', function () {
    $link = linkFrom('http://localhost');

    choose($link, 'short')->assertHasFormErrors(['password']);

    expect(Hash::check('correct-horse', User::first()->password))->toBeTrue();
});

it('refuses a link that was changed or has expired', function () {
    $link = linkFrom('http://localhost');

    $this->get(str_replace('luca', 'mario', $link))->assertForbidden();

    $this->travel(61)->minutes();
    choose($link)->assertNoRedirect();

    expect(Hash::check('correct-horse', User::first()->password))->toBeTrue();
});

it('sends without a queue worker', function () {
    Queue::fake();
    $sent = app('mailer')->getSymfonyTransport();

    ask();

    Queue::assertNothingPushed();
    expect($sent->messages())->toHaveCount(1);
});

it('sends only after the response', function () {
    Mail::fake();

    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'luca@example.com'])->call('request');
    $waiting = count(app(DeferredCallbackCollection::class));
    Mail::assertNothingSent();

    expect($waiting)->toBe(1)
        ->and(app(DeferredCallbackCollection::class)->first()->always)->toBeTrue();

    afterResponse();
    Mail::assertSentCount(1);
});

it('gives the same answer whether there is an account or not', function (string $email) {
    Mail::fake();
    User::create(['name' => 'Customer', 'email' => 'customer@example.com', 'password' => Hash::make('old-password')]);

    ask($email)->assertNotified(
        Notification::make()
            ->title(Labels::get('password_reset.sent'))
            ->body(Labels::get('password_reset.sent_help'))
            ->success()
            ->persistent(),
    );

    $email === 'luca@example.com' ? Mail::assertSentCount(1) : Mail::assertNothingSent();
})->with([
    'an account' => 'luca@example.com',
    'no account' => 'nobody@example.com',
    'an account without access to the panel' => 'customer@example.com',
]);

it('does not change the password of an account that lost its access', function () {
    $link = linkFrom('http://localhost');
    User::first()->syncRoles([]);

    choose($link)->assertNoRedirect();

    expect(Hash::check('correct-horse', User::first()->password))->toBeTrue();
});

it('sends one link a minute to an account, and answers the same', function () {
    Mail::fake();

    ask();
    ask()->assertNotified(Labels::get('password_reset.sent'));

    Mail::assertSentCount(1);
});

it('answers two requests a minute from one visitor', function () {
    Mail::fake();
    $page = Livewire::test(RequestPasswordReset::class);

    foreach (['one@example.com', 'two@example.com', 'luca@example.com'] as $email) {
        $page->fillForm(['email' => $email])->call('request');
    }

    afterResponse();
    Mail::assertNothingSent();
});

it('reports a mail that could not leave, and lets the next request try again', function () {
    Exceptions::fake();
    config(['mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1], 'mail.default' => 'broken']);

    ask()->assertNotified(Labels::get('password_reset.sent'));

    expect(Exceptions::reported())->toHaveCount(1)
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
});

it('says that a live site cannot send email, whoever asks', function (string $email, string $mailer) {
    Mail::fake();
    config(['mail.default' => $mailer]);
    app()->detectEnvironment(fn () => 'production');

    ask($email)->assertNotified(Labels::get('password_reset.no_mail'));

    Mail::assertNothingSent();
    expect(DB::table('password_reset_tokens')->count())->toBe(0);
})->with(['luca@example.com', 'nobody@example.com'])->with(['log', 'array', 'missing']);

it('sends from a live site that has a mail server', function () {
    Mail::fake();
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp']);
    app()->detectEnvironment(fn () => 'production');

    ask();

    Mail::assertSentCount(1);
});

it('never makes a link to a host that is not the one of the site', function (string $url, string $asked, string $expected) {
    config(['app.url' => $url]);

    expect(linkFrom($asked))->toStartWith($expected.'/admin/password-reset/reset?');
})->with([
    'the site' => ['https://example.com', 'https://example.com', 'https://example.com'],
    'the site, behind a proxy that ends https' => ['https://example.com', 'http://example.com', 'http://example.com'],
    'with www' => ['https://example.com', 'https://www.example.com', 'https://www.example.com'],
    'without www' => ['https://www.example.com', 'https://example.com', 'https://example.com'],
    'another host' => ['https://example.com', 'http://evil.test', 'https://example.com'],
    'a host that ends the same' => ['https://example.com', 'https://evil-example.com', 'https://example.com'],
    'a subdomain' => ['https://example.com', 'https://it.example.com', 'https://example.com'],
    'another port' => ['https://example.com', 'https://example.com:8443', 'https://example.com'],
    'a site on a port' => ['http://example.com:8000', 'http://example.com:8000', 'http://example.com:8000'],
]);

it('makes a link that opens when it was asked from another host', function () {
    $link = linkFrom('http://evil.test');

    $this->get($link)->assertOk();
});

it('keeps the local address only on the computer of the developer', function (string $environment, string $asked, string $expected) {
    config(['app.url' => 'http://site.test']);
    app()->detectEnvironment(fn () => $environment);

    expect(linkFrom($asked))->toStartWith($expected.'/admin/');
})->with([
    ['local', 'http://127.0.0.1:8000', 'http://127.0.0.1:8000'],
    ['local', 'http://localhost:8000', 'http://localhost:8000'],
    // A server left on APP_ENV=local.
    ['local', 'http://evil.test', 'http://site.test'],
    ['local', 'http://localhost.evil.test', 'http://site.test'],
    ['production', 'http://127.0.0.1:8000', 'http://site.test'],
]);

it('writes the email in the admin language, with the name of the site', function () {
    app(Languages::class)->update(['en'], 'en', 'it');
    app(Settings::class)->set('site', ['name' => ['en' => 'Rossi & <b>Figli</b>']]);
    app()->setLocale('it');
    $transport = app('mailer')->getSymfonyTransport();

    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'luca@example.com'])->call('request');
    // What is deferred does not depend on the language the request ends in.
    app()->setLocale('en');
    afterResponse();

    $mail = $transport->messages()->first()->getOriginalMessage();

    expect($mail->getSubject())->toBe('Scegli una nuova password per Rossi & <b>Figli</b>')
        ->and($mail->getHtmlBody())->toContain('entro 60 minuti')->toContain('Rossi &amp; &lt;b&gt;Figli&lt;/b&gt;')
        ->not->toContain('<b>Figli')->not->toContain('All rights')->not->toContain('password_reset.')
        ->and($mail->getTextBody())->toContain('entro 60 minuti')->toContain('Rossi & <b>Figli</b>')->not->toContain('&amp;');

    // Every address in the HTML opens too: the button, and the one to copy.
    preg_match_all('~href="(http://localhost/admin/[^"]+)"[^>]*>\s*([^<]+)<~', $mail->getHtmlBody(), $links);
    expect($links[1])->toHaveCount(2);

    foreach ([...$links[1], $links[2][1]] as $link) {
        $this->get(html_entity_decode(trim($link)))->assertOk();
    }

    preg_match('~http://localhost/admin/\S+?(?=[>\s])~', $mail->getTextBody(), $found);
    $this->get($found[0])->assertOk();
});

it('tells the result in the admin language, and keeps the texts of the site', function () {
    app()->setLocale('it');
    $link = linkFrom('http://localhost');

    choose($link)->assertNotified('La password è stata cambiata. Ora puoi accedere con quella nuova.');
    choose($link)->assertNotified('Questo link non è più valido. Richiedine uno nuovo.');

    Lang::addLines(['passwords.token' => 'Link scaduto'], 'de');
    app()->setLocale('de');
    choose($link)->assertNotified('Link scaduto');
});

it('ends the other sessions of the account', function () {
    $user = User::first();
    $this->actingAs($user)->get('/admin')->assertOk();

    $user->forceFill(['password' => Hash::make('new-password')])->save();

    $this->get('/admin')->assertRedirect('/admin/login');
});

it('is removed or replaced by the panel provider of the site', function () {
    $provider = new class(app()) extends AdminPanelProvider
    {
        public function panel(Panel $panel): Panel
        {
            return parent::panel($panel)->passwordReset(null, null);
        }
    };

    expect($provider->panel(Panel::make())->hasPasswordReset())->toBeFalse()
        ->and((new AdminPanelProvider(app()))->panel(Panel::make())->hasPasswordReset())->toBeTrue();
});
