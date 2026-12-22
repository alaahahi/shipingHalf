<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/** Finds 17-character VINs (no I, O or Q) in pasted text, spreadsheets and PDFs. */
class VinExtractor
{
    public function __construct(private DocumentTextReader $documents) {}

    /** @return list<string> unique, upper-case, in order of appearance */
    public function fromText(string $text): array
    {
        preg_match_all('/(?<![A-Za-z0-9])[A-HJ-NPR-Za-hj-npr-z0-9]{17}(?![A-Za-z0-9])/', $text, $matches);

        return array_values(array_unique(array_map('strtoupper', $matches[0])));
    }

    /** @return list<string> */
    public function fromFile(UploadedFile $file): array
    {
        return $this->fromText($this->documents->text($file));
    }
}
