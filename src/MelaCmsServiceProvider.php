<?php

namespace Melasistema\MelaCms;

use Filament\Forms\Components\DateTimePicker;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\TimezoneManager;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Melasistema\MelaCms\Console\CheckCommand;
use Melasistema\MelaCms\Console\InspectCommand;
use Melasistema\MelaCms\Console\InstallCommand;
use Melasistema\MelaCms\Console\RegenerateMediaCommand;
use Melasistema\MelaCms\Console\SuperAdminCommand;
use Melasistema\MelaCms\Console\UpdateCommand;
use Melasistema\MelaCms\Enums\Role;
use Melasistema\MelaCms\Http\Controllers\PageController;
use Melasistema\MelaCms\Http\Controllers\SitemapController;
use Melasistema\MelaCms\Http\Middleware\SetLocale;
use Melasistema\MelaCms\Install\Project;
use Melasistema\MelaCms\Install\Roles;
use Melasistema\MelaCms\Models\Media;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Policies\ContentPolicy;
use Melasistema\MelaCms\Policies\MediaPolicy;
use Melasistema\MelaCms\Policies\UserPolicy;
use Spatie\Translatable\Translatable;

class MelaCmsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfig();

        $this->app->singleton(Project::class, fn () => new Project($this->app->basePath()));
        $this->app->scoped(Settings::class);
        $this->app->scoped(Languages::class);
        $this->app->scoped(Seo::class);

        // A translation that is missing falls back to the languages of the
        // site in their order, not to the app's fallback locale. Spatie calls
        // the callback only when it found another language itself, hence
        // `fallbackAny`: the language it found is not used.
        $this->app->extend(Translatable::class, function (Translatable $translatable, $app) {
            $translatable->fallbackLocale = $app->make(Languages::class)->default();
            $translatable->fallbackAny = true;
            $translatable->missingKeyCallback = function (Model $model, string $key, string $locale): mixed {
                return app(Languages::class)->firstFilled($model->getTranslations($key), $locale) ?? '';
            };

            return $translatable;
        });

        // The core's panel, or the site's class that extends it.
        $this->app->register(config('mela-cms.panel_provider'));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'mela-cms');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'mela-cms');

        // Last of the global middleware: after the proxies are trusted, before
        // the request is routed.
        $this->app->make(Kernel::class)->pushMiddleware(SetLocale::class);

        Blade::directive('hreflang', fn () => '<?php echo app(\\'.Languages::class.'::class)->hreflang(); ?>');
        Blade::directive('seo', fn () => '<?php echo app(\\'.Seo::class.'::class)->render()."\n"; ?>');
        Blade::directive('richtext', fn (string $expression) => '<?php echo \\'.RichContent::class."::html({$expression}); ?>");

        // The panel shows and reads dates in the timezone of the site. A site
        // that calls FilamentTimezone::set() itself replaces this.
        $this->callAfterResolving(TimezoneManager::class, fn (TimezoneManager $manager) => $manager->set(fn (): string => Timezone::name()));

        // A time without a date, such as an opening hour, is the same in every
        // timezone. Filament converts it, and by another hour in summer. Not
        // where the site chose the timezone itself: what it saved is converted.
        DateTimePicker::configureUsing(fn (DateTimePicker $field) => $field->timezone(
            fn (): ?string => ! $field->hasDate() && FilamentTimezone::get() === Timezone::name() ? config('app.timezone') : null,
        ));

        // Rows saved before RichText saved an empty text as empty, and plain
        // rich editors of a site: the model is read as if it had no text in
        // that language, so it falls back.
        Event::listen('eloquent.retrieved: *', function (string $event, array $payload): void {
            $this->forgetEmptyRichText($payload[0]);
        });

        // The pages of the site, at every address that no other route takes.
        // A fallback route of the site replaces this one.
        Route::fallback(PageController::class)->middleware('web');

        // A route of the site at the same address replaces this one.
        Route::get('sitemap.xml', SitemapController::class)->name('mela-cms.sitemap');

        // A super-admin passes every authorization check.
        Gate::before(fn ($user) => method_exists($user, 'hasRole') && $user->hasRole(Role::SuperAdmin->value) ? true : null);

        // Registered before the site's providers boot, so a site can replace
        // it with its own Gate::policy() call.
        Gate::policy(config('auth.providers.users.model'), UserPolicy::class);
        Gate::policy(Media::class, MediaPolicy::class);
        Gate::policy(Page::class, ContentPolicy::class);

        // The roles are rows, not a migration. A deploy only migrates, so they
        // are created after every `migrate`, also one with nothing to run:
        // that is how a role added by a core update reaches a server.
        Event::listen([MigrationsEnded::class, NoPendingMigrations::class], function (MigrationsEnded|NoPendingMigrations $event) {
            if ($event->method !== 'up' || ($event->options['pretend'] ?? false)) {
                return;
            }

            // The site publishes the Spatie migration with `mela:install`.
            if (Schema::hasTable(config('permission.table_names.roles'))) {
                $this->app->make(Roles::class)->sync();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                UpdateCommand::class,
                SuperAdminCommand::class,
                RegenerateMediaCommand::class,
                InspectCommand::class,
                CheckCommand::class,
            ]);

            $this->publishes([
                __DIR__.'/../config/mela-cms.php' => config_path('mela-cms.php'),
            ], 'mela-cms-config');
        }
    }

    /**
     * Not mergeConfigFrom(), for two reasons. It does nothing while the config
     * is cached, so a cache made before a core update would lack every key the
     * new version adds. And it merges one level deep, so a site whose published
     * config predates a core resource, page or media option would never get it.
     */
    private function mergeConfig(): void
    {
        $defaults = require __DIR__.'/../config/mela-cms.php';
        $config = [...$defaults, ...config('mela-cms', [])];

        foreach (['resources', 'pages', 'media'] as $key) {
            $config[$key] = [...$defaults[$key], ...($config[$key] ?? [])];
        }

        config(['mela-cms' => $config]);
    }

    private function forgetEmptyRichText(Model $model): void
    {
        if (! method_exists($model, 'getTranslatableAttributes')) {
            return;
        }

        $attributes = $model->getAttributes();
        $changed = [];

        foreach ($model->getTranslatableAttributes() as $key) {
            $raw = (string) ($attributes[$key] ?? '');

            // Cheap for the texts that have none.
            if (stripos($raw, '<p') === false) {
                continue;
            }

            $translations = json_decode($raw, true);

            if (! is_array($translations)) {
                continue;
            }

            $texts = array_filter($translations, fn (mixed $text): bool => ! RichContent::isEmpty($text));

            if (count($texts) !== count($translations)) {
                $changed[$key] = json_encode($texts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }

        if ($changed !== []) {
            // As read from the database, so the model is not changed.
            $model->setRawAttributes([...$attributes, ...$changed]);
            $model->syncOriginalAttributes(array_keys($changed));
        }
    }
}
