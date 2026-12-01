<?php

namespace Melasistema\MelaCms\Filament\Pages\Auth;

use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Password;
use Melasistema\MelaCms\Labels;

/**
 * Where the link of the email leads: the new password is chosen here.
 */
class ResetPassword extends BaseResetPassword
{
    #[Exposed]
    public function resetPassword(): ?PasswordResetResponse
    {
        // Laravel has these answers in English only. The ones of the site, in
        // its lang/{locale}/passwords.php, are kept.
        $answers = [
            Password::PASSWORD_RESET => Labels::get('password_reset.changed'),
            Password::INVALID_TOKEN => Labels::get('password_reset.link_invalid'),
            Password::INVALID_USER => Labels::get('password_reset.link_invalid'),
        ];

        foreach ($answers as $key => $text) {
            if (! Lang::hasForLocale($key)) {
                Lang::addLines([$key => $text], app()->getLocale());
            }
        }

        return parent::resetPassword();
    }
}
