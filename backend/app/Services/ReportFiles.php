<?php

namespace App\Services;

use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Report files to attach to emails: the same PDFs the app shows, and CSV
 * files that open in Excel (with a total row, like the in-app export).
 */
class ReportFiles
{
    /** @param array<string, mixed> $report */
    public function salesPdf(array $report): string
    {
        return $this->pdf('reports.sales', $report, false);
    }

    /** @param array<string, mixed> $report */
    public function stockPdf(array $report): string
    {
        return $this->pdf('reports.stock', $report, true);
    }

    /** @param array<string, mixed> $report */
    public function salesCsv(array $report): string
    {
        $withProfit = isset($report['totals']['profit']);
        $rows = [array_merge(['Day', 'Sales', 'Pieces'], $withProfit ? ['Profit (GHS)'] : [], ['Total (GHS)'])];
        foreach ($report['daily'] as $d) {
            $rows[] = array_merge([$d['date'], $d['count'], $d['units']], $withProfit ? [$d['profit'] ?? '0.00'] : [], [$d['total']]);
        }
        $t = $report['totals'];
        $rows[] = array_merge(['TOTAL', $t['sales_count'], $t['units']], $withProfit ? [$t['profit']] : [], [$t['net_sales']]);

        return $this->csv($rows);
    }

    /** @param array<string, mixed> $report */
    public function stockCsv(array $report): string
    {
        $rows = [['Product', 'Size', 'Category', 'Pieces per box', 'Piece price (GHS)', 'Box price (GHS)', 'Received (pcs)', 'Sold (pcs)', 'Sold value (GHS)', 'On lease (pcs)', 'Damaged/counted (pcs)', 'Remaining (pcs)', 'Stock value (GHS)', 'Status']];
        foreach ($report['products'] as $p) {
            $rows[] = [
                $p['name'], $p['size'] ?? '', $p['category'] ?? '', $p['units_per_box'], $p['selling_price'], $p['box_price'] ?? '',
                $p['received_qty'] ?? 0, $p['sold_qty'], $p['sold_value'], $p['leased_qty'] ?? 0, $p['other_qty'] ?? 0, $p['stock_on_hand'], $p['retail_value'],
                str_replace('_', ' ', (string) $p['stock_status']),
            ];
        }
        $t = $report['totals'];
        $rows[] = ['TOTAL', '', '', '', '', '', $t['received_units'] ?? 0, $t['sold_units'], $t['sold_value'], $t['leased_units'] ?? 0, $t['other_units'] ?? 0, $t['units'], $t['retail_value'], ''];

        return $this->csv($rows);
    }

    /** @param list<list<scalar|null>> $rows */
    private function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads accents and the cedi sign
        foreach ($rows as $row) {
            // Cells starting with = + - @ would run as formulas in Excel.
            fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) && ! is_numeric($v) ? "'".$v : $v, $row), ',', '"', '\\');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /** @param array<string, mixed> $report */
    private function pdf(string $view, array $report, bool $landscape): string
    {
        return Pdf::loadView($view, [
            'report' => $report,
            'shop' => (string) Setting::get('business_name'),
            'printed' => now()->format('j M Y, H:i'),
        ])->setPaper('a4', $landscape ? 'landscape' : 'portrait')->output();
    }
}
