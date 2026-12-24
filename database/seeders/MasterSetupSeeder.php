<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Currency;
use App\Models\ItemCategory;
use App\Models\Unit;
use App\Services\SettingService;
use Illuminate\Database\Seeder;

class MasterSetupSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $currencies = [
            ['code' => 'PKR', 'name' => 'Pakistani Rupee', 'symbol' => 'Rs', 'decimal_precision' => 2, 'exchange_rate' => 1.000000, 'is_default' => true, 'is_active' => true],
            ['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_precision' => 2, 'exchange_rate' => 278.500000, 'is_default' => false, 'is_active' => true],
            ['code' => 'GBP', 'name' => 'British Pound', 'symbol' => '£', 'decimal_precision' => 2, 'exchange_rate' => 352.000000, 'is_default' => false, 'is_active' => true],
            ['code' => 'AED', 'name' => 'UAE Dirham', 'symbol' => 'AED', 'decimal_precision' => 2, 'exchange_rate' => 75.800000, 'is_default' => false, 'is_active' => true],
        ];

        $defaultCurrency = null;

        foreach ($currencies as $currencyData) {
            $currency = Currency::query()->updateOrCreate(
                ['code' => $currencyData['code']],
                $currencyData
            );

            if ($currency->is_default) {
                $defaultCurrency = $currency;
            }
        }

        $units = [
            ['name' => 'Pieces', 'abbreviation' => 'PCS', 'description' => 'Individual discrete items', 'dimension' => 'count'],
            ['name' => 'Kilograms', 'abbreviation' => 'KG', 'description' => 'Weight measured in kilograms', 'dimension' => 'mass'],
            ['name' => 'Grams', 'abbreviation' => 'G', 'description' => 'Weight measured in grams', 'dimension' => 'mass'],
            ['name' => 'Litres', 'abbreviation' => 'L', 'description' => 'Liquid volume in litres', 'dimension' => 'volume'],
            ['name' => 'Millilitres', 'abbreviation' => 'ML', 'description' => 'Liquid volume in millilitres', 'dimension' => 'volume'],
            ['name' => 'Boxes', 'abbreviation' => 'BOX', 'description' => 'Packed boxes', 'dimension' => 'count'],
            ['name' => 'Cartons', 'abbreviation' => 'CTN', 'description' => 'Master shipping cartons', 'dimension' => 'count'],
            ['name' => 'Packs', 'abbreviation' => 'PK', 'description' => 'Retail or bulk packs', 'dimension' => 'count'],
            ['name' => 'Bottles', 'abbreviation' => 'BTL', 'description' => 'Bottled items', 'dimension' => 'count'],
            ['name' => 'Metres', 'abbreviation' => 'M', 'description' => 'Length in metres', 'dimension' => 'length'],
            ['name' => 'Feet', 'abbreviation' => 'FT', 'description' => 'Length in feet', 'dimension' => 'length'],
        ];

        foreach ($units as $unitData) {
            Unit::query()->updateOrCreate(
                ['abbreviation' => $unitData['abbreviation']],
                array_merge($unitData, ['is_active' => true])
            );
        }

        $categories = [
            ['code' => 'RAW', 'name' => 'Raw Materials', 'description' => 'Core materials used in production or operations'],
            ['code' => 'CON', 'name' => 'Consumables', 'description' => 'Items consumed during routine operations'],
            ['code' => 'SPR', 'name' => 'Spare Parts', 'description' => 'Maintenance and replacement components'],
            ['code' => 'FIN', 'name' => 'Finished Goods', 'description' => 'Completed items ready for distribution'],
            ['code' => 'GEN', 'name' => 'General Supplies', 'description' => 'Office and facility general supplies'],
        ];

        foreach ($categories as $categoryData) {
            ItemCategory::query()->updateOrCreate(
                ['code' => $categoryData['code']],
                array_merge($categoryData, ['is_active' => true])
            );
        }

        $cities = [
            ['code' => 'KHI', 'name' => 'Karachi', 'state_province' => 'Sindh', 'country' => 'Pakistan'],
            ['code' => 'LHR', 'name' => 'Lahore', 'state_province' => 'Punjab', 'country' => 'Pakistan'],
            ['code' => 'ISB', 'name' => 'Islamabad', 'state_province' => 'Islamabad Capital Territory', 'country' => 'Pakistan'],
            ['code' => 'RWP', 'name' => 'Rawalpindi', 'state_province' => 'Punjab', 'country' => 'Pakistan'],
            ['code' => 'FSD', 'name' => 'Faisalabad', 'state_province' => 'Punjab', 'country' => 'Pakistan'],
            ['code' => 'MUX', 'name' => 'Multan', 'state_province' => 'Punjab', 'country' => 'Pakistan'],
            ['code' => 'PEW', 'name' => 'Peshawar', 'state_province' => 'Khyber Pakhtunkhwa', 'country' => 'Pakistan'],
            ['code' => 'UET', 'name' => 'Quetta', 'state_province' => 'Balochistan', 'country' => 'Pakistan'],
        ];

        foreach ($cities as $cityData) {
            City::query()->updateOrCreate(
                ['code' => $cityData['code']],
                array_merge($cityData, ['is_active' => true])
            );
        }

        $settings = app(SettingService::class);
        $defaults = [
            ['group' => 'organization', 'key' => 'organization_name', 'value' => 'Enterprise SCM', 'type' => 'string', 'label' => 'Organization Name', 'is_public' => true],
            ['group' => 'organization', 'key' => 'organization_logo', 'value' => null, 'type' => 'file', 'label' => 'Organization Logo', 'is_public' => true],
            ['group' => 'organization', 'key' => 'organization_address', 'value' => null, 'type' => 'text', 'label' => 'Organization Address', 'is_public' => false],
            ['group' => 'organization', 'key' => 'contact_number', 'value' => null, 'type' => 'string', 'label' => 'Contact Number', 'is_public' => false],
            ['group' => 'organization', 'key' => 'email_address', 'value' => 'admin@gmail.com', 'type' => 'email', 'label' => 'Email Address', 'is_public' => false],
            ['group' => 'localization', 'key' => 'default_currency_id', 'value' => $defaultCurrency?->id, 'type' => 'integer', 'label' => 'Default Currency', 'is_public' => true],
            ['group' => 'localization', 'key' => 'timezone', 'value' => config('app.timezone', 'UTC'), 'type' => 'string', 'label' => 'Timezone', 'is_public' => true],
            ['group' => 'localization', 'key' => 'date_format', 'value' => 'd M Y', 'type' => 'string', 'label' => 'Date Format', 'is_public' => true],
            ['group' => 'localization', 'key' => 'time_format', 'value' => 'H:i', 'type' => 'string', 'label' => 'Time Format', 'is_public' => true],
            ['group' => 'system', 'key' => 'system_name', 'value' => 'Supply Chain Management', 'type' => 'string', 'label' => 'System Name', 'is_public' => true],
            ['group' => 'system', 'key' => 'system_description', 'value' => 'Centralized master setup, catalog, warehouse, and access management platform.', 'type' => 'text', 'label' => 'System Description', 'is_public' => true],
        ];

        foreach ($defaults as $setting) {
            if ($settings->get($setting['key']) === null) {
                $settings->set(
                    $setting['key'],
                    $setting['value'],
                    $setting['group'],
                    $setting['type'],
                    $setting['label'],
                    $setting['is_public']
                );
            }
        }
    }
}
