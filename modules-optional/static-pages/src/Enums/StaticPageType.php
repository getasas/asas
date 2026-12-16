<?php

namespace Modules\StaticPages\Enums;

enum StaticPageType: string
{
    case ABOUT_US        = 'about_us';
    case TERMS           = 'terms';
    case PRIVACY_POLICY  = 'privacy_policy';
    case WARRANTY_POLICY = 'warranty_policy';
    case RETURN_POLICY   = 'return_policy';
    case SHIPPING_POLICY = 'shipping_policy';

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
