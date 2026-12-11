<?php
/**
 * Evidencia por etapa y cobro por WhatsApp.
 *
 * Antes de cobrar una etapa, el negocio puede dejar una nota y una foto del avance
 * ("la mesa ya está armada"). El cliente la ve en la página de pago y en el correo,
 * así sabe qué está pagando antes de pagarlo.
 */

defined( 'ABSPATH' ) || exit;

class Codiwc_Evidencia {

	const META      = '_codiwc_evidencia';
	const MAX_NOTA  = 280;

	/** Limpia la nota: texto plano, una sola línea por párrafo y máximo 280 caracteres. */
	public static function limpiar_nota( $nota ) {
		$nota = trim( preg_replace( "/[ \t]+/", ' ', ( function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( (string) $nota ) : strip_tags( (string) $nota ) ) ) );
		$nota = preg_replace( "/\n{3,}/", "\n\n", str_replace( "\r", '', $nota ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $nota, 0, self::MAX_NOTA );
		}
		return substr( $nota, 0, self::MAX_NOTA );
	}

	/** Guarda la evidencia de una etapa. Sin nota ni foto no guarda nada. */
	public static function guardar( $order, $orden, $nota, $foto_id ) {
		$nota    = self::limpiar_nota( $nota );
		$foto_id = absint( $foto_id );
		if ( '' === $nota && ! $foto_id ) {
			return false;
		}
		$todas = $order->get_meta( self::META );
		$todas = is_array( $todas ) ? $todas : array();
		$todas[ (int) $orden ] = array(
			'nota'  => $nota,
			'foto'  => $foto_id,
			'fecha' => time(),
		);
		$order->update_meta_data( self::META, $todas );
		$order->save();
		return true;
	}

	/** @return array|null La evidencia de esa etapa, o null si no hay. */
	public static function de_etapa( $order, $orden ) {
		$todas = $order->get_meta( self::META );
		return is_array( $todas ) && isset( $todas[ (int) $orden ] ) ? $todas[ (int) $orden ] : null;
	}

	/** La etapa que está por cobrarse según el último estado conocido del pedido. */
	public static function etapa_por_cobrar( $pedido ) {
		if ( ! is_array( $pedido ) || empty( $pedido['etapas'] ) ) {
			return null;
		}
		foreach ( $pedido['etapas'] as $e ) {
			if ( 'por_cobrar' === $e['estado'] ) {
				return $e;
			}
		}
		return null;
	}

	/**
	 * Celular de México a formato de wa.me (52 + 10 dígitos).
	 * Acepta "55 1234 5678", "+52 55 1234 5678", "+52 1 55..." y "044/045 55...".
	 *
	 * @return string Vacío si no parece un celular de México.
	 */
	public static function telefono_whatsapp( $telefono ) {
		$d = preg_replace( '/\D+/', '', (string) $telefono );
		if ( 13 === strlen( $d ) && 0 === strpos( $d, '521' ) ) {
			$d = substr( $d, 3 );
		} elseif ( 12 === strlen( $d ) && 0 === strpos( $d, '52' ) ) {
			$d = substr( $d, 2 );
		} elseif ( 13 === strlen( $d ) && preg_match( '/^04[45]/', $d ) ) {
			$d = substr( $d, 3 );
		}
		return 10 === strlen( $d ) ? '52' . $d : '';
	}

	/** Mensaje listo para mandar por WhatsApp con el enlace de pago. */
	public static function mensaje_whatsapp( $nombre, $tienda, $pedido, $etapa, $monto, $enlace, $nota = '' ) {
		/* translators: %s: nombre del cliente */
		$saludo = '' !== trim( (string) $nombre ) ? sprintf( __( 'Hola %s', 'codiwc' ), trim( $nombre ) ) : __( 'Hola', 'codiwc' );
		$lineas = array(
			/* translators: 1: saludo, 2: tienda, 3: pedido */
			sprintf( __( '%1$s, te escribimos de %2$s sobre tu pedido #%3$s.', 'codiwc' ), $saludo, $tienda, $pedido ),
		);
		if ( '' !== $nota ) {
			/* translators: %s: nota del avance */
			$lineas[] = sprintf( __( 'Avance: %s', 'codiwc' ), $nota );
		}
		/* translators: 1: etapa, 2: monto */
		$lineas[] = sprintf( __( 'Ya puedes pagar %1$s por $%2$s con CoDi desde la app de tu banco, sin comisión:', 'codiwc' ), $etapa, number_format( (float) $monto, 2 ) );
		$lineas[] = $enlace;
		return implode( "\n\n", $lineas );
	}

	/** @return string URL de wa.me, o vacío si el teléfono no sirve. */
	public static function url_whatsapp( $telefono, $mensaje ) {
		$numero = self::telefono_whatsapp( $telefono );
		return $numero ? 'https://wa.me/' . $numero . '?text=' . rawurlencode( $mensaje ) : '';
	}
}
