<?php

namespace Tests\Unit;

use App\PhoneNumber;
use PHPUnit\Framework\TestCase;

/** One example for each rule. */
class PhoneNumberTest extends TestCase
{
    public function test_known_spellings()
    {
        foreach ([
            '0151 / 123 45-67' => '+491511234567',
            '0049 (0) 151 1234567' => '+491511234567',
            "\u{202A}+49\u{00A0}151 1234567\u{202C}" => '+491511234567', //copied from the contacts of a phone
            '+43 (0664) 1234567' => '+436641234567',
            '+39 06 1234567' => '+39061234567', //in Italy the 0 belongs to the number
        ] as $input => $stored) {
            $this->assertSame($stored, PhoneNumber::normalize($input), $input);
            $this->assertSame($stored, PhoneNumber::normalize(PhoneNumber::format($stored)), 'the text is shown in the form and sent back');
        }
        $this->assertSame('+49 151 1234567', PhoneNumber::format('+491511234567'));
        $this->assertSame('+352 621123456', PhoneNumber::format('+352621123456'));
    }

    public function test_unclear_input()
    {
        foreach (['', '0151 123', '151 1234567', '0151 1234567 / 0170 1234567', '0170 1234567/8', '+49 170 1234567-8', '00151 12345678', '0151 1234567 privat'] as $input) {
            $this->assertNull(PhoneNumber::normalize($input), $input);
            $this->assertSame($input, PhoneNumber::format($input));
        }
    }

    public function test_old_numbers_need_a_country_code_or_a_german_mobile_prefix()
    {
        foreach (['0151 1234567', '+48 501 234 567'] as $clear) {
            $this->assertNotNull(PhoneNumber::normalize($clear, true), $clear);
        }
        foreach (['0664 1234567', '+385 091 1234567'] as $guess) { //may be from Austria, the 0 may be too much
            $this->assertNotNull(PhoneNumber::normalize($guess), $guess);
            $this->assertNull(PhoneNumber::normalize($guess, true), $guess);
        }
    }
}
