<?php

namespace App\Enums;

enum DisputeResolution: string
{
    case Accepted = 'accepted';
    case SupplierClaim = 'supplier_claim';
    case BranchAdjustmentRequired = 'branch_adjustment_required';
    case NoAction = 'no_action';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => 'Claim accepted',
            self::SupplierClaim => 'Supplier claim filed',
            self::BranchAdjustmentRequired => 'Branch adjustment required',
            self::NoAction => 'No action required',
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
