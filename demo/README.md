# Tienda demo: Carpintería Nogal

Carpintería Nogal es una tienda ficticia. La armé para enseñar el plugin funcionando: una mesa de nogal de $10,000 que se paga en tres etapas (Anticipo 30 %, Avance 40 % y Liquidación 30 %), cada una con su QR de CoDi.

Aquí van el tema hijo (`tema-nogal/`) y el contenido de la página de inicio (`portada.html`). El plugin no depende de nada de esto.

## Cómo montarla

1. Instala WooCommerce, Twenty Twenty-Five y el plugin Paga con CoDi.
2. Copia `tema-nogal/` a `wp-content/themes/nogal/` y activa el tema "Carpintería Nogal (demo)".
3. Crea un producto, márcalo como "Cobrar por etapas" y ponle el plan `Anticipo:30, Avance:40, Liquidación:30`. Los shortcodes de la portada usan el producto con ID 13; si el tuyo tiene otro, cambia el `id` en `portada.html`.
4. Crea una página, pega el contenido de `portada.html` en un bloque HTML personalizado y elígela como página de inicio en Ajustes > Lectura.

Los montos de la portada no están escritos a mano: salen del plan del producto.

## Qué trae

- Portada con scroll: hero, historia fija de las tres etapas, franja, muebles y cierre. Usa [Motion](https://motion.dev) (MIT) como archivo local y solo se carga en la portada. Con "reducir movimiento" no hay pantalla fija ni parallax.
- La misma paleta en la tienda, la ficha, el carrito, el checkout y la página de pago con CoDi. Del plugin solo cambia sus variables `--cw-*`.
- Fuentes Fraunces y Figtree (OFL) incluidas.
