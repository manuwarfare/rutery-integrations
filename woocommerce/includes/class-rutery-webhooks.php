<?php
defined( 'ABSPATH' ) || exit;

/**
 * Authenticated receiver for Rutery's at-least-once webhook delivery.
 */
final class Rutery_WC_Webhooks {
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes(): void {
		register_rest_route(
			'rutery/v1',
			'/webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Verify Rutery's v1 signature over the exact transmitted request body.
	 * The optional clock makes timestamp-window tests deterministic.
	 */
	public static function verify_signature(
		string $secret,
		string $timestamp,
		string $webhook_id,
		string $raw_body,
		string $signature,
		?int $now = null
	): bool {
		$now = $now ?? time();
		if (
			'' === $secret
			|| ! preg_match( '/^\\d{10}$/', $timestamp )
			|| ! preg_match( '/^\\d+$/', $webhook_id )
			|| abs( $now - (int) $timestamp ) > 300
		) {
			return false;
		}

		$signed_content = "v1\\n" . $timestamp . "\\n" . $webhook_id . "\\n" . $raw_body;
		$expected       = 'sha256=' . hash_hmac( 'sha256', $signed_content, $secret );
		return hash_equals( $expected, $signature );
	}

	/**
	 * Accept only event identifiers defined by Rutery's public webhook contract.
	 */
	public static function is_supported_event( string $event_name ): bool {
		return in_array(
			$event_name,
			array( 'order.created', 'order.assigned', 'order.at_pickup', 'order.on_way', 'order.delivered', 'order.cancelled' ),
			true
		);
	}

	public static function receive( WP_REST_Request $request ): WP_REST_Response {
		$secret    = (string) get_option( 'woocommerce_rutery_webhook_secret', '' );
		$signature = (string) $request->get_header( 'x-signature-256' );
		$timestamp = (string) $request->get_header( 'x-webhook-timestamp' );
		$webhook_id = (string) $request->get_header( 'x-webhook-id' );
		$raw_body  = $request->get_body();

		if ( '' === $secret || ! preg_match( '/^\d{10}$/', $timestamp ) || ! preg_match( '/^\d+$/', $webhook_id ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid_webhook_headers' ), 401 );
		}

		if ( abs( time() - (int) $timestamp ) > 300 ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'stale_webhook' ), 401 );
		}

		if ( ! self::verify_signature( $secret, $timestamp, $webhook_id, $raw_body, $signature ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid_signature' ), 401 );
		}

		$event = json_decode( $raw_body, true );
		if ( ! is_array( $event ) || empty( $event['evento'] ) || empty( $event['codigo_externo'] ) ) {
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'invalid_payload' ), 400 );
		}

		$dedupe_key = '_rutery_webhook_' . $webhook_id;
		$claim      = array( 'state' => 'processing', 'started_at' => time() );
		if ( ! add_option( $dedupe_key, $claim, '', false ) ) {
			$existing = get_option( $dedupe_key, array() );
			if ( is_array( $existing ) && 'done' === ( $existing['state'] ?? '' ) ) {
				return new WP_REST_Response( array( 'ok' => true, 'duplicate' => true ), 200 );
			}
			if ( is_array( $existing ) && 'processing' === ( $existing['state'] ?? '' ) && time() - absint( $existing['started_at'] ?? 0 ) < 600 ) {
				return new WP_REST_Response( array( 'ok' => false, 'error' => 'webhook_processing' ), 503 );
			}
			delete_option( $dedupe_key );
			if ( ! add_option( $dedupe_key, $claim, '', false ) ) {
				return new WP_REST_Response( array( 'ok' => false, 'error' => 'webhook_processing' ), 503 );
			}
		}

		$order_id = self::order_id_from_external_code( (string) $event['codigo_externo'] );
		if ( ! $order_id ) {
			// Acknowledge unrelated events so Rutery does not retry an event for another system.
			update_option( $dedupe_key, array( 'state' => 'done', 'processed_at' => time() ), false );
			return new WP_REST_Response( array( 'ok' => true, 'ignored' => true ), 200 );
		}

		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			delete_option( $dedupe_key );
			return new WP_REST_Response( array( 'ok' => false, 'error' => 'order_not_found' ), 404 );
		}

		// Rutery event identifiers intentionally contain dots. sanitize_key()
		// strips those dots and would prevent every status transition from matching.
		$event_name = (string) $event['evento'];
		if ( ! self::is_supported_event( $event_name ) ) {
			update_option( $dedupe_key, array( 'state' => 'done', 'processed_at' => time() ), false );
			return new WP_REST_Response( array( 'ok' => true, 'ignored' => true ), 200 );
		}
		$statuses   = array(
			'order.assigned'  => 'processing',
			'order.at_pickup' => 'processing',
			'order.on_way'    => 'processing',
			'order.delivered' => 'completed',
			'order.cancelled' => 'cancelled',
		);

		if ( 'order.cancelled' === $event_name ) {
			$order->update_meta_data( '_rutery_cancel_requested', 'yes' );
		}

		if ( isset( $statuses[ $event_name ] ) ) {
			$new_status = $statuses[ $event_name ];
			if ( $order->get_status() !== $new_status ) {
				$order->update_status(
					$new_status,
					sprintf(
						/* translators: 1: Rutery event name, 2: Rutery order ID */
						__( 'Rutery update: %1$s (Rutery order #%2$s).', 'rutery-woocommerce' ),
						$event_name,
						isset( $event['orden_id'] ) ? absint( $event['orden_id'] ) : 0
					)
				);
			}
		}

		$order->update_meta_data( '_rutery_last_event', $event_name );
		$order->save();

		// Mark the event complete only after the WooCommerce order was updated.
		update_option( $dedupe_key, array( 'state' => 'done', 'processed_at' => time() ), false );

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	private static function order_id_from_external_code( string $external_code ): int {
		$store_fingerprint = substr( hash( 'sha256', strtolower( untrailingslashit( home_url() ) ) ), 0, 12 );
		if ( ! preg_match( '/^WC-([a-f0-9]{12})-(\d+)$/', $external_code, $matches ) ) {
			return 0;
		}
		if ( ! hash_equals( $store_fingerprint, $matches[1] ) ) {
			return 0;
		}
		return absint( $matches[2] );
	}
}
