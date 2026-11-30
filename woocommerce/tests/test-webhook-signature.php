<?php
/**
 * Dependency-free regression tests for Rutery's webhook signature contract.
 *
 * Run: php woocommerce/tests/test-webhook-signature.php
 */
define( 'ABSPATH', __DIR__ );
require_once dirname( __DIR__ ) . '/includes/class-rutery-webhooks.php';

function rutery_test_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$secret    = 'test-only-webhook-secret';
$timestamp = (string) time();
$webhook_id = '123456';
$body      = '{"evento":"order.delivered","codigo_externo":"WC-0123456789ab-42"}';
$signed    = "v1\n{$timestamp}\n{$webhook_id}\n{$body}";
$signature = 'sha256=' . hash_hmac( 'sha256', $signed, $secret );

rutery_test_assert(
	Rutery_WC_Webhooks::verify_signature( $secret, $timestamp, $webhook_id, $body, $signature ),
	'accepts a valid signature for the exact raw body'
);

rutery_test_assert(
	! Rutery_WC_Webhooks::verify_signature( $secret, $timestamp, $webhook_id, $body . ' ', $signature ),
	'rejects a body changed after signing'
);

rutery_test_assert(
	! Rutery_WC_Webhooks::verify_signature( $secret, $timestamp, $webhook_id, $body, $signature, (int) $timestamp + 301 ),
	'rejects timestamps outside the five-minute window'
);

rutery_test_assert(
	! Rutery_WC_Webhooks::verify_signature( $secret, 'not-a-timestamp', $webhook_id, $body, $signature ),
	'rejects malformed timestamps'
);

rutery_test_assert(
	! Rutery_WC_Webhooks::verify_signature( $secret, $timestamp, 'not-numeric', $body, $signature ),
	'rejects malformed delivery IDs'
);

rutery_test_assert(
	! Rutery_WC_Webhooks::verify_signature( '', $timestamp, $webhook_id, $body, $signature ),
	'rejects an empty webhook secret'
);

echo "PASS: 6 Rutery webhook signature checks\n";
