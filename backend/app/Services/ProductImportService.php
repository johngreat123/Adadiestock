<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Bulk product import from CSV: preview with row-level errors, then confirm.
 * The parsed rows wait in the cache for 30 minutes under a token tied to the
 * user who uploaded them. Only valid rows are imported; stock is never set
 * by import (it still comes in through Receive goods).
 */
class ProductImportService
{
    public const COLUMNS = ['name', 'brand', 'category', 'size', 'unit', 'barcode', 'pieces_per_box', 'selling_price', 'box_price', 'cost_price', 'reorder_level'];

    private const MAX_ROWS = 1000;

    public function __construct(private readonly ProductService $products, private readonly ActivityLogger $logger) {}

    public function template(): string
    {
        $lines = [
            implode(',', self::COLUMNS),
            'Moisturising Lotion,CeraVe,Cosmetics & Skincare,473 ml,bottle,3337875597180,1,180.00,,120.00,6',
            'Roll-on Deodorant,Nivea,Toiletries,50 ml,piece,,10,5.00,45.00,3.50,10',
        ];

        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * @return array{token: string, rows: list<array<string, mixed>>, valid: int, invalid: int}
     */
    public function preview(User $actor, string $path): array
    {
        $handle = fopen($path, 'rb');
        $header = $handle ? fgetcsv($handle, escape: '') : false;
        if ($header === false || $header === null) {
            throw new \App\Exceptions\BusinessRuleException('The file is empty.', 'IMPORT_INVALID', 422, ['file' => ['The file is empty.']]);
        }
        $header = array_map(fn ($h) => Str::snake(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);
        $missing = array_diff(['name', 'category', 'selling_price'], $header);
        if ($missing !== []) {
            throw new \App\Exceptions\BusinessRuleException(
                'Missing columns: '.implode(', ', $missing).'. Download the template to see the expected columns.',
                'IMPORT_INVALID', 422, ['file' => ['Missing columns: '.implode(', ', $missing)]],
            );
        }

        $categories = Category::query()->get(['id', 'name'])->mapWithKeys(fn ($c) => [mb_strtolower($c->name) => $c->id]);
        $existingBarcodes = Product::query()->whereNotNull('barcode')->pluck('barcode')->flip();
        $existingKeys = Product::query()->get(['name', 'brand', 'size'])
            ->mapWithKeys(fn ($p) => [mb_strtolower("{$p->name}|{$p->brand}|{$p->size}") => true]);

        $rows = [];
        $seenBarcodes = [];
        $line = 1;
        while (($cells = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            if ($cells === [null] || implode('', array_map('trim', $cells)) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                break;
            }
            $raw = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
            $v = fn (string $k) => isset($raw[$k]) && trim((string) $raw[$k]) !== '' ? trim((string) $raw[$k]) : null;

            $data = [
                'name' => $v('name'),
                'brand' => $v('brand'),
                'category_id' => $categories[mb_strtolower((string) $v('category'))] ?? null,
                'size' => $v('size'),
                'unit' => mb_strtolower($v('unit') ?? 'piece'),
                'barcode' => $v('barcode'),
                'units_per_box' => $v('pieces_per_box') ?? $v('units_per_box') ?? '1',
                'selling_price' => $v('selling_price'),
                'box_price' => $v('box_price'),
                'cost_price' => $v('cost_price'),
                'reorder_level' => $v('reorder_level') ?? '5',
            ];

            $validator = Validator::make($data, [
                'name' => ['required', 'string', 'min:2', 'max:150'],
                'brand' => ['nullable', 'string', 'max:100'],
                'size' => ['nullable', 'string', 'max:50'],
                'unit' => ['in:piece,pack,bottle,carton'],
                'barcode' => ['nullable', 'regex:/^[A-Za-z0-9]+$/', 'max:64'],
                'units_per_box' => ['integer', 'min:1', 'max:10000'],
                'selling_price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
                'box_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
                'cost_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
                'reorder_level' => ['integer', 'min:0', 'max:100000'],
            ]);
            $errors = $validator->errors()->all();
            if ($data['category_id'] === null) {
                $errors[] = $v('category') ? "Unknown category \"{$v('category')}\"." : 'Category is required.';
            }
            if ($data['box_price'] !== null && (int) $data['units_per_box'] <= 1) {
                $errors[] = 'A box price needs pieces_per_box of 2 or more.';
            }
            if ($data['barcode'] !== null) {
                if (isset($existingBarcodes[$data['barcode']])) {
                    $errors[] = 'Another product already uses this barcode.';
                } elseif (isset($seenBarcodes[$data['barcode']])) {
                    $errors[] = "Same barcode as row {$seenBarcodes[$data['barcode']]}.";
                }
                $seenBarcodes[$data['barcode']] ??= $line;
            }
            $warnings = isset($existingKeys[mb_strtolower("{$data['name']}|{$data['brand']}|{$data['size']}")])
                ? ['A product with the same name, brand and size already exists.'] : [];

            $rows[] = [
                'line' => $line,
                'name' => $data['name'],
                'brand' => $data['brand'],
                'category' => $v('category'),
                'size' => $data['size'],
                'units_per_box' => (int) $data['units_per_box'],
                'selling_price' => $data['selling_price'],
                'box_price' => $data['box_price'],
                'errors' => $errors,
                'warnings' => $warnings,
                'data' => $data,
            ];
        }
        fclose($handle);

        $token = (string) Str::uuid();
        Cache::put("product-import:{$actor->id}:{$token}", $rows, now()->addMinutes(30));
        $valid = count(array_filter($rows, fn ($r) => $r['errors'] === []));

        return [
            'token' => $token,
            'rows' => array_map(fn ($r) => array_diff_key($r, ['data' => true]), $rows),
            'valid' => $valid,
            'invalid' => count($rows) - $valid,
        ];
    }

    /**
     * @return array{imported: int, skipped: int}
     */
    public function confirm(User $actor, string $token): array
    {
        $key = "product-import:{$actor->id}:{$token}";
        $rows = Cache::pull($key);
        if (! is_array($rows)) {
            throw new \App\Exceptions\BusinessRuleException('This preview has expired. Upload the file again.', 'IMPORT_EXPIRED', 410);
        }

        $imported = DB::transaction(function () use ($actor, $rows) {
            $count = 0;
            foreach ($rows as $row) {
                if ($row['errors'] !== []) {
                    continue;
                }
                $this->products->create($actor, array_filter($row['data'], fn ($v) => $v !== null), confirmDuplicate: true);
                $count++;
            }

            return $count;
        });

        $this->logger->log('product.imported', new: ['imported' => $imported, 'skipped' => count($rows) - $imported], actor: $actor);

        return ['imported' => $imported, 'skipped' => count($rows) - $imported];
    }
}
