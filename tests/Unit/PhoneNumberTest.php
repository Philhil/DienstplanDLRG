<?php

namespace Tests\Unit;

use App\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function numbers()
    {
        $expected = '4915112345678';

        return [
            ['+4915112345678', $expected],
            ['+49 151 12345678', $expected],
            ["+49\u{00A0}151\u{00A0}12345678", $expected],
            ["\u{202A}+49 151 12345678\u{202C}", $expected],
            ['4915112345678', $expected],
            ['004915112345678', $expected],
            ['0151 12345678', $expected],
            ['0151/123 456-78', $expected],
            ['(0151) 12345678', $expected],
            ['+49 (0) 151 12345678', $expected],
            ['+49 0151 12345678', $expected],
            ['+43 664 1234567', '436641234567'],
            //nicht eindeutig oder keine Nummer
            ['151 12345678', null],
            ['4,91511E+12', null],
            ['0151 12345678 privat', null],
            ['0151 12345678 / 0711 123456', null],
            ['0151', null],
            ['Festnetz', null],
            ['', null],
            [null, null],
        ];
    }

    #[DataProvider('numbers')]
    public function test_Normalize($input, $expected)
    {
        $this->assertSame($expected, PhoneNumber::normalize($input));
    }
}
