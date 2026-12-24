<?php

namespace App\Enums;

enum AdjustmentReason: string
{
    case DamagedStock = 'damaged_stock';
    case ExpiredStock = 'expired_stock';
    case MissingStock = 'missing_stock';
    case ExcessStock = 'excess_stock';
    case DataCorrection = 'data_correction';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::DamagedStock => 'Damaged Stock',
            self::ExpiredStock => 'Expired Stock',
            self::MissingStock => 'Missing Stock',
            self::ExcessStock => 'Excess Stock',
            self::DataCorrection => 'Data Correction',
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
