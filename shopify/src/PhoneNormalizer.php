<?php
declare(strict_types=1);

namespace Rutery\Shopify;

final class PhoneNormalizer
{
    private const CALLING_CODES = [
        'VE' => '58', 'CO' => '57', 'AR' => '54', 'CL' => '56', 'PE' => '51',
        'EC' => '593', 'BO' => '591', 'PY' => '595', 'UY' => '598', 'BR' => '55',
        'MX' => '52', 'PA' => '507', 'CR' => '506', 'GT' => '502', 'HN' => '504',
        'SV' => '503', 'NI' => '505', 'DO' => '1', 'US' => '1', 'CA' => '1',
        'ES' => '34', 'PT' => '351', 'IT' => '39', 'FR' => '33', 'DE' => '49',
    ];

    public static function normalize(string $phone, string $countryCode): string
    {
        $phone = trim($phone);
        if ($phone === '') return '';
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if ($digits === '') return '';
        if (str_starts_with($phone, '+')) return '+' . $digits;
        if (str_starts_with($digits, '00')) return '+' . substr($digits, 2);

        $calling = self::CALLING_CODES[strtoupper($countryCode)] ?? null;
        if ($calling === null) return '';
        if (str_starts_with($digits, $calling)) {
            return '+' . $calling . ltrim(substr($digits, strlen($calling)), '0');
        }
        return '+' . $calling . ltrim($digits, '0');
    }
}
