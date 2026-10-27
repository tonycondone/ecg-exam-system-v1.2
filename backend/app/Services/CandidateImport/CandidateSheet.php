<?php

namespace App\Services\CandidateImport;

use App\Support\Xlsx;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Reads a candidate list (Excel .xlsx or .csv): a heading row with Name and
 * Email (Phone and Staff ID optional, any order, common spellings accepted),
 * then one candidate per row. Each row is checked on its own; the caller adds
 * checks that need the database.
 */
class CandidateSheet
{
    public const MAX_ROWS = 2000;

    public const COLUMNS = ['Name', 'Email', 'Phone', 'Staff ID'];

    /** Heading spellings (lower case, spaces/punctuation removed) => field. */
    private const HEADINGS = [
        'name' => 'name', 'fullname' => 'name', 'candidatename' => 'name', 'candidate' => 'name',
        'email' => 'email', 'emailaddress' => 'email', 'mail' => 'email',
        'phone' => 'phone', 'phonenumber' => 'phone', 'mobile' => 'phone', 'mobilenumber' => 'phone',
        'telephone' => 'phone', 'tel' => 'phone', 'contact' => 'phone', 'phoneno' => 'phone',
        'staffid' => 'staff_id', 'staffnumber' => 'staff_id', 'staffno' => 'staff_id', 'employeeid' => 'staff_id',
    ];

    /**
     * @return list<array{row: int, name: string, email: string, phone: string|null, staff_id: string|null, errors: list<string>}>
     */
    public function read(UploadedFile $file): array
    {
        $rows = strtolower($file->getClientOriginalExtension()) === 'csv'
            ? $this->csvRows($file->getRealPath())
            : Xlsx::rows($file->getRealPath());

        if ($rows === []) {
            throw new RuntimeException('The file is empty. Put the headings Name and Email in the first row, then one candidate per row.');
        }

        $headingRow = array_key_first($rows);
        $columns = $this->columns($rows[$headingRow]);
        unset($rows[$headingRow]);

        if ($rows === []) {
            throw new RuntimeException('No candidates were found under the headings.');
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new RuntimeException('This file has ' . count($rows) . ' candidates. Upload at most ' . self::MAX_ROWS . ' at a time.');
        }

        $items = [];
        foreach ($rows as $number => $cells) {
            $value = fn (string $field) => isset($columns[$field]) ? trim(preg_replace('/\s+/u', ' ', $cells[$columns[$field]] ?? '')) : '';
            $item = [
                'row' => $number,
                'name' => $value('name'),
                'email' => mb_strtolower($value('email')),
                'phone' => $value('phone') === '' ? null : $value('phone'),
                'staff_id' => $value('staff_id') === '' ? null : $value('staff_id'),
            ];
            $item['errors'] = self::problems($item);
            $items[] = $item;
        }

        return $items;
    }

    /**
     * What's wrong with one candidate's details, in plain words.
     *
     * @param array{name: string, email: string, phone: string|null, staff_id: string|null} $item
     *
     * @return list<string>
     */
    public static function problems(array $item): array
    {
        $errors = [];
        if ($item['name'] === '') {
            $errors[] = 'The name is missing.';
        } elseif (mb_strlen($item['name']) > 255) {
            $errors[] = 'The name is longer than 255 characters.';
        }

        if ($item['email'] === '') {
            $errors[] = 'The email is missing.';
        } elseif (mb_strlen($item['email']) > 255 || filter_var($item['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = "\"{$item['email']}\" is not a valid email address.";
        }

        if ($item['phone'] !== null && (mb_strlen($item['phone']) > 30 || ! preg_match('/^\+?[0-9 ()-]{6,}$/', $item['phone']))) {
            $errors[] = "\"{$item['phone']}\" is not a valid phone number.";
        }
        if ($item['staff_id'] !== null && mb_strlen($item['staff_id']) > 50) {
            $errors[] = 'The staff ID is longer than 50 characters.';
        }

        return $errors;
    }

    /**
     * Which column holds which field.
     *
     * @param list<string> $headings
     *
     * @return array<string, int>
     */
    private function columns(array $headings): array
    {
        $columns = [];
        foreach ($headings as $index => $heading) {
            $key = preg_replace('/[^a-z]/', '', mb_strtolower($heading));
            $field = self::HEADINGS[$key] ?? null;
            if ($field !== null && ! isset($columns[$field])) {
                $columns[$field] = $index;
            }
        }

        $missing = array_diff_key(['name' => 'Name', 'email' => 'Email'], $columns);
        if ($missing !== []) {
            throw new RuntimeException('The first row must have the headings Name and Email (missing: '
                . implode(', ', $missing) . '). Download the template to see the layout.');
        }

        return $columns;
    }

    /**
     * @return array<int, list<string>> row number => cells, empty rows left out
     */
    private function csvRows(string $path): array
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('The file could not be read.');
        }
        // Excel's "CSV UTF-8" starts with a byte order mark; older Excel saves Windows-1252.
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        // Excel uses ; where the decimal separator is a comma.
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $rows = [];
        $number = 0;
        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $number++;
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);
            if (implode('', $cells) !== '') {
                $rows[$number] = $cells;
            }
        }
        fclose($handle);

        return $rows;
    }
}
