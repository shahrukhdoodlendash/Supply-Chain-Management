<?php

namespace App\Enums;

enum ItemClassification: string
{
    case Consumable = 'consumable';
    case NonConsumable = 'non_consumable';
    case RawMaterial = 'raw_material';
    case FinishedGoods = 'finished_goods';
    case SpareParts = 'spare_parts';
    case GeneralSupplies = 'general_supplies';

    public function label(): string
    {
        return match ($this) {
            self::Consumable => 'Consumable',
            self::NonConsumable => 'Non-consumable',
            self::RawMaterial => 'Raw Material',
            self::FinishedGoods => 'Finished Goods',
            self::SpareParts => 'Spare Parts',
            self::GeneralSupplies => 'General Supplies',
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
