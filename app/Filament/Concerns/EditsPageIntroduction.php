<?php

namespace App\Filament\Concerns;

use App\Models\Course;
use App\Services\CourseRecordWriter;
use App\Services\PageTextDefaults;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

trait EditsPageIntroduction
{
    /** @var array{title: string, description: string}|array{} */
    #[Locked]
    public array $initialPageIntroduction = [];

    /** @param Closure(Course): array{title: string, description: string} $introduction */
    protected function editPageIntroductionAction(string $titleAttribute, string $descriptionAttribute, Closure $introduction): Action
    {
        /** @var Course $course */
        $course = $this->getOwnerRecord();

        return Action::make('editPageIntroduction')
            ->label('Editar texto da página')
            ->modalSubmitActionLabel('Salvar')
            ->authorize(fn (): bool => Gate::allows('update', $course))
            ->fillForm(function () use ($course, $introduction): array {
                Gate::authorize('update', $course);

                return $this->initialPageIntroduction = array_map(Str::trim(...), $introduction($course));
            })
            ->schema([
                TextInput::make('title')->label('Título')->trim()->required()->maxLength(255)
                    ->afterLabel(Action::make('fillIntroduction')->label('Preencher textos em branco')->icon(Heroicon::OutlinedSparkles)
                        ->action(function (Get $get, Set $set) use ($course, $titleAttribute, $descriptionAttribute): void {
                            if (blank($get('title'))) {
                                $set('title', Course::RECOMMENDED_SALES_TEXTS[$titleAttribute]);
                            }
                            if (blank($get('description'))) {
                                $set('description', Course::RECOMMENDED_SALES_TEXTS[$descriptionAttribute]
                                    ?? ($course->school->plan_purchase_notice ?: PageTextDefaults::PLAN_DESCRIPTION));
                            }
                        })),
                Textarea::make('description')->label('Descrição')->trim()->maxLength(10000)
                    ->helperText('Deixe em branco para ocultar a descrição.'),
            ])
            ->action(function (array $data, Action $action) use ($course, $titleAttribute, $descriptionAttribute): void {
                $data['description'] ??= '';
                $changes = [];

                foreach (['title' => $titleAttribute, 'description' => $descriptionAttribute] as $field => $attribute) {
                    if ($data[$field] !== ($this->initialPageIntroduction[$field] ?? null)) {
                        $changes[$attribute] = $data[$field];
                    }
                }

                if ($changes !== []) {
                    app(CourseRecordWriter::class)->updateCourse($course, $changes);
                    $action->success();
                }
            })
            ->successNotificationTitle('Texto da página atualizado');
    }
}
