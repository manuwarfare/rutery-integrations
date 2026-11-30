<?php
defined( 'ABSPATH' ) || exit;

/**
 * Rutery native shipping method.
 */
final class Rutery_WC_Shipping_Method extends WC_Shipping_Method {
	public function __construct( $instance_id = 0 ) {
		$this->id                 = 'rutery_delivery';
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Rutery Delivery', 'rutery-delivery-for-woocommerce' );
		$this->method_description = __( 'Live delivery pricing calculated by Rutery for the destination address.', 'rutery-delivery-for-woocommerce' );
		$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );

		$this->init();
	}

	public function init(): void {
		$this->init_form_fields();
		$this->init_instance_form_fields();
		$this->init_settings();
		$this->init_instance_settings();

		$this->enabled = $this->get_option( 'enabled', 'yes' );
		$this->title   = $this->get_option( 'title', __( 'Rutery Delivery', 'rutery-delivery-for-woocommerce' ) );

		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init_form_fields(): void {
		$this->form_fields = array();
	}

	public function init_instance_form_fields(): void {
		$this->instance_form_fields = array(
			'enabled' => array(
				'title'   => __( 'Enable', 'rutery-delivery-for-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Rutery for this shipping zone', 'rutery-delivery-for-woocommerce' ),
				'default' => 'yes',
			),
			'title' => array(
				'title'       => __( 'Method title', 'rutery-delivery-for-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Shown to customers during checkout.', 'rutery-delivery-for-woocommerce' ),
				'default'     => __( 'Rutery Delivery', 'rutery-delivery-for-woocommerce' ),
				'desc_tip'    => true,
			),
		);
	}

	public function calculate_shipping( $package = array() ): void {
		if ( 'yes' !== $this->enabled ) {
			return;
		}

		$api_url = (string) get_option( 'woocommerce_rutery_api_url', 'https://rutery.com/api/v1' );
		$api_key = (string) get_option( 'woocommerce_rutery_api_key', '' );

		$destination = $package['destination'] ?? array();
		$address     = trim(
			implode(
				', ',
				array_filter(
					array(
						(string) ( $destination['address'] ?? '' ),
						(string) ( $destination['address_2'] ?? '' ),
						(string) ( $destination['city'] ?? '' ),
						(string) ( $destination['state'] ?? '' ),
						(string) ( $destination['postcode'] ?? '' ),
						(string) ( $destination['country'] ?? '' ),
					)
				)
			)
		);

		if ( '' === $address ) {
			return;
		}

		$client = new Rutery_WC_API_Client( $api_url, $api_key );
		$quote  = $client->quote( array( 'direccion_destino' => $address ) );

		if ( is_wp_error( $quote ) || ! isset( $quote['costo_envio_usd'], $quote['costo_envio_ves'] ) ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning(
					'Rutery quote unavailable; shipping method omitted from this calculation.',
					array( 'source' => 'rutery-delivery-for-woocommerce' )
				);
			}
			return;
		}

		$currency = get_woocommerce_currency();
		if ( 'USD' === $currency ) {
			$amount = (float) $quote['costo_envio_usd'];
		} elseif ( 'VES' === $currency ) {
			$amount = (float) $quote['costo_envio_ves'];
		} else {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->error( 'Rutery returns USD and VES prices only; this store currency is not supported.', array( 'source' => 'rutery-delivery-for-woocommerce' ) );
			}
			return;
		}
		if ( $amount < 0 ) {
			return;
		}

		$this->add_rate(
			array(
				'id'        => $this->get_rate_id(),
				'label'     => $this->title,
				'cost'      => $amount,
				'package'   => $package,
				'meta_data' => array(
					'_rutery_quote' => array(
						'address' => $address,
						'amount'  => $amount,
					),
				),
			)
		);
	}
}
