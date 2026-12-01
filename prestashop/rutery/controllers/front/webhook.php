<?php
/**
 * Public receiver for signed Rutery delivery webhooks.
 */
class RuteryWebhookModuleFrontController extends ModuleFrontController
{
    public $ssl = true;
    public $ajax = true;

    public function postProcess()
    {
        header('Content-Type: application/json; charset=utf-8');

        if (strtoupper((string) $_SERVER['REQUEST_METHOD']) !== 'POST') {
            $this->respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
        }

        $secret = (string) Configuration::get('RUTERY_WEBHOOK_SECRET');
        $timestamp = isset($_SERVER['HTTP_X_WEBHOOK_TIMESTAMP']) ? (string) $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] : '';
        $webhookId = isset($_SERVER['HTTP_X_WEBHOOK_ID']) ? (string) $_SERVER['HTTP_X_WEBHOOK_ID'] : '';
        $signature = isset($_SERVER['HTTP_X_SIGNATURE_256']) ? (string) $_SERVER['HTTP_X_SIGNATURE_256'] : '';
        $rawBody = file_get_contents('php://input');

        if (
            $secret === ''
            || !preg_match('/^\d{10}$/', $timestamp)
            || !preg_match('/^\d+$/', $webhookId)
            || !is_string($rawBody)
        ) {
            $this->respond(401, array('ok' => false, 'error' => 'invalid_webhook_headers'));
        }

        if (abs(time() - (int) $timestamp) > 300) {
            $this->respond(401, array('ok' => false, 'error' => 'stale_webhook'));
        }

        if (!RuteryWebhookSecurity::verifySignature($secret, $timestamp, $webhookId, $rawBody, $signature)) {
            $this->respond(401, array('ok' => false, 'error' => 'invalid_signature'));
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event) || empty($event['evento']) || empty($event['codigo_externo'])) {
            $this->respond(400, array('ok' => false, 'error' => 'invalid_payload'));
        }

        $claim = RuteryOrderRepository::claimWebhook($webhookId);
        if ($claim === 'duplicate') {
            $this->respond(200, array('ok' => true, 'duplicate' => true));
        }
        if ($claim !== 'claimed') {
            $this->respond(503, array('ok' => false, 'error' => 'webhook_processing'));
        }

        try {
            $fingerprint = $this->getStoreFingerprint();
            $orderId = RuteryOrderRepository::findOrderIdFromExternalCode(
                (string) $event['codigo_externo'],
                $fingerprint
            );

            if ($orderId < 1) {
                $this->completeWebhookOrFail($webhookId);
                $this->respond(200, array('ok' => true, 'ignored' => true));
            }

            $record = RuteryOrderRepository::getByOrderId($orderId);
            if (!$record || (int) $record['id_rutery_order'] < 1) {
                RuteryOrderRepository::releaseWebhook($webhookId);
                $this->respond(404, array('ok' => false, 'error' => 'order_not_found'));
            }

            $eventName = (string) $event['evento'];
            $status = RuteryOrderRepository::mapEvent($eventName);
            if ($status === null) {
                $this->completeWebhookOrFail($webhookId);
                $this->respond(200, array('ok' => true, 'ignored' => true));
            }

            if (!RuteryOrderRepository::updateStatus($orderId, $status, $eventName)) {
                throw new RuntimeException('Could not persist the Rutery delivery status.');
            }
            if (
                $eventName === 'order.cancelled'
                && !RuteryOrderRepository::markCancellationRequested($orderId)
            ) {
                throw new RuntimeException('Could not persist the Rutery cancellation marker.');
            }
            $this->completeWebhookOrFail($webhookId);

            $this->respond(200, array('ok' => true));
        } catch (Throwable $exception) {
            try {
                if (!RuteryOrderRepository::releaseWebhook($webhookId)) {
                    PrestaShopLogger::addLog(
                        '[Rutery] Could not release webhook #' . (string) $webhookId . ' after a processing failure.',
                        3
                    );
                }
            } catch (Throwable $releaseException) {
                PrestaShopLogger::addLog(
                    '[Rutery] Webhook claim release failed: ' . $releaseException->getMessage(),
                    3
                );
            }
            PrestaShopLogger::addLog('[Rutery] Webhook processing failed: ' . $exception->getMessage(), 3);
            $this->respond(503, array('ok' => false, 'error' => 'webhook_processing_failed'));
        }
    }

    private function completeWebhookOrFail($webhookId)
    {
        if (!RuteryOrderRepository::completeWebhook($webhookId)) {
            throw new RuntimeException('Could not persist Rutery webhook completion.');
        }
    }

    private function getStoreFingerprint()
    {
        $domain = (string) Configuration::get('PS_SHOP_DOMAIN_SSL');
        if ($domain === '') {
            $domain = (string) Configuration::get('PS_SHOP_DOMAIN');
        }
        $baseUri = (string) Configuration::get('PS_BASE_URI');

        return substr(hash('sha256', strtolower(rtrim($domain, '/') . '/' . trim($baseUri, '/'))), 0, 12);
    }

    private function respond($status, array $payload)
    {
        http_response_code((int) $status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
