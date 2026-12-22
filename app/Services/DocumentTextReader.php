<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;
use Smalot\PdfParser\Parser;

/** Turns an uploaded PDF, Excel, CSV or text file into plain text so identifiers can be picked out of it. */
class DocumentTextReader
{
    public function __construct(private SpreadsheetReader $sheets) {}

    public function text(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();

        return match ($extension) {
            'pdf' => (new Parser)->parseFile($path)->getText(),
            'csv', 'xlsx' => collect($this->sheets->rows($path, $extension))->map(fn ($row) => implode(' ', array_map('strval', $row)))->implode("\n"),
            'txt' => (string) file_get_contents($path),
            default => throw new RuntimeException('نوع الملف غير مدعوم. استخدم PDF أو Excel أو CSV أو نص.'),
        };
    }
}
