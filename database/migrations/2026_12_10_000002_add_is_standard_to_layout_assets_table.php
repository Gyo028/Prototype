<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The standard chair and table: used on every standard layout when the
 * customer picks no other one. One per category (Seating, Tables), marked by
 * the Technical Admin. Theme default sets stop holding chairs and tables.
 *
 * A database that already has assets gets the two sample standard ones here;
 * a new one gets them from ServiceAssetSeeder.
 */
return new class extends Migration
{
    /** [name, category, description, price, guests per unit] */
    private const STANDARD = [
        ['Standard Chairs', 'Seating', 'Plastic chairs with cover.', 25, 1],
        ['Standard Tables', 'Tables', 'Plastic tables with cover.', 250, 10],
    ];

    public function up(): void
    {
        Schema::table('layout_assets', function (Blueprint $table) {
            $table->boolean('is_standard')->default(false)->after('guests_per_unit');
        });

        if (DB::table('layout_assets')->exists()) {
            foreach (self::STANDARD as [$name, $category, $description, $price, $perUnit]) {
                $hasStandard = DB::table('layout_assets')->where('asset_category', $category)->where('is_standard', true)->exists();
                $existing = DB::table('layout_assets')->whereRaw('lower(asset_name) = ?', [mb_strtolower($name)])->first();

                if ($existing === null) {
                    DB::table('layout_assets')->insert([
                        'asset_name' => $name,
                        'asset_category' => $category,
                        'description' => $description,
                        'price' => $price,
                        'pricing_type' => 'per_guest',
                        'guests_per_unit' => $perUnit,
                        'is_standard' => ! $hasStandard,
                        'status' => 'active',
                    ]);
                } elseif (! $hasStandard && $existing->asset_category === $category) {
                    DB::table('layout_assets')->where('asset_id', $existing->asset_id)->update(['is_standard' => true]);
                }
            }
        }

        $this->dropChairAndTableSlots();
    }

    public function down(): void
    {
        Schema::table('layout_assets', function (Blueprint $table) {
            $table->dropColumn('is_standard');
        });
    }

    /** Theme default sets: the seating and tables slots go (the standard ones are used instead). */
    private function dropChairAndTableSlots(): void
    {
        foreach (DB::table('design_themes')->whereNotNull('grid_config')->get(['theme_id', 'grid_config']) as $theme) {
            $config = json_decode((string) $theme->grid_config, true);

            if (! is_array($config) || ! is_array($config['slots'] ?? null)) {
                continue;
            }

            $slots = array_values(array_filter(
                $config['slots'],
                fn ($slot) => ! (is_array($slot) && in_array($slot['category'] ?? null, ['Seating', 'Tables'], true)),
            ));

            if (count($slots) !== count($config['slots'])) {
                $config['slots'] = $slots;
                DB::table('design_themes')->where('theme_id', $theme->theme_id)->update(['grid_config' => json_encode($config)]);
            }
        }
    }
};
