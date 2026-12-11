<?php
/**
 * Vista de pago con CoDi. Variables: $order.
 * El JS (assets/pago.js) llena montos, etapas y QR, y cambia el estado con data-estado:
 * preparando, esperando, pagado, liquidado, error.
 */
defined( 'ABSPATH' ) || exit;
$codiwc_actual = Codiwc_Evidencia::etapa_por_cobrar( $order->get_meta( '_codiwc_estado' ) );
$codiwc_ev     = $codiwc_actual ? Codiwc_Evidencia::de_etapa( $order, $codiwc_actual['orden'] ) : null;
?>
<section id="codiwc-pago" class="codiwc-pago" data-estado="preparando">
	<header class="codiwc-encabezado">
		<p class="codiwc-ceja">
			<?php
			/* translators: %s: número de pedido */
			echo esc_html( sprintf( __( 'Pedido #%s', 'codiwc' ), $order->get_order_number() ) );
			?>
			<span data-codiwc="etapa-num"></span>
		</p>
		<p class="codiwc-monto" data-codiwc="monto"><span class="codiwc-hueso codiwc-hueso-monto"></span></p>
		<p class="codiwc-etapa" data-codiwc="etapa"></p>
	</header>

	<?php if ( $codiwc_ev ) : ?>
	<figure class="codiwc-evidencia">
		<?php if ( $codiwc_ev['foto'] ) : ?>
			<?php echo wp_get_attachment_image( $codiwc_ev['foto'], 'medium_large', false, array( 'class' => 'codiwc-evidencia-foto', 'alt' => esc_attr__( 'Foto del avance de tu pedido', 'codiwc' ), 'loading' => 'eager' ) ); ?>
		<?php endif; ?>
		<figcaption>
			<strong>
				<?php
				/* translators: %s: nombre de la etapa */
				echo esc_html( sprintf( __( 'Así va tu pedido antes de pagar %s', 'codiwc' ), $codiwc_actual['nombre'] ) );
				?>
			</strong>
			<?php if ( '' !== $codiwc_ev['nota'] ) : ?>
				<span><?php echo nl2br( esc_html( $codiwc_ev['nota'] ) ); ?></span>
			<?php endif; ?>
			<time datetime="<?php echo esc_attr( gmdate( 'c', (int) $codiwc_ev['fecha'] ) ); ?>">
				<?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $codiwc_ev['fecha'] ) ); ?>
			</time>
		</figcaption>
	</figure>
	<?php endif; ?>

	<ol class="codiwc-etapas" data-codiwc="etapas" aria-label="<?php esc_attr_e( 'Etapas de pago', 'codiwc' ); ?>" hidden></ol>

	<div class="codiwc-cobro" data-codiwc="cobro">
		<div class="codiwc-pestanas" role="tablist" aria-label="<?php esc_attr_e( 'Cómo quieres pagar', 'codiwc' ); ?>">
			<span class="codiwc-pestana-fondo" aria-hidden="true"></span>
			<button type="button" role="tab" id="codiwc-tab-qr" aria-controls="codiwc-panel-qr" aria-selected="true" data-vista="qr"><?php esc_html_e( 'Escanear QR', 'codiwc' ); ?></button>
			<button type="button" role="tab" id="codiwc-tab-cel" aria-controls="codiwc-panel-cel" aria-selected="false" data-vista="cel" tabindex="-1"><?php esc_html_e( 'Desde este celular', 'codiwc' ); ?></button>
		</div>

		<div class="codiwc-panel" id="codiwc-panel-qr" role="tabpanel" aria-labelledby="codiwc-tab-qr">
			<div class="codiwc-marco">
				<div class="codiwc-qr" data-codiwc="qr"><span class="codiwc-hueso codiwc-hueso-qr"></span></div>
				<p class="codiwc-vence" data-codiwc="vence"></p>
			</div>
			<ol class="codiwc-pasos">
				<li><?php esc_html_e( 'Abre la app de tu banco y entra a CoDi', 'codiwc' ); ?></li>
				<li><?php esc_html_e( 'Escanea el código y confirma el pago', 'codiwc' ); ?></li>
				<li><?php esc_html_e( 'Esta página se actualiza sola', 'codiwc' ); ?></li>
			</ol>
		</div>

		<div class="codiwc-panel" id="codiwc-panel-cel" role="tabpanel" aria-labelledby="codiwc-tab-cel" hidden>
			<form class="codiwc-form" data-codiwc="push" novalidate>
				<label for="codiwc-tel"><?php esc_html_e( 'Celular ligado a tu banco', 'codiwc' ); ?></label>
				<input id="codiwc-tel" name="telefono" type="tel" inputmode="numeric" autocomplete="tel-national" placeholder="55 1234 5678" maxlength="14" required aria-describedby="codiwc-tel-ayuda">
				<p class="codiwc-ayuda" id="codiwc-tel-ayuda" data-codiwc="tel-ayuda"><?php esc_html_e( 'Te llega una notificación de CoDi en la app de tu banco. Ábrela y acepta el pago.', 'codiwc' ); ?></p>
				<button type="submit" class="codiwc-boton"><?php esc_html_e( 'Mandar cobro a mi app', 'codiwc' ); ?></button>
			</form>
		</div>
	</div>

	<div class="codiwc-listo" data-codiwc="listo" hidden>
		<span class="codiwc-palomita" aria-hidden="true">
			<svg viewBox="0 0 24 24" width="34" height="34" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
		</span>
		<h2 class="codiwc-listo-titulo" data-codiwc="listo-titulo" tabindex="-1"></h2>
		<p class="codiwc-listo-texto" data-codiwc="listo-texto"></p>
		<div class="codiwc-nota" data-codiwc="siguiente" hidden>
			<strong><?php esc_html_e( '¿Y ahora?', 'codiwc' ); ?></strong>
			<p data-codiwc="siguiente-texto"></p>
		</div>
		<a class="codiwc-boton" data-codiwc="ver-pedido" href="#" hidden><?php esc_html_e( 'Ver mi pedido', 'codiwc' ); ?></a>
	</div>

	<div class="codiwc-aviso-error" data-codiwc="error" role="alert" hidden>
		<strong><?php esc_html_e( 'No pudimos consultar tu pago', 'codiwc' ); ?></strong>
		<p data-codiwc="error-texto"></p>
		<button type="button" class="codiwc-boton codiwc-boton-suave" data-codiwc="reintentar"><?php esc_html_e( 'Reintentar ahora', 'codiwc' ); ?></button>
	</div>

	<p class="codiwc-estado" role="status" aria-live="polite">
		<span class="codiwc-punto" aria-hidden="true"></span>
		<span data-codiwc="estado"><?php esc_html_e( 'Preparando tu código…', 'codiwc' ); ?></span>
	</p>
</section>
