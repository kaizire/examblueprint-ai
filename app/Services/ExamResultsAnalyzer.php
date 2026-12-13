<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ExamResultsAnalyzer
{
    public function inspect(UploadedFile $file, Collection $questions): array
    {
        if ($questions->isEmpty()) {
            throw ValidationException::withMessages(['results_file' => 'This examination has no questions to analyze.']);
        }

        $items = $questions->values()->map(fn ($question) => [
            'question' => $question,
            'choices' => collect($question->choices ?? [])->map(fn ($choice) => $this->cleanChoice((string) $choice))->values()->all(),
        ]);
        $handle = $this->openCsvStream($file);
        try {
            $delimiter = $this->detectDelimiter($handle);
            rewind($handle);
            $firstRow = fgetcsv($handle, null, $delimiter, '"', '');
            if (! is_array($firstRow)) {
                throw ValidationException::withMessages(['results_file' => 'The CSV file is empty.']);
            }

            $hasHeader = $this->looksLikeHeader($firstRow, $items);
            $columns = $hasHeader
                ? array_map(fn ($header) => trim((string) $header), $firstRow)
                : array_map(fn ($index) => 'Column '.($index + 1), array_keys($firstRow));
            $normalizedHeaders = array_map(fn ($header) => $this->normalizeHeader($header), $columns);

            return [
                'columns' => $columns,
                'has_header' => $hasHeader,
                'delimiter' => $this->delimiterLabel($delimiter),
                'suggested_mapping' => $this->suggestMapping($normalizedHeaders, $items, $hasHeader, count($firstRow)),
            ];
        } finally {
            fclose($handle);
        }
    }

    public function analyze(UploadedFile $file, Collection $questions, ?array $mapping = null): array
    {
        if ($questions->isEmpty()) {
            throw ValidationException::withMessages(['results_file' => 'This examination has no questions to analyze.']);
        }

        $items = $questions->values()->map(function ($question, $index) {
            $choices = collect($question->choices ?? [])->map(fn ($choice) => $this->cleanChoice((string) $choice))->values()->all();
            $correctAnswer = trim((string) $question->correct_answer);
            if ($correctAnswer === '') {
                throw ValidationException::withMessages(['results_file' => 'Question '.($index + 1).' has no answer key and cannot be scored.']);
            }
            $correctChoice = $choices ? $this->choiceIndex($correctAnswer, $choices) : null;
            if ($choices && $correctChoice === null) {
                throw ValidationException::withMessages(['results_file' => 'Question '.($index + 1).' has an answer key that does not match any answer choice. Fix the key before analyzing results.']);
            }

            return [
                'question' => $question,
                'choices' => $choices,
                'correct_choice' => $correctChoice,
            ];
        });

        $handle = $this->openCsvStream($file);

        try {
            $delimiter = $this->detectDelimiter($handle);
            rewind($handle);
            $firstRow = fgetcsv($handle, null, $delimiter, '"', '');
            if (! is_array($firstRow)) {
                throw ValidationException::withMessages(['results_file' => 'The CSV file is empty.']);
            }

            $students = [];
            $seenCodes = [];
            if ($mapping !== null) {
                $hasHeader = filter_var($mapping['has_header'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $columns = $this->validateManualMapping($mapping, count($firstRow), $items);
                $rowNumber = $hasHeader ? 1 : 0;
                if ($mapping['layout'] === 'long') {
                    $this->readLongRows(
                        $handle,
                        $delimiter,
                        array_fill(0, count($firstRow), ''),
                        $columns,
                        $items,
                        $students,
                        $seenCodes,
                        $rowNumber,
                        $hasHeader ? null : $firstRow
                    );
                } else {
                    if (! $hasHeader) {
                        $rowNumber++;
                        $this->appendWideRow($firstRow, count($firstRow), $columns['question_columns'], $columns['student_column'], $items, $students, $seenCodes, $rowNumber);
                    }
                    while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                        $rowNumber++;
                        $this->appendWideRow($row, count($firstRow), $columns['question_columns'], $columns['student_column'], $items, $students, $seenCodes, $rowNumber);
                    }
                }
            } else {
                $rowNumber = $this->looksLikeHeader($firstRow, $items) ? 1 : 0;
                if ($rowNumber === 1) {
                    $headers = array_map(fn ($header) => $this->normalizeHeader((string) $header), $firstRow);
                    $longColumns = $this->longFormatColumns($headers);
                    if ($longColumns) {
                        $this->readLongRows($handle, $delimiter, $headers, $longColumns, $items, $students, $seenCodes, $rowNumber);
                    } else {
                        [$questionColumns, $idColumn] = $this->wideFormatColumns($headers, $items);
                        while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                            $rowNumber++;
                            $this->appendWideRow($row, count($headers), $questionColumns, $idColumn, $items, $students, $seenCodes, $rowNumber);
                        }
                    }
                } else {
                    [$idColumn, $questionColumns] = $this->headerlessColumns(count($firstRow), $items->count());
                    $rowNumber++;
                    $this->appendWideRow($firstRow, count($firstRow), $questionColumns, $idColumn, $items, $students, $seenCodes, $rowNumber);
                    while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
                        $rowNumber++;
                        $this->appendWideRow($row, count($firstRow), $questionColumns, $idColumn, $items, $students, $seenCodes, $rowNumber);
                    }
                }
            }
        } finally {
            fclose($handle);
        }

        if ($students === []) {
            throw ValidationException::withMessages(['results_file' => 'The CSV must include at least one response row.']);
        }

        return $this->buildSummary($items, $students);
    }

    private function openCsvStream(UploadedFile $file)
    {
        $contents = file_get_contents($file->getRealPath());
        if (! is_string($contents)) {
            throw new \RuntimeException('The results CSV could not be read.');
        }
        if (str_starts_with($contents, "\xFF\xFE")) {
            $contents = mb_convert_encoding(substr($contents, 2), 'UTF-8', 'UTF-16LE');
        } elseif (str_starts_with($contents, "\xFE\xFF")) {
            $contents = mb_convert_encoding(substr($contents, 2), 'UTF-8', 'UTF-16BE');
        } elseif (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        } elseif (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        $handle = fopen('php://temp', 'w+b');
        if (! is_resource($handle)) {
            throw new \RuntimeException('The results CSV could not be prepared for analysis.');
        }
        if (fwrite($handle, $contents) !== strlen($contents)) {
            fclose($handle);
            throw new \RuntimeException('The results CSV could not be prepared for analysis.');
        }
        rewind($handle);

        return $handle;
    }

    private function suggestMapping(array $headers, Collection $items, bool $hasHeader, int $columnCount): ?array
    {
        if (! $hasHeader) {
            try {
                [$studentColumn, $questionColumns] = $this->headerlessColumns($columnCount, $items->count());

                return ['layout' => 'wide', 'has_header' => false, 'student_column' => $studentColumn, 'question_columns' => $questionColumns];
            } catch (ValidationException) {
                return null;
            }
        }

        if ($longColumns = $this->longFormatColumns($headers)) {
            return ['layout' => 'long', 'has_header' => true] + $longColumns;
        }

        try {
            [$questionColumns, $studentColumn] = $this->wideFormatColumns($headers, $items);

            return ['layout' => 'wide', 'has_header' => true, 'student_column' => $studentColumn, 'question_columns' => $questionColumns];
        } catch (ValidationException) {
            return null;
        }
    }

    private function validateManualMapping(array $mapping, int $columnCount, Collection $items): array
    {
        $isValidColumn = fn ($column) => filter_var($column, FILTER_VALIDATE_INT) !== false
            && (int) $column >= 0 && (int) $column < $columnCount;
        if (($mapping['layout'] ?? null) === 'wide') {
            $questionColumns = $mapping['question_columns'] ?? null;
            if (! is_array($questionColumns) || count($questionColumns) !== $items->count()) {
                throw ValidationException::withMessages(['mapping.question_columns' => 'Map exactly one CSV column to each exam question.']);
            }
            $questionColumns = array_values($questionColumns);
            if (collect($questionColumns)->contains(fn ($column) => ! $isValidColumn($column))
                || count(array_unique(array_map('intval', $questionColumns))) !== count($questionColumns)) {
                throw ValidationException::withMessages(['mapping.question_columns' => 'Each question must use a different valid CSV column.']);
            }
            $questionColumns = array_map('intval', $questionColumns);
            $studentColumn = $mapping['student_column'] ?? null;
            if ($studentColumn !== null && (! $isValidColumn($studentColumn) || in_array((int) $studentColumn, $questionColumns, true))) {
                throw ValidationException::withMessages(['mapping.student_column' => 'Choose a valid identifier column separate from the question columns.']);
            }

            return ['question_columns' => $questionColumns, 'student_column' => $studentColumn === null ? null : (int) $studentColumn];
        }

        if (($mapping['layout'] ?? null) === 'long') {
            $studentColumn = $mapping['student_column'] ?? null;
            $questionColumn = $mapping['question_column'] ?? null;
            $responseColumn = $mapping['response_column'] ?? null;
            $columns = [$studentColumn, $questionColumn, $responseColumn];
            if (collect($columns)->contains(fn ($column) => ! $isValidColumn($column))
                || count(array_unique(array_map('intval', $columns))) !== 3) {
                throw ValidationException::withMessages(['mapping' => 'Choose different valid columns for student, question, and response.']);
            }

            return [
                'student' => (int) $studentColumn,
                'question' => (int) $questionColumn,
                'response' => (int) $responseColumn,
                'question_is_id' => filter_var($mapping['question_is_id'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        throw ValidationException::withMessages(['mapping.layout' => 'Choose wide or long CSV layout.']);
    }

    private function detectDelimiter($handle): string
    {
        $bestDelimiter = ',';
        $mostColumns = 1;
        foreach ([',', ';', "\t", '|'] as $delimiter) {
            rewind($handle);
            $row = fgetcsv($handle, null, $delimiter, '"', '');
            if (is_array($row) && count($row) > $mostColumns) {
                $bestDelimiter = $delimiter;
                $mostColumns = count($row);
            }
        }

        return $bestDelimiter;
    }

    private function delimiterLabel(string $delimiter): string
    {
        return match ($delimiter) {
            "\t" => 'tab',
            '|' => 'pipe',
            ';' => 'semicolon',
            default => 'comma',
        };
    }

    private function looksLikeHeader(array $firstRow, Collection $items): bool
    {
        $values = array_map(fn ($value) => $this->normalizeHeader((string) $value), $firstRow);
        foreach ($values as $value) {
            if ($this->isStudentColumn($value) || $this->isMetadataColumn($value) || $this->isLongQuestionColumn($value)
                || $this->isResponseColumn($value) || $this->questionIndexFromLabel($value, $items) !== null) {
                return true;
            }
        }

        $questionCount = $items->count();
        if (count($values) === $questionCount + 1) {
            $tailLooksLikeAnswers = true;
            foreach (array_slice($firstRow, 1) as $index => $value) {
                if (! $this->responseLooksValid((string) $value, $items[$index])) {
                    $tailLooksLikeAnswers = false;
                    break;
                }
            }

            return ! $tailLooksLikeAnswers && ! $this->looksLikeIdentifier((string) ($firstRow[0] ?? ''));
        }
        if (count($values) === $questionCount) {
            foreach ($firstRow as $index => $value) {
                if (! $this->responseLooksValid((string) $value, $items[$index])) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    private function wideFormatColumns(array $headers, Collection $items): array
    {
        $questionColumns = array_fill(0, $items->count(), null);
        $candidateColumns = [];
        $idColumn = null;
        foreach ($headers as $columnIndex => $header) {
            $questionIndex = $this->questionIndexFromLabel($header, $items);
            if ($questionIndex !== null) {
                if ($questionColumns[$questionIndex] !== null) {
                    throw ValidationException::withMessages(['results_file' => 'More than one CSV column appears to match Q'.($questionIndex + 1).'.']);
                }
                $questionColumns[$questionIndex] = $columnIndex;
                continue;
            }
            if ($this->isStudentColumn($header)) {
                $idColumn ??= $columnIndex;
                continue;
            }
            if (! $this->isMetadataColumn($header)) {
                $candidateColumns[] = $columnIndex;
            }
        }

        if (count(array_filter($questionColumns, fn ($column) => $column !== null)) === $items->count()) {
            return [$questionColumns, $idColumn];
        }
        if (count($candidateColumns) === $items->count()) {
            return [$candidateColumns, $idColumn];
        }
        if ($idColumn === null && count($candidateColumns) === $items->count() + 1) {
            $idColumn = array_shift($candidateColumns);

            return [$candidateColumns, $idColumn];
        }

        throw ValidationException::withMessages([
            'results_file' => 'Could not identify one response column per exam question. Rename question headers to Q1, Q2… or make the response columns the only non-student/non-summary columns.',
        ]);
    }

    private function headerlessColumns(int $columnCount, int $questionCount): array
    {
        if ($columnCount === $questionCount + 1) {
            return [0, range(1, $questionCount)];
        }
        if ($columnCount === $questionCount) {
            return [null, range(0, $questionCount - 1)];
        }

        throw ValidationException::withMessages([
            'results_file' => "Headerless CSVs must contain {$questionCount} answer columns, optionally preceded by one student identifier column.",
        ]);
    }

    private function appendWideRow(array $row, int $columnCount, array $questionColumns, ?int $idColumn, Collection $items, array &$students, array &$seenCodes, int $rowNumber): void
    {
        if (count($row) > $columnCount) {
            throw ValidationException::withMessages(['results_file' => "CSV row {$rowNumber} contains more fields than its header."]);
        }
        $row = array_pad(array_map(fn ($value) => trim((string) $value), $row), $columnCount, '');
        if (collect($row)->every(fn ($value) => $value === '')) {
            return;
        }

        $studentCode = $idColumn === null ? '' : $row[$idColumn];
        $this->appendStudent($studentCode, $row, $questionColumns, $items, $students, $seenCodes, $rowNumber);
    }

    private function readLongRows($handle, string $delimiter, array $headers, array $columns, Collection $items, array &$students, array &$seenCodes, int &$rowNumber, ?array $firstDataRow = null): void
    {
        $studentIndex = [];
        $seenQuestions = [];
        $processRow = function (array $row) use ($headers, $columns, $items, &$students, &$seenCodes, &$rowNumber, &$studentIndex, &$seenQuestions): void {
            $rowNumber++;
            if (count($row) > count($headers)) {
                throw ValidationException::withMessages(['results_file' => "CSV row {$rowNumber} contains more fields than its header."]);
            }
            $row = array_pad(array_map(fn ($value) => trim((string) $value), $row), count($headers), '');
            if (collect($row)->every(fn ($value) => $value === '')) {
                return;
            }

            $studentCode = $row[$columns['student']];
            if ($studentCode === '' || mb_strlen($studentCode) > 80) {
                throw ValidationException::withMessages(['results_file' => "CSV row {$rowNumber} must have a student identifier of 1–80 characters."]);
            }
            $normalizedCode = mb_strtolower($studentCode);
            if (! array_key_exists($normalizedCode, $studentIndex)) {
                if (count($studentIndex) >= 2000) {
                    throw ValidationException::withMessages(['results_file' => 'A single analysis can include at most 2,000 respondents.']);
                }
                $studentIndex[$normalizedCode] = count($students);
                $students[] = [
                    'score' => 0,
                    'outcomes' => array_fill(0, $items->count(), null),
                    'selections' => array_fill(0, $items->count(), null),
                ];
                $seenCodes[$normalizedCode] = true;
            }

            $questionValue = $row[$columns['question']];
            $questionIndex = $this->questionIndexFromValue($questionValue, $items, $columns['question_is_id']);
            if ($questionIndex === null) {
                throw ValidationException::withMessages(['results_file' => "CSV row {$rowNumber} has a question value that does not match this examination."]);
            }
            if (isset($seenQuestions[$normalizedCode][$questionIndex])) {
                throw ValidationException::withMessages(['results_file' => "CSV row {$rowNumber} repeats a question response for the same student."]);
            }

            $response = $row[$columns['response']];
            [$isCorrect, $selection] = $this->scoreResponse($response, $items[$questionIndex], $questionIndex + 1, $rowNumber);
            $studentIndexForRow = $studentIndex[$normalizedCode];
            $students[$studentIndexForRow]['outcomes'][$questionIndex] = $isCorrect;
            $students[$studentIndexForRow]['selections'][$questionIndex] = $selection;
            $students[$studentIndexForRow]['score'] += $isCorrect === true ? 1 : 0;
            $seenQuestions[$normalizedCode][$questionIndex] = true;
        };
        if ($firstDataRow !== null) {
            $processRow($firstDataRow);
        }
        while (($row = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $processRow($row);
        }
    }

    private function longFormatColumns(array $headers): ?array
    {
        $columns = ['student' => null, 'question' => null, 'response' => null, 'question_is_id' => false];
        foreach ($headers as $index => $header) {
            if ($this->isStudentColumn($header)) {
                $columns['student'] ??= $index;
            } elseif ($this->isLongQuestionColumn($header)) {
                $columns['question'] ??= $index;
                $columns['question_is_id'] = in_array($header, ['question id', 'item id', 'qid'], true);
            } elseif ($this->isResponseColumn($header)) {
                $columns['response'] ??= $index;
            }
        }

        return $columns['student'] !== null && $columns['question'] !== null && $columns['response'] !== null
            ? $columns
            : null;
    }

    private function isStudentColumn(string $header): bool
    {
        return in_array($header, [
            'id', 'sid', 'student', 'student id', 'student code', 'student number', 'student no',
            'student name', 'learner', 'learner id', 'learner code', 'learner name',
            'respondent', 'respondent id', 'participant', 'participant id', 'candidate',
            'candidate id', 'name', 'email', 'email address', 'username', 'user id',
            'matric number', 'roll number', 'admission number',
        ], true);
    }

    private function isMetadataColumn(string $header): bool
    {
        return in_array($header, [
            'class', 'class name', 'section', 'group', 'grade', 'grade level', 'date',
            'timestamp', 'time stamp', 'submitted at', 'completion time', 'duration',
            'score', 'total score', 'total', 'points', 'total points', 'marks',
            'percentage', 'ip address', 'school',
        ], true);
    }

    private function isLongQuestionColumn(string $header): bool
    {
        return in_array($header, ['question', 'question text', 'question id', 'question number', 'question no', 'item', 'item id', 'item number', 'item no', 'q', 'qid'], true);
    }

    private function isResponseColumn(string $header): bool
    {
        return in_array($header, ['answer', 'response', 'student answer', 'student response', 'selected answer', 'selected option', 'answer text', 'response text', 'choice', 'option', 'correctness', 'result'], true);
    }

    private function questionIndexFromLabel(string $label, Collection $items): ?int
    {
        if (preg_match('/^(?:q|question|item|response|answer)[\s_\-#]*(?:no[\s.]*)?(\d+).*$/', $label, $match) === 1
            || preg_match('/^(\d+)(?:[\s.):_\-].*)?$/', $label, $match) === 1) {
            $index = (int) $match[1] - 1;

            return $index >= 0 && $index < $items->count() ? $index : null;
        }

        $textMatches = $items->filter(fn ($item) => $label === $this->normalizeHeader((string) $item['question']->question_text));
        if ($textMatches->count() === 1) {
            return $textMatches->keys()->first();
        }

        return null;
    }

    private function questionIndexFromValue(string $value, Collection $items, bool $isId): ?int
    {
        $normalized = $this->normalizeHeader($value);
        if ($isId) {
            foreach ($items as $index => $item) {
                if ((string) $item['question']->id === trim($value)) {
                    return $index;
                }
            }
        }

        $index = $this->questionIndexFromLabel($normalized, $items);
        if ($index !== null) {
            return $index;
        }

        foreach ($items as $index => $item) {
            if ($normalized === $this->normalizeHeader((string) $item['question']->question_text)) {
                return $index;
            }
        }

        return null;
    }

    private function responseLooksValid(string $response, array $item): bool
    {
        if (trim($response) === '') {
            return true;
        }
        $normalized = $this->normalizeAnswer($response);
        $correctAnswer = $this->normalizeAnswer((string) $item['question']->correct_answer);
        if (in_array($normalized, ['correct', 'incorrect', '1', '0'], true)
            || (in_array($normalized, ['true', 'false', 'yes', 'no'], true) && in_array($correctAnswer, ['true', 'false', 'yes', 'no'], true))) {
            return true;
        }
        if ($item['choices']) {
            return $this->choiceIndex($response, $item['choices']) !== null;
        }

        return $this->normalizeAnswer($response) === $this->normalizeAnswer((string) $item['question']->correct_answer);
    }

    private function looksLikeIdentifier(string $value): bool
    {
        $value = trim($value);

        return preg_match('/^(?:[a-z]*[-_]?)?\d+$/i', $value) === 1;
    }

    private function normalizeHeader(string $header): string
    {
        $header = preg_replace('/^\xEF\xBB\xBF/', '', trim($header)) ?? trim($header);
        $header = \Illuminate\Support\Str::ascii($header);
        $header = preg_replace('/([a-z])([A-Z])/', '$1 $2', $header) ?? $header;
        $header = mb_strtolower($header);
        $header = preg_replace('/[^a-z0-9]+/', ' ', $header) ?? $header;

        return trim(preg_replace('/\s+/', ' ', $header) ?? $header);
    }

    private function appendStudent(string $studentCode, array $row, array $questionColumns, Collection $items, array &$students, array &$seenCodes, int $rowNumber): void
    {
        if ($studentCode !== '') {
            if (mb_strlen($studentCode) > 80) {
                throw ValidationException::withMessages(['results_file' => "The student identifier on CSV row {$rowNumber} is too long."]);
            }
            $normalizedCode = mb_strtolower($studentCode);
            if (isset($seenCodes[$normalizedCode])) {
                throw ValidationException::withMessages(['results_file' => "The student identifier on CSV row {$rowNumber} is duplicated. Use one unique row per learner in wide-format CSVs."]);
            }
            $seenCodes[$normalizedCode] = true;
        }

        $outcomes = [];
        $selections = [];
        $score = 0;
        foreach ($items as $index => $item) {
            $response = (string) ($row[$questionColumns[$index]] ?? '');
            [$isCorrect, $selection] = $this->scoreResponse($response, $item, $index + 1, $rowNumber);
            $outcomes[] = $isCorrect;
            $selections[] = $selection;
            $score += $isCorrect === true ? 1 : 0;
        }
        $students[] = ['score' => $score, 'outcomes' => $outcomes, 'selections' => $selections];
        if (count($students) > 2000) {
            throw ValidationException::withMessages(['results_file' => 'A single analysis can include at most 2,000 respondents.']);
        }
    }

    private function scoreResponse(string $response, array $item, int $questionNumber, int $rowNumber): array
    {
        if ($response === '') {
            return [null, null];
        }

        if ($item['choices']) {
            $selection = $this->choiceIndex($response, $item['choices']);
            if ($selection !== null) {
                return [$selection === $item['correct_choice'], $selection];
            }
        }

        $normalized = $this->normalizeAnswer($response);
        $correctAnswer = $this->normalizeAnswer((string) $item['question']->correct_answer);
        if ($normalized === $correctAnswer) {
            return [true, null];
        }
        $booleanValues = ['true' => true, 'yes' => true, 'false' => false, 'no' => false];
        if (isset($booleanValues[$normalized], $booleanValues[$correctAnswer])) {
            return [$booleanValues[$normalized] === $booleanValues[$correctAnswer], null];
        }
        if (in_array($normalized, ['correct', '1'], true)) {
            return [true, null];
        }
        if (in_array($normalized, ['incorrect', '0'], true)) {
            return [false, null];
        }

        throw ValidationException::withMessages([
            'results_file' => $item['choices']
                ? "CSV row {$rowNumber}, Q{$questionNumber} must use a listed choice, its option label, or Correct/Incorrect."
                : "CSV row {$rowNumber}, Q{$questionNumber} must contain the exact answer key or a Correct/Incorrect marker.",
        ]);
    }

    private function buildSummary(Collection $items, array $students): array
    {
        $respondentCount = count($students);
        $rankedStudents = collect($students)->values()->all();
        usort($rankedStudents, fn ($left, $right) => $right['score'] <=> $left['score']);
        $groupSize = max(1, (int) ceil($respondentCount * 0.27));
        $upperGroup = array_slice($rankedStudents, 0, $groupSize);
        $lowerGroup = array_slice($rankedStudents, -$groupSize);

        $itemReports = [];
        $topicTotals = [];
        $totalCorrect = 0;
        $recommendations = [];

        foreach ($items as $index => $item) {
            $correct = 0;
            $incorrect = 0;
            $omitted = 0;
            $choiceCounts = array_fill(0, count($item['choices']), 0);
            foreach ($students as $student) {
                $outcome = $student['outcomes'][$index];
                if ($outcome === true) {
                    $correct++;
                    $totalCorrect++;
                } elseif ($outcome === false) {
                    $incorrect++;
                } else {
                    $omitted++;
                }
                $selection = $student['selections'][$index];
                if ($selection !== null) {
                    $choiceCounts[$selection]++;
                }
            }

            $percentCorrect = round($correct / $respondentCount * 100, 1);
            $difficulty = $percentCorrect < 30 ? 'Difficult' : ($percentCorrect > 80 ? 'Easy' : 'Moderate');
            $discrimination = null;
            if ($respondentCount >= 10) {
                $upperRate = collect($upperGroup)->avg(fn ($student) => $student['outcomes'][$index] === true ? 1 : 0);
                $lowerRate = collect($lowerGroup)->avg(fn ($student) => $student['outcomes'][$index] === true ? 1 : 0);
                $discrimination = round($upperRate - $lowerRate, 2);
            }

            $question = $item['question'];
            $topic = trim((string) $question->topic) ?: 'Unclassified';
            $topicKey = mb_strtolower($topic);
            $topicTotals[$topicKey] ??= ['topic' => $topic, 'question_count' => 0, 'correct_total' => 0];
            $topicTotals[$topicKey]['question_count']++;
            $topicTotals[$topicKey]['correct_total'] += $percentCorrect;

            $choiceReport = collect($item['choices'])->map(function ($choice, $choiceIndex) use ($choiceCounts, $item) {
                return [
                    'label' => chr(65 + $choiceIndex),
                    'text' => $choice,
                    'count' => $choiceCounts[$choiceIndex],
                    'is_correct' => $choiceIndex === $item['correct_choice'],
                ];
            })->all();

            $itemReports[] = [
                'position' => $index + 1,
                'question_text' => $question->question_text,
                'topic' => $topic,
                'question_type' => $question->question_type,
                'correct_count' => $correct,
                'incorrect_count' => $incorrect,
                'omitted_count' => $omitted,
                'percent_correct' => $percentCorrect,
                'observed_difficulty' => $difficulty,
                'discrimination_index' => $discrimination,
                'choices' => $choiceReport,
            ];

            if ($percentCorrect < 30) {
                $recommendations[] = "Review Q".($index + 1)." for lesson alignment, wording, and answer-key accuracy; {$percentCorrect}% of learners answered correctly.";
            } elseif ($percentCorrect > 90) {
                $recommendations[] = "Q".($index + 1)." was answered correctly by {$percentCorrect}% of learners; consider whether it provides enough challenge.";
            }
            if ($discrimination !== null && $discrimination < 0) {
                $recommendations[] = 'Review Q'.($index + 1).' promptly: lower-scoring learners answered it correctly more often than higher-scoring learners.';
            } elseif ($discrimination !== null && $discrimination < 0.15) {
                $recommendations[] = 'Review Q'.($index + 1).' for clarity and alignment; it did not clearly distinguish higher- and lower-scoring groups.';
            }
            if ($choiceReport && collect($choiceReport)->contains(fn ($choice) => ! $choice['is_correct'] && $choice['count'] === 0)) {
                $recommendations[] = 'At least one distractor in Q'.($index + 1).' was never selected; consider whether it is plausible and useful.';
            }
        }

        $topicReports = collect($topicTotals)->map(function ($topic) {
            return [
                'topic' => $topic['topic'],
                'question_count' => $topic['question_count'],
                'mean_percent_correct' => round($topic['correct_total'] / $topic['question_count'], 1),
            ];
        })->values()->all();
        foreach ($topicReports as $topic) {
            if ($topic['mean_percent_correct'] < 60) {
                $recommendations[] = "Consider revisiting {$topic['topic']}; mean correct responses were {$topic['mean_percent_correct']}% across {$topic['question_count']} question(s).";
            }
        }
        if ($recommendations === []) {
            $recommendations[] = 'No threshold-based item flags were found. Review the questions and classroom context before drawing conclusions.';
        }

        $caveats = ['These statistics are descriptive signals, not proof of learning or question quality. Review them alongside classroom context.'];
        if ($respondentCount < 10) {
            $caveats[] = 'Fewer than 10 responses: discrimination indices are not calculated, and all results may be unstable.';
        } elseif ($respondentCount < 30) {
            $caveats[] = 'Small cohort: interpret item statistics and discrimination indices cautiously.';
        }

        return [
            'respondent_count' => $respondentCount,
            'overall_percent_correct' => round($totalCorrect / ($respondentCount * $items->count()) * 100, 1),
            'items' => $itemReports,
            'topics' => $topicReports,
            'recommendations' => array_values(array_unique($recommendations)),
            'caveats' => $caveats,
        ];
    }

    private function choiceIndex(string $answer, array $choices): ?int
    {
        if (preg_match('/^([A-Z])(?:[.)]\s*.*)?$/i', trim($answer), $match) === 1) {
            $index = ord(strtoupper($match[1])) - 65;
            if (array_key_exists($index, $choices)) {
                return $index;
            }
        }

        $normalized = $this->normalizeAnswer($this->cleanChoice($answer));
        foreach ($choices as $index => $choice) {
            if ($normalized === $this->normalizeAnswer($choice)) {
                return $index;
            }
        }

        return null;
    }

    private function cleanChoice(string $choice): string
    {
        return trim(preg_replace('/^[A-Z][.)]\s*/i', '', trim($choice)) ?? $choice);
    }

    private function normalizeAnswer(string $answer): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($answer)) ?? trim($answer);

        return mb_strtolower($normalized);
    }
}
