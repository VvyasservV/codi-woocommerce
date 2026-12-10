<?php
/**
 * Soporte para el checkout de bloques de WooCommerce.
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class Codiwc_Blocks extends AbstractPaymentMethodType {
	protected $name = 'codiwc';

	public function initialize() {
		$this->settings = get_option( 'woocommerce_codiwc_settings', array() );
	}

	public function is_active() {
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		return isset( $gateways['codiwc'] ) && $gateways['codiwc']->is_available();
	}

	public function get_payment_method_script_handles() {
		wp_register_script( 'codiwc-blocks', CODIWC_URL . 'assets/blocks.js', array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ), CODIWC_VERSION, true );
		return array( 'codiwc-blocks' );
	}

	public function get_payment_method_data() {
		return array(
			'title'       => isset( $this->settings['title'] ) ? $this->settings['title'] : __( 'Paga con CoDi', 'codiwc' ),
			'description' => isset( $this->settings['description'] ) ? $this->settings['description'] : '',
			'icon'        => CODIWC_URL . 'assets/codi.svg',
			'siguiente'   => __( 'Al confirmar verás un código QR para pagar desde la app de tu banco, o te mandamos el cobro a tu celular.', 'codiwc' ),
			'supports'    => array( 'products' ),
		);
	}
}
