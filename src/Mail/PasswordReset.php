<?php

namespace Melasistema\MelaCms\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Melasistema\MelaCms\Labels;
use Melasistema\MelaCms\Settings;
use SensitiveParameter;

/**
 * The link to choose a new password. A site changes its look in
 * resources/views/vendor/mela-cms/mail/password-reset.blade.php.
 */
class PasswordReset extends Mailable
{
    public string $site;

    public function __construct(#[SensitiveParameter] public string $url, public int $minutes)
    {
        $this->site = (string) app(Settings::class)->translated('site.name', config('app.name'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: Labels::get('password_reset.mail_subject', ['site' => $this->site]));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mela-cms::mail.password-reset');
    }
}
