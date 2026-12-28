<?php

namespace Tests\Workflows;

use App\Models\InventoryMovement;
use App\Models\Material;
use App\Models\MaterialReservation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintingBusiness;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Validation\ValidationException;

class InventoryAndReservationTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;
    private PrintingBusiness $thread;
    private User $inkInventory;
    private User $inkProduction;
    private User $threadInventory;
    private User $customer;
    private OrderItem $inkOrderItem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ink = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $this->thread = PrintingBusiness::create(['name' => 'Threadline', 'slug' => 'threadline']);

        $this->inkInventory = $this->makeUser('inv@ink.test', $this->ink, User::ROLE_INVENTORY_STAFF);
        $this->inkProduction = $this->makeUser('prod@ink.test', $this->ink, User::ROLE_PRODUCTION_STAFF);
        $this->threadInventory = $this->makeUser('inv@thread.test', $this->thread, User::ROLE_INVENTORY_STAFF);
        $this->customer = $this->makeUser('customer@example.test', null, User::ROLE_CUSTOMER);

        $product = $this->ink->products()->create([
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
        $order->customer()->associate($this->customer);
        $order->business()->associate($this->ink);
        $order->save();

        $this->inkOrderItem = $order->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => 24,
        ]);
    }

    public function test_receipts_increase_available_stock_and_corrections_keep_reason_and_actor(): void
    {
        $this->actingAs($this->inkInventory)
            ->post(route('inventory.materials.store'), ['name' => '11 oz Ceramic Mug Blank', 'unit' => 'pcs'])
            ->assertRedirect(route('inventory.index'));

        $material = Material::sole();

        $this->post(route('inventory.movements.store'), [
            'material_id' => $material->id,
            'type' => InventoryMovement::TYPE_RECEIPT,
            'quantity' => 50,
            'reason' => 'Supplier PO #12 delivery',
        ])->assertRedirect(route('inventory.index'));

        $this->assertSame(50.0, $material->availableQuantity());

        $this->post(route('inventory.movements.store'), [
            'material_id' => $material->id,
            'type' => InventoryMovement::TYPE_CORRECTION,
            'quantity' => -5,
            'reason' => 'Five chipped mugs found during shelf audit',
        ])->assertRedirect(route('inventory.index'));

        $this->assertSame(45.0, $material->availableQuantity());

        $correction = $material->movements()->where('type', InventoryMovement::TYPE_CORRECTION)->sole();
        $this->assertSame($this->inkInventory->id, $correction->user_id);
        $this->assertSame('Five chipped mugs found during shelf audit', $correction->reason);

        // Negative correction cannot push available stock below zero
        $this->post(route('inventory.movements.store'), [
            'material_id' => $material->id,
            'type' => InventoryMovement::TYPE_CORRECTION,
            'quantity' => -60,
            'reason' => 'Too large negative correction',
        ])->assertSessionHasErrors('quantity');

        $this->assertSame(45.0, $material->availableQuantity());

        $this->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('11 oz Ceramic Mug Blank')
            ->assertSee('45 pcs')
            ->assertSee('Five chipped mugs found during shelf audit');
    }

    public function test_reserving_beyond_available_stock_fails_atomically_without_negative_stock(): void
    {
        $material = $this->ink->materials()->create(['name' => 'Sublimation Paper', 'unit' => 'sheets']);
        app(InventoryService::class)->postMovement(
            $material,
            $this->inkInventory,
            InventoryMovement::TYPE_RECEIPT,
            40,
            'Opening stock',
        );

        // First reservation succeeds (production_staff allowed)
        $this->actingAs($this->inkProduction)
            ->post(route('reservations.store'), [
                'material_id' => $material->id,
                'quantity' => 25,
                'order_item_id' => $this->inkOrderItem->id,
                'production_job_id' => 101,
            ])
            ->assertRedirect(route('reservations.index'));

        $this->assertSame(40.0, $material->onHandQuantity());
        $this->assertSame(25.0, $material->reservedQuantity());
        $this->assertSame(15.0, $material->availableQuantity());

        // Second reservation exceeding remaining 15 sheets fails atomically
        $this->post(route('reservations.store'), [
            'material_id' => $material->id,
            'quantity' => 20,
            'production_job_id' => 102,
        ])->assertSessionHasErrors('quantity');

        $this->assertDatabaseCount('material_reservations', 1);
        $this->assertSame(15.0, $material->availableQuantity());
        $this->assertGreaterThanOrEqual(0.0, $material->availableQuantity());
    }

    public function test_releasing_reservation_restores_available_stock_and_consuming_posts_usage(): void
    {
        $material = $this->ink->materials()->create(['name' => '11 oz Mug Blank', 'unit' => 'pcs']);
        $service = app(InventoryService::class);
        $service->postMovement($material, $this->inkInventory, InventoryMovement::TYPE_RECEIPT, 30, 'Opening stock');

        $reservation = $service->reserveForJob($material, $this->inkProduction, 12, 201, $this->inkOrderItem);
        $this->assertSame(18.0, $material->availableQuantity());

        $this->actingAs($this->inkProduction)
            ->post(route('reservations.release', $reservation))
            ->assertRedirect(route('reservations.index'));

        $this->assertSame(MaterialReservation::STATUS_RELEASED, $reservation->fresh()->status);
        $this->assertSame(30.0, $material->availableQuantity());

        // Releasing a non-active reservation fails cleanly
        try {
            $service->releaseReservation($reservation->fresh());
            $this->fail('Expected ValidationException when releasing an already released reservation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reservation', $e->errors());
        }

        // Reserving and consuming deducts on-hand via a usage movement
        $active = $service->reserveForJob($material, $this->inkProduction, 10, 202, $this->inkOrderItem);
        $movement = $service->consumeReservation($active, $this->inkProduction, 'Printed job #202');
        $this->assertSame(MaterialReservation::STATUS_CONSUMED, $active->fresh()->status);
        $this->assertSame(InventoryMovement::TYPE_USAGE, $movement->type);
        $this->assertSame(-10.0, $movement->quantity);
        $this->assertSame(20.0, $material->onHandQuantity());
        $this->assertSame(20.0, $material->availableQuantity());
    }

    public function test_rbac_and_cross_business_staff_isolation_return_403(): void
    {
        $material = $this->ink->materials()->create(['name' => 'Porcelain Espresso Cup', 'unit' => 'pcs']);
        app(InventoryService::class)->postMovement($material, $this->inkInventory, InventoryMovement::TYPE_RECEIPT, 50, 'Stock');
        $reservation = app(InventoryService::class)->reserveForJob($material, $this->inkProduction, 10, 301);

        // Customer cannot access inventory or reservations
        $this->actingAs($this->customer)->get(route('inventory.index'))->assertForbidden();
        $this->post(route('inventory.materials.store'), ['name' => 'Test', 'unit' => 'pcs'])->assertForbidden();
        $this->get(route('reservations.index'))->assertForbidden();
        $this->post(route('reservations.store'), ['material_id' => $material->id, 'quantity' => 5])->assertForbidden();

        // Production staff can view & reserve, but cannot create materials or post ledger movements
        $this->actingAs($this->inkProduction)->get(route('inventory.index'))->assertOk();
        $this->post(route('inventory.materials.store'), ['name' => 'Test', 'unit' => 'pcs'])->assertForbidden();
        $this->post(route('inventory.movements.store'), [
            'material_id' => $material->id,
            'type' => InventoryMovement::TYPE_RECEIPT,
            'quantity' => 5,
            'reason' => 'Unauthorized',
        ])->assertForbidden();

        // Threadline staff cannot see, mutate, reserve, or release Ink & Clay materials
        $this->actingAs($this->threadInventory)->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('No materials registered yet for Threadline.')
            ->assertDontSee('Porcelain Espresso Cup');
        $this->post(route('inventory.movements.store'), [
            'material_id' => $material->id,
            'type' => InventoryMovement::TYPE_RECEIPT,
            'quantity' => 10,
            'reason' => 'Cross-tenant attempt',
        ])->assertForbidden();
        $this->post(route('reservations.store'), [
            'material_id' => $material->id,
            'quantity' => 5,
        ])->assertForbidden();
        $this->post(route('reservations.release', $reservation))->assertForbidden();

        $this->assertSame(40.0, $material->availableQuantity());
        $this->assertSame(MaterialReservation::STATUS_ACTIVE, $reservation->fresh()->status);
    }

    private function makeUser(string $email, ?PrintingBusiness $business, string $role): User
    {
        $user = new User(['name' => 'Staff User', 'email' => $email, 'password' => 'local-test-password', 'role' => $role]);
        $user->managedBusiness()->associate($business);
        $user->save();

        return $user;
    }
}
