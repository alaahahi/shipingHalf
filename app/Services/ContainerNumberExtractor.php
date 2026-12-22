<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/** Finds ISO 6346 container numbers (4 letters + 7 digits) in pasted text, spreadsheets and PDFs. */
class ContainerNumberExtractor
{
    public function __construct(private DocumentTextReader $documents) {}

    /** @return list<string> unique, upper-case, in order of appearance */
    public function fromText(string $text): array
    {
        // "TRKU 4460703", "trku-4460703" and "TCNU777821-0" all name one container.
        preg_match_all('/(?<![A-Za-z0-9])([A-Za-z]{4})[\s-]?(\d{6})[\s-]?(\d)(?![A-Za-z0-9])/', $text, $matches, PREG_SET_ORDER);
        $numbers = [];
        foreach ($matches as $match) $numbers[strtoupper($match[1]).$match[2].$match[3]] = true;

        return array_keys($numbers);
    }

    /** @return list<string> */
    public function fromFile(UploadedFile $file): array
    {
        return $this->fromText($this->documents->text($file));
    }
}
