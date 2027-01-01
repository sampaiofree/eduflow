<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Filament\Resources\Schools\SchoolResource;
use App\Models\LicensingOffer;
use App\Services\CatalogEditions;
use App\Services\PartnerCatalog;
use App\Services\SchoolWallet;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

class PartnerCatalogPage extends PartnerPage
{
    use WithPagination;

    protected static string|\UnitEnum|null $navigationGroup = SchoolResource::CATALOG_NAVIGATION_GROUP;

    protected static ?string $navigationLabel = 'Importar cursos';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCloudArrowDown;

    protected static ?string $title = 'Cursos disponíveis';

    protected static ?string $slug = 'catalogo';

    protected string $view = 'filament.pages.partner-catalog';

    #[Locked]
    public bool $firstCourses = false;

    public string $search = '';

    public array $selection = [];

    private ?LicensingOffer $previewedOffer = null;

    #[Locked]
    public array $review = [];

    #[Locked]
    public array $imports = [];

    #[Locked]
    public array $failures = [];

    public function mount(): void
    {
        parent::mount();
        $this->firstCourses = app(PartnerCatalog::class)->needsFirstCourses($this->school());
        if (! $this->firstCourses) {
            return;
        }

        $batch = session("first_course_imports.{$this->schoolId}", []);
        $imports = DB::table('licensing_imports as i')
            ->join('school_licenses as l', 'l.id', '=', 'i.school_license_id')
            ->join('courses as c', 'c.id', '=', 'i.course_id')
            ->where('i.licensee_school_id', $this->schoolId)->where('i.command_id', 'like', 'catalog-%')
            ->when($batch, fn ($query) => $query->whereIn('i.id', $batch),
                fn ($query) => $query->whereIn('i.state', ['pending', 'copying']))
            ->get(['i.id', 'l.offer_id', 'c.title']);
        foreach ($imports as $import) {
            $this->imports[$import->offer_id] = $import->id;
            $this->review[$import->offer_id] = ['title' => $import->title];
        }
    }

    public function getLayout(): string
    {
        return $this->firstCourses ? 'filament-panels::components.layout.base' : parent::getLayout();
    }

    public function getHeading(): ?string
    {
        return $this->firstCourses ? null : parent::getHeading();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->reset('search');
        $this->resetPage();
    }

    public function removeSelection(int $id): void
    {
        $this->selection = array_values(array_diff($this->selection, [$id]));
        $this->resetValidation('selection');
    }

    private function offers(): Builder
    {
        return app(PartnerCatalog::class)->offers($this->school());
    }

    /** @param  list<int>  $offerIds */
    private function previousImports(array $offerIds): Collection
    {
        return DB::table('licensing_imports as i')->join('school_licenses as l', 'l.id', '=', 'i.school_license_id')
            ->where('i.licensee_school_id', $this->schoolId)->whereIn('l.offer_id', $offerIds)
            ->whereIn('i.command_id', array_map(fn (int $id): string => 'catalog-'.$id, $offerIds))
            ->get(['l.offer_id', 'i.state', 'i.course_id'])->keyBy('offer_id');
    }

    protected function canSelect(LicensingOffer $offer, ?object $import, bool $available): bool
    {
        return $available && $offer->commercial_template && (! $import || $import->state === 'failed');
    }

    private function previewOffer(int $id): LicensingOffer
    {
        if ($this->previewedOffer?->id !== $id) {
            $this->previewedOffer = $this->offers()->findOrFail($id);
        }

        return $this->previewedOffer;
    }

    private function canSelectPreview(int $id): bool
    {
        return $this->canSelect($this->previewOffer($id), $this->previousImports([$id])->get($id),
            app(CatalogEditions::class)->statuses([$id])[$id]['available']);
    }

    public function viewContentAction(): Action
    {
        return Action::make('viewContent')->label('Ver conteúdo')->link()
            ->modalHeading('Conteúdo do curso')->modalWidth('2xl')->stickyModalHeader()
            ->stickyModalFooter()->modalCancelActionLabel('Fechar')
            ->modalSubmitAction(function (Action $action, array $arguments): Action|bool {
                $id = (int) ($arguments['id'] ?? 0);
                if (! $this->canSelectPreview($id)) {
                    return false;
                }

                return $action->label(in_array($id, $this->selection) ? 'Desmarcar curso' : 'Selecionar curso');
            })
            ->action(function (array $arguments): void {
                $id = (int) ($arguments['id'] ?? 0);
                if (! $this->canSelectPreview($id)) {
                    $this->addError('selection', 'Este curso não está mais disponível para seleção.');

                    return;
                }

                if (in_array($id, $this->selection)) {
                    $this->removeSelection($id);
                } else {
                    $this->selection[] = $id;
                }
            })
            ->modalContent(function (array $arguments): View {
                $offer = $this->previewOffer((int) ($arguments['id'] ?? 0));
                $contents = app(PartnerCatalog::class)->items()->where('i.offer_id', $offer->id)
                    ->orderBy('c.sort_order')->orderBy('c.id')->get(['c.id', 'c.module_id', 'c.title', 'c.type']);
                $modules = $offer->sourceCourse->modules()->whereIn('id', $contents->pluck('module_id')->filter()->unique())
                    ->orderBy('sort_order')->orderBy('id')->get(['id', 'title', 'type']);

                return view('filament.partner-catalog-content', [
                    'offerId' => $offer->id,
                    'title' => $offer->sourceCourse->title,
                    'contents' => $contents,
                    'modules' => $modules,
                ]);
            });
    }

    public function reviewSelection(): void
    {
        $this->validate(['selection' => 'required|array|max:50', 'selection.*' => 'integer|distinct'], [
            'selection.required' => 'Selecione pelo menos um curso.',
            'selection.max' => 'Adicione até 50 cursos de cada vez.',
        ]);
        $this->review = [];
        $incomplete = false;
        $offers = $this->offers()->whereKey($this->selection)->get();
        $materials = app(CatalogEditions::class)->statuses($offers->modelKeys());
        foreach ($offers as $offer) {
            if (! $offer->commercial_template || ! $materials[$offer->id]['available']) {
                $incomplete = true;

                continue;
            }
            $this->review[$offer->id] = ['title' => $offer->sourceCourse->title, 'revision' => $offer->revision];
        }
        if (count($this->review) !== count($this->selection)) {
            $this->selection = array_values(array_intersect($this->selection, array_keys($this->review)));
            $this->reset('review', 'imports', 'failures');
            throw ValidationException::withMessages(['selection' => $incomplete
                ? 'Removemos da seleção os cursos que ainda estão em preparação.'
                : 'Removemos da seleção os cursos que saíram do catálogo. Confira os cursos disponíveis.']);
        }
    }

    public function backToCatalog(): void
    {
        if ($this->firstCourses) {
            session()->forget("first_course_imports.{$this->schoolId}");
        }
        if ($this->imports) {
            $this->reset('selection');
        }
        $this->reset('review', 'failures', 'imports');
        $this->resetValidation();
    }

    public function add(): void
    {
        if ($this->firstCourses || ! $this->review) {
            if ($this->review) {
                $this->selection = array_keys($this->review);
            }
            $this->reviewSelection();
        }
        $school = $this->school();
        $existingImports = DB::table('licensing_imports')->where('licensee_school_id', $school->id)
            ->whereIn('id', $this->imports)->where('state', '!=', 'failed')->pluck('id');
        foreach ($this->review as $id => $item) {
            if ($existingImports->contains($this->imports[$id] ?? null)) {
                continue;
            }
            try {
                $this->imports[$id] = app(PartnerCatalog::class)->add($school->id, $id, $item['revision'], template: true);
                unset($this->failures[$id]);
            } catch (ValidationException $e) {
                $this->failures[$id] = $e->validator->errors()->first();
            }
        }
        if ($this->firstCourses && $this->imports) {
            session()->put("first_course_imports.{$this->schoolId}", $this->imports);
        }
    }

    public function progress(): void
    {
        if (! $this->imports || $this->failures) {
            return;
        }
        $courses = DB::table('licensing_imports')->where('licensee_school_id', $this->school()->id)->whereIn('id', $this->imports)->where('state', 'complete')->pluck('course_id');
        if ($courses->count() === count($this->review)) {
            if ($this->firstCourses) {
                session()->forget("first_course_imports.{$this->schoolId}");
            }
            $drafts = $this->school()->courses()->whereKey($courses)->where('status', 'draft')->count();
            if ($drafts) {
                Notification::make()->warning()->title('Publicação pendente')
                    ->body('Confira os cursos em rascunho e o modelo de certificado da escola. Os planos já estão configurados para matrícula manual.')->send();
            } else {
                session()->flash("published_course.{$this->schoolId}", $courses->first());
                Notification::make()->success()->title($courses->count() === 1 ? 'Curso publicado' : 'Cursos publicados')
                    ->body('Os planos estão ativos com matrícula manual. Para usar um link de checkout ou Pix, abra Configurar vendas.')->send();
            }
            $this->redirect(PartnerDashboard::getUrl());
        }
    }

    protected function getViewData(): array
    {
        $school = $this->school();
        $imports = DB::table('licensing_imports')->where('licensee_school_id', $school->id)->whereIn('id', $this->imports)->get(['id', 'state', 'failure_code', 'course_id']);
        $states = $imports->pluck('state', 'id');
        $messages = $imports->where('state', 'failed')->keyBy('id')->map(fn (object $import): string => match ($import->failure_code) {
            'material_unavailable' => 'Não foi possível acessar a apostila deste curso. Tente novamente ou avise a escola responsável.',
            'cover_unavailable' => 'Não foi possível acessar a capa do curso. Tente novamente ou avise a escola responsável.',
            'storage_required' => 'O armazenamento do curso está indisponível. Avise a escola responsável.',
            'review_required' => 'Volte ao catálogo e confira a oferta e as permissões antes de tentar novamente.',
            default => 'Não foi possível adicionar este curso. Tente novamente.',
        });
        $completed = $imports->where('state', 'complete')->count();
        $poll = $states->contains('pending') || $states->contains('copying')
            || ($this->review && $completed === count($this->review));
        $data = compact('school', 'states', 'messages', 'poll', 'completed') + ['courseIds' => $imports->pluck('course_id', 'id')];
        if (! $this->review) {
            $offers = $this->offers()->whereHas('sourceCourse', fn ($q) => $q->where('title', 'like', '%'.trim($this->search).'%'))
                ->orderByRaw('case when commercial_template is null then 1 else 0 end')->orderBy('id')->paginate(9);
            $counts = app(PartnerCatalog::class)->counts($offers->modelKeys());
            $previous = $this->previousImports($offers->modelKeys());
            $hiddenIds = collect($this->selection)->filter(fn (mixed $id): bool => is_numeric($id))->diff($offers->modelKeys())->take(50);
            $hiddenSelections = $hiddenIds->isEmpty() ? collect() : $this->offers()
                ->join('courses as source', 'source.id', '=', 'licensing_offers.source_course_id')
                ->whereKey($hiddenIds)->orderBy('licensing_offers.id')->pluck('source.title', 'licensing_offers.id');
            $materials = app(CatalogEditions::class)->statuses($offers->modelKeys());
            $data += compact('offers', 'counts', 'previous', 'hiddenSelections', 'materials');
        }
        if ($this->firstCourses) {
            return $data;
        }

        $wallet = app(SchoolWallet::class);

        return $data + ['welcome' => $wallet->welcomeOffer($school), 'balance' => $wallet->balance($school->id)];
    }
}
