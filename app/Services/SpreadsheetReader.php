<?php

namespace App\Services;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class SpreadsheetReader
{
    public function rows(string $path, string $extension): array
    {
        return array_values($this->numberedRows($path, $extension));
    }

    public function numberedRows(string $path, string $extension): array
    {
        return strtolower($extension) === 'csv' ? $this->csv($path) : $this->xlsx($path);
    }

    private function csv(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw new RuntimeException('تعذر قراءة الملف.');
        }
        $first = fgets($handle);
        rewind($handle);
        $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
        $rows = [];
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[count($rows) + 1] = array_map(fn ($value) => trim((string) $value), $row);
        }
        fclose($handle);

        return $rows;
    }

    private function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('ملف Excel غير صالح.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $strings = new SimpleXMLElement($xml);
            foreach ($strings->si as $item) {
                $parts = [];
                foreach ($item->xpath('.//*[local-name()="t"]') ?: [] as $text) {
                    $parts[] = (string) $text;
                }
                $shared[] = implode('', $parts);
            }
        }
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $workbookRelations = $zip->getFromName('xl/_rels/workbook.xml.rels');
        $zip->close();
        if ($workbookXml !== false && $workbookRelations !== false) {
            $workbook = new SimpleXMLElement($workbookXml);
            $relations = new SimpleXMLElement($workbookRelations);
            $firstSheet = $workbook->xpath('//*[local-name()="sheets"]/*[local-name()="sheet"][1]')[0] ?? null;
            $relationId = $firstSheet ? (string) $firstSheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : '';
            foreach ($relations->Relationship as $relation) {
                if ((string) $relation['Id'] === $relationId) {
                    $target = ltrim((string) $relation['Target'], '/');
                    $sheetPath = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                    $sheetArchive = new ZipArchive;
                    $resolvedSheet = $sheetArchive->open($path) === true ? $sheetArchive->getFromName($sheetPath) : false;
                    $sheetArchive->close();
                    if ($resolvedSheet !== false) $sheetXml = $resolvedSheet;
                    break;
                }
            }
        }
        if ($sheetXml === false) {
            throw new RuntimeException('لم يتم العثور على ورقة البيانات الأولى.');
        }
        $sheet = new SimpleXMLElement($sheetXml);
        $rows = [];
        $seenVehicleHeader = false;
        $line = 0;
        foreach ($sheet->sheetData->row as $row) {
            $line = (int) $row['r'] ?: $line + 1;
            $values = [];
            foreach ($row->c as $cell) {
                $reference = (string) $cell['r'];
                preg_match('/^[A-Z]+/', $reference, $match);
                $column = $this->columnIndex($match[0] ?? 'A');
                $type = (string) $cell['t'];
                $inlineParts = [];
                foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $text) $inlineParts[] = (string) $text;
                $value = $type === 'inlineStr' ? implode('', $inlineParts) : (string) $cell->v;
                if ($type === 's') {
                    $value = $shared[(int) $value] ?? '';
                }
                $values[$column] = trim($value);
            }
            if ($values) {
                $max = max(array_keys($values));
                $rowValues = array_map(fn ($index) => $values[$index] ?? '', range(0, $max));
                if (collect($rowValues)->every(fn ($value) => trim((string) $value) === '')) continue;
                if (count($rowValues) > 2 && strtoupper(trim((string) ($rowValues[2] ?? ''))) === 'VEHICLS') {
                    if ($seenVehicleHeader) continue;
                    $seenVehicleHeader = true;
                }
                $rows[$line] = $rowValues;
            }
        }

        return $rows;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + ord($letter) - 64;
        }

        return $index - 1;
    }
}
