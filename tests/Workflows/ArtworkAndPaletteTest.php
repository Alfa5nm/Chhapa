<?php

namespace Tests\Workflows;

use App\Models\ArtworkVersion;
use App\Models\ColorPalette;
use App\Models\DesignAsset;
use App\Models\DesignElement;
use App\Models\DesignProject;
use App\Models\DesignTemplate;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaletteColor;
use App\Models\PrintingBusiness;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ArtworkAndPaletteTest extends TestCase
{
    use RefreshDatabase;

    private PrintingBusiness $ink;
    private PrintingBusiness $thread;
    private User $customer;
    private User $otherCustomer;
    private User $inkDesigner;
    private User $threadAdmin;
    private Order $order;
    private OrderItem $orderItem;
    private DesignProject $project;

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

        $this->inkDesigner = new User([
            'name' => 'Ink Designer',
            'email' => 'designer@example.test',
            'password' => 'local-test-password',
            'role' => User::ROLE_DESIGNER_PREPRESS,
        ]);
        $this->inkDesigner->managedBusiness()->associate($this->ink);
        $this->inkDesigner->save();

        $this->threadAdmin = new User([
            'name' => 'Threadline Admin',
            'email' => 'thread@example.test',
            'password' => 'local-test-password',
            'role' => User::ROLE_BUSINESS_ADMIN,
        ]);
        $this->threadAdmin->managedBusiness()->associate($this->thread);
        $this->threadAdmin->save();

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

        $this->order = new Order(['status' => Order::STATUS_SUBMITTED]);
        $this->order->customer()->associate($this->customer);
        $this->order->business()->associate($this->ink);
        $this->order->save();

        $this->orderItem = $this->order->items()->create([
            'product_variant_id' => $variant->id,
            'quantity' => 24,
            'specifications' => 'Front wrap print',
        ]);

        $template = DesignTemplate::create([
            'name' => 'Mug Wrap Badge',
            'category' => 'Mug',
            'default_width' => 210,
            'default_height' => 90,
            'layout' => [
                ['kind' => 'shape', 'x' => 20, 'y' => 15, 'width' => 170, 'height' => 60, 'color' => '#EDDFCE', 'content' => 'rect'],
                ['kind' => 'text', 'x' => 45, 'y' => 35, 'width' => 120, 'height' => 18, 'color' => '#842E25', 'font_size' => 18, 'content' => 'CHHAPA'],
            ],
        ]);

        $this->project = $template->instantiate($this->customer, 'Autumn Mug Project', $variant);
    }

    public function test_replacement_upload_creates_v2_while_preserving_v1_files_and_records(): void
    {
        $file1 = UploadedFile::fake()->image('artwork-first.png', 200, 100);
        $file2 = UploadedFile::fake()->image('artwork-second.png', 300, 150);

        $this->actingAs($this->customer)
            ->post(route('order-items.artwork.store', [$this->order, $this->orderItem]), [
                'file' => $file1,
                'notes' => 'Initial logo upload',
            ])
            ->assertRedirect(route('order-items.artwork.index', [$this->order, $this->orderItem]));

        $this->actingAs($this->customer)
            ->post(route('order-items.artwork.store', [$this->order, $this->orderItem]), [
                'file' => $file2,
                'notes' => 'Higher resolution replacement',
            ])
            ->assertRedirect(route('order-items.artwork.index', [$this->order, $this->orderItem]));

        $versions = $this->orderItem->artworkVersions()->get();
        $this->assertCount(2, $versions);

        $v2 = $versions->firstWhere('version', 2);
        $v1 = $versions->firstWhere('version', 1);

        $this->assertNotNull($v1);
        $this->assertNotNull($v2);
        $this->assertSame('artwork-first.png', $v1->original_name);
        $this->assertSame('artwork-second.png', $v2->original_name);
        $this->assertNotSame($v1->snapshot_path, $v2->snapshot_path);

        Storage::disk('local')->assertExists($v1->snapshot_path);
        Storage::disk('local')->assertExists($v2->snapshot_path);

        $this->get(route('order-items.artwork.index', [$this->order, $this->orderItem]))
            ->assertOk()
            ->assertSee('v1')
            ->assertSee('v2')
            ->assertSee('artwork-first.png')
            ->assertSee('artwork-second.png');

        // Both the customer and the owning business's designer can download v1 and v2
        $this->actingAs($this->customer)->get(route('artwork-versions.download', $v1))->assertOk();
        $this->actingAs($this->inkDesigner)->get(route('artwork-versions.download', $v1))->assertOk();
        $this->actingAs($this->inkDesigner)->get(route('artwork-versions.download', $v2))->assertOk();
    }

    public function test_unauthorized_and_cross_business_artwork_downloads_return_403(): void
    {
        $file = UploadedFile::fake()->image('private-proof.png', 180, 120);

        $this->actingAs($this->customer)
            ->post(route('order-items.artwork.store', [$this->order, $this->orderItem]), [
                'file' => $file,
            ])
            ->assertRedirect();

        $version = ArtworkVersion::sole();
        $asset = DesignAsset::sole();

        // Guest redirected to login
        auth()->logout();
        $this->get(route('artwork-versions.download', $version))->assertRedirect(route('login'));
        $this->get(route('assets.download', $asset))->assertRedirect(route('login'));

        // Another customer gets 403
        $this->actingAs($this->otherCustomer)->get(route('artwork-versions.download', $version))->assertForbidden();
        $this->actingAs($this->otherCustomer)->get(route('assets.download', $asset))->assertForbidden();
        $this->actingAs($this->otherCustomer)
            ->get(route('order-items.artwork.index', [$this->order, $this->orderItem]))
            ->assertForbidden();

        // Threadline staff cannot read, download, or upload to Ink & Clay's order item
        $this->actingAs($this->threadAdmin)->get(route('artwork-versions.download', $version))->assertForbidden();
        $this->actingAs($this->threadAdmin)->get(route('assets.download', $asset))->assertForbidden();
        $this->actingAs($this->threadAdmin)
            ->get(route('order-items.artwork.index', [$this->order, $this->orderItem]))
            ->assertForbidden();
        $this->actingAs($this->threadAdmin)
            ->post(route('order-items.artwork.store', [$this->order, $this->orderItem]), [
                'file' => UploadedFile::fake()->image('tamper.png', 50, 50),
            ])
            ->assertForbidden();
    }

    public function test_invalid_mime_type_and_oversized_files_are_rejected(): void
    {
        $disallowed = UploadedFile::fake()->create('script.html', 12, 'text/html');
        $oversized = UploadedFile::fake()->create('huge.png', 10241, 'image/png');

        $this->actingAs($this->customer)
            ->post(route('designs.assets.store', $this->project), ['file' => $disallowed])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->customer)
            ->post(route('designs.assets.store', $this->project), ['file' => $oversized])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->customer)
            ->post(route('order-items.artwork.store', [$this->order, $this->orderItem]), ['file' => $disallowed])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('design_assets', 0);
        $this->assertDatabaseCount('artwork_versions', 0);
    }

    public function test_whiteboard_snapshot_creates_version_and_links_asset(): void
    {
        $pngBytes = $this->createPngBytes([[132, 46, 37], [39, 36, 31]]);
        $dataUrl = 'data:image/png;base64,'.base64_encode($pngBytes);

        $this->actingAs($this->customer)
            ->postJson(route('designs.versions.store', $this->project), [
                'snapshot_data' => $dataUrl,
                'notes' => 'Whiteboard export v1',
            ])
            ->assertCreated()
            ->assertJsonPath('version.version', 1);

        $version = ArtworkVersion::sole();
        $this->assertSame($this->project->id, $version->design_project_id);
        Storage::disk('local')->assertExists($version->snapshot_path);

        $this->get(route('designs.artwork.index', $this->project))
            ->assertOk()
            ->assertSee('v1')
            ->assertSee('Whiteboard export v1');
    }

    public function test_palette_extraction_persistence_and_application_to_design_elements(): void
    {
        $pngBytes = $this->createPngBytes([
            [132, 46, 37],  // #842E25
            [39, 36, 31],   // #27241F
            [237, 223, 206] // #EDDFCE
        ]);

        $tempPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'chhapa_palette_test.png';
        file_put_contents($tempPath, $pngBytes);
        $uploaded = new UploadedFile($tempPath, 'brand-art.png', 'image/png', null, true);

        $this->actingAs($this->customer)
            ->post(route('palettes.extract'), [
                'name' => 'Extracted Brand',
                'design_project_id' => $this->project->id,
                'file' => $uploaded,
            ])
            ->assertRedirect(route('palettes.index'));

        @unlink($tempPath);

        $palette = ColorPalette::with('colors')->sole();
        $this->assertSame('Extracted Brand', $palette->name);
        $this->assertSame($this->project->id, $palette->design_project_id);
        $this->assertGreaterThanOrEqual(2, $palette->colors->count());
        foreach ($palette->colors as $color) {
            $this->assertTrue($color->isValid());
        }

        // Apply saved palette to the DesignProject's editable elements
        $this->actingAs($this->customer)
            ->postJson(route('palettes.apply', [$palette, $this->project]), [])
            ->assertOk();

        $reopened = $this->project->fresh('elements');
        $paletteHexes = $palette->colors->pluck('hex_value')->all();

        foreach ($reopened->elements as $index => $element) {
            $this->assertSame($palette->id, $element->color_palette_id);
            $this->assertSame($paletteHexes[$index % count($paletteHexes)], $element->color);
        }

        // Saved palettes remain available when reopening both the palette panel and whiteboard
        $this->get(route('palettes.index'))->assertOk()->assertSee('Extracted Brand');
        $this->get(route('designs.show', $this->project))->assertOk()->assertSee('Extracted Brand');

        // Another user cannot apply or delete the palette
        $this->actingAs($this->otherCustomer)
            ->post(route('palettes.apply', [$palette, $this->project]), [])
            ->assertForbidden();
        $this->actingAs($this->otherCustomer)
            ->delete(route('palettes.destroy', $palette))
            ->assertForbidden();
    }

    public function test_custom_palette_creation_and_hex_validation(): void
    {
        $this->actingAs($this->customer)
            ->post(route('palettes.store'), [
                'name' => 'Bad Hex',
                'colors' => ['not-a-hex'],
            ])
            ->assertSessionHasErrors('colors.0');

        $this->actingAs($this->customer)
            ->post(route('palettes.store'), [
                'name' => 'Studio Warmth',
                'design_project_id' => $this->project->id,
                'colors' => ['#842e25', '#27241f', '#eddfce'],
            ])
            ->assertRedirect(route('palettes.index'));

        $palette = ColorPalette::with('colors')->sole();
        $this->assertSame(['#842E25', '#27241F', '#EDDFCE'], $palette->colors->pluck('hex_value')->all());
        $this->assertTrue(PaletteColor::firstOrFail()->isValid());

        $this->actingAs($this->customer)
            ->put(route('palettes.update', $palette), [
                'name' => 'Updated Studio Warmth',
                'colors' => ['#112233', '#445566'],
            ])
            ->assertRedirect(route('palettes.index'));

        $this->assertSame('Updated Studio Warmth', $palette->fresh()->name);
        $this->assertSame(['#112233', '#445566'], $palette->fresh('colors')->colors->pluck('hex_value')->all());

        $this->actingAs($this->customer)
            ->post(route('palettes.apply', [$palette, $this->project]), [])
            ->assertRedirect(route('designs.show', $this->project));

        $this->assertSame($palette->id, $this->project->elements()->firstOrFail()->color_palette_id);

        $this->actingAs($this->customer)
            ->delete(route('palettes.destroy', $palette))
            ->assertRedirect(route('palettes.index'));

        $this->assertDatabaseMissing('color_palettes', ['id' => $palette->id]);
        $this->assertNull($this->project->elements()->firstOrFail()->color_palette_id);
        $this->assertSame('#112233', $this->project->elements()->firstOrFail()->color);
    }

    public function test_referenced_assets_are_retained_and_svg_pdf_downloads_stay_attachments(): void
    {
        $svg = UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10" height="10"/></svg>');

        $this->actingAs($this->customer)
            ->post(route('order-items.artwork.store', [$this->order, $this->orderItem]), [
                'file' => $svg,
                'notes' => 'Vector print file',
            ])
            ->assertRedirect();

        $asset = DesignAsset::sole();
        $version = ArtworkVersion::sole();

        $this->assertTrue($asset->validate());

        // Cannot delete asset referenced by an ArtworkVersion
        $this->actingAs($this->customer)
            ->delete(route('assets.destroy', $asset))
            ->assertSessionHasErrors('asset');
        $this->assertDatabaseHas('design_assets', ['id' => $asset->id]);

        // Even with ?inline=1, non-raster SVG must be downloaded as attachment with nosniff
        $download = $this->actingAs($this->customer)
            ->get(route('artwork-versions.download', ['version' => $version, 'inline' => 1]))
            ->assertOk();
        $download->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
    }

    public function test_asset_upload_works_for_poster_and_tshirt_design_projects(): void
    {
        foreach (['Poster' => [287, 410], 'T-shirt' => [280, 350]] as $category => [$w, $h]) {
            $project = new DesignProject(['title' => "$category Design", 'width' => $w, 'height' => $h]);
            $project->owner()->associate($this->customer);
            $project->save();

            $file = UploadedFile::fake()->image(strtolower($category).'.png', 120, 120);

            $this->actingAs($this->customer)
                ->postJson(route('designs.assets.store', $project), ['file' => $file])
                ->assertCreated()
                ->assertJsonPath('asset.is_raster', true);
        }
    }

    /**
     * Build a real valid PNG binary with distinct color bands using PHP GD.
     *
     * @param  list<array{0: int, 1: int, 2: int}>  $rgbBands
     */
    private function createPngBytes(array $rgbBands): string
    {
        $width = 60;
        $height = 60;
        $img = imagecreatetruecolor($width, $height);
        $bandWidth = max(1, intdiv($width, count($rgbBands)));

        foreach ($rgbBands as $index => [$r, $g, $b]) {
            $color = imagecolorallocate($img, $r, $g, $b);
            $x1 = $index * $bandWidth;
            $x2 = ($index === count($rgbBands) - 1) ? ($width - 1) : (($index + 1) * $bandWidth - 1);
            imagefilledrectangle($img, $x1, 0, $x2, $height - 1, $color);
        }

        ob_start();
        imagepng($img);
        $bytes = ob_get_clean();
        imagedestroy($img);

        return (string) $bytes;
    }
}
