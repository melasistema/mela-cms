<?php

namespace Melasistema\MelaCms\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\UnorderedList;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Melasistema\MelaCms\Filament\Forms\MediaPicker;
use Melasistema\MelaCms\Filament\Forms\Translations;
use Melasistema\MelaCms\FormValues;
use Melasistema\MelaCms\Install\Changelog;
use Melasistema\MelaCms\Install\CoreVersion;
use Melasistema\MelaCms\Labels;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Seo;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\SiteRoutes;
use Melasistema\MelaCms\Timezone;
use RuntimeException;

/**
 * Where an admin fills in what every site has: its name, description, home
 * page and share image, the contact details and the social profiles.
 *
 * Everything in the form is saved under `site`, each field at its own name:
 * the field `contact.email` is read back as `site.contact.email`. A site adds
 * its own settings by extending this class, adding fields to formComponents(),
 * and naming its class under `pages` in config/mela-cms.php.
 *
 * Below the form, outside what is saved, the page shows the MelaCMS version
 * of the site and what it brought. On a local site it can also look for a
 * newer version, which is installed with `php artisan mela:update`.
 */
class ManageSettings extends SettingsPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $slug = 'settings';

    /**
     * The newest MelaCMS release, once looked for and newer than the site's.
     */
    #[Locked]
    public ?string $newerCore = null;

    public function getTitle(): string|Htmlable
    {
        return static::$title ?? Labels::get('settings.title');
    }

    public static function getNavigationLabel(): string
    {
        return static::$navigationLabel ?? static::$title ?? Labels::get('settings.title');
    }

    public function mount(): void
    {
        $this->form->fill(app(Settings::class)->get('site', []));
    }

    public static function formComponents(): array
    {
        return [
            Section::make(Labels::get('settings.site'))
                ->schema([
                    Translations::make([
                        TextInput::make('name')
                            ->label(Labels::get('settings.name'))
                            ->placeholder(config('app.name'))
                            ->maxLength(255),
                        Textarea::make('description')
                            ->label(Labels::get('settings.description'))
                            ->helperText(Labels::get('settings.description_help'))
                            ->rows(3)
                            ->maxLength(300),
                    ]),
                    Select::make('home_page')
                        ->label(Labels::get('settings.home_page'))
                        ->helperText(Labels::get('settings.home_page_help'))
                        ->options(fn (): array => Page::query()->get()->mapWithKeys(fn (Page $page): array => [$page->getKey() => $page->title])->all())
                        ->searchable()
                        // A page that was deleted would fail the validation of
                        // the whole form.
                        ->afterStateHydrated(function (Select $component, mixed $state): void {
                            if (filled($state) && Page::query()->whereKey($state)->doesntExist()) {
                                $component->state(null);
                            }
                        })
                        ->visible(fn (): bool => static::servesPages()),
                    Callout::make(Labels::get('settings.home_route'))
                        ->key('home_route')
                        ->description(Labels::get('settings.home_route_help'))
                        ->warning()
                        ->visible(fn (): bool => static::servesPages() && SiteRoutes::answer('/')),
                    Select::make('timezone')
                        ->label(Labels::get('settings.timezone'))
                        ->helperText(Labels::get('settings.timezone_help'))
                        ->placeholder(fn (): string => Timezone::default())
                        ->options(fn (): array => Timezone::available())
                        ->searchable()
                        // One that does not exist would fail the validation of
                        // the whole form.
                        ->afterStateHydrated(function (Select $component, mixed $state): void {
                            if ($state !== Timezone::chosen()) {
                                $component->state(null);
                            }
                        }),
                    MediaPicker::make('share_image')
                        ->label(Labels::get('settings.image'))
                        ->helperText(Labels::get('settings.image_help'))
                        ->images(),
                ]),
            Section::make(Labels::get('seo.section'))
                ->schema([
                    TextInput::make('seo.title_format')
                        ->label(Labels::get('settings.title_format'))
                        ->helperText(Labels::get('settings.title_format_help'))
                        ->placeholder(Seo::DEFAULT_TITLE_FORMAT)
                        ->maxLength(100),
                    Toggle::make('seo.noindex')
                        ->label(Labels::get('settings.noindex'))
                        ->helperText(Labels::get('settings.noindex_help')),
                ]),
            Section::make(Labels::get('settings.contact'))
                ->columns(2)
                ->schema([
                    TextInput::make('contact.email')
                        ->label(Labels::get('settings.email'))
                        ->email()
                        ->maxLength(255),
                    TextInput::make('contact.phone')
                        ->label(Labels::get('settings.phone'))
                        ->tel()
                        ->maxLength(50),
                    Textarea::make('contact.address')
                        ->label(Labels::get('settings.address'))
                        ->rows(3)
                        ->columnSpanFull(),
                ]),
            Section::make(Labels::get('settings.social'))
                ->description(Labels::get('settings.social_help'))
                ->columns(2)
                ->schema(array_map(
                    fn (string $network, string $label) => TextInput::make("social.{$network}")
                        ->label($label)
                        ->url()
                        ->maxLength(255),
                    array_keys(static::socialNetworks()),
                    static::socialNetworks(),
                )),
        ];
    }

    /**
     * Whether the site has pages to choose a home page from.
     */
    protected static function servesPages(): bool
    {
        return (bool) config('mela-cms.public_pages') && config('mela-cms.resources.pages') !== null;
    }

    /**
     * @return array<string, string>
     */
    public static function socialNetworks(): array
    {
        return [
            'facebook' => 'Facebook',
            'instagram' => 'Instagram',
            'linkedin' => 'LinkedIn',
            'x' => 'X',
            'youtube' => 'YouTube',
            'tiktok' => 'TikTok',
        ];
    }

    /**
     * @return array<Component>
     */
    protected function afterForm(): array
    {
        $installed = app(CoreVersion::class)->installed();
        $entries = $installed === null ? [] : app(Changelog::class)->of($installed);

        return [
            Section::make('MelaCMS')
                ->key('core')
                ->description($installed === null
                    ? Labels::get('core.development')
                    : Labels::get('core.version', ['version' => $installed]))
                ->afterHeader([
                    Action::make('checkCore')
                        ->label(Labels::get('core.check'))
                        ->link()
                        ->visible($installed !== null && app()->isLocal())
                        ->action(fn () => $this->checkCore($installed)),
                ])
                ->schema([
                    Callout::make(fn (): string => Labels::get('core.available', ['version' => (string) $this->newerCore]))
                        ->description(Labels::get('core.available_help'))
                        ->info()
                        ->footer([
                            Text::make('php artisan mela:update')
                                ->fontFamily(FontFamily::Mono)
                                ->copyable(),
                        ])
                        ->visible(fn (): bool => $this->newerCore !== null),
                    Text::make(Labels::get('core.whats_new', ['version' => (string) $installed]))
                        ->weight(FontWeight::SemiBold)
                        ->visible($entries !== []),
                    UnorderedList::make(array_map(
                        fn (string $entry) => Text::make(new HtmlString(Str::inlineMarkdown($entry, ['html_input' => 'escape']))),
                        $entries,
                    ))->visible($entries !== []),
                ]),
        ];
    }

    /**
     * Asks Composer for the newest release, which takes a few seconds, so only
     * when the button is pressed.
     */
    protected function checkCore(string $installed): void
    {
        try {
            $latest = app(CoreVersion::class)->latest();
        } catch (RuntimeException $exception) {
            Notification::make()
                ->danger()
                ->title(Labels::get('core.check_failed'))
                ->body($exception->getMessage())
                ->send();

            return;
        }

        if ($latest !== null && version_compare($latest, $installed, '>')) {
            $this->newerCore = $latest;

            return;
        }

        Notification::make()
            ->success()
            ->title(Labels::get('core.newest', ['version' => $installed]))
            ->send();
    }

    public function save(): void
    {
        app(Settings::class)->merge('site', $this->form->getState(), FormValues::paths($this->form));

        $this->notifySaved();
    }
}
