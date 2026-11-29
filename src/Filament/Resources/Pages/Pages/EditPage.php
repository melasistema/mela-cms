<?php

namespace Melasistema\MelaCms\Filament\Resources\Pages\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Melasistema\MelaCms\Filament\Concerns\KeepsHiddenValues;

class EditPage extends EditRecord
{
    use KeepsHiddenValues;
    use ResolvesPageResource;

    protected function getHeaderActions(): array
    {
        return [
            static::getResource()::viewOnSiteAction(),
            DeleteAction::make(),
        ];
    }
}
