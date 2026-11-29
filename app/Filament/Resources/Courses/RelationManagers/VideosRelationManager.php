<?php

namespace App\Filament\Resources\Courses\RelationManagers;

class VideosRelationManager extends ContentsRelationManager
{
    protected static ?string $title = 'Videoaulas';

    protected static ?string $modelLabel = 'aula';

    protected string $contentType = 'video';
}
