<?php

namespace App\Enums;

enum DisputeType: string
{
    case Missing = 'missing';
    case Damaged = 'damaged';
    case Rejected = 'rejected';
    case IncorrectItem = 'incorrect_item';

    public function label(): string
    {
        return match ($this) {
            self::Missing => 'Missing stock',
            self::Damaged => 'Damaged stock',
            self::Rejected => 'Rejected stock',
            self::IncorrectItem => 'Incorrect item received',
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
