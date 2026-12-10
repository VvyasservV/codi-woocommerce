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
		$total  = (float) $pedido['total'];
		$pagado = (float) $pedido['pagado'];
		$pct    = $total > 0 ? min( 100, round( $pagado * 100 / $total ) ) : 0;
		self::estilos();
		echo '<div class="codiwc-caja">';
		/* translators: 1: pagado, 2: total */
		echo '<p class="codiwc-caja-total"><strong>' . esc_html( '$' . number_format( $pagado, 2 ) ) . '</strong> ' . esc_html( sprintf( __( 'de $%s pagado', 'codiwc' ), number_format( $total, 2 ) ) ) . '</p>';
		echo '<div class="codiwc-caja-barra" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . esc_attr( $pct ) . '"><span style="width:' . esc_attr( $pct ) . '%"></span></div><ol>';
		$siguiente      = null;
		$hay_por_cobrar = false;
		$etiqueta       = array(
			'pagada'     => __( 'Pagada', 'codiwc' ),
			'por_cobrar' => __( 'Esperando pago', 'codiwc' ),
			'pendiente'  => __( 'Pendiente', 'codiwc' ),
		);
		foreach ( $pedido['etapas'] as $e ) {
			printf(
				'<li class="codiwc-%1$s"><span>%2$s</span><b>%3$s</b><em>%4$s</em></li>',
				esc_attr( $e['estado'] ),
				esc_html( $e['nombre'] ),
				esc_html( '$' . number_format( (float) $e['monto'], 2 ) ),
				esc_html( isset( $etiqueta[ $e['estado'] ] ) ? $etiqueta[ $e['estado'] ] : $e['estado'] )
			);
			$hay_por_cobrar = $hay_por_cobrar || 'por_cobrar' === $e['estado'];
			if ( ! $siguiente && 'pendiente' === $e['estado'] ) {
				$siguiente = $e;
			}
		}
		echo '</ol>';
		if ( $siguiente && ! $hay_por_cobrar ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=codiwc_habilitar&order=' . $order->get_id() . '&etapa=' . (int) $siguiente['orden'] ), 'codiwc_habilitar_' . $order->get_id() );
			/* translators: 1: nombre de la etapa, 2: monto */
			echo '<p><a class="button button-primary codiwc-caja-boton" href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Cobrar %1$s · $%2$s', 'codiwc' ), $siguiente['nombre'], number_format( (float) $siguiente['monto'], 2 ) ) ) . '</a></p>';
			echo '<p class="description">' . esc_html__( 'Le mandamos al cliente un correo con el enlace para pagar con CoDi.', 'codiwc' ) . '</p>';
		} elseif ( $hay_por_cobrar ) {
			$enlace = $order->get_checkout_payment_url( true );
			echo '<p class="description">' . esc_html__( 'Esperando a que el cliente pague. Si no le llegó el correo, mándale este enlace:', 'codiwc' ) . '</p>';
			echo '<p class="codiwc-caja-enlace"><input type="text" readonly value="' . esc_attr( $enlace ) . '" onclick="this.select()" aria-label="' . esc_attr__( 'Enlace de pago para el cliente', 'codiwc' ) . '"> <a class="button" href="' . esc_url( $enlace ) . '" target="_blank" rel="noopener">' . esc_html__( 'Abrir', 'codiwc' ) . '</a></p>';
		} elseif ( ! empty( $pedido['liquidado'] ) ) {
			echo '<p class="codiwc-caja-ok">' . esc_html__( 'Pedido liquidado. No hay nada más que cobrar.', 'codiwc' ) . '</p>';
		}
		echo '</div>';
	}

	private static function estilos() {
		echo '<style>
.codiwc-caja-total{margin:0 0 6px;font-size:13px;color:#50575e}.codiwc-caja-total strong{font-size:18px;color:#1d2327}
.codiwc-caja-barra{height:6px;border-radius:3px;background:#e5e0d5;overflow:hidden;margin-bottom:10px}.codiwc-caja-barra span{display:block;height:100%;background:#0e7a55;border-radius:3px}
.codiwc-caja ol{list-style:none;margin:0 0 10px;padding:0}.codiwc-caja li{display:flex;align-items:center;gap:6px;margin:0;padding:7px 0;border-bottom:1px solid #f0f0f1;font-size:13px}
.codiwc-caja li span{flex:1}.codiwc-caja li b{font-variant-numeric:tabular-nums}
.codiwc-caja li em{font-style:normal;font-size:11px;font-weight:600;padding:2px 7px;border-radius:999px;background:#f0f0f1;color:#50575e}
.codiwc-caja li.codiwc-pagada em{background:#e2f1e9;color:#0e7a55}.codiwc-caja li.codiwc-por_cobrar em{background:#fbf0dc;color:#9a5c00}
.codiwc-caja-boton{width:100%;text-align:center}.codiwc-caja-enlace{display:flex;gap:4px}.codiwc-caja-enlace input{flex:1;min-width:0;font-size:12px}
.codiwc-caja-ok{color:#0e7a55;font-weight:600}
</style>';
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
