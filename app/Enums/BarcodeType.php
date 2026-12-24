<?php

namespace App\Enums;

enum BarcodeType: string
{
    case Item = 'item';
    case Supplier = 'supplier';
    case Internal = 'internal';
    case Batch = 'batch';
    case Location = 'location';

    public function label(): string
    {
        return match ($this) {
            self::Item => 'Item Barcode',
            self::Supplier => 'Supplier Barcode',
            self::Internal => 'Internal Barcode',
            self::Batch => 'Batch Barcode',
            self::Location => 'Location Barcode',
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
