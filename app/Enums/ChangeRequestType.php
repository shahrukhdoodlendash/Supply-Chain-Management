<?php

namespace App\Enums;

enum ChangeRequestType: string
{
    case Amendment = 'amendment';
    case Cancellation = 'cancellation';

    public function label(): string
    {
        return match ($this) {
            self::Amendment => 'Amendment',
            self::Cancellation => 'Cancellation',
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
