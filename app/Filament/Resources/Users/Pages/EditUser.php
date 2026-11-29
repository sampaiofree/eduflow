<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Users\UserResource;
use App\Services\AdministratorWriter;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class EditUser extends EditRecord
{
    use ReportsDomainErrors;

    protected static string $resource = UserResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(AdministratorWriter::class)->update($record, $data);
    }

    protected function afterSave(): void
    {
        Log::info('Permissões administrativas salvas', ['user_id' => $this->record->id, 'actor_id' => auth()->id(), 'school_ids' => $this->record->schools()->pluck('schools.id')->all(), 'is_superadmin' => $this->record->is_superadmin, 'status' => $this->record->status]);
    }
}
