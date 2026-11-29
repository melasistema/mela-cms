<?php

namespace Melasistema\MelaCms\Tests\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Melasistema\MelaCms\Filament\Forms\MediaPicker;

/**
 * The media fields of a site resource: one image and a gallery.
 */
class MediaForm extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * @var array<string, mixed>
     */
    public array $saved = [];

    /**
     * @param  array<string, mixed>|null  $record  What was saved before.
     */
    public function mount(?array $record = null): void
    {
        $this->form->fill($record);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                MediaPicker::make('cover_id')->images(),
                MediaPicker::make('gallery')->multiple(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $this->saved = $this->form->getState();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }} <x-filament-actions::modals /></div>';
    }
}
