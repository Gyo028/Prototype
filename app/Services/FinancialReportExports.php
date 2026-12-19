<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use DateTimeImmutable;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Builds the downloadable financial reports: a PDF from a template (dompdf) and an Excel
 * workbook (OpenSpout). Both take the figures from FinancialReports.
 *
 * OpenSpout 4 styles with setters and OpenSpout 5 with "with" methods; the style helper
 * below supports both, so the version Composer picks for the PHP version in use works.
 */
class FinancialReportExports
{
    private const GOLD = 'C9A013';

    private const PESO_FORMAT = '"₱"#,##0.00;-"₱"#,##0.00';

    private const DATE_FORMAT = 'mmm d, yyyy';

    /**
     * The PDF, as bytes.
     *
     * @param  array<string, mixed>  $report  what FinancialReportController::build() returns
     */
    public function pdf(array $report): string
    {
        $view = $report['type'] === FinancialReports::CASH_FLOW ? 'pdf.cash-flow' : 'pdf.cost-summary';
        $data = [
            'r' => $report,
            'business' => config('contract.business'),
            'logo' => $this->imageDataUri(config('contract.logo')),
        ];

        if (config('contract.fake_pdf')) {
            // Tests: render the template (so its errors still show) but skip dompdf, which is slow.
            $html = view($view, $data)->render();

            return "%PDF-1.4\n% test placeholder\n".'% '.md5($html)."\n%%EOF\n";
        }

        $pdf = Pdf::loadView($view, $data)->setPaper('a4', $report['type'] === FinancialReports::COST_SUMMARY ? 'landscape' : 'portrait');
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();

        // "Page 1 of 2" at the bottom right of every page.
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 100, $canvas->get_height() - 34, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0.42, 0.42, 0.42]);

        return (string) $dompdf->output();
    }

    /**
     * The Excel workbook, written to a temporary file whose path is returned.
     *
     * @param  array<string, mixed>  $report
     */
    public function xlsx(array $report): string
    {
        $base = (string) tempnam(sys_get_temp_dir(), 'report');
        @unlink($base);
        $path = $base.'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);

        $report['type'] === FinancialReports::CASH_FLOW
            ? $this->cashFlowSheets($writer, $report)
            : $this->costSummarySheets($writer, $report);

        $writer->close();

        return $path;
    }

    /** @param array<string, mixed> $r */
    private function cashFlowSheets(Writer $writer, array $r): void
    {
        $d = $r['data'];

        // Summary
        $this->sheet($writer, 'Summary', [42, 18], first: true);
        $this->titleRows($writer, $r, 'Cash Flow Statement');
        $writer->addRow($this->header(['Item', 'Amount']));
        $writer->addRow($this->row(['Cash in', null], bold: true));
        foreach ($d['inByBill'] as $line) {
            $writer->addRow($this->row(['    '.$line['label'], $line['amount']]));
        }
        $writer->addRow($this->row(['Total cash in', $d['cashIn']], bold: true));
        $writer->addRow($this->row(['Cash out', null], bold: true));
        foreach ($d['outByCategory'] as $line) {
            $writer->addRow($this->row(['    '.$line['label'], -$line['amount']]));
        }
        $writer->addRow($this->row(['Total cash out', -$d['cashOut']], bold: true));
        $writer->addRow($this->row(['Net cash flow', $d['net']], bold: true));

        // Cash in
        $this->sheet($writer, 'Cash in', [14, 16, 32, 18, 10, 18, 16]);
        $writer->addRow($this->header(['Date paid', 'Project code', 'Project', 'Bill', 'Method', 'Reference', 'Amount']));
        foreach ($d['cashInRows'] as $p) {
            $writer->addRow($this->row([$this->date($p['date']), $p['code'], $p['project'], $p['bill'], $p['method'], $p['reference'] ?? '', $p['amount']]));
        }
        $writer->addRow($this->row(['Total', '', '', '', '', '', $d['cashIn']], bold: true));

        // Cash out
        $this->sheet($writer, 'Cash out', [14, 16, 32, 40, 18, 18, 16]);
        $writer->addRow($this->header(['Date', 'Project code', 'Project', 'Description', 'Category', 'Encoded by', 'Amount']));
        foreach ($d['cashOutRows'] as $e) {
            $writer->addRow($this->row([$this->date($e['date']), $e['code'], $e['project'], $e['description'], $e['category'], $e['encodedBy'], $e['amount']]));
        }
        $writer->addRow($this->row(['Total', '', '', '', '', '', $d['cashOut']], bold: true));
    }

    /** @param array<string, mixed> $r */
    private function costSummarySheets(Writer $writer, array $r): void
    {
        $d = $r['data'];

        // Summary
        $this->sheet($writer, 'Summary', [32, 18, 10], first: true);
        $this->titleRows($writer, $r, 'Cost Summary');
        $writer->addRow($this->header(['Category', 'Amount', 'Share']));
        foreach ($d['categories'] as $c) {
            $writer->addRow($this->row([$c['label'], $c['amount'], ['percent' => $c['share'] / 100]]));
        }
        $writer->addRow($this->row(['Total cost', $d['total'], ['percent' => $d['total'] > 0 ? 1 : 0]], bold: true));

        // By project
        $labels = array_column($d['projects'][0]['categories'] ?? [], 'label');
        $this->sheet($writer, 'By project', [16, 32, 14, ...array_fill(0, count($labels), 16), 16]);
        $writer->addRow($this->header(['Project code', 'Project', 'Status', ...$labels, 'Total']));
        foreach ($d['projects'] as $p) {
            $writer->addRow($this->row([$p['code'], $p['title'], $p['status'], ...array_column($p['categories'], 'amount'), $p['total']]));
        }
        $totals = array_map(fn ($label) => collect($d['categories'])->firstWhere('label', $label)['amount'] ?? 0, $labels);
        $writer->addRow($this->row(['Total', '', '', ...$totals, $d['total']], bold: true));

        // Expenses
        $this->sheet($writer, 'Expenses', [14, 16, 32, 40, 18, 10, 18, 16]);
        $writer->addRow($this->header(['Date', 'Project code', 'Project', 'Description', 'Category', 'Receipt', 'Encoded by', 'Amount']));
        foreach ($d['projects'] as $p) {
            foreach ($p['expenses'] as $e) {
                $writer->addRow($this->row([$this->date($e['date']), $e['code'], $e['project'], $e['description'], $e['category'], $e['receipt'] ? 'Yes' : 'No', $e['encodedBy'], $e['amount']]));
            }
        }
        $writer->addRow($this->row(['Total', '', '', '', '', '', '', $d['total']], bold: true));
    }

    /** @param array<string, mixed> $r */
    private function titleRows(Writer $writer, array $r, string $title): void
    {
        $writer->addRow(new Row([Cell::fromValue("GR3AT A's · {$title}", $this->style(bold: true, size: 14))]));
        $writer->addRow(Row::fromValues(["{$r['period']['label']} ({$r['period']['dates']}) · {$r['projectLabel']}"]));
        $writer->addRow(new Row([Cell::fromValue("Generated {$r['generatedAt']} by {$r['generatedBy']}", $this->style(color: '777777'))]));
        $writer->addRow(Row::fromValues(['']));
    }

    /** Starts a sheet (the first one already exists) and sets its name and column widths. */
    private function sheet(Writer $writer, string $name, array $widths, bool $first = false): void
    {
        $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name);

        if (method_exists($sheet, 'setColumnWidth')) {
            foreach ($widths as $i => $width) {
                $sheet->setColumnWidth($width, $i + 1);
            }
        }
    }

    /** @param list<string> $labels */
    private function header(array $labels): Row
    {
        $style = $this->style(bold: true, color: 'FFFFFF', background: self::GOLD);

        return new Row(array_map(fn ($label) => Cell::fromValue($label, $style), $labels));
    }

    /**
     * A data row: numbers get the peso format, dates the date format, and a share given as
     * ['percent' => 0.41] the percent format.
     *
     * @param  list<mixed>  $values
     */
    private function row(array $values, bool $bold = false): Row
    {
        $cells = [];
        foreach ($values as $value) {
            $format = match (true) {
                is_array($value) => '0.0%',
                $value instanceof DateTimeImmutable => self::DATE_FORMAT,
                is_int($value) || is_float($value) => self::PESO_FORMAT,
                default => null,
            };
            $value = is_array($value) ? (float) $value['percent'] : ($value ?? '');
            $cells[] = Cell::fromValue($value, $this->style(bold: $bold, format: $format));
        }

        return new Row($cells);
    }

    private function date(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date);
    }

    /** A cell style, built the way the installed OpenSpout version expects. */
    private function style(bool $bold = false, ?string $color = null, ?string $background = null, ?string $format = null, ?int $size = null): Style
    {
        $style = new Style;
        $immutable = method_exists($style, 'withFontBold');

        $apply = function (string $setter, string $with, ...$args) use (&$style, $immutable) {
            $style = $immutable ? $style->{$with}(...$args) : $style->{$setter}(...$args);
        };

        if ($bold) {
            $apply('setFontBold', 'withFontBold');
        }
        if ($color !== null) {
            $apply('setFontColor', 'withFontColor', $color);
        }
        if ($background !== null) {
            $apply('setBackgroundColor', 'withBackgroundColor', $background);
        }
        if ($format !== null) {
            $apply('setFormat', 'withFormat', $format);
        }
        if ($size !== null) {
            $apply('setFontSize', 'withFontSize', $size);
        }

        return $style;
    }

    private function imageDataUri(?string $file): ?string
    {
        if (! $file || ! is_file($file)) {
            return null;
        }

        $mime = match (strtolower(pathinfo($file, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            default => 'image/jpeg',
        };

        return "data:{$mime};base64,".base64_encode((string) file_get_contents($file));
    }
}
