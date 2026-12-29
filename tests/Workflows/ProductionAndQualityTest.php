<?php

namespace Tests\Workflows;

use App\Models\ArtworkCheck;
use App\Models\ArtworkVersion;
use App\Models\InventoryMovement;
use App\Models\JobProgress;
use App\Models\Machine;
use App\Models\Material;
use App\Models\MaterialReservation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintingBusiness;
use App\Models\ProductionJob;
use App\Models\ProductVariant;
use App\Models\ProofApproval;
use App\Models\QualityCheck;
use App\Models\ReprintJob;
use App\Models\User;
use App\Models\WorkflowStep;
use App\Models\WorkflowTemplate;
use App\Services\InventoryService;
use App\Services\SchedulingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class ProductionAndQualityTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;
    private PrintingBusiness $thread;
    private User $inkAdmin;
    private User $inkProduction;
    private User $inkQc;
    private User $threadQc;
    private User $customer;
    private Order $order;
    private OrderItem $orderItem;
    private ProductVariant $variant;
    private WorkflowTemplate $template;
    private WorkflowStep $stepPrint;
    private WorkflowStep $stepCure;
    private WorkflowStep $stepOptionalPack;
    private Machine $machine;
    private Material $mugBlank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ink = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $this->thread = PrintingBusiness::create(['name' => 'Threadline', 'slug' => 'threadline']);

        $this->inkAdmin = $this->makeUser('admin@ink.test', $this->ink, User::ROLE_BUSINESS_ADMIN);
        $this->inkProduction = $this->makeUser('prod@ink.test', $this->ink, User::ROLE_PRODUCTION_STAFF);
        $this->inkQc = $this->makeUser('qc@ink.test', $this->ink, User::ROLE_QUALITY_FULFILLMENT);
        $this->threadQc = $this->makeUser('qc@thread.test', $this->thread, User::ROLE_QUALITY_FULFILLMENT);
        $this->customer = $this->makeUser('cust@example.test', null, User::ROLE_CUSTOMER);

        $designer = $this->makeUser('designer@ink.test', $this->ink, User::ROLE_DESIGNER_PREPRESS);
        $inventory = $this->makeUser('inv@ink.test', $this->ink, User::ROLE_INVENTORY_STAFF);

        $product = $this->ink->products()->create([
            'name' => 'Ceramic mug',
            'category' => 'Mug',
            'description' => 'Wrap mug',
            'sku' => 'MUG-01',
            'status' => 'published',
        ]);
        $this->variant = $product->variants()->create([
            'size' => '11 oz',
            'material' => 'Ceramic',
            'finish' => 'Gloss',
            'method' => 'Sublimation',
            'min_quantity' => 12,
            'max_quantity' => 500,
            'printable_area' => '210 × 90 mm',
            'unit_price' => '280.00',
        ]);

        $this->order = new Order(['status' => Order::STATUS_SUBMITTED]);
        $this->order->customer()->associate($this->customer);
        $this->order->business()->associate($this->ink);
        $this->order->save();

        $this->orderItem = $this->order->items()->create([
            'product_variant_id' => $this->variant->id,
            'quantity' => 24,
        ]);

        $version = ArtworkVersion::create([
            'order_item_id' => $this->orderItem->id,
            'user_id' => $this->customer->id,
            'version' => 1,
            'snapshot_path' => 'artwork/v1.png',
            'original_name' => 'v1.png',
            'mime_type' => 'image/png',
            'file_size' => 1024,
        ]);
        ArtworkCheck::create([
            'artwork_version_id' => $version->id,
            'user_id' => $designer->id,
            'result' => ArtworkCheck::RESULT_PASSED,
            'findings' => [
                ArtworkCheck::CHECK_DIMENSIONS => ['status' => ArtworkCheck::CHECK_STATUS_PASS, 'message' => 'OK'],
            ],
            'notes' => 'Ready for print',
        ]);
        ProofApproval::create([
            'artwork_version_id' => $version->id,
            'order_item_id' => $this->orderItem->id,
            'user_id' => $this->customer->id,
            'sent_by_user_id' => $designer->id,
            'decision' => ProofApproval::DECISION_APPROVED,
            'sent_at' => now(),
            'approved_at' => now(),
        ]);

        $this->template = WorkflowTemplate::create([
            'printing_business_id' => $this->ink->id,
            'product_id' => $product->id,
            'name' => 'Mug Sublimation Workflow',
            'printing_method' => 'Sublimation',
            'is_active' => true,
        ]);
        $this->stepPrint = $this->template->steps()->create(['position' => 1, 'name' => 'Print transfer', 'required' => true]);
        $this->stepCure = $this->template->steps()->create(['position' => 2, 'name' => 'Heat press cure', 'required' => true]);
        $this->stepOptionalPack = $this->template->steps()->create(['position' => 3, 'name' => 'Gift wrap', 'required' => false]);

        $this->machine = $this->ink->machines()->create(['name' => 'Mug Press A', 'status' => Machine::STATUS_ACTIVE]);
        $this->machine->capabilities()->create(['method' => 'Sublimation', 'max_width' => 250, 'max_height' => 150]);

        $this->mugBlank = $this->ink->materials()->create(['name' => '11 oz Mug Blank', 'unit' => 'pcs']);
        app(InventoryService::class)->postMovement($this->mugBlank, $inventory, InventoryMovement::TYPE_RECEIPT, 50, 'Opening stock');
    }

    public function test_job_cannot_complete_before_required_steps_finish_and_steps_enforce_order(): void
    {
        $job = $this->scheduleMainJob();

        // Trying to skip step 1 and complete step 2 first fails
        $this->actingAs($this->inkProduction)
            ->post(route('production.progress.store', $job), [
                'workflow_step_id' => $this->stepCure->id,
                'state' => JobProgress::STATE_COMPLETED,
                'completed_quantity' => 24,
            ])
            ->assertSessionHasErrors('workflow_step_id');

        // Trying to mark job complete before required steps finish fails
        $this->patch(route('scheduling.jobs.advance', $job), ['state' => ProductionJob::STATE_IN_PROGRESS])->assertRedirect();
        $this->patch(route('scheduling.jobs.advance', $job), ['state' => ProductionJob::STATE_COMPLETED])
            ->assertSessionHasErrors('state');
        $this->assertSame(ProductionJob::STATE_IN_PROGRESS, $job->fresh()->state);

        // Complete both required steps in order (optional step 3 skipped)
        $this->post(route('production.progress.store', $job), [
            'workflow_step_id' => $this->stepPrint->id,
            'state' => JobProgress::STATE_COMPLETED,
            'completed_quantity' => 24,
            'notes' => 'Transfer sheet printed',
        ])->assertRedirect(route('production.index'));

        $this->post(route('production.progress.store', $job), [
            'workflow_step_id' => $this->stepCure->id,
            'state' => JobProgress::STATE_COMPLETED,
            'completed_quantity' => 24,
        ])->assertRedirect(route('production.index'));

        $this->patch(route('scheduling.jobs.advance', $job), ['state' => ProductionJob::STATE_COMPLETED])
            ->assertRedirect(route('scheduling.index'));

        $this->assertSame(ProductionJob::STATE_COMPLETED, $job->fresh()->state);
        $this->assertCount(2, $job->progressRecords);
    }

    public function test_material_consumption_is_recorded_once_per_job(): void
    {
        $job = $this->scheduleMainJob();

        $this->assertSame(50.0, $this->mugBlank->onHandQuantity());
        $this->assertSame(24.0, $this->mugBlank->reservedQuantity());
        $this->assertSame(26.0, $this->mugBlank->availableQuantity());

        $this->actingAs($this->inkProduction)
            ->post(route('production.consume.store', $job), [
                'notes' => 'Sublimation run #1',
            ])
            ->assertRedirect(route('production.index'));

        $this->assertTrue($job->fresh()->hasRecordedConsumption());
        $this->assertSame(26.0, $this->mugBlank->onHandQuantity());
        $this->assertSame(0.0, $this->mugBlank->reservedQuantity());
        $this->assertSame(26.0, $this->mugBlank->availableQuantity());
        $this->assertSame(MaterialReservation::STATUS_CONSUMED, $job->materialReservations()->sole()->status);

        // Second consumption attempt is rejected cleanly without double-deducting stock
        $this->post(route('production.consume.store', $job), [
            'notes' => 'Duplicate attempt',
        ])->assertSessionHasErrors('job');

        $this->assertSame(26.0, $this->mugBlank->onHandQuantity());
    }

    public function test_qc_reject_links_reprint_job_and_blocks_premature_order_completion(): void
    {
        $job = $this->scheduleAndCompleteJob($this->scheduleMainJob());

        // Inspect: 18 accepted, 6 rejected -> creates linked ReprintJob for 6 units
        $this->actingAs($this->inkQc)
            ->post(route('quality.checks.store', $job), [
                'accepted_qty' => 18,
                'rejected_qty' => 6,
                'reprint_reason' => 'Slight smudging near mug handle',
                'notes' => '18 passed inspection',
            ])
            ->assertRedirect(route('quality.index'));

        $check = QualityCheck::sole();
        $reprint = ReprintJob::sole();
        $reprintProductionJob = $reprint->productionJob;

        $this->assertSame(QualityCheck::RESOLUTION_REPRINT_REQUIRED, $check->resolution_state);
        $this->assertSame($job->id, $reprint->original_job_id);
        $this->assertSame(6, $reprintProductionJob->quantity);
        $this->assertSame(ProductionJob::STATE_PENDING, $reprintProductionJob->state);
        $this->assertSame(Order::STATUS_IN_PRODUCTION, $this->order->fresh()->status);
        $this->assertTrue($this->orderItem->hasUnresolvedQualityRejections());
        $this->assertSame(18, $this->orderItem->acceptedProducedQuantity());

        $handover = route('fulfillments.store', $this->order);
        $delivery = ['order_item_id' => $this->orderItem->id, 'method' => 'delivery'];
        $this->post($handover, $delivery + ['quantity' => 19])->assertSessionHasErrors('quantity');
        $this->post($handover, $delivery + ['quantity' => 18])->assertRedirect($handover);

        // Complete the corrective reprint job and pass QC on all 6 reprinted units
        $this->actingAs($this->inkProduction)
            ->post(route('production.progress.store', $reprintProductionJob), [
                'workflow_step_id' => $this->stepPrint->id,
                'state' => JobProgress::STATE_COMPLETED,
                'completed_quantity' => 6,
            ])->assertRedirect();
        $this->post(route('production.progress.store', $reprintProductionJob), [
            'workflow_step_id' => $this->stepCure->id,
            'state' => JobProgress::STATE_COMPLETED,
            'completed_quantity' => 6,
        ])->assertRedirect();
        $this->patch(route('scheduling.jobs.advance', $reprintProductionJob), ['state' => ProductionJob::STATE_COMPLETED])
            ->assertRedirect();

        $this->actingAs($this->inkQc)
            ->post(route('quality.checks.store', $reprintProductionJob), [
                'accepted_qty' => 6,
                'rejected_qty' => 0,
                'notes' => 'Reprint passed',
            ])
            ->assertRedirect(route('quality.index'));

        $this->assertSame(QualityCheck::RESOLUTION_RESOLVED, $check->fresh()->resolution_state);
        $this->assertFalse($this->orderItem->hasUnresolvedQualityRejections());
        $this->assertSame(24, $this->orderItem->acceptedProducedQuantity());
        $this->post($handover, $delivery + ['quantity' => 6])->assertRedirect($handover);
        $this->assertEquals(24, $this->orderItem->fulfillmentLines()->sum('quantity'));
        $this->assertSame(Order::STATUS_COMPLETED, $this->order->fresh()->status);
    }

    public function test_authorized_manager_can_waive_rejection_while_non_managers_and_other_businesses_get_403(): void
    {
        $job = $this->scheduleAndCompleteJob($this->scheduleMainJob());

        $this->actingAs($this->inkQc)
            ->post(route('quality.checks.store', $job), [
                'accepted_qty' => 20,
                'rejected_qty' => 4,
                'reprint_reason' => 'Minor edge speck',
            ])->assertRedirect();

        $check = QualityCheck::sole();
        $reprintJob = ReprintJob::sole()->productionJob;

        // Customer, production staff, and QC inspector cannot waive a rejection; cross-business staff get 403
        $this->actingAs($this->customer)->get(route('production.index'))->assertForbidden();
        $this->actingAs($this->customer)->get(route('quality.index'))->assertForbidden();
        $this->actingAs($this->inkProduction)->post(route('quality.checks.store', $job), ['accepted_qty' => 24, 'rejected_qty' => 0])->assertForbidden();
        $this->actingAs($this->inkQc)->post(route('quality.checks.waive', $check), ['waiver_notes' => 'Self waive'])->assertForbidden();
        $this->actingAs($this->threadQc)->get(route('quality.index'))->assertOk()->assertDontSee('Job #'.$job->id);
        $this->actingAs($this->threadQc)->post(route('quality.checks.store', $job), ['accepted_qty' => 24, 'rejected_qty' => 0])->assertForbidden();

        // Business admin manager waives the rejection cleanly
        $this->actingAs($this->inkAdmin)
            ->post(route('quality.checks.waive', $check), [
                'waiver_notes' => 'Customer accepted 20 units; 4 minor defects waived.',
            ])
            ->assertRedirect(route('quality.index'));

        $this->assertSame(QualityCheck::RESOLUTION_WAIVED, $check->fresh()->resolution_state);
        $this->assertSame($this->inkAdmin->id, $check->fresh()->waived_by_id);
        $this->assertSame(ProductionJob::STATE_CANCELLED, $reprintJob->fresh()->state);
        $this->assertFalse($this->orderItem->hasUnresolvedQualityRejections());
    }

    private function scheduleMainJob(): ProductionJob
    {
        return app(SchedulingService::class)->scheduleOrderItem(
            business: $this->ink,
            actor: $this->inkProduction,
            orderItem: $this->orderItem,
            workflowTemplate: $this->template,
            machine: $this->machine,
            startsAt: now()->addHour(),
            endsAt: now()->addHours(3),
            quantity: 24,
            assignedUser: $this->inkProduction,
            materialRequirements: [['material_id' => $this->mugBlank->id, 'quantity' => 24]],
        );
    }

    private function scheduleAndCompleteJob(ProductionJob $job): ProductionJob
    {
        $this->actingAs($this->inkProduction)
            ->post(route('production.progress.store', $job), [
                'workflow_step_id' => $this->stepPrint->id,
                'state' => JobProgress::STATE_COMPLETED,
                'completed_quantity' => $job->quantity,
            ])->assertRedirect();
        $this->post(route('production.progress.store', $job), [
            'workflow_step_id' => $this->stepCure->id,
            'state' => JobProgress::STATE_COMPLETED,
            'completed_quantity' => $job->quantity,
        ])->assertRedirect();
        $this->patch(route('scheduling.jobs.advance', $job), ['state' => ProductionJob::STATE_COMPLETED])
            ->assertRedirect();

        return $job->fresh();
    }

    private function makeUser(string $email, ?PrintingBusiness $business, string $role): User
    {
        $user = new User(['name' => 'Demo User', 'email' => $email, 'password' => 'local-test-password', 'role' => $role]);
        $user->managedBusiness()->associate($business);
        $user->save();

        return $user;
    }
}
