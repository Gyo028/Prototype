<?php

use App\Models\DesignTheme;
use App\Models\EventType;
use App\Models\LayoutAsset;

/** The migration that moved chairs and tables out of Furniture. */
function seatingTablesMigration(): object
{
    return require database_path('migrations/2026_12_10_000001_split_seating_and_tables_asset_categories.php');
}

test('chairs and tables move out of Furniture, and theme slots follow', function () {
    $chair = LayoutAsset::create(['asset_name' => 'Rattan Chairs', 'asset_category' => 'Furniture']);
    $stool = LayoutAsset::create(['asset_name' => 'Bar Stool', 'asset_category' => 'Furniture']);
    $table = LayoutAsset::create(['asset_name' => 'Round Table', 'asset_category' => 'Furniture']);
    $sofa = LayoutAsset::create(['asset_name' => 'Lounge Sofa', 'asset_category' => 'Furniture']);
    $arch = LayoutAsset::create(['asset_name' => 'Entrance Arch', 'asset_category' => 'Structures']);

    $theme = DesignTheme::create([
        'theme_name' => 'Old Theme',
        'event_type_id' => EventType::firstOrCreate(['event_type_name' => 'Wedding'])->event_type_id,
        'max_guests' => 200,
        'venue' => 'indoor',
        'style' => 'Classic',
        'grid_config' => ['slots' => [
            ['key' => 'backdrop', 'label' => 'Backdrop', 'category' => 'Structures', 'defaultAssetId' => $arch->asset_id],
            ['key' => 'seating', 'label' => 'Seating', 'category' => 'Furniture', 'defaultAssetId' => $chair->asset_id],
            ['key' => 'tables', 'label' => 'Tables', 'category' => 'Furniture', 'defaultAssetId' => $table->asset_id],
        ]],
    ]);

    seatingTablesMigration()->up();

    expect($chair->fresh()->asset_category)->toBe('Seating')
        ->and($stool->fresh()->asset_category)->toBe('Seating')
        ->and($table->fresh()->asset_category)->toBe('Tables')
        ->and($sofa->fresh()->asset_category)->toBe('Furniture')
        ->and($arch->fresh()->asset_category)->toBe('Structures')
        ->and(array_column($theme->fresh()->slots(), 'category'))->toBe(['Structures', 'Seating', 'Tables']);
});

test('Seating and Tables are asset categories, and the only one-each ones', function () {
    expect(LayoutAsset::CATEGORIES)->toContain('Seating', 'Tables', 'Furniture')
        ->and(LayoutAsset::ONE_EACH)->toBe(['Seating', 'Tables']);
});

test('an existing database gets the standard chair and table, and themes lose their chair and table slots', function () {
    $migration = require database_path('migrations/2026_12_10_000002_add_is_standard_to_layout_assets_table.php');
    $migration->down();

    $chair = LayoutAsset::create(['asset_name' => 'Chiavari Chairs', 'asset_category' => 'Seating', 'price' => 45]);
    $arch = LayoutAsset::create(['asset_name' => 'Entrance Arch', 'asset_category' => 'Structures', 'price' => 6500]);
    $theme = DesignTheme::create([
        'theme_name' => 'Old Theme',
        'event_type_id' => EventType::firstOrCreate(['event_type_name' => 'Wedding'])->event_type_id,
        'max_guests' => 200,
        'venue' => 'indoor',
        'style' => 'Classic',
        'grid_config' => ['slots' => [
            ['key' => 'backdrop', 'label' => 'Backdrop', 'category' => 'Structures', 'defaultAssetId' => $arch->asset_id],
            ['key' => 'seating', 'label' => 'Seating', 'category' => 'Seating', 'defaultAssetId' => $chair->asset_id],
        ]],
    ]);

    $migration->up();

    $standard = LayoutAsset::where('is_standard', true)->get()->keyBy('asset_name');

    expect($standard->keys()->sort()->values()->all())->toBe(['Standard Chairs', 'Standard Tables'])
        ->and($standard['Standard Chairs']->asset_category)->toBe('Seating')
        ->and($standard['Standard Chairs']->price)->toBe('25.00')
        ->and($standard['Standard Tables']->guests_per_unit)->toBe(10)
        ->and($chair->fresh()->is_standard)->toBeFalse()
        ->and(array_column($theme->fresh()->slots(), 'key'))->toBe(['backdrop']);
});
