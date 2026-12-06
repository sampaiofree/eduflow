<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Services\ContentImport;
use App\Services\CourseFiles;
use App\Services\SchoolStorage;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ImportContents extends Page
{
    use InteractsWithRecord, WithFileUploads;
    use ReportsDomainErrors;

    protected static string $resource = CourseResource::class;

    protected static ?string $title = 'Importar conteúdos';

    protected string $view = 'filament.resources.courses.pages.import-contents';

    #[Locked]
    public string $type = 'video';

    #[Locked]
    public string $token;

    #[Locked]
    public array $warnings = [];

    #[Locked]
    public array $fileErrors = [];

    #[Locked]
    public bool $analysed = false;

    #[Locked]
    public array $itemTokens = [];

    #[Locked]
    public array $retryErrors = [];

    public string $source = 'text';

    public string $text = '';

    public string $moduleTitle = '';

    public string $accessLevel = 'public';

    public array $uploads = [];

    public array $rows = [];

    public bool $allowDuplicates = false;

    protected function getViewData(): array
    {
        return [
            'storageReady' => app(SchoolStorage::class)->settings($this->getRecord()->school_id) !== null,
            'availableModules' => $this->getRecord()->modules()->where('type', $this->type)->orderBy('title')->get(),
            'uploadedNames' => array_map(fn ($file): string => $file instanceof TemporaryUploadedFile ? $file->getClientOriginalName() : 'Arquivo inválido', $this->uploads),
            'nextUploadIndex' => $this->uploads ? max(array_map(intval(...), array_keys($this->uploads))) + 1 : 0,
        ];
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        Gate::authorize('update', $this->record);
        $type = request()->query('type', 'video');
        abort_unless(in_array($type, ['pdf', 'video'], true), 404);
        $this->type = $type;
        $this->token = (string) Str::uuid();
    }

    public function removeFile(int $index): void
    {
        Gate::authorize('update', $this->getRecord());
        abort_if($this->analysed, 422);
        if (($this->uploads[$index] ?? null) instanceof TemporaryUploadedFile) {
            $this->uploads[$index]->delete();
        }
        unset($this->uploads[$index]);
        $this->resetErrorBag('uploads');
    }

    public function downloadInstructions(): StreamedResponse
    {
        Gate::authorize('update', $this->getRecord());
        $instructions = view('filament.resources.courses.pages.import-instructions', ['type' => $this->type])->render();
        $filename = 'instrucoes-ia-'.($this->type === 'video' ? 'videoaulas' : 'apostilas').'.md';

        return response()->streamDownload(function () use ($instructions): void {
            echo $instructions;
        }, $filename, ['Content-Type' => 'text/markdown; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function updatedRows(mixed $value, string $key): void
    {
        if ($this->type !== 'video' || ! preg_match('/^(\d+)\.video_url$/', $key, $matches)) {
            return;
        }
        $index = (int) $matches[1];
        if (trim((string) $value) === '') {
            $this->rows[$index]['access_level'] = 'paid';
        } elseif (($this->rows[$index]['access_level'] ?? 'paid') === 'paid') {
            $this->rows[$index]['access_level'] = 'public';
        }
    }

    public function analyse(): void
    {
        Gate::authorize('update', $this->getRecord());
        $this->resetErrorBag();
        $this->fileErrors = [];
        $this->warnings = [];
        $this->retryErrors = [];
        $this->itemTokens = [];
        $this->validate(['source' => 'required|in:text',
            'accessLevel' => 'required|in:public,registered', 'text' => 'nullable|string|max:100000', 'moduleTitle' => 'nullable|string|max:255']);
        if ($this->source === 'text') {
            $result = app(ContentImport::class)->preview($this->getRecord(), $this->type, $this->text);
            if ($result['errors']) {
                throw ValidationException::withMessages(['text' => implode(' ', $result['errors'])]);
            }
            $this->rows = $result['rows'];
            $this->warnings = $result['warnings'];
        } else {
            abort_unless($this->type === 'pdf', 422);
            app(SchoolStorage::class)->requireSettings($this->getRecord()->school_id);
            $this->validate(['uploads' => 'required|array|min:1|max:'.config('eduflow.batch_max_files')]);
            $this->rows = [];
            foreach ($this->uploads as $index => $file) {
                try {
                    if (! $file instanceof TemporaryUploadedFile) {
                        throw new \RuntimeException('Arquivo temporário inválido.');
                    }
                    app(CourseFiles::class)->validateFile($file, 'pdf');
                    $this->rows[] = ['title' => pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 'module_title' => $this->moduleTitle ?: null, 'file_index' => $index];
                    $this->itemTokens[$index] = (string) Str::uuid();
                } catch (Throwable $error) {
                    $this->fileErrors[] = 'Arquivo '.($index + 1).': '.($error instanceof ValidationException ? implode(' ', $error->validator->errors()->all()) : 'Não foi possível ler o PDF.');
                    if ($file instanceof TemporaryUploadedFile) {
                        $file->delete();
                        unset($this->uploads[$index]);
                    }
                }
            }
            if (! $this->rows) {
                $this->addError('uploads', 'Nenhum PDF válido. Remova os arquivos com erro e tente novamente.');

                return;
            }
            $this->warnings = app(ContentImport::class)->warnings($this->getRecord(), $this->type, $this->rows);
        }
        $this->analysed = true;
    }

    public function restart(): void
    {
        Gate::authorize('update', $this->getRecord());
        $this->rows = [];
        $this->warnings = [];
        $this->fileErrors = [];
        $this->retryErrors = [];
        $this->itemTokens = [];
        $this->analysed = false;
        $this->allowDuplicates = false;
        $this->token = (string) Str::uuid();
    }

    public function moveRow(int $index, string $direction): void
    {
        Gate::authorize('update', $this->getRecord());
        abort_unless(in_array($direction, ['up', 'down'], true), 422);
        $other = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($this->rows[$index],$this->rows[$other])) {
            return;
        }
        [$this->rows[$index],$this->rows[$other]] = [$this->rows[$other], $this->rows[$index]];
    }

    public function confirm(): void
    {
        Gate::authorize('update', $this->getRecord());
        abort_unless($this->analysed, 422);
        abort_unless($this->source === 'text' && $this->itemTokens === [], 422);
        $this->validate([
            'rows' => 'required|array|min:1|max:'.config($this->source === 'files' ? 'eduflow.batch_max_files' : 'eduflow.import_max_items'),
            'rows.*.title' => 'required|string|max:255',
            'rows.*.module_title' => 'nullable|string|max:255',
            'rows.*.description' => 'nullable|string|max:10000',
            'rows.*.file_index' => [Rule::requiredIf($this->source === 'files'), 'nullable', 'integer', 'distinct'],
            'source' => 'required|in:text,files',
        ]);
        $course = $this->getRecord();
        $import = app(ContentImport::class);
        if ($this->source === 'files' || $this->itemTokens !== []) {
            abort_unless($this->type === 'pdf' && $this->source === 'files', 422);
            $version = app(SchoolStorage::class)->requireSettings($course->school_id)->version;
            $count = 0;
            $remaining = [];
            foreach ($this->rows as $row) {
                $index = $row['file_index'];
                abort_unless(isset($this->itemTokens[$index]), 422);
                $file = $this->uploads[$index] ?? null;
                if (! $file instanceof TemporaryUploadedFile) {
                    $this->retryErrors[$index] = 'Selecione novamente este PDF.';
                    $remaining[] = $row;

                    continue;
                }

                try {
                    $import->commitPdf($course, array_replace($row, ['access_level' => $this->accessLevel]), $file, $this->itemTokens[$index], $version, $this->allowDuplicates);
                    unset($this->retryErrors[$index]);
                    $count++;
                } catch (ValidationException $exception) {
                    $this->retryErrors[$index] = implode(' ', $exception->validator->errors()->all());
                    $remaining[] = $row;
                } finally {
                    $file->delete();
                    unset($this->uploads[$index]);
                }
            }
            $this->rows = $remaining;
        } else {
            $count = $import->commit($course, $this->type, $this->rows, $this->token, $this->allowDuplicates);
            $this->rows = [];
        }

        if ($count > 0) {
            Notification::make()->title($count.' conteúdos importados como rascunho')->body('Revise e publique os itens na seção do curso.')->success()->send();
        }
        if ($this->rows === []) {
            foreach ($this->uploads as $file) {
                if ($file instanceof TemporaryUploadedFile) {
                    $file->delete();
                }
            }
            $this->redirect(CourseResource::getUrl('edit', ['record' => $course]));
        }
    }
}
