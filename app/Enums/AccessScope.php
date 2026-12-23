<?php

namespace App\Enums;

enum AccessScope: string
{
    case Organization = 'organization';
    case Warehouse = 'warehouse';
    case Branch = 'branch';

    public function label(): string
    {
        return match ($this) {
            self::Organization => 'Organization-wide Access',
            self::Warehouse => 'Warehouse-specific Access',
            self::Branch => 'Branch-specific Access',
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
