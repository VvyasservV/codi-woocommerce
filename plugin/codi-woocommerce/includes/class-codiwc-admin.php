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
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'scripts' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CODIWC_FILE ), array( __CLASS__, 'enlace_ajustes' ) );
	}

	public static function enlace_ajustes( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=codiwc' ) ) . '">' . esc_html__( 'Ajustes', 'codiwc' ) . '</a>' );
		return $links;
	}

	/** El selector de fotos de WordPress, solo en la pantalla del pedido. */
	public static function scripts() {
		$pantalla = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$pedido   = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		if ( $pantalla && in_array( $pantalla->id, array( $pedido, 'shop_order' ), true ) ) {
			wp_enqueue_media();
		}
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
			echo '<div class="codiwc-evidencia-campos">';
			echo '<label for="codiwc-nota"><strong>' . esc_html__( 'Avance para el cliente', 'codiwc' ) . '</strong> <span>(' . esc_html__( 'opcional', 'codiwc' ) . ')</span></label>';
			echo '<textarea id="codiwc-nota" rows="3" maxlength="' . esc_attr( Codiwc_Evidencia::MAX_NOTA ) . '" placeholder="' . esc_attr__( 'Ej. La mesa ya está armada; sigue el barniz.', 'codiwc' ) . '"></textarea>';
			echo '<input type="hidden" id="codiwc-foto" value="">';
			echo '<div class="codiwc-foto-vista" id="codiwc-foto-vista" hidden></div>';
			echo '<p><button type="button" class="button codiwc-elegir-foto" id="codiwc-elegir-foto">' . esc_html__( 'Agregar foto del avance', 'codiwc' ) . '</button> <button type="button" class="button-link codiwc-quitar-foto" id="codiwc-quitar-foto" hidden>' . esc_html__( 'Quitar', 'codiwc' ) . '</button></p>';
			echo '<p class="description">' . esc_html__( 'El cliente ve la nota y la foto en su página de pago y en el correo, antes de pagar.', 'codiwc' ) . '</p>';
			echo '</div>';
			/* translators: 1: nombre de la etapa, 2: monto */
			echo '<p><a class="button button-primary codiwc-caja-boton" id="codiwc-cobrar" href="' . esc_url( $url ) . '">' . esc_html( sprintf( __( 'Cobrar %1$s · $%2$s', 'codiwc' ), $siguiente['nombre'], number_format( (float) $siguiente['monto'], 2 ) ) ) . '</a></p>';
			echo '<p class="description">' . esc_html__( 'Le mandamos al cliente un correo con el enlace para pagar con CoDi.', 'codiwc' ) . '</p>';
			self::script_evidencia();
		} elseif ( $hay_por_cobrar ) {
			$enlace = $order->get_checkout_payment_url( true );
			echo '<p class="description">' . esc_html__( 'Esperando a que el cliente pague. Si no le llegó el correo, mándale este enlace:', 'codiwc' ) . '</p>';
			echo '<p class="codiwc-caja-enlace"><input type="text" readonly value="' . esc_attr( $enlace ) . '" onclick="this.select()" aria-label="' . esc_attr__( 'Enlace de pago para el cliente', 'codiwc' ) . '"> <a class="button" href="' . esc_url( $enlace ) . '" target="_blank" rel="noopener">' . esc_html__( 'Abrir', 'codiwc' ) . '</a></p>';
			$actual = Codiwc_Evidencia::etapa_por_cobrar( $pedido );
			$ev     = $actual ? Codiwc_Evidencia::de_etapa( $order, $actual['orden'] ) : null;
			$wa     = $actual ? Codiwc_Evidencia::url_whatsapp(
				$order->get_billing_phone(),
				Codiwc_Evidencia::mensaje_whatsapp( $order->get_billing_first_name(), get_bloginfo( 'name' ), $order->get_order_number(), $actual['nombre'], $actual['monto'], $enlace, $ev ? $ev['nota'] : '' )
			) : '';
			if ( $wa ) {
				// esc_url quitaría los saltos de línea (%0A) del mensaje; la URL ya va armada y codificada.
				echo '<p><a class="button codiwc-caja-boton codiwc-caja-wa" href="' . esc_attr( $wa ) . '" target="_blank" rel="noopener">' . esc_html__( 'Enviar cobro por WhatsApp', 'codiwc' ) . '</a></p>';
			}
			if ( $ev ) {
				self::pintar_evidencia( $ev );
			}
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
.codiwc-evidencia-campos{margin:4px 0 8px;padding-top:8px;border-top:1px solid #f0f0f1}.codiwc-evidencia-campos label span{color:#646970;font-weight:400}
.codiwc-evidencia-campos textarea{width:100%;margin:4px 0}.codiwc-foto-vista img,.codiwc-caja-evidencia img{display:block;max-width:100%;height:auto;border-radius:4px;margin:4px 0}
.codiwc-caja-wa{background:#1f7a4d!important;border-color:#1f7a4d!important;color:#fff!important}
.codiwc-caja-evidencia{margin:8px 0 0;padding:8px;border-radius:4px;background:#f6f7f7;font-size:12px}.codiwc-caja-evidencia p{margin:0}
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
			$nota = isset( $_GET['nota'] ) ? sanitize_textarea_field( wp_unslash( $_GET['nota'] ) ) : '';
			$foto = isset( $_GET['foto'] ) ? absint( $_GET['foto'] ) : 0;
			if ( $foto && ( ! wp_attachment_is_image( $foto ) || ! current_user_can( 'edit_post', $foto ) ) ) {
				$foto = 0;
			}
			Codiwc_Evidencia::guardar( $order, $orden, $nota, $foto );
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
			// El mensaje no viaja en la URL: así nadie puede mandarle al admin un enlace con un aviso inventado.
			set_transient( 'codiwc_aviso_' . get_current_user_id(), $e->getMessage(), 5 * MINUTE_IN_SECONDS );
			$aviso = 'error';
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
		) ) . '</p>';
		$ev = Codiwc_Evidencia::de_etapa( $order, $etapa['orden'] );
		if ( $ev ) {
			$cuerpo .= '<p><strong>' . esc_html__( 'Así va tu pedido:', 'codiwc' ) . '</strong></p>';
			if ( $ev['foto'] ) {
				$src = wp_get_attachment_image_url( $ev['foto'], 'medium_large' );
				if ( $src ) {
					$cuerpo .= '<p><img src="' . esc_url( $src ) . '" alt="' . esc_attr__( 'Foto del avance', 'codiwc' ) . '" style="max-width:100%;height:auto;border-radius:6px"></p>';
				}
			}
			if ( '' !== $ev['nota'] ) {
				$cuerpo .= '<p>' . nl2br( esc_html( $ev['nota'] ) ) . '</p>';
			}
		}
		$cuerpo .= '<p><a href="' . esc_url( $order->get_checkout_payment_url( true ) ) . '">' . esc_html__( 'Pagar con CoDi', 'codiwc' ) . '</a></p>';
		return (bool) $mailer->send( $order->get_billing_email(), $asunto, $mailer->wrap_message( $asunto, $cuerpo ) );
	}

	private static function pintar_evidencia( $ev ) {
		echo '<div class="codiwc-caja-evidencia"><p><strong>' . esc_html__( 'Lo que ve el cliente:', 'codiwc' ) . '</strong></p>';
		if ( $ev['foto'] ) {
			echo wp_get_attachment_image( $ev['foto'], 'medium' );
		}
		if ( '' !== $ev['nota'] ) {
			echo '<p>' . nl2br( esc_html( $ev['nota'] ) ) . '</p>';
		}
		echo '</div>';
	}

	/** Pasa la nota y la foto al enlace de "Cobrar". Sin JS el enlace sigue sirviendo, solo sin evidencia. */
	private static function script_evidencia() {
		?>
<script>
( function () {
	var cobrar = document.getElementById( 'codiwc-cobrar' ), nota = document.getElementById( 'codiwc-nota' ),
		foto = document.getElementById( 'codiwc-foto' ), vista = document.getElementById( 'codiwc-foto-vista' ),
		elegir = document.getElementById( 'codiwc-elegir-foto' ), quitar = document.getElementById( 'codiwc-quitar-foto' ), marco;
	if ( ! cobrar ) { return; }
	cobrar.addEventListener( 'click', function ( ev ) {
		var url = new URL( cobrar.href );
		if ( nota.value.trim() ) { url.searchParams.set( 'nota', nota.value.trim() ); }
		if ( foto.value ) { url.searchParams.set( 'foto', foto.value ); }
		ev.preventDefault();
		cobrar.setAttribute( 'aria-disabled', 'true' );
		window.location.href = url.toString();
	} );
	// wp.media se carga en el pie de la página, después de esta caja: esperamos a que esté.
	elegir.hidden = true;
	window.addEventListener( 'load', function () {
		if ( window.wp && wp.media ) { elegir.hidden = false; }
	} );
	elegir.addEventListener( 'click', function () {
		if ( ! window.wp || ! wp.media ) { return; }
		if ( ! marco ) {
			marco = wp.media( { title: elegir.textContent, library: { type: 'image' }, multiple: false } );
			marco.on( 'select', function () {
				var a = marco.state().get( 'selection' ).first().toJSON(), t = a.sizes && a.sizes.medium ? a.sizes.medium : a;
				foto.value = a.id;
				vista.innerHTML = '';
				var img = document.createElement( 'img' );
				img.src = t.url; img.alt = a.alt || '';
				vista.appendChild( img );
				vista.hidden = false; quitar.hidden = false;
			} );
		}
		marco.open();
	} );
	quitar.addEventListener( 'click', function () {
		foto.value = ''; vista.innerHTML = ''; vista.hidden = true; quitar.hidden = true;
	} );
}() );
</script>
		<?php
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
		} elseif ( 'error' === $aviso ) {
			$clave   = 'codiwc_aviso_' . get_current_user_id();
			$mensaje = get_transient( $clave );
			delete_transient( $clave );
			if ( $mensaje ) {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( 'CoDi: ' . $mensaje ) . '</p></div>';
			}
		}
	}
}
