<?php

namespace Melasistema\MelaCms\Site\Checks;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Melasistema\MelaCms\Filament\Concerns\KeepsHiddenValues;
use Melasistema\MelaCms\FormValues;
use Melasistema\MelaCms\Site\Content;
use Melasistema\MelaCms\Site\Finding;
use Melasistema\MelaCms\Site\Inspector;
use ReflectionClass;
use Throwable;

/**
 * The edit page of a site resource whose form shows part of a JSON column,
 * such as `seo`, keeps the rest of it with KeepsHiddenValues.
 */
class EntityHiddenValues implements Check
{
    public function __construct(private Inspector $inspector, private Content $content) {}

    public function findings(): iterable
    {
        foreach ($this->inspector->resources() as $resource => $model) {
            if (str_starts_with($resource, 'Melasistema\\MelaCms\\Filament\\') || str_starts_with($resource, 'Filament\\')) {
                continue;
            }

            try {
                $edit = ($resource::getPages()['edit'] ?? null)?->getPage();
            } catch (Throwable) {
                continue;
            }

            if ($edit === null || ! is_subclass_of($edit, EditRecord::class) || in_array(KeepsHiddenValues::class, class_uses_recursive($edit), true)) {
                continue;
            }

            /** @var Model $record */
            $record = new $model;
            $form = $this->inspector->resourceForm($resource, 'edit');
            $paths = $form === null ? [] : FormValues::paths($form);

            $partial = array_filter(
                $this->content->jsonColumns($record),
                fn (string $column): bool => ! in_array($column, $paths, true)
                    && array_any($paths, fn (string $path): bool => str_starts_with($path, "{$column}.")),
            );

            if ($partial !== []) {
                $columns = implode(', ', $partial);

                yield Finding::error(
                    'entity.hidden-values',
                    (string) $this->inspector->place((string) (new ReflectionClass($edit))->getFileName()),
                    class_basename($edit)." saves its form over the whole {$columns} column, which the form shows only in part: what it does not show (a language removed from the site, a field of another template) is erased. Use the KeepsHiddenValues trait on the page.",
                    Finding::guide('entity.md#3-admin-screen'),
                );
            }
        }
    }
}
