<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Invoice;
use App\Models\JobProgress;
use App\Models\Material;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PrintingBusiness;
use App\Models\ProductVariant;
use App\Models\ProductionJob;
use App\Models\QualityCheck;
use App\Models\User;
use App\Models\WorkflowTemplate;
use App\Services\InventoryService;
use App\Services\ReportingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class PaymentAndReportTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;
    private PrintingBusiness $thread;
    private User $customer;
    private User $otherCustomer;
    private User $inkAdmin;
    private User $inkFinance;
    private User $inkProduction;
    private User $threadAdmin;
    private User $threadFinance;
    private ProductVariant $mugVariant;
    private ProductVariant $teeVariant;
    private Invoice $inkInvoice;
    private Invoice $threadInvoice;

    protected function setUp(): void
    {
        parent::setUp();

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
        $this->inkFinance = $this->makeStaff('finance@example.test', $this->ink, User::ROLE_FINANCE_STAFF);
        $this->inkProduction = $this->makeStaff('prod@example.test', $this->ink, User::ROLE_PRODUCTION_STAFF);
        $this->threadAdmin = $this->makeStaff('thread@example.test', $this->thread, User::ROLE_BUSINESS_ADMIN);
        $this->threadFinance = $this->makeStaff('thread-fin@example.test', $this->thread, User::ROLE_FINANCE_STAFF);

        $mugProduct = $this->ink->products()->create([
            'name' => 'Ceramic mug',
            'category' => 'Mug',
            'description' => 'Wrap mug',
            'sku' => 'MUG-01',
            'status' => 'published',
        ]);
        $this->mugVariant = $mugProduct->variants()->create([
            'size' => '11 oz',
            'material' => 'Ceramic',
            'finish' => 'Gloss',
            'method' => 'Sublimation',
            'min_quantity' => 10,
            'max_quantity' => 500,
            'printable_area' => '210 × 90 mm',
            'unit_price' => '100.00',
        ]);

        $teeProduct = $this->thread->products()->create([
            'name' => 'Event tee',
            'category' => 'T-shirt',
            'description' => 'Cotton tee',
            'sku' => 'TEE-01',
            'status' => 'published',
        ]);
        $this->teeVariant = $teeProduct->variants()->create([
            'size' => 'L',
            'material' => 'Cotton',
            'finish' => 'Standard',
            'method' => 'DTG',
            'min_quantity' => 5,
            'max_quantity' => 500,
            'printable_area' => '280 × 350 mm',
            'unit_price' => '250.00',
        ]);

        // Ink & Clay order: 10 x 100.00 = 1000.00
        $this->inkInvoice = $this->createInvoicedOrder(
            $this->ink,
            $this->customer,
            $this->mugVariant,
            10,
            '100.00',
            $this->inkFinance,
            now()->subDay(),
        );

        // Threadline order: 4 x 250.00 = 1000.00
        $this->threadInvoice = $this->createInvoicedOrder(
            $this->thread,
            $this->otherCustomer,
            $this->teeVariant,
            4,
            '250.00',
            $this->threadFinance,
            now()->addDays(5),
        );
    }

    public function test_partial_payments_reduce_outstanding_balance_accurately(): void
    {
        $this->assertSame(1000.0, $this->inkInvoice->total());
        $this->assertSame(1000.0, $this->inkInvoice->outstandingBalance());
        $this->assertSame('unpaid', $this->inkInvoice->paymentStatus());

        // First partial payment: 350.50
        $this->actingAs($this->inkFinance)
            ->post(route('payments.store', $this->inkInvoice), [
                'amount' => '350.50',
                'method' => Payment::METHOD_BANK_TRANSFER,
                'reference' => 'INK-REF-001',
                'notes' => 'Advance deposit',
            ])
            ->assertRedirect(route('payments.show', $this->inkInvoice));

        $this->assertSame(350.5, $this->inkInvoice->fresh()->paidAmount());
        $this->assertSame(649.5, $this->inkInvoice->fresh()->outstandingBalance());
        $this->assertSame('partial', $this->inkInvoice->fresh()->paymentStatus());

        // Second partial payment settling the exact remaining balance: 649.50
        $this->actingAs($this->inkAdmin)
            ->post(route('payments.store', $this->inkInvoice), [
                'amount' => '649.50',
                'method' => Payment::METHOD_MOBILE_BANKING,
                'reference' => 'INK-REF-002',
            ])
            ->assertRedirect(route('payments.show', $this->inkInvoice));

        $this->assertSame(1000.0, $this->inkInvoice->fresh()->paidAmount());
        $this->assertSame(0.0, $this->inkInvoice->fresh()->outstandingBalance());
        $this->assertSame('paid', $this->inkInvoice->fresh()->paymentStatus());
        $this->assertDatabaseCount('payments', 2);

        // Customer can see payments for their own invoice on PaymentLedgerPage
        $this->flushSession();
        $this->actingAs($this->customer)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSee($this->inkInvoice->invoice_number)
            ->assertDontSee($this->threadInvoice->invoice_number);

        $this->actingAs($this->customer)
            ->get(route('payments.show', $this->inkInvoice))
            ->assertOk()
            ->assertSee('INK-REF-001')
            ->assertSee('INK-REF-002');
    }

    public function test_duplicate_reference_and_overpayment_are_rejected_atomically(): void
    {
        $this->actingAs($this->inkFinance)
            ->post(route('payments.store', $this->inkInvoice), [
                'amount' => '400.00',
                'method' => Payment::METHOD_CASH,
                'reference' => 'TXN-SHARED-100',
            ])
            ->assertRedirect();

        // Duplicate reference in SAME business must fail
        $this->actingAs($this->inkFinance)
            ->post(route('payments.store', $this->inkInvoice), [
                'amount' => '100.00',
                'method' => Payment::METHOD_CARD,
                'reference' => 'TXN-SHARED-100',
            ])
            ->assertSessionHasErrors('reference');

        // Overpayment exceeding remaining 600.00 must fail
        $this->actingAs($this->inkFinance)
            ->post(route('payments.store', $this->inkInvoice), [
                'amount' => '600.01',
                'method' => Payment::METHOD_CARD,
                'reference' => 'TXN-OVERPAY-200',
            ])
            ->assertSessionHasErrors('amount');

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(600.0, $this->inkInvoice->fresh()->outstandingBalance());

        // Same reference string in a DIFFERENT business (Threadline) is allowed
        $this->actingAs($this->threadFinance)
            ->post(route('payments.store', $this->threadInvoice), [
                'amount' => '200.00',
                'method' => Payment::METHOD_BANK_TRANSFER,
                'reference' => 'TXN-SHARED-100',
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('payments', 2);
        $this->assertSame(600.0, $this->inkInvoice->fresh()->outstandingBalance());
        $this->assertSame(800.0, $this->threadInvoice->fresh()->outstandingBalance());
    }

    public function test_reports_match_live_records_and_strictly_isolate_businesses(): void
    {
        // Post payment for Ink & Clay (300.00) and Threadline (900.00)
        Payment::record($this->inkInvoice, $this->inkFinance, '300.00', Payment::METHOD_CASH, 'INK-RPT-1');
        Payment::record($this->threadInvoice, $this->threadFinance, '900.00', Payment::METHOD_CASH, 'THR-RPT-1');

        // Create workflow, delayed production job, QC rejection & progress on Ink & Clay
        $workflow = WorkflowTemplate::create([
            'printing_business_id' => $this->ink->id,
            'name' => 'Mug Flow',
            'category' => 'Mug',
            'method' => 'Sublimation',
            'is_active' => true,
        ]);
        $step = $workflow->steps()->create(['name' => 'Heat press', 'sequence' => 1, 'required' => true]);

        $inkItem = $this->inkInvoice->order->items()->firstOrFail();
        $inkJob = ProductionJob::create([
            'printing_business_id' => $this->ink->id,
            'order_item_id' => $inkItem->id,
            'workflow_template_id' => $workflow->id,
            'quantity' => 10,
            'state' => ProductionJob::STATE_IN_PROGRESS,
        ]);

        JobProgress::create([
            'production_job_id' => $inkJob->id,
            'workflow_step_id' => $step->id,
            'user_id' => $this->inkProduction->id,
            'state' => JobProgress::STATE_COMPLETED,
            'completed_quantity' => 10,
            'recorded_at' => now(),
        ]);

        QualityCheck::create([
            'production_job_id' => $inkJob->id,
            'user_id' => $this->inkAdmin->id,
            'accepted_qty' => 8,
            'rejected_qty' => 2,
            'resolution_state' => QualityCheck::RESOLUTION_REPRINT_REQUIRED,
            'inspected_at' => now(),
        ]);

        // Material usage for Ink & Clay (10 pcs) and Threadline (50 pcs)
        $inkMaterial = new Material(['name' => 'Blank Ceramic Mug', 'unit' => 'pcs']);
        $inkMaterial->business()->associate($this->ink);
        $inkMaterial->save();

        $inv = app(InventoryService::class);
        $inv->postMovement($inkMaterial, $this->inkAdmin, InventoryMovement::TYPE_RECEIPT, 50, 'Stock in');
        $inv->postMovement($inkMaterial, $this->inkAdmin, InventoryMovement::TYPE_USAGE, 10, 'Used on job', $inkJob->id);

        $threadMaterial = new Material(['name' => 'Cotton Blank Tee', 'unit' => 'pcs']);
        $threadMaterial->business()->associate($this->thread);
        $threadMaterial->save();
        $inv->postMovement($threadMaterial, $this->threadAdmin, InventoryMovement::TYPE_RECEIPT, 100, 'Stock in');
        $inv->postMovement($threadMaterial, $this->threadAdmin, InventoryMovement::TYPE_USAGE, 50, 'Used on tee job');

        // Verify ReportingService calculations directly
        $dashboard = app(ReportingService::class)->buildDashboard($this->ink);
        $this->assertSame(1, $dashboard['ordersTotal']);
        $this->assertSame(1000.0, $dashboard['sales']['invoiced_total']);
        $this->assertSame(300.0, $dashboard['sales']['collected_total']);
        $this->assertSame(700.0, $dashboard['sales']['outstanding_total']);
        $this->assertSame(1, $dashboard['delayedJobs']->count());
        $this->assertSame(8, $dashboard['qcSummary']['accepted_qty']);
        $this->assertSame(2, $dashboard['qcSummary']['rejected_qty']);
        $this->assertSame(1, $dashboard['qcSummary']['unresolved_reprints']);
        $this->assertSame(1, $dashboard['progressSummary']['completed_steps']);
        $this->assertCount(1, $dashboard['materialUsage']);
        $this->assertSame('Blank Ceramic Mug', $dashboard['materialUsage'][0]['material_name']);
        $this->assertSame(10.0, $dashboard['materialUsage'][0]['used_quantity']);

        // Verify HTTP response excludes Threadline data
        $this->actingAs($this->inkAdmin)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('1,000.00')
            ->assertSee('300.00')
            ->assertSee('700.00')
            ->assertSee('Blank Ceramic Mug')
            ->assertDontSee('Cotton Blank Tee')
            ->assertDontSee($this->threadInvoice->invoice_number);
    }

    public function test_customers_and_other_businesses_receive_403(): void
    {
        // Customer cannot record payments or view business reports or another customer's invoice
        $this->actingAs($this->customer)
            ->post(route('payments.store', $this->inkInvoice), [
                'amount' => '100.00',
                'method' => Payment::METHOD_CASH,
                'reference' => 'CUST-TRY-1',
            ])
            ->assertForbidden();

        $this->actingAs($this->customer)
            ->get(route('payments.show', $this->threadInvoice))
            ->assertForbidden();

        $this->actingAs($this->customer)
            ->get(route('reports.index'))
            ->assertForbidden();

        // Finance staff can record payments, NOT view admin-only business reports
        $this->actingAs($this->inkFinance)
            ->get(route('reports.index'))
            ->assertForbidden();

        // Threadline finance/admin cannot view or pay Ink & Clay's invoice
        foreach ([$this->threadFinance, $this->threadAdmin] as $staff) {
            $this->actingAs($staff)
                ->get(route('payments.show', $this->inkInvoice))
                ->assertForbidden();

            $this->actingAs($staff)
                ->post(route('payments.store', $this->inkInvoice), [
                    'amount' => '50.00',
                    'method' => Payment::METHOD_CASH,
                    'reference' => 'CROSS-TENANT-'.$staff->id,
                ])
                ->assertForbidden();
        }

        // Production staff cannot access payments ledger or reports
        $this->actingAs($this->inkProduction)
            ->get(route('payments.index'))
            ->assertForbidden();
        $this->actingAs($this->inkProduction)
            ->get(route('reports.index'))
            ->assertForbidden();
    }

    private function createInvoicedOrder(
        PrintingBusiness $business,
        User $customer,
        ProductVariant $variant,
        int $quantity,
        string $unitPrice,
        User $issuer,
        $dueDate,
    ): Invoice {
        $order = new Order([
            'status' => Order::STATUS_APPROVED,
            'due_date' => $dueDate,
        ]);
        $order->customer()->associate($customer);
        $order->business()->associate($business);
        $order->save();

        $order->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => $quantity,
            'unit_price_snapshot' => $unitPrice,
            'specifications' => 'Standard print',
        ]);

        return Invoice::issue($order, $issuer);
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
}
