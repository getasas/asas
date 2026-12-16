<?php

namespace Modules\StaticPages\Enums;

enum FAQType: int
{
    case GENERAL               = 1;
    case ORDERS_AND_PAYMENT    = 2;
    case SHIPPING_AND_DELIVERY = 3;
    case RETURNS_AND_EXCHANGES = 4;
    case PRODUCTS              = 5;
    case ACCOUNT_AND_SUPPORT   = 6;

    public static function getValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function getLabels(): array
    {
        return array_column(self::cases(), 'name');
    }

    public static function getLabel($string): string
    {
        $enum = self::tryFrom($string);
        if ($enum) {
            $formatted = str_replace('_', ' ', strtolower($enum->name));
            $formatted = ucwords($formatted);

            return str_replace(' ', '', $formatted);
        }

        return '';
    }

    public static function getValue(string $label): ?int
    {
        foreach (self::cases() as $case) {
            if ($case->name === strtoupper($label)) {
                return $case->value;
            }
        }

        return null;
    }
}
