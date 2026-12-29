<?php

namespace App\Enums;

enum StockMovementType: string
{
    case GoodsReceipt = 'goods_receipt';
    case QcAcceptance = 'qc_acceptance';
    case QcRejection = 'qc_rejection';
    case Putaway = 'putaway';
    case StockAdjustment = 'stock_adjustment';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case ManualReceipt = 'manual_receipt';
    case SupplierReturn = 'supplier_return';
    case Reservation = 'reservation';
    case ReservationRelease = 'reservation_release';
    case Damage = 'damage';
    case Expiry = 'expiry';

    public function label(): string
    {
        return match ($this) {
            self::GoodsReceipt => 'Goods Receipt',
            self::QcAcceptance => 'QC Acceptance',
            self::QcRejection => 'QC Rejection',
            self::Putaway => 'Putaway',
            self::StockAdjustment => 'Stock Adjustment',
            self::TransferOut => 'Transfer Out',
            self::TransferIn => 'Transfer In',
            self::ManualReceipt => 'Manual Receipt',
            self::SupplierReturn => 'Supplier Return',
            self::Reservation => 'Stock Reservation',
            self::ReservationRelease => 'Reservation Release',
            self::Damage => 'Damage',
            self::Expiry => 'Expiry Write-off',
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
