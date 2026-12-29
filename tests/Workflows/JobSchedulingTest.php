<?php

namespace Tests\Workflows;

use App\Models\ArtworkCheck;
use App\Models\ArtworkVersion;
use App\Models\InventoryMovement;
use App\Models\JobSchedule;
use App\Models\Machine;
use App\Models\Material;
use App\Models\MaterialReservation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintingBusiness;
use App\Models\ProductionJob;
use App\Models\ProofApproval;
use App\Models\User;
use App\Models\WorkflowTemplate;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Storage;

class JobSchedulingTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;
    private PrintingBusiness $thread;
    private User $customer;
    private User $inkAdmin;
    private User $inkProduction;
    private User $inkDesigner;
    private User $threadProduction;
    private User $threadAdmin;
    private Order $order;
    private OrderItem $orderItem;
    private WorkflowTemplate $sublimationWorkflow;
    private Machine $mugPress;
    private Material $blankMugs;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->ink = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $this->thread = PrintingBusiness::create(['name' => 'Threadline', 'slug' => 'threadline']);

        $this->customer = User::create([
            'name' => 'Demo Customer',
            'email' => 'customer@example.test',
            'password' => 'local-test-password',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $this->inkAdmin = $this->makeStaff('ink@example.test', $this->ink, User::ROLE_BUSINESS_ADMIN);
        $this->inkProduction = $this->makeStaff('prod@example.test', $this->ink, User::ROLE_PRODUCTION_STAFF);
        $this->inkDesigner = $this->makeStaff('designer@example.test', $this->ink, User::ROLE_DESIGNER_PREPRESS);
        $this->threadProduction = $this->makeStaff('thread-prod@example.test', $this->thread, User::ROLE_PRODUCTION_STAFF);
        $this->threadAdmin = $this->makeStaff('thread@example.test', $this->thread, User::ROLE_BUSINESS_ADMIN);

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

        $this->order = new Order([
            'status' => Order::STATUS_SUBMITTED,
            'due_date' => '2026-12-30 18:00:00',
        ]);
        $this->order->customer()->associate($this->customer);
        $this->order->business()->associate($this->ink);
        $this->order->save();

        $this->orderItem = $this->order->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => 24,
            'specifications' => 'Front wrap print',
        ]);

        $this->sublimationWorkflow = WorkflowTemplate::create([
            'printing_business_id' => $this->ink->id,
            'name' => 'Mug Sublimation Standard',
            'product_id' => $variant->product_id,
            'printing_method' => 'Sublimation',
            'is_active' => true,
        ]);

        foreach (['Prepress', 'Transfer Print', 'Heat Press', 'QC'] as $stage) {
            $this->sublimationWorkflow->addStep($stage);
        }

        $this->mugPress = Machine::create([
            'printing_business_id' => $this->ink->id,
            'name' => 'Sublimation Press A',
            'code' => 'SUB-01',
            'status' => Machine::STATUS_ACTIVE,
        ]);
        $this->mugPress->capabilities()->create([
            'method' => 'Sublimation',
            'max_width' => 250,
            'max_height' => 120,
        ]);

        $this->blankMugs = new Material(['name' => 'Blank 11oz Mug', 'unit' => 'pcs']);
        $this->blankMugs->business()->associate($this->ink);
        $this->blankMugs->save();

        app(InventoryService::class)->postMovement(
            material: $this->blankMugs,
            actor: $this->inkAdmin,
            type: InventoryMovement::TYPE_RECEIPT,
            quantity: 30,
            reason: 'Initial stock receipt',
        );
    }

    public function test_one_approved_item_does_not_release_an_unfinished_order(): void
    {
        $this->approveLatestArtwork($this->orderItem);
        $this->order->items()->create([
            'product_variant_id' => $this->orderItem->product_variant_id,
            'quantity' => 12,
        ]);
        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload())
            ->assertSessionHasErrors('order_item_id');
        $this->assertDatabaseCount('production_jobs', 0);
    }

    public function test_unapproved_or_failed_preflight_order_item_cannot_be_scheduled(): void
    {
        $v1 = ArtworkVersion::createRevision(
            snapshotPath: 'artwork/test-v1.png',
            orderItem: $this->orderItem,
            uploader: $this->customer,
            originalName: 'v1.png',
            mimeType: 'image/png',
            fileSize: 1024,
        );

        ArtworkCheck::recordForVersion(
            version: $v1,
            reviewer: $this->inkDesigner,
            result: ArtworkCheck::RESULT_FAILED,
            findings: ['resolution' => ['status' => 'fail', 'message' => 'Low DPI']],
        );

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload())
            ->assertSessionHasErrors('order_item_id');

        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertDatabaseCount('job_schedules', 0);
    }

    public function test_incompatible_machine_method_and_size_are_rejected(): void
    {
        $this->approveLatestArtwork($this->orderItem);

        // Wrong method
        $dtgMachine = Machine::create([
            'printing_business_id' => $this->ink->id,
            'name' => 'DTG Printer B',
            'status' => Machine::STATUS_ACTIVE,
        ]);
        $dtgMachine->capabilities()->create([
            'method' => 'DTG',
            'max_width' => 300,
            'max_height' => 400,
        ]);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload(['machine_id' => $dtgMachine->id]))
            ->assertSessionHasErrors('machine_id');

        // Right method, too small printable dimensions (item needs 210 x 90 mm)
        $smallPress = Machine::create([
            'printing_business_id' => $this->ink->id,
            'name' => 'Mini Sublimation Press',
            'status' => Machine::STATUS_ACTIVE,
        ]);
        $smallPress->capabilities()->create([
            'method' => 'Sublimation',
            'max_width' => 150,
            'max_height' => 80,
        ]);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload(['machine_id' => $smallPress->id]))
            ->assertSessionHasErrors('machine_id');

        $this->assertDatabaseCount('production_jobs', 0);
    }

    public function test_maintenance_downtime_overlap_is_rejected(): void
    {
        $this->approveLatestArtwork($this->orderItem);

        $this->mugPress->downtimes()->create([
            'reason' => 'Heat element calibration',
            'starts_at' => '2026-12-22 10:00:00',
            'ends_at' => '2026-12-22 12:00:00',
        ]);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                'starts_at' => '2026-12-22 11:00:00',
                'ends_at' => '2026-12-22 13:00:00',
            ]))
            ->assertSessionHasErrors('starts_at');

        $this->assertDatabaseCount('production_jobs', 0);
    }

    public function test_overlapping_machine_time_conflict_is_blocked_and_non_overlapping_slot_succeeds(): void
    {
        $this->approveLatestArtwork($this->orderItem);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                'starts_at' => '2026-12-23 09:00:00',
                'ends_at' => '2026-12-23 11:00:00',
                'assigned_user_id' => $this->inkProduction->id,
            ]))
            ->assertRedirect(route('scheduling.index'));

        $this->assertDatabaseCount('production_jobs', 1);
        $this->assertDatabaseCount('job_schedules', 1);

        // Overlapping slot on same machine is rejected
        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                'starts_at' => '2026-12-23 10:30:00',
                'ends_at' => '2026-12-23 12:30:00',
            ]))
            ->assertSessionHasErrors('starts_at');

        $this->assertDatabaseCount('production_jobs', 1);

        // Adjacent non-overlapping slot succeeds (half-open interval [11:00, 13:00))
        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                'starts_at' => '2026-12-23 11:00:00',
                'ends_at' => '2026-12-23 13:00:00',
            ]))
            ->assertRedirect(route('scheduling.index'));

        $this->assertDatabaseCount('production_jobs', 2);
        $this->assertSame(0, JobSchedule::where('machine_id', $this->mugPress->id)->count() === 2 ? 0 : 1);
    }

    public function test_same_method_on_another_product_cannot_be_scheduled(): void
    {
        $this->approveLatestArtwork($this->orderItem);
        $other = $this->orderItem->variant->product->replicate();
        $other->sku = 'MUG-02';
        $other->save();
        $this->sublimationWorkflow->update(['product_id' => $other->id]);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload())
            ->assertSessionHasErrors('workflow_template_id');
        $this->assertDatabaseCount('production_jobs', 0);
    }

    public function test_partial_job_reserves_variant_minimum_without_manual_entry(): void
    {
        $this->approveLatestArtwork($this->orderItem);
        $this->orderItem->variant->materialRequirements()->create([
            'material_id' => $this->blankMugs->id,
            'quantity_per_unit' => 2,
        ]);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload(['quantity' => 8]))
            ->assertRedirect(route('scheduling.index'));

        $this->assertEquals(16, MaterialReservation::sole()->quantity);
    }

    public function test_insufficient_material_blocks_job_and_cancellation_releases_reservation(): void
    {
        $this->approveLatestArtwork($this->orderItem);

        // Request 50 mugs when only 30 are available -> rolls back job & schedule
        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                'materials' => [
                    ['material_id' => $this->blankMugs->id, 'quantity' => 50],
                ],
            ]))
            ->assertSessionHasErrors('quantity');

        $this->assertDatabaseCount('production_jobs', 0);
        $this->assertDatabaseCount('job_schedules', 0);
        $this->assertDatabaseCount('material_reservations', 0);

        // Request 24 mugs -> succeeds and reserves stock
        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                'materials' => [
                    ['material_id' => $this->blankMugs->id, 'quantity' => 24],
                ],
            ]))
            ->assertRedirect(route('scheduling.index'));

        $job = ProductionJob::sole();
        $this->assertSame(ProductionJob::STATE_SCHEDULED, $job->state);
        $this->assertSame(6.0, $this->blankMugs->fresh()->availableQuantity());

        // Advance to in_progress, then cancel -> releases reservation back to 30
        $this->actingAs($this->inkProduction)
            ->patch(route('scheduling.jobs.advance', $job), ['state' => ProductionJob::STATE_IN_PROGRESS])
            ->assertRedirect(route('scheduling.index'));
        $this->assertSame(ProductionJob::STATE_IN_PROGRESS, $job->fresh()->state);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.cancel', $job))
            ->assertRedirect(route('scheduling.index'));

        $this->assertSame(ProductionJob::STATE_CANCELLED, $job->fresh()->state);
        $this->assertSame(MaterialReservation::STATUS_RELEASED, MaterialReservation::sole()->status);
        $this->assertSame(30.0, $this->blankMugs->fresh()->availableQuantity());
    }

    public function test_due_date_check_blocks_late_schedule_unless_overridden(): void
    {
        $this->approveLatestArtwork($this->orderItem);

        // Order due date is 2026-12-30 18:00:00
        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                'starts_at' => '2026-12-30 17:00:00',
                'ends_at' => '2026-12-30 19:00:00',
            ]))
            ->assertSessionHasErrors('ends_at');

        $this->assertDatabaseCount('production_jobs', 0);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                'starts_at' => '2026-12-30 17:00:00',
                'ends_at' => '2026-12-30 19:00:00',
                'allow_late' => '1',
            ]))
            ->assertRedirect(route('scheduling.index'));

        $this->assertDatabaseCount('production_jobs', 1);
    }

    public function test_cross_business_staff_and_customers_receive_403(): void
    {
        $this->approveLatestArtwork($this->orderItem);

        $this->actingAs($this->inkProduction)
            ->post(route('scheduling.jobs.store'), $this->schedulePayload())
            ->assertRedirect();

        $job = ProductionJob::sole();
        $this->flushSession();

        // Threadline staff cannot access or modify Ink & Clay's job or schedule Ink & Clay's order item
        foreach ([$this->threadProduction, $this->threadAdmin] as $staff) {
            $this->actingAs($staff)
                ->get(route('scheduling.index'))
                ->assertOk()
                ->assertDontSee('Sublimation Press A');

            $this->actingAs($staff)
                ->post(route('scheduling.jobs.store'), $this->schedulePayload([
                    'starts_at' => '2026-12-24 09:00:00',
                    'ends_at' => '2026-12-24 11:00:00',
                ]))
                ->assertForbidden();

            $this->actingAs($staff)
                ->patch(route('scheduling.jobs.advance', $job), ['state' => ProductionJob::STATE_IN_PROGRESS])
                ->assertForbidden();

            $this->actingAs($staff)
                ->post(route('scheduling.jobs.cancel', $job))
                ->assertForbidden();
        }

        // Customers and prepress designers cannot access scheduling board or actions
        foreach ([$this->customer, $this->inkDesigner] as $user) {
            $this->actingAs($user)
                ->get(route('scheduling.index'))
                ->assertForbidden();

            $this->actingAs($user)
                ->post(route('scheduling.jobs.store'), $this->schedulePayload())
                ->assertForbidden();
        }
    }

    private function approveLatestArtwork(OrderItem $item): ArtworkVersion
    {
        $version = ArtworkVersion::createRevision(
            snapshotPath: 'artwork/approved.png',
            orderItem: $item,
            uploader: $this->customer,
            originalName: 'approved.png',
            mimeType: 'image/png',
            fileSize: 2048,
        );

        ArtworkCheck::recordForVersion(
            version: $version,
            reviewer: $this->inkDesigner,
            result: ArtworkCheck::RESULT_PASSED,
            findings: ['file_type' => ['status' => 'pass', 'message' => 'OK']],
        );

        $proof = ProofApproval::create([
            'artwork_version_id' => $version->id,
            'order_item_id' => $item->id,
            'sent_by_user_id' => $this->inkDesigner->id,
            'decision' => ProofApproval::DECISION_PENDING,
            'sent_at' => now(),
        ]);
        $proof->approve($this->customer, 'Approved for press');

        return $version;
    }

    private function makeStaff(string $email, PrintingBusiness $business, string $role): User
    {
        $user = new User([
            'name' => ucfirst(strtok($email, '@')),
            'email' => $email,
            'password' => 'local-test-password',
            'role' => $role,
        ]);
        $user->managedBusiness()->associate($business);
        $user->save();

        return $user;
    }

    private function schedulePayload(array $overrides = []): array
    {
        return array_replace([
            'order_item_id' => $this->orderItem->id,
            'workflow_template_id' => $this->sublimationWorkflow->id,
            'machine_id' => $this->mugPress->id,
            'quantity' => 24,
            'starts_at' => '2026-12-22 09:00:00',
            'ends_at' => '2026-12-22 11:00:00',
        ], $overrides);
    }
}
