<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Chairs and tables get their own asset categories, "Seating" and "Tables",
 * so every standard layout can hold exactly one of each. Furniture keeps the
 * rest (sofas, benches, lounges). Theme slots for seating and tables follow.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->moveAssets('Furniture', 'Seating', ['%chair%', '%seat%', '%stool%']);
        $this->moveAssets('Furniture', 'Tables', ['%table%']);
        $this->moveSlots(['seating' => 'Seating', 'tables' => 'Tables']);
    }

    public function down(): void
    {
        DB::table('layout_assets')->whereIn('asset_category', ['Seating', 'Tables'])->update(['asset_category' => 'Furniture']);
        $this->moveSlots(['seating' => 'Furniture', 'tables' => 'Furniture']);
    }

    /** @param  list<string>  $patterns  matched against the lower-cased asset name */
    private function moveAssets(string $from, string $to, array $patterns): void
    {
        DB::table('layout_assets')
            ->where('asset_category', $from)
            ->where(function ($query) use ($patterns) {
                foreach ($patterns as $pattern) {
                    $query->orWhereRaw('lower(asset_name) like ?', [$pattern]);
                }
            })
            ->update(['asset_category' => $to]);
    }

    /** @param  array<string, string>  $categories  slot key => category */
    private function moveSlots(array $categories): void
    {
        foreach (DB::table('design_themes')->whereNotNull('grid_config')->get(['theme_id', 'grid_config']) as $theme) {
            $config = json_decode((string) $theme->grid_config, true);

            if (! is_array($config) || ! is_array($config['slots'] ?? null)) {
                continue;
            }

            $changed = false;
            foreach ($config['slots'] as $i => $slot) {
                $key = is_array($slot) ? ($slot['key'] ?? null) : null;
                if (is_string($key) && isset($categories[$key]) && ($slot['category'] ?? null) !== $categories[$key]) {
                    $config['slots'][$i]['category'] = $categories[$key];
                    $changed = true;
                }
            }

            if ($changed) {
                DB::table('design_themes')->where('theme_id', $theme->theme_id)->update(['grid_config' => json_encode($config)]);
            }
        }
    }
};
