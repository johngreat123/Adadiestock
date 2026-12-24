<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Services\ProductImportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProductImportController extends Controller
{
    public function __construct(private readonly ProductImportService $import) {}

    /** Downloadable CSV template (not wrapped in the JSON envelope). */
    public function template(Request $request): Response
    {
        abort_unless($request->user()->can(Permission::ProductsManage->value), 403);

        return response($this->import->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="shopstock-products-template.csv"',
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::ProductsManage->value), 403);
        $request->validate(['file' => ['required', 'file', 'max:2048', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel']]);

        return ApiResponse::ok($this->import->preview($request->user(), $request->file('file')->getRealPath()));
    }

    public function confirm(Request $request): JsonResponse
    {
        abort_unless($request->user()->can(Permission::ProductsManage->value), 403);
        $token = $request->validate(['token' => ['required', 'uuid']])['token'];

        return ApiResponse::ok($this->import->confirm($request->user(), $token));
    }
}
