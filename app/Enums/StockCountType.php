<?php

namespace App\Enums;

enum StockCountType: string
{
    case FullWarehouse = 'full_warehouse';
    case Zone = 'zone';
    case Location = 'location';
    case Item = 'item';
    case ScheduledCycle = 'scheduled_cycle';
    case AdHoc = 'ad_hoc';

    public function label(): string
    {
        return match ($this) {
            self::FullWarehouse => 'Full Warehouse Count',
            self::Zone => 'Zone Count',
            self::Location => 'Location Count',
            self::Item => 'Item Count',
            self::ScheduledCycle => 'Scheduled Cycle Count',
            self::AdHoc => 'Ad-hoc Count',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
