(function ($) {
	'use strict';

	var statusTimer = null;
	var kickTimer = null;
	var bulkTimer = null;

	function apiKeyForTest() {
		var val = $('#bgremove_api_key_field').val() || '';
		var masked = (bgremoveAdmin && bgremoveAdmin.maskedApiKey) ? bgremoveAdmin.maskedApiKey : '';
		if (!val || (masked && val === masked)) {
			return '';
		}
		return val;
	}

	function metaboxNoticeHost() {
		var $box = $('.bgremove-metabox');
		if (!$box.length) {
			return $();
		}
		var $host = $box.children('.bgremove-metabox-notices').first();
		if (!$host.length) {
			$host = $('<div class="bgremove-metabox-notices" aria-live="polite" />').prependTo($box);
		}
		return $host;
	}

	function showMetaboxNotice(type, message) {
		var $host = metaboxNoticeHost();
		if (!$host.length) {
			return;
		}
		var cls = type === 'error' ? 'notice notice-error inline' : 'notice notice-success inline';
		$host.empty().append(
			$('<div />').attr('class', cls).append($('<p />').text(message || ''))
		);
	}

	function messageFromResp(resp, fallback) {
		if (resp && resp.data && resp.data.message) {
			return resp.data.message;
		}
		return fallback || 'OK';
	}

	function setRowStatus($row, label) {
		if ($row && $row.length) {
			$row.find('.bgremove-status').first().text(label);
		}
	}

	function kickQueue() {
		if (typeof bgremoveAdmin === 'undefined') {
			return;
		}
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_run_queue',
			nonce: bgremoveAdmin.nonce
		});
	}

	function startKickLoop() {
		if (kickTimer) {
			return;
		}
		kickQueue();
		kickTimer = window.setInterval(kickQueue, (bgremoveAdmin && bgremoveAdmin.kickInterval) || 4000);
	}

	function updateRowFromItem($row, item) {
		if (!$row.length || !item) {
			return;
		}
		$row.find('.bgremove-status').text(item.label || item.status || '');
		var $err = $row.find('.bgremove-error-wrap');
		if (item.error) {
			$err.html('<br /><span class="bgremove-error"></span>').find('.bgremove-error').text(item.error);
		} else {
			$err.empty();
		}
		if (item.after_url) {
			var $after = $row.find('.bgremove-thumb-after');
			var $img = $after.find('img');
			if ($img.length) {
				$img.attr('src', item.after_url);
			} else {
				$after.html($('<img />').attr({ src: item.after_url, alt: '', width: 64, height: 64 }));
			}
		}
	}

	function pollProductStatus() {
		if (typeof bgremoveAdmin === 'undefined' || !bgremoveAdmin.productId || !bgremoveAdmin.restUrl) {
			return;
		}
		$.ajax({
			url: bgremoveAdmin.restUrl + 'status',
			method: 'GET',
			data: { product_id: bgremoveAdmin.productId },
			beforeSend: function (xhr) {
				if (bgremoveAdmin.restNonce) {
					xhr.setRequestHeader('X-WP-Nonce', bgremoveAdmin.restNonce);
				}
			}
		}).done(function (data) {
			if (!data || !data.items) {
				return;
			}
			data.items.forEach(function (item) {
				var $row = $('.bgremove-image-row[data-attachment="' + item.attachment_id + '"]');
				updateRowFromItem($row, item);
			});
		});
	}

	function startStatusPoll() {
		if (!$('.bgremove-metabox').length) {
			return;
		}
		startKickLoop();
		pollProductStatus();
		if (statusTimer) {
			return;
		}
		statusTimer = window.setInterval(pollProductStatus, (bgremoveAdmin && bgremoveAdmin.pollInterval) || 2000);
	}

	function testConnection() {
		var $btn = $('#bgremove-test-connection');
		var $out = $('#bgremove-test-result');
		if (!$btn.length || typeof bgremoveAdmin === 'undefined') {
			return;
		}
		$out.removeClass('is-ok is-error').text(bgremoveAdmin.i18n.testing);
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_test_connection',
			nonce: bgremoveAdmin.nonce,
			api_key: apiKeyForTest(),
			base_url: $('#bgremove_api_base_url').val() || ''
		})
			.done(function (resp) {
				if (resp && resp.success) {
					$out.addClass('is-ok').text(
						bgremoveAdmin.i18n.ok + ' ' + resp.data.balance +
						(resp.data.email ? ' (' + resp.data.email + ')' : '')
					);
				} else {
					var msg = (resp && resp.data && resp.data.message) ? resp.data.message : bgremoveAdmin.i18n.fail;
					$out.addClass('is-error').text(msg);
				}
			})
			.fail(function () {
				$out.addClass('is-error').text(bgremoveAdmin.i18n.fail);
			});
	}

	function syncConnectButton() {
		var $btn = $('#bgremove-connect');
		var $consent = $('#bgremove_connect_consent');
		if (!$btn.length) {
			return;
		}
		$btn.prop('disabled', !$consent.is(':checked'));
	}

	function connectAccount() {
		var $btn = $('#bgremove-connect');
		var $out = $('#bgremove-connect-result');
		var $hint = $('#bgremove-connect-manual-hint');
		if (!$btn.length || typeof bgremoveAdmin === 'undefined') {
			return;
		}
		if (!$('#bgremove_connect_consent').is(':checked')) {
			$out.removeClass('is-ok').addClass('is-error').text(
				(bgremoveAdmin.i18n && bgremoveAdmin.i18n.consentRequired) || 'Consent required'
			);
			return;
		}
		$hint.prop('hidden', true);
		$btn.prop('disabled', true);
		$out.removeClass('is-ok is-error').text(
			(bgremoveAdmin.i18n && bgremoveAdmin.i18n.connecting) || 'Connecting…'
		);
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_connect_account',
			nonce: bgremoveAdmin.nonce,
			consent: '1'
		})
			.done(function (resp) {
				if (resp && resp.success) {
					$out.addClass('is-ok').text(
						(resp.data && resp.data.message) ? resp.data.message : (bgremoveAdmin.i18n.ok || 'OK')
					);
					if (resp.data && resp.data.masked_key) {
						bgremoveAdmin.maskedApiKey = resp.data.masked_key;
						$('#bgremove_api_key_field').val(resp.data.masked_key);
					}
					bgremoveAdmin.hasApiKey = true;
					window.setTimeout(function () {
						window.location.reload();
					}, 600);
				} else {
					var msg = (resp && resp.data && resp.data.message)
						? resp.data.message
						: ((bgremoveAdmin.i18n && bgremoveAdmin.i18n.connectFail) || 'Connect failed');
					$out.addClass('is-error').text(msg);
					if (resp && resp.data && resp.data.manual_key_required) {
						$hint.prop('hidden', false);
						if (resp.data.signup_url) {
							$hint.find('a').attr('href', resp.data.signup_url);
						}
					}
					syncConnectButton();
				}
			})
			.fail(function () {
				$out.addClass('is-error').text(
					(bgremoveAdmin.i18n && bgremoveAdmin.i18n.connectFail) || 'Connect failed'
				);
				syncConnectButton();
			});
	}

	function disconnectAccount() {
		if (typeof bgremoveAdmin === 'undefined') {
			return;
		}
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_disconnect_account',
			nonce: bgremoveAdmin.nonce
		}).done(function () {
			window.location.reload();
		});
	}

	function testCallback() {
		var $btn = $('#bgremove-test-callback');
		var $out = $('#bgremove-callback-result');
		if (!$btn.length || typeof bgremoveAdmin === 'undefined') {
			return;
		}
		$out.removeClass('is-ok is-error').text(bgremoveAdmin.i18n.testingCallback || 'Testing…');
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_test_callback',
			nonce: bgremoveAdmin.nonce
		})
			.done(function (resp) {
				if (resp && resp.success) {
					bgremoveAdmin.callbackHealthy = true;
					$out.addClass('is-ok').text(
						(resp.data && resp.data.message) ? resp.data.message : (bgremoveAdmin.i18n.callbackOk || 'OK')
					);
				} else {
					bgremoveAdmin.callbackHealthy = false;
					var msg = (resp && resp.data && resp.data.message) ? resp.data.message : (bgremoveAdmin.i18n.callbackFail || 'Failed');
					$out.addClass('is-error').text((bgremoveAdmin.i18n.callbackFail || 'Callback failed:') + ' ' + msg);
				}
			})
			.fail(function () {
				bgremoveAdmin.callbackHealthy = false;
				$out.addClass('is-error').text(bgremoveAdmin.i18n.callbackFail || 'Callback failed');
			});
	}

	function removeSingle(e) {
		e.preventDefault();
		var $btn = $(this);
		var $row = $btn.closest('.bgremove-image-row');
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_remove_single',
			nonce: bgremoveAdmin.nonce,
			attachment_id: $btn.data('attachment'),
			product_id: $btn.data('product'),
			slot: $btn.data('slot') || 'featured',
			index: $btn.data('index') || 0,
			variation_id: $btn.data('variation') || 0
		}).done(function (resp) {
			var ok = !!(resp && resp.success);
			showMetaboxNotice(ok ? 'success' : 'error', messageFromResp(resp));
			if (ok) {
				setRowStatus($row, (bgremoveAdmin.i18n && bgremoveAdmin.i18n.queued) ? bgremoveAdmin.i18n.queued : 'Queued');
				startStatusPoll();
			}
		}).fail(function () {
			showMetaboxNotice('error', (bgremoveAdmin.i18n && bgremoveAdmin.i18n.fail) ? bgremoveAdmin.i18n.fail : 'Error');
		});
	}

	function useAsProductImage(e) {
		e.preventDefault();
		var $btn = $(this);
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_use_as_product_image',
			nonce: bgremoveAdmin.nonce,
			product_id: $btn.data('product'),
			result_id: $btn.data('result')
		}).done(function (resp) {
			var ok = !!(resp && resp.success);
			showMetaboxNotice(ok ? 'success' : 'error', messageFromResp(resp));
		}).fail(function () {
			showMetaboxNotice('error', (bgremoveAdmin.i18n && bgremoveAdmin.i18n.fail) ? bgremoveAdmin.i18n.fail : 'Error');
		});
	}

	function processNow(e) {
		e.preventDefault();
		var $btn = $(this);
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_process_now',
			nonce: bgremoveAdmin.nonce,
			product_id: $btn.data('product')
		}).done(function (resp) {
			var ok = !!(resp && resp.success);
			showMetaboxNotice(ok ? 'success' : 'error', messageFromResp(resp));
			if (ok) {
				$('.bgremove-image-row .bgremove-status').text(
					(bgremoveAdmin.i18n && bgremoveAdmin.i18n.queued) ? bgremoveAdmin.i18n.queued : 'Queued'
				);
				startStatusPoll();
			}
		}).fail(function () {
			showMetaboxNotice('error', (bgremoveAdmin.i18n && bgremoveAdmin.i18n.fail) ? bgremoveAdmin.i18n.fail : 'Error');
		});
	}

	function reprocess(e) {
		e.preventDefault();
		var $btn = $(this);
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_reprocess',
			nonce: bgremoveAdmin.nonce,
			product_id: $btn.data('product')
		}).done(function (resp) {
			var ok = !!(resp && resp.success);
			showMetaboxNotice(ok ? 'success' : 'error', messageFromResp(resp));
			if (ok) {
				$('.bgremove-image-row .bgremove-status').text(
					(bgremoveAdmin.i18n && bgremoveAdmin.i18n.queued) ? bgremoveAdmin.i18n.queued : 'Queued'
				);
				startStatusPoll();
			}
		}).fail(function () {
			showMetaboxNotice('error', (bgremoveAdmin.i18n && bgremoveAdmin.i18n.fail) ? bgremoveAdmin.i18n.fail : 'Error');
		});
	}

	function restoreOriginal(e) {
		e.preventDefault();
		var $btn = $(this);
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_restore_original',
			nonce: bgremoveAdmin.nonce,
			product_id: $btn.data('product'),
			attachment_id: $btn.data('attachment')
		}).done(function (resp) {
			var ok = !!(resp && resp.success);
			showMetaboxNotice(ok ? 'success' : 'error', messageFromResp(resp));
			if (ok) {
				pollProductStatus();
			}
		}).fail(function () {
			showMetaboxNotice('error', (bgremoveAdmin.i18n && bgremoveAdmin.i18n.fail) ? bgremoveAdmin.i18n.fail : 'Error');
		});
	}

	function toggleBgRows() {
		var bg = $('#bgremove_background').val() || $('select[name="bgremove_background"]').val() ||
			$('.bgremove-override-fields .bgremove-bg-select').val();
		$('.bgremove-row-bg-color').toggle(bg === 'color' || bg === 'custom');
		$('.bgremove-row-bg-image').toggle(bg === 'image');
		$('.bgremove-row-bg-image-meta').toggle(bg === 'image');
		$('.bgremove-row-bg-stock').toggle(bg === 'stock');
	}

	function openStockModal() {
		var $modal = $('#bgremove-stock-modal');
		if (!$modal.length) return;
		$modal.prop('hidden', false);
		loadStockGrid();
	}

	function closeStockModal() {
		$('#bgremove-stock-modal').prop('hidden', true);
	}

	function loadStockGrid() {
		var $status = $('#bgremove-stock-status');
		var $grid = $('#bgremove-stock-grid');
		var cat = $('#bgremove-stock-category').val() || '';
		var q = $('#bgremove-stock-search').val() || '';
		$status.text('Loading…');
		$grid.empty();
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_list_stock',
			nonce: bgremoveAdmin.nonce,
			category: cat,
			q: q
		}).done(function (resp) {
			if (!(resp && resp.success && resp.data)) {
				$status.text((resp && resp.data && resp.data.message) || 'Could not load stock list.');
				return;
			}
			var data = resp.data;
			$status.text('');
			var cats = data.categories || [];
			var $sel = $('#bgremove-stock-category');
			if ($sel.children().length <= 1) {
				cats.forEach(function (c) {
					$sel.append($('<option/>').val(c.id).text(c.label));
				});
				if (cat) $sel.val(cat);
			}
			(data.results || []).forEach(function (item) {
				var $btn = $('<button type="button" class="bgremove-stock-tile"/>');
				$btn.append($('<img/>').attr('src', item.thumb_url || item.file_url).attr('alt', item.title || item.slug));
				$btn.append($('<span/>').text(item.title || item.slug));
				$btn.on('click', function () {
					$('#bgremove_bg_stock').val(item.slug);
					$('#bgremove-bg-stock-label').text(item.slug);
					closeStockModal();
					drawPreview();
				});
				$grid.append($btn);
			});
			if (!(data.results || []).length) {
				$status.text('No backgrounds found.');
			}
		}).fail(function () {
			$status.text('Could not load stock list. Check the API key.');
		});
	}

	function initColorPickers() {
		if ($.fn.wpColorPicker) {
			$('.bgremove-color-picker').wpColorPicker({
				change: function () {
					window.setTimeout(drawPreview, 50);
				},
				clear: function () {
					window.setTimeout(drawPreview, 50);
				}
			});
		}
	}

	function bindMediaPicker(pickSel, clearSel, idSel, previewSel) {
		var frame;
		$(pickSel).on('click', function (e) {
			e.preventDefault();
			if (frame) {
				frame.open();
				return;
			}
			frame = wp.media({
				title: bgremoveAdmin.i18n.selectImage,
				button: { text: bgremoveAdmin.i18n.useImage },
				multiple: false
			});
			frame.on('select', function () {
				var att = frame.state().get('selection').first().toJSON();
				$(idSel).val(att.id);
				$(previewSel).html(
					att.sizes && att.sizes.thumbnail
						? '<img src="' + att.sizes.thumbnail.url + '" alt="" />'
						: '<img src="' + att.url + '" alt="" />'
				);
				drawPreview();
			});
			frame.open();
		});
		$(clearSel).on('click', function (e) {
			e.preventDefault();
			$(idSel).val('0');
			$(previewSel).empty();
			drawPreview();
		});
	}

	function initMediaPicker() {
		bindMediaPicker('#bgremove-pick-bg-image', '#bgremove-clear-bg-image', '#bgremove_bg_image_id', '#bgremove-bg-image-preview');
		bindMediaPicker('#bgremove-meta-pick-bg-image', '#bgremove-meta-clear-bg-image', '#bgremove_meta_bg_image_id', '#bgremove-meta-bg-image-preview');
		bindMediaPicker('#bgremove-pick-wm-image', '#bgremove-clear-wm-image', '#bgremove_wm_image_id', '#bgremove-wm-image-preview');
		bindMediaPicker('#bgremove-meta-pick-wm-image', '#bgremove-meta-clear-wm-image', '#bgremove_meta_wm_image_id', '#bgremove-meta-wm-image-preview');
	}

	function wmPanel($root) {
		return $root && $root.length ? $root : $('#bgremove-watermark-panel, .bgremove-watermark-panel').first();
	}

	function readWmFromPanel($panel) {
		$panel = wmPanel($panel);
		if (!$panel.length) {
			return { mode: 'none' };
		}
		var mode = $panel.find('.bgremove-wm-mode:checked').val() || 'none';
		var kind = $panel.find('.bgremove-wm-kind').val() || 'text';
		var opacity = parseInt($panel.find('.bgremove-wm-opacity').val(), 10);
		var scale = parseInt($panel.find('.bgremove-wm-scale').val(), 10);
		var margin = parseInt($panel.find('.bgremove-wm-margin').val(), 10);
		var rotation = parseInt($panel.find('.bgremove-wm-rotation').val(), 10);
		var tileSpacing = parseInt($panel.find('.bgremove-wm-tile-spacing').val(), 10);
		var tileAngle = parseInt($panel.find('.bgremove-wm-tile-angle').val(), 10);
		return {
			mode: mode,
			preset: $panel.find('.bgremove-wm-preset').val() || 'default',
			kind: kind,
			text: $panel.find('.bgremove-wm-text').val() || '',
			font: $panel.find('.bgremove-wm-font').val() || 'jakarta_bold',
			color: $panel.find('.bgremove-wm-color').val() || '#ffffff',
			imageUrl: $panel.find('.bgremove-wm-image-preview img').attr('src') || '',
			opacity: isNaN(opacity) ? 60 : opacity,
			scale: isNaN(scale) ? 18 : scale,
			position: $panel.find('.bgremove-wm-position:checked').val() || 'br',
			margin: isNaN(margin) ? 3 : margin,
			rotation: isNaN(rotation) ? 0 : rotation,
			tile: $panel.find('.bgremove-wm-tile').is(':checked'),
			tileSpacing: isNaN(tileSpacing) ? 50 : tileSpacing,
			tileAngle: isNaN(tileAngle) ? -30 : tileAngle,
			overridePlacement: $panel.find('.bgremove-wm-override-placement').is(':checked')
		};
	}

	function panelHasDefaultWatermark($panel) {
		$panel = wmPanel($panel);
		var flag = $panel.attr('data-has-default-watermark');
		if (flag === '1') {
			return true;
		}
		if (flag === '0') {
			return false;
		}
		var $def = $panel.find('.bgremove-wm-preset option[value="default"]');
		return !($def.length && $def.is(':disabled'));
	}

	function toggleWmUi($panel) {
		$panel = wmPanel($panel);
		if (!$panel.length) {
			return;
		}
		var mode = $panel.find('.bgremove-wm-mode:checked').val() || 'none';
		var kind = $panel.find('.bgremove-wm-kind').val() || 'text';
		var override = $panel.find('.bgremove-wm-override-placement').is(':checked');
		var hasDefault = panelHasDefaultWatermark($panel);
		var preset = $panel.find('.bgremove-wm-preset').val() || 'default';
		$panel.find('.bgremove-wm-preset-block').toggle(mode === 'preset');
		$panel.find('.bgremove-wm-custom-block').toggle(mode === 'custom');
		$panel.find('.bgremove-wm-text-fields').toggle(kind !== 'image');
		$panel.find('.bgremove-wm-image-fields').toggle(kind === 'image');
		var showPlacement = mode === 'custom' || (mode === 'preset' && override);
		// Preset without override still shows placement block but fields are read-only via preset summary;
		// custom/override expose editable controls.
		$panel.find('.bgremove-wm-placement').toggle(mode === 'custom' || mode === 'preset');
		$panel.find('.bgremove-wm-placement-fields').toggle(showPlacement || mode === 'custom');
		if (mode === 'preset' && !override) {
			$panel.find('.bgremove-wm-placement-fields').hide();
		}
		if (mode === 'preset') {
			updatePresetReadonly($panel);
		}
		$panel.find('.bgremove-wm-preset option[value="default"]').prop('disabled', !hasDefault);
		$panel.find('.bgremove-wm-default-warning').toggle(mode === 'preset' && !hasDefault && preset === 'default');
		$panel.find('.bgremove-wm-pos-cell').each(function () {
			var $cell = $(this);
			$cell.toggleClass('is-selected', $cell.find('input').is(':checked'));
		});
	}

	function updatePresetReadonly($panel) {
		$panel = wmPanel($panel);
		var $sel = $panel.find('.bgremove-wm-preset');
		var $opt = $sel.find('option:selected');
		var $out = $panel.find('#bgremove-wm-preset-readonly, .bgremove-wm-preset-readonly');
		if (!$out.length) {
			return;
		}
		if ($sel.val() === 'default' && !$opt.data('opacity')) {
			if ($opt.is(':disabled') || panelHasDefaultWatermark($panel) === false) {
				$out.text('No account default watermark on your bgready account.');
			} else {
				$out.text('Account default watermark (settings loaded from bgready).');
			}
			return;
		}
		var parts = [];
		if ($opt.data('kind')) {
			parts.push('Type: ' + $opt.data('kind'));
		}
		if ($opt.data('text')) {
			parts.push('Text: ' + $opt.data('text'));
		}
		parts.push('Opacity ' + ($opt.data('opacity') || 60) + '%');
		parts.push('Size ' + ($opt.data('scale') || 18) + '%');
		parts.push('Pos ' + ($opt.data('position') || 'br'));
		parts.push('Margin ' + ($opt.data('margin') || 3) + '%');
		if (String($opt.data('tile')) === '1') {
			parts.push('Tiled');
		}
		$out.text(parts.join(' · '));
	}

	function readSettingsFromForm() {
		var bg = $('#bgremove_background').val() || 'transparent';
		var color = $('#bgremove_custom_hex').val() || '#ffffff';
		var canvas = $('#bgremove_canvas').val() || 'original';
		var fit = $('#bgremove_fit').is(':checked');
		var margin = parseInt($('#bgremove_margin').val(), 10);
		if (isNaN(margin)) {
			margin = 8;
		}
		var shadow = $('#bgremove_shadow').val() || 'none';
		var strength = parseInt($('#bgremove_shadow_strength').val(), 10);
		if (isNaN(strength)) {
			strength = 40;
		}
		var output = $('#bgremove_output').val() || 'preview';
		var sizePx = parseInt($('#bgremove_size_px').val(), 10);
		if (isNaN(sizePx)) {
			sizePx = 1024;
		}
		var bgImageUrl = $('#bgremove-bg-image-preview img').attr('src') || '';
		var wm = readWmFromPanel($('#bgremove-watermark-panel'));
		return {
			bg: bg,
			color: color,
			canvas: canvas,
			fit: fit,
			margin: margin,
			shadow: shadow,
			strength: strength,
			output: output,
			sizePx: sizePx,
			bgImageUrl: bgImageUrl,
			wm: wm
		};
	}

	function canvasAspect(mode) {
		if (mode === 'square') {
			return 1;
		}
		if (mode === '4:5') {
			return 4 / 5;
		}
		if (mode === '3:4') {
			return 3 / 4;
		}
		if (mode === '16:9') {
			return 16 / 9;
		}
		return null;
	}

	function drawPreview() {
		var canvas = document.getElementById('bgremove-preview-canvas');
		if (!canvas || !canvas.getContext) {
			return;
		}
		var ctx = canvas.getContext('2d');
		var s = readSettingsFromForm();
		var W = canvas.width;
		var H = canvas.height;
		ctx.clearRect(0, 0, W, H);

		// Scale live sample with output size (relative to 1024 default).
		var sizeFactor = 1;
		if (s.sizePx > 0) {
			sizeFactor = Math.max(0.45, Math.min(1.15, s.sizePx / 1024));
		}
		if (s.output === 'preview') {
			sizeFactor = Math.min(sizeFactor, 0.7);
		}

		var aspect = canvasAspect(s.canvas);
		var boxW = (W - 40) * sizeFactor;
		var boxH = (H - 40) * sizeFactor;
		if (aspect) {
			if (boxW / boxH > aspect) {
				boxW = boxH * aspect;
			} else {
				boxH = boxW / aspect;
			}
		}
		var ox = (W - boxW) / 2;
		var oy = (H - boxH) / 2;

		function paintBg() {
			if (s.bg === 'transparent') {
				var tile = 12;
				for (var y = 0; y < H; y += tile) {
					for (var x = 0; x < W; x += tile) {
						ctx.fillStyle = ((x / tile + y / tile) % 2 === 0) ? '#eee' : '#fff';
						ctx.fillRect(x, y, tile, tile);
					}
				}
			} else if (s.bg === 'white') {
				ctx.fillStyle = '#ffffff';
				ctx.fillRect(ox, oy, boxW, boxH);
			} else if (s.bg === 'color' || s.bg === 'custom') {
				ctx.fillStyle = s.color || '#ffffff';
				ctx.fillRect(ox, oy, boxW, boxH);
			} else if (s.bg === 'image') {
				if (s.bgImageUrl) {
					var img = new Image();
					img.onload = function () {
						ctx.drawImage(img, ox, oy, boxW, boxH);
						paintSubject();
					};
					img.src = s.bgImageUrl;
					return true;
				}
				ctx.fillStyle = '#c5d4e8';
				ctx.fillRect(ox, oy, boxW, boxH);
				ctx.fillStyle = '#8aa4c8';
				ctx.fillRect(ox + 10, oy + 10, boxW - 20, boxH - 20);
			}
			return false;
		}

		function paintSubject() {
			ctx.strokeStyle = '#bbb';
			ctx.strokeRect(ox, oy, boxW, boxH);

			var m = Math.max(0, Math.min(30, s.margin)) / 100;
			var inner = s.fit ? (1 - 2 * m) : 0.7;
			var subW = boxW * inner;
			var subH = boxH * inner * 0.85;
			var sx = ox + (boxW - subW) / 2;
			var sy = oy + (boxH - subH) / 2;

			if (s.shadow === 'soft') {
				var alpha = Math.max(0.05, Math.min(0.6, s.strength / 100 * 0.55));
				ctx.fillStyle = 'rgba(0,0,0,' + alpha + ')';
				ctx.beginPath();
				ctx.ellipse(sx + subW / 2, sy + subH + 8, subW * 0.35, 10, 0, 0, Math.PI * 2);
				ctx.fill();
			}

			ctx.fillStyle = '#2c6e49';
			ctx.fillRect(sx + subW * 0.25, sy + subH * 0.15, subW * 0.5, subH * 0.7);
			ctx.fillStyle = '#4caf77';
			ctx.beginPath();
			ctx.arc(sx + subW / 2, sy + subH * 0.28, subW * 0.18, 0, Math.PI * 2);
			ctx.fill();

			paintWatermark(ctx, ox, oy, boxW, boxH, s.wm);
		}

		var asyncBg = paintBg();
		if (!asyncBg) {
			paintSubject();
		}

		var $hint = $('#bgremove-credit-hint');
		if ($hint.length) {
			$hint.text(bgremoveAdmin.i18n.creditsHint || '');
		}
	}

	function wmAnchor(pos, boxW, boxH, markW, markH, marginPct) {
		var m = Math.max(0, Math.min(20, marginPct)) / 100;
		var x = boxW * m;
		var y = boxH * m;
		var right = boxW - boxW * m - markW;
		var bottom = boxH - boxH * m - markH;
		var cx = (boxW - markW) / 2;
		var cy = (boxH - markH) / 2;
		switch (pos) {
			case 'tl': return { x: x, y: y };
			case 'tc': return { x: cx, y: y };
			case 'tr': return { x: right, y: y };
			case 'ml': return { x: x, y: cy };
			case 'c': return { x: cx, y: cy };
			case 'mr': return { x: right, y: cy };
			case 'bl': return { x: x, y: bottom };
			case 'bc': return { x: cx, y: bottom };
			case 'br':
			default: return { x: right, y: bottom };
		}
	}

	function paintWatermark(ctx, ox, oy, boxW, boxH, wm) {
		if (!wm || wm.mode === 'none' || wm.mode === 'inherit') {
			return;
		}
		var opacity = Math.max(0.05, Math.min(1, (wm.opacity || 60) / 100));
		var scale = Math.max(3, Math.min(60, wm.scale || 18)) / 100;
		var shortSide = Math.min(boxW, boxH);
		var markSize = shortSide * scale;
		var rotation = (wm.rotation || 0) * Math.PI / 180;
		var color = wm.color || '#ffffff';

		function drawOne(atX, atY, angle) {
			ctx.save();
			ctx.globalAlpha = opacity;
			ctx.translate(ox + atX + markSize / 2, oy + atY + markSize / 2);
			ctx.rotate(angle);
			if (wm.kind === 'image' && wm.imageUrl) {
				// Image draw is best-effort sync stub (thumbnail already in DOM).
				ctx.fillStyle = 'rgba(255,255,255,' + opacity + ')';
				ctx.fillRect(-markSize / 2, -markSize / 2, markSize, markSize * 0.55);
				ctx.strokeStyle = color;
				ctx.strokeRect(-markSize / 2, -markSize / 2, markSize, markSize * 0.55);
			} else {
				ctx.fillStyle = color;
				ctx.font = 'bold ' + Math.max(10, markSize * 0.45) + 'px sans-serif';
				ctx.textAlign = 'center';
				ctx.textBaseline = 'middle';
				ctx.fillText(wm.text || 'WM', 0, 0);
			}
			ctx.restore();
		}

		if (wm.tile) {
			var spacing = Math.max(10, Math.min(200, wm.tileSpacing || 50)) / 100 * shortSide;
			var tileAngle = (wm.tileAngle || 0) * Math.PI / 180;
			ctx.save();
			ctx.beginPath();
			ctx.rect(ox, oy, boxW, boxH);
			ctx.clip();
			for (var y = -boxH; y < boxH * 2; y += spacing) {
				for (var x = -boxW; x < boxW * 2; x += spacing) {
					drawOne(x, y, tileAngle);
				}
			}
			ctx.restore();
			return;
		}

		var anchor = wmAnchor(wm.position || 'br', boxW, boxH, markSize, markSize * 0.55, wm.margin || 3);
		drawOne(anchor.x, anchor.y, rotation);
	}

	function bindPreviewInputs() {
		$(document).on(
			'change input',
			'#bgremove_background, #bgremove_canvas, #bgremove_fit, #bgremove_margin, #bgremove_shadow, #bgremove_shadow_strength, #bgremove_output, #bgremove_custom_hex, #bgremove_size_px, #bgremove_bg_image_id, #bgremove-watermark-panel input, #bgremove-watermark-panel select, .bgremove-watermark-panel input, .bgremove-watermark-panel select',
			function () {
				toggleBgRows();
				toggleWmUi($(this).closest('.bgremove-watermark-panel'));
				drawPreview();
			}
		);
	}

	function toggleOverrideFields() {
		var useGlobal = $('input[name="bgremove_use_global"]:checked').val() !== 'no';
		$('.bgremove-override-fields').toggle(!useGlobal);
	}

	function updateBulkUi(data) {
		var $wrap = $('#bgremove-bulk-progress');
		var $fill = $('#bgremove-bulk-bar-fill');
		var $text = $('#bgremove-bulk-progress-text');
		if (!$wrap.length || !data) {
			return;
		}
		$wrap.show();
		$fill.css('width', (data.percent || 0) + '%');
		if (data.finished) {
			var doneMsg = (data.failed > 0)
				? (bgremoveAdmin.i18n.bulkDonePartial || bgremoveAdmin.i18n.bulkDone || 'Finished')
				: (bgremoveAdmin.i18n.bulkDone || 'Finished');
			var detail = data.message || ((data.done || 0) + ' / ' + (data.total || 0) + ' done');
			$text.text(doneMsg + ' ' + detail);
			if (bulkTimer) {
				window.clearInterval(bulkTimer);
				bulkTimer = null;
			}
			BgremoveClearApplyNotice();
		} else {
			$text.text(
				(data.message || ((data.done || 0) + ' / ' + (data.total || 0) + ' done')) +
				' (' + (data.percent || 0) + '%)'
			);
		}
	}

	function BgremoveClearApplyNotice() {
		$('#bgremove-apply-row').hide();
	}

	function pollBulkStatus() {
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_bulk_status',
			nonce: bgremoveAdmin.nonce
		}).done(function (resp) {
			if (resp && resp.success) {
				updateBulkUi(resp.data);
				kickQueue();
			}
		});
	}

	function tickBulk() {
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_bulk_tick',
			nonce: bgremoveAdmin.nonce
		}).done(function (resp) {
			if (!(resp && resp.success)) {
				return;
			}
			updateBulkUi(resp.data);
			kickQueue();
			// After enqueue finishes, keep polling status until results land.
			if (resp.data && resp.data.enqueue_finished && !resp.data.finished) {
				if (bulkTimer) {
					window.clearInterval(bulkTimer);
				}
				bulkTimer = window.setInterval(pollBulkStatus, 1500);
			}
		});
	}

	function startCatalogueReprocess(e) {
		e.preventDefault();
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_bulk_start',
			nonce: bgremoveAdmin.nonce
		}).done(function (resp) {
			if (!(resp && resp.success)) {
				return;
			}
			updateBulkUi({
				done: 0,
				total: resp.data.total || 0,
				percent: 0,
				finished: false,
				message: '0 / ' + (resp.data.total || 0) + ' done'
			});
			tickBulk();
			if (bulkTimer) {
				window.clearInterval(bulkTimer);
			}
			bulkTimer = window.setInterval(tickBulk, 1500);
			startKickLoop();
		});
	}

	function showApplyNoticeIfNeeded() {
		if (!(bgremoveAdmin && bgremoveAdmin.showApplyNotice && bgremoveAdmin.staleCount > 0)) {
			return;
		}
		var $row = $('#bgremove-apply-row');
		if ($row.length) {
			$row.show();
			$('#bgremove-apply-count-msg').text(
				(bgremoveAdmin.i18n.applyAsk || '') + ' (' + bgremoveAdmin.staleCount + ')'
			);
		}
	}

	function reportProblem(e) {
		e.preventDefault();
		var $btn = $('#bgremove-report-problem');
		var $out = $('#bgremove-report-result');
		var message = ($('#bgremove-report-message').val() || '').trim();
		if (message.length < 10) {
			$out.text((bgremoveAdmin && bgremoveAdmin.i18n && bgremoveAdmin.i18n.reportShort) || 'Please write at least 10 characters.');
			return;
		}
		$btn.prop('disabled', true);
		$out.text('Sending…');
		$.post(bgremoveAdmin.ajaxUrl, {
			action: 'bgremove_report_problem',
			nonce: bgremoveAdmin.nonce,
			message: message
		}).done(function (resp) {
			if (resp && resp.success) {
				$out.text(messageFromResp(resp, 'Thanks — we read every message.'));
				$('#bgremove-report-message').val('');
			} else {
				$out.text(messageFromResp(resp, 'Could not send report.'));
			}
		}).fail(function () {
			$out.text('Could not send report.');
		}).always(function () {
			$btn.prop('disabled', false);
		});
	}

	function updatePreviewReplaceWarning() {
		var $output = $('#bgremove_output');
		var $ar = $('#bgremove_auto_replace');
		if (!$output.length || !$ar.length) {
			return;
		}
		var $warn = $('#bgremove-preview-replace-warning');
		if (!$warn.length) {
			$warn = $('<p id="bgremove-preview-replace-warning" class="description" style="color:#996800;"></p>');
			$ar.closest('tr,fieldset,td,label').last().after($warn);
			if (!$warn.parent().length) {
				$output.closest('td,fieldset').append($warn);
			}
		}
		var show = $ar.is(':checked') && $output.val() === 'preview';
		if (show) {
			$warn.text(
				'Preview + auto-replace: originals stay on the product; the preview is saved as an extra Media Library image only. Switch Output to Full to replace catalogue photos.'
			).show();
		} else {
			$warn.hide();
		}
	}

	$(function () {
		$(document).on('click', '#bgremove-test-connection', testConnection);
		$(document).on('click', '#bgremove-test-callback', testCallback);
		$(document).on('click', '#bgremove-connect', connectAccount);
		$(document).on('click', '#bgremove-disconnect', disconnectAccount);
		$(document).on('change', '#bgremove_connect_consent', syncConnectButton);
		syncConnectButton();
		$(document).on('click', '#bgremove-report-problem', reportProblem);
		$(document).on('click', '.bgremove-remove-btn', removeSingle);
		$(document).on('click', '.bgremove-use-btn', useAsProductImage);
		$(document).on('click', '.bgremove-process-now', processNow);
		$(document).on('click', '.bgremove-reprocess', reprocess);
		$(document).on('click', '.bgremove-restore-btn', restoreOriginal);
		$(document).on('change', 'input[name="bgremove_use_global"]', toggleOverrideFields);
		$(document).on('click', '#bgremove-reprocess-catalogue', startCatalogueReprocess);
		$(document).on('change', '.bgremove-bg-select, select[name="bgremove_options[background]"]', toggleBgRows);
		$(document).on('change', '#bgremove_output, #bgremove_auto_replace', updatePreviewReplaceWarning);
		$(document).on('click', '#bgremove-pick-bg-stock', function (e) { e.preventDefault(); openStockModal(); });
		$(document).on('click', '#bgremove-clear-bg-stock', function (e) {
			e.preventDefault();
			$('#bgremove_bg_stock').val('');
			$('#bgremove-bg-stock-label').text('None selected');
			drawPreview();
		});
		$(document).on('click', '#bgremove-stock-modal-close', function (e) { e.preventDefault(); closeStockModal(); });
		$(document).on('change', '#bgremove-stock-category', loadStockGrid);
		var stockSearchTimer = null;
		$(document).on('input', '#bgremove-stock-search', function () {
			window.clearTimeout(stockSearchTimer);
			stockSearchTimer = window.setTimeout(loadStockGrid, 250);
		});

		initColorPickers();
		initMediaPicker();
		toggleBgRows();
		$('.bgremove-watermark-panel').each(function () {
			toggleWmUi($(this));
		});
		bindPreviewInputs();
		drawPreview();
		toggleOverrideFields();
		updatePreviewReplaceWarning();
		showApplyNoticeIfNeeded();
		startStatusPoll();

		if ($('#bgremove_background').length || $('#bgremove-live-preview').length) {
			startKickLoop();
		}
	});
})(jQuery);
