<?php
declare(strict_types=1);

namespace Rutery\Shopify;

final class RuteryApi
{
    private readonly string $baseUrl;

    public function __construct(private readonly string $apiKey, ?string $baseUrl = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? Config::get('RUTERY_API_BASE', 'https://rutery.com/api/v1'), '/');
    }

    public function request(string $method, string $path, ?array $payload = null): array
    {
        if ($this->apiKey === '') throw new \RuntimeException('Rutery API key is not configured.');
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') throw new \RuntimeException('Rutery API URL must use HTTPS.');
        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $this->apiKey];
        if ($payload !== null) $headers[] = 'Content-Type: application/json';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_POSTFIELDS => $payload === null ? null : json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 7,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new RuteryApiException('Rutery transport error: ' . $error, 0, 'TRANSPORT');
        $data = json_decode((string) $body, true);
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            $code = (string) ($data['error']['code'] ?? 'HTTP_' . $status);
            $message = (string) ($data['error']['details']['message'] ?? $data['error']['message'] ?? 'Rutery rejected the request.');
            throw new RuteryApiException($message, $status, $code);
        }
        return $data;
    }

    public function quote(string $address): array
    {
        return $this->request('POST', '/quote', ['direccion_destino' => $address]);
    }

    public function createOrder(array $payload): array
    {
        return $this->request('POST', '/orders/create', $payload);
    }

    public function cancelOrder(int $id, string $reason): array
    {
        return $this->request('POST', '/orders/' . $id . '/cancel', ['motivo' => $reason]);
    }

    public function subscribe(string $targetUrl): array
    {
        return $this->request('POST', '/webhook-subscriptions', [
            'targetUrl' => $targetUrl,
            'source' => 'shopify',
            'events' => ['order.created', 'order.assigned', 'order.at_pickup', 'order.on_way', 'order.delivered', 'order.cancelled'],
        ]);
    }

    public function deleteSubscription(int $id): array
    {
        return $this->request('DELETE', '/webhook-subscriptions/' . $id);
    }
}

final class RuteryApiException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $httpStatus, public readonly string $apiCode)
    {
        parent::__construct($message);
    }

    public function isRetryable(): bool
    {
        return $this->httpStatus === 0 || $this->httpStatus === 429 || $this->httpStatus >= 500;
    }
}
