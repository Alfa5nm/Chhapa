<?php

namespace Database\Seeders;

use App\Models\DesignTemplate;
use App\Models\InventoryMovement;
use App\Models\Material;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\PrintingBusiness;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local')) {
            throw new RuntimeException('The demo seeder is only available in the local environment.');
        }

        $password = env('CHHAPA_DEMO_PASSWORD');
        if (!is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
            throw new RuntimeException('Set CHHAPA_DEMO_PASSWORD to a local demo password of 12 to 72 bytes.');
        }

        DB::transaction(function () use ($password): void {
            $ink = PrintingBusiness::firstOrCreate(['slug' => 'ink-and-clay'], ['name' => 'Ink & Clay Printworks']);
            $thread = PrintingBusiness::firstOrCreate(['slug' => 'threadline'], ['name' => 'Threadline Press']);

            $this->demoUser('Ink & Clay Admin', 'ink@example.test', $password, $ink, User::ROLE_BUSINESS_ADMIN);
            $this->demoUser('Ink & Clay Sales', 'sales@example.test', $password, $ink, User::ROLE_SALES_STAFF);
            $this->demoUser('Ink & Clay Designer', 'designer@example.test', $password, $ink, User::ROLE_DESIGNER_PREPRESS);
            $inkInventory = $this->demoUser('Ink & Clay Inventory', 'inventory@example.test', $password, $ink, User::ROLE_INVENTORY_STAFF);
            $this->demoUser('Ink & Clay Production', 'production@example.test', $password, $ink, User::ROLE_PRODUCTION_STAFF);
            $this->demoUser('Ink & Clay QC', 'qc@example.test', $password, $ink, User::ROLE_QUALITY_FULFILLMENT);
            $this->demoUser('Ink & Clay Finance', 'finance@example.test', $password, $ink, User::ROLE_FINANCE_STAFF);
            $this->demoUser('Threadline Admin', 'thread@example.test', $password, $thread, User::ROLE_BUSINESS_ADMIN);
            $this->demoUser('Threadline Sales', 'thread-sales@example.test', $password, $thread, User::ROLE_SALES_STAFF);
            $this->demoUser('Threadline Designer', 'thread-designer@example.test', $password, $thread, User::ROLE_DESIGNER_PREPRESS);
            $threadInventory = $this->demoUser('Threadline Inventory', 'thread-inventory@example.test', $password, $thread, User::ROLE_INVENTORY_STAFF);
            $this->demoUser('Threadline Production', 'thread-production@example.test', $password, $thread, User::ROLE_PRODUCTION_STAFF);
            $this->demoUser('Threadline Finance', 'thread-finance@example.test', $password, $thread, User::ROLE_FINANCE_STAFF);
            $this->demoUser('Threadline QC', 'thread-qc@example.test', $password, $thread, User::ROLE_QUALITY_FULFILLMENT);
            $this->demoUser('Second Customer', 'customer2@example.test', $password, null, User::ROLE_CUSTOMER);
            $this->demoUser('Platform Admin', 'platform@example.test', $password, null, User::ROLE_PLATFORM_ADMIN);
            $customer = $this->demoUser('Demo Customer', 'customer@example.test', $password, null, User::ROLE_CUSTOMER);

            $mug = $this->offering($ink, 'MUG-01', 'Custom ceramic mug', 'Mug', 'published',
                'A ceramic mug for artwork, event branding or personalized gifts.', [
                    ['11 oz', 'Ceramic', 'Gloss', 'Sublimation', 12, 500, '210 × 90 mm wrap', '280.00'],
                    ['15 oz', 'Ceramic', 'Matte', 'UV printing', 12, 200, '220 × 95 mm wrap', null],
                ]);
            $this->offering($ink, 'POSTER-01', 'Matte exhibition poster', 'Poster', 'published',
                'A smooth matte poster for exhibits, promotions and indoor displays.', [
                    ['A3', 'Cardstock', 'Matte', 'Digital printing', 10, 1000, '287 × 410 mm', '85.00'],
                ]);
            $this->offering($ink, 'POSTER-02', 'Gallery proof poster', 'Poster', 'draft',
                'A proof offering awaiting internal review.', [
                    ['A2', 'Photo paper', 'Gloss', 'Digital printing', 1, 50, '410 × 584 mm', null],
                ]);
            $this->offering($thread, 'TEE-01', 'Cotton event T-shirt', 'T-shirt', 'published',
                'A cotton tee with front printing for teams and events.', [
                    ['M', 'Cotton', 'Standard', 'Screen printing', 25, 1000, '280 × 350 mm front', '390.00'],
                    ['L', 'Cotton', 'Standard', 'DTG', 5, 150, '280 × 350 mm front', null],
                ]);

            $mugVariant = $mug->variants()->first();
            if ($mugVariant !== null && $customer->orders()->doesntExist()) {
                $order = new Order([
                    'status' => Order::STATUS_SUBMITTED,
                    'submitted_at' => now(),
                ]);
                $order->customer()->associate($customer);
                $order->business()->associate($ink);
                $order->save();

                $order->items()->create([
                    'product_variant_id' => $mugVariant->id,
                    'quantity' => 24,
                    'unit_price_snapshot' => $mugVariant->unit_price,
                    'specifications' => 'Initial Sprint 2 foundation demo item (11 oz Gloss Sublimation).',
                ]);
            }

            $this->seedTemplates();
            $this->call(MockupSeeder::class);
            $this->call(EquipmentSeeder::class);
            $this->seedMaterials($ink, $inkInventory);
            $this->seedThreadlineMaterials($thread, $threadInventory);
            $this->seedPurchasingAndRequirements($ink, $thread, $mugVariant);
        });
    }

    private function seedPurchasingAndRequirements(PrintingBusiness $business, PrintingBusiness $thread, ?ProductVariant $mugVariant): void
    {
        $suppliers = [
            [
                'name' => 'Dhaka Ceramics & Sublimation Co.',
                'supply_type' => 'Blanks & Substrates',
                'phone' => '+8801711000240',
                'email' => 'supply@dhakaceramics.test',
                'location' => 'Mirpur-10, Dhaka',
            ],
            [
                'name' => 'Padma Ink & Paper House',
                'supply_type' => 'Inks & Chemicals',
                'phone' => '+8801812000450',
                'email' => 'orders@padmaink.test',
                'location' => 'Motijheel, Dhaka',
            ],
            [
                'name' => 'Bengal Pack & Vinyl Ltd.',
                'supply_type' => 'Packaging & Finishing',
                'phone' => '+8801913000780',
                'email' => 'sales@bengalpack.test',
                'location' => 'Tejgaon Industrial Area, Dhaka',
            ],
        ];

        $primarySupplier = null;
        foreach ($suppliers as $data) {
            $created = $business->suppliers()->firstOrCreate(
                ['name' => $data['name']],
                $data + ['contact' => $data['phone'].' · '.$data['email']],
            );
            $primarySupplier ??= $created;
        }

        $thread->suppliers()->firstOrCreate(
            ['name' => 'Gazipur Knitwear Blanks'],
            [
                'supply_type' => 'Fabrics & Apparel',
                'phone' => '+8801755000880',
                'email' => 'blanks@gazipurknit.test',
                'location' => 'Tongi, Gazipur',
                'contact' => '+8801755000880 · blanks@gazipurknit.test',
            ],
        );

        $mugBlank = $business->materials()->where('name', '11 oz Ceramic Mug Blank')->first();
        $transferSheet = $business->materials()->where('name', 'Sublimation Transfer Sheet')->first();

        if ($mugVariant !== null && $mugBlank !== null && $transferSheet !== null) {
            MaterialRequirement::firstOrCreate(
                ['product_variant_id' => $mugVariant->id, 'material_id' => $mugBlank->id],
                ['quantity_per_unit' => 1.0],
            );
            MaterialRequirement::firstOrCreate(
                ['product_variant_id' => $mugVariant->id, 'material_id' => $transferSheet->id],
                ['quantity_per_unit' => 1.0],
            );
        }

        if ($mugBlank !== null && $primarySupplier !== null && $business->purchaseOrders()->doesntExist()) {
            $po = $business->purchaseOrders()->create([
                'supplier_id' => $primarySupplier->id,
                'status' => PurchaseOrder::STATUS_ORDERED,
                'ordered_at' => now(),
            ]);
            $po->lines()->create([
                'material_id' => $mugBlank->id,
                'ordered_quantity' => 100.0,
                'received_quantity' => 0.0,
                'unit_cost' => 95.00,
            ]);
        }
    }

    private function seedMaterials(PrintingBusiness $business, User $actor): void
    {
        $service = app(InventoryService::class);
        $defaults = [
            ['name' => '11 oz Ceramic Mug Blank', 'unit' => 'pcs', 'qty' => 120.0],
            ['name' => '15 oz Matte Mug Blank', 'unit' => 'pcs', 'qty' => 60.0],
            ['name' => 'Sublimation Transfer Sheet', 'unit' => 'sheets', 'qty' => 300.0],
            ['name' => 'A3 Matte Cardstock 300gsm', 'unit' => 'sheets', 'qty' => 250.0],
            ['name' => 'Sublimation CMYK Ink', 'unit' => 'ml', 'qty' => 2000.0],
            ['name' => 'Heat-Resistant Tape Roll', 'unit' => 'rolls', 'qty' => 24.0],
        ];

        foreach ($defaults as $item) {
            $material = $business->materials()->firstOrCreate(
                ['name' => $item['name']],
                ['unit' => $item['unit']],
            );

            if ($material->wasRecentlyCreated) {
                $service->postMovement(
                    material: $material,
                    actor: $actor,
                    type: InventoryMovement::TYPE_RECEIPT,
                    quantity: $item['qty'],
                    reason: 'Initial local demo inventory seed',
                );
            }
        }
    }

    private function seedThreadlineMaterials(PrintingBusiness $thread, User $actor): void
    {
        $service = app(InventoryService::class);
        $defaults = [
            ['name' => 'Cotton Crewneck Tee Blank (M)', 'unit' => 'pcs', 'qty' => 80.0],
            ['name' => 'Plastisol Screen Ink', 'unit' => 'kg', 'qty' => 15.0],
            ['name' => 'DTG Pretreatment Roll', 'unit' => 'meters', 'qty' => 120.0],
        ];

        foreach ($defaults as $item) {
            $material = $thread->materials()->firstOrCreate(
                ['name' => $item['name']],
                ['unit' => $item['unit']],
            );

            if ($material->wasRecentlyCreated) {
                $service->postMovement(
                    material: $material,
                    actor: $actor,
                    type: InventoryMovement::TYPE_RECEIPT,
                    quantity: $item['qty'],
                    reason: 'Initial local demo inventory seed',
                );
            }
        }
    }

    private function seedTemplates(): void
    {
        $templates = [
            [
                'name' => 'Mug Wrap Badge',
                'category' => 'Mug',
                'default_width' => 210,
                'default_height' => 90,
                'layout' => [
                    ['kind' => 'shape', 'x' => 20, 'y' => 15, 'width' => 170, 'height' => 60, 'color' => '#EDDFCE', 'content' => 'rect'],
                    ['kind' => 'text', 'x' => 45, 'y' => 35, 'width' => 120, 'height' => 18, 'color' => '#842E25', 'font_size' => 18, 'content' => 'CHHAPA STUDIO'],
                    ['kind' => 'text', 'x' => 55, 'y' => 56, 'width' => 100, 'height' => 12, 'color' => '#27241F', 'font_size' => 11, 'content' => 'Custom Edition'],
                ],
            ],
            [
                'name' => 'T-Shirt Center Emblem',
                'category' => 'T-shirt',
                'default_width' => 280,
                'default_height' => 350,
                'layout' => [
                    ['kind' => 'shape', 'x' => 70, 'y' => 55, 'width' => 140, 'height' => 140, 'color' => '#27241F', 'content' => 'circle'],
                    ['kind' => 'text', 'x' => 85, 'y' => 120, 'width' => 110, 'height' => 24, 'color' => '#FFFDF8', 'font_size' => 22, 'content' => 'EVENT CREW'],
                    ['kind' => 'text', 'x' => 90, 'y' => 220, 'width' => 100, 'height' => 16, 'color' => '#842E25', 'font_size' => 16, 'content' => 'EST. 2026'],
                ],
            ],
            [
                'name' => 'Poster Event Header',
                'category' => 'Poster',
                'default_width' => 287,
                'default_height' => 410,
                'layout' => [
                    ['kind' => 'shape', 'x' => 24, 'y' => 24, 'width' => 239, 'height' => 90, 'color' => '#842E25', 'content' => 'rect'],
                    ['kind' => 'text', 'x' => 44, 'y' => 60, 'width' => 199, 'height' => 28, 'color' => '#FFFDF8', 'font_size' => 26, 'content' => 'ANNUAL EXHIBITION'],
                    ['kind' => 'text', 'x' => 44, 'y' => 150, 'width' => 199, 'height' => 18, 'color' => '#27241F', 'font_size' => 16, 'content' => 'Add your event details here'],
                ],
            ],
        ];

        foreach ($templates as $template) {
            DesignTemplate::firstOrCreate(['name' => $template['name']], $template);
        }
    }

    private function demoUser(
        string $name,
        string $email,
        string $password,
        ?PrintingBusiness $business = null,
        string $role = User::ROLE_CUSTOMER,
    ): User {
        $user = User::firstOrNew(['email' => $email]);
        if (!$user->exists) {
            $user->fill(['name' => $name, 'password' => $password, 'role' => $role]);
            $user->managedBusiness()->associate($business);
            $user->save();
        }

        return $user;
    }

    private function offering(PrintingBusiness $business, string $sku, string $name, string $category,
        string $status, string $description, array $variants)
    {
        $product = $business->products()->firstOrCreate(
            ['sku' => $sku],
            compact('name', 'category', 'status', 'description'),
        );

        if ($product->wasRecentlyCreated) {
            $fields = ['size', 'material', 'finish', 'method', 'min_quantity', 'max_quantity', 'printable_area', 'unit_price'];
            foreach ($variants as $variant) {
                $product->variants()->create(array_combine($fields, $variant));
            }
        }

        return $product;
    }
}
