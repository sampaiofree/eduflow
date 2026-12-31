<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PartnerPage;
use App\Filament\Resources\Schools\SchoolResource;
use App\Services\PartnerCatalog;
use App\Services\PartnerPlatform;
use App\Services\SchoolWallet;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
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

    public string $search = '';

    public array $selection = [];

    public array $formats = [];

    #[Locked]
    public array $review = [];

    #[Locked]
    public array $imports = [];

    public array $failures = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function offers(): Builder
    {
        return app(PartnerCatalog::class)->offers($this->school());
    }

    public function viewContentAction(): Action
    {
        return Action::make('viewContent')->label('Ver conteúdo')->link()
            ->modalHeading('Conteúdo do curso')->modalWidth('2xl')->stickyModalHeader()
            ->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->modalContent(function (array $arguments): View {
                $offer = $this->offers()->findOrFail((int) ($arguments['id'] ?? 0));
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
        $this->validate(['selection' => 'required|array|max:50', 'selection.*' => 'integer|distinct']);
        $this->review = [];
        foreach ($this->offers()->whereKey($this->selection)->get() as $offer) {
            $this->review[$offer->id] = ['title' => $offer->sourceCourse->title, 'revision' => $offer->revision, 'template' => (bool) $offer->commercial_template];
            if ($offer->commercial_template) {
                $this->formats[$offer->id] ??= 'template';
            }
        }
        if (count($this->review) !== count($this->selection)) {
            $this->selection = array_values(array_intersect($this->selection, array_keys($this->review)));
            $this->review = [];
            throw ValidationException::withMessages(['selection' => 'Removemos da seleção os cursos que saíram do catálogo. Confira os cursos disponíveis.']);
        }
    }

    public function backToCatalog(): void
    {
        if ($this->imports) {
            $this->reset('selection', 'formats');
        }
        $this->reset('review', 'failures', 'imports');
        $this->resetValidation();
    }

    public function add(): void
    {
        $this->validate(['formats.*' => 'required|in:template,content']);
        $school = $this->school();
        foreach ($this->review as $id => $item) {
            if (isset($this->imports[$id]) && ! DB::table('licensing_imports')->where('state', 'failed')->where('id', $this->imports[$id])->exists()) {
                continue;
            }
            try {
                $useTemplate = $item['template'] && ($this->formats[$id] ?? null) === 'template';
                $this->imports[$id] = app(PartnerCatalog::class)->add($school->id, $id, $item['revision'], $useTemplate);
                unset($this->failures[$id]);
            } catch (ValidationException $e) {
                $this->failures[$id] = $e->validator->errors()->first();
            }
        }
    }

    public function progress(): void
    {
        if (! $this->imports || $this->failures) {
            return;
        }
        $courses = DB::table('licensing_imports')->where('licensee_school_id', $this->school()->id)->whereIn('id', $this->imports)->where('state', 'complete')->pluck('course_id');
        if ($courses->count() === count($this->review)) {
            $this->redirect(PartnerSalesPage::getUrl($courses->count() === 1 ? ['course' => $courses->first()] : []));
        }
    }

    protected function getViewData(): array
    {
        $school = $this->school();
        $offers = $this->offers()->whereHas('sourceCourse', fn ($q) => $q->where('title', 'like', '%'.$this->search.'%'))->orderBy('id')->paginate(9);
        $counts = app(PartnerCatalog::class)->counts($offers->modelKeys());
        $previous = DB::table('licensing_imports as i')->join('school_licenses as l', 'l.id', '=', 'i.school_license_id')->where('i.licensee_school_id', $school->id)
            ->whereIn('l.offer_id', $offers->pluck('id'))->whereIn('i.command_id', $offers->map(fn ($o) => 'catalog-'.$o->id))->get(['l.offer_id', 'i.state', 'i.course_id'])->keyBy('offer_id');
        $imports = DB::table('licensing_imports')->where('licensee_school_id', $school->id)->whereIn('id', $this->imports)->get(['id', 'state', 'failure_code']);
        $states = $imports->pluck('state', 'id');
        $messages = $imports->where('state', 'failed')->keyBy('id')->map(fn (object $import): string => match ($import->failure_code) {
            'material_unavailable' => 'Não foi possível acessar a apostila deste curso. Tente novamente ou avise a escola responsável.',
            'cover_unavailable' => 'Não foi possível acessar a capa do curso. Tente novamente ou escolha “Somente conteúdo” para criar seus próprios planos.',
            'storage_required' => 'O armazenamento do curso está indisponível. Avise a escola responsável.',
            'review_required' => 'Volte ao catálogo e confira a oferta e as permissões antes de tentar novamente.',
            default => 'Não foi possível adicionar este curso. Tente novamente.',
        });
        $poll = $states->contains('pending') || $states->contains('copying')
            || ($this->review && $states->filter(fn (string $state): bool => $state === 'complete')->count() === count($this->review));
        $welcome = app(PartnerPlatform::class)->options()['welcome'] !== 'off' && ! DB::table('school_credit_lots')->where('school_id', $school->id)->whereNotNull('document_key')->exists();

        return compact('offers', 'counts', 'previous', 'states', 'messages', 'poll', 'welcome') + ['balance' => app(SchoolWallet::class)->balance($school->id)];
    }
}
