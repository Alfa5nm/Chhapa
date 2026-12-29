<?php

namespace Tests\Workflows;

use App\Models\ArtworkCheck;
use App\Models\ArtworkVersion;
use App\Models\DesignElement;
use App\Models\DesignFeedback;
use App\Models\DesignProject;
use App\Models\FeedbackComment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintingBusiness;
use App\Models\ProductVariant;
use App\Models\ProofApproval;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ReviewAndProofTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;
    private PrintingBusiness $thread;
    private User $customer;
    private User $otherCustomer;
    private User $inkAdmin;
    private User $inkDesigner;
    private User $threadAdmin;
    private User $threadDesigner;
    private ProductVariant $mugVariant;
    private Order $order;
    private OrderItem $orderItem;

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

        $this->otherCustomer = User::create([
            'name' => 'Other Customer',
            'email' => 'other@example.test',
            'password' => 'local-test-password',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $this->inkAdmin = $this->makeStaff('ink@example.test', $this->ink, User::ROLE_BUSINESS_ADMIN);
        $this->inkDesigner = $this->makeStaff('designer@example.test', $this->ink, User::ROLE_DESIGNER_PREPRESS);
        $this->threadAdmin = $this->makeStaff('thread@example.test', $this->thread, User::ROLE_BUSINESS_ADMIN);
        $this->threadDesigner = $this->makeStaff('thread-designer@example.test', $this->thread, User::ROLE_DESIGNER_PREPRESS);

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

        $this->order = new Order(['status' => Order::STATUS_SUBMITTED]);
        $this->order->customer()->associate($this->customer);
        $this->order->business()->associate($this->ink);
        $this->order->save();

        $this->orderItem = $this->order->items()->create([
            'product_variant_id' => $this->mugVariant->id,
            'quantity' => 24,
            'specifications' => 'Front wrap print',
        ]);
    }

    public function test_order_page_combines_review_and_send_and_waits_for_every_item(): void
    {
        $items = [$this->orderItem, $this->order->items()->create([
            'product_variant_id' => $this->mugVariant->id, 'quantity' => 12,
        ])];
        $page = route('orders.show', $this->order);
        foreach ($items as $index => $item) {
            $this->actingAs($this->customer)->post(route('order-items.artwork.store', [$this->order, $item]), [
                'file' => UploadedFile::fake()->image('print.png', 840, 360), 'from_order' => 1,
            ])->assertRedirect($page);
            $version = $item->artworkVersions()->sole();
            $send = route('order-items.proof.send', [$this->order, $item, $version]);
            $decide = route('order-items.proof.decide', [$this->order, $item, $version]);
            $data = ['review' => 1, 'from_order' => 1];
            $this->postJson($send, $data)->assertForbidden();
            $this->actingAs($this->threadDesigner)->postJson($send, $data)->assertForbidden();
            $this->actingAs($this->inkDesigner)->get($page)->assertOk()->assertSee('Automatic artwork checks');
            $this->post($send, $data)->assertRedirect($page);
            $check = $version->checks()->sole();
            $this->assertCount(5, $check->findings);
            $this->assertSame($this->inkDesigner->id, $check->user_id);
            $this->postJson($send, $data)->assertJsonValidationErrors('proof');
            $approval = ['decision' => 'approved', 'from_order' => 1];
            $this->actingAs($this->otherCustomer)->postJson($decide, $approval)->assertForbidden();
            $this->actingAs($this->customer)->get($page)->assertSee('Approve proof v1');
            $this->post($decide, $approval)->assertRedirect($page);
            $this->postJson($decide, ['decision' => 'rejected'])->assertJsonValidationErrors('decision');
            $this->assertSame($index === 1, $this->order->fresh()->isReadyForProduction());
            $this->assertSame($index === 1 ? Order::STATUS_IN_PRODUCTION : Order::STATUS_SUBMITTED, $this->order->fresh()->status);
        }
    }

    public function test_rejection_requires_revision_and_failed_checks_cannot_be_bypassed(): void
    {
        $version = $this->uploadOrderItemVersion('mug.png', 'First');
        $args = [$this->order, $this->orderItem, $version];
        $this->actingAs($this->inkDesigner)->post(route('order-items.proof.send', $args), ['review' => 1])->assertSessionHasNoErrors();
        $decide = route('order-items.proof.decide', $args);
        $this->actingAs($this->customer)->post($decide, ['decision' => 'rejected'])->assertSessionHasNoErrors();
        $this->postJson($decide, ['decision' => 'approved'])->assertJsonValidationErrors('decision');
        $this->get(route('orders.show', $this->order))->assertSee('Upload revision');

        $args[2] = $this->uploadOrderItemVersion('revision.png', 'Revision');
        $this->actingAs($this->inkDesigner)->post(route('order-items.preflight.store', $args), [
            'result' => 'failed', 'notes' => 'Needs trimming',
        ])->assertSessionHasNoErrors();
        $this->postJson(route('order-items.proof.send', $args), ['review' => 1])->assertJsonValidationErrors('proof');
        $this->assertSame(Order::STATUS_SUBMITTED, $this->order->fresh()->status);
        $this->assertCount(1, $args[2]->checks);
    }

    public function test_review_uses_the_exact_mockup_version_and_blocks_out_of_bounds_saved_placement(): void
    {
        $first = $this->uploadOrderItemVersion('v1.png', 'Initial upload');
        $version = $this->uploadOrderItemVersion('v2.png', 'Revised artwork');
        $area = $this->mugVariant->productTemplate()->create(['product_type' => 'mug'])
            ->printableArea()->create(['surface_name' => 'Wrap', 'width' => 210, 'height' => 90]);

        $version->mockupConfigurations()->create([
            'printable_area_id' => $area->id, 'x' => 105, 'y' => 10, 'scale' => 1, 'rotation' => 45,
        ]);

        $this->actingAs($this->inkDesigner)
            ->get(route('order-items.preflight.show', [$this->order, $this->orderItem, 'version_id' => $first->id]))
            ->assertOk()->assertSee(route('mockups.show', $first));
        $this->get(route('order-items.proof.show', [$this->order, $this->orderItem]))
            ->assertOk()->assertSee(route('mockups.show', $version));

        $this->postJson(route('order-items.preflight.store', [$this->order, $this->orderItem, $version]), [
            'result' => ArtworkCheck::RESULT_PASSED, 'checks' => $this->passingChecksPayload(),
        ])->assertCreated()
            ->assertJsonPath('check.result', ArtworkCheck::RESULT_FAILED)
            ->assertJsonPath('check.findings.printable_area.status', ArtworkCheck::CHECK_STATUS_FAIL);

        $this->actingAs($this->customer)->get(route('mockups.show', $version))
            ->assertOk()->assertSee('Preflight has reviewed this version.')->assertDontSee('Save placement');
        $this->putJson(route('mockups.update', $version), [
            'printable_area_id' => $area->id, 'x' => 105, 'y' => 45, 'scale' => 0.75, 'rotation' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors('placement');
    }

    public function test_failed_preflight_blocks_proof_sending_and_production_release(): void
    {
        $v1 = $this->uploadOrderItemVersion('v1-lowres.png', 'Initial upload');

        // Designer inspects PreflightReviewPage and records a failed check
        $this->actingAs($this->inkDesigner)
            ->get(route('order-items.preflight.show', [$this->order, $this->orderItem]))
            ->assertOk()
            ->assertSee('v1-lowres.png');

        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.preflight.store', [$this->order, $this->orderItem, $v1]), [
                'result' => ArtworkCheck::RESULT_PASSED, // even if passed is submitted, a 'fail' finding forces failed
                'notes' => 'Resolution too low and element clips safe margin.',
                'checks' => [
                    'dimensions' => ['status' => 'pass', 'message' => '210x90 mm'],
                    'file_type' => ['status' => 'pass', 'message' => 'PNG'],
                    'printable_area' => ['status' => 'fail', 'message' => 'Logo clips right edge'],
                    'resolution' => ['status' => 'fail', 'message' => 'Under 150 DPI'],
                    'color_suitability' => ['status' => 'pass', 'message' => 'Hex valid'],
                ],
            ])
            ->assertRedirect(route('order-items.preflight.show', [$this->order, $this->orderItem, 'version_id' => $v1->id]));

        $check = ArtworkCheck::sole();
        $this->assertSame(ArtworkCheck::RESULT_FAILED, $check->result);
        $this->assertTrue($check->isFailed());
        $this->assertTrue($v1->fresh()->hasFailedPreflight());
        $this->assertFalse($this->orderItem->hasApprovedLatestArtwork());

        // Sending proof and releasing to production are both blocked
        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.proof.send', [$this->order, $this->orderItem, $v1]), [
                'proof_notes' => 'Attempt despite fail',
            ])
            ->assertSessionHasErrors('proof');

        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.release', [$this->order, $this->orderItem]))
            ->assertSessionHasErrors('release');

        $this->assertDatabaseCount('proof_approvals', 0);
        $this->assertSame(Order::STATUS_SUBMITTED, $this->order->fresh()->status);
    }

    public function test_approving_v2_does_not_authorize_newly_uploaded_v3(): void
    {
        $this->uploadOrderItemVersion('v1-draft.png', 'First draft');
        $v2 = $this->uploadOrderItemVersion('v2-clean.png', 'Fixed layout');

        // Pass preflight on v2
        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.preflight.store', [$this->order, $this->orderItem, $v2]), [
                'result' => ArtworkCheck::RESULT_PASSED,
                'notes' => 'All 5 checks passed',
                'checks' => $this->passingChecksPayload(),
            ])
            ->assertRedirect();

        // Send proof for v2
        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.proof.send', [$this->order, $this->orderItem, $v2]), [
                'proof_notes' => 'Ready for customer sign-off',
            ])
            ->assertRedirect(route('order-items.proof.show', [$this->order, $this->orderItem]));

        // Customer approves v2
        $this->actingAs($this->customer)
            ->post(route('order-items.proof.decide', [$this->order, $this->orderItem, $v2]), [
                'decision' => ProofApproval::DECISION_APPROVED,
                'customer_notes' => 'Looks great for v2',
            ])
            ->assertRedirect(route('order-items.proof.show', [$this->order, $this->orderItem]));

        $v2Proof = ProofApproval::where('artwork_version_id', $v2->id)
            ->where('order_item_id', $this->orderItem->id)
            ->firstOrFail();

        $this->assertTrue($v2Proof->isApproved());
        $this->assertNotNull($v2Proof->approved_at);
        $this->assertTrue($this->orderItem->fresh()->hasApprovedLatestArtwork());

        // Uploading v3 invalidates v2 approval and removes production authorization
        $v3 = $this->uploadOrderItemVersion('v3-revision.png', 'Updated sponsor logo');

        $this->assertTrue($v2Proof->fresh()->isInvalidated());
        $this->assertFalse($this->orderItem->fresh()->hasApprovedLatestArtwork());
        $this->assertSame(Order::STATUS_SUBMITTED, $this->order->fresh()->status);

        // Attempting to release to production or approve superseded v2 must be blocked
        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.release', [$this->order, $this->orderItem]))
            ->assertSessionHasErrors('release');

        $this->actingAs($this->customer)
            ->post(route('order-items.proof.decide', [$this->order, $this->orderItem, $v2]), [
                'decision' => ProofApproval::DECISION_APPROVED,
            ])
            ->assertSessionHasErrors('decision');

        // Passing preflight, sending proof, and approving v3 authorizes production release
        $this->actingAs($this->inkAdmin)
            ->post(route('order-items.preflight.store', [$this->order, $this->orderItem, $v3]), [
                'result' => ArtworkCheck::RESULT_PASSED,
                'checks' => $this->passingChecksPayload(),
            ])
            ->assertRedirect();

        $this->actingAs($this->inkAdmin)
            ->post(route('order-items.proof.send', [$this->order, $this->orderItem, $v3]))
            ->assertRedirect();

        $this->actingAs($this->customer)
            ->post(route('order-items.proof.decide', [$this->order, $this->orderItem, $v3]), [
                'decision' => ProofApproval::DECISION_APPROVED,
            ])
            ->assertRedirect();

        $this->assertTrue($this->orderItem->fresh()->hasApprovedLatestArtwork());

        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.release', [$this->order, $this->orderItem]))
            ->assertRedirect();

        $this->assertSame(Order::STATUS_IN_PRODUCTION, $this->order->fresh()->status);
    }

    public function test_feedback_comments_stay_anchored_to_original_version_and_detect_layout_warnings(): void
    {
        $project = new DesignProject([
            'title' => 'Out-of-bounds Mug',
            'width' => 210.0,
            'height' => 90.0,
        ]);
        $project->owner()->associate($this->customer);
        $project->variant()->associate($this->mugVariant);
        $project->save();

        $project->elements()->create([
            'kind' => DesignElement::KIND_TEXT,
            'x' => 195.0,
            'y' => 75.0,
            'width' => 40.0, // extends past 210 mm printable bound
            'height' => 25.0, // extends past 90 mm printable bound
            'rotation' => 0.0,
            'color' => '#842E25',
            'font_size' => 14,
            'content' => 'OVERFLOW TEXT',
            'position' => 0,
        ]);

        $v1 = $this->uploadOrderItemVersion('v1-clipped.png', 'Clipped design', $project);

        // Automated layout warnings detect out-of-bounds DesignElement
        $warnings = DesignFeedback::detectLayoutWarnings($v1, $this->orderItem);
        $this->assertNotEmpty($warnings);
        $this->assertSame('out_of_bounds', $warnings[0]['code']);

        // Designer opens DesignFeedbackPanel and creates a thread anchored to v1
        $this->actingAs($this->inkDesigner)
            ->get(route('order-items.feedback.index', [$this->order, $this->orderItem]))
            ->assertOk()
            ->assertSee('Automated layout warnings detected on v1');

        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.feedback.store', [$this->order, $this->orderItem, $v1]), [
                'body' => 'Please pull the right-side text inside the 210x90 mm wrap bounds.',
                'layout_flags' => ['out_of_bounds'],
                'include_auto_warnings' => '1',
            ])
            ->assertRedirect();

        $thread = DesignFeedback::sole();
        $comment = FeedbackComment::sole();
        $this->assertSame($v1->id, $thread->artwork_version_id);
        $this->assertSame(DesignFeedback::STATE_OPEN, $thread->state);

        // Customer replies and edits their own comment, then uploads v2
        $this->actingAs($this->customer)
            ->post(route('feedback.comments.store', $thread), [
                'body' => 'Updating on whiteboard now.',
            ])
            ->assertRedirect();

        $customerComment = $thread->comments()->where('user_id', $this->customer->id)->firstOrFail();
        $this->actingAs($this->customer)
            ->patch(route('feedback-comments.update', $customerComment), [
                'body' => 'Updated on whiteboard and uploaded v2.',
            ])
            ->assertRedirect();

        $this->assertSame('Updated on whiteboard and uploaded v2.', $customerComment->fresh()->body);
        $this->assertNotNull($customerComment->fresh()->edited_at);

        // Another user cannot edit designer's comment
        $this->actingAs($this->customer)
            ->patch(route('feedback-comments.update', $comment), ['body' => 'Tampered'])
            ->assertForbidden();

        // Upload v2 and mark v1 thread resolved; thread remains strictly pinned to v1
        $v2 = $this->uploadOrderItemVersion('v2-centered.png', 'Centered text');

        $this->actingAs($this->inkDesigner)
            ->patch(route('feedback.resolve', $thread))
            ->assertRedirect();

        $thread->refresh();
        $this->assertSame($v1->id, $thread->artwork_version_id);
        $this->assertNotSame($v2->id, $thread->artwork_version_id);
        $this->assertSame(DesignFeedback::STATE_RESOLVED, $thread->state);
        $this->assertSame($this->inkDesigner->id, $thread->resolved_by);
        $this->assertNotNull($thread->resolved_at);

        // Viewing the panel still displays v1-anchored history while v2 is active
        $this->actingAs($this->customer)
            ->get(route('order-items.feedback.index', [$this->order, $this->orderItem]))
            ->assertOk()
            ->assertSee('Artwork v1')
            ->assertSee('Please pull the right-side text inside the 210x90 mm wrap bounds.')
            ->assertSee('Updated on whiteboard and uploaded v2.');
    }

    public function test_customers_can_comment_on_feedback_but_only_staff_can_flag_layout_issues_or_resolve_threads(): void
    {
        $v1 = $this->uploadOrderItemVersion('v1-customer.png', 'Customer artwork');

        // Customer sees the feedback composer without layout-flag checkboxes or thread resolution controls
        $this->actingAs($this->customer)
            ->get(route('order-items.feedback.index', [$this->order, $this->orderItem]))
            ->assertOk()
            ->assertSee('Post feedback on v1')
            ->assertDontSee('Flag basic layout issues (optional)')
            ->assertDontSee('Mark resolved');

        // Customer can post a plain feedback comment thread
        $this->actingAs($this->customer)
            ->post(route('order-items.feedback.store', [$this->order, $this->orderItem, $v1]), [
                'body' => 'Could you check if the logo margin looks centered?',
            ])
            ->assertRedirect();

        $thread = DesignFeedback::sole();

        // Customer cannot submit manual layout flags, auto-warnings, or resolve/reopen threads (403)
        $this->actingAs($this->customer)
            ->post(route('order-items.feedback.store', [$this->order, $this->orderItem, $v1]), [
                'body' => 'Customer attempting layout flags',
                'layout_flags' => ['out_of_bounds'],
            ])
            ->assertForbidden();

        $this->actingAs($this->customer)
            ->post(route('order-items.feedback.store', [$this->order, $this->orderItem, $v1]), [
                'body' => 'Customer attempting auto warnings',
                'include_auto_warnings' => '1',
            ])
            ->assertForbidden();

        $this->actingAs($this->customer)
            ->patch(route('feedback.resolve', $thread))
            ->assertForbidden();

        // Printing business designer sees layout-flagging controls and can resolve + reopen threads
        $this->actingAs($this->inkDesigner)
            ->get(route('order-items.feedback.index', [$this->order, $this->orderItem]))
            ->assertOk()
            ->assertSee('Flag basic layout issues (optional)')
            ->assertSee('Mark resolved');

        $this->actingAs($this->inkDesigner)
            ->patch(route('feedback.resolve', $thread))
            ->assertRedirect();
        $this->assertSame(DesignFeedback::STATE_RESOLVED, $thread->fresh()->state);

        $this->actingAs($this->inkDesigner)
            ->patch(route('feedback.reopen', $thread))
            ->assertRedirect();
        $this->assertSame(DesignFeedback::STATE_OPEN, $thread->fresh()->state);

        // Sales staff of the same business can read design feedback (200) without posting/flagging (403)
        $sales = $this->makeStaff('sales@example.test', $this->ink, User::ROLE_SALES_STAFF);
        $this->actingAs($sales)
            ->get(route('order-items.feedback.index', [$this->order, $this->orderItem]))
            ->assertOk()
            ->assertDontSee('Post feedback on v1');

        $this->actingAs($sales)
            ->post(route('order-items.feedback.store', [$this->order, $this->orderItem, $v1]), [
                'body' => 'Sales staff should not create design threads',
            ])
            ->assertForbidden();
    }

    public function test_customers_get_403_on_prepress_endpoints_and_staff_cannot_approve_proofs(): void
    {
        $v1 = $this->uploadOrderItemVersion('v1-art.png', 'Initial upload');

        // Customer blocked from prepress endpoints
        $this->actingAs($this->customer)
            ->get(route('order-items.preflight.show', [$this->order, $this->orderItem]))
            ->assertForbidden();

        $this->actingAs($this->customer)
            ->post(route('order-items.preflight.store', [$this->order, $this->orderItem, $v1]), [
                'result' => ArtworkCheck::RESULT_PASSED,
            ])
            ->assertForbidden();

        $this->actingAs($this->customer)
            ->post(route('order-items.proof.send', [$this->order, $this->orderItem, $v1]), [])
            ->assertForbidden();

        $this->actingAs($this->customer)
            ->post(route('order-items.release', [$this->order, $this->orderItem]))
            ->assertForbidden();

        // Designer passes preflight and sends proof, then tries to self-approve on customer's behalf -> 403
        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.preflight.store', [$this->order, $this->orderItem, $v1]), [
                'result' => ArtworkCheck::RESULT_PASSED,
                'checks' => $this->passingChecksPayload(),
            ])
            ->assertRedirect();

        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.proof.send', [$this->order, $this->orderItem, $v1]))
            ->assertRedirect();

        $this->actingAs($this->inkDesigner)
            ->post(route('order-items.proof.decide', [$this->order, $this->orderItem, $v1]), [
                'decision' => ProofApproval::DECISION_APPROVED,
            ])
            ->assertForbidden();

        // Another customer gets 403 on feedback and proof endpoints
        $this->actingAs($this->otherCustomer)
            ->get(route('order-items.feedback.index', [$this->order, $this->orderItem]))
            ->assertForbidden();
        $this->actingAs($this->otherCustomer)
            ->get(route('order-items.proof.show', [$this->order, $this->orderItem]))
            ->assertForbidden();
        $this->actingAs($this->otherCustomer)
            ->post(route('order-items.proof.decide', [$this->order, $this->orderItem, $v1]), [
                'decision' => ProofApproval::DECISION_APPROVED,
            ])
            ->assertForbidden();
    }

    public function test_threadline_staff_get_403_on_ink_and_clay_orders(): void
    {
        $v1 = $this->uploadOrderItemVersion('v1-ink.png', 'Ink & Clay artwork');

        foreach ([$this->threadAdmin, $this->threadDesigner] as $staff) {
            $this->actingAs($staff)
                ->get(route('order-items.preflight.show', [$this->order, $this->orderItem]))
                ->assertForbidden();

            $this->actingAs($staff)
                ->post(route('order-items.preflight.store', [$this->order, $this->orderItem, $v1]), [
                    'result' => ArtworkCheck::RESULT_PASSED,
                ])
                ->assertForbidden();

            $this->actingAs($staff)
                ->get(route('order-items.feedback.index', [$this->order, $this->orderItem]))
                ->assertForbidden();

            $this->actingAs($staff)
                ->post(route('order-items.feedback.store', [$this->order, $this->orderItem, $v1]), [
                    'body' => 'Cross-tenant snooping',
                ])
                ->assertForbidden();

            $this->actingAs($staff)
                ->get(route('order-items.proof.show', [$this->order, $this->orderItem]))
                ->assertForbidden();

            $this->actingAs($staff)
                ->post(route('order-items.proof.send', [$this->order, $this->orderItem, $v1]))
                ->assertForbidden();

            $this->actingAs($staff)
                ->post(route('order-items.release', [$this->order, $this->orderItem]))
                ->assertForbidden();
        }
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

    private function uploadOrderItemVersion(string $filename, string $notes, ?DesignProject $project = null): ArtworkVersion
    {
        $file = UploadedFile::fake()->image($filename, 600, 300);

        $payload = [
            'file' => $file,
            'notes' => $notes,
        ];
        if ($project !== null) {
            $payload['design_project_id'] = $project->id;
        }

        $this->actingAs($this->customer)
            ->post(route('order-items.artwork.store', [$this->order, $this->orderItem]), $payload)
            ->assertRedirect();

        return $this->orderItem->artworkVersions()->firstOrFail();
    }

    /**
     * @return array<string, array{status: string, message: string}>
     */
    private function passingChecksPayload(): array
    {
        return [
            'dimensions' => ['status' => 'pass', 'message' => 'Matches 210x90 mm'],
            'file_type' => ['status' => 'pass', 'message' => 'Valid PNG'],
            'printable_area' => ['status' => 'pass', 'message' => 'Inside bounds'],
            'resolution' => ['status' => 'pass', 'message' => 'Sufficient DPI'],
            'color_suitability' => ['status' => 'pass', 'message' => 'Print-ready'],
        ];
    }
}
