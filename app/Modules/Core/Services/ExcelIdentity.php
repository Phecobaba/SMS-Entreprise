<?php

namespace App\Modules\Core\Services;

use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ExcelIdentity
{
    public const SHEET = '_oakfield_identity';

    public function add(Spreadsheet $book, array $metadata, array $rows = []): void
    {
        $sheet = new Worksheet($book, self::SHEET);
        $book->addSheet($sheet);
        $line = 1;
        foreach ($metadata as $key => $value) {
            $sheet->setCellValue('A'.$line, (string) $key);
            $sheet->setCellValueExplicit('B'.$line, is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value, DataType::TYPE_STRING);
            $line++;
        }
        $line++;
        $sheet->setCellValue('A'.$line, 'records');
        $line++;
        foreach ($rows as $row) {
            $sheet->fromArray(array_values($row), null, 'A'.$line);
            $line++;
        }
        $sheet->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
    }

    public function read(Spreadsheet $book): array
    {
        $sheet = $book->getSheetByName(self::SHEET);
        if (! $sheet || $sheet->getSheetState() === Worksheet::SHEETSTATE_VISIBLE) {
            throw ValidationException::withMessages(['file' => 'The hidden workbook identity is missing or changed. Download a fresh template.']);
        }
        $metadata = [];
        $rows = [];
        $readingRows = false;
        for ($line = 1; $line <= $sheet->getHighestDataRow(); $line++) {
            $key = trim((string) $sheet->getCell('A'.$line)->getValue());
            if ($key === 'records') {
                $readingRows = true;

                continue;
            }
            if ($readingRows) {
                $row = [];
                foreach (range('A', 'G') as $column) {
                    $row[] = $sheet->getCell($column.$line)->getValue();
                }
                if (collect($row)->filter(fn ($value) => $value !== null && $value !== '')->isNotEmpty()) {
                    $rows[] = $row;
                }
            } elseif ($key !== '') {
                $metadata[$key] = $sheet->getCell('B'.$line)->getValue();
            }
        }

        return compact('metadata', 'rows');
    }
}
