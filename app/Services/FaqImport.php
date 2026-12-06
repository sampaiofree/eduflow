<?php

namespace App\Services;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FaqImport
{
    /** @return array{rows: array, duplicates: array} */
    public function parse(string $text, array $existing = []): array
    {
        $rows = [];
        $duplicates = [];
        $question = null;
        $answer = [];
        $seen = array_map(fn (array $row): string => Str::lower(trim($row['question'] ?? '')), $existing);
        $finish = function () use (&$rows, &$duplicates, &$seen, &$question, &$answer): void {
            if ($question === null) {
                return;
            }
            $body = trim(implode("\n", $answer));
            if ($question === '' || $body === '' || mb_strlen($question) > 255 || mb_strlen($body) > 10000) {
                throw ValidationException::withMessages(['markdown' => 'Cada pergunta precisa de título e resposta válidos.']);
            }
            $key = Str::lower($question);
            if (in_array($key, $seen, true)) {
                $duplicates[] = $question;
            } else {
                $rows[] = ['question' => $question, 'answer' => $body];
                $seen[] = $key;
            }
        };
        foreach (preg_split('/\R/u', $text) as $line) {
            if (trim($line) === '##') {
                throw ValidationException::withMessages(['markdown' => 'Informe o título após ##.']);
            }
            if (preg_match('/^##\s+(.+)$/u', trim($line), $match)) {
                $finish();
                $question = trim($match[1]);
                $answer = [];
            } elseif ($question === null && trim($line) !== '') {
                throw ValidationException::withMessages(['markdown' => 'Comece cada pergunta com ## seguido do título.']);
            } else {
                $answer[] = $line;
            }
        }
        $finish();
        if ($question === null) {
            throw ValidationException::withMessages(['markdown' => 'Informe ao menos uma pergunta iniciada por ##.']);
        }

        return compact('rows', 'duplicates');
    }
}
