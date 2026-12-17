<?php

namespace App\Modules\Identity\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

final class ContactPhone
{
    public static function normalize(string $value, string $country = 'PK'): ?string
    {
        if (strlen($value) > 40 || ! preg_match('/^\+?[0-9 ()\-.]+$/D', $value)) {
            return null;
        }

        $phones = PhoneNumberUtil::getInstance();

        try {
            $number = $phones->parse($value, strtoupper($country));
        } catch (NumberParseException) {
            return null;
        }

        if (! $phones->isValidNumber($number) || $number->hasExtension()
            || ! in_array($phones->getNumberType($number), [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE_OR_MOBILE], true)) {
            return null;
        }

        return $phones->format($number, PhoneNumberFormat::E164);
    }
}
