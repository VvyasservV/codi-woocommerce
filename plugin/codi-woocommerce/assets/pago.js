/* Página de pago con CoDi: pinta la etapa actual, el QR o el cobro al celular, y consulta hasta que llegue el pago.
   Estados (data-estado en #codiwc-pago): preparando, esperando, pagado, liquidado, error. */
(function () {
	'use strict';
	var cfg = window.CodiWC;
	var raiz = document.getElementById('codiwc-pago');
	if (!cfg || !raiz) { return; }
	var $ = function (n) { return raiz.querySelector('[data-codiwc="' + n + '"]'); };
	var t = cfg.textos;
	var cobroActual = null;
	var espera = 3000;
	var timer = null;
	var reloj = null;
	var cuentaError = null;
	var terminado = false;

	function pesos(v) {
		return '$' + Number(v).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}
	function fmt(plantilla) {
		var args = Array.prototype.slice.call(arguments, 1);
		return plantilla.replace(/%(\d)\$s/g, function (_, i) { return args[i - 1]; });
	}
	function estado(nombre, texto) {
		raiz.setAttribute('data-estado', nombre);
		if (texto !== undefined) { $('estado').textContent = texto; }
	}

	function pedir(url, datos) {
		var cuerpo = new URLSearchParams(Object.assign({ order_id: cfg.orderId, key: cfg.key }, datos || {}));
		return fetch(url, { method: 'POST', body: cuerpo, credentials: 'same-origin' }).catch(function () {
			throw new Error(t.sinConexion); // sin red: no mostramos el error técnico del navegador
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) { throw new Error(j.error || t.sinConexion); }
				return j;
			});
		});
	}

	/* ---------- Pestañas: en celular empieza en "Desde este celular" porque no puedes escanear tu propia pantalla ---------- */
	var tabs = Array.prototype.slice.call(raiz.querySelectorAll('[role="tab"]'));
	function vista(cual, enfocar) {
		raiz.setAttribute('data-vista', cual);
		tabs.forEach(function (b) {
			var activa = b.getAttribute('data-vista') === cual;
			b.setAttribute('aria-selected', activa ? 'true' : 'false');
			b.tabIndex = activa ? 0 : -1;
			document.getElementById(b.getAttribute('aria-controls')).hidden = !activa;
			if (activa && enfocar) { b.focus(); }
		});
	}
	tabs.forEach(function (b, i) {
		b.addEventListener('click', function () { vista(b.getAttribute('data-vista')); });
		b.addEventListener('keydown', function (ev) {
			if (ev.key !== 'ArrowRight' && ev.key !== 'ArrowLeft') { return; }
			ev.preventDefault();
			vista(tabs[(i + 1) % tabs.length].getAttribute('data-vista'), true);
		});
	});
	var esCelular = window.matchMedia && window.matchMedia('(pointer: coarse) and (max-width: 820px)').matches;
	vista(esCelular ? 'cel' : 'qr');

	/* ---------- QR ---------- */
	function qrDeTexto(texto) {
		if (!texto || typeof window.qrcode !== 'function') { return null; }
		try {
			var qr = window.qrcode(0, 'M');
			qr.addData(texto);
			qr.make();
			return qr.createDataURL(Math.max(2, Math.floor(440 / (qr.getModuleCount() + 8))), 16);
		} catch (e) {
			return null;
		}
	}

	function cuentaRegresiva(expira) {
		clearInterval(reloj);
		var caja = $('vence');
		var vence = new Date(expira).getTime();
		if (isNaN(vence)) { caja.textContent = ''; return; }
		var tic = function () {
			var falta = Math.round((vence - Date.now()) / 1000);
			if (falta <= 0) {
				clearInterval(reloj);
				caja.textContent = t.generando;
				caja.classList.remove('codiwc-pronto');
				cobroActual = null;
				clearTimeout(timer);
				timer = setTimeout(revisar, 1500);
				return;
			}
			var m = Math.floor(falta / 60);
			var s = falta % 60;
			caja.textContent = t.venceEn + ' ' + m + ':' + (s < 10 ? '0' : '') + s;
			caja.classList.toggle('codiwc-pronto', falta < 60);
		};
		tic();
		reloj = setInterval(tic, 1000);
	}

	function pintarCobro(cobro) {
		if (!cobro || (cobroActual && cobroActual.id === cobro.id)) { return; }
		cobroActual = cobro;
		var caja = $('qr');
		caja.innerHTML = '';
		caja.classList.remove('codiwc-con-qr');
		if (cobro.metodo === 'push') {
			var aviso = document.createElement('div');
			aviso.className = 'codiwc-enviado';
			aviso.textContent = t.enviado;
			caja.appendChild(aviso);
			$('tel-ayuda').textContent = t.enviado;
			$('tel-ayuda').classList.remove('codiwc-mal');
			$('vence').textContent = '';
			clearInterval(reloj);
			return;
		}
		var img = document.createElement('img');
		img.width = 220; img.height = 220;
		img.alt = t.altQr;
		// Si pey no manda imagen (o no se puede abrir), dibujamos el QR con el texto CoDi
		var dibujar = function () {
			var qr = qrDeTexto(cobro.qr_string);
			if (qr) {
				img.src = qr;
			} else if (cobro.qr_string) {
				var pre = document.createElement('code');
				pre.textContent = cobro.qr_string;
				caja.replaceChild(pre, img);
			}
		};
		caja.appendChild(img);
		caja.classList.add('codiwc-con-qr');
		if (cobro.qr_image) {
			img.onerror = function () { img.onerror = null; dibujar(); };
			img.src = cobro.qr_image.indexOf('data:') === 0 ? cobro.qr_image : 'data:image/png;base64,' + cobro.qr_image;
		} else {
			dibujar();
		}
		cuentaRegresiva(cobro.expira);
	}

	/* ---------- Etapas: se actualizan en su lugar para que la barra se llene con transición ---------- */
	var nombresEstado = { pagada: t.pagada, por_cobrar: t.porPagar, pendiente: t.despues };
	function pintarEtapas(etapas) {
		var lista = $('etapas');
		if (!etapas || etapas.length < 2) { lista.hidden = true; return; }
		lista.hidden = false;
		if (lista.children.length !== etapas.length) {
			lista.innerHTML = '';
			etapas.forEach(function () {
				var li = document.createElement('li');
				li.appendChild(document.createElement('b'));
				li.appendChild(document.createElement('small'));
				li.appendChild(document.createElement('small'));
				lista.appendChild(li);
			});
		}
		etapas.forEach(function (e, i) {
			var li = lista.children[i];
			li.className = 'codiwc-' + e.estado;
			li.querySelector('b').textContent = e.nombre;
			var chicos = li.querySelectorAll('small');
			chicos[0].textContent = pesos(e.monto);
			chicos[1].textContent = nombresEstado[e.estado] || e.estado;
			li.setAttribute('aria-current', e.estado === 'por_cobrar' ? 'step' : 'false');
		});
	}

	/* ---------- Pago recibido ---------- */
	function mostrarListo(r) {
		terminado = true;
		clearInterval(reloj);
		$('cobro').hidden = true;
		$('error').hidden = true;
		var etapas = r.etapas || [];
		var total = etapas.reduce(function (s, e) { return s + Number(e.monto); }, 0);
		var pagadas = etapas.filter(function (e) { return e.estado === 'pagada'; });
		var ultima = pagadas[pagadas.length - 1];
		var siguiente = etapas.filter(function (e) { return e.estado === 'pendiente'; })[0];
		var ver = $('ver-pedido');
		ver.href = r.gracias;
		if (r.liquidado) {
			estado('liquidado');
			$('listo-titulo').textContent = etapas.length > 1 ? t.pedidoPagado : t.pagado;
			$('listo-texto').textContent = etapas.length > 1 ? fmt(t.totalEtapas, pesos(total), etapas.length) : fmt(t.pagaste, pesos(total));
			$('siguiente').hidden = true;
			ver.hidden = false;
			setTimeout(function () { window.location.href = r.gracias; }, 3500);
		} else {
			estado('pagado');
			$('listo-titulo').textContent = t.pagado;
			$('listo-texto').textContent = ultima ? fmt(t.pagasteDe, pesos(ultima.monto), ultima.nombre) : '';
			$('siguiente-texto').textContent = siguiente ? fmt(t.siguiente, siguiente.nombre, pesos(siguiente.monto)) : t.siguienteGenerico;
			$('siguiente').hidden = false;
			ver.hidden = false;
		}
		$('listo').hidden = false;
		$('listo-titulo').focus({ preventScroll: true });
	}

	/* ---------- Error con reintento visible ---------- */
	function mostrarError(msg) {
		estado('error', t.sinConexionCorto);
		$('error').hidden = false;
		clearInterval(cuentaError);
		var segundos = Math.round(espera / 1000);
		var pinta = function () { $('error-texto').textContent = msg + ' ' + fmt(t.reintentoEn, segundos); };
		pinta();
		cuentaError = setInterval(function () { segundos = Math.max(0, segundos - 1); pinta(); }, 1000);
	}
	function ocultarError() {
		clearInterval(cuentaError);
		$('error').hidden = true;
	}
	$('reintentar').addEventListener('click', function () {
		clearTimeout(timer);
		$('reintentar').disabled = true;
		revisar();
	});

	/* ---------- Ciclo de consulta ---------- */
	function revisar() {
		pedir(cfg.estadoUrl).then(function (r) {
			$('reintentar').disabled = false;
			ocultarError();
			if (!r.actual) {
				// Al confirmar, las etapas se mueven bajo el mensaje y la barra recién pagada se llena con transición
				var lista = $('etapas');
				$('listo').insertBefore(lista, $('siguiente'));
				mostrarListo(r);
				requestAnimationFrame(function () { requestAnimationFrame(function () { pintarEtapas(r.etapas); }); });
				return;
			}
			pintarEtapas(r.etapas);
			var falta = Number(r.actual.monto) - Number(r.actual.pagado || 0);
			$('monto').textContent = pesos(falta);
			var n = (r.etapas || []).length;
			$('etapa-num').textContent = n > 1 ? fmt(t.etapaDe, Number(r.actual.orden) || 1, n) : '';
			$('etapa').textContent = n > 1 ? (Number(r.actual.pagado) > 0 ? fmt(t.faltaDe, r.actual.nombre, pesos(r.actual.monto)) : r.actual.nombre) : '';
			estado('esperando', t.esperando);
			pintarCobro(r.cobro);
			espera = 3000;
			timer = setTimeout(revisar, espera);
		}).catch(function (err) {
			$('reintentar').disabled = false;
			espera = Math.min(espera * 2, 30000);
			mostrarError(t.sinConexion); // al cliente le damos certeza, no el error técnico
			timer = setTimeout(revisar, espera);
		});
	}

	/* ---------- Cobro al celular ---------- */
	var tel = document.getElementById('codiwc-tel');
	tel.addEventListener('input', function () {
		var d = tel.value.replace(/\D/g, '').slice(-10);
		tel.value = d.length > 6 ? d.slice(0, 2) + ' ' + d.slice(2, 6) + ' ' + d.slice(6) : (d.length > 2 ? d.slice(0, 2) + ' ' + d.slice(2) : d);
		tel.removeAttribute('aria-invalid');
	});
	$('push').addEventListener('submit', function (ev) {
		ev.preventDefault();
		var numero = tel.value.replace(/\D/g, '');
		var ayuda = $('tel-ayuda');
		if (numero.length !== 10) {
			tel.setAttribute('aria-invalid', 'true');
			ayuda.textContent = t.telInvalido;
			ayuda.classList.add('codiwc-mal');
			tel.focus();
			return;
		}
		var boton = ev.target.querySelector('button');
		boton.disabled = true;
		boton.textContent = t.mandando;
		pedir(cfg.pushUrl, { telefono: numero }).then(function (r) {
			cobroActual = null;
			pintarCobro(r.cobro);
			boton.textContent = t.reenviar;
		}).catch(function (err) {
			ayuda.textContent = err.message;
			ayuda.classList.add('codiwc-mal');
			boton.textContent = t.mandar;
		}).then(function () { boton.disabled = false; });
	});

	document.addEventListener('visibilitychange', function () {
		if (!document.hidden && !terminado) { clearTimeout(timer); revisar(); }
	});
	revisar();
}());
