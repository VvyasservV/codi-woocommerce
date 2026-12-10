<?php
/**
 * Cliente del backend en AWS (API Gateway + Lambda).
 * La API key de pey nunca vive en WordPress: solo el token de la tienda.
 */

defined( 'ABSPATH' ) || exit;

class Codiwc_Api {
	/** @var string */
	private $base;
	/** @var string */
	private $token;

	public function __construct( $base, $token = '' ) {
		$this->base  = untrailingslashit( (string) $base );
		$this->token = (string) $token;
	}

	public static function desde_ajustes() {
		$ajustes = get_option( 'woocommerce_codiwc_settings', array() );
		return new self( isset( $ajustes['api_url'] ) ? $ajustes['api_url'] : '', get_option( 'codiwc_token', '' ) );
	}

	/**
	 * ¿La tienda tiene token de un backend distinto al de esta URL?
	 * Sin la URL del registro (instalaciones viejas) no se sabe: lo dirá el 401.
	 */
	public static function cambio_de_backend( $api_url ) {
		$registro = (string) get_option( 'codiwc_api_url_registro', '' );
		return '' !== get_option( 'codiwc_token', '' ) && '' !== $registro
			&& untrailingslashit( $registro ) !== untrailingslashit( (string) $api_url );
	}

	/**
	 * Registra la tienda la primera vez, o cuando cambió el backend o este ya no
	 * reconoce el token (401). Si no, solo actualiza las llaves.
	 *
	 * @return string 'registrada' o 'actualizada'.
	 * @throws Exception Con un mensaje que se puede mostrar.
	 */
	public static function conectar_tienda( $api_url, $nombre, $key, $secret, $aviso, $codigo = '' ) {
		$token = (string) get_option( 'codiwc_token', '' );
		if ( '' !== $token && ! self::cambio_de_backend( $api_url ) ) {
			$cambios = array( 'aviso_url' => $aviso );
			if ( $key ) {
				$cambios['pey_api_key'] = $key;
			}
			if ( $secret ) {
				$cambios['webhook_secret'] = $secret;
			}
			try {
				$r = ( new self( $api_url, $token ) )->actualizar_tienda( $cambios );
				update_option( 'codiwc_webhook_url', $r['webhook_url'], false );
				update_option( 'codiwc_api_url_registro', $api_url, false );
				return 'actualizada';
			} catch ( Exception $e ) {
				if ( 401 !== $e->getCode() ) {
					throw $e;
				}
			}
		}
		if ( ! $key ) {
			throw new Exception( '' !== $token
				? __( 'Este backend no conoce tu tienda: escribe la API key de pey para conectarla de nuevo.', 'codiwc' )
				: __( 'Primero escribe la API key de pey.', 'codiwc' ) );
		}
		$r = ( new self( $api_url ) )->registrar_tienda( $nombre, $key, $secret, $aviso, $codigo );
		update_option( 'codiwc_token', $r['token'], false );
		update_option( 'codiwc_aviso_secreto', $r['aviso_secreto'], false );
		update_option( 'codiwc_webhook_url', $r['webhook_url'], false );
		update_option( 'codiwc_api_url_registro', $api_url, false );
		return 'registrada';
	}

	public function listo() {
		return '' !== $this->base && '' !== $this->token;
	}

	/**
	 * @return array Respuesta decodificada.
	 * @throws Exception Con un mensaje que se puede mostrar.
	 */
	public function pedir( $metodo, $ruta, $cuerpo = null, $extra = array() ) {
		if ( '' === $this->base ) {
			throw new Exception( __( 'Falta configurar la URL del backend (AWS).', 'codiwc' ) );
		}
		$args = array(
			'method'  => $metodo,
			'timeout' => 20,
			'headers' => array( 'Accept' => 'application/json' ),
		);
		if ( $this->token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $this->token;
		}
		$args['headers'] = array_merge( $args['headers'], $extra );
		if ( null !== $cuerpo ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $cuerpo );
		}
		$resp = wp_remote_request( $this->base . $ruta, $args );
		if ( is_wp_error( $resp ) ) {
			throw new Exception( __( 'No pudimos conectar con el servicio de cobro. Intenta de nuevo.', 'codiwc' ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $resp );
		$datos  = json_decode( wp_remote_retrieve_body( $resp ), true );
		if ( $status >= 400 ) {
			$msg = is_array( $datos ) && ! empty( $datos['error'] ) ? $datos['error'] : __( 'El servicio de cobro respondió con un error.', 'codiwc' );
			throw new Exception( $msg, $status );
		}
		return is_array( $datos ) ? $datos : array();
	}

	public function registrar_tienda( $nombre, $pey_api_key, $webhook_secret, $aviso_url, $codigo = '' ) {
		return $this->pedir( 'POST', '/v1/tiendas', array(
			'nombre'         => $nombre,
			'pey_api_key'    => $pey_api_key,
			'webhook_secret' => $webhook_secret,
			'aviso_url'      => $aviso_url,
		), $codigo ? array( 'X-Codiwc-Registro' => $codigo ) : array() );
	}

	public function actualizar_tienda( $cambios ) {
		return $this->pedir( 'PATCH', '/v1/tienda', $cambios );
	}

	public function crear_pedido( $ref, $total, $etapas, $descripcion = '' ) {
		return $this->pedir( 'POST', '/v1/pedidos', array(
			'ref'         => (string) $ref,
			'total'       => (string) $total,
			'etapas'      => $etapas,
			'descripcion' => $descripcion,
		) );
	}

	public function pedido( $ref ) {
		return $this->pedir( 'GET', '/v1/pedidos/' . rawurlencode( (string) $ref ) );
	}

	public function cobrar( $ref, $metodo = 'qr', $telefono = null ) {
		$cuerpo = array( 'metodo' => $metodo );
		if ( $telefono ) {
			$cuerpo['telefono'] = $telefono;
		}
		return $this->pedir( 'POST', '/v1/pedidos/' . rawurlencode( (string) $ref ) . '/cobros', $cuerpo );
	}

	public function habilitar_etapa( $ref, $orden ) {
		return $this->pedir( 'POST', '/v1/pedidos/' . rawurlencode( (string) $ref ) . '/etapas/' . absint( $orden ) . '/habilitar' );
	}
}
