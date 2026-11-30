<?php
defined( 'ABSPATH' ) || exit;

/**
 * Create a Rutery delivery once a WooCommerce order reaches a paid/fulfilment state.
 */
final class Rutery_WC_Order_Integration {
	public static function init(): void {
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'create_delivery' ), 20 );
		add_action( 'rutery_wc_retry_create_delivery', array( __CLASS__, 'create_delivery' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'create_delivery' ), 20 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'render_admin_tracking' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'render_customer_tracking' ) );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'cancel_delivery' ), 20 );
	}

	public static function create_delivery( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::has_rutery_shipping( $order ) || $order->get_meta( '_rutery_order_id', true ) || ! in_array( $order->get_status(), array( 'processing', 'completed' ), true ) ) {
			return;
		}

		$store_fingerprint = substr( hash( 'sha256', strtolower( untrailingslashit( home_url() ) ) ), 0, 12 );
		$external_code = 'WC-' . $store_fingerprint . '-' . $order->get_id();
		$address       = self::destination_address( $order );
		$shipping_phone = method_exists( $order, 'get_shipping_phone' ) ? trim( (string) $order->get_shipping_phone() ) : '';
		if ( '' !== $shipping_phone ) {
			$customer_phone = $shipping_phone;
			$phone_country  = $order->get_shipping_country();
			if ( '' === $phone_country ) {
				$phone_country = $order->get_billing_country();
			}
		} else {
			$customer_phone = $order->get_billing_phone();
			$phone_country  = $order->get_billing_country();
		}
		$customer_phone = Rutery_WC_Phone_Normalizer::normalize( (string) $customer_phone, (string) $phone_country );
		if ( '' === $address || '' === $customer_phone ) {
			$order->add_order_note( __( 'Rutery delivery was not created: customer phone or shipping address is missing.', 'rutery-delivery-for-woocommerce' ) );
			return;
		}

		$payload = array(
			'codigo_externo'        => $external_code,
			'cliente_final_nombre'  => trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() ) ?: $order->get_formatted_billing_full_name(),
			'cliente_final_telefono' => $customer_phone,
			'direccion_destino'     => $address,
		);

		$notes = $order->get_customer_note();
		if ( '' !== trim( $notes ) ) {
			$payload['notas'] = $notes;
		}

		$client = new Rutery_WC_API_Client();
		$result = $client->create_order( $payload );

		if ( is_wp_error( $result ) || empty( $result['orden']['id'] ) ) {
			$message = is_wp_error( $result ) ? $result->get_error_message() : __( 'Rutery returned an incomplete order response.', 'rutery-delivery-for-woocommerce' );
			$order->update_meta_data( '_rutery_last_error', sanitize_text_field( $message ) );
			$attempt = absint( $order->get_meta( '_rutery_create_attempts', true ) ) + 1;
			$order->update_meta_data( '_rutery_create_attempts', $attempt );
			$order->add_order_note( __( 'Rutery delivery creation failed. The integration will retry transient errors using the same idempotency code.', 'rutery-delivery-for-woocommerce' ) );

			$error_data = is_wp_error( $result ) ? $result->get_error_data() : array();
			$http_status = is_array( $error_data ) && isset( $error_data['http_status'] ) ? absint( $error_data['http_status'] ) : 0;
			$error_code = is_wp_error( $result ) ? $result->get_error_code() : '';
			$retryable = ( 'rutery_transport_error' === $error_code )
				|| 429 === $http_status
				|| $http_status >= 500;

			if ( $retryable && $attempt <= 3 ) {
				$delays = array( 60, 300, 900 );
				$run_at = time() + $delays[ $attempt - 1 ];
				$scheduled = false;
				if ( function_exists( 'as_schedule_single_action' ) ) {
					$scheduled = (bool) as_schedule_single_action( $run_at, 'rutery_wc_retry_create_delivery', array( $order_id ), 'rutery-delivery-for-woocommerce', true );
				}
				if ( ! $scheduled ) {
					wp_schedule_single_event( $run_at, 'rutery_wc_retry_create_delivery', array( $order_id ) );
				}
			}
			$order->save();
			return;
		}

		$order->update_meta_data( '_rutery_order_id', absint( $result['orden']['id'] ) );
		$initial_status = Rutery_WC_Delivery_Status::from_api_status( (string) ( $result['orden']['estatus'] ?? 'PENDIENTE' ) );
		if ( $initial_status ) {
			Rutery_WC_Delivery_Status::apply_to_order( $order, $initial_status, 'api_create' );
		} else {
			$order->update_meta_data( '_rutery_delivery_status', 'created' );
			$order->update_meta_data( '_rutery_delivery_status_updated_at', current_time( 'mysql' ) );
			$order->update_meta_data( '_rutery_delivery_status_source', 'api_create' );
		}
		self::store_delivery_price_and_check_difference( $order, $result['orden'] );
		$order->update_meta_data( '_rutery_external_code', $external_code );
		$order->update_meta_data( '_rutery_tracking_url', esc_url_raw( (string) ( $result['orden']['tracking_url'] ?? '' ) ) );
		$order->delete_meta_data( '_rutery_last_error' );
		$order->delete_meta_data( '_rutery_create_attempts' );
		$order->add_order_note(
			sprintf(
				/* translators: 1: Rutery order ID */
				__( 'Rutery delivery created. Rutery order #%1$s.', 'rutery-delivery-for-woocommerce' ),
				absint( $result['orden']['id'] )
			)
		);
		$order->save();
	}

	public static function cancel_delivery( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$rutery_id = absint( $order->get_meta( '_rutery_order_id', true ) );
		if ( ! $rutery_id || 'yes' === $order->get_meta( '_rutery_cancel_requested', true ) ) {
			return;
		}

		$client = new Rutery_WC_API_Client();
		$result = $client->cancel_order( $rutery_id, __( 'WooCommerce order cancelled by store administrator or customer.', 'rutery-delivery-for-woocommerce' ) );

		if ( is_wp_error( $result ) ) {
			$order->add_order_note( __( 'Rutery cancellation was not confirmed. Check the Rutery delivery before retrying.', 'rutery-delivery-for-woocommerce' ) );
			$order->save();
			return;
		}

		$order->update_meta_data( '_rutery_cancel_requested', 'yes' );
		$order->add_order_note( __( 'Rutery cancellation confirmed.', 'rutery-delivery-for-woocommerce' ) );
		$order->save();
	}

	public static function render_admin_tracking( WC_Order $order ): void {
		self::render_tracking( $order );

		if ( $order->get_meta( '_rutery_order_id', true ) ) {
			self::render_admin_delivery_status( $order );
			return;
		}

		if (
			! $order->get_meta( '_rutery_last_error', true )
			|| ! in_array( $order->get_status(), array( 'processing', 'completed' ), true )
			|| ! self::has_rutery_shipping( $order )
		) {
			return;
		}

		$retry_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'rutery_wc_retry_delivery',
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			'rutery_wc_retry_delivery_' . $order->get_id()
		);
		echo '<p><a class="button button-secondary" href="' . esc_url( $retry_url ) . '">' . esc_html__( 'Retry Rutery delivery creation', 'rutery-delivery-for-woocommerce' ) . '</a></p>';
	}

	private static function render_admin_delivery_status( WC_Order $order ): void {
		$rutery_id = absint( $order->get_meta( '_rutery_order_id', true ) );
		$status    = (string) $order->get_meta( '_rutery_delivery_status', true );
		$label     = Rutery_WC_Delivery_Status::label_for_key( $status );
		$updated   = (string) $order->get_meta( '_rutery_delivery_status_updated_at', true );

		echo '<p><strong>' . esc_html__( 'Rutery delivery status:', 'rutery-delivery-for-woocommerce' ) . '</strong> ' . esc_html( $label ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Rutery order:', 'rutery-delivery-for-woocommerce' ) . '</strong> #' . esc_html( (string) $rutery_id ) . '</p>';
		if ( '' !== $updated ) {
			$last_update_label = sprintf(
				/* translators: %s: Date and time of the most recent Rutery delivery status update. */
				__( 'Last Rutery status update: %s', 'rutery-delivery-for-woocommerce' ),
				$updated
			);
			echo '<p class="description">' . esc_html( $last_update_label ) . '</p>';
		}

		$sync_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'rutery_wc_sync_delivery_status',
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			'rutery_wc_sync_delivery_status_' . $order->get_id()
		);
		echo '<p><a class="button button-secondary" href="' . esc_url( $sync_url ) . '">' . esc_html__( 'Refresh status from Rutery', 'rutery-delivery-for-woocommerce' ) . '</a></p>';
	}

	public static function render_customer_tracking( $order ): void {
		if ( $order instanceof WC_Order ) {
			self::render_tracking( $order );
		}
	}

	private static function render_tracking( WC_Order $order ): void {
		$url = (string) $order->get_meta( '_rutery_tracking_url', true );
		if ( '' === $url ) {
			return;
		}
		echo '<p><strong>' . esc_html__( 'Rutery tracking:', 'rutery-delivery-for-woocommerce' ) . '</strong> <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Track delivery', 'rutery-delivery-for-woocommerce' ) . '</a></p>';
	}


	private static function has_rutery_shipping( WC_Order $order ): bool {
		foreach ( $order->get_items( 'shipping' ) as $shipping_item ) {
			if ( 'rutery_delivery' === $shipping_item->get_method_id() ) {
				return true;
			}
		}
		return false;
	}

	private static function store_delivery_price_and_check_difference( WC_Order $order, array $rutery_order ): void {
		$currency = $order->get_currency();
		$actual   = null;
		if ( 'USD' === $currency && isset( $rutery_order['costo_envio_usd'] ) ) {
			$actual = (float) $rutery_order['costo_envio_usd'];
		} elseif ( 'VES' === $currency && isset( $rutery_order['costo_envio_ves'] ) ) {
			$actual = (float) $rutery_order['costo_envio_ves'];
		}
		if ( null === $actual ) {
			return;
		}

		$order->update_meta_data( '_rutery_delivery_cost', $actual );
		$order->update_meta_data( '_rutery_delivery_currency', $currency );

		foreach ( $order->get_items( 'shipping' ) as $shipping_item ) {
			if ( 'rutery_delivery' !== $shipping_item->get_method_id() ) {
				continue;
			}
			$checkout_amount = (float) $shipping_item->get_total();
			if ( abs( $checkout_amount - $actual ) > 0.01 ) {
				$order->add_order_note(
					sprintf(
						/* translators: 1: checkout shipping amount, 2: Rutery final amount, 3: currency */
						__( 'Rutery recalculated the delivery price at order creation. Checkout: %1$s; Rutery final: %2$s %3$s. Review the difference before settlement.', 'rutery-delivery-for-woocommerce' ),
						wc_format_decimal( $checkout_amount, 2 ),
						wc_format_decimal( $actual, 2 ),
						$currency
					)
				);
			}
			break;
		}
	}

	private static function destination_address( WC_Order $order ): string {
		$parts = array(
			$order->get_shipping_address_1(),
			$order->get_shipping_address_2(),
			$order->get_shipping_city(),
			$order->get_shipping_state(),
			$order->get_shipping_postcode(),
			$order->get_shipping_country(),
		);

		if ( '' === trim( implode( '', $parts ) ) ) {
			$parts = array(
				$order->get_billing_address_1(),
				$order->get_billing_address_2(),
				$order->get_billing_city(),
				$order->get_billing_state(),
				$order->get_billing_postcode(),
				$order->get_billing_country(),
			);
		}

		return trim( implode( ', ', array_filter( array_map( 'trim', $parts ) ) ) );
	}
}
