<?php

namespace App\Filament\Resources\Courses\RelationManagers;

class PdfsRelationManager extends ContentsRelationManager
{
    protected static ?string $title = 'Apostilas';

    protected static ?string $modelLabel = 'apostila';

    protected string $contentType = 'pdf';
}
