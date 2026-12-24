<?php

namespace App\Enums;

enum SupplierType: string
{
    case Manufacturer = 'manufacturer';
    case Distributor = 'distributor';
    case Wholesaler = 'wholesaler';
    case Retailer = 'retailer';
    case ServiceProvider = 'service_provider';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Manufacturer => 'Manufacturer',
            self::Distributor => 'Distributor',
            self::Wholesaler => 'Wholesaler',
            self::Retailer => 'Retailer',
            self::ServiceProvider => 'Service Provider',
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
