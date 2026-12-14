<?php

namespace Tests\Workflows;

use App\Models\Order;
use App\Models\PrintingBusiness;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;

class Sprint2FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_roles_default_and_enforce_workspace_vs_prepress_boundaries(): void
    {
        $ink = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $admin = $this->makeUser('admin@example.test', $ink);
        $designer = $this->makeUser('designer@example.test', $ink, User::ROLE_DESIGNER_PREPRESS);
        $customer = $this->makeUser('cust@example.test');

        $this->assertSame(User::ROLE_BUSINESS_ADMIN, $admin->role);
        $this->assertTrue($admin->isBusinessAdmin());
        $this->assertSame(User::ROLE_DESIGNER_PREPRESS, $designer->role);
        $this->assertFalse($designer->isBusinessAdmin());
        $this->assertSame(User::ROLE_CUSTOMER, $customer->role);

        $this->actingAs($designer)->get(route('workspace.index'))->assertForbidden();
        $this->actingAs($designer)->post(route('workspace.store'), [])->assertForbidden();
    }

    public function test_orders_isolate_tenants_and_protect_referenced_variants(): void
    {
        $ink = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $thread = PrintingBusiness::create(['name' => 'Threadline', 'slug' => 'threadline']);
        $inkAdmin = $this->makeUser('ink@example.test', $ink);
        $inkDesigner = $this->makeUser('designer@example.test', $ink, User::ROLE_DESIGNER_PREPRESS);
        $threadAdmin = $this->makeUser('thread@example.test', $thread);
        $customer = $this->makeUser('cust@example.test');

        $product = $ink->products()->create([
            'name' => 'Ceramic mug',
            'category' => 'Mug',
            'description' => 'Wrap mug',
            'sku' => 'MUG-01',
            'status' => 'published',
        ]);
        $variant = $product->variants()->create([
            'size' => '11 oz',
            'material' => 'Ceramic',
            'finish' => 'Gloss',
            'method' => 'Sublimation',
            'min_quantity' => 12,
            'max_quantity' => 500,
            'printable_area' => '210 × 90 mm',
            'unit_price' => '280.00',
        ]);

        $order = new Order(['status' => Order::STATUS_SUBMITTED]);
        $order->customer()->associate($customer);
        $order->business()->associate($ink);
        $order->save();

        $item = $order->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => 24,
            'specifications' => 'Front wrap',
        ]);

        $this->assertSame($variant->id, $item->variant->id);
        $this->assertSame($product->id, $variant->product->id);
        $this->assertTrue($customer->can('view', $order));
        $this->assertTrue($inkDesigner->can('view', $order));
        $this->assertTrue($inkDesigner->can('reviewArtwork', $order));
        $this->assertFalse($customer->can('reviewArtwork', $order));
        $this->assertFalse($threadAdmin->can('view', $order));

        // Adding a second variant while omitting the referenced variant ID must be rejected
        $this->actingAs($inkAdmin)
            ->put(route('workspace.update', $product), [
                'name' => 'Ceramic mug',
                'category' => 'Mug',
                'description' => 'Wrap mug',
                'sku' => 'MUG-01',
                'status' => 'published',
                'variants' => [[
                    'size' => '15 oz',
                    'material' => 'Ceramic',
                    'finish' => 'Matte',
                    'method' => 'UV printing',
                    'min_quantity' => 12,
                    'max_quantity' => 200,
                    'printable_area' => '220 × 95 mm',
                    'unit_price' => null,
                ]],
            ])
            ->assertSessionHasErrors('variants');

        $this->assertDatabaseHas('product_variants', ['id' => $variant->id]);
    }

    public function test_private_local_disk_stores_files_outside_public_directory(): void
    {
        $disk = Storage::fake('local');
        $disk->put('artwork/test-proof.txt', 'private-proof-data');
        $disk->assertExists('artwork/test-proof.txt');

        $root = config('filesystems.disks.local.root');
        $this->assertStringContainsString('storage', $root);
        $this->assertStringContainsString('private', $root);
    }

    private function makeUser(string $email, ?PrintingBusiness $business = null, ?string $role = null): User
    {
        $user = new User(['name' => 'Demo User', 'email' => $email, 'password' => 'local-test-password']);
        if ($role !== null) {
            $user->role = $role;
        }
        $user->managedBusiness()->associate($business);
        $user->save();

        return $user;
    }
}
