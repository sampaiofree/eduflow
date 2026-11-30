<?php

namespace App\Filament\Resources\Courses\RelationManagers;

use App\Filament\Resources\Courses\CourseResource;
use App\Models\Content;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;

class PdfsRelationManager extends ContentsRelationManager
{
    protected static ?string $title = 'Apostilas';

    protected static ?string $modelLabel = 'apostila';

    protected string $contentType = 'pdf';

    protected function createContentAction(): Action
    {
        return CreateAction::make()->label('Nova apostila')->url(fn (): string => CourseResource::getUrl('material', ['record' => $this->getOwnerRecord()]));
    }

    protected function editContentAction(): Action
    {
        return EditAction::make()->url(fn (Content $record): string => CourseResource::getUrl('material', ['record' => $this->getOwnerRecord(), 'material' => $record->id]));
    }
}
