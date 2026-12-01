<?php

namespace App\Modules\Core\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SchoolExcel
{
    public const MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public const MAX_BYTES = 5 * 1024 * 1024;

    public const MAX_SHEETS = 60;

    public const MAX_ROWS = 5000;

    public function workbook(): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator('Oakfield School Management System');

        return $book;
    }

    public function styleTable(Worksheet $sheet, string $range, int $headerRow = 1): void
    {
        [$firstCell, $lastCell] = array_pad(explode(':', $range, 2), 2, $range);
        [$firstColumn] = Coordinate::coordinateFromString($firstCell);
        [$lastColumn] = Coordinate::coordinateFromString($lastCell);
        $headerRange = $firstColumn.$headerRow.':'.$lastColumn.$headerRow;
        $sheet->getStyle($range)->getFont()->setName('Bahnschrift Condensed')->setSize(9);
        $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB('FF000000');
        $sheet->getStyle($headerRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFA5A5A5');
        $sheet->getStyle($headerRange)->getFont()->setBold(true);
        $sheet->getStyle($headerRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $sheet->freezePane('A'.($headerRow + 1));
        $sheet->getPageSetup()->setPaperSize('9')->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageSetup()->setFitToPage(true);
        $sheet->getPageMargins()->setTop(0.25)->setBottom(0.25)->setLeft(0.25)->setRight(0.25);
    }

    public function styleGroupRow(Worksheet $sheet, int $row, int $lastColumn): void
    {
        $range = 'A'.$row.':'.$this->column($lastColumn).$row;
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF92D050');
        $sheet->getStyle($range)->getFont()->setBold(true)->setName('Bahnschrift Condensed')->setSize(9);
    }

    public function addInstructions(Spreadsheet $book, array $lines): Worksheet
    {
        $sheet = new Worksheet($book, 'Instructions');
        $book->addSheet($sheet);
        $sheet->setCellValue('A1', 'Instructions');
        $sheet->getStyle('A1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFA5A5A5');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setName('Bahnschrift Condensed')->setSize(12);
        foreach (array_values($lines) as $index => $line) {
            $sheet->setCellValue('A'.($index + 3), ($index + 1).'. '.$this->safeText((string) $line));
        }
        $sheet->getColumnDimension('A')->setWidth(100);
        $sheet->getStyle('A1:A'.(count($lines) + 2))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

        return $sheet;
    }

    public function decimalValidation(Worksheet $sheet, string $range, float $maximum): void
    {
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_DECIMAL)
            ->setOperator(DataValidation::OPERATOR_BETWEEN)
            ->setAllowBlank(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('Invalid score')
            ->setError('Enter a whole or half mark from 0 to '.$this->number($maximum).'.')
            ->setFormula1('0')->setFormula2($this->number($maximum));
        $sheet->setDataValidation($range, $validation);
    }

    public function listValidation(Worksheet $sheet, string $range, array $values): void
    {
        $values = collect($values)->map(fn ($value) => str_replace(',', ' ', (string) $value))->filter()->values();
        if ($values->isEmpty()) {
            return;
        }
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(false)
            ->setFormula1('"'.$values->implode(',').'"');
        $sheet->setDataValidation($range, $validation);
    }

    public function download(Spreadsheet $book, string $filename): array
    {
        $path = tempnam(sys_get_temp_dir(), 'oak-xlsx-');
        $writer = new Xlsx($book);
        $writer->setPreCalculateFormulas(false);
        $writer->save($path);
        $contents = file_get_contents($path);
        @unlink($path);
        $book->disconnectWorksheets();

        return ['contents' => $contents, 'filename' => str($filename)->replaceMatches('/[^A-Za-z0-9._-]+/', '-')->trim('-')->toString()];
    }

    public function load(UploadedFile|string $file): Spreadsheet
    {
        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $name = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($file);
        $size = is_file($path) ? filesize($path) : false;
        if (! str_ends_with(mb_strtolower($name), '.xlsx')) {
            throw ValidationException::withMessages(['file' => 'Choose an Excel file ending in .xlsx. Other file types are not accepted.']);
        }
        if ($size === false || $size <= 0) {
            throw ValidationException::withMessages(['file' => 'The Excel file could not be read. Please upload it again.']);
        }
        if ($size > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => 'The Excel file must be 5 MB or smaller.']);
        }
        $handle = fopen($path, 'rb');
        $magic = fread($handle, 4);
        fclose($handle);
        if (! str_starts_with((string) $magic, "PK\x03\x04")) {
            throw ValidationException::withMessages(['file' => 'This is not a valid .xlsx Excel file. Download a fresh template and try again.']);
        }
        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(false)->setReadEmptyCells(false);
            $book = $reader->load($path);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => 'The Excel file could not be opened. Download a fresh template and try again.']);
        }
        if ($book->getSheetCount() > self::MAX_SHEETS) {
            $book->disconnectWorksheets();
            throw ValidationException::withMessages(['file' => 'The Excel file has more than 60 sheets.']);
        }
        $rows = 0;
        foreach ($book->getWorksheetIterator() as $sheet) {
            $rows += $sheet->getHighestDataRow();
        }
        if ($rows > self::MAX_ROWS) {
            $book->disconnectWorksheets();
            throw ValidationException::withMessages(['file' => 'The Excel file has more than 5,000 rows.']);
        }

        return $book;
    }

    public function safeText(string $value): string
    {
        return preg_match('/^[=+\-@]/u', $value) ? "'".$value : $value;
    }

    public function isFormulaLike(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[=+\-@]/u', trim($value)) === 1;
    }

    public function number(mixed $value): string
    {
        $number = (float) $value;

        return fmod($number, 1.0) === 0.0 ? (string) (int) $number : rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    private function column(int $number): string
    {
        return Coordinate::stringFromColumnIndex($number);
    }
}
