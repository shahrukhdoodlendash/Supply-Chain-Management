<?php

namespace App\Enums;

enum QcResult: string
{
    case Pending = 'pending';
    case Passed = 'passed';
    case PartiallyPassed = 'partially_passed';
    case Failed = 'failed';
    case Quarantined = 'quarantined';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Passed => 'Passed',
            self::PartiallyPassed => 'Partially Passed',
            self::Failed => 'Failed',
            self::Quarantined => 'Quarantined',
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
