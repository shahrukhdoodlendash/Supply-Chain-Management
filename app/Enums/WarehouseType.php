<?php

namespace App\Enums;

enum WarehouseType: string
{
    case Central = 'central';
    case Regional = 'regional';
    case Branch = 'branch';
    case Transit = 'transit';

    public function label(): string
    {
        return match ($this) {
            self::Central => 'Central Warehouse',
            self::Regional => 'Regional Warehouse',
            self::Branch => 'Branch Warehouse',
            self::Transit => 'Transit Warehouse',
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
