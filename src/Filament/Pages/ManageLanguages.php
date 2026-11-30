<?php

namespace Melasistema\MelaCms\Filament\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Arr;
use Melasistema\MelaCms\Labels;
use Melasistema\MelaCms\Languages;

/**
 * Where an admin chooses the languages of the site, which of them is the
 * default, and the language of the admin panel.
 *
 * A site that needs something else extends this class and names its class
 * under `pages` in config/mela-cms.php.
 */
class ManageLanguages extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLanguage;

    protected static ?string $slug = 'languages';

    public function getTitle(): string|Htmlable
    {
        return static::$title ?? Labels::get('languages.title');
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? static::$title ?? Labels::get('languages.title');
    }

    public function mount(): void
    {
        $languages = app(Languages::class);

        $this->form->fill([
            'locales' => $languages->all(),
            'default' => $languages->default(),
            'admin' => $languages->admin(),
        ]);
    }

    public static function formComponents(): array
    {
        return [
            Select::make('locales')
                ->label(Labels::get('languages.locales'))
                ->helperText(Labels::get('languages.locales_help'))
                ->options(fn () => app(Languages::class)->available())
                ->multiple()
                ->required()
                ->live(),
            Select::make('default')
                ->label(Labels::get('languages.default'))
                ->helperText(Labels::get('languages.default_help'))
                ->options(fn (Get $get) => Arr::only(app(Languages::class)->available(), $get('locales') ?? []))
                ->required()
                ->native(false),
            Select::make('admin')
                ->label(Labels::get('languages.admin'))
                ->helperText(Labels::get('languages.admin_help'))
                ->options(fn () => app(Languages::class)->availableForAdmin())
                ->required()
                ->searchable()
                ->native(false),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();

        app(Languages::class)->update($data['locales'], $data['default'], $data['admin']);

        $this->notifySaved();

        // Reloaded so the panel shows in the admin language just chosen.
        $this->redirect(static::getUrl());
    }
}
