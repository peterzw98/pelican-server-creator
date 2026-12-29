<?php

namespace ServerCreator\Filament\Admin;

use Filament\Resources\Pages\ManageRecords;

abstract class ManageEntries extends ManageRecords
{
    protected function getHeaderActions(): array
    {
        return static::getResource()::headerActions();
    }
}
