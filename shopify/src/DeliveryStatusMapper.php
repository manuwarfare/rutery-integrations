<?php
declare(strict_types=1);

namespace Rutery\Shopify;

final class DeliveryStatusMapper
{
    private const MAP = [
        'order.created' => ['key' => 'pending', 'rank' => 0],
        'order.assigned' => ['key' => 'assigned', 'rank' => 10],
        'order.at_pickup' => ['key' => 'at_pickup', 'rank' => 20],
        'order.on_way' => ['key' => 'on_way', 'rank' => 30],
        'order.delivered' => ['key' => 'delivered', 'rank' => 40],
        'order.cancelled' => ['key' => 'cancelled', 'rank' => 40],
    ];

    public static function map(string $event): ?array
    {
        return self::MAP[$event] ?? null;
    }

    public static function shouldAdvance(string $current, string $next): bool
    {
        if ($current === $next) return true;
        if (in_array($current, ['delivered', 'cancelled'], true)) return false;
        $currentMap = self::MAP[$current] ?? null;
        $nextMap = self::MAP[$next] ?? null;
        return $nextMap !== null && ($currentMap === null || $nextMap['rank'] >= $currentMap['rank']);
    }
}
