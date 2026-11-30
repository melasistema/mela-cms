<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\Article;
use Melasistema\MelaCms\Tests\Fixtures\ArticleForm;

beforeEach(function () {
    $this->install(['--locales' => 'en,it']);

    Schema::create('articles', function (Blueprint $table) {
        $table->id();
        $table->json('title');
        $table->json('body')->nullable();
        $table->timestamps();
    });

    Route::middleware('web')->get('/articles/{article}', fn (Article $article) => $article->title.'|'.$article->body);
});

it('shows a translatable attribute in the language of the request', function () {
    $article = Article::create([
        'title' => ['en' => 'Hello', 'it' => 'Ciao'],
        'body' => ['en' => 'Only in English'],
    ]);

    $this->get("/articles/{$article->id}")->assertSee('Hello|Only in English');
    $this->get("/it/articles/{$article->id}")->assertSee('Ciao|Only in English');
});

it('falls back to the default language of the site, whatever it is', function () {
    $article = Article::create(['title' => ['en' => 'Hello', 'it' => 'Ciao']]);

    app(Languages::class)->update(['en', 'it', 'de'], 'it', 'en');

    $this->get("/de/articles/{$article->id}")->assertSee('Ciao');

    app(Languages::class)->update(['en', 'it', 'de'], 'en', 'en');

    $this->get("/de/articles/{$article->id}")->assertSee('Hello');
});

it('falls back to the next site language that has the text, in the order of the site', function (array $stored) {
    app(Languages::class)->update(['en', 'it', 'de', 'fr'], 'en', 'en');

    // Spatie would take the first one stored.
    $article = Article::create(['title' => $stored]);

    $this->get("/articles/{$article->id}")->assertSee('Ciao');
    $this->get("/fr/articles/{$article->id}")->assertSee('Ciao');
    $this->get("/de/articles/{$article->id}")->assertSee('Hallo');

    // The language asked counts, not the one of the request.
    app(Languages::class)->use('de');

    expect($article->getTranslation('title', 'fr'))->toBe('Ciao')
        ->and($article->getTranslation('title', 'fr', false))->toBe('')
        // Never a language the site does not have.
        ->and((new Article(['title' => ['es' => 'Hola']]))->getTranslation('title', 'fr'))->toBe('');
})->with([
    'stored in the order of the site' => [['it' => 'Ciao', 'de' => 'Hallo']],
    'stored in another order' => [['es' => 'Hola', 'de' => 'Hallo', 'it' => 'Ciao']],
]);

it('follows the order of the site after it was changed', function () {
    $article = Article::create(['title' => ['it' => 'Ciao', 'de' => 'Hallo']]);

    app(Languages::class)->update(['en', 'it', 'de', 'fr'], 'en', 'en');
    expect($article->getTranslation('title', 'fr'))->toBe('Ciao');

    app(Languages::class)->update(['en', 'de', 'it', 'fr'], 'en', 'en');
    expect($article->getTranslation('title', 'fr'))->toBe('Hallo');
});

it('gives the text and the address of a page in the same language', function () {
    app(Languages::class)->update(['en', 'it', 'de', 'fr'], 'en', 'en');

    Page::create([
        'title' => ['de' => 'Über uns', 'it' => 'Chi siamo'],
        'slug' => ['de' => 'ueber-uns', 'it' => 'chi-siamo'],
        'published_at' => now()->subDay(),
    ]);

    $this->get('/fr/chi-siamo')->assertOk()->assertSee('Chi siamo')->assertDontSee('Über uns');
});

it('falls back in the same order in settings and in the fields of a page', function () {
    app(Languages::class)->update(['en', 'it', 'de', 'fr'], 'en', 'en');
    app(Settings::class)->set('site', ['name' => ['en' => '', 'de' => 'Seite', 'it' => 'Sito', 'es' => 'Sitio']]);

    $page = new Page(['fields' => ['button' => ['de' => 'Los', 'it' => 'Vai'], 'old' => ['es' => 'Hola']]]);

    app(Languages::class)->use('fr');

    expect(app(Settings::class)->translated('site.name'))->toBe('Sito')
        ->and($page->translated('button'))->toBe('Vai')
        ->and($page->translated('old', 'None'))->toBe('None');
});

it('reads an empty rich text saved before as no text', function (string $empty) {
    $article = Article::create([
        'title' => ['en' => 'Hello', 'it' => 'Ciao'],
        'body' => ['en' => '<p>Text</p>', 'it' => $empty],
    ]);

    $this->get("/it/articles/{$article->id}")->assertSee('Ciao|<p>Text</p>', false);

    $article = Article::sole();

    expect($article->hasTranslation('body', 'it'))->toBeFalse()
        ->and($article->isDirty())->toBeFalse()
        ->and($article->refresh()->getTranslation('body', 'it'))->toBe('<p>Text</p>');

    // Reading changes nothing in the database; the next change of the text does.
    expect(json_decode(DB::table('articles')->find($article->id)->body, true))->toHaveKey('it');

    $article->update(['body' => ['en' => '<p>New</p>']]);

    expect(json_decode(DB::table('articles')->find($article->id)->body, true))->toBe(['en' => '<p>New</p>']);

    // What is not empty stays: an image, a line, words, a zero.
    foreach (['<p><img src="/a.jpg"></p>', '<hr><p></p>', '<p></p><p>Testo</p>', '<p>0</p>'] as $text) {
        $article->update(['body' => ['en' => $empty, 'it' => $text]]);

        expect($article->fresh()->getTranslations('body'))->toBe(['it' => $text]);
    }

    // A column that is not loaded, empty, or not a list of languages.
    expect(Article::query()->select('id', 'title')->sole()->getTranslation('title', 'en'))->toBe('Hello');

    foreach ([null, '"<p></p>"'] as $raw) {
        DB::table('articles')->where('id', $article->id)->update(['body' => $raw]);

        expect(Article::sole()->getRawOriginal('body'))->toBe($raw);
    }
})->with([
    '<p></p>',
    '<p style="text-align: start"></p>',
    '<p><br></p><p>&nbsp;</p>',
    "<p>\u{A0}</p>",
]);

it('reads an empty rich text in settings and in the fields of a page as no text', function () {
    app(Settings::class)->set('site', ['intro' => ['en' => '<p>Intro</p>', 'it' => '<p></p>']]);

    $page = new Page(['fields' => ['intro' => ['en' => '<p>Text</p>', 'it' => '<p></p>'], 'shown' => ['en' => true, 'it' => false]]]);

    app(Languages::class)->use('it');

    expect(app(Settings::class)->translated('site.intro'))->toBe('<p>Intro</p>')
        ->and($page->translated('intro'))->toBe('<p>Text</p>')
        ->and($page->translated('shown'))->toBeFalse()
        // Nor is it announced to search engines.
        ->and(app(Languages::class)->of($page))->toBe(['en']);
});

it('edits every language in one form', function () {
    Livewire::test(ArticleForm::class)
        ->assertSee('English')
        ->assertSee('Italiano')
        ->fillForm(['title' => ['en' => 'Hello', 'it' => 'Ciao'], 'body' => ['en' => 'Text']])
        ->call('save')
        ->assertHasNoFormErrors();

    $article = Article::sole();

    expect($article->getTranslations('title'))->toBe(['en' => 'Hello', 'it' => 'Ciao'])
        ->and($article->getTranslations('body'))->toBe(['en' => 'Text']);
});

it('fills the form with the saved translations', function () {
    $article = Article::create(['title' => ['en' => 'Hello', 'it' => 'Ciao']]);

    Livewire::test(ArticleForm::class, ['articleId' => $article->id])
        ->assertSchemaStateSet(['title' => ['en' => 'Hello', 'it' => 'Ciao']])
        ->fillForm(['title' => ['it' => 'Salve']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($article->refresh()->getTranslations('title'))->toBe(['en' => 'Hello', 'it' => 'Salve']);
});

it('requires a field in the default language only, and keeps the other rules', function () {
    Livewire::test(ArticleForm::class)
        ->fillForm(['title' => ['it' => 'Ciao']])
        ->call('save')
        ->assertHasFormErrors(['title.en' => 'required'])
        ->assertHasNoFormErrors(['title.it']);

    Livewire::test(ArticleForm::class)
        ->fillForm(['title' => ['en' => 'Hello', 'it' => str_repeat('a', 21)]])
        ->call('save')
        ->assertHasFormErrors(['title.it' => 'max']);
});

it('keeps the translation of a language that was removed from the site', function () {
    $article = Article::create(['title' => ['en' => 'Hello', 'fr' => 'Bonjour']]);

    Livewire::test(ArticleForm::class, ['articleId' => $article->id])
        ->fillForm(['title' => ['en' => 'Hi']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($article->refresh()->getTranslations('title'))->toBe(['en' => 'Hi', 'fr' => 'Bonjour']);
});

it('shows the fields without tabs on a site in one language', function () {
    config(['mela-cms.locales' => ['en']]);

    Livewire::test(ArticleForm::class)
        ->assertDontSee('English')
        ->fillForm(['title' => ['en' => 'Hello']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Article::sole()->getTranslations('title'))->toBe(['en' => 'Hello']);
});
