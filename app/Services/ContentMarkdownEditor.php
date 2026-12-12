<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContentMarkdownEditor
{
    /** @return array{markdown: string, snapshot: string} */
    public function open(Course $course, string $type, array $ids): array
    {
        $records = $this->records($course, $type, $ids);
        $lines = [];
        foreach ($records as $record) {
            $lines[] = '# '.($record->module?->title ?? '[Sem módulo]');
            $lines[] = '<!-- content:'.$record->id.' -->';
            $title = $record->title;
            if (preg_match('/^(?:#|Descrição:|[-•]|\\\\|<!--)/iu', $title) || str_contains($title, '|')) {
                $title = '\\'.json_encode($title, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $lines[] = $title.($type === 'video' && $record->video_url ? ' | '.$record->video_url : '');
            foreach (explode("\n", $record->description ?? '') as $description) {
                $lines[] = 'Descrição: '.$description;
            }
            $lines[] = '';
        }
        $markdown = implode("\n", $lines);
        Validator::make(compact('markdown'), ['markdown' => 'required|string|max:100000'])->validate();

        return ['markdown' => $markdown, 'snapshot' => Crypt::encryptString(json_encode([
            'course' => $course->id, 'type' => $type, 'user' => auth()->id(),
            'ids' => $records->modelKeys(), 'hash' => $this->fingerprint($course, $type),
        ], JSON_THROW_ON_ERROR))];
    }

    /** @return array<int, array{id: int, before: array, after: array}> */
    public function review(Course $course, string $type, string $markdown, string $snapshot): array
    {
        Validator::make(compact('markdown'), ['markdown' => 'required|string|max:100000'])->validate();
        try {
            $state = json_decode(Crypt::decryptString($snapshot), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            $this->invalid('A seleção expirou. Reabra o painel.');
        }
        abort_unless($state['course'] === $course->id && $state['type'] === $type && $state['user'] === auth()->id(), 403);
        $records = $this->records($course, $type, $state['ids']);
        if (! hash_equals($state['hash'], $this->fingerprint($course, $type))) {
            $this->invalid('Os conteúdos foram alterados. Reabra o painel para continuar.');
        }
        $module = null;
        $id = null;
        $block = [];
        $rows = [];
        $flush = function () use (&$id, &$block, &$rows, &$module, $type): void {
            if ($id === null) {
                return;
            }
            $text = implode("\n", $block);
            $originalTitle = null;
            if (isset($block[0]) && str_starts_with($block[0], '\\')) {
                if (! preg_match('/^\\\\("(?:[^"\\\\]|\\\\.)*")(.*)$/u', $block[0], $matches)) {
                    $this->invalid('Título escapado inválido.');
                }
                $originalTitle = json_decode($matches[1], true);
                if (! is_string($originalTitle)) {
                    $this->invalid('Título escapado inválido.');
                }
                $block[0] = 'Título'.$matches[2];
                $text = implode("\n", $block);
            }
            $parsed = app(ContentImport::class)->parse($type, $text);
            if ($parsed['errors'] || count($parsed['rows']) !== 1 || isset($rows[$id])) {
                $this->invalid(implode(' ', $parsed['errors']) ?: 'Cada identificador deve conter exatamente um conteúdo e aparecer uma vez.');
            }
            $row = $parsed['rows'][0];
            $descriptions = [];
            foreach ($block as $line) {
                if (preg_match('/^Descrição: ?(.*)$/iu', $line, $matches)) {
                    $descriptions[] = $matches[1];
                }
            }
            $description = implode("\n", $descriptions);
            $rows[$id] = ['title' => $originalTitle ?? $row['title'], 'description' => $description === '' ? null : $description, 'module_title' => $module];
            if ($type === 'video') {
                $rows[$id]['video_url'] = $row['video_url'];
            }
            $id = null;
            $block = [];
        };
        foreach (preg_split('/\R/u', $markdown) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, '#')) {
                $flush();
                $module = trim(ltrim($line, '#'));
                if ($module === '' || Str::length($module) > 255) {
                    $this->invalid('Nome de módulo inválido.');
                }
                $module = $module === '[Sem módulo]' ? null : $module;
            } elseif (preg_match('/^<!-- content:([1-9][0-9]*) -->$/', $line, $matches)) {
                $flush();
                $id = (int) $matches[1];
            } elseif ($id === null) {
                $this->invalid('Mantenha o identificador antes de cada conteúdo.');
            } else {
                $block[] = $line;
            }
        }
        $flush();
        $ids = array_keys($rows);
        sort($ids);
        $expected = $records->modelKeys();
        sort($expected);
        if ($ids !== $expected) {
            $this->invalid('Mantenha todos os identificadores da seleção, sem adicionar ou remover conteúdos.');
        }
        $changes = [];
        foreach ($rows as $id => $row) {
            $record = $records->find($id);
            Validator::make($row, ['title' => 'required|string|max:255', 'description' => 'nullable|string|max:10000'])->validate();
            $before = ['title' => $record->title, 'description' => $record->description, 'module_title' => $record->module?->title];
            if ($type === 'video') {
                $before['video_url'] = $record->video_url;
            }
            $changes[] = ['id' => $id, 'before' => $before, 'after' => $row];
        }

        return $changes;
    }

    public function save(Course $course, string $type, string $markdown, string $snapshot): int
    {
        return app(SchoolStorage::class)->serialized($course->school_id, function () use ($course, $type, $markdown, $snapshot): int {
            Course::lockForUpdate()->findOrFail($course->id);
            $changes = $this->review($course, $type, $markdown, $snapshot);
            $records = $this->records($course, $type, array_column($changes, 'id'));
            $modules = $course->modules()->where('type', $type)->orderBy('sort_order')->orderBy('id')->get();
            $writer = app(CourseRecordWriter::class);
            $destinations = [];
            foreach ($changes as $change) {
                $title = $change['after']['module_title'];
                $record = $records->find($change['id']);
                $module = $title === null ? null : ($record->module?->title === $title ? $record->module : $modules->first(fn (Module $module): bool => Str::lower($module->title) === Str::lower($title)));
                if ($title !== null && ! $module) {
                    $module = $writer->save($course, Module::class, ['type' => $type, 'title' => $title]);
                    $modules->push($module);
                }
                $destinations[$change['id']] = $module?->id;
            }
            $orders = [];
            foreach (collect($changes)->groupBy(fn (array $change): string => (string) ($destinations[$change['id']] ?? 'none')) as $group) {
                $moduleId = $destinations[$group->first()['id']];
                $positions = $records->filter(fn (Content $record): bool => $record->module_id === $moduleId && $destinations[$record->id] === $moduleId)->pluck('sort_order')->sort()->values()->all();
                $last = (int) $course->contents()->where('type', $type)->where('module_id', $moduleId)->max('sort_order');
                foreach ($group as $change) {
                    $record = $records->find($change['id']);
                    $orders[$record->id] = $record->module_id === $moduleId ? array_shift($positions) : ++$last;
                }
            }
            $updated = 0;
            foreach ($changes as $change) {
                $record = $records->find($change['id']);
                $data = $change['after'];
                unset($data['module_title']);
                $data += ['module_id' => $destinations[$record->id], 'sort_order' => $orders[$record->id]];
                $record->fill($data);
                if ($record->isDirty()) {
                    $writer->save($course, Content::class, $data, $record);
                    $updated++;
                }
            }

            return $updated;
        });
    }

    private function records(Course $course, string $type, array $ids): Collection
    {
        Gate::authorize('update', $course);
        Validator::make(compact('type', 'ids'), ['type' => 'required|in:video,pdf', 'ids' => 'required|array|min:1|max:'.config('eduflow.import_max_items'), 'ids.*' => 'required|integer|distinct'])->validate();
        $records = $course->contents()->where('school_id', $course->school_id)->where('type', $type)->whereIn('id', $ids)->with('module')->orderByRaw('module_id is null')->orderBy(Module::select('sort_order')->whereColumn('modules.id', 'contents.module_id'))->orderBy('module_id')->orderBy('sort_order')->orderBy('id')->get();
        if ($records->count() !== count($ids)) {
            $this->invalid('Selecione somente conteúdos deste curso e desta aba. Reabra o painel.');
        }

        return $records;
    }

    private function fingerprint(Course $course, string $type): string
    {
        return hash('sha256', json_encode([
            $course->contents()->where('type', $type)->orderBy('id')->get()->map->getAttributes()->all(),
            $course->modules()->where('type', $type)->orderBy('id')->get()->map->getAttributes()->all(),
        ], JSON_THROW_ON_ERROR));
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['markdown' => $message]);
    }
}
