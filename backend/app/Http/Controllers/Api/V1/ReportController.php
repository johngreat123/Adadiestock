<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Http\Controllers\Controller;
use App\Services\ReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Owner reports. Profit and cost value are included only for cost.view.
 */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function sales(Request $request): JsonResponse
    {
        return ApiResponse::ok($this->salesData($request));
    }

    /** The same sales report as a printable PDF. */
    public function salesPdf(Request $request): Response
    {
        $report = $this->salesData($request);

        return $this->pdf('reports.sales', $report, "sales-{$report['from']}-to-{$report['to']}.pdf");
    }

    /**
     * The full stock list (qty × selling price = subtotal, grand total).
     * Buying-price value needs the cost.view permission.
     */
    public function stock(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::ProductsView->value), 403);

        return ApiResponse::ok($this->reports->stock($request->user()->can(Permission::CostView->value)));
    }

    /** The stock list as a printable PDF (A4 landscape). */
    public function stockPdf(Request $request): Response
    {
        abort_unless($request->user()->can(Permission::ProductsView->value), 403);
        // ?share=1: a copy to send to the supplier, without buying prices.
        $report = $this->reports->stock(! $request->boolean('share') && $request->user()->can(Permission::CostView->value));

        return $this->pdf('reports.stock', $report, 'stock-'.now()->toDateString().'.pdf', landscape: true);
    }

    /**
     * @return array<string, mixed>
     */
    private function salesData(Request $request): array
    {
        abort_unless($request->user()->can(Permission::ReportsView->value), 403);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : Carbon::today();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->subDays(29);
        abort_if($from->diffInDays($to) > 366, 422, 'Choose a range of at most one year.');

        return $this->reports->sales($from, $to, ! $request->boolean('share') && $request->user()->can(Permission::CostView->value));
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function pdf(string $view, array $report, string $filename, bool $landscape = false): Response
    {
        return Pdf::loadView($view, [
            'report' => $report,
            'shop' => (string) Setting::get('business_name'),
            'printed' => now()->format('j M Y, H:i'),
        ])->setPaper('a4', $landscape ? 'landscape' : 'portrait')->download($filename);
    }
}
