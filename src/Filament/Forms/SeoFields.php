<?php

namespace Melasistema\MelaCms\Filament\Forms;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Melasistema\MelaCms\Labels;

/**
 * The form section where an editor writes what search engines and social
 * networks show for a record. Everything is optional and saved in the `seo`
 * JSON column of a model with the HasSeo trait.
 *
 *     SeoFields::make()
 */
class SeoFields
{
    public static function make(string $column = 'seo'): Section
    {
        return Section::make(Labels::get('seo.section'))
            ->description(Labels::get('seo.section_help'))
            ->collapsible()
            ->collapsed()
            ->schema([
                Translations::make([
                    TextInput::make("{$column}.title")
                        ->label(Labels::get('seo.title'))
                        ->helperText(Labels::get('seo.title_help'))
                        ->maxLength(255),
                    Textarea::make("{$column}.description")
                        ->label(Labels::get('seo.description'))
                        ->helperText(Labels::get('seo.description_help'))
                        ->rows(3)
                        ->maxLength(300),
                ]),
                MediaPicker::make("{$column}.image")
                    ->label(Labels::get('seo.image'))
                    ->helperText(Labels::get('seo.image_help'))
                    ->images(),
                Toggle::make("{$column}.noindex")
                    ->label(Labels::get('seo.noindex'))
                    ->helperText(Labels::get('seo.noindex_help')),
            ]);
    }
}
