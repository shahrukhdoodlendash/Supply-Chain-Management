<?php

namespace App\Enums;

enum PickStrategy: string
{
    case Fifo = 'fifo';
    case Fefo = 'fefo';
    case Location = 'location';

    public function label(): string
    {
        return match ($this) {
            self::Fifo => 'FIFO (First In, First Out)',
            self::Fefo => 'FEFO (First Expired, First Out)',
            self::Location => 'Location Priority',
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
