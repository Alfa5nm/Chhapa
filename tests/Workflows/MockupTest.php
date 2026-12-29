<?php

namespace Tests\Workflows;

use App\Models\ArtworkVersion;
use App\Models\DesignProject;
use App\Models\MockupConfiguration;
use App\Models\Order;
use App\Models\PrintableArea;
use App\Models\PrintingBusiness;
use App\Models\ProductTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class MockupTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private PrintingBusiness $printer;

    private ArtworkVersion $version;

    private PrintableArea $area;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->customer = $this->user('customer', User::ROLE_CUSTOMER);
        $this->printer = PrintingBusiness::create(['name' => 'Printer', 'slug' => 'printer']);
        $product = $this->printer->products()->create([
            'name' => 'Mug', 'sku' => 'MUG-01', 'category' => 'Mug',
            'status' => 'published', 'description' => 'Print mug',
        ]);
        $variant = $product->variants()->create([
            'size' => '11 oz', 'material' => 'Ceramic', 'finish' => 'Gloss',
            'method' => 'Sublimation', 'min_quantity' => 12, 'max_quantity' => 500,
            'printable_area' => '220 Ã— 95 mm wrap',
        ]);
        $template = $variant->productTemplate()->create(['product_type' => 'mug']);
        $this->area = $template->printableArea()->create(['width' => 210, 'height' => 90, 'surface_name' => 'Wrap']);
        $order = new Order(['status' => Order::STATUS_SUBMITTED]);
        $order->customer()->associate($this->customer);
        $order->business()->associate($this->printer);
        $order->save();
        $item = $order->items()->create(['product_variant_id' => $variant->id, 'quantity' => 12]);
        $file = UploadedFile::fake()->image('art.png', 210, 90);
        Storage::disk('local')->put('art.png', file_get_contents($file->getPathname()));
        $this->version = ArtworkVersion::createRevision('art.png', orderItem: $item, mimeType: 'image/png');
    }

    public function test_custom_box_and_shirt_color_are_saved_and_checked_against_the_surface(): void
    {
        $this->actingAs($this->customer);
        $data = $this->placement([
            'print_width' => 105, 'print_height' => 45, 'shirt_color' => '#225588', 'scale' => 0.5,
        ]);
        $this->putJson($this->url(), $data)->assertJsonValidationErrors('shirt_color');
        $this->version->mockupVariant()->product->update(['category' => 'T-shirt']);
        $this->put($this->url(), $data)->assertRedirect($this->url());
        $this->get($this->url())->assertSee('#225588')->assertSee('data-print-width="105"', false);
        $this->assertTrue($this->version->fresh()->savedMockupPlacementFits());
        foreach (['print_width' => 211, 'print_height' => 44, 'x' => 106, 'rotation' => 90] as $field => $value) {
            $this->putJson($this->url(), [$field => $value] + $data)->assertJsonValidationErrors('placement');
        }
        $this->putJson($this->url(), ['shirt_color' => 'red'] + $data)->assertJsonValidationErrors('shirt_color');
    }

    public function test_customer_can_save_exact_edge_placement_and_reopen_it(): void
    {
        $this->actingAs($this->customer);
        $this->put($this->url(), $this->placement(['scale' => 1]))->assertRedirect($this->url());
        $this->get($this->url())->assertOk()->assertSee('Showing 2D printable area.')->assertDontSee('Place order')
            ->assertSee('name="scale" step="any" value="1"', false);
        $this->put($this->url(), $this->placement(['x' => 95, 'rotation' => 7]))->assertRedirect($this->url());
        $this->assertDatabaseCount('mockup_configurations', 1);
        $this->assertEquals(95, MockupConfiguration::firstOrFail()->x);
    }

    public function test_rotated_overflow_and_unrelated_area_are_rejected(): void
    {
        $this->actingAs($this->customer);
        $orderVariant = $this->version->orderItem->variant;
        $otherVariant = $orderVariant->replicate();
        $otherVariant->size = '15 oz';
        $otherVariant->save();
        $otherArea = $otherVariant->productTemplate()->create(['product_type' => 'mug'])
            ->printableArea()->create(['width' => 210, 'height' => 90, 'surface_name' => 'Wrap']);

        $this->putJson($this->url(), $this->placement(['rotation' => 45]))
            ->assertUnprocessable()->assertJsonValidationErrors('placement');
        $this->putJson($this->url(), $this->placement(['printable_area_id' => $otherArea->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('printable_area_id');
        $this->assertDatabaseCount('mockup_configurations', 0);
    }

    public function test_revision_does_not_inherit_a_placement_and_whiteboard_uses_structured_dimensions(): void
    {
        $this->actingAs($this->customer);
        $this->put($this->url(), $this->placement())->assertRedirect();
        $next = ArtworkVersion::createRevision('art.png', orderItem: $this->version->orderItem, mimeType: 'image/png');
        $this->get(route('mockups.show', $next))->assertOk();
        $this->assertDatabaseMissing('mockup_configurations', ['artwork_version_id' => $next->id]);
        $this->assertSame([210.0, 90.0], DesignProject::dimensionsForVariant($next->orderItem->variant));
    }

    public function test_only_the_customer_edits_and_the_owning_printer_can_review(): void
    {
        $staff = $this->user('designer', User::ROLE_DESIGNER_PREPRESS);
        $staff->managedBusiness()->associate($this->printer);
        $staff->save();
        $this->actingAs($staff)->get($this->url())->assertOk()->assertDontSee('Save placement');
        $this->putJson($this->url(), $this->placement())->assertForbidden();
        $other = $this->user('other', User::ROLE_CUSTOMER);
        $this->actingAs($other)->get($this->url())->assertForbidden();
        $this->putJson($this->url(), $this->placement())->assertForbidden();
        $this->get(route('artwork-versions.download', $this->version))->assertForbidden();
    }

    public function test_an_unconfigured_variant_shows_the_static_artwork(): void
    {
        $this->area->productTemplate->delete();
        $this->actingAs($this->customer)->get($this->url())
            ->assertOk()->assertSee('Static artwork preview')->assertDontSee('Save placement');
    }

    public function test_poster_and_tshirt_variants_receive_mockup_areas_and_preview(): void
    {
        $posterProduct = $this->printer->products()->create([
            'name' => 'Matte exhibition poster', 'sku' => 'POSTER-01', 'category' => 'Poster',
            'status' => 'published', 'description' => 'Matte poster',
        ]);
        $posterVariant = $posterProduct->variants()->create([
            'size' => 'A3', 'material' => 'Cardstock', 'finish' => 'Matte',
            'method' => 'Digital printing', 'min_quantity' => 10, 'max_quantity' => 1000,
            'printable_area' => '287 × 410 mm',
        ]);

        $shirtProduct = $this->printer->products()->create([
            'name' => 'Cotton event T-shirt', 'sku' => 'TEE-01', 'category' => 'T-shirt',
            'status' => 'published', 'description' => 'Cotton tee',
        ]);
        $shirtVariant = $shirtProduct->variants()->create([
            'size' => 'L', 'material' => 'Cotton', 'finish' => 'Standard',
            'method' => 'DTG', 'min_quantity' => 5, 'max_quantity' => 150,
            'printable_area' => '280 × 350 mm front',
        ]);

        ProductTemplate::ensureDefaultForVariant($posterVariant);
        ProductTemplate::ensureDefaultForVariant($shirtVariant);

        $order = new Order(['status' => Order::STATUS_SUBMITTED]);
        $order->customer()->associate($this->customer);
        $order->business()->associate($this->printer);
        $order->save();

        foreach ([$posterVariant, $shirtVariant] as $variant) {
            $item = $order->items()->create(['product_variant_id' => $variant->id, 'quantity' => 12]);
            $file = UploadedFile::fake()->image('design.png', 300, 300);
            Storage::disk('local')->put("art-{$variant->id}.png", file_get_contents($file->getPathname()));
            $version = ArtworkVersion::createRevision("art-{$variant->id}.png", orderItem: $item, mimeType: 'image/png');

            $this->actingAs($this->customer)
                ->get(route('mockups.show', $version))
                ->assertOk()
                ->assertSee('Showing 2D printable area.')
                ->assertSee('Save placement')
                ->assertDontSee('This variant has no configured mockup area.');
        }

        $this->assertFileExists(public_path('models/poster.glb'));
        $this->assertFileExists(public_path('models/shirt.glb'));
    }

    private function user(string $name, string $role): User
    {
        return User::create([
            'name' => $name, 'email' => $name.'@example.test',
            'password' => 'mockup-local-test', 'role' => $role,
        ]);
    }

    private function url(): string
    {
        return route('mockups.show', $this->version);
    }

    private function placement(array $overrides = []): array
    {
        return array_replace(['printable_area_id' => $this->area->id,
            'x' => 105, 'y' => 45, 'scale' => 0.75, 'rotation' => 0], $overrides);
    }
}
