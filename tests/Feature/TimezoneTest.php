<?php

use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TimePicker;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Melasistema\MelaCms\Filament\Pages\ManageSettings;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\CreatePage;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\EditPage;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\User;
use Melasistema\MelaCms\Timezone;

beforeEach(function () {
    $this->install();
    $this->actingAs(User::first());
    Filament::setCurrentPanel('admin');
});

function siteTimezone(mixed $timezone): void
{
    app(Settings::class)->merge('site', ['timezone' => $timezone]);
}

function timedPage(string $date): Page
{
    return Page::create(['title' => ['en' => 'News'], 'slug' => ['en' => 'news'], 'published_at' => $date]);
}

/** The state a field shows for a saved value, and what it would save for it. */
function roundTrip(DateTimePicker $field, string $value): array
{
    $cast = collect($field->getStateCasts())->last();

    return [$shown = $cast->set($value), $cast->get($shown)];
}

it('is the timezone of the app until one is chosen', function () {
    expect(Timezone::name())->toBe('UTC')->and(FilamentTimezone::get())->toBe('UTC');

    config(['app.timezone' => 'America/New_York']);
    expect(Timezone::name())->toBe('America/New_York')->and(FilamentTimezone::get())->toBe('America/New_York');
});

it('starts from the config and follows the settings page', function () {
    config(['mela-cms.timezone' => 'Europe/Lisbon']);
    expect(Timezone::name())->toBe('Europe/Lisbon')->and(FilamentTimezone::get())->toBe('Europe/Lisbon');

    siteTimezone('Europe/Rome');
    expect(Timezone::name())->toBe('Europe/Rome')
        ->and(FilamentTimezone::get())->toBe('Europe/Rome')
        ->and(config('app.timezone'))->toBe('UTC')
        ->and(date_default_timezone_get())->toBe('UTC');
});

it('ignores a timezone that does not exist', function (mixed $timezone) {
    siteTimezone($timezone);

    expect(Timezone::name())->toBe('UTC')->and(FilamentTimezone::get())->toBe('UTC');

    config(['mela-cms.timezone' => 'Europe/Lisbon']);
    expect(Timezone::name())->toBe('Europe/Lisbon');
})->with(['Mars/Olympus', '', [['Europe/Rome']], 2]);

it('survives a missing settings table', function () {
    Schema::drop('mela_settings');

    expect(Timezone::name())->toBe('UTC');
});

it('saves the chosen timezone and empties it again', function () {
    Livewire::test(ManageSettings::class)
        ->assertFormFieldExists('timezone')
        ->fillForm(['timezone' => 'Europe/Rome'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Timezone::name())->toBe('Europe/Rome');

    Livewire::test(ManageSettings::class)->fillForm(['timezone' => null])->call('save')->assertHasNoFormErrors();

    expect(Timezone::name())->toBe('UTC');
});

it('refuses a timezone that is not in the list', function () {
    Livewire::test(ManageSettings::class)
        ->fillForm(['timezone' => 'Mars/Olympus'])
        ->call('save')
        ->assertHasFormErrors(['timezone']);
});

it('keeps a saved timezone that is not in the list, unless it does not exist', function (mixed $saved, ?string $kept) {
    siteTimezone($saved);

    Livewire::test(ManageSettings::class)->call('save')->assertHasNoFormErrors();

    expect(app(Settings::class)->get('site.timezone'))->toBe($kept);
})->with([
    // Not an old name such as Europe/Kiev: Ubuntu and Debian do not install those.
    'an offset' => ['+02:00', '+02:00'],
    'no longer valid' => ['Mars/Olympus', null],
    'not a text' => [['Europe/Rome'], null],
]);

it('names the timezone used while none is chosen', function () {
    config(['mela-cms.timezone' => 'Europe/Lisbon']);
    siteTimezone('Europe/Rome');

    Livewire::test(ManageSettings::class)
        ->assertFormFieldExists('timezone', fn ($field) => $field->getPlaceholder() === 'Europe/Lisbon');
});

it('reads the publication date of an editor in the site timezone', function (string $typed, string $stored) {
    siteTimezone('Europe/Rome');

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => ['en' => 'News'], 'slug' => ['en' => 'news'], 'published_at' => $typed])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Page::first()->getRawOriginal('published_at'))->toBe($stored);
})->with([
    'winter' => ['2027-01-15 09:00', '2027-01-15 08:00:00'],
    'summer' => ['2027-07-15 09:00', '2027-07-15 07:00:00'],
    'the day before in the app timezone' => ['2027-07-15 00:30', '2027-07-14 22:30:00'],
]);

it('publishes at the time the editor chose, not at that time in the app timezone', function () {
    siteTimezone('Europe/Rome');

    Livewire::test(CreatePage::class)
        ->fillForm(['title' => ['en' => 'News'], 'slug' => ['en' => 'news'], 'published_at' => '2027-07-15 09:00'])
        ->call('create');
    auth()->logout();

    Carbon::setTestNow(Carbon::parse('2027-07-15 08:59', 'Europe/Rome')->utc());
    expect(Page::published()->count())->toBe(0)->and(Page::first()->isPublished())->toBeFalse();

    Carbon::setTestNow(Carbon::parse('2027-07-15 09:00', 'Europe/Rome')->utc());
    expect(Page::published()->count())->toBe(1)->and(Page::first()->isPublished())->toBeTrue();
});

it('shows a saved date in the site timezone and does not move it when saved', function () {
    $page = timedPage('2027-07-15 07:00:00');
    siteTimezone('Europe/Rome');

    Livewire::test(EditPage::class, ['record' => $page->getRouteKey()])
        ->assertSet('data.published_at', '2027-07-15 09:00')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($page->refresh()->getRawOriginal('published_at'))->toBe('2027-07-15 07:00:00');
});

it('never converts a time without a date, nor a date without a time', function () {
    siteTimezone('Europe/Rome');
    Carbon::setTestNow('2027-07-15 12:00:00');

    expect(roundTrip(TimePicker::make('opens_at'), '09:00:00'))->toBe(['09:00:00', '09:00:00'])
        ->and(roundTrip(DateTimePicker::make('opens_at')->date(false), '09:00:00'))->toBe(['09:00:00', '09:00:00'])
        ->and(roundTrip(DatePicker::make('day'), '2027-07-15')[1])->toBe('2027-07-15')
        ->and(roundTrip(DateTimePicker::make('at'), '2027-07-15 07:00:00'))->toBe(['2027-07-15 09:00:00', '2027-07-15 07:00:00']);
});

it('lets a site choose the timezone of one field, or of the panel', function () {
    siteTimezone('Europe/Rome');

    expect(TimePicker::make('opens_at')->timezone('Asia/Tokyo')->getTimezone())->toBe('Asia/Tokyo')
        ->and(DateTimePicker::make('at')->timezone('Asia/Tokyo')->getTimezone())->toBe('Asia/Tokyo');

    // What a site sets itself is left alone, its time fields included: the
    // times it saved were converted.
    FilamentTimezone::set('Asia/Tokyo');

    expect(DateTimePicker::make('at')->getTimezone())->toBe('Asia/Tokyo')
        ->and(TimePicker::make('opens_at')->getTimezone())->toBe('Asia/Tokyo');
});

it('gives a date in the site timezone to a view', function () {
    siteTimezone('Europe/Rome');

    $date = Carbon::parse('2027-12-31 23:30:00', 'UTC');
    $local = Timezone::local($date);

    expect($local->format('Y-m-d H:i'))->toBe('2028-01-01 00:30')
        ->and($local->equalTo($date))->toBeTrue()
        ->and($date->format('Y-m-d H:i e'))->toBe('2027-12-31 23:30 UTC')
        ->and(Timezone::local(new DateTimeImmutable('2027-07-15 07:00:00 UTC'))->format('H:i'))->toBe('09:00')
        ->and(Timezone::local(null))->toBeNull();

    app()->setLocale('it');
    expect(Timezone::local($date)->isoFormat('LL'))->toBe('1 gennaio 2028');
});
