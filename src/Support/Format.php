<?php

namespace DazzaDev\SifenKude\Support;

/**
 * Paraguayan number, date and CDC formats for the KuDE.
 */
class Format
{
    /**
     * Amount with dot thousands and comma decimals, without decimals in guaraníes
     */
    public static function amount(?string $value, bool $guarani = true): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return number_format((float) $value, $guarani ? 0 : 2, ',', '.');
    }

    /**
     * Number keeping only its significant decimals (quantities, rates)
     */
    public static function number(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        [$integer, $decimals] = array_pad(explode('.', $value, 2), 2, '');
        $decimals = rtrim($decimals, '0');

        return number_format((float) $integer, 0, ',', '.').($decimals !== '' ? ','.$decimals : '');
    }

    /**
     * Date (AAAA-MM-DD) or date and time (AAAA-MM-DDThh:mm:ss) as DD-MM-AAAA [hh:mm:ss]
     */
    public static function date(?string $value): string
    {
        if ($value === null || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}:\d{2}:\d{2}))?/', $value, $parts)) {
            return (string) $value;
        }

        return "{$parts[3]}-{$parts[2]}-{$parts[1]}".(isset($parts[4]) ? ' '.$parts[4] : '');
    }

    /**
     * CDC in eleven groups of four digits
     */
    public static function cdc(string $cdc): string
    {
        return implode(' ', str_split($cdc, 4));
    }
}
