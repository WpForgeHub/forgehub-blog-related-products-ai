(function () {
	'use strict';

	var cfg = typeof wpfhBrpAdmin !== 'undefined' ? wpfhBrpAdmin : {};
	var i18n = cfg.i18n || {};

	function postAjax(data) {
		var body = new URLSearchParams();
		Object.keys(data).forEach(function (k) {
			body.append(k, data[k]);
		});
		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (res) {
			return res.json();
		});
	}

	function escapeHtml(str) {
		var div = document.createElement('div');
		div.textContent = str == null ? '' : String(str);
		return div.innerHTML;
	}

	/* --- Manual Product Picker (Meta Box) --- */
	function addManualChip(id, label) {
		var list = document.getElementById('wpfh_brp_manual_list');
		if (!list || !id) {
			return;
		}
		if (list.querySelector('.wpfh-brp-chip[data-id="' + id + '"]')) {
			return;
		}
		var li = document.createElement('li');
		li.className = 'wpfh-brp-chip';
		li.setAttribute('data-id', id);
		li.innerHTML =
			'<input type="hidden" name="wpfh_brp_manual_products[]" value="' + escapeHtml(id) + '" />' +
			'<span class="wpfh-brp-chip-label">' + escapeHtml(label) + '</span>' +
			'<span class="wpfh-brp-chip-actions">' +
			'<button type="button" class="button-link wpfh-brp-move-up">' + escapeHtml(i18n.moveUp || 'Up') + '</button>' +
			'<button type="button" class="button-link wpfh-brp-move-down">' + escapeHtml(i18n.moveDown || 'Down') + '</button>' +
			'<button type="button" class="button-link wpfh-brp-remove">' + escapeHtml(i18n.remove || 'Remove') + '</button>' +
			'</span>';
		list.appendChild(li);
	}

	var filterInput = document.getElementById('wpfh_brp_product_filter');
	var productSelect = document.getElementById('wpfh_brp_product_select');
	if (filterInput && productSelect) {
		var allOptions = Array.prototype.slice.call(productSelect.options).map(function (o) {
			return { value: o.value, text: o.text };
		});
		filterInput.addEventListener('input', function () {
			var q = filterInput.value.trim().toLowerCase();
			productSelect.innerHTML = '';
			allOptions.forEach(function (opt, idx) {
				if (idx === 0 || opt.text.toLowerCase().indexOf(q) !== -1) {
					var el = document.createElement('option');
					el.value = opt.value;
					el.textContent = opt.text;
					productSelect.appendChild(el);
				}
			});
		});
	}

	var addBtn = document.getElementById('wpfh_brp_add_manual');
	if (addBtn && productSelect) {
		addBtn.addEventListener('click', function () {
			var val = productSelect.value;
			if (!val) {
				return;
			}
			var label = productSelect.options[productSelect.selectedIndex].text;
			addManualChip(val, label);
			productSelect.value = '';
		});
	}

	document.addEventListener('click', function (e) {
		var target = e.target;
		if (target.classList.contains('wpfh-brp-remove')) {
			var chip = target.closest('.wpfh-brp-chip');
			if (chip) {
				chip.remove();
			}
		} else if (target.classList.contains('wpfh-brp-move-up')) {
			var chipUp = target.closest('.wpfh-brp-chip');
			if (chipUp && chipUp.previousElementSibling) {
				chipUp.parentNode.insertBefore(chipUp, chipUp.previousElementSibling);
			}
		} else if (target.classList.contains('wpfh-brp-move-down')) {
			var chipDn = target.closest('.wpfh-brp-chip');
			if (chipDn && chipDn.nextElementSibling) {
				chipDn.parentNode.insertBefore(chipDn.nextElementSibling, chipDn);
			}
		} else if (target.classList.contains('wpfh-brp-promote-manual')) {
			addManualChip(target.getAttribute('data-id'), target.getAttribute('data-label'));
		}
	});

	/* --- Single-Post AI Match (Meta Box) --- */
	var runAiBtn = document.getElementById('wpfh_brp_run_ai');
	var clearAiBtn = document.getElementById('wpfh_brp_clear_ai');
	var aiStatus = document.getElementById('wpfh_brp_ai_status');
	var aiResults = document.getElementById('wpfh_brp_ai_results');

	if (runAiBtn && aiStatus && aiResults) {
		runAiBtn.addEventListener('click', function () {
			var postId = runAiBtn.getAttribute('data-post-id');
			runAiBtn.disabled = true;
			aiStatus.className = 'wpfh-brp-status';
			aiStatus.textContent = i18n.matching || 'Matching...';

			postAjax({
				action: 'wpfh_brp_match_single',
				nonce: cfg.nonce || '',
				post_id: postId
			})
				.then(function (res) {
					runAiBtn.disabled = false;
					if (!res || !res.success) {
						aiStatus.className = 'wpfh-brp-status wpfh-brp-status-err';
						aiStatus.textContent = (res && res.data && res.data.message) ? res.data.message : (i18n.netError || 'Error');
						return;
					}
					var matches = res.data.matches || [];
					if (!matches.length) {
						aiStatus.className = 'wpfh-brp-status wpfh-brp-status-ok';
						aiStatus.textContent = i18n.noMatches || 'No relevant products found.';
						aiResults.innerHTML = '';
						return;
					}
					aiStatus.className = 'wpfh-brp-status wpfh-brp-status-ok';
					aiStatus.textContent = 'Matched ' + matches.length + ' product(s).';
					var html = '<ul class="wpfh-brp-ai-list">';
					matches.forEach(function (m) {
						var lbl = m.title + ' (#' + m.id + ')';
						html +=
							'<li><strong>' + escapeHtml(m.title) + '</strong>' +
							(m.reason ? '<span class="wpfh-brp-ai-reason"> — ' + escapeHtml(m.reason) + '</span>' : '') +
							' <button type="button" class="button-link wpfh-brp-promote-manual" data-id="' + escapeHtml(m.id) + '" data-label="' + escapeHtml(lbl) + '">Pin to Manual</button></li>';
					});
					html += '</ul>';
					aiResults.innerHTML = html;
				})
				.catch(function () {
					runAiBtn.disabled = false;
					aiStatus.className = 'wpfh-brp-status wpfh-brp-status-err';
					aiStatus.textContent = i18n.netError || 'Network error.';
				});
		});
	}

	if (clearAiBtn && aiStatus && aiResults) {
		clearAiBtn.addEventListener('click', function () {
			var postId = clearAiBtn.getAttribute('data-post-id');
			clearAiBtn.disabled = true;
			aiStatus.textContent = i18n.clearing || 'Clearing...';

			postAjax({
				action: 'wpfh_brp_clear_ai',
				nonce: cfg.nonce || '',
				post_id: postId
			})
				.then(function (res) {
					clearAiBtn.disabled = false;
					aiStatus.className = 'wpfh-brp-status wpfh-brp-status-ok';
					aiStatus.textContent = (res && res.data && res.data.message) ? res.data.message : 'Cleared.';
					aiResults.innerHTML = '';
				})
				.catch(function () {
					clearAiBtn.disabled = false;
					aiStatus.className = 'wpfh-brp-status wpfh-brp-status-err';
					aiStatus.textContent = i18n.netError || 'Network error.';
				});
		});
	}

	/* --- Settings Page: Provider Model Switching & Connection Test --- */
	var provSelect = document.getElementById('wpfh_brp_ai_provider');
	var modelSelect = document.getElementById('wpfh_brp_ai_model');
	var customEndpointRow = document.getElementById('wpfh_brp_custom_endpoint_row');
	var keyLink = document.getElementById('wpfh_brp_key_link');

	if (provSelect && modelSelect && cfg.providers) {
		provSelect.addEventListener('change', function () {
			var p = cfg.providers[provSelect.value];
			if (!p) {
				return;
			}
			modelSelect.innerHTML = '';
			var models = p.models || {};
			Object.keys(models).forEach(function (id) {
				var opt = document.createElement('option');
				opt.value = id;
				opt.textContent = models[id];
				modelSelect.appendChild(opt);
			});
			if (customEndpointRow) {
				customEndpointRow.style.display = provSelect.value === 'custom' ? '' : 'none';
			}
			if (keyLink) {
				if (p.key_url) {
					keyLink.href = p.key_url;
					keyLink.style.display = '';
				} else {
					keyLink.style.display = 'none';
				}
			}
		});
	}

	var testBtn = document.getElementById('wpfh_brp_test_ai_btn');
	var testRes = document.getElementById('wpfh_brp_test_ai_result');
	if (testBtn && testRes) {
		testBtn.addEventListener('click', function () {
			testBtn.disabled = true;
			testRes.className = 'wpfh-brp-inline-status';
			testRes.textContent = i18n.testing || 'Testing...';

			postAjax({
				action: 'wpfh_brp_test_ai',
				nonce: cfg.nonce || '',
				provider: provSelect ? provSelect.value : 'gemini',
				api_key: (document.getElementById('wpfh_brp_ai_api_key') || {}).value || '',
				model: modelSelect ? modelSelect.value : '',
				custom_model: (document.getElementById('wpfh_brp_ai_custom_model') || {}).value || '',
				custom_endpoint: (document.getElementById('wpfh_brp_ai_custom_endpoint') || {}).value || ''
			})
				.then(function (res) {
					testBtn.disabled = false;
					if (res && res.success) {
						testRes.className = 'wpfh-brp-inline-status wpfh-brp-status-ok';
						testRes.textContent = res.data.message;
					} else {
						testRes.className = 'wpfh-brp-inline-status wpfh-brp-status-err';
						testRes.textContent = (res && res.data && res.data.message) ? res.data.message : 'Failed.';
					}
				})
				.catch(function () {
					testBtn.disabled = false;
					testRes.className = 'wpfh-brp-inline-status wpfh-brp-status-err';
					testRes.textContent = i18n.netError || 'Network error.';
				});
		});
	}

	/* --- Pro Bulk AI Matcher & Analytics Reset --- */
	var bulkStartBtn = document.getElementById('wpfh_brp_bulk_start');
	if (bulkStartBtn) {
		bulkStartBtn.addEventListener('click', function () {
			var overwrite = (document.getElementById('wpfh_brp_bulk_overwrite') || {}).checked ? 1 : 0;
			var progWrap = document.getElementById('wpfh_brp_bulk_progress');
			var fill = document.getElementById('wpfh_brp_progress_fill');
			var statusEl = document.getElementById('wpfh_brp_bulk_status');
			var logEl = document.getElementById('wpfh_brp_bulk_log');

			bulkStartBtn.disabled = true;
			progWrap.style.display = 'block';
			fill.style.width = '0%';
			logEl.innerHTML = '';
			statusEl.textContent = i18n.bulkRunning || 'Fetching posts...';

			postAjax({
				action: 'wpfh_brp_bulk_list',
				nonce: cfg.nonce || '',
				overwrite: overwrite
			}).then(function (res) {
				if (!res || !res.success) {
					bulkStartBtn.disabled = false;
					statusEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Error.';
					return;
				}
				var queue = res.data.posts || [];
				if (!queue.length) {
					bulkStartBtn.disabled = false;
					fill.style.width = '100%';
					statusEl.textContent = 'All eligible posts are already matched.';
					return;
				}
				var idx = 0;
				function nextItem() {
					if (idx >= queue.length) {
						bulkStartBtn.disabled = false;
						fill.style.width = '100%';
						statusEl.textContent = (i18n.bulkComplete || 'Complete.') + ' (' + queue.length + '/' + queue.length + ')';
						return;
					}
					var item = queue[idx];
					statusEl.textContent = 'Processing ' + (idx + 1) + ' / ' + queue.length + ': ' + item.title;
					postAjax({
						action: 'wpfh_brp_bulk_process_one',
						nonce: cfg.nonce || '',
						post_id: item.id,
						overwrite: overwrite
					}).then(function (r) {
						var li = document.createElement('li');
						if (r && r.success) {
							li.textContent = 'OK: ' + item.title + ' — ' + r.data.matched_count + ' matched';
						} else {
							li.textContent = 'ERR: ' + item.title + ' — ' + ((r && r.data && r.data.message) ? r.data.message : 'failed');
						}
						logEl.appendChild(li);
						idx++;
						fill.style.width = Math.round((idx / queue.length) * 100) + '%';
						nextItem();
					}).catch(function () {
						idx++;
						nextItem();
					});
				}
				nextItem();
			});
		});
	}

	var resetBtn = document.getElementById('wpfh_brp_reset_analytics');
	if (resetBtn) {
		resetBtn.addEventListener('click', function () {
			resetBtn.disabled = true;
			postAjax({
				action: 'wpfh_brp_reset_analytics',
				nonce: cfg.nonce || ''
			}).then(function () {
				window.location.reload();
			});
		});
	}
})();
