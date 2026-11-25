(function () {
	'use strict';

	if (typeof wpfhBrpFront === 'undefined' || !wpfhBrpFront.trackEnabled) {
		return;
	}

	document.addEventListener('click', function (e) {
		var link = e.target.closest ? e.target.closest('.wpfh-brp-link[data-wpfh-brp-pid]') : null;
		if (!link) {
			return;
		}
		var pid = link.getAttribute('data-wpfh-brp-pid');
		var postId = link.getAttribute('data-wpfh-brp-post');
		if (!pid || !postId) {
			return;
		}

		var body = new URLSearchParams();
		body.append('action', 'wpfh_brp_track_click');
		body.append('nonce', wpfhBrpFront.nonce || '');
		body.append('post_id', postId);
		body.append('product_id', pid);

		if (navigator.sendBeacon) {
			navigator.sendBeacon(wpfhBrpFront.ajaxUrl, body);
		} else if (window.fetch) {
			fetch(wpfhBrpFront.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: body,
				keepalive: true
			}).catch(function () {});
		}
	});
})();
