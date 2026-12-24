<?php

namespace App\Enums;

enum ReplenishmentStatus: string
{
    case Pending = 'pending';
    case Converted = 'converted';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Converted => 'Converted to PO',
            self::Dismissed => 'Dismissed',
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
