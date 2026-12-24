<?php

namespace App\Enums;

enum ItemRole: string
{
    case Standalone = 'standalone';
    case Parent = 'parent';
    case Variant = 'variant';
    case Packaging = 'packaging';

    public function label(): string
    {
        return match ($this) {
            self::Standalone => 'Standalone stock SKU',
            self::Parent => 'Parent / product family',
            self::Variant => 'Brand or pack variant',
            self::Packaging => 'Separate packaging SKU',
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
