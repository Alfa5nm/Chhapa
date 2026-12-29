<?php

namespace Tests\Workflows;

use App\Models\ArtworkCheck;
use App\Models\ArtworkVersion;
use App\Models\DesignProject;
use App\Models\Material;
use App\Models\MaterialRequirement;
use App\Models\Order;
use App\Models\OrderChange;
use App\Models\OrderItem;
use App\Models\PrintingBusiness;
use App\Models\ProductVariant;
use App\Models\ProductionJob;
use App\Models\ProofApproval;
use App\Models\User;
use App\Models\WorkflowTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class OrderAndChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;
    private PrintingBusiness $thread;
    private User $customer;
    private User $otherCustomer;
    private User $inkSales;
    private User $inkAdmin;
    private User $inkDesigner;
    private User $threadAdmin;
    private ProductVariant $mugVariant;
    private ProductVariant $posterVariant;
    private ProductVariant $draftPosterVariant;
    private ProductVariant $teeVariant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ink = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $this->thread = PrintingBusiness::create(['name' => 'Threadline', 'slug' => 'threadline']);

        $this->customer = $this->makeUser('customer@example.test', null, User::ROLE_CUSTOMER);
        $this->otherCustomer = $this->makeUser('other@example.test', null, User::ROLE_CUSTOMER);
        $this->inkSales = $this->makeUser('sales@example.test', $this->ink, User::ROLE_SALES_STAFF);
        $this->inkAdmin = $this->makeUser('ink@example.test', $this->ink, User::ROLE_BUSINESS_ADMIN);
        $this->inkDesigner = $this->makeUser('designer@example.test', $this->ink, User::ROLE_DESIGNER_PREPRESS);
        $this->threadAdmin = $this->makeUser('thread@example.test', $this->thread, User::ROLE_BUSINESS_ADMIN);

        $mug = $this->ink->products()->create([
            'name' => 'Ceramic mug',
            'category' => 'Mug',
            'description' => 'Wrap mug',
            'sku' => 'MUG-01',
            'status' => 'published',
        ]);
        $this->mugVariant = $mug->variants()->create([
            'size' => '11 oz',
            'material' => 'Ceramic',
            'finish' => 'Gloss',
            'method' => 'Sublimation',
            'min_quantity' => 12,
            'max_quantity' => 500,
            'printable_area' => '210 × 90 mm',
            'unit_price' => '280.00',
        ]);

        $poster = $this->ink->products()->create([
            'name' => 'Exhibition poster',
            'category' => 'Poster',
            'description' => 'Matte poster',
            'sku' => 'POSTER-01',
            'status' => 'published',
        ]);
        $this->posterVariant = $poster->variants()->create([
            'size' => 'A3',
            'material' => 'Cardstock',
            'finish' => 'Matte',
            'method' => 'Digital printing',
            'min_quantity' => 10,
            'max_quantity' => 1000,
            'printable_area' => '287 × 410 mm',
            'unit_price' => '85.00',
        ]);

        $draftPoster = $this->ink->products()->create([
            'name' => 'Draft poster',
            'category' => 'Poster',
            'description' => 'Unpublished draft',
            'sku' => 'POSTER-DRAFT',
            'status' => 'draft',
        ]);
        $this->draftPosterVariant = $draftPoster->variants()->create([
            'size' => 'A2',
            'material' => 'Photo paper',
            'finish' => 'Gloss',
            'method' => 'Digital printing',
            'min_quantity' => 1,
            'max_quantity' => 50,
            'printable_area' => '410 × 584 mm',
            'unit_price' => null,
        ]);

        $tee = $this->thread->products()->create([
            'name' => 'Event T-shirt',
            'category' => 'T-shirt',
            'description' => 'Cotton tee',
            'sku' => 'TEE-01',
            'status' => 'published',
        ]);
        $this->teeVariant = $tee->variants()->create([
            'size' => 'M',
            'material' => 'Cotton',
            'finish' => 'Standard',
            'method' => 'Screen printing',
            'min_quantity' => 25,
            'max_quantity' => 1000,
            'printable_area' => '280 × 350 mm',
            'unit_price' => '390.00',
        ]);
    }

    public function test_customer_can_submit_mixed_mug_and_poster_order_preserving_item_specs(): void
    {
        $project = new DesignProject(['title' => 'Club Mug Design', 'width' => 210, 'height' => 90]);
        $project->owner()->associate($this->customer);
        $project->variant()->associate($this->mugVariant);
        $project->save();

        $version = ArtworkVersion::createRevision(
            snapshotPath: 'artwork/versions/club-mug-v1.png',
            project: $project,
            uploader: $this->customer,
            originalName: 'club-mug.png',
            mimeType: 'image/png',
            fileSize: 2048,
        );

        $area = $this->mugVariant->productTemplate()->create(['product_type' => 'mug'])
            ->printableArea()->create(['surface_name' => 'Wrap', 'width' => 210, 'height' => 90]);
        $placement = $version->mockupConfigurations()->create([
            'printable_area_id' => $area->id, 'x' => 105, 'y' => 45, 'scale' => 0.5,
            'rotation' => 0, 'print_width' => 105, 'print_height' => 45,
        ]);

        $mugDue = now()->addDays(5)->format('Y-m-d');
        $posterDue = now()->addDays(8)->format('Y-m-d');

        $this->actingAs($this->customer)
            ->get(route('orders.create'))
            ->assertOk()
            ->assertSee('Custom order builder');

        $response = $this->actingAs($this->customer)
            ->post(route('orders.store'), [
                'printing_business_id' => $this->ink->id,
                'due_date' => $posterDue,
                'notes' => 'Pack mugs individually.',
                'items' => [
                    [
                        'product_variant_id' => $this->mugVariant->id,
                        'quantity' => 24,
                        'due_date' => $mugDue,
                        'design_project_id' => $project->id,
                        'artwork_version_id' => $version->id,
                        'specifications' => 'Full wrap gloss',
                    ],
                    [
                        'product_variant_id' => $this->posterVariant->id,
                        'quantity' => 50,
                        'due_date' => $posterDue,
                        'specifications' => 'Rolled in tubes',
                    ],
                ],
            ]);

        $order = Order::with('items')->sole();
        $response->assertRedirect(route('orders.show', $order));

        $this->assertSame(Order::STATUS_SUBMITTED, $order->status);
        $this->assertNotNull($order->submitted_at);
        $this->assertCount(2, $order->items);

        $mugItem = $order->items[0];
        $posterItem = $order->items[1];

        $this->assertSame(24, $mugItem->quantity);
        $this->assertSame(280.0, $mugItem->unit_price_snapshot);
        $this->assertSame($project->id, $mugItem->design_project_id);
        $this->assertSame($version->id, $mugItem->artwork_version_id);
        $review = $mugItem->latestArtworkVersion()->firstOrFail();
        $this->assertSame($version->snapshot_path, $review->snapshot_path);
        $this->assertNotSame($version->id, $review->id);
        $this->assertNull($version->fresh()->order_item_id);
        $this->assertSame(105.0, $review->placementFor($area)->print_width);
        $placement->update(['print_width' => 130]);
        $this->assertSame(105.0, $review->fresh()->placementFor($area)->print_width);
        $this->actingAs($this->inkDesigner)->get(route('mockups.show', $review))->assertOk();
        $this->actingAs($this->threadAdmin)->get(route('mockups.show', $review))->assertForbidden();
        $this->actingAs($this->customer);
        $this->assertSame('Full wrap gloss', $mugItem->specifications);
        $this->assertSame($mugDue, $mugItem->due_date->format('Y-m-d'));

        $this->assertSame(50, $posterItem->quantity);
        $this->assertSame(85.0, $posterItem->unit_price_snapshot);
        $this->assertSame('Rolled in tubes', $posterItem->specifications);
        $this->assertSame(round(24 * 280 + 50 * 85, 2), $order->indicativeTotal());

        $this->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Full wrap gloss')
            ->assertSee('Rolled in tubes')
            ->assertSee('Club Mug Design');
    }

    public function test_invalid_quantities_draft_variants_and_cross_business_items_are_rejected(): void
    {
        // Quantity below min_quantity (12)
        $this->actingAs($this->customer)
            ->post(route('orders.store'), [
                'printing_business_id' => $this->ink->id,
                'items' => [
                    ['product_variant_id' => $this->mugVariant->id, 'quantity' => 5],
                ],
            ])
            ->assertSessionHasErrors('items.0.quantity');

        // Cross-business variant in the same order
        $this->actingAs($this->customer)
            ->post(route('orders.store'), [
                'printing_business_id' => $this->ink->id,
                'items' => [
                    ['product_variant_id' => $this->mugVariant->id, 'quantity' => 24],
                    ['product_variant_id' => $this->teeVariant->id, 'quantity' => 30],
                ],
            ])
            ->assertSessionHasErrors('items.1.product_variant_id');

        // Unpublished draft variant
        $this->actingAs($this->customer)
            ->post(route('orders.store'), [
                'printing_business_id' => $this->ink->id,
                'items' => [
                    ['product_variant_id' => $this->draftPosterVariant->id, 'quantity' => 5],
                ],
            ])
            ->assertSessionHasErrors('items.0.product_variant_id');

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_pending_change_does_not_mutate_order_until_sales_staff_approves_atomically(): void
    {
        $order = new Order(['status' => Order::STATUS_APPROVED, 'due_date' => now()->addDays(7)]);
        $order->customer()->associate($this->customer);
        $order->business()->associate($this->ink);
        $order->save();

        $item = $order->items()->create([
            'product_variant_id' => $this->mugVariant->id,
            'quantity' => 24,
            'unit_price_snapshot' => 280.00,
            'specifications' => 'Initial specs',
            'due_date' => now()->addDays(6),
        ]);

        // Add material requirement + linked production job + active proof on v1
        $blank = $this->ink->materials()->create(['name' => 'Mug Blank', 'unit' => 'pcs']);
        MaterialRequirement::create([
            'product_variant_id' => $this->mugVariant->id,
            'material_id' => $blank->id,
            'quantity_per_unit' => 1.0,
        ]);

        $template = $this->ink->workflowTemplates()->create([
            'product_id' => $this->mugVariant->product_id,
            'name' => 'Mug Sublimation',
            'printing_method' => 'Sublimation',
        ]);
        $job = ProductionJob::create([
            'printing_business_id' => $this->ink->id,
            'order_item_id' => $item->id,
            'workflow_template_id' => $template->id,
            'quantity' => 24,
            'state' => ProductionJob::STATE_PENDING,
        ]);

        $v1 = ArtworkVersion::createRevision('artwork/v1.png', orderItem: $item, uploader: $this->customer, originalName: 'v1.png', mimeType: 'image/png', fileSize: 500);
        $v2 = ArtworkVersion::createRevision('artwork/v2.png', orderItem: $item, uploader: $this->customer, originalName: 'v2.png', mimeType: 'image/png', fileSize: 600);
        $item->update(['artwork_version_id' => $v1->id]);

        ArtworkCheck::create([
            'artwork_version_id' => $v1->id,
            'user_id' => $this->inkDesigner->id,
            'dimension_status' => 'pass',
            'file_type_status' => 'pass',
            'printable_area_status' => 'pass',
            'resolution_status' => 'pass',
            'color_status' => 'pass',
            'result' => ArtworkCheck::RESULT_PASSED,
        ]);
        $proofV1 = ProofApproval::create([
            'artwork_version_id' => $v1->id,
            'order_item_id' => $item->id,
            'user_id' => $this->customer->id,
            'sent_by_user_id' => $this->inkDesigner->id,
            'decision' => ProofApproval::DECISION_APPROVED,
            'sent_at' => now(),
            'approved_at' => now(),
        ]);

        $newDue = now()->addDays(10)->format('Y-m-d');

        // Customer submits a change request -> order & job must remain UNCHANGED while pending
        $this->actingAs($this->customer)
            ->post(route('orders.changes.store', $order), [
                'order_item_id' => $item->id,
                'quantity' => 48,
                'due_date' => $newDue,
                'artwork_version_id' => $v2->id,
                'reason' => 'Double order and swap to v2 artwork',
            ])
            ->assertRedirect(route('orders.changes.index', $order));

        $change = OrderChange::sole();
        $this->assertSame(OrderChange::DECISION_PENDING, $change->decision);
        $this->assertSame(24, $item->fresh()->quantity);
        $this->assertSame(24, $job->fresh()->quantity);
        $this->assertSame($v1->id, $item->fresh()->artwork_version_id);
        $this->assertNull($proofV1->fresh()->invalidated_at);
        $this->assertStringContainsString('invalidated', (string) ($change->impact_summary['proof'] ?? ''));
        $this->assertStringContainsString('+24', (string) ($change->impact_summary['stock'] ?? ''));

        // Sales staff approves -> quantity, deadline, artwork, proof invalidation, and job update apply atomically
        $this->actingAs($this->inkSales)
            ->post(route('order-changes.decide', $change), [
                'decision' => OrderChange::DECISION_APPROVED,
                'decision_notes' => 'Approved for larger run',
            ])
            ->assertRedirect(route('orders.changes.index', $order));

        $change->refresh();
        $item->refresh();
        $job->refresh();
        $proofV1->refresh();

        $this->assertSame(OrderChange::DECISION_APPROVED, $change->decision);
        $this->assertSame($this->inkSales->id, $change->reviewed_by_id);
        $this->assertNotNull($change->reviewed_at);
        $this->assertSame(48, $item->quantity);
        $this->assertSame(48, $job->quantity);
        $this->assertSame($newDue, $item->due_date->format('Y-m-d'));
        $this->assertSame($v2->id, $item->artwork_version_id);
        $this->assertNotNull($proofV1->invalidated_at);

        // Staff queue page works for sales_staff
        $this->actingAs($this->inkSales)
            ->get(route('order-changes.index'))
            ->assertOk()
            ->assertSee('Double order and swap to v2 artwork');
    }

    public function test_rejection_leaves_order_unchanged_and_unauthorized_approvals_return_403(): void
    {
        $order = new Order(['status' => Order::STATUS_SUBMITTED]);
        $order->customer()->associate($this->customer);
        $order->business()->associate($this->ink);
        $order->save();

        $item = $order->items()->create([
            'product_variant_id' => $this->mugVariant->id,
            'quantity' => 24,
            'unit_price_snapshot' => 280.00,
        ]);

        $change = $order->requestChange($this->customer, [
            'quantity' => 100,
            'reason' => 'Urgent increase',
        ], $item);

        // Customer cannot approve or reject their own change request (403)
        $this->actingAs($this->customer)
            ->post(route('order-changes.decide', $change), ['decision' => OrderChange::DECISION_APPROVED])
            ->assertForbidden();

        // Prepress designer cannot approve/reject commercial order changes or view change queue (403)
        $this->actingAs($this->inkDesigner)
            ->post(route('order-changes.decide', $change), ['decision' => OrderChange::DECISION_APPROVED])
            ->assertForbidden();
        $this->actingAs($this->inkDesigner)
            ->get(route('order-changes.index'))
            ->assertForbidden();

        // Other customer and cross-business Threadline staff get 403
        $this->actingAs($this->otherCustomer)->get(route('orders.show', $order))->assertForbidden();
        $this->actingAs($this->otherCustomer)->get(route('orders.changes.index', $order))->assertForbidden();
        $this->actingAs($this->threadAdmin)->get(route('orders.show', $order))->assertForbidden();
        $this->actingAs($this->threadAdmin)
            ->post(route('order-changes.decide', $change), ['decision' => OrderChange::DECISION_APPROVED])
            ->assertForbidden();

        // Business admin can reject -> order remains unchanged
        $this->actingAs($this->inkAdmin)
            ->post(route('order-changes.decide', $change), [
                'decision' => OrderChange::DECISION_REJECTED,
                'decision_notes' => 'Cannot accommodate rush quantity',
            ])
            ->assertRedirect(route('orders.changes.index', $order));

        $this->assertSame(OrderChange::DECISION_REJECTED, $change->fresh()->decision);
        $this->assertSame(24, $item->fresh()->quantity);
    }

    public function test_change_request_submission_and_decision_notify_both_ends_and_mark_read(): void
    {
        $order = new Order(['status' => Order::STATUS_SUBMITTED]);
        $order->customer()->associate($this->customer);
        $order->business()->associate($this->ink);
        $order->save();

        $item = $order->items()->create([
            'product_variant_id' => $this->mugVariant->id,
            'quantity' => 24,
            'unit_price_snapshot' => 280.00,
        ]);

        // Customer submits a change request -> sales & business admin receive notifications
        $this->actingAs($this->customer)
            ->post(route('orders.changes.store', $order), [
                'order_item_id' => $item->id,
                'quantity' => 48,
                'reason' => 'Need extra mugs for VIPs',
            ])
            ->assertRedirect();

        $this->assertSame(1, $this->inkSales->unreadNotifications()->count());
        $this->assertSame(1, $this->inkAdmin->unreadNotifications()->count());
        $this->assertSame(0, $this->customer->unreadNotifications()->count());

        $change = OrderChange::sole();

        // Salesman approves -> BOTH customer end and business staff end receive decision notifications
        $this->actingAs($this->inkSales)
            ->post(route('order-changes.decide', $change), [
                'decision' => OrderChange::DECISION_APPROVED,
                'decision_notes' => 'Stock confirmed for 48 units',
            ])
            ->assertRedirect();

        $this->assertSame(1, $this->customer->fresh()->unreadNotifications()->count());
        $this->assertSame(2, $this->inkSales->fresh()->unreadNotifications()->count());
        $this->assertSame(2, $this->inkAdmin->fresh()->unreadNotifications()->count());

        $this->actingAs($this->customer)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('approved')
            ->assertSee('Stock confirmed for 48 units');

        $customerNotification = $this->customer->unreadNotifications()->firstOrFail();
        $this->actingAs($this->customer)
            ->post(route('notifications.read', $customerNotification->id))
            ->assertRedirect();

        $this->assertSame(0, $this->customer->fresh()->unreadNotifications()->count());
    }

    public function test_custom_order_builder_supports_bulk_orders_spec_options_and_hides_design_project(): void
    {
        $this->actingAs($this->customer)
            ->get(route('orders.create'))
            ->assertOk()
            ->assertSee('Bulk / Business Owner Order')
            ->assertSee('Price for quantity')
            ->assertSee('Full wrap / full bleed')
            ->assertDontSee('Design project (optional)');

        // Regular order exceeding max_quantity (500) is blocked
        $this->actingAs($this->customer)
            ->post(route('orders.store'), [
                'printing_business_id' => $this->ink->id,
                'items' => [
                    [
                        'product_variant_id' => $this->mugVariant->id,
                        'quantity' => 2500,
                        'specifications' => 'Full wrap / full bleed, Individual gift box',
                    ],
                ],
            ])
            ->assertSessionHasErrors('items.0.quantity');

        // Bulk order allows boosted wholesale quantities and stores is_bulk=true
        $this->actingAs($this->customer)
            ->post(route('orders.store'), [
                'printing_business_id' => $this->ink->id,
                'is_bulk_order' => '1',
                'items' => [
                    [
                        'product_variant_id' => $this->mugVariant->id,
                        'quantity' => 2500,
                        'specifications' => 'Full wrap / full bleed, Individual gift box',
                    ],
                ],
            ])
            ->assertRedirect();

        $order = Order::with('items')->sole();
        $this->assertTrue($order->is_bulk);
        $this->assertSame(2500, $order->items[0]->quantity);
        $this->assertSame('Full wrap / full bleed, Individual gift box', $order->items[0]->specifications);

        $this->actingAs($this->customer)
            ->get(route('orders.show', $order))
            ->assertOk()
            ->assertSee('Bulk / Business Owner Order');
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
