<?php

namespace App;

class PhoneNumber
{
    /**
     * Vereinheitlicht eine Telefonnummer auf internationale Schreibweise ohne Plus (z. B. 4915112345678).
     * Nicht eindeutige Eingaben werden nicht geraten, sondern ergeben null.
     */
    public static function normalize($value)
    {
        $value = preg_replace('/[\s\x{00A0}\x{200B}-\x{200F}\x{202A}-\x{202E}]+/u', '', (string) $value);
        if (!preg_match('/^\+?[0-9()\/.\-]+$/', $value ?? '')) {
            return null;
        }

        $value = preg_replace('/[^0-9+]/', '', str_replace('(0)', '', $value));
        if (str_starts_with($value, '+')) {
            $digits = substr($value, 1);
        } elseif (str_starts_with($value, '00')) {
            $digits = substr($value, 2);
        } elseif (str_starts_with($value, '0')) {
            $digits = '49' . substr($value, 1);
        } elseif (str_starts_with($value, '49')) {
            $digits = $value;
        } else {
            return null;
        }

        //+49 0151 ... -> +49 151 ...
        $digits = preg_replace('/^490+/', '49', $digits);

        return preg_match('/^[1-9][0-9]{7,14}$/', $digits) ? $digits : null;
    }
}
