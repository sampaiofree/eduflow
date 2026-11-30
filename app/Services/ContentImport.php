<?php

namespace App\Services;

use App\Models\Content;
use App\Models\Course;
use App\Models\Module;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContentImport
{
    public function preview(Course $course, string $type, string $text): array
    {
        Gate::authorize('update', $course);
        abort_unless(in_array($type, ['pdf', 'video'], true), 422);
        $rows = [];
        $errors = [];
        $module = null;
        $pending = null;
        foreach (preg_split('/\R/u', $text) as $lineNumber => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (str_starts_with($line, '#')) {
                if ($pending !== null) {
                    $errors[] = 'Módulo sem conteúdo na linha '.$pending.'.';
                }
                $module = trim(ltrim($line, '#'));
                $pending = $lineNumber + 1;
                if ($module === '' || Str::length($module) > 255) {
                    $errors[] = 'Cabeçalho inválido na linha '.($lineNumber + 1).'.';
                }

                continue;
            }
            $title = trim(preg_replace('/^(?:[-•]\s*)+/u', '', $line));
            if ($title === '' || Str::length($title) > 255) {
                $errors[] = 'Título inválido na linha '.($lineNumber + 1).'.';

                continue;
            }
            $rows[] = ['title' => $title, 'module_title' => $module ?: null];
            $pending = null;
        }
        if ($pending !== null) {
            $errors[] = 'Módulo sem conteúdo na linha '.$pending.'.';
        }
        if (! $rows) {
            $errors[] = 'Informe pelo menos um título.';
        }
        if (count($rows) > config('eduflow.import_max_items')) {
            $errors[] = 'O lote ultrapassa o limite de '.config('eduflow.import_max_items').' itens.';
        }

        return ['rows' => $rows, 'errors' => $errors, 'warnings' => $this->warnings($course, $type, $rows), 'modules' => count(array_unique(array_filter(array_column($rows, 'module_title'))))];
    }

    public function warnings(Course $course, string $type, array $rows): array
    {
        $existing = $course->contents()->where('type', $type)->with('module')->get();
        $seen = [];
        $warnings = [];
        $modules = $course->modules()->where('type', $type)->get();
        foreach ($rows as $row) {
            $title = Str::lower(trim($row['title']));
            $module = Str::lower(trim($row['module_title'] ?? ''));
            $key = $module.'|'.$title;
            if (isset($seen[$key]) || $existing->contains(fn (Content $item): bool => Str::lower($item->title) === $title && Str::lower($item->module?->title ?? '') === $module)) {
                $warnings[] = 'Título repetido: '.$row['title'].($module ? ' — '.$row['module_title'] : ' — sem módulo');
            }
            $seen[$key] = true;
        }
        foreach (array_unique(array_filter(array_column($rows, 'module_title'))) as $title) {
            if ($modules->contains(fn (Module $m): bool => Str::lower($m->title) === Str::lower($title))) {
                $warnings[] = 'O módulo existente “'.$title.'” será reutilizado.';
            }
        }

        return array_values(array_unique($warnings));
    }

    public function commit(Course $course, string $type, array $rows, string $token, bool $allowDuplicates = false): int
    {
        Gate::authorize('update', $course);
        abort_unless(in_array($type, ['pdf', 'video'], true), 422);
        Validator::make(['rows' => $rows, 'token' => $token], [
            'token' => 'required|uuid', 'rows' => 'required|array|min:1|max:'.config('eduflow.import_max_items'),
            'rows.*.title' => 'required|string|max:255', 'rows.*.module_title' => 'nullable|string|max:255',
        ])->validate();
        $rows = array_map(fn (array $row): array => ['title' => $row['title'], 'module_title' => $row['module_title'] ?? null], $rows);
        $hash = $this->hash($type, $rows);

        return app(SchoolStorage::class)->serialized($course->school_id, function () use ($course, $type, $rows, $token, $allowDuplicates, $hash): int {
            Course::lockForUpdate()->findOrFail($course->id);
            if (($previous = $this->previousCount($course, $token, $hash)) !== null) {
                return $previous;
            }

            if (! $allowDuplicates && array_filter($this->warnings($course, $type, $rows), fn (string $warning): bool => str_starts_with($warning, 'Título repetido:'))) {
                throw ValidationException::withMessages(['duplicates' => 'Confirme os títulos repetidos antes de importar.']);
            }

            $this->insertRows($course, $type, $rows);
            $this->recordImport($course, $token, $hash, count($rows));

            return count($rows);
        });
    }

    public function commitPdf(Course $course, array $row, UploadedFile $file, string $token, int $storageVersion, bool $allowDuplicates): void
    {
        Gate::authorize('update', $course);
        $row = ['title' => $row['title'], 'module_title' => $row['module_title'] ?? null, 'access_level' => $row['access_level'] ?? 'public'];
        if (! in_array($row['access_level'], ['public', 'registered'], true)) {
            throw ValidationException::withMessages(['access_level' => 'Selecione um nível válido para o PDF.']);
        }
        $hash = $this->hash('pdf', [$row]);

        app(CourseFiles::class)->withUploads($course, function (callable $store) use ($course, $row, $file, $token, $hash, $storageVersion, $allowDuplicates): void {
            Course::lockForUpdate()->findOrFail($course->id);
            if ($this->previousCount($course, $token, $hash) !== null) {
                return;
            }

            if (app(SchoolStorage::class)->requireSettings($course->school_id)->version !== $storageVersion) {
                throw ValidationException::withMessages(['storage' => 'A configuração R2 mudou durante a importação. Selecione novamente este arquivo.']);
            }
            if (! $allowDuplicates && array_filter($this->warnings($course, 'pdf', [$row]), fn (string $warning): bool => str_starts_with($warning, 'Título repetido:'))) {
                throw ValidationException::withMessages(['duplicates' => 'Confirme os títulos repetidos antes de importar.']);
            }

            $row['pdf_path'] = $store($file, 'pdfs');
            $this->insertRows($course, 'pdf', [$row]);
            $this->recordImport($course, $token, $hash, 1);
        });
    }

    private function hash(string $type, array $rows): string
    {
        return hash('sha256', json_encode([$type, $rows], JSON_THROW_ON_ERROR));
    }

    private function previousCount(Course $course, string $token, string $hash): ?int
    {
        $previous = DB::table('content_imports')->where('id', $token)->first();
        if (! $previous) {
            return null;
        }

        abort_unless((int) $previous->course_id === $course->id && (int) $previous->user_id === (int) auth()->id() && hash_equals($previous->payload_hash, $hash), 409);

        return (int) $previous->item_count;
    }

    private function recordImport(Course $course, string $token, string $hash, int $count): void
    {
        DB::table('content_imports')->insert(['id' => $token, 'course_id' => $course->id, 'user_id' => auth()->id(), 'payload_hash' => $hash, 'item_count' => $count, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function insertRows(Course $course, string $type, array $rows): void
    {
        $modules = $course->modules()->where('type', $type)->orderBy('sort_order')->orderBy('id')->get();
        $writer = app(CourseRecordWriter::class);
        foreach ($rows as $row) {
            $moduleId = null;
            $moduleTitle = trim($row['module_title'] ?? '');
            if ($moduleTitle !== '') {
                $module = $modules->first(fn (Module $module): bool => Str::lower($module->title) === Str::lower($moduleTitle));
                if (! $module) {
                    $module = $writer->save($course, Module::class, ['title' => $moduleTitle, 'type' => $type]);
                    $modules->push($module);
                }
                $moduleId = $module->id;
            }
            $writer->save($course, Content::class, ['type' => $type, 'title' => trim($row['title']), 'module_id' => $moduleId, 'access_level' => empty($row['pdf_path']) ? 'paid' : $row['access_level'], 'pdf_path' => $row['pdf_path'] ?? null, 'status' => 'draft']);
        }
    }
}
