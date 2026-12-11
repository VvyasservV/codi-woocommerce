<?php
/**
 * Plugin Name:       Paga con CoDi para WooCommerce
 * Plugin URI:        https://github.com/VvyasservV/codi-woocommerce
 * Description:       Cobra tus pedidos de WooCommerce con CoDi (sin comisión) usando la API de pey. Incluye cobro por etapas: anticipo, avance y liquidación.
 * Version:           0.2.0
 * Author:            Yasser Cruz Miranda
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 8.0
 * WC tested up to:     11.3
 * Text Domain:       codiwc
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'CODIWC_VERSION', '0.2.0' );
define( 'CODIWC_FILE', __FILE__ );
define( 'CODIWC_DIR', plugin_dir_path( __FILE__ ) );
define( 'CODIWC_URL', plugin_dir_url( __FILE__ ) );

// Compatible con HPOS (tablas de pedidos nuevas) y con el checkout de bloques
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
	}
} );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		add_action( 'admin_notices', function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Paga con CoDi necesita WooCommerce activo.', 'codiwc' ) . '</p></div>';
		} );
		return;
	}
	require_once CODIWC_DIR . 'includes/class-codiwc-api.php';
	require_once CODIWC_DIR . 'includes/class-codiwc-etapas.php';
	require_once CODIWC_DIR . 'includes/class-codiwc-sync.php';
	require_once CODIWC_DIR . 'includes/class-codiwc-evidencia.php';
	require_once CODIWC_DIR . 'includes/class-codiwc-gateway.php';
	require_once CODIWC_DIR . 'includes/class-codiwc-admin.php';

	add_filter( 'woocommerce_payment_gateways', function ( $gateways ) {
		$gateways[] = 'Codiwc_Gateway';
		return $gateways;
	} );

	Codiwc_Etapas::init();
	Codiwc_Sync::init();
	Codiwc_Admin::init();
} );

add_action( 'woocommerce_blocks_loaded', function () {
	if ( ! class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
		return;
	}
	require_once CODIWC_DIR . 'includes/class-codiwc-blocks.php';
	add_action( 'woocommerce_blocks_payment_method_type_registration', function ( $registry ) {
		$registry->register( new Codiwc_Blocks() );
	} );
} );
