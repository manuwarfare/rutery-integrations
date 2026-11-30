<?php
declare(strict_types=1);

namespace Rutery\Shopify;

final class ShopifyOrderMapper
{
    public function usesRuteryShipping(array $order): bool
    {
        foreach (($order['shipping_lines'] ?? []) as $line) {
            $code = strtolower(trim((string) ($line['code'] ?? '')));
            $source = strtolower(trim((string) ($line['source'] ?? '')));
            $title = strtolower(trim((string) ($line['title'] ?? '')));
            if ($code === 'rutery_delivery' || str_contains($source, 'rutery') || $title === 'rutery delivery') return true;
        }
        return false;
    }

    public function toRuteryPayload(array $order, string $shopDomain): array
    {
        $shipping = is_array($order['shipping_address'] ?? null) ? $order['shipping_address'] : [];
        $billing = is_array($order['billing_address'] ?? null) ? $order['billing_address'] : [];
        $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];

        $name = trim((string) ($shipping['name'] ?? ''));
        if ($name === '') {
            $name = trim((string) (($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? '')));
        }
        if ($name === '') $name = trim((string) ($billing['name'] ?? ''));
        if ($name === '') $name = 'Shopify customer';

        $country = (string) ($shipping['country_code'] ?? $billing['country_code'] ?? '');
        $phone = '';
        foreach ([$shipping['phone'] ?? '', $order['phone'] ?? '', $customer['phone'] ?? '', $billing['phone'] ?? ''] as $candidate) {
            $normalized = PhoneNormalizer::normalize((string) $candidate, $country);
            if ($normalized !== '') {
                $phone = $normalized;
                break;
            }
        }

        $address = ShippingRateMapper::formatAddress($shipping);
        if ($address === '') $address = ShippingRateMapper::formatAddress($billing);
        if ($address === '') throw new \InvalidArgumentException('Shopify order has no usable shipping address.');
        if ($phone === '') throw new \InvalidArgumentException('Shopify order has no usable customer phone number.');

        $shopFingerprint = substr(hash('sha256', strtolower($shopDomain)), 0, 12);
        $orderId = (string) ($order['id'] ?? '');
        if (!ctype_digit($orderId)) throw new \InvalidArgumentException('Shopify order has no valid numeric ID.');

        return [
            'cliente_final_nombre' => $name,
            'cliente_final_telefono' => $phone,
            'direccion_destino' => $address,
            'codigo_externo' => 'SH-' . $shopFingerprint . '-' . $orderId,
            'notas' => 'Shopify order ' . (string) ($order['name'] ?? ('#' . $orderId)),
        ];
    }
}
