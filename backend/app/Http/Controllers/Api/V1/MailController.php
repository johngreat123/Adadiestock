<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\MailCenter;
use App\Services\ReportFiles;
use App\Services\ReportService;
use App\Support\ApiResponse;
use App\Support\CurrentShop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Email for everyone signed in: personal email choices, and sending reports
 * (PDF with chart, CSV for Excel) to any email address from inside the app.
 */
class MailController extends Controller
{
    public const FILES = ['sales_pdf', 'sales_csv', 'stock_pdf', 'stock_csv'];

    public function prefs(Request $request): JsonResponse
    {
        return ApiResponse::ok(['email' => $request->user()->email, 'prefs' => $request->user()->emailPrefs()]);
    }

    public function updatePrefs(Request $request): JsonResponse
    {
        $data = $request->validate(array_fill_keys(array_map(fn ($k) => "prefs.$k", array_keys(User::EMAIL_PREFS)), ['sometimes', 'boolean']));
        /** @var User $user */
        $user = $request->user();
        $user->forceFill(['email_prefs' => array_merge($user->emailPrefs(), array_map('boolval', (array) ($data['prefs'] ?? [])))])->save();

        return ApiResponse::ok(['email' => $user->email, 'prefs' => $user->emailPrefs()]);
    }

    public function export(Request $request, ReportService $reports, ReportFiles $files, MailCenter $mail, ActivityLogger $logger): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'array', 'min:1', 'max:5'],
            'to.*' => ['required', 'email:filter', 'max:255', 'distinct'],
            'subject' => ['nullable', 'string', 'max:150'],
            'message' => ['nullable', 'string', 'max:2000'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['in:'.implode(',', self::FILES), 'distinct'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'share' => ['sometimes', 'boolean'],
        ]);
        /** @var User $user */
        $user = $request->user();
        // Data leaves the app by email only from a confirmed address.
        if ($user->role !== Role::Developer && ! $user->hasVerifiedEmail()) {
            throw new BusinessRuleException('Confirm your email first (Settings → Email): a 6-digit code is sent to it.', 'EMAIL_UNVERIFIED', 403);
        }
        $wantsSales = (bool) array_intersect($data['files'], ['sales_pdf', 'sales_csv']);
        $wantsStock = (bool) array_intersect($data['files'], ['stock_pdf', 'stock_csv']);
        abort_if($wantsSales && ! $user->can(Permission::ReportsView->value), 403);
        abort_if($wantsStock && ! $user->can(Permission::ProductsView->value), 403);
        // Buying prices only to yourself, never when sending to others.
        $onlyMe = collect($data['to'])->every(fn ($a) => mb_strtolower($a) === mb_strtolower((string) $user->email));
        $withCost = $onlyMe && ! ($data['share'] ?? false) && $user->can(Permission::CostView->value);

        $until = isset($data['until']) ? Carbon::parse($data['until']) : Carbon::today();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $until->copy()->subDays(29);
        abort_if($from->diffInDays($until) > 366, 422, 'Choose a range of at most one year.');

        $rows = [];
        $email = $mail->mail(
            ($data['subject'] ?? null) ?: 'Report from '.CurrentShop::name(),
            ($data['subject'] ?? null) ?: 'Your ShopStock report',
            array_values(array_filter([trim((string) ($data['message'] ?? '')) ?: null, "{$user->name} sent you these files from ShopStock."])),
        );
        if ($wantsSales) {
            $sales = $reports->sales($from, $until, $withCost);
            $rows[] = ['Sales', 'GHS '.number_format((float) $sales['totals']['net_sales'], 2).' · '.$sales['totals']['sales_count'].' sales'];
            $rows[] = ['Period', $from->format('j M Y').' – '.$until->format('j M Y')];
            $name = "sales-{$from->toDateString()}-to-{$until->toDateString()}";
            if (in_array('sales_pdf', $data['files'], true)) {
                $email->addFile($files->salesPdf($sales), "$name.pdf", 'application/pdf');
            }
            if (in_array('sales_csv', $data['files'], true)) {
                $email->addFile($files->salesCsv($sales), "$name.csv", 'text/csv');
            }
        }
        if ($wantsStock) {
            $stock = $reports->stock($withCost);
            $rows[] = ['Stock', number_format($stock['totals']['units']).' pieces · GHS '.number_format((float) $stock['totals']['retail_value'], 2)];
            $name = 'stock-'.now()->toDateString();
            if (in_array('stock_pdf', $data['files'], true)) {
                $email->addFile($files->stockPdf($stock), "$name.pdf", 'application/pdf');
            }
            if (in_array('stock_csv', $data['files'], true)) {
                $email->addFile($files->stockCsv($stock), "$name.csv", 'text/csv');
            }
        }
        $email->rows = $rows;
        if ($user->email) {
            $email->replyTo($user->email, $user->name);
        }

        $error = $mail->send('info', $data['to'], $email);
        $logger->log('mail.export', $user, new: ['to' => $data['to'], 'files' => $data['files'], 'sent' => $error === null], actor: $user);

        return $error === null
            ? ApiResponse::ok(['sent' => true, 'to' => $data['to']])
            : ApiResponse::error($error, 'MAIL_FAILED', 502);
    }
}
