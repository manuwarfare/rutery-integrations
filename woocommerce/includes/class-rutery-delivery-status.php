<?php
defined( 'ABSPATH' ) || exit;

/**
 * Maps Rutery delivery events/API states to a stable WooCommerce-side status.
 */
final class Rutery_WC_Delivery_Status {
	private const STATUSES = array(
		'created' => array(
			'rank'       => 0,
			'woo_status' => null,
			'terminal'   => false,
		),
		'awaiting_rider' => array(
			'rank'       => 5,
			'woo_status' => null,
			'terminal'   => false,
		),
		'assigned' => array(
			'rank'       => 10,
			'woo_status' => null,
			'terminal'   => false,
		),
		'at_pickup' => array(
			'rank'       => 20,
			'woo_status' => null,
			'terminal'   => false,
		),
		'on_way' => array(
			'rank'       => 30,
			'woo_status' => null,
			'terminal'   => false,
		),
		'delivered' => array(
			'rank'       => 40,
			'woo_status' => 'completed',
			'terminal'   => true,
		),
		'cancelled' => array(
			'rank'       => 40,
			'woo_status' => 'cancelled',
			'terminal'   => true,
		),
	);

	private const EVENT_TO_STATUS = array(
		'order.created'    => 'created',
		'order.assigned'   => 'assigned',
		'order.at_pickup'  => 'at_pickup',
		'order.on_way'     => 'on_way',
		'order.delivered'  => 'delivered',
		'order.cancelled'  => 'cancelled',
	);

	private const API_TO_STATUS = array(
		'PENDIENTE'           => 'created',
		'EN_REPOSO'           => 'awaiting_rider',
		'SIN_RIDER_DISPONIBLE' => 'awaiting_rider',
		'ASIGNADA'            => 'assigned',
		'EN_SITIO'  => 'at_pickup',
		'EN_CAMINO' => 'on_way',
		'ENTREGADA' => 'delivered',
		'CANCELADA' => 'cancelled',
	);

	public static function from_event( string $event_name ): ?array {
		$key = self::EVENT_TO_STATUS[ $event_name ] ?? '';
		return self::for_key( $key );
	}

	public static function from_api_status( string $api_status ): ?array {
		$key = self::API_TO_STATUS[ strtoupper( trim( $api_status ) ) ] ?? '';
		return self::for_key( $key );
	}

	public static function for_key( string $key ): ?array {
		if ( ! isset( self::STATUSES[ $key ] ) ) {
			return null;
		}

		$details          = self::STATUSES[ $key ];
		$details['key']   = $key;
		$details['label'] = self::label_for_key( $key );
		return $details;
	}

	public static function label_for_key( string $key ): string {
		switch ( $key ) {
			case 'created':
				return __( 'Created in Rutery', 'rutery-delivery-for-woocommerce' );
			case 'awaiting_rider':
				return __( 'Waiting for rider assignment', 'rutery-delivery-for-woocommerce' );
			case 'assigned':
				return __( 'Rider assigned', 'rutery-delivery-for-woocommerce' );
			case 'at_pickup':
				return __( 'Rider at merchant', 'rutery-delivery-for-woocommerce' );
			case 'on_way':
				return __( 'On the way to customer', 'rutery-delivery-for-woocommerce' );
			case 'delivered':
				return __( 'Delivered', 'rutery-delivery-for-woocommerce' );
			case 'cancelled':
				return __( 'Cancelled', 'rutery-delivery-for-woocommerce' );
			default:
				return __( 'Waiting for Rutery update', 'rutery-delivery-for-woocommerce' );
		}
	}

	/**
	 * Delivery state can only move forward. Delivered and cancelled are terminal.
	 */
	public static function can_advance( string $current_key, string $incoming_key ): bool {
		$current  = self::for_key( $current_key );
		$incoming = self::for_key( $incoming_key );

		if ( ! $incoming ) {
			return false;
		}
		if ( ! $current ) {
			return true;
		}
		if ( $current_key === $incoming_key ) {
			return true;
		}
		if ( ! empty( $current['terminal'] ) ) {
			return false;
		}

		return $incoming['rank'] > $current['rank'];
	}

	/**
	 * Apply the newest known Rutery state and reconcile WooCommerce's order
	 * status even when an older webhook arrives after a newer state.
	 *
	 * @return bool True when the Rutery-side state was accepted.
	 */
	public static function apply_to_order( WC_Order $order, array $incoming, string $source ): bool {
		$incoming_key = (string) ( $incoming['key'] ?? '' );
		$current_key  = (string) $order->get_meta( '_rutery_delivery_status', true );
		$accepted     = self::can_advance( $current_key, $incoming_key );
		$effective    = $accepted ? self::for_key( $incoming_key ) : self::for_key( $current_key );

		if ( ! $effective ) {
			return false;
		}

		if ( $accepted ) {
			$order->update_meta_data( '_rutery_delivery_status', $effective['key'] );
			$order->update_meta_data( '_rutery_delivery_status_updated_at', current_time( 'mysql' ) );
			$order->update_meta_data( '_rutery_delivery_status_source', sanitize_key( $source ) );

			if ( 'cancelled' === $effective['key'] ) {
				// Persist the guard before changing WooCommerce's status, because
				// that transition invokes the outbound cancellation hook.
				$order->update_meta_data( '_rutery_cancel_requested', 'yes' );
				$order->save();
			}
		}

		// WooCommerce's built-in Cash on Delivery gateway must remain
		// Processing until the merchant confirms collection. Delivery completion
		// is stored separately in Rutery metadata and must not imply payment.
		$is_cash_on_delivery = 'cod' === $order->get_payment_method();
		$woo_status = ( 'delivered' === $effective['key'] && $is_cash_on_delivery )
			? null
			: $effective['woo_status'];

		if ( $woo_status && $order->get_status() !== $woo_status ) {
			$order->update_status(
				$woo_status,
				sprintf(
					/* translators: %s: Rutery delivery status */
					__( 'Rutery delivery status: %s.', 'rutery-delivery-for-woocommerce' ),
					$effective['label']
				)
			);
		} elseif ( $accepted && $current_key !== $effective['key'] ) {
			if ( 'delivered' === $effective['key'] && $is_cash_on_delivery ) {
				$order->add_order_note(
					__( 'Rutery marked the delivery as Delivered. Cash-on-delivery payment remains pending; confirm payment collection before marking this WooCommerce order Completed.', 'rutery-delivery-for-woocommerce' )
				);
			} else {
				$order->add_order_note(
					sprintf(
						/* translators: %s: Rutery delivery status */
						__( 'Rutery delivery status: %s.', 'rutery-delivery-for-woocommerce' ),
						$effective['label']
					)
				);
			}
		}

		$order->update_meta_data( '_rutery_delivery_status_checked_at', current_time( 'mysql' ) );
		$order->save();

		return $accepted;
	}
}
