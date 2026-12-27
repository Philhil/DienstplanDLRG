<?php

namespace App;

/** Phone numbers are stored in the international format, e.g. +491511234567 (#176). */
class PhoneNumber
{
    /** The digits after +49: mobile numbers (015, 016, 017) or a landline number with its area code. */
    const GERMAN = '/^(1[5-7]\d{8,9}|[2-9]\d{5,10})$/D';

    /** Country codes with one or two digits, all others have three. */
    const COUNTRY_CODES = '1|7|2[07]|3[0-469]|4[013-9]|5[1-8]|6[0-6]|8[1246]|9[0-58]';

    /** Neighbours where the 0 of the area code is left out after the country code, as in Germany. */
    const DROPS_ZERO = '/^(\+(?:3[1-3]|4[134]))0/';

    /**
     * Numbers without a country code are German, foreign ones need it.
     *
     * @param  bool  $strict  without a country code only German mobile numbers, for old numbers nobody looks at again
     * @return string|null null if it is not clear which number is meant
     */
    public static function normalize($input, $strict = false)
    {
        $number = self::compact($input);
        //a short part at the end is an extension or a second number: 0170 1234567/8, 0170 1234567 (2)
        if (preg_match('/[\/)][^\d]*(\d[^\d]*){0,3}$/D', $number)) {
            return null;
        }
        //0170 1234567-8, only a German landline number has such an end: 0711 1234-0
        $hasShortEnd = preg_match('/[.\-\x{2010}-\x{2015}]\d$/uD', $number);

        $number = preg_replace('/^\(?(\+|00)/', '+', $number);
        if (str_starts_with($number, '+')) {
            $number = str_replace('(0)', '', $number);
        }
        $number = preg_replace('/[()\/.\-\x{2010}-\x{2015}]/u', '', $number);

        if (preg_match('/^(\+49|49(?=1[5-7]\d{8,9}$)|(?=0))0?(\d+)$/D', $number, $match)) {
            $isMobile = $match[2][0] === '1';
            $isClear = preg_match(self::GERMAN, $match[2]) && !($hasShortEnd && $isMobile) && (!$strict || $match[1] !== '' || $isMobile);

            return $isClear ? '+49' . $match[2] : null;
        }

        //00151 1234567 is rather a mistyped 0151 than a number in the USA
        if ($hasShortEnd || preg_match('/^\(?001[5-7]/', self::compact($input))) {
            return null;
        }
        $number = preg_replace(self::DROPS_ZERO, '$1', $number);
        //in other countries it is not clear whether the 0 belongs to the number, in Italy it does
        if ($strict && preg_match('/^\+(?!39)(?>' . self::COUNTRY_CODES . '|\d{3})0/', $number)) {
            return null;
        }

        return preg_match('/^\+[1-9]\d{6,14}$/D', $number) ? $number : null;
    }

    /** Whether both are the same text apart from spaces, e.g. the stored number and the one shown in the form. */
    public static function isSame($a, $b)
    {
        return self::compact($a) === self::compact($b);
    }

    /** Without spaces and the invisible characters that numbers copied from the contacts of a phone contain. */
    private static function compact($number)
    {
        return preg_replace('/[\p{Z}\p{Cf}\s]+/u', '', (string) $number) ?? '';
    }

    /** For reading, e.g. +49 151 1234567. Everything that is not in the stored format stays as it is. */
    public static function format($number)
    {
        if (!preg_match('/^\+(?=\d{7,15}$)(' . self::COUNTRY_CODES . '|\d{3})(\d{4,})$/D', (string) $number, $match)) {
            return $number;
        }
        [, $country, $rest] = $match;

        return '+' . $country . ' ' . ($country === '49' ? preg_replace('/^(1[5-7]\d)/', '$1 ', $rest) : $rest);
    }
}
