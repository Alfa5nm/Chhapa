<?php

namespace Database\Seeders;

use App\Models\ProductTemplate;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;

class MockupSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedSurface('ink-and-clay', 'MUG-01', '11 oz', 'Gloss', 'Sublimation', 'mug', 'Wrap', 210, 90);
        $this->seedSurface('ink-and-clay', 'MUG-01', '15 oz', 'Matte', 'UV printing', 'mug', 'Wrap', 220, 95);
        $this->seedSurface('ink-and-clay', 'POSTER-01', 'A3', 'Matte', 'Digital printing', 'poster', 'Front', 287, 410);
        $this->seedSurface('ink-and-clay', 'POSTER-02', 'A2', 'Gloss', 'Digital printing', 'poster', 'Front', 410, 584);
        $this->seedSurface('threadline', 'TEE-01', 'M', 'Standard', 'Screen printing', 'shirt', 'Front', 280, 350);
        $this->seedSurface('threadline', 'TEE-01', 'L', 'Standard', 'DTG', 'shirt', 'Front', 280, 350);

        ProductVariant::with(['product', 'productTemplate.printableArea'])
            ->get()
            ->each(fn (ProductVariant $variant) => ProductTemplate::ensureDefaultForVariant($variant));
    }

    private function seedSurface(
        string $printer, string $sku, string $size, string $finish, string $method,
        string $type, string $surface, int $width, int $height,
    ): void {
        $variant = ProductVariant::where(compact('size', 'finish', 'method'))
            ->whereHas('product', fn ($query) => $query->where('sku', $sku)
                ->whereHas('business', fn ($business) => $business->where('slug', $printer)))
            ->first();

        if ($variant === null) {
            return;
        }

        $template = $variant->productTemplate()->firstOrCreate([], [
            'product_type' => $type,
            'model_path' => "models/{$type}.glb",
        ]);

        $template->printableArea()->firstOrCreate([], [
            'surface_name' => $surface,
            'width' => $width,
            'height' => $height,
        ]);
    }
}
