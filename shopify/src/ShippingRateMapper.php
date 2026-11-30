<?php
declare(strict_types=1);

namespace Rutery\Shopify;

final class ShippingRateMapper
{
    public function quote(array $callback, RuteryApi $api): array
    {
        $rate = $callback['rate'] ?? [];
        $destination = $rate['destination'] ?? [];
        $address = self::formatAddress($destination);
        $currency = strtoupper((string) ($rate['currency'] ?? ''));
        if ($address === '' || !in_array($currency, ['USD', 'VES'], true)) {
            return ['rates' => []];
        }

        try {
            $quote = $api->quote($address);
        } catch (RuteryApiException $e) {
            if ($e->isRetryable()) throw $e;
            return ['rates' => []];
        }

        $amount = $currency === 'USD'
            ? ($quote['costo_envio_usd'] ?? null)
            : ($quote['costo_envio_ves'] ?? null);
        if (!is_numeric($amount) || (float) $amount < 0) return ['rates' => []];

        return ['rates' => [[
            'service_name' => 'Rutery Delivery',
            'description' => 'Delivery calculated by Rutery',
            'service_code' => 'rutery_delivery',
            'currency' => $currency,
            'total_price' => self::minorUnits((float) $amount),
        ]]];
    }

    public static function formatAddress(array $address): string
    {
        $postal = trim((string) ($address['postal_code'] ?? $address['zip'] ?? ''));
        $fields = [
            $address['address1'] ?? '',
            $address['address2'] ?? '',
            $address['city'] ?? '',
            $address['province'] ?? '',
            $postal,
            $address['country'] ?? '',
        ];
        $parts = [];
        foreach ($fields as $value) {
            $value = trim((string) $value);
            if ($value !== '' && ($parts === [] || end($parts) !== $value)) $parts[] = $value;
        }
        return implode(', ', $parts);
    }

    public static function minorUnits(float $amount): int
    {
        return (int) round($amount * 100, 0, PHP_ROUND_HALF_UP);
    }
}
