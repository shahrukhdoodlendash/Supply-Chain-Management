<?php

namespace App\Enums;

enum UnitDimension: string
{
    case Count = 'count';
    case Mass = 'mass';
    case Length = 'length';
    case Volume = 'volume';
    case Area = 'area';

    public function label(): string
    {
        return match ($this) {
            self::Count => 'Count / Quantity',
            self::Mass => 'Mass / Weight',
            self::Length => 'Length',
            self::Volume => 'Volume',
            self::Area => 'Area',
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
