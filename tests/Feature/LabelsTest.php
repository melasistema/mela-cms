<?php

use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Melasistema\MelaCms\Enums\PublicationStatus;
use Melasistema\MelaCms\Enums\Role;
use Melasistema\MelaCms\Filament\Pages\ManageLanguages;
use Melasistema\MelaCms\Filament\Pages\ManageSettings;
use Melasistema\MelaCms\Filament\Resources\Media\MediaResource;
use Melasistema\MelaCms\Filament\Resources\Media\Pages\ManageMedia;
use Melasistema\MelaCms\Filament\Resources\Pages\PageResource;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\CreatePage;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\ListPages;
use Melasistema\MelaCms\Filament\Resources\Users\Pages\CreateUser;
use Melasistema\MelaCms\Filament\Resources\Users\Pages\ListUsers;
use Melasistema\MelaCms\Filament\Resources\Users\UserResource;
use Melasistema\MelaCms\Labels;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\User;

beforeEach(function () {
    $this->install();
    $this->actingAs(User::first());
    Filament::setCurrentPanel('admin');
});

/** @return array<string, string> */
function labels(string $locale): array
{
    return Arr::dot(require __DIR__."/../../resources/lang/{$locale}/panel.php");
}

/** Every text of the core becomes «key», so a text that is not one stands out. */
function markLabels(): void
{
    $marked = [];

    foreach (labels('en') as $key => $text) {
        preg_match_all('/:[a-z]+/', $text, $placeholders);
        $marked["panel.{$key}"] = "«{$key}» ".implode(' ', $placeholders[0]);
    }

    Lang::addLines($marked, 'it', 'mela-cms');
    config(['mela-cms.admin_locale' => 'it']);
    app()->setLocale('it');
}

/** @return list<string> */
function shownTexts(array $components): array
{
    $texts = [];

    foreach ($components as $component) {
        $texts[] = $component instanceof Field ? $component->getLabel() : null;

        if ($component instanceof Section || $component instanceof Callout) {
            $texts[] = $component->getHeading();
            $texts[] = $component->getDescription();
        }

        if ($component instanceof Field) {
            foreach ($component->getChildSchema(Field::BELOW_CONTENT_SCHEMA_KEY)?->getComponents() ?? [] as $text) {
                $texts[] = $text instanceof Text ? $text->getContent() : null;
            }
        }
    }

    return array_values(array_map(strval(...), array_filter($texts, filled(...))));
}

it('has every text in every language, with the same placeholders', function (string $locale) {
    $placeholders = function (string $text): array {
        preg_match_all('/:[a-z]+/', $text, $found);
        $found = array_unique($found[0]);
        sort($found);

        return $found;
    };

    expect(array_keys(labels($locale)))->toBe(array_keys(labels('en')));

    foreach (labels('en') as $key => $text) {
        expect($placeholders(labels($locale)[$key]))->toBe($placeholders($text), $key);
    }
})->with(['it', 'de', 'fr', 'es']);

it('uses every text it has, and has every text it uses', function () {
    $used = collect([...(new Filesystem)->allFiles(__DIR__.'/../../src'), ...(new Filesystem)->allFiles(__DIR__.'/../../resources/views')])
        ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'php')
        ->flatMap(fn (SplFileInfo $file): array => Str::matchAll("/Labels::(?:get|choice)\('([a-z_.]+)'[,)]/", file_get_contents($file->getPathname()))->all())
        ->merge(array_map(fn (Role $role): string => "roles.{$role->value}", Role::cases()))
        ->merge(array_map(fn (PublicationStatus $status): string => "status.{$status->value}", PublicationStatus::cases()))
        ->unique()->sort()->values()->all();

    expect($used)->toBe(collect(labels('en'))->keys()->sort()->values()->all());
});

it('writes every text of a core form in the admin language', function (string $page) {
    markLabels();
    app(Languages::class)->update(['en', 'it'], 'en', 'it');

    $texts = shownTexts(Livewire::test($page)->instance()->getSchema('form')->getFlatComponents(withActions: false, withHidden: true));

    $own = array_values(ManageSettings::socialNetworks());

    expect($texts)->not->toBeEmpty();

    foreach (array_diff($texts, $own) as $text) {
        expect($text)->toContain('«');
    }
})->with([CreatePage::class, CreateUser::class, ManageLanguages::class, ManageSettings::class]);

it('writes every column of a core table in the admin language', function (string $page) {
    markLabels();

    foreach (Livewire::test($page)->instance()->getTable()->getColumns() as $name => $column) {
        if ($name !== 'preview') {
            expect((string) $column->getLabel())->toContain('«');
        }
    }
})->with([ListPages::class, ListUsers::class, ManageMedia::class]);

it('writes the rest of the core screens in the admin language', function () {
    markLabels();

    $home = Page::create(['title' => ['en' => 'Home'], 'slug' => ['en' => 'home'], 'template' => 'default']);
    app(Settings::class)->set('site', ['home_page' => $home->getKey()]);

    $this->get('/admin/pages')->assertOk()
        ->assertSee('«pages.home»')
        ->assertSee('«status.draft»')
        ->assertSee('«pages.view»')
        ->assertSee('«pages.home_kept»')
        ->assertSee('«core.built_with» <strong>MelaCMS</strong>', escape: false);

    $this->get('/admin/users')->assertOk()->assertSee('«roles.super-admin»');
    $this->get('/admin/media')->assertOk()
        ->assertSee('«media.upload»')->assertSee('«media.type»')
        ->assertSee('«media.images»')->assertSee('«media.documents»')
        ->assertSee('«media.navigation»');

    mkdir($this->projectFile('views/pages'), 0777, true);
    touch($this->projectFile('views/pages/default.blade.php'));
    app('view')->addLocation($this->projectFile('views'));

    expect(Page::templates()['default'])->toContain('«pages.template_default»')
        ->and(Labels::choice('media.uploaded', 2))->toContain('«media.uploaded»');

    mkdir($this->projectFile('vendor/composer'), 0777, true);
    file_put_contents($this->projectFile('vendor/composer/installed.json'), json_encode([
        'packages' => [['name' => 'melasistema/mela-cms', 'version' => 'v0.5.2']],
    ]));

    $this->get('/admin/settings')->assertOk()
        ->assertSee('«core.version» 0.5.2')
        ->assertSee('«core.whats_new» 0.5.2');
});

it('names the screens in the admin language', function () {
    config(['mela-cms.admin_locale' => 'it']);

    $this->get('/admin')->assertOk()->assertSee(['Pagine', 'Media', 'Utenti', 'Lingue', 'Impostazioni'])->assertDontSee('Settings');
    $this->get('/admin/settings')->assertOk()->assertSee('Nome del sito');
});

it('counts the uploaded files in the admin language', function () {
    expect(Labels::choice('media.uploaded', 1))->toBe('1 file uploaded')
        ->and(Labels::choice('media.uploaded', 3))->toBe('3 files uploaded');

    app()->setLocale('de');

    expect(Labels::choice('media.uploaded', 1))->toBe('1 Datei hochgeladen')
        ->and(Labels::choice('media.uploaded', 3))->toBe('3 Dateien hochgeladen');
});

it('shows English, never a key, when the admin language has no texts', function () {
    app()->setLocale('ja');
    app()->setFallbackLocale('pt');

    expect(Labels::get('settings.title'))->toBe('Settings')
        ->and(Labels::choice('media.uploaded', 3))->toBe('3 files uploaded');
});

it('lets the site change a text and add a language', function () {
    $write = function (string $locale, string $text): void {
        $path = $this->projectFile("lang/vendor/mela-cms/{$locale}");
        mkdir($path, 0777, true);
        file_put_contents("{$path}/panel.php", "<?php return ['settings' => ['title' => '{$text}']];");
    };
    $write('it', 'Il sito');
    $write('nl', 'Instellingen');
    app('translation.loader')->addPath($this->projectFile('lang'));

    app()->setLocale('it');
    expect(Labels::get('settings.title'))->toBe('Il sito')
        ->and(Labels::get('settings.name'))->toBe('Nome del sito');

    app()->setLocale('nl');
    expect(Labels::get('settings.title'))->toBe('Instellingen')
        ->and(Labels::get('settings.name'))->toBe('Site name');
});

it('keeps the names a site class gives to a core screen', function () {
    app()->setLocale('it');

    $settings = new class extends ManageSettings
    {
        protected static ?string $title = 'Company';
    };
    $languages = new class extends ManageLanguages
    {
        protected static ?string $navigationLabel = 'Tongues';
    };
    $named = new class extends ManageLanguages
    {
        protected static ?string $title = 'Tongues';
    };
    $pages = new class extends PageResource
    {
        protected static ?string $modelLabel = 'sheet';

        protected static ?string $pluralModelLabel = 'sheets';
    };
    $users = new class extends UserResource
    {
        protected static ?string $modelLabel = 'colleague';

        protected static ?string $pluralModelLabel = 'colleagues';
    };
    $media = new class extends MediaResource
    {
        protected static ?string $modelLabel = 'asset';

        protected static ?string $pluralModelLabel = 'assets';

        protected static ?string $navigationLabel = 'Archive';
    };

    expect($settings->getTitle())->toBe('Company')
        ->and($settings::getNavigationLabel())->toBe('Company')
        ->and($languages->getTitle())->toBe('Lingue')
        ->and($languages::getNavigationLabel())->toBe('Tongues')
        ->and($pages::getModelLabel())->toBe('sheet')
        ->and($pages::getNavigationLabel())->toBe('Sheets')
        ->and($users::getModelLabel())->toBe('colleague')
        ->and($users::getPluralModelLabel())->toBe('colleagues')
        ->and($media::getNavigationLabel())->toBe('Archive')
        ->and($media::getModelLabel())->toBe('asset')
        ->and($media::getPluralModelLabel())->toBe('assets')
        ->and($named->getTitle())->toBe('Tongues');
});

it('tells who opens a site without a home page in the language of the address', function () {
    app(Languages::class)->update(['en', 'it'], 'en', 'en');

    $this->get('/it')->assertSee('Questo sito non ha ancora una pagina iniziale.')
        ->assertSee('">pannello</a>', escape: false);
});
