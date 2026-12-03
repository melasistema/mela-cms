<?php

namespace Melasistema\MelaCms\Tests\Fixtures;

use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Melasistema\MelaCms\Filament\Forms\SeoFields;
use Melasistema\MelaCms\Models\Page;

/**
 * A resource of a site whose edit page forgot KeepsHiddenValues: its form
 * shows part of the `seo` column.
 */
class PlainPageResource extends Resource
{
    protected static ?string $model = Page::class;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('template'),
            SeoFields::make(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'edit' => EditPlainPage::route('/{record}/edit'),
        ];
    }
}
