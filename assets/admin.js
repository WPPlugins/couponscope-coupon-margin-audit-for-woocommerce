jQuery(function ($) {
	const lines = document.getElementById('cs-lines');
	if (!lines) return;
	const add = document.getElementById('cs-add');
	const input = document.getElementById('cs-codes');
	const library = document.getElementById('cs-library');
	const form = lines.closest('form');
	const missing = form.querySelector('.cs-missing');
	lines.addEventListener('invalid', event => {
		if (!event.target.matches('select.select2-hidden-accessible')) return;
		event.preventDefault();
		missing.hidden = false;
		lines.querySelector('select:invalid + .select2 .select2-selection')?.focus();
	}, true);
	$(lines).on('change', 'select', () => {
		if (!lines.querySelector('select:invalid')) missing.hidden = true;
	});
	// Coupon pagination buttons precede the audit button in large stores.
	form.addEventListener('keydown', event => {
		if (event.key === 'Enter' && !event.isComposing && event.target.matches('input[type=text],input[type=number]')) {
			event.preventDefault();
			form.querySelector('[value="audit"]').click();
		}
	});
	let sequence = 0;
	function enhance(row) {
		const field = row.querySelector('.cs-picker');
		const label = field.previousElementSibling;
		label.id = 'cs-product-label-' + (++sequence);
		field.setAttribute('aria-labelledby', label.id);
		const picker = $(field).selectWoo({
			width: '100%',
			placeholder: field.dataset.placeholder,
			minimumInputLength: 0,
			language: {
				noResults: () => document.querySelector('.select2-container--open .select2-search__field')?.value.trim()
					? couponScopePicker.noMatch : couponScopePicker.empty
			},
			ajax: {
				data: params => ({
					action: 'couponscope_find_products',
					security: couponScopePicker.nonce,
					term: (params.term || '').trim()
				}),
				transport: (params, success, failure) => {
					if (!params.data.term) {
						success(couponScopePicker.products);
						return {abort() {}};
					}
					let request;
					const timer = setTimeout(() => {
						request = $.getJSON(window.ajaxurl, params.data).done(success).fail((xhr, status) => {
							if (status !== 'abort') failure(xhr);
						});
					}, 200);
					return {abort() { clearTimeout(timer); request?.abort(); }};
				},
				processResults: products => ({results: products})
			}
		});
		const control = row.querySelector('.select2-selection');
		const value = control.querySelector('.select2-selection__rendered');
		control.setAttribute('aria-labelledby', label.id + ' ' + value.id);
		label.addEventListener('click', () => picker.selectWoo('open'));
	}
	lines.querySelectorAll('.cs-row').forEach(enhance);
	const refresh = () => {
		if (!lines.querySelector('select:invalid')) missing.hidden = true;
		add.disabled = lines.children.length >= 20;
		lines.querySelectorAll('.cs-remove').forEach(button => {
			button.disabled = lines.children.length === 1;
		});
	};
	add.addEventListener('click', () => {
		lines.append(document.getElementById('cs-template').content.cloneNode(true));
		enhance(lines.lastElementChild);
		refresh();
		lines.lastElementChild.querySelector('.select2-selection,select:not(.select2-hidden-accessible)')?.focus();
	});
	lines.addEventListener('click', event => {
		if (event.target.matches('.cs-remove') && lines.children.length > 1) {
			const row = event.target.closest('.cs-row');
			$(row.querySelector('.cs-picker')).selectWoo('destroy');
			row.remove();
			refresh();
			add.focus();
		}
	});
	document.querySelectorAll('.couponscope .cs-code').forEach(button => {
		button.addEventListener('click', () => {
			const codes = input.value.split(',').map(code => code.trim()).filter(Boolean);
			if (!codes.includes(button.textContent)) codes.push(button.textContent);
			input.value = codes.join(', ');
			library.open = false;
			input.focus();
		});
	});
	refresh();
});
