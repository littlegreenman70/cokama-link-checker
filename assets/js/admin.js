(function ($) {
	'use strict';

	var cfg = window.iwielcAdmin || {};
	var running = false;
	var timer = null;

	function noticeEl() {
		return document.getElementById('iwielc-error');
	}

	function showError(message) {
		var el = noticeEl();
		if (!el) {
			return;
		}
		el.hidden = false;
		el.className = 'notice notice-error';
		el.innerHTML = '';
		var p = document.createElement('p');
		p.textContent = message;
		el.appendChild(p);
	}

	function hideError() {
		var el = noticeEl();
		if (!el) {
			return;
		}
		el.hidden = true;
		el.innerHTML = '';
	}

	function setBar(percent, label) {
		var bar = document.getElementById('iwielc-bar');
		var lab = document.getElementById('iwielc-progress-label');
		if (lab) {
			lab.textContent = label;
		}
		if (bar) {
			bar.setAttribute('aria-valuenow', String(percent));
			var span = bar.querySelector('span');
			if (span) {
				span.style.width = percent + '%';
			}
		}
	}

	function setButtons(state) {
		var start = document.getElementById('iwielc-start');
		var pause = document.getElementById('iwielc-pause');
		var resume = document.getElementById('iwielc-resume');
		if (!start) {
			return;
		}
		if ('running' === state) {
			start.disabled = true;
			pause.disabled = false;
			resume.disabled = true;
		} else if ('paused' === state) {
			start.disabled = true;
			pause.disabled = true;
			resume.disabled = false;
		} else {
			start.disabled = false;
			pause.disabled = true;
			resume.disabled = true;
		}
	}

	function failMessage(jqXHR, textStatus) {
		var strings = cfg.strings || {};
		if (jqXHR && (jqXHR.status === 403 || (jqXHR.responseText && jqXHR.responseText.indexOf('-1') !== -1))) {
			return strings.nonceFailed || strings.ajaxFailed;
		}
		if (jqXHR && jqXHR.status === 500) {
			return strings.server || strings.ajaxFailed;
		}
		if (textStatus === 'timeout') {
			return strings.timeout || strings.ajaxFailed;
		}
		if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
			return jqXHR.responseJSON.data.message;
		}
		return strings.ajaxFailed;
	}

	function post(action, extra) {
		var data = $.extend(
			{
				action: action,
				nonce: cfg.nonce
			},
			extra || {}
		);
		return $.ajax({
			url: cfg.ajaxUrl,
			method: 'POST',
			data: data,
			timeout: 30000
		});
	}

	function tick() {
		if (!running) {
			return;
		}
		post('iwielc_scan_tick')
			.done(function (res) {
				if (!res || !res.success) {
					running = false;
					setButtons('paused');
					showError((cfg.strings && cfg.strings.ajaxFailed) || '');
					return;
				}
				var d = res.data || {};
				var strings = cfg.strings || {};
				var label = strings.running;
				if (d.phase === 'extract_posts' || d.phase === 'extract_menus' || d.phase === 'prune') {
					label = strings.extracting;
				} else if (d.phase === 'check') {
					label = strings.checking;
				} else if (d.done) {
					label = strings.done;
				}
				setBar(d.percent || 0, label);
				if (d.done) {
					running = false;
					setButtons('idle');
					return;
				}
				timer = window.setTimeout(tick, cfg.pauseMs || 1000);
			})
			.fail(function (jqXHR, textStatus) {
				running = false;
				setButtons('paused');
				showError(failMessage(jqXHR, textStatus));
			});
	}

	$(function () {
		$('#iwielc-start').on('click', function () {
			hideError();
			running = true;
			setButtons('running');
			post('iwielc_scan_start')
				.done(function (res) {
					if (!res || !res.success) {
						running = false;
						setButtons('idle');
						showError((cfg.strings && cfg.strings.ajaxFailed) || '');
						return;
					}
					var d = res.data || {};
					setBar(d.percent || 0, (cfg.strings && cfg.strings.extracting) || '');
					timer = window.setTimeout(tick, cfg.pauseMs || 1000);
				})
				.fail(function (jqXHR, textStatus) {
					running = false;
					setButtons('paused');
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$('#iwielc-pause').on('click', function () {
			running = false;
			if (timer) {
				window.clearTimeout(timer);
			}
			post('iwielc_scan_pause');
			setButtons('paused');
			setBar(0, (cfg.strings && cfg.strings.paused) || '');
		});

		$('#iwielc-resume').on('click', function () {
			hideError();
			running = true;
			setButtons('running');
			post('iwielc_scan_resume')
				.done(function () {
					timer = window.setTimeout(tick, cfg.pauseMs || 1000);
				})
				.fail(function (jqXHR, textStatus) {
					running = false;
					setButtons('paused');
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$(document).on('click', '[data-iwielc-recheck]', function () {
			var id = $(this).data('iwielc-recheck');
			hideError();
			post('iwielc_recheck', { id: id })
				.done(function () {
					window.location.reload();
				})
				.fail(function (jqXHR, textStatus) {
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$(document).on('click', '[data-iwielc-ignore]', function () {
			post('iwielc_ignore', { id: $(this).data('iwielc-ignore'), ignore: 1 }).done(function () {
				window.location.reload();
			});
		});

		$(document).on('click', '[data-iwielc-unignore]', function () {
			post('iwielc_ignore', { id: $(this).data('iwielc-unignore'), ignore: 0 }).done(function () {
				window.location.reload();
			});
		});
	});
})(window.jQuery);
