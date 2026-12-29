<?php

namespace Tests\Workflows;

use App\Models\FulfillmentLine;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PrintingBusiness;
use App\Models\ProductionJob;
use App\Models\User;
use App\Models\WorkflowTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use LogicException;

class FulfillmentAndInvoicingTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as startTransaction;
    }

    private Order $order;
    private OrderItem $item;
    private User $customer;
    private User $finance;
    private User $dispatch;
    private User $outsider;

    // Install only the missing teammate tables before MariaDB starts the test transaction.
    public function beginDatabaseTransaction(): void
    {
        if (! Schema::hasTable('payments')) {
            DB::statement('CREATE TABLE payments (invoice_id BIGINT, printing_business_id BIGINT, amount DECIMAL(12,2), status VARCHAR(20))');
        }
        $this->startTransaction();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $shop = PrintingBusiness::create(['name' => 'Ink', 'slug' => 'ink']);
        $other = PrintingBusiness::create(['name' => 'Thread', 'slug' => 'thread']);
        $this->customer = $this->user('customer');
        $this->dispatch = $this->user('quality_fulfillment', $shop);
        $this->finance = $this->user('finance_staff', $shop);
        $this->outsider = $this->user('business_admin', $other);

        $product = $shop->products()->create([
            'name' => 'Mug', 'sku' => 'MUG', 'category' => 'Mug', 'description' => 'Ceramic mug', 'status' => 'published',
        ]);
        $variant = $product->variants()->create([
            'size' => '11 oz', 'material' => 'Ceramic', 'finish' => 'Gloss', 'method' => 'Sublimation',
            'min_quantity' => 1, 'max_quantity' => 100, 'printable_area' => '210 × 90 mm', 'unit_price' => '25.10',
        ]);
        $this->order = $shop->orders()->make(['status' => Order::STATUS_APPROVED]);
        $this->order->customer()->associate($this->customer);
        $this->order->save();
        $this->item = $this->order->items()->create([
            'product_variant_id' => $variant->id, 'quantity' => 10, 'unit_price_snapshot' => '25.10', 'specifications' => 'Wrap',
        ]);
    }

    private function user(string $role, ?PrintingBusiness $business = null): User
    {
        $user = new User(['role' => $role, 'email' => uniqid().'@example.test', 'name' => $role, 'password' => 'testing']);
        $user->managedBusiness()->associate($business);
        $user->save();

        return $user;
    }

    public function test_handovers_respect_quality_and_order_limits_and_protect_evidence(): void
    {
        $url = route('fulfillments.store', $this->order);
        $data = ['method' => 'delivery', 'order_item_id' => $this->item->id, 'quantity' => 4];
        $this->actingAs($this->dispatch)->post($url, $data)->assertSessionHasErrors('quantity');

        $workflow = WorkflowTemplate::create([
            'printing_business_id' => $this->order->printing_business_id,
            'product_id' => $this->item->variant->product_id, 'printing_method' => 'Sublimation', 'name' => 'Wrap',
        ]);
        $job = $this->item->productionJobs()->create([
            'printing_business_id' => $this->order->printing_business_id, 'workflow_template_id' => $workflow->id,
            'state' => ProductionJob::STATE_COMPLETED, 'quantity' => 10,
        ]);
        $check = $job->qualityChecks()->create([
            'user_id' => $this->dispatch->id, 'accepted_qty' => 6, 'inspected_at' => now(),
        ]);
        $this->post($url, $data + ['proof' => UploadedFile::fake()->image('receipt.png')])->assertRedirect($url);
        $line = FulfillmentLine::sole();
        Storage::disk('local')->assertExists($line->proof_path);
        $this->assertSame(6, FulfillmentLine::remainingQuantity($this->item));
        $this->assertSame(2, FulfillmentLine::readyQuantity($this->item));
        $this->post($url, $data)->assertSessionHasErrors('quantity');
        $check->update(['accepted_qty' => 12]);
        $this->post($url, ['quantity' => 7] + $data)->assertSessionHasErrors('quantity');
        $this->post($url, ['method' => 'pickup', 'quantity' => 6] + $data)->assertRedirect($url);
        $this->assertSame(0, FulfillmentLine::remainingQuantity($this->item->fresh()));
        $proof = route('fulfillments.proof', [$this->order, $line]);
        $this->actingAs($this->customer)->get($url)->assertOk()->assertSee('Download evidence');
        $this->get($proof)->assertDownload();
        $this->actingAs($this->outsider)->get($proof)->assertForbidden();
        $this->actingAs($this->user('customer'))->get($proof)->assertForbidden();
    }

    public function test_invoice_preserves_prices_changes_and_posted_payments(): void
    {
        $second = $this->item->replicate();
        $second->quantity = 2;
        $second->save();
        foreach (['approved', 'pending', 'rejected'] as $index => $decision) {
            $this->order->changes()->create([
                'requested_by_id' => $this->customer->id, 'order_item_id' => $this->item->id,
                'decision' => $decision, 'proposed_change' => ['adjustment' => '-1.20'],
            ]);
        }
        $url = route('invoices.store', $this->order);
        $this->actingAs($this->finance)->post($url)->assertRedirect($url);
        $invoice = Invoice::sole();
        $this->assertSame(300.0, $invoice->total());
        $this->post($url)->assertSessionHasErrors('order');
        $this->item->variant->update(['unit_price' => 500]);
        $this->assertSame(300.0, $invoice->total());

        foreach (['posted', 'pending'] as $status) {
            DB::table('payments')->insert([
                'invoice_id' => $invoice->id,
                'printing_business_id' => $invoice->printing_business_id,
                'recorded_by_id' => $this->finance->id,
                'amount' => 50,
                'method' => 'cash',
                'reference' => 'FIXTURE-'.strtoupper($status),
                'status' => $status,
                'paid_at' => now(),
            ]);
        }
        $this->assertSame(250.0, $invoice->outstandingBalance());
        $this->post($url.'/adjustments', ['reason' => 'Discount', 'amount' => '-251'])->assertSessionHasErrors('amount');
        $this->post($url.'/adjustments', ['reason' => 'Delivery', 'amount' => '10.25'])->assertRedirect($url);
        $this->assertSame(260.25, $invoice->outstandingBalance());
        $this->assertDatabaseCount('invoice_lines', 4);
        $this->actingAs($this->customer)->get($url)->assertOk()->assertSee('260.25')->assertDontSee('Add adjustment');
        $this->expectException(LogicException::class);
        $invoice->lines()->first()->update(['quantity' => 99]);
    }

    public function test_approved_quantity_is_billed_once_at_the_saved_price(): void
    {
        $admin = $this->user('business_admin', $this->order->business);
        $change = $this->order->requestChange($this->customer, ['quantity' => 12], $this->item);
        $change->approve($admin);
        $this->item->variant->update(['unit_price' => 100]);

        $invoice = Invoice::issue($this->order, $this->finance);
        $this->assertSame(301.20, $invoice->total());
        $this->assertSame(12, $invoice->lines()->sole()->quantity);

        $later = $this->order->requestChange($this->customer, ['quantity' => 15], $this->item->fresh());
        $this->actingAs($admin)->post(route('order-changes.decide', $later), ['decision' => 'approved'])
            ->assertSessionHasErrors('quantity');
        $this->assertSame(12, $this->item->fresh()->quantity);
    }

    public function test_issued_invoice_lines_cannot_be_deleted(): void
    {
        $invoice = Invoice::issue($this->order, $this->finance);
        $this->expectException(LogicException::class);
        $invoice->lines()->sole()->delete();
    }

    public function test_rejects_invalid_proof_and_an_item_from_another_order(): void
    {
        $other = $this->order->replicate();
        $other->save();
        $this->actingAs($this->dispatch)->post(route('fulfillments.store', $other), [
            'order_item_id' => $this->item->id,
            'method' => 'pickup',
            'quantity' => 1,
            'proof' => UploadedFile::fake()->create('script.txt', 12, 'text/plain'),
        ])->assertSessionHasErrors(['order_item_id', 'proof']);
        $this->assertDatabaseCount('fulfillments', 0);
    }

    public function test_unapproved_or_unpriced_orders_cannot_be_invoiced(): void
    {
        $url = route('invoices.store', $this->order);
        $this->order->update(['status' => Order::STATUS_SUBMITTED]);
        $this->actingAs($this->finance)->post($url)->assertSessionHasErrors('order');
        $this->order->update(['status' => Order::STATUS_APPROVED]);
        $this->item->update(['unit_price_snapshot' => null]);
        $this->post($url)->assertSessionHasErrors('order');
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_only_owners_and_authorized_staff_have_access(): void
    {
        $invoice = route('invoices.show', $this->order);
        $handover = route('fulfillments.show', $this->order);
        $this->get($invoice)->assertRedirect(route('login'));
        foreach ([$this->outsider, $this->user('customer')] as $user) {
            $this->actingAs($user)->get($invoice)->assertForbidden();
            $this->get($handover)->assertForbidden();
            $this->get('/dispatch')->assertDontSee('Order #'.$this->order->id);
        }
        foreach ([$this->customer, $this->outsider, $this->dispatch] as $user) {
            $this->actingAs($user)->post($invoice)->assertForbidden();
            $this->post($invoice.'/adjustments')->assertForbidden();
        }
        foreach ([$this->customer, $this->outsider, $this->finance] as $user) {
            $this->actingAs($user)->post($handover)->assertForbidden();
        }
        $this->actingAs($this->user('business_admin', $this->order->business))->get('/dispatch')->assertOk();
        $this->get($invoice)->assertOk()->assertSee('Issue final invoice');
        $this->get($handover)->assertOk();
    }

    public function test_discount_and_charge_apply_opposite_signs_to_positive_amounts(): void
    {
        $url = "/orders/{$this->order->id}/invoice";
        $this->actingAs($this->finance)->post($url)->assertRedirect($url);
        $data = ['reason' => 'Delivery', 'amount' => '10.25'];
        $this->post($url.'/adjustments', ['kind' => 'discount'] + $data)->assertSessionHasNoErrors();
        $this->get($url)->assertSee('240.75')->assertSee('Unpaid');
        $this->post($url.'/adjustments', ['kind' => 'charge'] + $data)->assertSessionHasNoErrors();
        $this->get($url)->assertSee('251.00');
        $this->post($url.'/adjustments', ['kind' => 'charge', 'amount' => '-2'] + $data)
            ->assertSessionHasErrors('amount');
    }
}
