<?php

namespace App\Enums;

enum BinType: string
{
    case Standard = 'standard';
    case BulkStorage = 'bulk_storage';
    case ColdStorage = 'cold_storage';
    case Quarantine = 'quarantine';
    case DamagedGoods = 'damaged_goods';
    case Returns = 'returns';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Standard => 'Standard',
            self::BulkStorage => 'Bulk Storage',
            self::ColdStorage => 'Cold Storage',
            self::Quarantine => 'Quarantine',
            self::DamagedGoods => 'Damaged Goods',
            self::Returns => 'Returns',
            self::Other => 'Other',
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
