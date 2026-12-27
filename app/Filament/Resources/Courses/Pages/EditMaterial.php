<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Concerns\ReportsDomainErrors;
use App\Filament\Resources\Courses\CourseResource;
use App\Models\Content;
use App\Services\CourseRecordWriter;
use App\Services\MaterialPages;
use App\Services\SchoolStorage;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class EditMaterial extends Page
{
    use InteractsWithRecord, ReportsDomainErrors, WithFileUploads;

    protected static string $resource = CourseResource::class;

    protected static ?string $title = 'Apostila';

    protected string $view = 'filament.resources.courses.pages.edit-material';

    public array $data = [];

    public $pendingImage = null;

    #[Locked]
    public ?int $materialId = null;

    #[Locked]
    public ?int $revision = null;

    #[Locked]
    public ?string $originalFormat = null;

    #[Locked]
    public string $edition;

    #[Locked]
    public bool $initialOrder = true;

    #[Locked]
    public int $batchSize = 0;

    #[Locked]
    public array $pages = [];

    public function mount(int|string $record, ?string $material = null): void
    {
        $this->record = $this->resolveRecord($record);
        Gate::authorize('update', $this->getRecord());
        $this->materialId = $material === null ? null : (int) $material;
        $content = $this->material();
        $this->revision = $content?->file_version;
        $this->originalFormat = $content?->material_format;
        $this->edition = (string) Str::uuid();
        $this->pages = $content?->pages->map(fn ($page): array => [
            'key' => (string) Str::uuid(), 'id' => $page->id, 'original_filename' => $page->original_filename,
            'width' => $page->width, 'height' => $page->height, 'url' => route('preview.material.page', [
                'course' => $this->getRecord(), 'content' => $content->id, 'page' => $page->id, 'v' => $this->revision, 'tamanho' => 'miniatura',
            ]),
        ])->all() ?? [];
        $this->initialOrder = $this->pages === [];
        $this->form->fill($content ? $content->only(['title', 'access_level', 'description', 'status', 'module_id', 'external_material_url']) + ['material_format' => $content->material_format === 'external' ? 'external' : 'images', 'plan_ids' => $content->plans()->pluck('plans.id')->all()] : null);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Identificação')->schema([
                TextInput::make('title')->label('Título')->required()->maxLength(255),
                Select::make('module_id')->label('Módulo')->placeholder('Sem módulo')
                    ->options(fn (): array => $this->getRecord()->modules()->where('type', 'pdf')->orderBy('sort_order')->pluck('title', 'id')->all())->searchable(),
            ])->columns(2)->columnSpanFull(),
            Section::make('Acesso e publicação')->schema([
                Select::make('access_level')->label('Nível de acesso')->options(Content::LEVELS)->default('paid')->required()->live(),
                Select::make('plan_ids')->label('Planos que liberam esta apostila')->multiple()->searchable()
                    ->options(fn (): array => $this->getRecord()->plans()->orderBy('name')->pluck('name', 'id')->all())
                    ->visible(fn (Get $get): bool => $get('access_level') === 'paid'),
                Select::make('status')->label('Status')->options(['draft' => 'Rascunho', 'published' => 'Publicado'])->default('draft')->required(),
                Select::make('material_format')->label('Apostila própria')->options(['external' => 'Usar link externo', 'images' => 'Enviar arquivos'])->default('images')->required()->live()->visible(fn (): bool => ! $this->licensedMaterial()),
                TextInput::make('external_material_url')->label('Endereço da apostila')->helperText('O material abre fora da plataforma. Sua escola controla as permissões e a disponibilidade do link.')->required()->rule('url:https')->maxLength(2048)->visible(fn (Get $get): bool => $get('material_format') === 'external' && ! $this->licensedMaterial()),
                Checkbox::make('confirmFormatChange')->label('Confirmo a substituição do conteúdo atual da apostila.')
                    ->visible(fn (Get $get): bool => $this->originalFormat !== null && $get('material_format') !== $this->originalFormat)
                    ->accepted(),
                Textarea::make('description')->label('Descrição (opcional)')->maxLength(10000)->columnSpanFull(),
            ])->columns(2)->columnSpanFull(),
        ])->columns(2);
    }

    public function licensedMaterial(): bool
    {
        return $this->material()?->isLicensed() === true;
    }

    public function storageReady(): bool
    {
        return once(fn (): bool => app(SchoolStorage::class)->settings($this->getRecord()->school_id) !== null);
    }

    public function listUrl(): string
    {
        return CourseResource::getUrl('edit', ['record' => $this->getRecord(), 'relation' => '0']);
    }

    public function stagePage(string $name, ?string $replace = null, bool $oversized = false): void
    {
        $this->authorizeVisual();
        if ($this->batchSize >= (int) config('eduflow.image_batch_max_files')) {
            $this->addError('pages', 'Este lote atingiu o limite de arquivos. Conclua a preparação e envie o próximo lote.');

            return;
        }
        $this->batchSize++;
        $index = $this->pageIndex($replace);
        if ($replace !== null && $index === null) {
            return;
        }
        if ($index === null && count($this->pages) >= (int) config('eduflow.material_max_pages')) {
            $this->addError('pages', 'A apostila atingiu o limite de páginas.');

            return;
        }
        $row = $index === null ? ['key' => (string) Str::uuid()] : $this->pages[$index];
        try {
            if ($oversized) {
                throw ValidationException::withMessages(['pages' => 'O arquivo ultrapassa o tamanho permitido.']);
            }
            if (! $this->pendingImage instanceof TemporaryUploadedFile) {
                throw ValidationException::withMessages(['pages' => 'Falha no envio. Selecione a imagem novamente.']);
            }
            $staged = app(MaterialPages::class)->stage($this->getRecord(), $this->material(), $this->edition, $this->pendingImage);
            $row = array_intersect_key($row, array_flip(['key', 'id'])) + $staged + [
                'url' => route('preview.material.staged', ['course' => $this->getRecord(), 'token' => $staged['token']]),
            ];
        } catch (ValidationException $error) {
            $row['original_filename'] ??= Str::limit($name, 255, '');
            $row['error'] = implode(' ', $error->validator->errors()->all());
        } finally {
            $this->pendingImage = null;
        }
        $this->pages[$index ?? count($this->pages)] = $row;
    }

    public function finishBatch(): void
    {
        $this->authorizeVisual();
        $this->batchSize = 0;
        if ($this->initialOrder && $this->pages !== []) {
            usort($this->pages, fn (array $left, array $right): int => strnatcasecmp($left['original_filename'], $right['original_filename']));
            $this->initialOrder = false;
        }
    }

    public function removePage(string $key): void
    {
        $this->authorizeVisual();
        if (($index = $this->pageIndex($key)) !== null) {
            array_splice($this->pages, $index, 1);
        }
    }

    public function keepPage(string $key): void
    {
        $this->authorizeVisual();
        if (($index = $this->pageIndex($key)) !== null && isset($this->pages[$index]['url'])) {
            unset($this->pages[$index]['error']);
        }
    }

    public function movePage(string $key, string $target): void
    {
        $this->authorizeVisual();
        $this->resetErrorBag('pagePosition');
        $from = $this->pageIndex($key);
        $to = match ($target) {
            'up' => $from === null ? null : $from - 1,
            'down' => $from === null ? null : $from + 1,
            default => $this->pageIndex($target),
        };
        if ($from !== null && $to !== null && $from !== $to && isset($this->pages[$to])) {
            $row = array_splice($this->pages, $from, 1);
            array_splice($this->pages, $to, 0, $row);
            $this->initialOrder = false;
        }
    }

    public function sortPage(string $key, int $position): void
    {
        $this->movePageToPosition($key, $position + 1);
    }

    public function movePageToPosition(string $key, mixed $position): void
    {
        $this->authorizeVisual();
        $this->resetErrorBag('pagePosition');
        $count = count($this->pages);
        $validated = Validator::make(['pagePosition' => $position], [
            'pagePosition' => 'required|integer|min:1|max:'.$count,
        ], ['pagePosition.*' => 'Informe uma posição inteira entre 1 e '.$count.'.'])->validate();

        $this->movePage($key, $this->pages[(int) $validated['pagePosition'] - 1]['key']);
    }

    public function save(): void
    {
        Gate::authorize('update', $this->getRecord());
        $this->resetErrorBag();
        $data = $this->form->getState();
        $material = $this->material();
        $isVisual = ($data['material_format'] ?? null) === 'images';
        if ($isVisual && array_filter($this->pages, fn (array $page): bool => isset($page['error']))) {
            throw ValidationException::withMessages(['pages' => 'Reenvie ou remova as imagens com erro antes de salvar.']);
        }

        $data['confirm_format_change'] = $data['confirmFormatChange'] ?? false;
        unset($data['confirmFormatChange']);
        if ($material) {
            $data['material_revision'] = $this->revision;
        }
        if ($isVisual && ! $material?->isLicensed()) {
            $this->finishBatch();
            $data['material_edition'] = $this->edition;
            $data['material_pages'] = array_map(fn (array $page): array => array_intersect_key($page, array_flip(['id', 'token'])), $this->pages);
        }

        app(CourseRecordWriter::class)->save($this->getRecord(), Content::class, ['type' => 'pdf'] + $data, $material);
        Notification::make()->title('Apostila salva')->success()->send();
        $this->redirect($this->listUrl());
    }

    private function material(): ?Content
    {
        return $this->materialId === null ? null : $this->getRecord()->contents()->where('type', 'pdf')->whereKey($this->materialId)->firstOrFail();
    }

    private function authorizeVisual(): void
    {
        Gate::authorize('update', $this->getRecord());
        abort_if($this->material()?->isLicensed(), 403);
        abort_unless(($this->data['material_format'] ?? null) === 'images' && in_array($this->data['access_level'] ?? null, array_keys(Content::LEVELS), true), 422);
    }

    private function pageIndex(?string $key): ?int
    {
        $index = array_search($key, array_column($this->pages, 'key'), true);

        return $index === false ? null : $index;
    }
}
