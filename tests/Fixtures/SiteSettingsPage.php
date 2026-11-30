<?php

namespace Melasistema\MelaCms\Tests\Fixtures;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Melasistema\MelaCms\Filament\Forms\Translations;
use Melasistema\MelaCms\Filament\Pages\ManageSettings;

/**
 * Stands in for a site's own Settings page, with fields of its own.
 */
class SiteSettingsPage extends ManageSettings
{
    public static function formComponents(): array
    {
        return [
            ...parent::formComponents(),
            TextInput::make('booking_url')->url(),
            KeyValue::make('hours'),
            KeyValue::make('contact.offices'),
            KeyValue::make('hidden')->hidden()->dehydratedWhenHidden(),
            Translations::make([KeyValue::make('labels')]),
            Group::make([
                TextInput::make('shop.currency'),
                KeyValue::make('shop.fees'),
            ])->hidden(fn (): bool => (bool) config('test.hide_shop')),
        ];
    }
}
