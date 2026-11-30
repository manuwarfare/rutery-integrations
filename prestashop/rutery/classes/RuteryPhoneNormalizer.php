<?php
/**
 * Country-aware customer phone normalization for Rutery.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class RuteryPhoneNormalizer
{
    /**
     * A delivery contact can be stored in either of PrestaShop's address phone fields.
     * Whitespace-only values are treated as missing.
     */
    public static function hasPhone($phone, $phoneMobile)
    {
        $phone = trim((string) $phone);
        $phoneMobile = trim((string) $phoneMobile);

        return ($phone !== '' && preg_match('/\\d/', $phone) === 1)
            || ($phoneMobile !== '' && preg_match('/\\d/', $phoneMobile) === 1);
    }

    /**
     * Resolve the contact supplied in the carrier-specific checkout field.
     * A present-but-empty field is an explicit missing value and must not
     * silently fall back to an address phone that the customer just cleared.
     */
    public static function resolveCheckoutPhone(array $requestParams, $fallbackPhone)
    {
        if (array_key_exists('rutery_delivery_phone', $requestParams)) {
            $submitted = isset($requestParams['rutery_delivery_phone'])
                && is_scalar($requestParams['rutery_delivery_phone'])
                ? trim((string) $requestParams['rutery_delivery_phone'])
                : '';

            return self::hasPhone($submitted, '') ? $submitted : '';
        }

        $fallback = is_scalar($fallbackPhone) ? trim((string) $fallbackPhone) : '';
        return self::hasPhone($fallback, '') ? $fallback : '';
    }

    /**
     * Normalize a national phone using the selected PrestaShop Country object.
     * Explicit international numbers are preserved and unknown country codes
     * are never guessed.
     */
    public static function normalize($phone, $country)
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return '';
        }

        $digits = preg_replace('/\D+/', '', $raw);
        if (!is_string($digits) || $digits === '') {
            return '';
        }

        if (strpos($raw, '+') === 0) {
            return '+' . $digits;
        }

        if (strpos($digits, '00') === 0) {
            $international = substr($digits, 2);
            return $international === '' ? '' : '+' . $international;
        }

        if (!is_object($country) || !Validate::isLoadedObject($country)) {
            return $digits;
        }

        $callingCode = preg_replace('/\D+/', '', (string) $country->call_prefix);
        if ($callingCode === '') {
            return $digits;
        }

        if (strpos($digits, $callingCode) === 0 && strlen($digits) > strlen($callingCode)) {
            return '+' . $digits;
        }

        $isoCode = strtoupper((string) $country->iso_code);
        if (
            isset($digits[0])
            && $digits[0] === '0'
            && !in_array($isoCode, array('IT', 'SM', 'VA'), true)
        ) {
            $digits = substr($digits, 1);
        }

        return $digits === '' ? '' : '+' . $callingCode . $digits;
    }
}
