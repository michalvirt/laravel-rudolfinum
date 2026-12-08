<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exports the plan calendar of a month as an XLSX file (one row per event).
 */
class PlanCalendarXlsxExporter
{
    public function __construct(private readonly PlanCalendarExportTable $table) {}

    /**
     * Download the plan calendar of a month as `plan-calendar-YYYY-MM.xlsx`.
     *
     * @param  string|null  $requestedMonth  a month formatted as Y-m, the current month when empty
     * @param  bool  $revealStaff  whether to list the operators and engineers of a month whose staff is not shown
     */
    public function download(?string $requestedMonth, bool $revealStaff = false): StreamedResponse
    {
        $table = $this->table->month($requestedMonth, $revealStaff);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($table['month']);

        foreach ($table['headings'] as $index => $heading) {
            $sheet->setCellValue([$index + 1, 1], $heading);
        }

        foreach ($table['rows'] as $rowIndex => $row) {
            $line = $rowIndex + 2;

            $sheet->setCellValue([1, $line], Date::PHPToExcel($row['date']));
            $sheet->setCellValue([2, $line], $row['category']);
            $sheet->setCellValue([3, $line], $row['event']);
            $sheet->setCellValue([4, $line], $row['objects']);
            $sheet->setCellValue([5, $line], $row['operators']);
            $sheet->setCellValue([6, $line], $row['technics']);
        }

        $lastLine = max(count($table['rows']) + 1, 1);
        $lastColumn = Coordinate::stringFromColumnIndex(count($table['headings']));

        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}{$lastLine}")->getAlignment()
            ->setVertical(Alignment::VERTICAL_TOP)
            ->setWrapText(true);
        $sheet->getStyle("A2:A{$lastLine}")->getNumberFormat()->setFormatCode('dd.mm.yyyy');
        $sheet->freezePane('A2');

        foreach (['A' => 12, 'B' => 24, 'C' => 48, 'D' => 48, 'E' => 28, 'F' => 28] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        return response()->streamDownload(
            function () use ($spreadsheet): void {
                (new Xlsx($spreadsheet))->save('php://output');
            },
            $this->table->fileName($table['month']).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
