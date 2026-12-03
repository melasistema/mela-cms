<?php

namespace Melasistema\MelaCms\Site;

use Composer\InstalledVersions;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema as Database;
use Illuminate\Support\Str;
use Illuminate\View\FileViewFinder;
use Melasistema\MelaCms\FormValues;
use Melasistema\MelaCms\Install\CoreVersion;
use Melasistema\MelaCms\Install\Project;
use Melasistema\MelaCms\Languages;
use Melasistema\MelaCms\Media\Conversions;
use Melasistema\MelaCms\Models\Media;
use Melasistema\MelaCms\Models\Page;
use Melasistema\MelaCms\Settings;
use ReflectionClass;
use Throwable;

/**
 * What a site is made of, read from its code, its config and its database:
 * never from a second description that could drift. A place is a path in
 * the project, so the next step needs no search.
 *
 * Reads only. A table that does not exist yet gives null.
 */
class Inspector
{
    public const array SECTIONS = ['core', 'languages', 'pages', 'models', 'routes', 'panel', 'media', 'settings', 'guides'];

    public function __construct(
        private Project $project,
        private Languages $languages,
        private Settings $settings,
    ) {}

    /**
     * @param  list<string>  $sections  All of them when empty.
     * @return array<string, mixed>
     */
    public function inspect(array $sections = []): array
    {
        $facts = [];

        foreach ($sections ?: self::SECTIONS as $section) {
            $facts[$section] = $this->{$section}();
        }

        return $facts;
    }

    /**
     * @return array<string, mixed>
     */
    public function core(): array
    {
        return [
            'version' => app(CoreVersion::class)->installed(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'filament' => $this->packageVersion('filament/filament'),
            'images' => app(Conversions::class)->missing() ?? 'ok',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function languages(): array
    {
        return [
            'default' => $this->languages->default(),
            'all' => $this->languages->all(),
            'admin' => $this->languages->admin(),
            'fallbacks' => array_combine($this->languages->all(), array_map(
                fn (string $locale): array => $this->languages->fallbacks($locale),
                $this->languages->all(),
            )),
            'urls' => config('mela-cms.locale_urls'),
            'home' => array_combine($this->languages->all(), array_map(
                fn (string $locale): string => $this->languages->url($locale, '/'),
                $this->languages->all(),
            )),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function pages(): array
    {
        $served = (bool) config('mela-cms.public_pages');
        $counts = $this->hasTable(Page::class)
            ? Page::query()->toBase()->selectRaw('template, count(*) as total')->groupBy('template')->pluck('total', 'template')->all()
            : null;

        $templates = [];

        foreach (Page::templates() as $name => $label) {
            $view = array_find(["pages.{$name}", 'pages.default'], fn (string $view): bool => view()->exists($view))
                ?? 'mela-cms::pages.default';

            $templates[$name] = [
                'label' => $label,
                'view' => $view,
                'file' => $this->place($this->viewFile($view)),
                'pages' => $counts === null ? null : (int) ($counts[$name] ?? 0),
            ];
        }

        $home = $this->hasTable(Page::class) ? Page::home() : null;
        $resource = config('mela-cms.resources.pages');

        return [
            'served' => $served,
            'templates' => $templates,
            'home' => $home === null ? null : [
                'id' => $home->getKey(),
                'title' => $home->getTranslations('title'),
                'template' => $home->template,
                'published' => $home->isPublished(),
            ],
            'published' => $this->hasTable(Page::class) ? Page::query()->published()->count() : null,
            'total' => $counts === null ? null : (int) array_sum($counts),
            'form' => is_string($resource) ? $this->fieldPaths($this->resourceForm($resource)) : null,
        ];
    }

    /**
     * The models of the site: in app/Models, behind a panel resource, or in
     * the sitemap. The core's own models are described by their sections.
     *
     * @return array<string, array<string, mixed>>
     */
    public function models(): array
    {
        $resources = $this->resourcesByModel();
        $sitemap = array_filter(config('mela-cms.sitemap', []), fn (mixed $entry): bool => is_string($entry) && class_exists($entry));

        $classes = array_unique([...$this->appModels(), ...array_keys($resources), ...$sitemap]);
        $classes = array_filter($classes, fn (string $class): bool => is_subclass_of($class, Model::class)
            && ! (new ReflectionClass($class))->isAbstract()
            && ! str_starts_with($class, 'Melasistema\\MelaCms\\Models\\'));
        sort($classes);

        $models = [];

        foreach ($classes as $class) {
            /** @var Model $model */
            $model = new $class;
            $table = $model->getTable();
            $exists = $this->hasTable($class);

            $models[$class] = [
                'file' => $this->place((string) (new ReflectionClass($class))->getFileName()),
                'table' => $table,
                'columns' => $exists ? array_map(fn (array $column): array => [
                    'name' => $column['name'],
                    'type' => $column['type_name'],
                    'nullable' => $column['nullable'],
                ], Database::connection($model->getConnectionName())->getColumns($table)) : null,
                'translatable' => method_exists($model, 'getTranslatableAttributes') ? $model->getTranslatableAttributes() : [],
                'traits' => $this->traits($class),
                'sitemap' => in_array($class, $sitemap, true),
                'resource' => $resources[$class] ?? null,
                'policy' => ($policy = Gate::getPolicyFor($class)) === null ? null : $policy::class,
                'records' => $exists ? $class::query()->count() : null,
            ];
        }

        return $models;
    }

    /**
     * The routes a visitor reaches: the site's and the core's public ones,
     * without the panel and Livewire.
     *
     * @return list<array<string, mixed>>
     */
    public function routes(): array
    {
        $hidden = [trim((string) config('mela-cms.admin_path'), '/'), 'livewire', 'filament', 'storage', 'up'];

        $routes = [];

        /** @var Route $route */
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $first = Str::before($route->uri(), '/');

            if (in_array($first, $hidden, true) || str_starts_with($first, 'livewire-') || str_starts_with($first, '_')) {
                continue;
            }

            $action = $route->getActionName();

            $routes[] = [
                'methods' => array_values(array_diff($route->methods(), ['HEAD'])),
                'uri' => '/'.ltrim($route->uri(), '/'),
                'name' => $route->getName(),
                'action' => $action,
                'fallback' => $route->isFallback,
                'core' => str_starts_with($action, 'Melasistema\\MelaCms\\Http\\'),
            ];
        }

        return $routes;
    }

    /**
     * The panel: each core screen and the class that serves it, and the
     * site's own screens.
     *
     * @return array<string, mixed>
     */
    public function panel(): array
    {
        $defaults = require dirname(__DIR__, 2).'/config/mela-cms.php';
        $panel = $this->filamentPanel();

        $core = [];

        foreach (['resources', 'pages'] as $kind) {
            foreach ($defaults[$kind] as $key => $default) {
                $class = config("mela-cms.{$kind}.{$key}");

                $core["{$kind}.{$key}"] = $this->screen($class, $default);
            }
        }

        $core['profile_page'] = $this->screen(config('mela-cms.profile_page'), $defaults['profile_page']);
        $core['panel_provider'] = $this->screen(config('mela-cms.panel_provider'), $defaults['panel_provider']);

        $site = fn (array $classes): array => array_values(array_filter(
            $classes,
            fn (string $class): bool => ! str_starts_with($class, 'Melasistema\\MelaCms\\Filament\\') && ! str_starts_with($class, 'Filament\\'),
        ));

        return [
            'path' => '/'.trim((string) config('mela-cms.admin_path'), '/'),
            'core' => $core,
            'site_resources' => $panel === null ? [] : $site($panel->getResources()),
            'site_pages' => $panel === null ? [] : $site($panel->getPages()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function media(): array
    {
        return [
            'disk' => config('mela-cms.media.disk'),
            'directory' => config('mela-cms.media.directory'),
            'sizes' => config('mela-cms.media.conversions', []),
            'quality' => config('mela-cms.media.quality'),
            'max_size_kb' => config('mela-cms.media.max_size'),
            'accepted_types' => config('mela-cms.media.accepted_types', []),
            'files' => $this->hasTable(Media::class) ? Media::query()->count() : null,
        ];
    }

    /**
     * The fields of the Settings page, where a view reads them
     * (`site.contact.email`), and what is saved.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $page = config('mela-cms.pages.settings');

        return [
            'page' => $page,
            'fields' => array_map(fn (string $path): string => "site.{$path}", $this->fieldPaths($this->settingsForm())),
            'saved' => $this->settings->get('site', []),
        ];
    }

    /**
     * The guides shipped with the core, each one tested by the core's suite.
     *
     * @return array<string, string>
     */
    public function guides(): array
    {
        $guides = [];

        foreach (glob(dirname(__DIR__, 2).'/docs/*.md') ?: [] as $file) {
            preg_match('/^#\s+(.+)$/m', (string) file_get_contents($file), $title);

            $guides[$this->place($file)] = $title[1] ?? basename($file, '.md');
        }

        return $guides;
    }

    /**
     * The form of a panel resource as one of its pages builds it: the create
     * page has the fields a new record has. Null when it cannot be built.
     *
     * @param  class-string<resource>  $resource
     */
    public function resourceForm(string $resource, string $page = 'create'): ?Schema
    {
        try {
            $pages = $resource::getPages();

            if (! isset($pages[$page])) {
                return null;
            }

            return $resource::form(Schema::make(app($pages[$page]->getPage()))->statePath('data')->model($resource::getModel()));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The form of the Settings page. Its data is saved under `site`.
     */
    public function settingsForm(): ?Schema
    {
        $page = config('mela-cms.pages.settings');

        if (! is_string($page) || ! method_exists($page, 'form')) {
            return null;
        }

        try {
            $livewire = app($page);

            return $livewire->form(Schema::make($livewire)->statePath('data'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The panel resources and the model of each, the site's and the core's:
     * [resource => model].
     *
     * @return array<class-string<resource>, class-string<Model>>
     */
    public function resources(): array
    {
        $resources = [];

        foreach ($this->filamentPanel()?->getResources() ?? [] as $resource) {
            try {
                $resources[$resource] = $resource::getModel();
            } catch (Throwable) {
                continue;
            }
        }

        return $resources;
    }

    /**
     * The fields of a form, by where they are in its data, hidden ones too:
     * a field shown for one template only is listed.
     *
     * @return list<string>
     */
    private function fieldPaths(?Schema $form): array
    {
        try {
            return $form === null ? [] : FormValues::paths($form);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function screen(mixed $class, mixed $default): array
    {
        return [
            'class' => $class,
            'file' => is_string($class) && class_exists($class) ? $this->place((string) (new ReflectionClass($class))->getFileName()) : null,
            'replaced' => $class !== $default,
        ];
    }

    /**
     * @return array<class-string<Model>, class-string<resource>>
     */
    private function resourcesByModel(): array
    {
        $resources = [];

        foreach ($this->resources() as $resource => $model) {
            $resources[$model] ??= $resource;
        }

        return $resources;
    }

    private function filamentPanel(): ?Panel
    {
        try {
            return Filament::getPanel('admin', isStrict: false);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The classes in the site's app/Models, which Composer loads.
     *
     * @return list<string>
     */
    private function appModels(): array
    {
        $root = $this->project->path('app/Models');
        $classes = [];

        if (! is_dir($root)) {
            return [];
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $class = app()->getNamespace().'Models\\'.str_replace('/', '\\', Str::chopEnd(Str::after($file->getPathname(), $root.'/'), '.php'));

            if (class_exists($class)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    /**
     * The traits of the core and of the translations, by short name.
     *
     * @return list<string>
     */
    private function traits(string $class): array
    {
        $traits = array_filter(
            class_uses_recursive($class),
            fn (string $trait): bool => str_starts_with($trait, 'Melasistema\\MelaCms\\') || $trait === 'Spatie\\Translatable\\HasTranslations',
        );

        return array_values(array_map(fn (string $trait): string => class_basename($trait), $traits));
    }

    public function hasTable(string $model): bool
    {
        try {
            /** @var Model $instance */
            $instance = new $model;

            return Database::connection($instance->getConnectionName())->hasTable($instance->getTable());
        } catch (Throwable) {
            return false;
        }
    }

    private function viewFile(string $view): ?string
    {
        try {
            $finder = view()->getFinder();

            return $finder instanceof FileViewFinder ? $finder->find($view) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * A path inside the project relative to it; one outside, as it is.
     */
    public function place(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $real = realpath($path) ?: $path;
        $root = realpath($this->project->path()) ?: $this->project->path();

        if (str_starts_with($real, $root.'/')) {
            return Str::after($real, $root.'/');
        }

        // The core is in vendor/, also when Composer links it.
        $vendor = $this->project->path('vendor/melasistema/mela-cms');
        $core = dirname(__DIR__, 2);

        if (is_dir($vendor) && str_starts_with($real, (realpath($core) ?: $core).'/')) {
            return 'vendor/melasistema/mela-cms/'.Str::after($real, (realpath($core) ?: $core).'/');
        }

        return $real;
    }

    private function packageVersion(string $package): ?string
    {
        try {
            return InstalledVersions::getPrettyVersion($package);
        } catch (Throwable) {
            return null;
        }
    }
}
