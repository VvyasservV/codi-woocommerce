<?php
/**
 * Pruebas del plugin. Las de integración necesitan el backend local:
 *   python backend/dev/servidor_local.py   y luego   php plugin/tests/run.php
 */
require __DIR__ . '/bootstrap.php';

echo "Planes de etapas\n";
$plan = Codiwc_Etapas::parsear( 'Anticipo:30, Avance de producción:40, Liquidación:30' );
revisar( 3 === count( $plan ) && 'Avance de producción' === $plan[1]['nombre'], 'lee nombre:porcentaje' );
revisar( array() === Codiwc_Etapas::parsear( 'Anticipo:30, Resto:60' ), 'rechaza planes que no suman 100' );
revisar( array() === Codiwc_Etapas::parsear( 'Anticipo, Resto:100' ), 'rechaza etapas sin porcentaje' );
revisar( array() === Codiwc_Etapas::parsear( 'a:10,b:10,c:10,d:10,e:10,f:10,g:40' ), 'máximo 6 etapas' );
$m = Codiwc_Etapas::montos( '1000.01', Codiwc_Etapas::parsear( 'A:33.33, B:33.33, C:33.34' ) );
$suma = array_sum( array_map( function ( $e ) { return round( $e['monto'] * 100 ); }, $m ) );
revisar( 100001 == $suma, 'los montos siempre suman el total (redondeo en la última etapa)' );
revisar( '333.30' === $m[0]['monto'], 'reparte en centavos' );
// Carrito: mesa por etapas ($10,000) + sillas normales ($2,000) + envío ($500)
$mix = Codiwc_Etapas::repartir( '12500.00', '10000.00', Codiwc_Etapas::parsear( 'Anticipo:30, Avance:40, Liquidación:30' ) );
revisar( array( '5500.00', '4000.00', '3000.00' ) === array_column( $mix, 'monto' ), 'en carrito mixto solo se reparte lo que va por etapas; lo demás va en el anticipo' );

echo "\nEvidencia por etapa y WhatsApp\n";
revisar( '525512345678' === Codiwc_Evidencia::telefono_whatsapp( '55 1234 5678' ), 'celular de 10 dígitos a formato wa.me' );
revisar( '525512345678' === Codiwc_Evidencia::telefono_whatsapp( '+52 1 55 1234 5678' ), 'quita el 1 viejo de celulares con +52 1' );
revisar( '525512345678' === Codiwc_Evidencia::telefono_whatsapp( '+52 (55) 1234-5678' ), 'acepta +52 con paréntesis y guiones' );
revisar( '' === Codiwc_Evidencia::telefono_whatsapp( '1234' ), 'rechaza teléfonos que no son de México' );
revisar( '' === Codiwc_Evidencia::url_whatsapp( '', 'hola' ), 'sin teléfono no hay botón de WhatsApp' );
$msj = Codiwc_Evidencia::mensaje_whatsapp( 'Ana', 'Carpintería Nogal', '27', 'Avance', '4000', 'https://tienda.mx/pagar/27', 'La mesa ya está armada.' );
revisar( false !== strpos( $msj, 'Avance: La mesa ya está armada.' ) && false !== strpos( $msj, '$4,000.00' ) && false !== strpos( $msj, 'https://tienda.mx/pagar/27' ), 'el mensaje trae la nota, el monto y el enlace' );
$wa = Codiwc_Evidencia::url_whatsapp( '5512345678', "a b\nc&d" );
revisar( 'https://wa.me/525512345678?text=a%20b%0Ac%26d' === $wa, 'codifica el mensaje para wa.me' );
revisar( 'Hola' === Codiwc_Evidencia::limpiar_nota( "  <b>Hola</b>  " ), 'la nota queda como texto plano' );
revisar( 280 === mb_strlen( Codiwc_Evidencia::limpiar_nota( str_repeat( 'á', 400 ) ) ), 'la nota se corta a 280 caracteres' );
$ev = new WC_Order( 1 );
revisar( false === Codiwc_Evidencia::guardar( $ev, 2, '  ', 0 ), 'sin nota ni foto no guarda nada' );
Codiwc_Evidencia::guardar( $ev, 2, 'Ya está armada', 15 );
$e2 = Codiwc_Evidencia::de_etapa( $ev, 2 );
revisar( 'Ya está armada' === $e2['nota'] && 15 === $e2['foto'] && null === Codiwc_Evidencia::de_etapa( $ev, 3 ), 'guarda la evidencia por etapa' );
$pend = array( 'etapas' => array( array( 'orden' => 1, 'estado' => 'pagada' ), array( 'orden' => 2, 'estado' => 'por_cobrar' ), array( 'orden' => 3, 'estado' => 'pendiente' ) ) );
$actual = Codiwc_Evidencia::etapa_por_cobrar( $pend );
revisar( 2 === $actual['orden'] && null === Codiwc_Evidencia::etapa_por_cobrar( array() ), 'encuentra la etapa por cobrar' );

$url = getenv( 'CODIWC_BACKEND' ) ?: 'http://127.0.0.1:8787';
$sano = @file_get_contents( $url . '/v1/salud' );
if ( ! $sano ) {
	echo "\n(Sin backend local en $url: me salto las pruebas de integración)\n";
	exit( $GLOBALS['fallas'] ? 1 : 0 );
}

echo "\nIntegración con el backend local\n";
$r = ( new Codiwc_Api( $url ) )->registrar_tienda( 'Carpintería Nogal', 'sk_prueba', 'whsec_' . base64_encode( random_bytes( 24 ) ), '' );
revisar( ! empty( $r['token'] ) && ! empty( $r['webhook_url'] ), 'registra la tienda y recibe token y URL de webhook' );
update_option( 'woocommerce_codiwc_settings', array( 'api_url' => $url ) );
update_option( 'codiwc_token', $r['token'] );
$api = Codiwc_Api::desde_ajustes();

$ref   = (string) random_int( 1000, 999999 );
$order = new WC_Order( (int) $ref );
$order->update_meta_data( '_codiwc_ref', $ref );
$etapas = Codiwc_Etapas::montos( '12000.00', Codiwc_Etapas::parsear( 'Anticipo:30, Avance:40, Liquidación:30' ) );
$p = $api->crear_pedido( $ref, '12000.00', $etapas );
revisar( 'por_cobrar' === $p['etapas'][0]['estado'] && '3600.00' === $p['etapas'][0]['monto'], 'crea el pedido por etapas en el backend' );

function pagar_actual( $api, $url, $ref ) {
	$c = $api->cobrar( $ref );
	$ch = curl_init( $url . '/dev/pagar/' . $c['id'] );
	curl_setopt_array( $ch, array( CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true ) );
	return json_decode( curl_exec( $ch ), true );
}

$c1 = $api->cobrar( $ref );
$c2 = $api->cobrar( $ref );
revisar( $c1['id'] === $c2['id'] && ! empty( $c1['qr_image'] ), 'genera QR y no lo duplica' );

$w = pagar_actual( $api, $url, $ref );
revisar( 'pagado' === $w['resultado'], 'el webhook firmado aplica el anticipo' );
Codiwc_Sync::aplicar( $order, $api->pedido( $ref ) );
revisar( 'codi-etapas' === $order->estado && null === $order->completado, 'el pedido pasa a "Pago por etapas"' );
revisar( 1 === count( $order->notas ), 'deja una nota del anticipo' );
Codiwc_Sync::aplicar( $order, $api->pedido( $ref ) );
revisar( 1 === count( $order->notas ), 'sincronizar dos veces no duplica notas' );

try {
	$api->cobrar( $ref );
	revisar( false, 'no deja cobrar la etapa 2 sin habilitarla' );
} catch ( Exception $e ) {
	revisar( 409 === $e->getCode(), 'no deja cobrar la etapa 2 sin habilitarla' );
}
foreach ( array( 2, 3 ) as $n ) {
	$api->habilitar_etapa( $ref, $n );
	pagar_actual( $api, $url, $ref );
	Codiwc_Sync::aplicar( $order, $api->pedido( $ref ) );
}
revisar( 'processing' === $order->estado && $ref === $order->completado, 'al liquidar llama a payment_complete' );
revisar( 3 === count( $order->notas ), 'una nota por etapa pagada' );

echo "\nCambio de backend\n";
$GLOBALS['opciones'] = array();
$whsec = 'whsec_' . base64_encode( random_bytes( 24 ) );
revisar( 'registrada' === Codiwc_Api::conectar_tienda( $url, 'Nogal', 'sk_prueba', $whsec, '' ), 'la primera vez registra la tienda' );
revisar( $url === get_option( 'codiwc_api_url_registro' ), 'guarda la URL con la que se registró' );
revisar( 'actualizada' === Codiwc_Api::conectar_tienda( $url, 'Nogal', 'sk_otra', '', '' ), 'con el mismo backend solo actualiza las llaves' );
$viejo = get_option( 'codiwc_token' );
$otra  = str_replace( '127.0.0.1', 'localhost', $url );
revisar( Codiwc_Api::cambio_de_backend( $otra ) && ! Codiwc_Api::cambio_de_backend( $url . '/' ), 'detecta que cambió la URL del backend' );
revisar( 'registrada' === Codiwc_Api::conectar_tienda( $otra, 'Nogal', 'sk_prueba', '', '' ) && $viejo !== get_option( 'codiwc_token' ), 'si cambió la URL vuelve a registrar y cambia el token' );
// Instalación vieja: token de otro backend y sin URL de registro guardada
$GLOBALS['opciones'] = array( 'codiwc_token' => 'tienda-x.no-existe' );
revisar( 'registrada' === Codiwc_Api::conectar_tienda( $url, 'Nogal', 'sk_prueba', '', '' ) && 'tienda-x.no-existe' !== get_option( 'codiwc_token' ), 'si el backend responde 401 vuelve a registrar' );
$GLOBALS['opciones'] = array( 'codiwc_token' => 'tienda-x.no-existe' );
try {
	Codiwc_Api::conectar_tienda( $url, 'Nogal', '', $whsec, '' );
	revisar( false, 'sin API key no puede volver a registrar y lo dice' );
} catch ( Exception $e ) {
	revisar( false !== strpos( $e->getMessage(), 'API key' ), 'sin API key no puede volver a registrar y lo dice' );
}

echo $GLOBALS['fallas'] ? "\n{$GLOBALS['fallas']} pruebas fallaron\n" : "\nTodo bien\n";
exit( $GLOBALS['fallas'] ? 1 : 0 );
