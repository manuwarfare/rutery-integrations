<?php
/**
 * Signature verification for Rutery's v1 webhook contract.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class RuteryWebhookSecurity
{
    public static function verifySignature($secret, $timestamp, $webhookId, $rawBody, $signature, $now = null)
    {
        $now = $now === null ? time() : (int) $now;
        $secret = (string) $secret;
        $timestamp = (string) $timestamp;
        $webhookId = (string) $webhookId;
        $rawBody = (string) $rawBody;
        $signature = (string) $signature;

        if (
            $secret === ''
            || !preg_match('/^\d{10}$/', $timestamp)
            || !preg_match('/^\d+$/', $webhookId)
            || abs($now - (int) $timestamp) > 300
        ) {
            return false;
        }

        $signedContent = "v1\n" . $timestamp . "\n" . $webhookId . "\n" . $rawBody;
        $expected = 'sha256=' . hash_hmac('sha256', $signedContent, $secret);

        return hash_equals($expected, $signature);
    }
}
