<?php

namespace App\Services;

class BrazilianPhoneNormalizer
{
    /** @var list<string> */
    public const VALID_DDDS = [
        '11', '12', '13', '14', '15', '16', '17', '18', '19',
        '21', '22', '24', '27', '28',
        '31', '32', '33', '34', '35', '37', '38',
        '41', '42', '43', '44', '45', '46', '47', '48', '49',
        '51', '53', '54', '55',
        '61', '62', '63', '64', '65', '66', '67', '68', '69',
        '71', '73', '74', '75', '77', '79',
        '81', '82', '83', '84', '85', '86', '87', '88', '89',
        '91', '92', '93', '94', '95', '96', '97', '98', '99',
    ];

    /**
     * Returns 13-digit E.164 without plus (55 + DDD + 9 + 8 digits) or null.
     */
    public function normalize(?string $raw, ?string $fallbackDdd = null): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        $digits = ltrim($digits, '0');

        if (str_starts_with($digits, '55') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
        }

        if (strlen($digits) === 8 && $fallbackDdd) {
            $digits = preg_replace('/\D+/', '', $fallbackDdd).$digits;
        }

        if (strlen($digits) === 9 && str_starts_with($digits, '9') && $fallbackDdd) {
            $digits = preg_replace('/\D+/', '', $fallbackDdd).$digits;
        }

        if (strlen($digits) === 10) {
            $ddd = substr($digits, 0, 2);
            $local = substr($digits, 2);
            $first = $local[0] ?? '';

            if (in_array($first, ['2', '3', '4', '5'], true)) {
                return null;
            }

            if (in_array($first, ['6', '7', '8', '9'], true)) {
                $digits = $ddd.'9'.$local;
            }
        }

        if (strlen($digits) !== 11) {
            return null;
        }

        $ddd = substr($digits, 0, 2);
        $subscriber = substr($digits, 2);

        if (! in_array($ddd, self::VALID_DDDS, true)) {
            return null;
        }

        if (! str_starts_with($subscriber, '9') || strlen($subscriber) !== 9) {
            return null;
        }

        $afterNine = $subscriber[1] ?? '';
        if (in_array($afterNine, ['2', '3', '4', '5'], true) && ! in_array($afterNine, ['6', '7', '8', '9'], true)) {
            // 9 + landline is invalid; mobiles after 9 start with 6-9.
            return null;
        }

        if (! preg_match('/^9[6-9]\d{7}$/', $subscriber)) {
            return null;
        }

        return '55'.$digits;
    }

    public function isMobileE164(?string $e164): bool
    {
        return is_string($e164) && (bool) preg_match('/^55\d{2}9[6-9]\d{7}$/', $e164);
    }
}
