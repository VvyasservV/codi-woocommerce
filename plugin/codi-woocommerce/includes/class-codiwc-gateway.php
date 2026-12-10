<?php
/**
 * Pasarela "Paga con CoDi".
 */

defined( 'ABSPATH' ) || exit;

class Codiwc_Gateway extends WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = 'codiwc';
		$this->method_title       = __( 'Paga con CoDi para WooCommerce', 'codiwc' );
		$this->method_description = __( 'Cobra con CoDi desde la app de tu banco, sin comisión, con la API de pey. Puedes cobrar por etapas: anticipo, avance y liquidación.', 'codiwc' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->icon               = CODIWC_URL . 'assets/codi.svg';

		$this->init_form_fields();
		$this->init_settings();
		$this->title       = $this->get_option( 'title' );
		$this->description = $this->get_option( 'description' );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_receipt_' . $this->id, array( $this, 'pagina_de_pago' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'pagina_gracias' ) );
	}

	public function init_form_fields() {
		$token = get_option( 'codiwc_token', '' );
		$this->form_fields = array(
			'enabled'        => array(
				'title'   => __( 'Activar', 'codiwc' ),
				'type'    => 'checkbox',
				'label'   => __( 'Aceptar pagos con CoDi', 'codiwc' ),
				'default' => 'no',
			),
			'title'          => array(
				'title'   => __( 'Título', 'codiwc' ),
				'type'    => 'text',
				'default' => __( 'Paga con CoDi (sin comisión)', 'codiwc' ),
			),
			'description'    => array(
				'title'   => __( 'Descripción', 'codiwc' ),
				'type'    => 'textarea',
				'default' => __( 'Escanea un QR con la app de tu banco y paga al instante. Sin tarjeta y sin comisiones.', 'codiwc' ),
			),
			'api_url'        => array(
				'title'       => __( 'URL del backend (AWS)', 'codiwc' ),
				'type'        => 'text',
				'description' => __( 'La salida UrlApi de "cdk deploy" (ej. https://xxxx.execute-api.us-east-1.amazonaws.com).', 'codiwc' ),
			),
			'codigo_registro' => array(
				'title'       => __( 'Código de registro', 'codiwc' ),
				'type'        => 'password',
				'description' => __( 'Solo si tu backend lo pide (cdk deploy -c codigo_registro=...). Se usa una vez para conectar la tienda.', 'codiwc' ),
				'default'     => '',
			),
			'pey_api_key'    => array(
				'title'       => __( 'API key de pey', 'codiwc' ),
				'type'        => 'password',
				'description' => $token
					? __( 'Ya está guardada (cifrada en AWS, no aquí). Escribe una nueva solo si la quieres cambiar.', 'codiwc' )
					: __( 'De portal.pey.mx > Desarrollador. Se manda cifrada al backend y no se guarda en WordPress.', 'codiwc' ),
				'default'     => '',
			),
			'webhook_secret' => array(
				'title'       => __( 'Secreto del webhook de pey', 'codiwc' ),
				'type'        => 'password',
				'description' => $this->texto_webhook(),
				'default'     => '',
			),
			'plan_default'   => array(
				'title'       => __( 'Plan de etapas general', 'codiwc' ),
				'type'        => 'text',
				'default'     => Codiwc_Etapas::PLAN_DEFAULT,
				'description' => __( 'Para productos marcados "Cobrar por etapas" sin plan propio. Nombre:porcentaje, deben sumar 100.', 'codiwc' ),
			),
		);
	}

	private function texto_webhook() {
		$url = get_option( 'codiwc_webhook_url', '' );
		if ( ! $url ) {
			return __( 'El whsec_... que te da pey al crear el webhook. Primero guarda la API key para obtener la URL del webhook.', 'codiwc' );
		}
		/* translators: %s: URL del webhook */
		return sprintf( __( 'En portal.pey.mx crea un webhook con esta URL y pega aquí su secreto: %s', 'codiwc' ), '<code>' . esc_html( $url ) . '</code>' );
	}

	/**
	 * Al guardar: la primera vez registra la tienda en el backend; después solo actualiza llaves.
	 * Las llaves de pey nunca se quedan en la base de datos de WordPress.
	 */
	public function process_admin_options() {
		$ok = parent::process_admin_options();
		$key    = trim( (string) $this->get_option( 'pey_api_key' ) );
		$secret = trim( (string) $this->get_option( 'webhook_secret' ) );
		$this->update_option( 'pey_api_key', '' );
		$this->update_option( 'webhook_secret', '' );
		$codigo = trim( (string) $this->get_option( 'codigo_registro' ) );
		$this->update_option( 'codigo_registro', '' );
		$plan = $this->get_option( 'plan_default' );
		if ( $plan && ! Codiwc_Etapas::parsear( $plan ) ) {
			WC_Admin_Settings::add_error( __( 'CoDi: el plan de etapas general no es válido, regresé al de 30/40/30.', 'codiwc' ) );
			$this->update_option( 'plan_default', Codiwc_Etapas::PLAN_DEFAULT );
		}
		if ( ! $this->get_option( 'api_url' ) || ( ! $key && ! $secret ) ) {
			return $ok;
		}
		$aviso = rest_url( 'codiwc/v1/aviso' );
		$aviso = 0 === strpos( $aviso, 'https://' ) ? $aviso : '';
		try {
			if ( ! get_option( 'codiwc_token' ) ) {
				if ( ! $key ) {
					throw new Exception( __( 'Primero escribe la API key de pey.', 'codiwc' ) );
				}
				$r = ( new Codiwc_Api( $this->get_option( 'api_url' ) ) )->registrar_tienda( get_bloginfo( 'name' ), $key, $secret, $aviso, $codigo );
				update_option( 'codiwc_token', $r['token'], false );
				update_option( 'codiwc_aviso_secreto', $r['aviso_secreto'], false );
				update_option( 'codiwc_webhook_url', $r['webhook_url'], false );
				WC_Admin_Settings::add_message( __( 'CoDi: tienda conectada. Ahora crea el webhook en pey con la URL que aparece abajo.', 'codiwc' ) );
			} else {
				$cambios = array( 'aviso_url' => $aviso );
				if ( $key ) {
					$cambios['pey_api_key'] = $key;
				}
				if ( $secret ) {
					$cambios['webhook_secret'] = $secret;
				}
				$r = Codiwc_Api::desde_ajustes()->actualizar_tienda( $cambios );
				update_option( 'codiwc_webhook_url', $r['webhook_url'], false );
				WC_Admin_Settings::add_message( __( 'CoDi: llaves actualizadas.', 'codiwc' ) );
			}
		} catch ( Exception $e ) {
			/* translators: %s: error */
			WC_Admin_Settings::add_error( sprintf( __( 'CoDi: %s', 'codiwc' ), $e->getMessage() ) );
		}
		$this->init_form_fields();
		return $ok;
	}

	public function is_available() {
		if ( ! parent::is_available() || 'MXN' !== get_woocommerce_currency() ) {
			return false;
		}
		return Codiwc_Api::desde_ajustes()->listo();
	}

	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		$total  = $order->get_total();
		$etapas = Codiwc_Etapas::etapas_de_pedido( $order );
		try {
			Codiwc_Api::desde_ajustes()->crear_pedido( $order->get_id(), number_format( (float) $total, 2, '.', '' ), $etapas, get_bloginfo( 'name' ) );
		} catch ( Exception $e ) {
			wc_add_notice( $e->getMessage(), 'error' );
			return array( 'result' => 'failure' );
		}
		$order->update_meta_data( '_codiwc_ref', (string) $order->get_id() );
		$order->update_meta_data( '_codiwc_por_etapas', $etapas ? 'yes' : 'no' );
		$order->save();
		if ( $etapas ) {
			/* translators: %s: etapas */
			$order->add_order_note( sprintf( __( 'CoDi: se cobrará por etapas: %s.', 'codiwc' ), implode( ', ', array_map( function ( $e ) {
				return $e['nombre'] . ' $' . $e['monto'];
			}, $etapas ) ) ) );
		}
		WC()->cart->empty_cart();
		return array(
			'result'   => 'success',
			'redirect' => $order->get_checkout_payment_url( true ),
		);
	}

	/** Página con el QR de la etapa actual. Se usa al comprar y para cada etapa siguiente. */
	public function pagina_de_pago( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! Codiwc_Sync::es_de_codiwc( $order ) ) {
			return;
		}
		wp_enqueue_style( 'codiwc', CODIWC_URL . 'assets/codiwc.css', array(), CODIWC_VERSION );
		wp_enqueue_script( 'codiwc-qrcode', CODIWC_URL . 'assets/qrcode.js', array(), '1.4.4', true );
		wp_enqueue_script( 'codiwc', CODIWC_URL . 'assets/pago.js', array( 'codiwc-qrcode' ), CODIWC_VERSION, true );
		wp_localize_script( 'codiwc', 'CodiWC', array(
			'estadoUrl' => WC_AJAX::get_endpoint( 'codiwc_estado' ),
			'pushUrl'   => WC_AJAX::get_endpoint( 'codiwc_push' ),
			'orderId'   => $order->get_id(),
			'key'       => $order->get_order_key(),
			'textos'    => array(
				'esperando'         => __( 'Esperando tu pago · se actualiza solo', 'codiwc' ),
				'pagado'            => __( '¡Pago recibido!', 'codiwc' ),
				'pedidoPagado'      => __( '¡Pedido pagado!', 'codiwc' ),
				/* translators: 1: monto */
				'pagaste'           => __( 'Pagaste %1$s', 'codiwc' ),
				/* translators: 1: monto, 2: nombre de la etapa */
				'pagasteDe'         => __( 'Pagaste %1$s · %2$s', 'codiwc' ),
				/* translators: 1: total, 2: número de etapas */
				'totalEtapas'       => __( '%1$s en %2$s etapas', 'codiwc' ),
				/* translators: 1: siguiente etapa, 2: monto */
				'siguiente'         => __( 'Cuando tu pedido avance te mandamos un correo con el enlace para pagar la siguiente etapa: %1$s (%2$s). No tienes que hacer nada más.', 'codiwc' ),
				'siguienteGenerico' => __( 'Te avisaremos por correo cuando toque la siguiente etapa.', 'codiwc' ),
				'enviado'           => __( 'Listo, mandamos el cobro a tu celular. Abre la app de tu banco y acéptalo.', 'codiwc' ),
				'venceEn'           => __( 'El código vence en', 'codiwc' ),
				'generando'         => __( 'Generando otro código…', 'codiwc' ),
				'altQr'             => __( 'Código QR de CoDi para pagar', 'codiwc' ),
				/* translators: 1: etapa actual, 2: total de etapas */
				'etapaDe'           => __( 'Etapa %1$s de %2$s', 'codiwc' ),
				/* translators: 1: etapa, 2: monto total de la etapa */
				'faltaDe'           => __( 'Resto de %1$s (total %2$s)', 'codiwc' ),
				'pagada'            => __( 'Pagada', 'codiwc' ),
				'porPagar'          => __( 'Por pagar', 'codiwc' ),
				'despues'           => __( 'Después', 'codiwc' ),
				'sinConexion'       => __( 'Si ya pagaste, no te preocupes: tu pago está a salvo.', 'codiwc' ),
				'sinConexionCorto'  => __( 'Sin conexión, reintentando…', 'codiwc' ),
				/* translators: 1: segundos */
				'reintentoEn'       => __( 'Reintentamos en %1$s s.', 'codiwc' ),
				'telInvalido'       => __( 'Escribe los 10 dígitos de tu celular.', 'codiwc' ),
				'mandar'            => __( 'Mandar cobro a mi app', 'codiwc' ),
				'mandando'          => __( 'Mandando…', 'codiwc' ),
				'reenviar'          => __( 'Volver a mandar', 'codiwc' ),
			),
		) );
		include CODIWC_DIR . 'includes/vista-pago.php';
	}

	public function pagina_gracias( $order_id ) {
		$order  = wc_get_order( $order_id );
		$pedido = Codiwc_Sync::refrescar( $order );
		if ( ! $pedido || empty( $pedido['etapas'] ) || count( $pedido['etapas'] ) < 2 ) {
			return;
		}
		wp_enqueue_style( 'codiwc', CODIWC_URL . 'assets/codiwc.css', array(), CODIWC_VERSION );
		$nombres = array(
			'pagada'     => __( 'Pagada', 'codiwc' ),
			'por_cobrar' => __( 'Por pagar', 'codiwc' ),
			'pendiente'  => __( 'Más adelante', 'codiwc' ),
		);
		echo '<section class="codiwc-resumen"><h2>' . esc_html__( 'Tus etapas de pago', 'codiwc' ) . '</h2><ol>';
		foreach ( $pedido['etapas'] as $e ) {
			$estado = isset( $nombres[ $e['estado'] ] ) ? $nombres[ $e['estado'] ] : $e['estado'];
			printf(
				'<li class="codiwc-%1$s"><b>%2$s</b><span>%3$s</span><em>%4$s</em></li>',
				esc_attr( $e['estado'] ),
				esc_html( $e['nombre'] ),
				esc_html( '$' . number_format( (float) $e['monto'], 2 ) ),
				esc_html( $estado )
			);
		}
		$texto = ! empty( $pedido['liquidado'] )
			? __( 'Ya pagaste todas las etapas. ¡Gracias!', 'codiwc' )
			: __( 'Cuando toque la siguiente etapa te mandaremos un correo con el enlace para pagarla con CoDi.', 'codiwc' );
		echo '</ol><p>' . esc_html( $texto ) . '</p></section>';
	}
}
