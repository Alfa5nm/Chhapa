<?php

namespace Tests\Workflows;

use App\Models\InventoryMovement;
use App\Models\Material;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintingBusiness;
use App\Models\ProductVariant;
use App\Models\PurchaseLine;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;
    private PrintingBusiness $thread;
    private User $inkInventory;
    private User $inkAdmin;
    private User $inkProduction;
    private User $threadAdmin;
    private User $customer;
    private Material $mugBlank;
    private Material $transferSheet;
    private ProductVariant $mugVariant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ink = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $this->thread = PrintingBusiness::create(['name' => 'Threadline', 'slug' => 'threadline']);

        $this->inkInventory = $this->makeUser('inventory@example.test', $this->ink, User::ROLE_INVENTORY_STAFF);
        $this->inkAdmin = $this->makeUser('ink@example.test', $this->ink, User::ROLE_BUSINESS_ADMIN);
        $this->inkProduction = $this->makeUser('prod@example.test', $this->ink, User::ROLE_PRODUCTION_STAFF);
        $this->threadAdmin = $this->makeUser('thread@example.test', $this->thread, User::ROLE_BUSINESS_ADMIN);
        $this->customer = $this->makeUser('customer@example.test', null, User::ROLE_CUSTOMER);

        $this->mugBlank = $this->ink->materials()->create(['name' => '11 oz Mug Blank', 'unit' => 'pcs']);
        $this->transferSheet = $this->ink->materials()->create(['name' => 'Transfer Sheet', 'unit' => 'sheets']);

        $product = $this->ink->products()->create([
            'name' => 'Ceramic mug',
            'category' => 'Mug',
            'description' => 'Wrap mug',
            'sku' => 'MUG-01',
            'status' => 'published',
        ]);

        $this->mugVariant = $product->variants()->create([
            'size' => '11 oz',
            'material' => 'Ceramic',
            'finish' => 'Gloss',
            'method' => 'Sublimation',
            'min_quantity' => 12,
            'max_quantity' => 500,
            'printable_area' => '210 × 90 mm',
            'unit_price' => '280.00',
        ]);
    }

    public function test_draft_po_does_not_change_available_stock_and_cannot_be_received(): void
    {
        $supplier = $this->ink->suppliers()->create([
            'name' => 'Dhaka Ceramics',
            'supply_type' => 'Blanks & Substrates',
            'phone' => '+8801700000111',
            'email' => 'supply@dhakaceramics.test',
            'location' => 'Mirpur-10, Dhaka',
            'contact' => '+8801700000111 · supply@dhakaceramics.test',
        ]);

        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.orders.store'), [
                'supplier_id' => $supplier->id,
                'action' => 'draft',
                'lines' => [
                    ['material_id' => $this->mugBlank->id, 'ordered_quantity' => 50, 'unit_cost' => 95.00],
                    ['material_id' => $this->transferSheet->id, 'ordered_quantity' => 100, 'unit_cost' => 12.50],
                ],
            ])
            ->assertRedirect(route('purchasing.index'));

        $po = PurchaseOrder::sole();
        $this->assertSame(PurchaseOrder::STATUS_DRAFT, $po->status);
        $this->assertNull($po->ordered_at);
        $this->assertSame(0.0, $this->mugBlank->availableQuantity());
        $this->assertSame(0.0, $this->transferSheet->availableQuantity());
        $this->assertDatabaseCount('inventory_movements', 0);

        // Attempting to confirm a receipt while still in draft must fail and leave stock at zero
        $line = $po->lines()->firstOrFail();
        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.orders.receive', $po), [
                'quantities' => [$line->id => 10],
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(0.0, $this->mugBlank->availableQuantity());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_partial_receipt_keeps_po_open_and_increases_stock_by_exact_received_amount(): void
    {
        $supplier = $this->ink->suppliers()->create([
            'name' => 'Dhaka Ceramics',
            'supply_type' => 'Blanks & Substrates',
            'phone' => '+8801700000111',
            'email' => 'supply@dhakaceramics.test',
            'location' => 'Mirpur-10, Dhaka',
            'contact' => '+8801700000111 · supply@dhakaceramics.test',
        ]);

        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.orders.store'), [
                'supplier_id' => $supplier->id,
                'action' => 'submit',
                'lines' => [
                    ['material_id' => $this->mugBlank->id, 'ordered_quantity' => 50, 'unit_cost' => 90.00],
                    ['material_id' => $this->transferSheet->id, 'ordered_quantity' => 40, 'unit_cost' => 15.00],
                ],
            ])
            ->assertRedirect(route('purchasing.index'));

        $po = PurchaseOrder::with('lines')->sole();
        $this->assertSame(PurchaseOrder::STATUS_ORDERED, $po->status);
        $this->assertNotNull($po->ordered_at);
        $this->assertSame(0.0, $this->mugBlank->availableQuantity());

        $blankLine = $po->lines->firstWhere('material_id', $this->mugBlank->id);
        $sheetLine = $po->lines->firstWhere('material_id', $this->transferSheet->id);

        // Receive 20 of 50 blanks and all 40 sheets
        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.orders.receive', $po), [
                'quantities' => [
                    $blankLine->id => 20,
                    $sheetLine->id => 40,
                ],
            ])
            ->assertRedirect(route('purchasing.index'));

        $po->refresh();
        $blankLine->refresh();
        $sheetLine->refresh();

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->status);
        $this->assertSame(20.0, $blankLine->received_quantity);
        $this->assertSame(30.0, $blankLine->remainingQuantity());
        $this->assertSame(40.0, $sheetLine->received_quantity);
        $this->assertSame(0.0, $sheetLine->remainingQuantity());

        $this->assertSame(20.0, $this->mugBlank->availableQuantity());
        $this->assertSame(40.0, $this->transferSheet->availableQuantity());

        $movement = InventoryMovement::where('material_id', $this->mugBlank->id)->sole();
        $this->assertSame(InventoryMovement::TYPE_RECEIPT, $movement->type);
        $this->assertSame(20.0, $movement->quantity);
        $this->assertSame($this->inkInventory->id, $movement->user_id);

        // Complete the remaining 30 blanks -> PO closes as received
        $this->actingAs($this->inkAdmin)
            ->post(route('purchasing.orders.receive', $po), [
                'quantities' => [$blankLine->id => 30],
            ])
            ->assertRedirect(route('purchasing.index'));

        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $po->fresh()->status);
        $this->assertSame(50.0, $this->mugBlank->availableQuantity());
    }

    public function test_over_receiving_beyond_remaining_quantity_is_rejected_without_stock_change(): void
    {
        $supplier = $this->ink->suppliers()->create([
            'name' => 'Dhaka Ceramics',
            'supply_type' => 'Blanks & Substrates',
            'phone' => '+8801700000111',
            'email' => 'supply@dhakaceramics.test',
            'location' => 'Mirpur-10, Dhaka',
            'contact' => '+8801700000111 · supply@dhakaceramics.test',
        ]);

        $po = $this->ink->purchaseOrders()->create([
            'supplier_id' => $supplier->id,
            'status' => PurchaseOrder::STATUS_ORDERED,
            'ordered_at' => now(),
        ]);
        $line = $po->lines()->create([
            'material_id' => $this->mugBlank->id,
            'ordered_quantity' => 25,
            'received_quantity' => 10,
            'unit_cost' => 90.00,
        ]);

        // Remaining is 15; trying to receive 16 must fail cleanly
        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.orders.receive', $po), [
                'quantities' => [$line->id => 16],
            ])
            ->assertSessionHasErrors('quantities');

        $this->assertSame(10.0, $line->fresh()->received_quantity);
        $this->assertSame(0.0, $this->mugBlank->availableQuantity());
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_material_requirement_calculates_job_needs_accurately(): void
    {
        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.requirements.store'), [
                'product_variant_id' => $this->mugVariant->id,
                'material_id' => $this->mugBlank->id,
                'quantity_per_unit' => 1,
            ])
            ->assertRedirect(route('purchasing.index'));

        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.requirements.store'), [
                'product_variant_id' => $this->mugVariant->id,
                'material_id' => $this->transferSheet->id,
                'quantity_per_unit' => 1.5,
            ])
            ->assertRedirect(route('purchasing.index'));

        $order = new Order(['status' => Order::STATUS_APPROVED]);
        $order->customer()->associate($this->customer);
        $order->business()->associate($this->ink);
        $order->save();

        $orderItem = $order->items()->create([
            'product_variant_id' => $this->mugVariant->id,
            'quantity' => 24,
            'specifications' => '24 mugs',
        ]);

        $needed = $orderItem->requiredMaterials();
        $this->assertCount(2, $needed);
        $this->assertSame(24.0, $needed[0]['required_quantity']);
        $this->assertSame(36.0, $needed[1]['required_quantity']);

        $rule = MaterialRequirement::where('material_id', $this->transferSheet->id)->sole();
        $this->assertSame(36.0, $rule->neededForQuantity(24));
    }

    public function test_supplier_contact_updates_and_rbac_plus_cross_business_isolation_return_403(): void
    {
        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.suppliers.store'), [
                'name' => 'Bengal Paper House',
                'supply_type' => 'Papers & Cardstock',
                'phone' => '+8801711223344',
                'email' => 'old@paper.test',
                'location' => 'Motijheel, Dhaka',
            ])
            ->assertRedirect(route('purchasing.index'));

        $supplier = Supplier::sole();
        $this->assertTrue($supplier->updateContactDetails('+8801811223344', 'new@paper.test', 'Tejgaon, Dhaka'));
        $this->assertSame('+8801811223344', $supplier->fresh()->phone);
        $this->assertSame('new@paper.test', $supplier->fresh()->email);
        $this->assertSame('Tejgaon, Dhaka', $supplier->fresh()->location);

        $po = $this->ink->purchaseOrders()->create([
            'supplier_id' => $supplier->id,
            'status' => PurchaseOrder::STATUS_ORDERED,
            'ordered_at' => now(),
        ]);
        $line = $po->lines()->create([
            'material_id' => $this->mugBlank->id,
            'ordered_quantity' => 20,
            'received_quantity' => 0,
            'unit_cost' => 95.00,
        ]);

        // Customers and non-inventory production staff get 403 on purchasing
        $this->actingAs($this->customer)->get(route('purchasing.index'))->assertForbidden();
        $this->actingAs($this->inkProduction)->get(route('purchasing.index'))->assertForbidden();
        $this->actingAs($this->customer)
            ->post(route('purchasing.suppliers.store'), [
                'name' => 'X',
                'supply_type' => 'General Supplies',
                'phone' => '+8801711000000',
                'email' => 'x@example.test',
                'location' => 'Dhaka',
            ])
            ->assertForbidden();

        // Threadline admin gets 403 on Ink & Clay's supplier, PO, and receipt routes
        $this->actingAs($this->threadAdmin)
            ->put(route('purchasing.suppliers.update', $supplier), [
                'name' => 'Hijack',
                'supply_type' => 'General Supplies',
                'phone' => '+8801711000000',
                'email' => 'bad@example.test',
                'location' => 'Dhaka',
            ])
            ->assertForbidden();
        $this->actingAs($this->threadAdmin)
            ->post(route('purchasing.orders.receive', $po), ['quantities' => [$line->id => 5]])
            ->assertForbidden();

        // Threadline admin cannot attach Ink & Clay's material or variant to their own PO/rules
        $threadSupplier = $this->thread->suppliers()->create([
            'name' => 'Threadline Supplier',
            'supply_type' => 'Fabrics & Apparel',
            'phone' => '+8801755000880',
            'email' => 'thread-supply@example.test',
            'location' => 'Tongi, Gazipur',
            'contact' => '+8801755000880 · thread-supply@example.test',
        ]);
        $this->actingAs($this->threadAdmin)
            ->post(route('purchasing.orders.store'), [
                'supplier_id' => $threadSupplier->id,
                'lines' => [
                    ['material_id' => $this->mugBlank->id, 'ordered_quantity' => 10, 'unit_cost' => 50],
                ],
            ])
            ->assertSessionHasErrors('lines.0.material_id');

        $this->actingAs($this->threadAdmin)
            ->post(route('purchasing.requirements.store'), [
                'product_variant_id' => $this->mugVariant->id,
                'material_id' => $this->mugBlank->id,
                'quantity_per_unit' => 2,
            ])
            ->assertSessionHasErrors(['product_variant_id', 'material_id']);

        $this->assertSame(0.0, $this->mugBlank->availableQuantity());
    }

    public function test_invalid_supplier_phone_email_and_missing_location_are_rejected_and_unit_presets_render(): void
    {
        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.suppliers.store'), [
                'name' => 'Bad Contact Co',
                'supply_type' => 'Inks & Chemicals',
                'phone' => 'abc-123',
                'email' => 'not-an-email',
                'location' => '',
            ])
            ->assertSessionHasErrors(['phone', 'email', 'location']);

        $this->actingAs($this->inkInventory)
            ->post(route('purchasing.suppliers.store'), [
                'name' => 'Short Phone Co',
                'supply_type' => 'Inks & Chemicals',
                'phone' => '12345',
                'email' => 'bad@',
                'location' => 'Dhaka',
            ])
            ->assertSessionHasErrors(['phone', 'email']);

        $this->assertDatabaseCount('suppliers', 0);

        $this->assertSame([12, 24, 50, 100, 250, 500], PurchaseLine::quantityOptionsForUnit('pcs'));
        $this->assertSame([250, 500, 1000, 2000, 5000], PurchaseLine::quantityOptionsForUnit('ml'));
        $this->assertSame([1, 2.5, 5, 10, 25], PurchaseLine::quantityOptionsForUnit('kg'));

        $this->ink->suppliers()->create([
            'name' => 'Valid Supply',
            'supply_type' => 'General Supplies',
            'phone' => '+8801711000240',
            'email' => 'valid@supply.test',
            'location' => 'Mirpur-10, Dhaka',
            'contact' => '+8801711000240 · valid@supply.test',
        ]);

        $this->actingAs($this->inkInventory)
            ->get(route('purchasing.index'))
            ->assertOk()
            ->assertSee('data-unit-presets', false)
            ->assertSee('data-unit="pcs"', false)
            ->assertSee('Mirpur-10, Dhaka');
    }

    private function makeUser(string $email, ?PrintingBusiness $business, string $role): User
    {
        $user = new User([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'local-test-password',
            'role' => $role,
        ]);
        $user->managedBusiness()->associate($business);
        $user->save();

        return $user;
    }
}
