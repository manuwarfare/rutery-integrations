<?php
declare(strict_types=1);

namespace Rutery\Shopify;

final class ShopifyAdminApi
{
    public function __construct(private readonly string $shop, private readonly string $accessToken) {}

    public function graphql(string $query, array $variables = []): array
    {
        if (!Security::validShop($this->shop)) throw new \InvalidArgumentException('Invalid Shopify shop domain.');
        $url = 'https://' . $this->shop . '/admin/api/' . rawurlencode(Config::apiVersion()) . '/graphql.json';
        $body = json_encode(['query' => $query, 'variables' => $variables], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $response = $this->request($url, $body, [
            'Content-Type: application/json',
            'X-Shopify-Access-Token: ' . $this->accessToken,
        ]);
        $data = json_decode($response['body'], true);
        if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($data)) {
            throw new \RuntimeException('Shopify Admin API returned HTTP ' . $response['status'] . '.');
        }
        if (!empty($data['errors'])) throw new \RuntimeException('Shopify GraphQL request was rejected.');
        return $data['data'] ?? [];
    }

    public function createCarrierService(string $name, string $callbackUrl): string
    {
        $mutation = <<<'GQL'
mutation RuteryCarrierServiceCreate($input: DeliveryCarrierServiceCreateInput!) {
  carrierServiceCreate(input: $input) {
    carrierService { id name callbackUrl active supportsServiceDiscovery }
    userErrors { field message }
  }
}
GQL;
        $data = $this->graphql($mutation, ['input' => [
            'name' => $name,
            'callbackUrl' => $callbackUrl,
            'supportsServiceDiscovery' => true,
            'active' => true,
        ]]);
        $result = $data['carrierServiceCreate'] ?? [];
        if (!empty($result['userErrors']) || empty($result['carrierService']['id'])) {
            $message = $result['userErrors'][0]['message'] ?? 'Shopify did not return a carrier service ID.';
            throw new \RuntimeException('Carrier service creation failed: ' . $message);
        }
        return (string) $result['carrierService']['id'];
    }

    private function request(string $url, string $body, array $headers): array
    {
        if (!function_exists('curl_init')) throw new \RuntimeException('PHP cURL extension is required.');
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 7,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($response === false) throw new \RuntimeException('Shopify API transport error: ' . $error);
        return ['status' => $status, 'body' => (string) $response];
    }
}
