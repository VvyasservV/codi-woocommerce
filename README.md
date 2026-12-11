# Paga con CoDi para WooCommerce

**Cobra pedidos completos con CoDi, o divídelos en etapas: el cliente paga el anticipo en el checkout y tú
le cobras el avance y la liquidación conforme avanza el trabajo, sin salir de WooCommerce.**

Plugin de WordPress que usa la API de [pey](https://docs.pey.mx). El cliente paga desde la app de su banco,
escaneando un QR o aceptando el cobro que le llega al celular. Proyecto para el WordPress Bounty de pey en el
Hackatón México 2026.

> 🎬 **[Video demo (2:32)](https://youtu.be/d_dnXF8ctPo)** · 📦 **[Descargar el plugin](https://github.com/VvyasservV/codi-woocommerce/releases/latest)** · 📖 **[Manual para negocios](docs/manual-negocios.md)**

## Por qué

Muchos pedidos no se entregan el mismo día: una mesa se fabrica en semanas, un evento se aparta meses
antes, una obra avanza por fases. Hoy esos avances se cobran persiguiendo transferencias por WhatsApp y
revisando capturas de pantalla. Este plugin lo resuelve dentro de la tienda:

1. El cliente compra y paga el **anticipo** con CoDi en el checkout.
2. Cuando el trabajo avanza, el negocio da clic en **Cobrar Avance** en el pedido y al cliente le llega su enlace.
3. Cada pago se confirma con pey y se aplica una sola vez. Al pagar la última etapa el pedido pasa a *Procesando*.

Se probó con **dinero real**: un pedido de la tienda demo pagó sus tres etapas con CoDi desde la app del
banco, y cada pago se detectó en menos de un minuto.

## Qué hace

- **Pago con CoDi** por QR (en la compu) o cobro directo al celular del cliente, con el QR que se renueva solo al vencer.
- **Cobro por etapas** configurable por producto (`Anticipo:30, Avance:40, Liquidación:30`). Un producto sin plan se cobra completo, como cualquier pasarela.
- **Carrito mixto:** lo que no va por etapas (otros productos, envío) se cobra completo en el anticipo.
- **Caja "Etapas de cobro"** en el pedido: total pagado, barra de progreso, botón para cobrar la siguiente etapa y enlace de pago para compartir.
- **Evidencia del avance:** antes de cobrar una etapa, el negocio deja una nota y una foto del trabajo; el cliente las ve arriba del QR y en el correo, así sabe qué paga antes de pagarlo.
- **Cobro por WhatsApp:** un botón en el pedido abre WhatsApp con el celular del cliente y el mensaje listo con la nota, el monto y el enlace de pago.
- **Pagos que no cuadran** (monto menor, otra moneda, etapa ya pagada, mismo QR pagado dos veces) no se aplican: quedan anotados en el pedido para que el negocio los devuelva desde su banco.
- Compatible con **HPOS** y con el **checkout de bloques**. PHP 7.4+, sin paso de compilación.
- La API key de pey **no se guarda en WordPress**: va cifrada con KMS al backend en AWS.

## Instalación

1. **Backend:** `cd backend && cdk deploy` en tu cuenta de AWS (detalle en [Desplegar](#desplegar)). Copia la salida `UrlApi`.
2. **Plugin:** en WordPress ve a *Plugins > Añadir nuevo > Subir* y elige `codi-woocommerce.zip` del [release](https://github.com/VvyasservV/codi-woocommerce/releases/latest). La moneda de la tienda debe ser MXN.
3. **Ajustes:** *WooCommerce > Ajustes > Pagos > Paga con CoDi*: pega la URL del backend y tu API key de pey, y guarda.
4. **Webhook:** en portal.pey.mx crea un webhook con la URL que aparece en los ajustes, pega su secreto `whsec_...` y guarda otra vez.

Para cobrar por etapas: en el producto marca **Cobrar por etapas** y escribe el plan.

## Compatibilidad probada

| Componente | Versión |
|---|---|
| WordPress | 7.2 |
| WooCommerce | 11.3.1 (HPOS activado) |
| PHP | 8.3 (el código no usa nada posterior a 7.4) |
| Checkout | de bloques y clásico |

Se probó instalando el `.zip` del release en un WordPress recién creado, con `WP_DEBUG` activado: el plugin
se instala y activa sin avisos ni errores, aparece en *Pagos*, sus ajustes abren y CoDi sale como opción en
los dos tipos de checkout. Los cobros reales se probaron en la tienda demo contra el backend en AWS.

## Tienda demo

[`demo/`](demo/) trae el tema de **Carpintería Nogal**, una tienda ficticia con una mesa de nogal que se
paga en tres etapas. Es la tienda del video; el plugin no depende de ella.

## Modelo de uso con pey

Cada comercio usa **su propia API key de pey**. El plugin la manda cifrada a su backend en AWS, que solo crea
los cobros y confirma los pagos; el dinero va directo de la cuenta del cliente a la del comercio y nunca pasa
por este proyecto. pey confirmó por escrito que este esquema está dentro del modelo permitido por sus términos.

## Limitaciones conocidas

- Cada etapa después de la primera la habilita el negocio a mano. No hay cargos automáticos ni suscripciones.
- Las devoluciones se hacen desde la cuenta bancaria del negocio: una transferencia CoDi liquidada no se puede revertir desde pey.
- CoDi no cobra comisión porcentual por la transferencia; el uso de la API está sujeto a las condiciones vigentes de pey y de cada banco.
- Solo pesos mexicanos (MXN).

## Origen del código

La lógica de cobro con pey (cliente de la API, verificación de webhooks, confirmación con
`GET /transaction` e idempotencia) se adaptó de [Trama](https://github.com/VvyasservV/Trama), otro
proyecto del mismo autor: una app web independiente de gestión de pedidos por encargo. Aquí se reescribió
sin dependencias para Lambda y DynamoDB y se integró al sistema de pagos de WooCommerce. Este repo no
depende de Trama: tiene su propio backend, infraestructura e instalación.

## Arquitectura

```
WooCommerce (plugin PHP)  ──HTTPS + token──▶  API Gateway (HTTP API)
        ▲                                         │
        │ aviso firmado (HMAC)                    ▼
        └──────────────────────────────  Lambda Python 3.12  ──▶  API de pey (CoDi QR / push)
                                              │      ▲
                                              ▼      │ webhook firmado (Standard Webhooks)
                                          DynamoDB   └──────────── pey
                                          KMS (llaves de pey cifradas)
                                          EventBridge cada 5 min (barrido de pagos sin webhook)
```

- **AWS CDK** (`backend/infra/stack.py`): una tabla DynamoDB, tres Lambdas (API, webhook, barrido),
  HTTP API con límite de peticiones, llave KMS con rotación y una regla de EventBridge.
- **Lambdas** (`backend/lambdas/codiwc/`): solo librería estándar + boto3, sin nada que empaquetar.
- **Plugin** (`plugin/codi-woocommerce/`): PHP 7.4+, sin paso de compilación. HPOS y checkout de bloques.

### Reglas de dinero

- El webhook solo avisa; el pago se confirma con `GET /transaction/{id}` antes de aplicar nada.
- Cada `transactionId` se aplica una sola vez (escritura condicional en DynamoDB) y cada webhook se procesa una vez.
- Un pago que no cuadra (monto menor, otra moneda, etapa ya pagada) se anota para devolver y no se aplica.
- Un aviso firmado por una tienda nunca toca cobros de otra.
- WordPress tampoco confía en los avisos: siempre vuelve a consultar al backend.
- La API key de pey se cifra con KMS (contexto = id de tienda) y nunca se guarda en WordPress.

### Cobro por etapas

1. En el producto marcas "Cobrar por etapas" y un plan (`Anticipo:30, Avance:40, Liquidación:30`).
2. Al comprar, el cliente paga el anticipo con CoDi. Si el carrito trae otras cosas (productos normales, envío), se cobran completas en el anticipo; solo se reparte lo que va por etapas. El pedido queda en **Pago por etapas**.
3. Cuando avanzas, en el pedido das clic en **Cobrar Avance**: al cliente le llega un correo con su enlace.
   Antes de cobrar puedes dejar una **nota y una foto del avance** ("la mesa ya está armada"): el cliente las ve
   en su página de pago y en el correo, así sabe qué paga antes de pagarlo. También puedes **mandarle el cobro por
   WhatsApp** con el enlace y el mensaje ya escritos.
4. Al pagar la última etapa el pedido pasa a *Procesando* (`payment_complete`).

El plugin permite configurar planes de cobro por etapas para comercios que venden productos o servicios y necesitan dividir el pago en anticipo, avances y liquidación. Cada negocio escribe los nombres y porcentajes de sus etapas, y el cliente ve esos mismos nombres en la página de pago y en los correos.

Estos son **ejemplos de configuración** con la misma función de etapas, no módulos especializados por giro:

| Giro | Plan de ejemplo |
|---|---|
| Carpintería y fabricación ([la tienda demo](demo/)) | `Anticipo:30, Avance:40, Liquidación:30` |
| Eventos | `Apartado:50, Fecha del evento:50` |
| Construcción | `Inicio:30, Obra gris:40, Terminación:30` |
| Cursos | `Inscripción:20, Módulo 1:40, Módulo 2:40` |
| Diseño y servicios | `Inicio:50, Entrega de propuesta:25, Final:25` |

Cada etapa después de la primera la habilita el negocio desde el pedido (**Cobrar …**), y al cliente le llega un correo con su enlace. No hay cargos automáticos ni suscripciones recurrentes. Un producto sin plan se cobra completo en un solo pago, como cualquier pasarela.

## API del backend

| Método | Ruta | Para qué |
|---|---|---|
| POST | `/v1/tiendas` | Registra la tienda (API key de pey, secreto de webhook). Regresa token. |
| GET/PATCH | `/v1/tienda` | Ver / cambiar llaves |
| POST | `/v1/pedidos` | Crea un pedido con sus etapas (idempotente por `ref`) |
| GET | `/v1/pedidos/{ref}` | Estado del pedido y QR vigente |
| POST | `/v1/pedidos/{ref}/cobros` | Cobra la etapa actual (`qr` o `push`) |
| POST | `/v1/pedidos/{ref}/etapas/{n}/habilitar` | La tienda habilita la siguiente etapa |
| POST | `/v1/webhooks/{tienda}` | Webhook de pey (firma verificada con el secreto de esa tienda) |

## Desplegar

```bash
cd backend
python -m venv .venv && source .venv/bin/activate
pip install -r requirements.txt
npm i -g aws-cdk
cdk bootstrap        # una vez por cuenta/región
cdk deploy -c codigo_registro=UN_CODIGO_TUYO   # imprime UrlApi
```

Con `codigo_registro`, solo quien tenga ese código puede dar de alta tiendas (se pega una vez en los
ajustes del plugin). Sin él, el alta queda abierta y solo la frena el límite de 1 petición/s de esa ruta.

Luego sube `codi-woocommerce.zip` (`./scripts/empaquetar.sh`) a tu WordPress y sigue el
`readme.txt` del plugin.

## Probar

```bash
cd backend
pip install -r requirements-dev.txt
python -m pytest -q                    # reglas, firma, Lambdas y plantilla de CDK
python dev/servidor_local.py &         # backend local con DynamoDB y pey simulados
php ../plugin/tests/run.php            # plugin contra el backend local
```

## Licencia

GPLv2 o posterior, igual que WordPress. Incluye QR Code Generator for JavaScript de Kazuhiko Arase (MIT).
El tema demo incluye Motion (MIT) y las fuentes Fraunces y Figtree (OFL).
