<?php

namespace App\Enums;

enum ReturnReason: string
{
    case Damaged = 'damaged';
    case Defective = 'defective';
    case Expired = 'expired';
    case IncorrectItem = 'incorrect_item';
    case ExcessDelivery = 'excess_delivery';
    case QualityRejection = 'quality_rejection';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Damaged => 'Damaged',
            self::Defective => 'Defective',
            self::Expired => 'Expired',
            self::IncorrectItem => 'Incorrect Item',
            self::ExcessDelivery => 'Excess Delivery',
            self::QualityRejection => 'Quality Rejection',
            self::Other => 'Other',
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
