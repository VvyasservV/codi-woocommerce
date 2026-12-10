<?php
/**
 * Caja "Etapas de cobro" en el pedido: el negocio habilita la siguiente etapa
 * y el cliente recibe un correo con el enlace para pagarla con CoDi.
 */

defined( 'ABSPATH' ) || exit;

class Codiwc_Admin {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'caja' ) );
		add_action( 'admin_post_codiwc_habilitar', array( __CLASS__, 'habilitar' ) );
		add_action( 'admin_notices', array( __CLASS__, 'avisos' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CODIWC_FILE ), array( __CLASS__, 'enlace_ajustes' ) );
	}

	public static function enlace_ajustes( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=codiwc' ) ) . '">' . esc_html__( 'Ajustes', 'codiwc' ) . '</a>' );
		return $links;
	}

	public static function caja() {
		$pantalla = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'codi-etapas', __( 'Etapas de cobro (CoDi)', 'codiwc' ), array( __CLASS__, 'pintar' ), $pantalla, 'side', 'high' );
	}

	public static function pintar( $post_u_order ) {
		$order = $post_u_order instanceof WC_Order ? $post_u_order : wc_get_order( $post_u_order->ID );
		if ( ! Codiwc_Sync::es_de_codiwc( $order ) ) {
			echo '<p>' . esc_html__( 'Este pedido no se cobró con CoDi.', 'codiwc' ) . '</p>';
			return;
		}
		$pedido = Codiwc_Sync::refrescar( $order );
		if ( ! $pedido ) {
			$pedido = $order->get_meta( '_codiwc_estado' );
			echo '<p><em>' . esc_html__( 'No pude consultar el backend; muestro lo último que sé.', 'codiwc' ) . '</em></p>';
		}
		if ( ! is_array( $pedido ) || empty( $pedido['etapas'] ) ) {
			return;
		}
		/* translators: 1: pagado, 2: total */
		echo '<p><strong>' . esc_html( sprintf( __( 'Pagado $%1$s de $%2$s', 'codiwc' ), number_format( (float) $pedido['pagado'], 2 ), number_format( (float) $pedido['total'], 2 ) ) ) . '</strong></p><ol>';
		$siguiente = null;
		$hay_por_cobrar = false;
		foreach ( $pedido['etapas'] as $e ) {
			$etiqueta = array(
				'pagada'     => __( 'pagada', 'codiwc' ),
				'por_cobrar' => __( 'esperando pago', 'codiwc' ),
				'pendiente'  => __( 'pendiente', 'codiwc' ),
			);
			echo '<li>' . esc_html( $e['nombre'] . ' · $' . number_format( (float) $e['monto'], 2 ) . ' · ' . ( isset( $etiqueta[ $e['estado'] ] ) ? $etiqueta[ $e['estado'] ] : $e['estado'] ) ) . '</li>';
			$hay_por_cobrar = $hay_por_cobrar || 'por_cobrar' === $e['estado'];
			if ( ! $siguiente && 'pendiente' === $e['estado'] ) {
				$siguiente = $e;
			}
		}
		echo '</ol>';
		if ( $siguiente && ! $hay_por_cobrar ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=codiwc_habilitar&order=' . $order->get_id() . '&etapa=' . (int) $siguiente['orden'] ), 'codiwc_habilitar_' . $order->get_id() );
			/* translators: %s: nombre de la etapa */
			echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Cobrar %s', 'codiwc' ), $siguiente['nombre'] ) ) . '</a></p>';
			echo '<p class="description">' . esc_html__( 'Le mandamos al cliente un correo con el enlace para pagar con CoDi.', 'codiwc' ) . '</p>';
		} elseif ( $hay_por_cobrar ) {
			echo '<p><a href="' . esc_url( $order->get_checkout_payment_url( true ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Enlace de pago para el cliente', 'codiwc' ) . '</a></p>';
		}
	}

	public static function habilitar() {
		$id    = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		$orden = isset( $_GET['etapa'] ) ? absint( $_GET['etapa'] ) : 0;
		check_admin_referer( 'codiwc_habilitar_' . $id );
		$order = wc_get_order( $id );
		if ( ! $order || ! current_user_can( 'edit_shop_orders' ) || ! Codiwc_Sync::es_de_codiwc( $order ) ) {
			wp_die( esc_html__( 'No tienes permiso para esto.', 'codiwc' ) );
		}
		$aviso = 'ok';
		try {
			$pedido = Codiwc_Api::desde_ajustes()->habilitar_etapa( $order->get_meta( '_codiwc_ref' ), $orden );
			Codiwc_Sync::aplicar( $order, $pedido );
			$etapa = null;
			foreach ( $pedido['etapas'] as $e ) {
				if ( (int) $e['orden'] === $orden ) {
					$etapa = $e;
				}
			}
			if ( self::correo_etapa( $order, $etapa ) ) {
				/* translators: %s: etapa */
				$order->add_order_note( sprintf( __( 'CoDi: se habilitó el cobro de %s y se envió el enlace al cliente.', 'codiwc' ), $etapa['nombre'] ) );
			} else {
				$aviso = 'sin_correo';
				/* translators: %s: etapa */
				$order->add_order_note( sprintf( __( 'CoDi: se habilitó el cobro de %s, pero no se pudo enviar el correo. Comparte el enlace de pago con el cliente.', 'codiwc' ), $etapa['nombre'] ) );
			}
		} catch ( Exception $e ) {
			$aviso = rawurlencode( $e->getMessage() );
		}
		wp_safe_redirect( add_query_arg( 'codiwc_aviso', $aviso, $order->get_edit_order_url() ) );
		exit;
	}

	/** @return bool Si WordPress pudo mandar el correo. */
	private static function correo_etapa( $order, $etapa ) {
		$mailer = WC()->mailer();
		/* translators: 1: tienda, 2: etapa */
		$asunto = sprintf( __( '%1$s: ya puedes pagar %2$s', 'codiwc' ), get_bloginfo( 'name' ), $etapa['nombre'] );
		$cuerpo = '<p>' . esc_html( sprintf(
			/* translators: 1: nombre, 2: etapa, 3: pedido, 4: monto */
			__( 'Hola %1$s, tu pedido #%3$s avanzó y ya toca pagar %2$s por $%4$s.', 'codiwc' ),
			$order->get_billing_first_name(), $etapa['nombre'], $order->get_order_number(), number_format( (float) $etapa['monto'], 2 )
		) ) . '</p><p><a href="' . esc_url( $order->get_checkout_payment_url( true ) ) . '">' . esc_html__( 'Pagar con CoDi', 'codiwc' ) . '</a></p>';
		return (bool) $mailer->send( $order->get_billing_email(), $asunto, $mailer->wrap_message( $asunto, $cuerpo ) );
	}

	public static function avisos() {
		if ( empty( $_GET['codiwc_aviso'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$aviso = sanitize_text_field( wp_unslash( $_GET['codiwc_aviso'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'ok' === $aviso ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'CoDi: etapa habilitada y correo enviado al cliente.', 'codiwc' ) . '</p></div>';
		} elseif ( 'sin_correo' === $aviso ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'CoDi: etapa habilitada, pero no se pudo enviar el correo. Copia el enlace de pago de la caja "Etapas de cobro" y mándaselo al cliente.', 'codiwc' ) . '</p></div>';
		} else {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( 'CoDi: ' . $aviso ) . '</p></div>';
		}
	}
}
