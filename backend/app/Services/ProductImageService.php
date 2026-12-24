<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Product photos: max 3 per product, re-encoded server-side to WebP
 * (1200 px main + 400 px thumbnail) with random names on the private disk.
 * Re-encoding also strips EXIF/GPS data and anything hidden in the file.
 * Served only through short-lived signed URLs.
 */
class ProductImageService
{
    public const MAX_IMAGES = 3;

    private const DISK = 'local';

    public function __construct(private readonly ActivityLogger $logger) {}

    public function add(User $actor, Product $product, UploadedFile $file): ProductImage
    {
        return DB::transaction(function () use ($actor, $product, $file) {
            Product::query()->whereKey($product->id)->lockForUpdate()->first();
            $count = $product->images()->count();
            if ($count >= self::MAX_IMAGES) {
                throw new BusinessRuleException('A product can have up to 3 photos. Remove one first.', 'PRODUCT_IMAGE_LIMIT', 422,
                    ['image' => ['A product can have up to 3 photos.']]);
            }

            $source = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
            if (! $source instanceof GdImage) {
                throw new BusinessRuleException('This file is not a valid image.', 'VALIDATION_FAILED', 422, ['image' => ['This file is not a valid image.']]);
            }

            $name = Str::random(40);
            $dir = "products/{$product->id}";
            $path = "{$dir}/{$name}.webp";
            $thumb = "{$dir}/{$name}-thumb.webp";

            Storage::disk(self::DISK)->put($path, $this->encode($source, 1200, 82));
            Storage::disk(self::DISK)->put($thumb, $this->encode($source, 400, 78));
            imagedestroy($source);

            $image = $product->images()->create(['path' => $path, 'thumb_path' => $thumb, 'sort_order' => $count]);
            $this->logger->log('product.image_added', $product, new: ['image_id' => $image->id], actor: $actor);

            return $image;
        });
    }

    public function remove(User $actor, ProductImage $image): void
    {
        $product = $image->product;
        Storage::disk(self::DISK)->delete([$image->path, $image->thumb_path]);
        $image->delete();
        $product->images()->get()->each(fn (ProductImage $img, int $i) => $img->update(['sort_order' => $i]));
        $this->logger->log('product.image_removed', $product, old: ['image_id' => $image->id], actor: $actor);
    }

    public function deleteAll(Product $product): void
    {
        foreach ($product->images()->get() as $image) {
            Storage::disk(self::DISK)->delete([$image->path, $image->thumb_path]);
            $image->delete();
        }
    }

    /**
     * @return array{id: int, url: string, thumb_url: string}
     */
    public static function urls(ProductImage $image): array
    {
        $expires = now()->addHours(12);

        return [
            'id' => $image->id,
            'url' => Storage::disk(self::DISK)->temporaryUrl($image->path, $expires),
            'thumb_url' => Storage::disk(self::DISK)->temporaryUrl($image->thumb_path, $expires),
        ];
    }

    private function encode(GdImage $source, int $maxSide, int $quality): string
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $canvas = imagecreatetruecolor($nw, $nh);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagewebp($canvas, null, $quality);
        imagedestroy($canvas);

        return (string) ob_get_clean();
    }
}
