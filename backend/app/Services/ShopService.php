<?php

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Shops: a person creates their own, the developer can hide one (its
 * people cannot open it, nothing is lost) or remove it with everything
 * in it.
 */
class ShopService
{
    /** Deleted child-first, so no row is left pointing at a removed one. */
    private const TABLES = [
        'lease_payments', 'lease_items', 'leases',
        'sale_returns', 'sale_items', 'sales',
        'goods_receipt_items', 'goods_receipts',
        'stock_adjustments', 'stock_movements', 'product_price_history',
        'product_images', 'products', 'categories',
    ];

    public function __construct(private readonly ActivityLogger $logger) {}

    /** The person's own shop. Each person has one. */
    public function create(User $user, string $name): Shop
    {
        if ($user->role === Role::Developer) {
            throw new BusinessRuleException('The developer does not run a shop.', 'SHOP_NOT_FOR_DEVELOPER', 422);
        }

        return DB::transaction(function () use ($user, $name) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($locked->shop_id !== null && Shop::query()->whereKey($locked->shop_id)->exists()) {
                throw new BusinessRuleException('You already have a shop. Rename it in Settings.', 'SHOP_EXISTS', 409);
            }
            $shop = Shop::query()->create(['name' => trim($name), 'owner_id' => $locked->id]);
            $locked->forceFill(['shop_id' => $shop->id])->save();
            $user->setRawAttributes(['shop_id' => $shop->id] + $user->getAttributes(), true); // the signed-in copy too
            $user->unsetRelation('shop');
            $this->logger->log('shop.created', $shop, new: ['name' => $shop->name], actor: $locked);

            return $shop;
        });
    }

    public function hide(User $actor, Shop $shop, ?string $reason): Shop
    {
        $shop->forceFill(['hidden_at' => now(), 'hidden_reason' => $reason ? mb_substr(trim($reason), 0, 255) : null])->save();
        $this->logger->log('shop.hidden', $shop, new: ['name' => $shop->name, 'reason' => $shop->hidden_reason], actor: $actor);
        app(Notifier::class)->sendTo($shop, 'shop.hidden', 'Your shop has been closed by support', $shop->hidden_reason ?? 'Contact support to open it again.');

        return $shop;
    }

    public function show(User $actor, Shop $shop): Shop
    {
        $shop->forceFill(['hidden_at' => null, 'hidden_reason' => null])->save();
        $this->logger->log('shop.shown', $shop, new: ['name' => $shop->name], actor: $actor);
        app(Notifier::class)->sendTo($shop, 'shop.shown', 'Your shop is open again', null);

        return $shop;
    }

    /**
     * Remove a shop and everything in it: products, photos, stock, sales,
     * credit sales. Its people keep their accounts and can create a new
     * shop. The audit trail keeps what happened.
     *
     * @return array<string, int> rows removed per table
     */
    public function remove(?User $actor, Shop $shop): array
    {
        $photos = DB::table('product_images')->where('shop_id', $shop->id)->get(['path', 'thumb_path']);
        $removed = [];
        $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        DB::transaction(function () use ($shop, &$removed, $mysql) {
            if ($mysql) {
                DB::statement('SET @shopstock_reset = 1'); // lets the append-only ledgers be cleared
            }
            try {
                foreach (self::TABLES as $table) {
                    $removed[$table] = DB::table($table)->where('shop_id', $shop->id)->delete();
                }
            } finally {
                if ($mysql) {
                    DB::statement('SET @shopstock_reset = NULL');
                }
            }
            DB::table('document_sequences')->where('shop_id', $shop->id)->delete();
            DB::table('users')->where('shop_id', $shop->id)->update(['shop_id' => null]);
            $shop->delete();
        });
        foreach ($photos as $p) {
            Storage::disk(ProductImageService::DISK)->delete(array_filter([$p->path, $p->thumb_path]));
        }
        $this->logger->log('shop.removed', null, new: ['shop_id' => $shop->id, 'name' => $shop->name] + array_filter($removed), actor: $actor);

        return $removed;
    }
}
