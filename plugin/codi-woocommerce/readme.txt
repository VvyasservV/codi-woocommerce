=== Paga con CoDi para WooCommerce ===
Contributors: vvyasservv
Tags: codi, pagos, mexico, woocommerce, spei
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 11.3
Stable tag: 0.2.1
License: GPLv2 or later

Cobra con CoDi, sin comisión, desde la app del banco de tu cliente. Y si vendes cosas a la medida, cobra por etapas: anticipo, avance y liquidación.

== Description ==

* Pago con QR CoDi en la compu o cobro directo al celular del cliente.
* El pedido se marca pagado solo cuando pey confirma la transacción (el webhook es solo la señal).
* **Cobro por etapas**: marca un producto como "Cobrar por etapas" con un plan como `Anticipo:30, Avance:40, Liquidación:30`.
* **Evidencia del avance**: antes de cobrar una etapa dejas una nota y una foto; el cliente las ve en su página de pago y en el correo.
* **Cobro por WhatsApp**: un botón en el pedido abre WhatsApp con el enlace de pago y el mensaje listos.
  El cliente paga el anticipo al comprar; tú habilitas la siguiente etapa desde el pedido y le llega un correo con su enlace para pagar.
* Pagos que no cuadran (monto menor, otra moneda, etapa ya pagada) quedan anotados para devolverlos y no se aplican.
* Compatible con HPOS y con el checkout de bloques.
* Tu API key de pey no se guarda en WordPress: va cifrada (KMS) al backend en AWS.

== Installation ==

1. Despliega el backend (carpeta `backend/`, `cdk deploy`) y copia la salida `UrlApi`.
2. Sube este plugin y actívalo. La moneda de la tienda debe ser MXN.
3. WooCommerce > Ajustes > Pagos > Paga con CoDi: pega la URL, tu API key de pey y guarda.
4. En portal.pey.mx crea un webhook con la URL que aparece en los ajustes y pega su secreto `whsec_...`. Guarda otra vez.

== Créditos ==

Incluye QR Code Generator for JavaScript de Kazuhiko Arase (licencia MIT, `assets/qrcode.js`) para dibujar el QR cuando pey no manda imagen.

== Changelog ==

= 0.2.1 =
* El aviso de error del pedido ya no muestra texto que venga en la URL.
* La nota del avance se limpia con wp_strip_all_tags.

= 0.2.0 =
* Evidencia del avance: antes de cobrar una etapa, el negocio deja una nota y una foto que el cliente ve en su página de pago y en el correo.
* Botón para mandar el cobro por WhatsApp con el enlace y el mensaje listos.

= 0.1.0 =
* Primera versión: pago con CoDi (QR y push) y cobro por etapas.
