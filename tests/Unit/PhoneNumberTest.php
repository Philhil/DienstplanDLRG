<?php

namespace Tests\Unit;

use App\PhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    public static function known()
    {
        $mobile = '+491511234567';

        return [
            [$mobile, $mobile, '+49 151 1234567'],
            ['0151 1234567', $mobile, '+49 151 1234567'],
            ['0151/123 45-67', $mobile, '+49 151 1234567'],
            ['0151.1234567', $mobile, '+49 151 1234567'],
            ["0151\u{2013}1234567", $mobile, '+49 151 1234567'],
            ['0049 151 1234567', $mobile, '+49 151 1234567'],
            ['+49 (0) 151 1234567', $mobile, '+49 151 1234567'],
            ['+49 (0)151 1234567', $mobile, '+49 151 1234567'],
            ['0049 (0) 151 1234567', $mobile, '+49 151 1234567'],
            ['+49 0151 1234567', $mobile, '+49 151 1234567'],
            ['(+49) 151 1234567', $mobile, '+49 151 1234567'],
            ['(0151) 1234567', $mobile, '+49 151 1234567'],
            ['(0)151 1234567', $mobile, '+49 151 1234567'],
            ['49 151 1234567', $mobile, '+49 151 1234567'],
            [" \u{202A}+49\u{00A0}151 1234567\u{202C}\n", $mobile, '+49 151 1234567'],
            ['0176 12345678', '+4917612345678', '+49 176 12345678'],
            ['07031 / 123456', '+497031123456', '+49 7031123456'],
            ['+43 664 1234567', '+436641234567', '+43 6641234567'],
            ['0041 (0)79 123 45 67', '+41791234567', '+41 791234567'],
            ['+43 0664 1234567', '+436641234567', '+43 6641234567'],
            ['+43 (0664) 1234567', '+436641234567', '+43 6641234567'],
            ['+352 621 123 456', '+352621123456', '+352 621123456'],
            ['+39 06 1234567', '+39061234567', '+39 061234567'], //in Italy the 0 belongs to the number
            ['+1 (212) 555-0100', '+12125550100', '+1 2125550100'],
        ];
    }

    #[DataProvider('known')]
    public function test_known_spellings($input, $stored, $text)
    {
        $this->assertSame($stored, PhoneNumber::normalize($input));
        $this->assertSame($stored, PhoneNumber::normalize($stored));
        $this->assertSame($text, PhoneNumber::format($stored));
        $this->assertSame($stored, PhoneNumber::normalize($text), 'the text is shown in the form and sent back');
    }

    public function test_old_numbers_need_a_country_code_or_a_german_mobile_prefix()
    {
        foreach (['0151 1234567', '49 151 1234567', '+49 7031 123456', '0043 664 1234567', '+39 06 1234567', '+48 501 234 567', '+49 711 1234-0'] as $clear) {
            $this->assertSame(PhoneNumber::normalize($clear), PhoneNumber::normalize($clear, true));
            $this->assertNotNull(PhoneNumber::normalize($clear, true));
        }
        //may be from Austria or Switzerland, or the 0 may be too much
        foreach (['0664 1234567', '079 123 45 67', '07031 123456', '+385 091 1234567'] as $guess) {
            $this->assertNotNull(PhoneNumber::normalize($guess));
            $this->assertNull(PhoneNumber::normalize($guess, true));
        }
    }

    public static function unclear()
    {
        return array_map(fn ($input) => [$input], ['', null, 'keine', '-', '110', '0151', '0151 123', '151 1234567', '1234567', '49 7031 123456', '43 664 1234567',
            '0151 1234567 / 0170 1234567', '0151 1234567 privat', '0170 1234567/8', '0170 1234567 / 81', '0170 1234567 (2)', '0170 1234567-8', '0170 1234567.8', '+49 (0)170 1234567-8', '+49 0170 1234567-8', '+49-170-1234567-8', '(+49) 170 1234567-8', '(0)170 1234567-8', '+43 664 1234567-8', '07031 123456/12', '00151 12345678', '0151 1234567+', '++491511234567', '+0151 1234567', '+49', '+49 151 1234567890', '0180 1234567',
            '00', '+', "0151 \xFF1234567", '+1234567890123456']);
    }

    #[DataProvider('unclear')]
    public function test_unclear_input($input)
    {
        $this->assertNull(PhoneNumber::normalize($input));
        $this->assertSame($input, PhoneNumber::format($input));
    }
}
