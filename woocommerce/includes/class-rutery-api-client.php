<?php
defined( 'ABSPATH' ) || exit;

/**
 * Small, dependency-free client for the public Rutery API.
 */
final class Rutery_WC_API_Client {
	private string $base_url;
	private string $api_key;
	private int $timeout;

	public function __construct( ?string $base_url = null, ?string $api_key = null ) {
		$this->base_url   = untrailingslashit( $base_url ?? ( get_option( 'woocommerce_rutery_api_url', 'https://rutery.com/api/v1' ) ) );
		$this->api_key    = $api_key ?? ( get_option( 'woocommerce_rutery_api_key', '' ) );
		$this->timeout    = 12;
	}

	/**
	 * Test that the configured credentials can access the merchant API.
	 *
	 * The list endpoint is read-only and scoped by Rutery to the API key owner.
	 *
	 * @return array|WP_Error
	 */
	public function test_connection() {
		return $this->request( 'GET', '/orders?limit=1' );
	}

	/**
	 * Request a live delivery quote from Rutery.
	 *
	 * @param array $destination Destination address and optional coordinates.
	 * @return array|WP_Error
	 */
	public function quote( array $destination ) {
		return $this->request( 'POST', '/quote', $destination );
	}

	/**
	 * Create a delivery. The caller must provide a stable codigo_externo.
	 *
	 * @param array $order Rutery order payload.
	 * @return array|WP_Error
	 */
	public function create_order( array $order ) {
		if ( empty( $order['codigo_externo'] ) ) {
			return new WP_Error( 'rutery_missing_external_code', __( 'A stable external order code is required for idempotent creation.', 'rutery-delivery-for-woocommerce' ) );
		}

		return $this->request( 'POST', '/orders/create', $order );
	}

	/**
	 * Read the current delivery status from Rutery.
	 *
	 * @param int $rutery_order_id Rutery order ID.
	 * @return array|WP_Error
	 */
	public function get_order_status( int $rutery_order_id ) {
		if ( $rutery_order_id < 1 ) {
			return new WP_Error( 'rutery_invalid_order_id', __( 'A valid Rutery order ID is required.', 'rutery-delivery-for-woocommerce' ) );
		}

		return $this->request( 'GET', '/orders/' . $rutery_order_id . '/status' );
	}

	/**
	 * Cancel a delivery with a required reason.
	 *
	 * @param int    $rutery_order_id Rutery order ID.
	 * @param string $reason Cancellation reason.
	 * @return array|WP_Error
	 */
	public function cancel_order( int $rutery_order_id, string $reason ) {
		if ( $rutery_order_id < 1 || '' === trim( $reason ) ) {
			return new WP_Error( 'rutery_invalid_cancellation', __( 'A Rutery order ID and cancellation reason are required.', 'rutery-delivery-for-woocommerce' ) );
		}

		return $this->request( 'POST', '/orders/' . $rutery_order_id . '/cancel', array( 'motivo' => $reason ) );
	}

	/**
	 * Create a dedicated Rutery webhook subscription for this store.
	 *
	 * @param string $target_url Public HTTPS receiver URL.
	 * @param array  $events Event names.
	 * @return array|WP_Error
	 */
	public function create_webhook_subscription( string $target_url, array $events ) {
		return $this->request(
			'POST',
			'/webhook-subscriptions',
			array(
				'targetUrl' => $target_url,
				'events'    => array_values( $events ),
				'source'    => 'woocommerce',
			)
		);
	}

	/**
	 * Delete a dedicated Rutery webhook subscription.
	 *
	 * @param int $subscription_id Subscription ID.
	 * @return array|WP_Error
	 */
	public function delete_webhook_subscription( int $subscription_id ) {
		return $this->request( 'DELETE', '/webhook-subscriptions/' . $subscription_id );
	}

	/**
	 * Send an authenticated request and normalize API/transport errors.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path API path.
	 * @param array|null $body JSON body.
	 * @return array|WP_Error
	 */
	private function request( string $method, string $path, ?array $body = null ) {
		if ( '' === trim( $this->api_key ) ) {
			return new WP_Error( 'rutery_missing_api_key', __( 'Configure the Rutery API key before making API requests.', 'rutery-delivery-for-woocommerce' ) );
		}

		$url = $this->base_url . $path;
		if ( ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new WP_Error( 'rutery_invalid_api_url', __( 'The Rutery API URL must be a valid HTTPS URL.', 'rutery-delivery-for-woocommerce' ) );
		}

		$args = array(
			'method'      => $method,
			'timeout'     => $this->timeout,
			'redirection' => 0,
			'headers'     => array(
				'Authorization' => 'Bearer ' . $this->api_key,
				'Accept'        => 'application/json',
				'Content-Type'  => 'application/json',
			),
			'body'        => null === $body ? null : wp_json_encode( $body ),
		);

		$response = wp_safe_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'rutery_transport_error', __( 'Rutery could not be reached. Check the store server network and try again.', 'rutery-delivery-for-woocommerce' ) );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$raw    = (string) wp_remote_retrieve_body( $response );
		$data   = json_decode( $raw, true );

		if ( ! is_array( $data ) ) {
			return new WP_Error( 'rutery_invalid_response', __( 'Rutery returned an invalid response.', 'rutery-delivery-for-woocommerce' ), array( 'http_status' => $status ) );
		}

		if ( $status < 200 || $status >= 300 ) {
			$code    = isset( $data['error'] ) ? sanitize_key( (string) $data['error'] ) : 'http_' . $status;
			$message = isset( $data['message'] ) ? sanitize_text_field( (string) $data['message'] ) : __( 'Rutery rejected the request.', 'rutery-delivery-for-woocommerce' );
			return new WP_Error( 'rutery_api_' . $code, $message, array( 'http_status' => $status, 'api_code' => $code ) );
		}

		return $data;
	}
}
