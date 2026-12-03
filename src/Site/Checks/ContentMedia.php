<?php

namespace Melasistema\MelaCms\Site\Checks;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Melasistema\MelaCms\Models\Media;
use Melasistema\MelaCms\Settings;
use Melasistema\MelaCms\Site\Content;
use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\Site\Inspector;
use Throwable;

/**
 * A file of the media library is on its disk, and a field that chose a file
 * points to one that still exists.
 */
class ContentMedia implements Check
{
    /**
     * @var array<int|string, true>
     */
    private array $ids = [];

    public function __construct(private Inspector $inspector, private Settings $settings) {}

    public function findings(): iterable
    {
        if (! $this->inspector->hasTable(Media::class)) {
            return;
        }

        foreach (Media::query()->lazyById() as $media) {
            $this->ids[$media->getKey()] = true;

            if (! $this->exists($media)) {
                yield Finding::warning(
                    'content.media',
                    Content::place($media),
                    "The file of {$media->name} ({$media->path}) is missing on the disk {$media->disk}: wherever it is used, nothing is shown. Upload it again, or delete it from the media library.",
                );
            }
        }

        // A model can have more than one resource.
        $models = [];

        foreach ($this->inspector->resources() as $resource => $model) {
            $form = $this->inspector->resourceForm($resource, 'edit') ?? $this->inspector->resourceForm($resource);
            $models[$model] = array_values(array_unique([...$models[$model] ?? [], ...Content::mediaFields($form)]));
        }

        foreach ($models as $model => $fields) {
            if ($fields === [] || ! $this->inspector->hasTable($model)) {
                continue;
            }

            foreach ($model::query()->lazyById() as $record) {
                $gone = $this->gone($fields, fn (string $path): mixed => $this->value($record, $path));

                if ($gone !== []) {
                    yield Finding::warning('content.media', Content::place($record), Content::name($record).' points to '.$this->describe($gone).', no longer in the media library. Choose another file.');
                }
            }
        }

        foreach ($this->gone(Content::mediaFields($this->inspector->settingsForm()), fn (string $path): mixed => $this->settings->get("site.{$path}")) as $path => $ids) {
            yield Finding::warning('content.media', "settings site.{$path}", 'The Settings page points to '.$this->describe([$path => $ids]).', no longer in the media library. Choose another file.');
        }
    }

    /**
     * The ids that are not in the library, by field.
     *
     * @param  list<string>  $fields
     * @param  callable(string): mixed  $value
     * @return array<string, list<int|string>>
     */
    private function gone(array $fields, callable $value): array
    {
        $gone = [];

        foreach ($fields as $path) {
            $ids = array_filter(Arr::wrap($value($path)), fn (mixed $id): bool => (is_int($id) || is_string($id)) && $id !== '' && ! isset($this->ids[$id]));

            if ($ids !== []) {
                $gone[$path] = array_values($ids);
            }
        }

        return $gone;
    }

    /**
     * @param  array<string, list<int|string>>  $gone
     */
    private function describe(array $gone): string
    {
        return implode(', ', array_map(
            fn (string $path, array $ids): string => (count($ids) === 1 ? 'file ' : 'files ').implode(', ', $ids)." in {$path}",
            array_keys($gone),
            $gone,
        ));
    }

    private function value(Model $record, string $path): mixed
    {
        $column = strtok($path, '.');
        $value = $record->getAttribute((string) $column);

        return $column === $path ? $value : Arr::get(is_array($value) ? $value : [], substr($path, strlen((string) $column) + 1));
    }

    private function exists(Media $media): bool
    {
        try {
            return $media->storage()->exists($media->path);
        } catch (Throwable) {
            return true;
        }
    }
}
