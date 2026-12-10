/* Registra "Paga con CoDi" en el checkout de bloques sin paso de compilación. */
(function () {
	var reg = window.wc && window.wc.wcBlocksRegistry;
	var datos = window.wc && window.wc.wcSettings ? window.wc.wcSettings.getSetting('codiwc_data', {}) : {};
	if (!reg || !window.wp || !window.wp.element) { return; }
	var el = window.wp.element.createElement;
	var titulo = datos.title || 'Paga con CoDi';
	var Etiqueta = el('span', { style: { display: 'inline-flex', alignItems: 'center', gap: '8px', width: '100%' } },
		el('span', null, titulo),
		datos.icon ? el('img', { src: datos.icon, alt: '', height: 22, style: { marginLeft: 'auto', height: '22px', width: 'auto' } }) : null
	);
	var Contenido = function () {
		return el('div', null,
			datos.description ? el('p', { style: { margin: '0 0 6px' } }, datos.description) : null,
			datos.siguiente ? el('p', { style: { margin: 0, fontSize: '.9em', opacity: 0.75 } }, datos.siguiente) : null
		);
	};
	reg.registerPaymentMethod({
		name: 'codiwc',
		label: Etiqueta,
		ariaLabel: titulo,
		content: el(Contenido),
		edit: el(Contenido),
		canMakePayment: function () { return true; },
		supports: { features: datos.supports || ['products'] }
	});
}());
