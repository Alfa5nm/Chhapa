<?php

namespace Database\Seeders;

use App\Models\Machine;
use App\Models\PrintingBusiness;
use App\Models\WorkflowTemplate;
use Illuminate\Database\Seeder;

class EquipmentSeeder extends Seeder
{
    public function run(): void
    {
        $ink = PrintingBusiness::where('slug', 'ink-and-clay')->firstOrFail();
        $thread = PrintingBusiness::where('slug', 'threadline')->firstOrFail();
        foreach ([
            [$ink, 'MUG-01', 'Sublimation', 'Mug press', 220, 95, ['Print transfer', 'Wrap mug', 'Heat press', 'Cool and inspect']],
            [$ink, 'POSTER-01', 'Digital printing', 'Poster printer', 420, 594, ['Check paper', 'Print poster', 'Trim edges', 'Inspect print']],
            [$thread, 'TEE-01', 'Screen printing', 'Screen press', 280, 350, ['Prepare screen', 'Align shirt', 'Print', 'Cure ink']],
            [$thread, 'TEE-01', 'DTG', 'Garment printer', 280, 350, ['Pretreat shirt', 'Print design', 'Cure ink']],
        ] as [$business, $sku, $method, $name, $width, $height, $steps]) {
            $product = $business->products()->where('sku', $sku)->firstOrFail();
            $workflow = WorkflowTemplate::firstOrCreate([
                'printing_business_id' => $business->id, 'product_id' => $product->id, 'printing_method' => $method,
            ], ['name' => $product->category.' · '.$method]);
            if ($workflow->wasRecentlyCreated) {
                foreach ($steps as $step) {
                    $workflow->addStep($step);
                }
            }

            $machine = Machine::firstOrCreate(['printing_business_id' => $business->id, 'name' => $name], ['status' => 'active']);
            $machine->capabilities()->firstOrCreate(['method' => $method], ['max_width' => $width, 'max_height' => $height]);
            if ($machine->downtimes()->doesntExist() && $sku === 'MUG-01') {
                $machine->downtimes()->create([
                    'starts_at' => now()->addDay()->startOfDay()->setHour(10), 'ends_at' => now()->addDay()->startOfDay()->setHour(11),
                    'reason' => 'Check heating element',
                ]);
            }
        }
    }
}
