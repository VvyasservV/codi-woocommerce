<?php
/**
 * Tema demo Carpintería Nogal. Solo presentación: no cambia cómo cobra el plugin.
 */

add_action( 'wp_enqueue_scripts', function () {
	$v = filemtime( get_stylesheet_directory() . '/nogal.css' );
	wp_enqueue_style( 'nogal', get_stylesheet_directory_uri() . '/nogal.css', array(), $v );
	wp_enqueue_script( 'nogal', get_stylesheet_directory_uri() . '/nogal.js', array(), $v, array( 'strategy' => 'defer', 'in_footer' => true ) );
}, 20 );

/* Clase en <html> antes de pintar, para que las animaciones de entrada no parpadeen. */
add_action( 'wp_head', function () {
	echo "<script>document.documentElement.classList.add('nogal-js')</script>\n";
}, 1 );

/* Fuera el título repetido "Descripción" dentro de la pestaña. */
add_filter( 'woocommerce_product_description_heading', '__return_empty_string' );

/* ---------- Portada (v3: historia con scroll, Figma "Portada v3 · scroll") ---------- */

/* Motion (motion.dev, MIT) local y el script de la portada, solo en la portada. */
add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_front_page() ) {
		return;
	}
	$dir = get_stylesheet_directory();
	wp_enqueue_script( 'nogal-motion', get_stylesheet_directory_uri() . '/assets/motion.js', array(), '15.0.2', array( 'strategy' => 'defer', 'in_footer' => true ) );
	wp_enqueue_script( 'nogal-portada', get_stylesheet_directory_uri() . '/portada.js', array( 'nogal-motion' ), filemtime( $dir . '/portada.js' ), array( 'strategy' => 'defer', 'in_footer' => true ) );
}, 21 );

/* La foto del hero se pide primero. */
add_action( 'wp_head', function () {
	if ( is_front_page() ) {
		echo '<link rel="preload" as="image" href="' . esc_url( get_stylesheet_directory_uri() . '/assets/fotos/mesa-recorte.webp' ) . '" fetchpriority="high">' . "\n";
	}
}, 2 );

/** "$10,000" o "$1.01": sin centavos cuando son cero. */
function nogal_dinero( $n ) {
	$n = (float) $n;
	return '$' . number_format( $n, abs( $n - round( $n ) ) < 0.005 ? 0 : 2 );
}

/** Etapas de un producto con su monto, según el plan del plugin. Vacío si no se cobra por etapas. */
function nogal_etapas_de( $producto ) {
	if ( ! $producto || ! class_exists( 'Codiwc_Etapas' ) ) {
		return array();
	}
	$plan   = Codiwc_Etapas::plan_de_producto( $producto );
	$precio = (float) wc_get_price_to_display( $producto );
	return ( $plan && $precio > 0 ) ? Codiwc_Etapas::montos( $precio, $plan ) : array();
}

function nogal_foto( $archivo, $alt, $extra = '' ) {
	return '<img src="' . esc_url( get_stylesheet_directory_uri() . '/assets/fotos/' . $archivo ) . '" alt="' . esc_attr( $alt ) . '" width="1024" height="1280" loading="lazy" decoding="async"' . $extra . '>';
}

/* Hero: la foto recortada de la mesa entre los dos títulos. */
add_shortcode( 'nogal_mesa_heroe', function () {
	return '<img class="nogal-heroe__mesa" src="' . esc_url( get_stylesheet_directory_uri() . '/assets/fotos/mesa-recorte.webp' ) . '" alt="Mesa de comedor de nogal" width="1250" height="756" fetchpriority="high" decoding="async">';
} );

/* Historia fija: así se hace y así se paga, con los montos reales del plan de la mesa. */
add_shortcode( 'nogal_historia', function ( $atts ) {
	$atts = shortcode_atts( array( 'id' => 13 ), $atts );
	$p = wc_get_product( (int) $atts['id'] );
	$e = nogal_etapas_de( $p );
	if ( ! $p || count( $e ) < 3 ) {
		return '';
	}
	$m       = array_map( function ( $x ) { return nogal_dinero( $x['monto'] ); }, $e );
	$pastilla = array( 'Pagas ' . $m[0] . ' hoy con CoDi', $m[1] . ' · Cuando veas fotos del armado', $m[2] . ' · Antes de la entrega' );
	$frase    = array( 'Elegimos tus tablones de nogal y empezamos a cortar. Lo demás lo pagas conforme avanza.', 'Te mandamos fotos del ensamble y el enlace de pago.', 'Lo revisas terminado y lo llevamos a tu casa.' );
	$fotos    = array( array( 'tablones.webp', 'Tablones de nogal apilados en el taller' ), array( 'armado.webp', 'Carpintero ensamblando la estructura de la mesa' ), array( 'mesa-comedor.webp', 'La mesa de nogal terminada en un comedor' ) );
	ob_start(); ?>
<section id="como-pagas" class="nogal-historia" data-capitulo="0" aria-labelledby="historia-titulo">
	<div class="nogal-historia__pin">
		<span class="nogal-historia__riel" aria-hidden="true"><i></i></span>
		<h2 id="historia-titulo" class="nogal-historia__titulo">Así se hace tu mesa</h2>
		<ol class="nogal-historia__capitulos" role="list">
		<?php foreach ( array_slice( $e, 0, 3 ) as $i => $x ) : ?>
			<li class="nogal-capitulo">
				<div class="nogal-capitulo__texto">
					<span class="nogal-capitulo__num" aria-hidden="true"><?php echo esc_html( sprintf( '%02d', $i + 1 ) ); ?></span>
					<p class="nogal-capitulo__nombre"><?php echo esc_html( $x['nombre'] ); ?></p>
					<p class="nogal-capitulo__pastilla"><?php echo esc_html( $pastilla[ $i ] ); ?></p>
					<p class="nogal-capitulo__frase"><?php echo esc_html( $frase[ $i ] ); ?></p>
				</div>
				<figure class="nogal-capitulo__foto"><?php echo nogal_foto( $fotos[ $i ][0], $fotos[ $i ][1] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></figure>
			</li>
		<?php endforeach; ?>
		</ol>
		<ul class="nogal-historia__pastillas" role="list" aria-hidden="true">
		<?php foreach ( array_slice( $e, 0, 3 ) as $i => $x ) : ?>
			<li><?php echo esc_html( sprintf( '%02d', $i + 1 ) . ' ' . $x['nombre'] . ' · ' . $m[ $i ] ); ?></li>
		<?php endforeach; ?>
		</ul>
	</div>
</section>
	<?php
	return ob_get_clean();
} );

/* "Nuestros muebles": productos visibles del catálogo con lo que se paga hoy. */
add_shortcode( 'nogal_muebles', function () {
	$productos = wc_get_products( array( 'status' => 'publish', 'visibility' => 'catalog', 'limit' => 6, 'orderby' => 'ID', 'order' => 'ASC' ) );
	if ( ! $productos ) {
		return '';
	}
	ob_start();
	echo '<ul class="nogal-muebles" role="list">';
	foreach ( $productos as $p ) {
		$e = nogal_etapas_de( $p );
		echo '<li class="nogal-revela"><a class="nogal-mueble" href="' . esc_url( $p->get_permalink() ) . '">';
		echo '<span class="nogal-mueble__foto">' . $p->get_image( 'woocommerce_single', array( 'alt' => $p->get_name(), 'loading' => 'lazy' ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput -- HTML de WooCommerce
		echo '<span class="nogal-mueble__pie"><span class="nogal-mueble__nombre">' . esc_html( $p->get_name() ) . '</span>';
		echo '<span class="nogal-mueble__precio"><span>' . esc_html( nogal_dinero( wc_get_price_to_display( $p ) ) ) . '</span>';
		if ( $e ) {
			echo '<span class="nogal-chip">Hoy pagas ' . esc_html( nogal_dinero( $e[0]['monto'] ) ) . '</span>';
		}
		echo '</span></span></a></li>';
	}
	echo '</ul>';
	return ob_get_clean();
} );

/* Cierre: foto inclinada y enlace a la mesa. */
add_shortcode( 'nogal_cierre_enlace', function ( $atts ) {
	$atts = shortcode_atts( array( 'id' => 13 ), $atts );
	$p = wc_get_product( (int) $atts['id'] );
	return $p ? '<a class="nogal-boton nogal-boton--nogal" href="' . esc_url( $p->get_permalink() ) . '">Ver la ' . esc_html( mb_strtolower( $p->get_name() ) ) . ' <span aria-hidden="true">→</span></a>' : '';
} );

add_shortcode( 'nogal_foto', function ( $atts ) {
	$atts = shortcode_atts( array( 'archivo' => '', 'alt' => '', 'clase' => '' ), $atts );
	return nogal_foto( $atts['archivo'], $atts['alt'], $atts['clase'] ? ' class="' . esc_attr( $atts['clase'] ) . '"' : '' );
} );

/* Texto del hero con el precio y el anticipo reales de la mesa */
add_shortcode( 'nogal_heroe_texto', function ( $atts ) {
	$atts = shortcode_atts( array( 'id' => 13 ), $atts );
	$p = wc_get_product( (int) $atts['id'] );
	$e = nogal_etapas_de( $p );
	if ( ! $p || ! $e ) {
		return '<p>Das un anticipo con CoDi y pagas el resto conforme se hace tu mueble. Sin tarjeta, sin comisiones.</p>';
	}
	return '<p>' . esc_html( $p->get_name() ) . ' de ' . esc_html( nogal_dinero( wc_get_price_to_display( $p ) ) ) . ': hoy das ' . esc_html( nogal_dinero( $e[0]['monto'] ) ) . ' con CoDi y el resto conforme se hace. Sin tarjeta, sin comisiones.</p>';
} );

/* Catálogo: chip "Hoy pagas $X" bajo el precio cuando el producto se cobra por etapas */
add_action( 'woocommerce_after_shop_loop_item_title', function () {
	global $product;
	$e = nogal_etapas_de( $product );
	if ( $e ) {
		echo '<span class="nogal-loop-chip">Hoy pagas ' . esc_html( nogal_dinero( $e[0]['monto'] ) ) . '</span>';
	}
}, 11 );
