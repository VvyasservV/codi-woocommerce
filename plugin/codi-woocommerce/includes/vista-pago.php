<?php
/**
 * Vista de pago con CoDi. Variables: $order.
 */
defined( 'ABSPATH' ) || exit;
?>
<section id="codiwc-pago" class="codiwc-pago" aria-live="polite">
	<h2 class="codiwc-titulo"><?php esc_html_e( 'Paga con CoDi', 'codiwc' ); ?></h2>
	<p class="codiwc-etapa" data-codiwc="etapa"></p>
	<div class="codiwc-qr" data-codiwc="qr"><span class="codiwc-cargando"></span></div>
	<p class="codiwc-estado" data-codiwc="estado"><?php esc_html_e( 'Preparando tu cobro…', 'codiwc' ); ?></p>
	<ol class="codiwc-pasos">
		<li><?php esc_html_e( 'Abre la app de tu banco y busca CoDi o "Cobrar/Pagar con QR".', 'codiwc' ); ?></li>
		<li><?php esc_html_e( 'Escanea el código y confirma el pago.', 'codiwc' ); ?></li>
		<li><?php esc_html_e( 'Esta página se actualiza sola en cuanto llega tu pago.', 'codiwc' ); ?></li>
	</ol>
	<details class="codiwc-push">
		<summary><?php esc_html_e( '¿Estás en el celular? Recibe el cobro en tu app', 'codiwc' ); ?></summary>
		<form data-codiwc="push">
			<label for="codiwc-tel"><?php esc_html_e( 'Celular ligado a tu banco (10 dígitos)', 'codiwc' ); ?></label>
			<input id="codiwc-tel" name="telefono" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" required>
			<button type="submit" class="button"><?php esc_html_e( 'Mandar cobro', 'codiwc' ); ?></button>
		</form>
	</details>
	<ol class="codiwc-lista" data-codiwc="etapas"></ol>
</section>
