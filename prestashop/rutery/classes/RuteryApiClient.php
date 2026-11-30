<?php
/**
 * Minimal HTTPS client for the public Rutery API.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class RuteryApiClient
{
    private $baseUrl;
    private $apiKey;
    private $timeout;

    public function __construct($baseUrl = null, $apiKey = null)
    {
        $configuredUrl = Configuration::get('RUTERY_API_URL');
        $this->baseUrl = rtrim((string) ($baseUrl !== null ? $baseUrl : ($configuredUrl ?: 'https://rutery.com/api/v1')), '/');
        $this->apiKey = (string) ($apiKey !== null ? $apiKey : Configuration::get('RUTERY_API_KEY'));
        $this->timeout = 8;
    }

    public function testConnection()
    {
        return $this->request('GET', '/orders?limit=1');
    }

    public function quote(array $destination)
    {
        return $this->request('POST', '/quote', $destination);
    }

    public function createOrder(array $order)
    {
        if (empty($order['codigo_externo'])) {
            throw new InvalidArgumentException('A stable codigo_externo is required.');
        }

        return $this->request('POST', '/orders/create', $order);
    }

    public function getOrderStatus($orderId)
    {
        $orderId = (int) $orderId;
        if ($orderId < 1) {
            throw new InvalidArgumentException('A valid Rutery order ID is required.');
        }

        return $this->request('GET', '/orders/' . $orderId . '/status');
    }

    public function cancelOrder($orderId, $reason)
    {
        $orderId = (int) $orderId;
        $reason = trim((string) $reason);
        if ($orderId < 1 || $reason === '') {
            throw new InvalidArgumentException('A Rutery order ID and cancellation reason are required.');
        }

        return $this->request('POST', '/orders/' . $orderId . '/cancel', array(
            'motivo' => $reason,
        ));
    }

    public function createWebhookSubscription($targetUrl, array $events)
    {
        return $this->request('POST', '/webhook-subscriptions', array(
            'targetUrl' => (string) $targetUrl,
            'events' => array_values($events),
            'source' => 'prestashop',
        ));
    }

    public function deleteWebhookSubscription($subscriptionId)
    {
        $subscriptionId = (int) $subscriptionId;
        if ($subscriptionId < 1) {
            throw new InvalidArgumentException('A valid webhook subscription ID is required.');
        }

        return $this->request('DELETE', '/webhook-subscriptions/' . $subscriptionId);
    }

    private function request($method, $path, ?array $body = null)
    {
        if ($this->apiKey === '') {
            throw new RuntimeException('Configure the Rutery API key before making API requests.');
        }

        $parts = parse_url($this->baseUrl);
        if (
            !$parts
            || empty($parts['host'])
            || !isset($parts['scheme'])
            || strtolower($parts['scheme']) !== 'https'
        ) {
            throw new RuntimeException('The Rutery API URL must be a valid HTTPS URL.');
        }

        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required to connect to Rutery.');
        }

        $handle = curl_init($this->baseUrl . $path);
        if ($handle === false) {
            throw new RuntimeException('Rutery connection could not be initialized.');
        }

        $options = array(
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => array(
                'Authorization: Bearer ' . $this->apiKey,
                'Accept: application/json',
                'Content-Type: application/json',
            ),
        );

        if ($body !== null) {
            $encoded = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($encoded)) {
                curl_close($handle);
                throw new RuntimeException('The Rutery request could not be encoded as JSON.');
            }
            $options[CURLOPT_POSTFIELDS] = $encoded;
        }

        curl_setopt_array($handle, $options);
        $raw = curl_exec($handle);
        $curlError = curl_error($handle);
        $httpStatus = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        curl_close($handle);

        if ($raw === false) {
            throw new RuntimeException('Rutery could not be reached: ' . $curlError);
        }

        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Rutery returned invalid JSON (HTTP ' . $httpStatus . ').');
        }

        if ($httpStatus < 200 || $httpStatus >= 300) {
            $message = 'Rutery rejected the request (HTTP ' . $httpStatus . ').';
            if (isset($decoded['error']['details']['message'])) {
                $message = (string) $decoded['error']['details']['message'];
            } elseif (isset($decoded['message'])) {
                $message = (string) $decoded['message'];
            }
            throw new RuntimeException($message, $httpStatus);
        }

        return $decoded;
    }
}
