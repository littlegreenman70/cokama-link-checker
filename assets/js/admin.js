(function ($) {
	'use strict';

	var cfg = window.cokama_lcAdmin || {};
	var running = false;
	var timer = null;
	var lastPercent = 0;

	function noticeEl() {
		return document.getElementById('cokama-lc-error');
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
		lastPercent = percent;
		var bar = document.getElementById('cokama-lc-bar');
		var lab = document.getElementById('cokama-lc-progress-label');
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
		var start = document.getElementById('cokama-lc-start');
		var pause = document.getElementById('cokama-lc-pause');
		var resume = document.getElementById('cokama-lc-resume');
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

	function isExpiredSession(jqXHR) {
		if (!jqXHR) {
			return false;
		}
		if (jqXHR.status === 403) {
			return true;
		}
		return typeof jqXHR.responseText === 'string' && jqXHR.responseText.trim() === '-1';
	}

	function failMessage(jqXHR, textStatus) {
		var strings = cfg.strings || {};
		if (isExpiredSession(jqXHR)) {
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

	function phaseLabel(d) {
		var strings = cfg.strings || {};
		if (d.phase === 'extract_posts' || d.phase === 'extract_menus' || d.phase === 'prune') {
			return strings.extracting;
		}
		if (d.phase === 'check') {
			return strings.checking;
		}
		if (d.done) {
			return strings.done;
		}
		return strings.running;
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

	function handleTick(d) {
		var strings = cfg.strings || {};
		if (d.busy) {
			setBar(d.percent || lastPercent, strings.busy || strings.running);
			timer = window.setTimeout(tick, cfg.pauseMs || 1000);
			return;
		}
		if (d.paused) {
			running = false;
			setButtons('paused');
			setBar(d.percent || lastPercent, strings.paused);
			return;
		}
		setBar(d.percent || 0, phaseLabel(d));
		if (d.done) {
			running = false;
			setButtons('idle');
			return;
		}
		timer = window.setTimeout(tick, cfg.pauseMs || 1000);
	}

	function tick() {
		if (!running) {
			return;
		}
		post('cokama_lc_scan_tick')
			.done(function (res) {
				if (!res || !res.success) {
					running = false;
					setButtons('paused');
					showError((cfg.strings && cfg.strings.ajaxFailed) || '');
					return;
				}
				handleTick(res.data || {});
			})
			.fail(function (jqXHR, textStatus) {
				running = false;
				setButtons('paused');
				showError(failMessage(jqXHR, textStatus));
			});
	}

	$(function () {
		var initial = cfg.initial || {};
		if (initial.phase && initial.phase !== 'done') {
			setBar(initial.percent || 0, initial.paused ? (cfg.strings && cfg.strings.paused) || '' : phaseLabel(initial));
			if (initial.paused) {
				setButtons('paused');
			} else {
				running = true;
				setButtons('running');
				timer = window.setTimeout(tick, cfg.pauseMs || 1000);
			}
		}

		$('#cokama-lc-start').on('click', function () {
			hideError();
			running = true;
			setButtons('running');
			post('cokama_lc_scan_start')
				.done(function (res) {
					if (!res || !res.success) {
						running = false;
						setButtons('idle');
						showError((cfg.strings && cfg.strings.ajaxFailed) || '');
						return;
					}
					handleTick(res.data || {});
				})
				.fail(function (jqXHR, textStatus) {
					running = false;
					setButtons('paused');
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$('#cokama-lc-pause').on('click', function () {
			running = false;
			if (timer) {
				window.clearTimeout(timer);
			}
			post('cokama_lc_scan_pause');
			setButtons('paused');
			setBar(lastPercent, (cfg.strings && cfg.strings.paused) || '');
		});

		$('#cokama-lc-resume').on('click', function () {
			hideError();
			running = true;
			setButtons('running');
			post('cokama_lc_scan_resume')
				.done(function (res) {
					if (res && res.success) {
						handleTick(res.data || {});
						return;
					}
					timer = window.setTimeout(tick, cfg.pauseMs || 1000);
				})
				.fail(function (jqXHR, textStatus) {
					running = false;
					setButtons('paused');
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$(document).on('click', '[data-cokama-lc-recheck]', function () {
			var id = $(this).data('cokama-lc-recheck');
			hideError();
			post('cokama_lc_recheck', { id: id })
				.done(function () {
					window.location.reload();
				})
				.fail(function (jqXHR, textStatus) {
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$(document).on('click', '[data-cokama-lc-ignore]', function () {
			hideError();
			post('cokama_lc_ignore', { id: $(this).data('cokama-lc-ignore'), ignore: 1 })
				.done(function () {
					window.location.reload();
				})
				.fail(function (jqXHR, textStatus) {
					showError(failMessage(jqXHR, textStatus) || (cfg.strings && cfg.strings.ignoreFailed) || '');
				});
		});

		$(document).on('click', '[data-cokama-lc-unignore]', function () {
			hideError();
			post('cokama_lc_ignore', { id: $(this).data('cokama-lc-unignore'), ignore: 0 })
				.done(function () {
					window.location.reload();
				})
				.fail(function (jqXHR, textStatus) {
					showError(failMessage(jqXHR, textStatus) || (cfg.strings && cfg.strings.ignoreFailed) || '');
				});
		});
	});
})(window.jQuery);
