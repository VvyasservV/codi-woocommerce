<?php
/**
 * Planes de cobro por etapas (ej. "Anticipo:30, Avance:40, Liquidación:30").
 * Se activan por producto; si el carrito trae alguno, todo el pedido se cobra por etapas.
 */

defined( 'ABSPATH' ) || exit;

class Codiwc_Etapas {
	const MAX_ETAPAS   = 6;
	const PLAN_DEFAULT = 'Anticipo:30, Avance:40, Liquidación:30';

	public static function init() {
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'campos_producto' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'guardar_producto' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'aviso_producto' ), 25 );
	}

	/**
	 * Convierte el texto del plan en [ [ 'nombre' => ..., 'pct' => ... ], ... ].
	 * Regresa array vacío si el plan no es válido (los porcentajes deben sumar 100).
	 */
	public static function parsear( $texto ) {
		$etapas = array();
		$suma   = 0.0;
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) $texto ) ) ) as $parte ) {
			$pos = strrpos( $parte, ':' );
			if ( false === $pos ) {
				return array();
			}
			$nombre = trim( substr( $parte, 0, $pos ) );
			$pct    = (float) str_replace( '%', '', trim( substr( $parte, $pos + 1 ) ) );
			if ( '' === $nombre || $pct <= 0 ) {
				return array();
			}
			$etapas[] = array( 'nombre' => mb_substr( $nombre, 0, 60 ), 'pct' => $pct );
			$suma    += $pct;
		}
		if ( ! $etapas || count( $etapas ) > self::MAX_ETAPAS || abs( $suma - 100 ) > 0.001 ) {
			return array();
		}
		return $etapas;
	}

	/**
	 * Reparte el total en centavos; la última etapa se queda con el redondeo para que siempre cuadre.
	 */
	public static function montos( $total, $plan ) {
		$centavos = (int) round( (float) $total * 100 );
		$salida   = array();
		$usado    = 0;
		$n        = count( $plan );
		foreach ( array_values( $plan ) as $i => $e ) {
			$c = ( $i === $n - 1 ) ? $centavos - $usado : (int) floor( $centavos * $e['pct'] / 100 );
			$usado   += $c;
			$salida[] = array(
				'nombre' => $e['nombre'],
				'monto'  => number_format( $c / 100, 2, '.', '' ),
			);
		}
		return $salida;
	}

	/**
	 * Solo lo que se vende por etapas se reparte en etapas; lo demás del pedido
	 * (otros productos, envío, cargos) se cobra completo en la primera.
	 */
	public static function repartir( $total, $total_por_etapas, $plan ) {
		$centavos_total = (int) round( (float) $total * 100 );
		$centavos_etapa = min( $centavos_total, (int) round( (float) $total_por_etapas * 100 ) );
		$etapas         = self::montos( $centavos_etapa / 100, $plan );
		$resto          = $centavos_total - $centavos_etapa;
		$etapas[0]['monto'] = number_format( ( round( $etapas[0]['monto'] * 100 ) + $resto ) / 100, 2, '.', '' );
		return $etapas;
	}

	/** Etapas listas para mandar al backend, o array vacío si el pedido se paga de una vez. */
	public static function etapas_de_pedido( $order ) {
		$plan = self::plan_de_pedido( $order );
		if ( ! $plan ) {
			return array();
		}
		$por_etapas = 0.0;
		foreach ( $order->get_items() as $item ) {
			$producto = $item->get_product();
			if ( $producto && $producto->get_parent_id() ) {
				$producto = wc_get_product( $producto->get_parent_id() );
			}
			if ( self::plan_de_producto( $producto ) ) {
				$por_etapas += (float) $item->get_total() + (float) $item->get_total_tax();
			}
		}
		return self::repartir( $order->get_total(), $por_etapas, $plan );
	}

	public static function plan_de_producto( $producto ) {
		if ( ! $producto || 'yes' !== $producto->get_meta( '_codiwc_por_etapas' ) ) {
			return array();
		}
		$texto = $producto->get_meta( '_codiwc_plan' );
		if ( ! $texto ) {
			$ajustes = get_option( 'woocommerce_codiwc_settings', array() );
			$texto   = ! empty( $ajustes['plan_default'] ) ? $ajustes['plan_default'] : self::PLAN_DEFAULT;
		}
		return self::parsear( $texto );
	}

	/** El plan del pedido es el del primer producto que se cobra por etapas. */
	public static function plan_de_pedido( $order ) {
		foreach ( $order->get_items() as $item ) {
			$producto = $item->get_product();
			if ( $producto && $producto->get_parent_id() ) {
				$producto = wc_get_product( $producto->get_parent_id() );
			}
			$plan = self::plan_de_producto( $producto );
			if ( $plan ) {
				return $plan;
			}
		}
		return array();
	}

	public static function campos_producto() {
		echo '<div class="options_group">';
		woocommerce_wp_checkbox( array(
			'id'          => '_codiwc_por_etapas',
			'label'       => __( 'Cobrar por etapas con CoDi', 'codiwc' ),
			'description' => __( 'El cliente paga un anticipo y tú le cobras lo demás conforme avanzas.', 'codiwc' ),
		) );
		woocommerce_wp_text_input( array(
			'id'          => '_codiwc_plan',
			'label'       => __( 'Etapas', 'codiwc' ),
			'placeholder' => self::PLAN_DEFAULT,
			'desc_tip'    => true,
			'description' => __( 'Nombre:porcentaje separados por comas. Deben sumar 100. Vacío usa el plan general.', 'codiwc' ),
		) );
		echo '</div>';
	}

	public static function guardar_producto( $producto ) {
		$activo = isset( $_POST['_codiwc_por_etapas'] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification -- WooCommerce ya verificó el nonce
		$plan   = isset( $_POST['_codiwc_plan'] ) ? sanitize_text_field( wp_unslash( $_POST['_codiwc_plan'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $plan && ! self::parsear( $plan ) ) {
			WC_Admin_Meta_Boxes::add_error( __( 'CoDi: el plan de etapas no es válido (los porcentajes deben sumar 100).', 'codiwc' ) );
			$plan = '';
		}
		$producto->update_meta_data( '_codiwc_por_etapas', $activo );
		$producto->update_meta_data( '_codiwc_plan', $plan );
	}

	public static function aviso_producto() {
		global $product;
		$plan = self::plan_de_producto( $product );
		if ( ! $plan ) {
			return;
		}
		wp_enqueue_style( 'codiwc', CODIWC_URL . 'assets/codiwc.css', array(), CODIWC_VERSION );
		$precio = (float) wc_get_price_to_display( $product );
		$montos = $precio > 0 ? self::montos( $precio, $plan ) : array();
		echo '<p class="codiwc-plan"><strong>' . esc_html__( 'Págalo por etapas con CoDi:', 'codiwc' ) . '</strong>';
		foreach ( array_values( $plan ) as $i => $e ) {
			$pct   = rtrim( rtrim( number_format( $e['pct'], 2 ), '0' ), '.' ) . '%';
			$monto = isset( $montos[ $i ]['monto'] ) ? ' · $' . number_format( (float) $montos[ $i ]['monto'], 2 ) : '';
			echo '<span>' . esc_html( $e['nombre'] . ' ' . $pct . $monto ) . '</span>';
		}
		echo '</p>';
	}
}
