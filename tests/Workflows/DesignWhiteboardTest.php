<?php

namespace Tests\Workflows;

use App\Models\DesignElement;
use App\Models\DesignProject;
use App\Models\DesignTemplate;
use App\Models\PrintingBusiness;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

class DesignWhiteboardTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private DesignTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::create([
            'name' => 'Demo Customer',
            'email' => 'customer@example.test',
            'password' => 'local-test-password',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $this->template = DesignTemplate::create([
            'name' => 'Mug Wrap Badge',
            'category' => 'Mug',
            'default_width' => 210,
            'default_height' => 90,
            'layout' => [
                ['kind' => 'shape', 'x' => 20, 'y' => 15, 'width' => 170, 'height' => 60, 'color' => '#EDDFCE', 'content' => 'rect'],
                ['kind' => 'text', 'x' => 45, 'y' => 35, 'width' => 120, 'height' => 18, 'color' => '#842E25', 'font_size' => 18, 'content' => 'CHHAPA STUDIO'],
            ],
        ]);
    }

    public function test_customer_can_instantiate_design_from_template_and_variant(): void
    {
        $business = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $product = $business->products()->create([
            'name' => 'Ceramic mug',
            'category' => 'Mug',
            'description' => 'Wrap mug',
            'sku' => 'MUG-01',
            'status' => 'published',
        ]);
        $variant = $product->variants()->create([
            'size' => '15 oz',
            'material' => 'Ceramic',
            'finish' => 'Matte',
            'method' => 'UV printing',
            'min_quantity' => 12,
            'max_quantity' => 200,
            'printable_area' => '220 × 95 mm wrap',
            'unit_price' => '320.00',
        ]);

        $response = $this->actingAs($this->customer)->post(route('designs.store'), [
            'title' => 'Autumn Cafe Mug',
            'design_template_id' => $this->template->id,
            'product_variant_id' => $variant->id,
        ]);

        $project = DesignProject::sole();
        $response->assertRedirect(route('designs.show', $project));
        $this->assertSame('Autumn Cafe Mug', $project->title);
        $this->assertSame(220.0, $project->width);
        $this->assertSame(95.0, $project->height);
        $this->assertCount(2, $project->elements);
        $this->get(route('designs.index'))->assertOk()->assertSee('Autumn Cafe Mug');
    }

    public function test_customer_can_save_reopen_and_edit_design_preserving_positions(): void
    {
        $project = $this->template->instantiate($this->customer, 'Initial Title');
        $textElement = $project->elements()->where('kind', DesignElement::KIND_TEXT)->firstOrFail();

        $payload = [
            'title' => 'Updated Cafe Mug',
            'elements' => [
                [
                    'id' => $textElement->id,
                    'kind' => DesignElement::KIND_TEXT,
                    'x' => 72.5,
                    'y' => 41.0,
                    'width' => 110,
                    'height' => 20,
                    'rotation' => 15,
                    'color' => '#1234ab',
                    'font_size' => 22,
                    'content' => 'Custom Brand',
                ],
                [
                    'id' => null,
                    'kind' => DesignElement::KIND_SHAPE,
                    'x' => 10,
                    'y' => 10,
                    'width' => 30,
                    'height' => 30,
                    'rotation' => 0,
                    'color' => '#842E25',
                    'font_size' => null,
                    'content' => 'circle',
                ],
            ],
        ];

        $this->actingAs($this->customer)
            ->putJson(route('designs.update', $project), $payload)
            ->assertOk()
            ->assertJsonPath('title', 'Updated Cafe Mug');

        $reopened = $project->fresh('elements');
        $this->assertSame('Updated Cafe Mug', $reopened->title);
        $this->assertCount(2, $reopened->elements);

        $savedText = $reopened->elements->firstWhere('id', $textElement->id);
        $this->assertNotNull($savedText);
        $this->assertSame(72.5, $savedText->x);
        $this->assertSame(41.0, $savedText->y);
        $this->assertSame('#1234AB', $savedText->color);
        $this->assertSame('Custom Brand', $savedText->content);

        $this->get(route('designs.show', $project))
            ->assertOk()
            ->assertSee('Updated Cafe Mug')
            ->assertSee('Custom Brand');
    }

    public function test_invalid_elements_and_unpublished_variants_are_rejected(): void
    {
        $business = PrintingBusiness::create(['name' => 'Ink & Clay', 'slug' => 'ink-and-clay']);
        $draftProduct = $business->products()->create([
            'name' => 'Draft mug',
            'category' => 'Mug',
            'description' => 'Internal draft',
            'sku' => 'MUG-DRAFT',
            'status' => 'draft',
        ]);
        $draftVariant = $draftProduct->variants()->create([
            'size' => '11 oz',
            'material' => 'Ceramic',
            'finish' => 'Gloss',
            'method' => 'Sublimation',
            'min_quantity' => 12,
            'max_quantity' => 500,
            'printable_area' => '210 × 90 mm',
            'unit_price' => null,
        ]);

        $this->actingAs($this->customer)
            ->post(route('designs.store'), ['product_variant_id' => $draftVariant->id])
            ->assertSessionHasErrors('product_variant_id');

        $project = $this->template->instantiate($this->customer, 'Validation Test');
        $this->putJson(route('designs.update', $project), [
            'title' => 'Validation Test',
            'elements' => [[
                'kind' => 'video',
                'x' => 10,
                'y' => 10,
                'width' => 20,
                'height' => 20,
                'rotation' => 0,
                'color' => 'red',
                'content' => 'bad',
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['elements.0.kind', 'elements.0.color']);
    }

    public function test_other_user_cannot_view_or_modify_private_design(): void
    {
        $project = $this->template->instantiate($this->customer, 'Private Design');

        $this->get(route('designs.show', $project))->assertRedirect(route('login'));

        $otherUser = User::create([
            'name' => 'Other Customer',
            'email' => 'other@example.test',
            'password' => 'local-test-password',
            'role' => User::ROLE_CUSTOMER,
        ]);

        $this->actingAs($otherUser)->get(route('designs.show', $project))->assertForbidden();
        $this->actingAs($otherUser)->putJson(route('designs.update', $project), [
            'title' => 'Hijacked',
            'elements' => [],
        ])->assertForbidden();

        $this->assertSame('Private Design', $project->fresh()->title);
    }

    public function test_untitled_designs_are_named_chronologically_and_strokes_persist(): void
    {
        $this->actingAs($this->customer)->post(route('designs.store'), [])->assertRedirect();
        $this->actingAs($this->customer)->post(route('designs.store'), ['title' => '   '])->assertRedirect();
        $this->actingAs($this->customer)->post(route('designs.store'), [])->assertRedirect();

        $titles = $this->customer->designProjects()->orderBy('id')->pluck('title')->all();
        $this->assertSame(['Untitled Design 1', 'Untitled Design 2', 'Untitled Design 3'], $titles);

        $latest = $this->customer->designProjects()->latest('id')->firstOrFail();

        $this->putJson(route('designs.update', $latest), [
            'title' => '',
            'elements' => [
                [
                    'id' => null,
                    'kind' => DesignElement::KIND_STROKE,
                    'x' => 12.5,
                    'y' => 14.0,
                    'width' => 45.0,
                    'height' => 18.0,
                    'rotation' => 0,
                    'color' => '#2563EB',
                    'font_size' => null,
                    'stroke_width' => 3.5,
                    'content' => 'brush',
                    'path_data' => [[12.5, 14.0], [34.0, 22.0], [57.5, 32.0]],
                ],
                [
                    'id' => null,
                    'kind' => DesignElement::KIND_STROKE,
                    'x' => 20.0,
                    'y' => 16.0,
                    'width' => 12.0,
                    'height' => 8.0,
                    'rotation' => 0,
                    'color' => '#FFFFFF',
                    'font_size' => null,
                    'stroke_width' => 6.0,
                    'content' => 'eraser',
                    'path_data' => [[20.0, 16.0], [32.0, 24.0]],
                ],
                [
                    'id' => null,
                    'kind' => DesignElement::KIND_SHAPE,
                    'x' => 10.0,
                    'y' => 10.0,
                    'width' => 50.0,
                    'height' => 25.0,
                    'rotation' => 0,
                    'color' => '#191633',
                    'font_size' => null,
                    'stroke_width' => 2.5,
                    'content' => 'line',
                    'path_data' => [[10.0, 10.0], [60.0, 35.0]],
                ],
            ],
        ])->assertOk()->assertJsonPath('title', 'Untitled Design 3');

        $reopened = $latest->fresh('elements');
        $this->assertCount(3, $reopened->elements);
        $brush = $reopened->elements->firstWhere('content', 'brush');
        $this->assertSame(3.5, $brush->stroke_width);
        $this->assertCount(3, $brush->path_data);

        $this->putJson(route('designs.update', $latest), [
            'title' => 'Untitled Design 3',
            'elements' => [[
                'kind' => DesignElement::KIND_STROKE,
                'x' => 10,
                'y' => 10,
                'width' => 10,
                'height' => 10,
                'rotation' => 0,
                'color' => '#191633',
                'stroke_width' => 2,
                'content' => 'brush',
                'path_data' => [],
            ]],
        ])->assertStatus(422)->assertJsonValidationErrors(['elements.0.path_data']);
    }
}
