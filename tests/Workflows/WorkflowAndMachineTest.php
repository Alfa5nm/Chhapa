<?php

namespace Tests\Workflows;

use App\Models\Machine;
use App\Models\PrintingBusiness;
use App\Models\User;
use App\Models\WorkflowTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class WorkflowAndMachineTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;

    private Machine $machine;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ink = PrintingBusiness::create(['name' => 'Ink', 'slug' => 'ink']);
        $this->actingAs($this->ink->users()->create([
            'name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'testing',
            'role' => User::ROLE_PRODUCTION_STAFF,
        ]));
        $product = $this->ink->products()->create([
            'name' => 'Mug', 'category' => 'Mug', 'description' => 'Ceramic mug',
            'sku' => 'MUG-01', 'status' => 'published',
        ]);
        $product->variants()->create([
            'size' => '11 oz', 'material' => 'Ceramic', 'finish' => 'Gloss', 'method' => 'Sublimation',
            'min_quantity' => 1, 'max_quantity' => 100, 'printable_area' => '210 × 90 mm', 'unit_price' => 280,
        ]);
        $this->payload = [
            'product_id' => $product->id, 'name' => 'Wrap', 'printing_method' => 'Sublimation',
            'steps' => [['name' => 'Print', 'required' => 1], ['name' => 'Check'], ['name' => 'Press', 'required' => 1]],
        ];
        $this->post('/machines', ['name' => 'Press'])->assertRedirect();
        $this->machine = Machine::sole();
    }

    public function test_workflow_sequence_and_required_predecessors(): void
    {
        $this->post('/workflows', ['printing_method' => 'DTG'] + $this->payload)->assertSessionHasErrors('printing_method');
        $this->post('/workflows', $this->payload)->assertRedirect('/workflows');
        $workflow = WorkflowTemplate::sole();
        $this->get('/workflows')->assertOk()->assertSee('Wrap');
        $this->assertSame(['Print', 'Check', 'Press'], $workflow->steps->pluck('name')->all());
        [$print, $check, $press] = $workflow->steps;
        $this->assertFalse($press->canStart());
        $this->assertTrue($press->canStart([$print->id]));
        $this->post('/workflows/'.$workflow->id, ['steps' => [
            $check->toArray(), $print->toArray(), ['name' => 'Pack'],
        ]] + $this->payload)->assertRedirect('/workflows');
        $this->assertSame(['Check', 'Print', 'Pack'], $workflow->fresh()->steps->pluck('name')->all());
        $this->assertSame(2, $print->fresh()->position);
        $this->assertNull($press->fresh());
    }

    public function test_elapsed_downtime_releases_only_automatically_blocked_machines(): void
    {
        $start = now()->startOfHour();
        $end = $start->copy()->addHour();
        $this->machine->downtimes()->create([
            'starts_at' => $start, 'ends_at' => $end, 'reason' => 'Service',
        ]);
        $this->machine->capabilities()->create([
            'method' => 'Sublimation', 'max_width' => 210.75, 'max_height' => 90.5,
        ]);
        $this->get('/scheduling')->assertSee('210.75×90.5 mm');
        $this->travelTo($start->copy()->subMinute());
        $this->get('/machines/availability')->assertOk()->assertSee('Upcoming');

        $this->travelTo($start);
        foreach (['/machines', '/scheduling', '/machines/availability'] as $url) {
            $this->get($url)->assertOk()->assertSee('Scheduled maintenance')->assertSee('In progress');
        }

        $this->travelTo($end);
        $this->get('/machines/availability')->assertOk()->assertSee('Completed maintenance (1)')
            ->assertSee('data-status="Active"', false)->assertDontSee('In progress');
        $this->assertTrue($this->machine->availableAt($end, $end->copy()->addHour()));

        $this->machine->update(['status' => Machine::STATUS_MAINTENANCE]);
        $this->get('/machines/availability')->assertSee('Maintenance (manual)');
        $this->assertFalse($this->machine->availableAt($end, $end->copy()->addHour()));
    }

    public function test_capabilities_and_maintenance_boundaries(): void
    {
        $url = '/machines/'.$this->machine->id;
        $this->post($url.'/capabilities', ['method' => 'Sublimation', 'max_width' => 210, 'max_height' => 90])->assertRedirect();
        $cap = $this->machine->capabilities()->sole();
        $this->assertTrue($cap->supports('Sublimation', 210, 90));
        $this->assertFalse($cap->supports('DTG'));
        $this->assertFalse($cap->supports('Sublimation', 211));
        $this->assertFalse($cap->supports('Sublimation', 200, 91));

        $window = ['starts_at' => '2027-01-02T10:00', 'ends_at' => '2027-01-02T11:00', 'reason' => 'Service'];
        $this->post($url.'/maintenance', ['ends_at' => $window['starts_at']] + $window)->assertSessionHasErrors('ends_at');
        $this->post($url.'/maintenance', $window)->assertRedirect();
        $this->get('/machines')->assertOk()->assertSee('Service');
        $down = $this->machine->downtimes()->sole();
        foreach ([[9, 10, true], [11, 12, true], [9, 12, false], [10, 11, false]] as [$a, $b, $free]) {
            $start = $down->starts_at->copy()->setHour($a);
            $end = $down->starts_at->copy()->setHour($b);
            $this->assertSame(! $free, $down->overlaps($start, $end));
            $this->assertSame($free, $this->machine->availableAt($start, $end));
        }
        $this->assertFalse($this->machine->availableAt(
            $down->starts_at->copy()->setTimezone('Asia/Dhaka'),
            $down->ends_at->copy()->setTimezone('Asia/Dhaka')
        ));
        $this->patch($url, ['status' => 'offline'])->assertRedirect();
        $this->assertFalse($this->machine->fresh()->availableAt($down->ends_at, $down->ends_at->copy()->addHour()));
    }

    public function test_business_boundaries_and_customer_access(): void
    {
        $this->post('/workflows', $this->payload);
        $other = PrintingBusiness::create(['name' => 'Thread', 'slug' => 'thread']);
        $admin = $other->users()->create(['name' => 'Admin', 'email' => 'other@example.test', 'password' => 'testing']);
        $this->actingAs($admin)->get('/machines')->assertOk()->assertDontSee('Press');
        $this->get('/workflows')->assertOk()->assertDontSee('Wrap');
        $this->post('/workflows', $this->payload)->assertForbidden();
        $this->post('/workflows/'.WorkflowTemplate::sole()->id, [])->assertForbidden();
        $this->patch('/machines/'.$this->machine->id, ['status' => 'offline'])->assertForbidden();
        $this->post('/machines/'.$this->machine->id.'/maintenance', [])->assertForbidden();
        $this->actingAs(User::create(['name' => 'Customer', 'email' => 'c@example.test', 'password' => 'testing']));
        $this->get('/machines')->assertForbidden();
        $this->get('/workflows')->assertForbidden();
    }

    public function test_step_names_must_be_unique_even_with_different_capitalization(): void
    {
        $this->payload['steps'][1]['name'] = 'PRINT';
        $this->post('/workflows', $this->payload)->assertSessionHasErrors('steps.1.name');
        $this->assertDatabaseCount('workflow_templates', 0);
    }

    public function test_dhaka_maintenance_can_only_be_changed_before_it_begins(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 5)->startOfDay());
        $url = "/machines/{$this->machine->id}/maintenance";
        $data = [
            'timezone' => 'Asia/Dhaka', 'reason' => 'Service',
            'starts_at' => '2027-01-05T19:00', 'ends_at' => '2027-01-05T21:00',
        ];
        $this->post($url, $data)->assertSessionHasNoErrors();
        $window = $this->machine->downtimes()->sole();
        $this->assertSame('13:00', $window->starts_at->format('H:i'));
        $this->get('/machines')->assertOk()->assertSee('has-maintenance');
        $this->post($url, $data)->assertSessionHasErrors('starts_at');
        $this->patch("$url/$window->id", ['reason' => 'Repairs'] + $data)->assertSessionHasNoErrors();
        $this->assertSame('Repairs', $window->fresh()->reason);
        $this->travelTo($window->starts_at);
        $this->assertTrue($this->machine->nextOpening()->equalTo($window->ends_at));
        $this->delete("$url/$window->id")->assertSessionHasErrors('starts_at');
        $this->travelTo($window->ends_at);
        $this->patch("$url/$window->id", $data)->assertSessionHasErrors('starts_at');
        $this->assertSame('Active', $this->machine->currentStatus());
    }
}
