# Manual para negocios

Guía para empezar a cobrar con **Paga con CoDi para WooCommerce**, escrita para quien atiende la tienda,
no para programadores. Si algo de la instalación técnica te detiene, pídele ayuda una sola vez a quien te
hizo la página: después todo se maneja desde WooCommerce.

## 1. Lo que necesitas antes de empezar

- **Una cuenta de pey con CoDi activo** y tu **API key**. Se crean en [portal.pey.mx](https://portal.pey.mx).
  El dinero de tus clientes llega directo a la cuenta bancaria que ligues ahí; el plugin nunca lo toca.
- **Tu tienda en WordPress con WooCommerce**, con la moneda en pesos mexicanos (MXN).
- **El backend en AWS** ya desplegado (es un paso técnico de una sola vez; está en el [README](../README.md#instalación)).
  Al terminar te dan una dirección que empieza con `https://`.

## 2. Conectar tu tienda (una sola vez)

1. Ve a *Plugins > Añadir nuevo > Subir* y sube `codi-woocommerce.zip`. Actívalo.
2. Entra a *WooCommerce > Ajustes > Pagos > Paga con CoDi*.
3. Marca **Aceptar pagos con CoDi**, pega la **URL del backend** y tu **API key de pey**, y guarda.
4. En la misma pantalla aparece la dirección para el webhook. Cópiala, ve a portal.pey.mx, crea un webhook con
   esa dirección y pega aquí el secreto que empieza con `whsec_`. Guarda otra vez.

Listo: en tu checkout ya aparece **Paga con CoDi**.

## 3. Vender en un solo pago

No tienes que hacer nada más. Los productos normales se cobran completos: el cliente escanea el QR con la
app de su banco (o recibe el cobro en su celular), paga, y el pedido pasa solo a *Procesando* cuando pey
confirma el pago.

## 4. Vender por etapas

Para trabajos que haces en varias semanas (muebles, eventos, obras, cursos):

1. Abre el producto y, en la pestaña *General*, marca **Cobrar por etapas con CoDi**.
2. En **Etapas** escribe el plan: nombre y porcentaje, separados por comas. Deben sumar 100.

   | Si vendes… | Plan de ejemplo |
   |---|---|
   | Muebles a la medida | `Anticipo:30, Avance:40, Liquidación:30` |
   | Eventos | `Apartado:50, Fecha del evento:50` |
   | Obras | `Inicio:30, Obra gris:40, Terminación:30` |
   | Cursos | `Inscripción:20, Módulo 1:40, Módulo 2:40` |

   Si lo dejas vacío se usa el *Plan de etapas general* de los ajustes.
3. Guarda. En la página del producto tus clientes ven cuánto pagan en cada etapa antes de comprar.

Cuando el cliente compra, solo paga la **primera etapa**. El envío y los productos normales del mismo carrito
se cobran completos en esa primera etapa. El pedido queda en **Pago por etapas**.

## 5. Cobrar la siguiente etapa

Cuando el trabajo avance:

1. Abre el pedido. A la derecha está la caja **Etapas de cobro** con lo pagado y lo que falta.
2. Si quieres, escribe en **Avance para el cliente** una nota corta ("la mesa ya está armada") y pica
   **Agregar foto del avance** para elegir una foto del trabajo. Tu cliente las verá arriba del QR y en el
   correo, antes de pagar.
3. Pica **Cobrar Avance · $…**. Al cliente le llega un correo con su enlace para pagar.
4. Mientras espera el pago, puedes picar **Enviar cobro por WhatsApp**: se abre WhatsApp con el número del
   cliente y el mensaje ya escrito. También puedes copiar el enlace de pago de la caja y mandarlo por donde quieras.

Cuando el cliente paga, la etapa se marca como pagada sola. Con la última etapa, el pedido pasa a *Procesando*.

Ninguna etapa se cobra sola: tú decides cuándo cobrar cada una. No hay cargos automáticos ni mensualidades.

## 6. Si un pago no cuadra

Si un cliente paga de menos, paga dos veces el mismo QR o paga una etapa que ya estaba pagada, ese pago
**no se aplica** al pedido. Te queda una nota en el pedido con el monto y el motivo.

Las transferencias de CoDi no se pueden revertir desde pey: la devolución la haces tú desde la app o
banca en línea de tu banco. Si el cliente pagó de más, la etapa se marca pagada y solo el excedente queda
anotado para devolver.

## 7. Preguntas frecuentes

**¿Cuánto me cobran?** CoDi no cobra comisión porcentual por la transferencia. El uso de la API está sujeto a
las condiciones vigentes de pey y de tu banco.

**¿Cuánto tarda en confirmarse un pago?** Normalmente segundos. En las pruebas con dinero real tardó menos de
un minuto. Si el aviso de pey se pierde, el sistema revisa cada 5 minutos los cobros pendientes.

**¿El QR vence?** Sí, por seguridad. La página de pago genera uno nuevo sola; el cliente no tiene que hacer nada.

**¿Mi API key queda guardada en WordPress?** No. Se manda cifrada al backend y WordPress solo guarda un token
para hablar con él.

**El cliente dice que no le llegó el correo.** Copia el enlace de pago de la caja *Etapas de cobro* o usa el
botón de WhatsApp.

**¿Puedo cambiar el plan de un pedido que ya se hizo?** No. El plan se fija al comprar; los cambios al producto
solo aplican a pedidos nuevos.
