/* Portada de Carpintería Nogal: escenas ligadas al scroll con Motion (motion.dev, MIT, archivo local).
   Solo transform y opacity. Con movimiento reducido no hay sticky largo ni parallax: solo fundidos. */
(function () {
	var M = window.Motion;
	var quieto = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	var $ = function (s, r) { return (r || document).querySelector(s); };
	var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

	var historia = $('.nogal-historia');
	var riel = historia && $('.nogal-historia__riel i', historia);
	function capitulo(p) {
		var c = p < 1 / 3 ? 0 : p < 2 / 3 ? 1 : 2;
		if (historia.getAttribute('data-capitulo') !== String(c)) historia.setAttribute('data-capitulo', c);
	}

	if (quieto) {
		if (historia) historia.setAttribute('data-capitulo', '0');
		return;
	}

	if (!M || !M.scroll) {
		/* Respaldo sin Motion: el capítulo según la posición, sin parallax */
		if (historia) window.addEventListener('scroll', function () {
			var r = historia.getBoundingClientRect();
			capitulo(Math.min(1, Math.max(0, -r.top / Math.max(1, r.height - innerHeight))));
		}, { passive: true });
		return;
	}

	/* Ruta viva: solo aquí se ocultan los bloques que aparecen al entrar en pantalla */
	document.documentElement.classList.add('nogal-anima');
	$$('.nogal-revela').forEach(function (el) {
		M.inView(el, function () { el.classList.add('is-visible'); }, { amount: 0.2 });
		el.addEventListener('focusin', function () { el.classList.add('is-visible'); });
	});

	/* will-change solo mientras la escena está en pantalla */
	function mientrasSeVe(seccion, els) {
		M.inView(seccion, function () {
			els.forEach(function (e) { e.style.willChange = 'transform'; });
			return function () { els.forEach(function (e) { e.style.willChange = ''; }); };
		}, { margin: '20% 0px' });
	}

	/* 1 · Hero: la mesa se encoge y sube; los títulos se abren hacia los lados */
	var heroe = $('.nogal-heroe');
	if (heroe) {
		var mesa = $('.nogal-heroe__foto', heroe), t1 = $('.nogal-heroe__t1', heroe), t2 = $('.nogal-heroe__t2', heroe), lado = $('.nogal-heroe__lado', heroe);
		mientrasSeVe(heroe, [mesa, t1, t2]);
		M.scroll(function (p) {
			mesa.style.transform = 'translateY(' + (-10 * p).toFixed(2) + '%) scale(' + (1 - 0.2 * p).toFixed(4) + ')';
			var x = window.innerWidth > 781 ? 14 : 8;
			t1.style.transform = 'translateX(' + (-x * p).toFixed(2) + 'vw)';
			t2.style.transform = 'translateX(' + (x * p).toFixed(2) + 'vw)';
			lado.style.opacity = (1 - Math.min(1, p * 1.8)).toFixed(3);
		}, { target: heroe, offset: ['start start', 'end end'] });
	}

	/* 2 · Historia fija: riel que se llena y capítulos 01 → 02 → 03 */
	if (historia) {
		M.scroll(function (p) {
			riel.style.setProperty('--riel', p.toFixed(4));
			capitulo(p);
		}, { target: historia, offset: ['start start', 'end end'] });
	}

	/* 3 · Franja: dos renglones en sentidos opuestos según el scroll */
	var franja = $('.nogal-franja');
	if (franja) {
		var f1 = $('.nogal-franja__fila--1 span', franja), f2 = $('.nogal-franja__fila--2 span', franja);
		mientrasSeVe(franja, [f1, f2]);
		M.scroll(function (p) {
			f1.style.transform = 'translateX(' + (-28 * p).toFixed(2) + '%)';
			f2.style.transform = 'translateX(' + (-40 + 28 * p).toFixed(2) + '%)';
		}, { target: franja, offset: ['start end', 'end start'] });
	}

	/* 5 · Cierre: la foto inclinada se endereza */
	var cierre = $('.nogal-cierre__foto');
	if (cierre) {
		M.scroll(function (p) {
			cierre.style.transform = 'rotate(' + (6 * (1 - p)).toFixed(2) + 'deg) translateY(' + (30 * (1 - p)).toFixed(1) + 'px)';
		}, { target: cierre, offset: ['start end', 'center center'] });
	}
})();
