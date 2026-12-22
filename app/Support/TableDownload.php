<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Scarica una tabella (prima riga = intestazioni) in Excel o in CSV per Excel in italiano. */
class TableDownload
{
    public static function response(array $rows, string $name, string $format)
    {
        return $format === 'csv' ? self::csv($rows, $name.'.csv') : self::xlsx($rows, $name.'.xlsx');
    }

    private static function xlsx(array $rows, string $name)
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        foreach ($rows as $y => $row) {
            foreach (array_values($row) as $x => $value) {
                $cell = $sheet->getCell([$x + 1, $y + 1]);
                // I testi restano testi: un nome che inizia con "=" non deve diventare una formula.
                is_int($value) || is_float($value) ? $cell->setValue($value) : $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);
                if (is_float($value)) {
                    $cell->getStyle()->getNumberFormat()->setFormatCode('#,##0.00');
                }
            }
        }
        $last = $sheet->getHighestColumn();
        $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        for ($i = 1, $n = count($rows[0]); $i <= $n; $i++) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $name,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function csv(array $rows, string $name)
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_float($v) ? number_format($v, 2, ',', '')
                    : (is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v), $row), ';', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
