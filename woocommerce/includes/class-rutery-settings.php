<?php
defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce settings page and safe connection test action.
 */
final class Rutery_WC_Settings extends WC_Settings_Page {
	public function __construct() {
		$this->id    = 'rutery';
		$this->label = __( 'Rutery', 'rutery-delivery-for-woocommerce' );
		parent::__construct();
	}


	public function get_settings(): array {
		return array(
			array(
				'title' => __( 'Rutery delivery integration', 'rutery-delivery-for-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Connect this store to the Rutery merchant account. API credentials are stored server-side in WordPress options.', 'rutery-delivery-for-woocommerce' ),
				'id'    => 'rutery_settings_section',
			),
			array(
				'title'    => __( 'API URL', 'rutery-delivery-for-woocommerce' ),
				'id'       => 'woocommerce_rutery_api_url',
				'type'     => 'text',
				'default'  => 'https://rutery.com/api/v1',
				'desc_tip' => __( 'Use the official Rutery API base URL. HTTPS is required.', 'rutery-delivery-for-woocommerce' ),
			),
			array(
				'title'    => __( 'API key', 'rutery-delivery-for-woocommerce' ),
				'id'       => 'woocommerce_rutery_api_key',
				'type'     => 'password',
				'default'  => '',
				'desc_tip' => __( 'The API key belonging to this Rutery merchant account.', 'rutery-delivery-for-woocommerce' ),
			),
			array(
				'title'    => __( 'Webhook secret', 'rutery-delivery-for-woocommerce' ),
				'id'       => 'woocommerce_rutery_webhook_secret',
				'type'     => 'password',
				'default'  => '',
				'desc_tip' => __( 'Copy the merchant-specific secret from Commerce Portal → Profile → Webhook secret.', 'rutery-delivery-for-woocommerce' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'rutery_settings_section',
			),
		);
	}

	public function output(): void {
		parent::output();

		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=rutery_wc_test_connection' ),
			'rutery_wc_test_connection'
		);
		echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html__( 'Test Rutery connection', 'rutery-delivery-for-woocommerce' ) . '</a></p>';

		$has_redirect_notice = isset( $_GET['rutery_webhook'] ) || isset( $_GET['rutery_connection'] );
		if ( $has_redirect_notice ) {
			check_admin_referer( 'rutery_wc_settings_notice', 'rutery_notice_nonce' );
		}

		if ( isset( $_GET['rutery_webhook'] ) ) {
			$webhook_result = sanitize_key( wp_unslash( $_GET['rutery_webhook'] ) );
			$registered = in_array( $webhook_result, array( 'success', 'deleted' ), true );
			echo '<div class="notice ' . ( $registered ? 'notice-success' : 'notice-error' ) . '"><p>';
			$message = 'deleted' === $webhook_result
				? __( 'Rutery webhook subscription disconnected.', 'rutery-delivery-for-woocommerce' )
				: ( $registered ? __( 'Rutery webhook subscription registered.', 'rutery-delivery-for-woocommerce' ) : __( 'Webhook operation failed. Check the API key and public HTTPS access.', 'rutery-delivery-for-woocommerce' ) );
			echo esc_html( $message );
			echo '</p></div>';
		}

		$webhook_url = wp_nonce_url( admin_url( 'admin-post.php?action=rutery_wc_register_webhook' ), 'rutery_wc_register_webhook' );
		echo '<p><a class="button button-secondary" href="' . esc_url( $webhook_url ) . '">' . esc_html__( 'Register / refresh Rutery webhooks', 'rutery-delivery-for-woocommerce' ) . '</a></p>';

		$subscription_id = absint( get_option( 'woocommerce_rutery_webhook_subscription_id', 0 ) );
		if ( $subscription_id ) {
			$delete_url = wp_nonce_url( admin_url( 'admin-post.php?action=rutery_wc_delete_webhook' ), 'rutery_wc_delete_webhook' );
			$subscription_label = sprintf(
				/* translators: %d: Rutery webhook subscription ID. */
				__( 'Active Rutery webhook subscription: #%d', 'rutery-delivery-for-woocommerce' ),
				$subscription_id
			);
			echo '<p>' . esc_html( $subscription_label ) . ' <a class="button button-link-delete" href="' . esc_url( $delete_url ) . '">' . esc_html__( 'Disconnect webhook', 'rutery-delivery-for-woocommerce' ) . '</a></p>';
		}

		if ( isset( $_GET['rutery_connection'] ) ) {
			$success = 'success' === sanitize_key( wp_unslash( $_GET['rutery_connection'] ) );
			echo '<div class="notice ' . ( $success ? 'notice-success' : 'notice-error' ) . '"><p>';
			echo esc_html( $success ? __( 'Rutery connection successful.', 'rutery-delivery-for-woocommerce' ) : __( 'Rutery connection failed. Check the API URL, API key and server connectivity.', 'rutery-delivery-for-woocommerce' ) );
			echo '</p></div>';
		}
	}


}
