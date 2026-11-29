<?php

namespace Melasistema\MelaCms\Filament\Resources\Pages\Pages;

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
            static::getResource()::deleteAction(),
        ];
    }
}
