<?php

namespace App\Enums;

enum GrnStatus: string
{
    case Draft = 'draft';
    case Received = 'received';
    case PartiallyReceived = 'partially_received';
    case FullyReceived = 'fully_received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Received => 'Received',
            self::PartiallyReceived => 'Partially Received',
            self::FullyReceived => 'Fully Received',
            self::Cancelled => 'Cancelled',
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
