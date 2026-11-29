<?php

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Melasistema\MelaCms\Enums\Role;
use Melasistema\MelaCms\Filament\Resources\Pages\Pages\EditPage;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Tests\Fixtures\SiteFieldsPageResource;
use Melasistema\MelaCms\Tests\Fixtures\User;

beforeEach(function () {
    Storage::fake('public');

    $this->install(['--locales' => 'en,it']);

    config(['mela-cms.resources.pages' => SiteFieldsPageResource::class]);

    // Two templates, so the form has the field that chooses one.
    $views = $this->projectFile('resources/views');
    @mkdir($views.'/pages', recursive: true);
    file_put_contents($views.'/pages/home.blade.php', 'home');
    View::addLocation($views);

    $editor = User::create(['name' => 'Editor', 'email' => 'editor@example.com', 'password' => bcrypt('password')]);
    $editor->assignRole(Role::Editor->value);

    $this->actingAs($editor);

    $this->page = Page::create([
        'title' => ['en' => 'Home', 'it' => 'Casa'],
        'slug' => ['en' => 'home', 'it' => 'casa'],
        'template' => 'home',
        'seo' => ['title' => ['en' => 'Studio', 'it' => 'Lo studio'], 'noindex' => true],
        'fields' => [
            'hero' => ['link' => '/book', 'button' => ['en' => 'Book', 'it' => 'Prenota']],
            'specs' => ['size' => 'XL', 'colour' => 'blue'],
            'steps' => [['label' => 'One'], ['label' => 'Two']],
            'legacy' => 'written by an import',
        ],
    ]);
});

/**
 * @param  array<string, mixed>  $state
 */
function savePage(Page $page, array $state): Page
{
    Livewire::test(EditPage::class, ['record' => $page->getKey()])
        ->fillForm($state)
        ->call('save')
        ->assertHasNoFormErrors();

    return $page->refresh();
}

it('keeps the translations of a language that was removed from the site', function () {
    app(Languages::class)->update(['en'], 'en', 'en');

    $page = savePage($this->page, ['seo.title.en' => 'The studio']);

    expect($page->seo['title'])->toEqual(['en' => 'The studio', 'it' => 'Lo studio'])
        ->and($page->fields['hero']['button'])->toEqual(['en' => 'Book', 'it' => 'Prenota'])
        ->and($page->getTranslation('title', 'it'))->toBe('Casa');
});

it('keeps the fields of a template when the page changes to another', function () {
    $page = savePage($this->page, ['template' => 'default']);

    expect($page->template)->toBe('default')
        ->and($page->field('hero.link'))->toBe('/book');
});

it('keeps a value no field of the form shows', function () {
    expect(savePage($this->page, ['title.en' => 'Welcome'])->field('legacy'))->toBe('written by an import');
});

it('still clears a field that was emptied', function () {
    $page = savePage($this->page, ['seo.title.it' => null, 'seo.noindex' => false, 'fields.hero.link' => null]);

    expect($page->seo['title']['it'])->toBeNull()
        ->and($page->seoNoindex())->toBeFalse()
        ->and($page->field('hero.link'))->toBeNull();
});

it('replaces a field that holds a list or a map as a whole', function () {
    $page = savePage($this->page, [
        'fields.specs' => ['size' => 'M'],
        'fields.steps' => [['label' => 'Only']],
    ]);

    expect($page->field('specs'))->toEqual(['size' => 'M'])
        ->and($page->field('steps'))->toEqual([['label' => 'Only']]);
});

it('saves a page that had nothing in its JSON columns', function () {
    $this->page->update(['seo' => null, 'fields' => null]);

    expect(savePage($this->page, ['seo.title.en' => 'New'])->seoTitle())->toBe('New');
});
