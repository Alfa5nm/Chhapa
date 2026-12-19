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
        foreach ([
            ['MUG-01', 'Sublimation', 'Mug press', 220, 95, ['Print transfer', 'Wrap mug', 'Heat press', 'Cool and inspect']],
            ['POSTER-01', 'Digital printing', 'Poster printer', 420, 594, ['Check paper', 'Print poster', 'Trim edges', 'Inspect print']],
        ] as [$sku, $method, $name, $width, $height, $steps]) {
            $product = $ink->products()->where('sku', $sku)->firstOrFail();
            $workflow = WorkflowTemplate::firstOrCreate([
                'printing_business_id' => $ink->id, 'product_id' => $product->id, 'printing_method' => $method,
            ], ['name' => $product->category.' · '.$method]);
            if ($workflow->wasRecentlyCreated) {
                foreach ($steps as $step) {
                    $workflow->addStep($step);
                }
            }

            $machine = Machine::firstOrCreate(['printing_business_id' => $ink->id, 'name' => $name], ['status' => 'active']);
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
