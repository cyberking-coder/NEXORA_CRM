<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/** E.164 phone numbers (spec §5, D-015). Indian numbers may be typed without +91. */
final class Phone
{
    public static function normalise(?string $input, string $region = 'IN'): ?string
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        $util = PhoneNumberUtil::getInstance();
        try {
            $number = $util->parse($input, $region);
        } catch (NumberParseException) {
            return null;
        }
        if (! $util->isValidNumber($number)) {
            return null;
        }

        return $util->format($number, PhoneNumberFormat::E164);
    }

    /** Digits a search term contains, for "any digits" phone search (D-024). */
    public static function digits(string $term): string
    {
        return (string) preg_replace('/\D+/', '', $term);
    }
}
