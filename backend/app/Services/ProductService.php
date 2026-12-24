<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Product rules (docs/phase1-design.md §3). Stock is never set here: it
 * changes only through StockLedger.
 */
class ProductService
{
    private const AUDITED = ['category_id', 'name', 'brand', 'description', 'size', 'unit',
        'sku', 'barcode', 'selling_price', 'box_price', 'cost_price', 'reorder_level', 'is_active', 'units_per_box'];

    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly DocumentNumber $numbers,
        private readonly GoodsReceiptService $receipts,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data, bool $confirmDuplicate = false, int $openingStock = 0): Product
    {
        if (! $confirmDuplicate) {
            $this->guardDuplicate($data['name'], $data['brand'] ?? null, $data['size'] ?? null);
        }

        return DB::transaction(function () use ($actor, $data, $openingStock) {
            $product = new Product($data);
            $product->created_by = $actor->id;
            $product->sku = ($data['sku'] ?? null) ?: $this->generateSku($data);
            $product->save();
            $product->refresh(); // pick up database defaults (stock_on_hand = 0 …)

            $this->logger->log('product.created', $product, new: $product->only(self::AUDITED), actor: $actor);

            // Stock already in hand enters through a goods receipt, never by
            // writing stock_on_hand directly, so the ledger stays complete.
            if ($openingStock > 0) {
                $this->receipts->receive($actor, [
                    'received_on' => now()->toDateString(),
                    'notes' => 'Opening stock (added with the product)',
                    'items' => [['product_id' => $product->id, 'quantity' => $openingStock, 'damaged' => 0]],
                ]);
                $product->refresh();
            }

            return $product;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Product $product, array $data, bool $confirmDuplicate = false): Product
    {
        return DB::transaction(function () use ($actor, $product, $data, $confirmDuplicate) {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $old = $product->only(self::AUDITED);
            $product->fill($data);

            if (! $confirmDuplicate && $product->isDirty(['name', 'brand', 'size'])) {
                $this->guardDuplicate($product->name, $product->brand, $product->size, $product->id);
            }
            if (! $product->isDirty()) {
                return $product;
            }

            $this->recordPriceChanges($actor, $product);
            $product->save();

            $this->logger->log('product.updated', $product,
                old: array_intersect_key($old, $product->getChanges()),
                new: array_intersect_key($product->only(self::AUDITED), $product->getChanges()),
                actor: $actor,
            );

            return $product;
        });
    }

    public function archive(User $actor, Product $product): Product
    {
        if ($product->isArchived()) {
            return $product;
        }
        $product->forceFill(['archived_at' => now(), 'is_active' => false])->save();
        $this->logger->log('product.archived', $product, actor: $actor);

        return $product;
    }

    public function restore(User $actor, Product $product): Product
    {
        if (! $product->isArchived()) {
            return $product;
        }
        $product->forceFill(['archived_at' => null, 'is_active' => true])->save();
        $this->logger->log('product.restored', $product, actor: $actor);

        return $product;
    }

    /**
     * Hard delete is only for mistakes with no history at all; anything else
     * must be archived.
     */
    public function delete(User $actor, Product $product, ProductImageService $images): void
    {
        DB::transaction(function () use ($actor, $product, $images) {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);

            if ($product->hasHistory()) {
                throw new BusinessRuleException(
                    'This product has stock, goods received, sales or price history. Archive it instead.',
                    'PRODUCT_HAS_HISTORY',
                    409,
                );
            }

            $snapshot = $product->only(self::AUDITED);
            $images->deleteAll($product);
            $product->delete();
            $this->logger->log('product.deleted', $product, old: $snapshot, actor: $actor);
        });
    }

    private function recordPriceChanges(User $actor, Product $product): void
    {
        foreach (['selling_price', 'box_price', 'cost_price'] as $field) {
            if (! $product->isDirty($field)) {
                continue;
            }
            $old = $product->getOriginal($field);
            $new = $product->getAttribute($field);
            if ($old !== null && $new !== null && bccomp((string) $old, (string) $new, 2) === 0) {
                continue;
            }
            $history = new ProductPriceHistory;
            $history->forceFill([
                'product_id' => $product->id,
                'field' => $field,
                'old_price' => $old,
                'new_price' => $new,
                'changed_by' => $actor->id,
                'created_at' => now(),
            ])->save();

            $this->logger->log('product.price_changed', $product,
                old: [$field => $old !== null ? (string) $old : null],
                new: [$field => $new !== null ? (string) $new : null],
                actor: $actor,
            );
        }
    }

    private function guardDuplicate(string $name, ?string $brand, ?string $size, ?int $ignoreId = null): void
    {
        $match = Product::query()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])
            ->where(fn ($q) => $brand ? $q->whereRaw('LOWER(brand) = ?', [mb_strtolower(trim($brand))]) : $q->whereNull('brand'))
            ->where(fn ($q) => $size ? $q->whereRaw('LOWER(size) = ?', [mb_strtolower(trim($size))]) : $q->whereNull('size'))
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->first(['id', 'name', 'sku']);

        if ($match) {
            throw new BusinessRuleException(
                "A product with the same name, brand and size already exists ({$match->sku}). Save anyway?",
                'POSSIBLE_DUPLICATE',
                422,
                ['name' => ["Looks like a duplicate of {$match->name} ({$match->sku})."], 'duplicate_id' => [(string) $match->id]],
            );
        }
    }

    /**
     * COS-CER-000014: category prefix, brand prefix, running number.
     *
     * @param  array<string, mixed>  $data
     */
    private function generateSku(array $data): string
    {
        $category = Category::query()->find($data['category_id']);
        $prefix = fn (?string $s, string $fallback) => Str::upper(Str::substr(preg_replace('/[^A-Za-z]/', '', Str::ascii((string) $s)) ?: $fallback, 0, 3));

        return sprintf('%s-%s-%06d',
            $prefix($category?->name, 'GEN'),
            $prefix($data['brand'] ?? null, 'GEN'),
            $this->numbers->next('sku'),
        );
    }
}
