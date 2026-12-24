<?php

namespace App\Enums;

enum QcResponseType: string
{
    case PassFail = 'pass_fail';
    case YesNo = 'yes_no';
    case Numeric = 'numeric';
    case Text = 'text';
    case MultipleChoice = 'multiple_choice';

    public function label(): string
    {
        return match ($this) {
            self::PassFail => 'Pass / Fail',
            self::YesNo => 'Yes / No',
            self::Numeric => 'Numeric Value',
            self::Text => 'Text',
            self::MultipleChoice => 'Multiple Choice',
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
