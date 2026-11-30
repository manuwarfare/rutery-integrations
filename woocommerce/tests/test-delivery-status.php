<?php
/**
 * Dependency-free tests for Rutery status mapping and monotonic transitions.
 *
 * Run: php woocommerce/tests/test-delivery-status.php
 */
define( 'ABSPATH', __DIR__ );

function __( string $text, string $domain = '' ): string {
	return $text;
}

function sanitize_key( string $key ): string {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', $key ) );
}

function current_time( string $type ): string {
	return '2026-11-30 12:00:00';
}

final class WC_Order {
	private array $meta = array();
	private string $status;
	private string $payment_method;
	public array $notes = array();

	public function __construct( string $status = 'processing', string $payment_method = 'bacs' ) {
		$this->status         = $status;
		$this->payment_method = $payment_method;
	}

	public function get_payment_method(): string {
		return $this->payment_method;
	}

	public function get_meta( string $key, bool $single = true ) {
		return $this->meta[ $key ] ?? '';
	}

	public function update_meta_data( string $key, $value ): void {
		$this->meta[ $key ] = $value;
	}

	public function get_status(): string {
		return $this->status;
	}

	public function update_status( string $status, string $note = '' ): void {
		$this->status = $status;
		if ( '' !== $note ) {
			$this->notes[] = $note;
		}
	}

	public function add_order_note( string $note ): void {
		$this->notes[] = $note;
	}

	public function save(): void {}

	public function meta_value( string $key ) {
		return $this->meta[ $key ] ?? '';
	}
}

require_once dirname( __DIR__ ) . '/includes/class-rutery-delivery-status.php';

function rutery_status_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

rutery_status_assert(
	'delivered' === Rutery_WC_Delivery_Status::from_event( 'order.delivered' )['key'],
	'maps order.delivered to delivered'
);
rutery_status_assert(
	'delivered' === Rutery_WC_Delivery_Status::from_api_status( 'ENTREGADA' )['key'],
	'maps Rutery API status ENTREGADA to delivered'
);
rutery_status_assert(
	'cancelled' === Rutery_WC_Delivery_Status::from_api_status( 'CANCELADA' )['key'],
	'maps Rutery API status CANCELADA to cancelled'
);
rutery_status_assert(
	'awaiting_rider' === Rutery_WC_Delivery_Status::from_api_status( 'EN_REPOSO' )['key'],
	'maps a Rutery resting state to waiting for rider assignment'
);
rutery_status_assert(
	'awaiting_rider' === Rutery_WC_Delivery_Status::from_api_status( 'SIN_RIDER_DISPONIBLE' )['key'],
	'maps no-rider state to waiting for rider assignment'
);

rutery_status_assert(
	null === Rutery_WC_Delivery_Status::from_api_status( 'UNKNOWN' ),
	'does not invent a mapping for an unknown API status'
);
rutery_status_assert(
	Rutery_WC_Delivery_Status::can_advance( 'created', 'assigned' ),
	'allows forward movement from created to assigned'
);
rutery_status_assert(
	Rutery_WC_Delivery_Status::can_advance( 'on_way', 'delivered' ),
	'allows delivery after on-way'
);
rutery_status_assert(
	! Rutery_WC_Delivery_Status::can_advance( 'delivered', 'on_way' ),
	'does not move a delivered delivery back to on-way'
);
rutery_status_assert(
	! Rutery_WC_Delivery_Status::can_advance( 'cancelled', 'delivered' ),
	'does not move a cancelled delivery to delivered'
);

$completed_early = new WC_Order( 'completed' );
Rutery_WC_Delivery_Status::apply_to_order(
	$completed_early,
	Rutery_WC_Delivery_Status::from_event( 'order.assigned' ),
	'webhook'
);
rutery_status_assert( 'completed' === $completed_early->get_status(), 'intermediate Rutery events do not downgrade an already completed WooCommerce order' );

$cod_order = new WC_Order( 'processing', 'cod' );
Rutery_WC_Delivery_Status::apply_to_order(
	$cod_order,
	Rutery_WC_Delivery_Status::from_event( 'order.delivered' ),
	'webhook'
);
rutery_status_assert( 'processing' === $cod_order->get_status(), 'a delivered Cash on Delivery order stays Processing until payment collection is confirmed' );
rutery_status_assert( 'delivered' === $cod_order->meta_value( '_rutery_delivery_status' ), 'Cash on Delivery order stores the separate delivered logistics state' );
rutery_status_assert(
	count( array_filter( $cod_order->notes, static fn ( $note ) => false !== strpos( $note, 'payment remains pending' ) ) ) > 0,
	'Cash on Delivery order note reminds the merchant to confirm collection before completing the order'
);

$prepaid_order = new WC_Order( 'processing', 'stripe' );
Rutery_WC_Delivery_Status::apply_to_order(
	$prepaid_order,
	Rutery_WC_Delivery_Status::from_event( 'order.delivered' ),
	'webhook'
);
rutery_status_assert( 'completed' === $prepaid_order->get_status(), 'a previously paid order becomes Completed when Rutery confirms delivery' );

$order = new WC_Order( 'processing' );
$applied = Rutery_WC_Delivery_Status::apply_to_order(
	$order,
	Rutery_WC_Delivery_Status::from_event( 'order.delivered' ),
	'webhook'
);
rutery_status_assert( $applied, 'applies a delivered webhook' );
rutery_status_assert( 'completed' === $order->get_status(), 'moves WooCommerce order to completed' );
rutery_status_assert( 'delivered' === $order->meta_value( '_rutery_delivery_status' ), 'persists delivered integration status' );
rutery_status_assert( 'webhook' === $order->meta_value( '_rutery_delivery_status_source' ), 'records status source' );

Rutery_WC_Delivery_Status::apply_to_order(
	$order,
	Rutery_WC_Delivery_Status::from_event( 'order.on_way' ),
	'webhook'
);
rutery_status_assert( 'completed' === $order->get_status(), 'an older webhook cannot downgrade the WooCommerce order' );
rutery_status_assert( 'delivered' === $order->meta_value( '_rutery_delivery_status' ), 'an older webhook cannot downgrade Rutery status metadata' );

$cancelled = new WC_Order( 'processing' );
Rutery_WC_Delivery_Status::apply_to_order(
	$cancelled,
	Rutery_WC_Delivery_Status::from_event( 'order.cancelled' ),
	'webhook'
);
rutery_status_assert( 'cancelled' === $cancelled->get_status(), 'maps cancellation to WooCommerce cancelled' );
rutery_status_assert( 'yes' === $cancelled->meta_value( '_rutery_cancel_requested' ), 'prevents cancellation echo back to Rutery' );

echo "PASS: 23 Rutery delivery status checks\n";
