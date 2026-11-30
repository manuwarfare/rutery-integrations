<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin-post handlers are kept separate from WC_Settings_Page because these
 * endpoints also run on admin-post.php, where WooCommerce does not load tabs.
 */
final class Rutery_WC_Admin_Actions {
	public static function init(): void {
		add_action( 'admin_post_rutery_wc_test_connection', array( __CLASS__, 'test_connection' ) );
		add_action( 'admin_post_rutery_wc_register_webhook', array( __CLASS__, 'register_webhook' ) );
		add_action( 'admin_post_rutery_wc_delete_webhook', array( __CLASS__, 'delete_webhook' ) );
		add_action( 'admin_post_rutery_wc_retry_delivery', array( __CLASS__, 'retry_delivery' ) );
		add_action( 'admin_post_rutery_wc_sync_delivery_status', array( __CLASS__, 'sync_delivery_status' ) );
	}

	public static function test_connection(): void {
		self::authorize( 'rutery_wc_test_connection' );
		$result = ( new Rutery_WC_API_Client() )->test_connection();

		$settings_url = add_query_arg(
			array(
				'page'              => 'wc-settings',
				'tab'               => 'rutery',
				'rutery_connection' => is_wp_error( $result ) ? 'failed' : 'success',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( add_query_arg( 'rutery_notice_nonce', wp_create_nonce( 'rutery_wc_settings_notice' ), $settings_url ) );
		exit;
	}

	public static function register_webhook(): void {
		self::authorize( 'rutery_wc_register_webhook' );

		if ( '' === (string) get_option( 'woocommerce_rutery_webhook_secret', '' ) ) {
			self::redirect_webhook_result( 'failed' );
		}

		$result = ( new Rutery_WC_API_Client() )->create_webhook_subscription(
			rest_url( 'rutery/v1/webhook' ),
			array( 'order.created', 'order.assigned', 'order.at_pickup', 'order.on_way', 'order.delivered', 'order.cancelled' )
		);

		if ( ! is_wp_error( $result ) && ! empty( $result['id'] ) ) {
			update_option( 'woocommerce_rutery_webhook_subscription_id', absint( $result['id'] ), false );
		}

		self::redirect_webhook_result( is_wp_error( $result ) || empty( $result['id'] ) ? 'failed' : 'success' );
	}

	public static function retry_delivery(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce orders.', 'rutery-delivery-for-woocommerce' ) );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		check_admin_referer( 'rutery_wc_retry_delivery_' . $order_id );
		$order = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order || ! in_array( $order->get_status(), array( 'processing', 'completed' ), true ) || $order->get_meta( '_rutery_order_id', true ) ) {
			wp_die( esc_html__( 'This order is not eligible for a Rutery delivery retry.', 'rutery-delivery-for-woocommerce' ) );
		}

		$has_rutery_shipping = false;
		foreach ( $order->get_items( 'shipping' ) as $shipping_item ) {
			if ( 'rutery_delivery' === $shipping_item->get_method_id() ) {
				$has_rutery_shipping = true;
				break;
			}
		}
		if ( ! $has_rutery_shipping ) {
			wp_die( esc_html__( 'This order did not use Rutery Delivery.', 'rutery-delivery-for-woocommerce' ) );
		}

		$order->delete_meta_data( '_rutery_create_attempts' );
		$order->add_order_note( __( 'A store administrator manually requested a Rutery delivery retry.', 'rutery-delivery-for-woocommerce' ) );
		$order->save();
		Rutery_WC_Order_Integration::create_delivery( $order_id );

		wp_safe_redirect( admin_url( 'post.php?post=' . $order_id . '&action=edit' ) );
		exit;
	}

	public static function sync_delivery_status(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce orders.', 'rutery-delivery-for-woocommerce' ) );
		}

		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		check_admin_referer( 'rutery_wc_sync_delivery_status_' . $order_id );
		$order = $order_id ? wc_get_order( $order_id ) : false;
		$rutery_id = $order ? absint( $order->get_meta( '_rutery_order_id', true ) ) : 0;

		if ( ! $order || ! $rutery_id ) {
			wp_die( esc_html__( 'This order does not have a Rutery delivery to synchronize.', 'rutery-delivery-for-woocommerce' ) );
		}

		$result = ( new Rutery_WC_API_Client() )->get_order_status( $rutery_id );
		if ( is_wp_error( $result ) ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: API error message */
					__( 'Rutery status synchronization failed: %s', 'rutery-delivery-for-woocommerce' ),
					sanitize_text_field( $result->get_error_message() )
				)
			);
			$order->save();
			wp_safe_redirect( $order->get_edit_order_url() );
			exit;
		}

		$api_order = $result['orden'] ?? array();
		if ( ! is_array( $api_order ) || absint( $api_order['id'] ?? 0 ) !== $rutery_id || empty( $api_order['estatus'] ) ) {
			$order->add_order_note( __( 'Rutery returned an incomplete or mismatched status response. No order status was changed.', 'rutery-delivery-for-woocommerce' ) );
			$order->save();
			wp_safe_redirect( $order->get_edit_order_url() );
			exit;
		}

		$status_details = Rutery_WC_Delivery_Status::from_api_status( (string) $api_order['estatus'] );
		if ( ! $status_details ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: Rutery API status */
					__( 'Rutery returned an unsupported delivery status: %s. No order status was changed.', 'rutery-delivery-for-woocommerce' ),
					sanitize_text_field( (string) $api_order['estatus'] )
				)
			);
			$order->save();
			wp_safe_redirect( $order->get_edit_order_url() );
			exit;
		}

		Rutery_WC_Delivery_Status::apply_to_order( $order, $status_details, 'manual_sync' );
		$order->add_order_note(
			sprintf(
				/* translators: %s: Rutery delivery status */
				__( 'Rutery status manually synchronized: %s.', 'rutery-delivery-for-woocommerce' ),
				$status_details['label']
			)
		);
		$order->save();
		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	public static function delete_webhook(): void {
		self::authorize( 'rutery_wc_delete_webhook' );

		$subscription_id = absint( get_option( 'woocommerce_rutery_webhook_subscription_id', 0 ) );
		$result = $subscription_id
			? ( new Rutery_WC_API_Client() )->delete_webhook_subscription( $subscription_id )
			: new WP_Error( 'rutery_missing_subscription', 'No webhook subscription is registered.' );

		if ( ! is_wp_error( $result ) ) {
			delete_option( 'woocommerce_rutery_webhook_subscription_id' );
		}

		self::redirect_webhook_result( is_wp_error( $result ) ? 'failed' : 'deleted' );
	}

	private static function authorize( string $nonce_action ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage WooCommerce settings.', 'rutery-delivery-for-woocommerce' ) );
		}
		check_admin_referer( $nonce_action );
	}

	private static function redirect_webhook_result( string $result ): void {
		$settings_url = add_query_arg(
			array(
				'page'           => 'wc-settings',
				'tab'            => 'rutery',
				'rutery_webhook' => $result,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( add_query_arg( 'rutery_notice_nonce', wp_create_nonce( 'rutery_wc_settings_notice' ), $settings_url ) );
		exit;
	}
}
