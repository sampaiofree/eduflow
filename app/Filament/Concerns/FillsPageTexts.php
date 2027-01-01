<?php

namespace App\Filament\Concerns;

use App\Services\PageTextDefaults;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Livewire\Component;

trait FillsPageTexts
{
    /**
     * @param  array<string, string>  $fields
     * @param  list<array<string, mixed>>  $suggestions
     */
    private static function fillTextsAction(string $name, string $label, array $fields = [], ?string $list = null, array $suggestions = [], string $key = 'text', int $limit = 20): Action
    {
        return Action::make($name)->label($label)->icon(Heroicon::OutlinedSparkles)
            ->action(function (Component $livewire) use ($fields, $list, $suggestions, $key, $limit): void {
                $data = $livewire->data;
                foreach ($fields as $path => $value) {
                    if (blank(data_get($data, $path))) {
                        data_set($data, $path, $value);
                    }
                }

                if ($list !== null) {
                    $rows = data_get($data, $list) ?? [];
                    $normalize = static fn (array $row): string => Str::lower(Str::squish($row[$key] ?? ''));
                    $existing = array_map($normalize, $rows);
                    foreach ($suggestions as $row) {
                        if (count($rows) >= $limit) {
                            break;
                        }
                        if (in_array($normalize($row), $existing, true) || (isset($row['name']) && in_array($row['name'], array_column($rows, 'name'), true))) {
                            continue;
                        }
                        $rows[(string) Str::uuid()] = $row;
                    }
                    data_set($data, $list, $rows);
                }

                if ($data === $livewire->data) {
                    Notification::make()->info()->title('Nada a preencher')->body('Os campos já estão preenchidos ou a lista atingiu o limite.')->send();

                    return;
                }

                $livewire->data = $data;
                Notification::make()->success()->title('Textos preenchidos')->body('Mantivemos o que você escreveu. Revise e salve as alterações.')->send();
            });
    }

    private static function testimonialsField(string $path, string $help): Repeater
    {
        return Repeater::make($path)->label('Depoimentos')->collapsible()->collapsed()
            ->afterLabel(self::fillTextsAction('fillTestimonials', 'Preencher depoimentos', list: $path, suggestions: PageTextDefaults::TESTIMONIALS))
            ->helperText('Os exemplos são rascunhos. Troque o nome e a mensagem por um relato real antes de autorizar a publicação. '.$help)
            ->addActionLabel('Adicionar depoimento')
            ->itemLabel(fn (array $state): string => filled($state['name'] ?? null) ? $state['name'] : 'Novo depoimento')
            ->schema([
                TextInput::make('name')->label('Nome de exibição')->required()->maxLength(120)->live(onBlur: true),
                Textarea::make('text')->label('Depoimento')->required()->maxLength(1000),
                ...($path === 'presentation_testimonials' ? [Hidden::make('original_index')->rules(['nullable', 'integer', 'min:0', 'max:19'])] : []),
                Toggle::make('authorized')->label('Publicação autorizada')->default(false)
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if ($value && PageTextDefaults::isExample(['name' => $get('name'), 'text' => $get('text')])) {
                            $fail('Substitua o nome e a mensagem de exemplo por um depoimento real autorizado.');
                        }
                    }),
            ])->reorderableWithButtons()->defaultItems(0)->maxItems(20)->columnSpanFull();
    }
}
