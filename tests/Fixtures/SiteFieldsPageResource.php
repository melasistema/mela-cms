<?php

namespace Melasistema\MelaCms\Tests\Fixtures;

use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Melasistema\MelaCms\Filament\Forms\Translations;
use Melasistema\MelaCms\Filament\Resources\Pages\PageResource;

/**
 * A site with fields of its own for one template, and others for every page.
 */
class SiteFieldsPageResource extends PageResource
{
    public static function formComponents(): array
    {
        return [
            ...parent::formComponents(),
            TextInput::make('fields.hero.link')
                ->visible(fn (Get $get): bool => $get('template') === 'home'),
            Translations::make([
                TextInput::make('fields.hero.button'),
            ]),
            KeyValue::make('fields.specs'),
            Repeater::make('fields.steps')
                ->schema([TextInput::make('label')]),
        ];
    }
}
