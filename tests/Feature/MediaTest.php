<?php

use Filament\Actions\Testing\TestAction;
use Filament\Panel;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Melasistema\MelaCms\Enums\Role;
use Melasistema\MelaCms\Filament\AdminPanelProvider;
use Melasistema\MelaCms\Filament\Forms\MediaPicker;
use Melasistema\MelaCms\Filament\Pages\ManageSettings;
use Melasistema\MelaCms\Filament\Resources\Media\MediaResource;
use Melasistema\MelaCms\Filament\Resources\Media\Pages\ManageMedia;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Media\Conversions;
use Melasistema\MelaCms\Models\Media;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Tests\Fixtures\MediaForm;
use Melasistema\MelaCms\Tests\Fixtures\User;

beforeEach(function () {
    Storage::fake('public');

    $this->install(['--locales' => 'en,it']);
});

function mediaUser(?Role $role): User
{
    $user = User::create([
        'name' => 'Test',
        'email' => uniqid().'@example.com',
        'password' => bcrypt('password'),
    ]);

    if ($role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function image(string $name = 'photo.jpg', int $width = 1200, int $height = 800): Media
{
    return Media::fromFile(UploadedFile::fake()->image($name, $width, $height)->store('media', 'public'), $name);
}

function pdf(string $name = 'price-list.pdf'): Media
{
    return Media::fromFile(UploadedFile::fake()->create($name, 20, 'application/pdf')->store('media', 'public'), $name);
}

it('adds an image to the library with its dimensions', function () {
    $media = image('Summer photo.jpg');

    expect($media->exists)->toBeTrue()
        ->and($media->name)->toBe('Summer photo')
        ->and($media->disk)->toBe('public')
        ->and($media->mime_type)->toBe('image/jpeg')
        ->and($media->size)->toBeGreaterThan(0)
        ->and($media->width)->toBe(1200)
        ->and($media->height)->toBe(800)
        ->and($media->isImage())->toBeTrue();
});

it('makes the sizes of an image as WebP files', function () {
    $media = image();

    expect(array_keys($media->conversions))->toBe(['thumb', 'medium', 'large']);

    foreach ($media->conversions as $conversion) {
        Storage::disk('public')->assertExists($conversion['path']);

        expect($conversion['path'])->toEndWith('.webp')
            ->and(Storage::disk('public')->mimeType($conversion['path']))->toBe('image/webp');
    }

    // Cropped to the square, scaled to the width, and never enlarged.
    expect($media->conversions['thumb'])->toMatchArray(['width' => 400, 'height' => 400])
        ->and($media->conversions['medium'])->toMatchArray(['width' => 800, 'height' => 533])
        ->and($media->conversions['large'])->toMatchArray(['width' => 1200, 'height' => 800]);
});

it('gives the address of the file and of each size', function () {
    $media = image();

    expect($media->url())->toBe(Storage::disk('public')->url($media->path))
        ->and($media->url('thumb'))->toBe(Storage::disk('public')->url($media->conversions['thumb']['path']))
        ->and($media->url('poster'))->toBe($media->url())
        ->and($media->srcset())->toBe(
            $media->url('medium').' 800w, '.$media->url('large').' 1200w',
        );
});

it('keeps a file that is not an image as it is', function () {
    $media = pdf();

    expect($media->isImage())->toBeFalse()
        ->and($media->name)->toBe('price-list')
        ->and($media->width)->toBeNull()
        ->and($media->conversions)->toBeNull()
        ->and($media->url('thumb'))->toBe($media->url())
        ->and($media->srcset())->toBeNull();
});

it('adds a file that cannot be read as an image without its sizes', function () {
    Storage::disk('public')->put('media/broken.jpg', 'not an image');
    config(['mela-cms.media.conversions' => ['thumb' => ['width' => 100]]]);

    $media = new Media(['disk' => 'public', 'path' => 'media/broken.jpg', 'name' => 'broken', 'mime_type' => 'image/jpeg']);
    app(Conversions::class)->generate($media);

    expect($media->conversions)->toBeNull()
        ->and($media->width)->toBeNull();
});

it('adds an image too large for the memory limit without its sizes', function () {
    Exceptions::fake();

    // Only the header is needed: 30000x20000 pixels, which GD would hold in
    // gigabytes. Decoding it would end the request with a fatal error.
    $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 30000, 20000)."\x08\x02\x00\x00\x00".pack('N', 0);
    Storage::disk('public')->put('media/huge.png', $header);

    $limit = ini_get('memory_limit');
    ini_set('memory_limit', '512M');

    try {
        $media = Media::fromFile('media/huge.png', 'huge.png');
    } finally {
        ini_set('memory_limit', $limit);
    }

    expect($media->exists)->toBeTrue()
        ->and($media->conversions)->toBeNull()
        ->and($media->width)->toBe(30000)
        ->and($media->height)->toBe(20000)
        ->and($media->url('thumb'))->toBe($media->url());

    Exceptions::assertReported(fn (RuntimeException $exception) => str_contains($exception->getMessage(), 'memory limit'));
})->skip(extension_loaded('imagick'), 'Imagick allocates outside of the PHP memory limit.');

it('deletes the file and its sizes with the record', function () {
    $media = image();
    $paths = [$media->path, ...array_column($media->conversions, 'path')];

    $media->delete();

    Storage::disk('public')->assertMissing($paths);
});

it('returns the files of a gallery in the order of its ids', function () {
    [$first, $second, $third] = [pdf('a.pdf'), pdf('b.pdf'), pdf('c.pdf')];
    $second->delete();

    expect(Media::inOrder([$third->id, $second->id, $first->id])->modelKeys())->toBe([$third->id, $first->id])
        ->and(Media::inOrder(null))->toBeEmpty();
});

it('saves the alternative text per language', function () {
    $media = image();
    $media->update(['alt' => ['en' => 'A beach', 'it' => 'Una spiaggia']]);

    app(Languages::class)->use('it');

    expect($media->fresh()->alt)->toBe('Una spiaggia');
});

it('makes the sizes again when the config changes', function () {
    $media = image();
    $old = $media->conversions['large']['path'];

    config(['mela-cms.media.conversions' => ['small' => ['width' => 300]]]);

    $this->artisan('mela:media-regenerate')->assertSuccessful();

    $media->refresh();

    expect(array_keys($media->conversions))->toBe(['small'])
        ->and($media->conversions['small']['width'])->toBe(300);

    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists($media->path);
});

it('keeps the sizes of a file it cannot make again, and goes on with the others', function (Closure $break) {
    Exceptions::fake();

    $broken = image('Broken.jpg');
    $good = image('Good.jpg');
    $sizes = $broken->conversions;

    $break($broken);

    config(['mela-cms.media.conversions' => ['small' => ['width' => 300]]]);

    $this->artisan('mela:media-regenerate')
        ->expectsOutputToContain("[{$broken->id}] Broken")
        ->expectsOutputToContain('1 file had a problem')
        ->assertFailed();

    expect($broken->refresh()->conversions)->toEqual($sizes)
        ->and(array_keys($good->refresh()->conversions))->toBe(['small']);

    Storage::disk('public')->assertExists(array_column($sizes, 'path'));
})->with([
    'the original is missing' => [fn (Media $media) => Storage::disk('public')->delete($media->path)],
    'the original is not an image' => [fn (Media $media) => Storage::disk('public')->put($media->path, 'broken')],
]);

it('names a file whose disk is gone and goes on', function () {
    Exceptions::fake();

    $gone = image('Gone.jpg');
    $gone->update(['disk' => 'removed']);
    $good = image('Good.jpg');

    config(['mela-cms.media.conversions' => ['small' => ['width' => 300]]]);

    $this->artisan('mela:media-regenerate')->expectsOutputToContain('Gone')->assertFailed();

    expect(array_keys($good->refresh()->conversions))->toBe(['small']);
});

it('makes the other sizes when one fails, and keeps the old file of that one', function () {
    Exceptions::fake();

    $media = image();
    $old = $media->conversions['medium'];

    config(['mela-cms.media.conversions' => [
        'medium' => ['width' => -1],
        'small' => ['width' => 300],
    ]]);

    $this->artisan('mela:media-regenerate')->assertFailed();

    expect($media->refresh()->conversions['medium'])->toBe($old)
        ->and($media->conversions['small']['width'])->toBe(300)
        ->and($media->conversions)->not->toHaveKey('large');

    Storage::disk('public')->assertExists([$old['path'], $media->conversions['small']['path']]);
});

/** Replace the media disk with one whose writes go through `$write`. */
function failingDisk(Closure $write): void
{
    $disk = Storage::disk('public');

    Storage::set('public', new class($disk, $write) extends FilesystemAdapter
    {
        public function __construct(FilesystemAdapter $disk, protected Closure $write)
        {
            parent::__construct($disk->getDriver(), $disk->getAdapter(), $disk->getConfig());
        }

        public function put($path, $contents, $options = [])
        {
            return ($this->write)($path, fn (string $contents) => parent::put($path, $contents), $contents);
        }
    });
}

it('keeps a size the disk refuses to write', function () {
    Exceptions::fake();

    $media = image();
    $sizes = $media->conversions;

    failingDisk(fn () => false);

    $this->artisan('mela:media-regenerate')->assertFailed();

    expect($media->refresh()->conversions)->toEqual($sizes);

    Storage::disk('public')->assertExists(array_column($sizes, 'path'));
});

it('never points to a size that was written in part', function () {
    Exceptions::fake();

    $media = image();
    $path = $media->conversions['medium']['path'];

    failingDisk(function (string $file, Closure $write, string $contents) use ($path) {
        $write($file === $path ? substr($contents, 0, 10) : $contents);

        return $file !== $path;
    });

    $this->artisan('mela:media-regenerate')->assertFailed();

    expect(array_keys($media->refresh()->conversions))->toEqualCanonicalizing(['thumb', 'large'])
        ->and($media->url('medium'))->toBe($media->url());

    Storage::disk('public')->assertMissing($path);
    Storage::disk('public')->assertExists(array_column($media->conversions, 'path'));
});

it('does not point to a new size that could not be written', function () {
    Exceptions::fake();

    $path = UploadedFile::fake()->image('new.jpg', 600, 400)->store('media', 'public');
    failingDisk(fn () => false);

    $media = Media::fromFile($path);

    expect($media->exists)->toBeTrue()->and($media->conversions)->toBeNull();

    Exceptions::assertReported(RuntimeException::class);
});

it('deletes an obsolete size only after the record stopped pointing to it', function () {
    Exceptions::fake();

    $media = image();
    $sizes = $media->conversions;

    config(['mela-cms.media.conversions' => ['small' => ['width' => 300]]]);
    Event::listen('eloquent.saving: '.Media::class, fn () => throw new RuntimeException('The database is away.'));

    $this->artisan('mela:media-regenerate')->assertFailed();

    expect($media->fresh()->conversions)->toEqual($sizes);

    Storage::disk('public')->assertExists(array_column($sizes, 'path'));
});

it('says when an obsolete size could not be deleted', function () {
    Exceptions::fake();

    $media = image();
    $disk = Storage::disk('public');

    Storage::set('public', new class($disk->getDriver(), $disk->getAdapter(), $disk->getConfig()) extends FilesystemAdapter
    {
        public function delete($paths)
        {
            return false;
        }
    });

    config(['mela-cms.media.conversions' => ['small' => ['width' => 300]]]);

    $this->artisan('mela:media-regenerate')->expectsOutputToContain('could not be deleted')->assertFailed();

    expect(array_keys($media->refresh()->conversions))->toBe(['small']);
});

it('shows the library to every role', function (?Role $role, int $status) {
    $this->actingAs(mediaUser($role))->get('/admin/media')->assertStatus($status);
})->with([
    [Role::SuperAdmin, 200],
    [Role::Admin, 200],
    [Role::Editor, 200],
]);

it('lists the files of the library', function () {
    $this->actingAs(mediaUser(Role::Editor));

    $photo = image('Beach.jpg');
    $document = pdf('Menu.pdf');

    Livewire::test(ManageMedia::class)
        ->assertCanSeeTableRecords([$photo, $document])
        ->assertSee('Beach')
        ->assertSee($photo->url('thumb'))
        ->filterTable('type', 'documents')
        ->assertCanSeeTableRecords([$document])
        ->assertCanNotSeeTableRecords([$photo]);
});

it('uploads several files at once', function () {
    $this->actingAs(mediaUser(Role::Editor));

    Livewire::test(ManageMedia::class)
        ->callAction('upload', [
            'files' => [
                UploadedFile::fake()->image('Beach.jpg', 600, 400),
                UploadedFile::fake()->create('Menu.pdf', 20, 'application/pdf'),
            ],
        ])
        ->assertHasNoFormErrors();

    expect(Media::count())->toBe(2);

    $photo = Media::firstWhere('name', 'Beach');

    expect($photo->path)->toStartWith('media/')
        ->and($photo->width)->toBe(600)
        ->and(Media::firstWhere('name', 'Menu')->mime_type)->toBe('application/pdf');

    Storage::disk('public')->assertExists($photo->path);
    Storage::disk('public')->assertExists($photo->conversions['thumb']['path']);
});

it('refuses a file of a type that is not accepted', function () {
    $this->actingAs(mediaUser(Role::Editor));

    Livewire::test(ManageMedia::class)
        ->callAction('upload', [
            'files' => [UploadedFile::fake()->create('script.html', 1, 'text/html')],
        ])
        ->assertHasFormErrors(['files']);

    expect(Media::count())->toBe(0);
});

it('edits the name and the alternative text of a file', function () {
    $this->actingAs(mediaUser(Role::Editor));

    $media = image();

    Livewire::test(ManageMedia::class)
        ->callAction(TestAction::make('edit')->table($media), [
            'name' => 'Beach at sunset',
            'alt' => ['en' => 'A beach', 'it' => 'Una spiaggia'],
        ])
        ->assertHasNoFormErrors();

    expect($media->refresh()->name)->toBe('Beach at sunset')
        ->and($media->getTranslations('alt'))->toBe(['en' => 'A beach', 'it' => 'Una spiaggia']);
});

it('deletes a file from the library', function () {
    $this->actingAs(mediaUser(Role::Editor));

    $media = image();

    Livewire::test(ManageMedia::class)->callAction(TestAction::make('delete')->table($media));

    expect(Media::count())->toBe(0);

    Storage::disk('public')->assertMissing($media->path);
});

it('removes the library when the site switches it off', function () {
    config(['mela-cms.resources.media' => null]);

    $panel = (new AdminPanelProvider(app()))->panel(Panel::make());

    expect($panel->getResources())->not->toContain(MediaResource::class);
});

it('offers the latest files in the picker, images only when asked', function () {
    $photo = image('Beach.jpg');
    $document = pdf('Menu.pdf');

    Livewire::test(MediaForm::class)
        ->assertFormFieldExists('cover_id', function (MediaPicker $field) use ($photo) {
            expect(array_keys($field->getOptions()))->toBe([$photo->id])
                ->and($field->getOptions()[$photo->id])->toContain('Beach', e($photo->url('thumb')))
                ->and($field->getSearchResults('men'))->toBe([]);

            return true;
        })
        ->assertFormFieldExists('gallery', function (MediaPicker $field) use ($photo, $document) {
            expect(array_keys($field->getOptions()))->toBe([$document->id, $photo->id])
                ->and(array_keys($field->getSearchResults('men')))->toBe([$document->id]);

            return true;
        });
});

it('saves the picked file as an id and a gallery as a list of ids', function () {
    $photo = image('Beach.jpg');
    $document = pdf('Menu.pdf');

    Livewire::test(MediaForm::class)
        ->fillForm(['cover_id' => $photo->id, 'gallery' => [$document->id, $photo->id]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('saved.cover_id', $photo->id)
        ->assertSet('saved.gallery', [$document->id, $photo->id]);
});

it('does not accept a document where an image is asked', function () {
    $document = pdf('Menu.pdf');

    Livewire::test(MediaForm::class)
        ->fillForm(['cover_id' => $document->id])
        ->call('save')
        ->assertHasFormErrors(['cover_id']);
});

it('drops a deleted file when the form is filled, so the rest can be saved', function () {
    $first = image('First.jpg');
    $gone = image('Gone.jpg');
    $last = image('Last.jpg');
    $gone->delete();

    Livewire::test(MediaForm::class, ['record' => [
        'cover_id' => $gone->id,
        'gallery' => [$last->id, $gone->id, $first->id],
    ]])
        ->assertSet('data.cover_id', null)
        ->assertSet('data.gallery', [$last->id, $first->id])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('saved.cover_id', null)
        ->assertSet('saved.gallery', [$last->id, $first->id]);
});

it('saves an empty gallery when all its files were deleted', function () {
    $gone = image();
    $gone->delete();

    Livewire::test(MediaForm::class, ['record' => ['gallery' => [$gone->id]]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertSet('saved.gallery', []);
});

it('drops a deleted file also when the field has its own hydration hook', function () {
    $gone = image();
    $gone->delete();

    MediaPicker::configureUsing(
        fn (MediaPicker $field) => $field->afterStateHydrated(fn () => null),
        during: fn () => Livewire::test(MediaForm::class, ['record' => ['cover_id' => $gone->id]])
            ->assertSet('data.cover_id', null),
    );
});

it('does not accept a file that does not exist', function () {
    $photo = image();

    Livewire::test(MediaForm::class)
        ->fillForm(['cover_id' => 999, 'gallery' => [$photo->id, 999]])
        ->call('save')
        ->assertHasFormErrors(['cover_id', 'gallery']);
});

it('saves the settings after the share image was deleted', function () {
    $this->actingAs(mediaUser(Role::Admin));

    $gone = image();
    app(Settings::class)->set('site', ['share_image' => $gone->id, 'contact' => ['phone' => '1']]);
    $gone->delete();

    Livewire::test(ManageSettings::class)
        ->fillForm(['contact.phone' => '2'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Settings::class)->get('site.share_image'))->toBeNull()
        ->and(app(Settings::class)->get('site.contact.phone'))->toBe('2');
});

it('uploads a new file from the picker and picks it', function () {
    $livewire = Livewire::test(MediaForm::class)
        ->callAction(TestAction::make('createOption')->schemaComponent('cover_id'), [
            'file' => UploadedFile::fake()->image('Beach.jpg', 600, 400),
        ])
        ->assertHasNoFormErrors();

    $media = Media::sole();

    expect($media->name)->toBe('Beach');

    $livewire->assertSet('data.cover_id', $media->id);
});

it('saves the share image of the site', function () {
    $this->actingAs(mediaUser(Role::Admin));

    $photo = image();

    Livewire::test(ManageSettings::class)
        ->fillForm(['share_image' => $photo->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Media::find(app(Settings::class)->get('site.share_image'))->is($photo))->toBeTrue();
});

it('links the public storage on install', function () {
    expect(is_link($this->projectFile('public/storage')))->toBeTrue()
        ->and(realpath($this->projectFile('public/storage')))->toBe(realpath($this->projectFile('storage/app/public')));

    // Running again leaves the link alone.
    $this->install();

    expect(is_link($this->projectFile('public/storage')))->toBeTrue();
});
