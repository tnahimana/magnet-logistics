<?php
/**
 * Plugin Name: Magnet Logistics Quote Form Helpers
 * Description: Displays a details icon next to the Goods Information heading and option tooltips on Request a Quote.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_footer', function () {
	if ( ! is_page( 'request-a-quote' ) ) {
		return;
	}
	?>
	<style>
		.magnet-goods-heading-row {
			display: inline-flex;
			align-items: center;
			gap: 8px;
		}
		.magnet-goods-info-wrap {
			position: relative;
			display: inline-flex;
			align-items: center;
		}
		.wrap-quote1 .magnet-goods-info-btn,
		.magnet-goods-info-btn {
			width: 24px !important;
			height: 24px !important;
			min-width: 24px !important;
			min-height: 24px !important;
			border-radius: 9999px !important;
			border: 1px solid #BAE6FD !important;
			background-color: #E0F2FE !important;
			color: #0284C7 !important;
			font-family: Inter, sans-serif !important;
			font-size: 14px !important;
			font-weight: 700 !important;
			line-height: 1 !important;
			text-align: center !important;
			text-transform: none !important;
			cursor: pointer;
			display: inline-flex !important;
			align-items: center !important;
			justify-content: center !important;
			padding: 0 !important;
			margin: 0 !important;
			box-shadow: none !important;
			transition: background-color 0.2s ease, color 0.2s ease;
		}
		.wrap-quote1 .magnet-goods-info-btn:hover,
		.wrap-quote1 .magnet-goods-info-btn:focus,
		.magnet-goods-info-btn:hover,
		.magnet-goods-info-btn:focus {
			background-color: #0EA5E9 !important;
			border-color: #0EA5E9 !important;
			color: #FFFFFF !important;
			outline: none;
		}
		.magnet-goods-popover {
			position: absolute;
			top: calc(100% + 8px);
			left: 0;
			width: 340px;
			max-width: 86vw;
			background-color: #FFFFFF;
			border: 1px solid #BAE6FD;
			border-radius: 12px;
			padding: 14px 16px;
			box-shadow: 0 14px 32px rgba(15, 58, 94, 0.16);
			z-index: 9999;
			text-align: left;
			opacity: 0;
			visibility: hidden;
			transform: translateY(4px);
			transition: opacity 0.18s ease, transform 0.18s ease, visibility 0.18s ease;
			pointer-events: none;
		}
		.magnet-goods-info-wrap:hover .magnet-goods-popover,
		.magnet-goods-info-wrap:focus-within .magnet-goods-popover,
		.magnet-goods-info-wrap.is-open .magnet-goods-popover {
			opacity: 1;
			visibility: visible;
			transform: translateY(0);
			pointer-events: auto;
		}
		.magnet-goods-popover-title {
			color: #0F3A5E;
			font-size: 13px;
			font-weight: 700;
			margin: 0 0 8px;
			text-transform: uppercase;
			letter-spacing: 0.4px;
		}
		.magnet-goods-popover-list {
			list-style: none;
			margin: 0;
			padding: 0;
			display: grid;
			gap: 8px;
		}
		.magnet-goods-popover-list li {
			font-size: 12.5px;
			line-height: 1.45;
			color: #334155;
		}
		.magnet-goods-popover-list strong {
			color: #0284C7;
			font-weight: 600;
		}
		.magnet-option-tooltip {
			position: fixed;
			z-index: 99999;
			width: 280px;
			max-width: 82vw;
			background-color: #FFFFFF;
			border: 1px solid #BAE6FD;
			border-radius: 10px;
			padding: 10px 13px;
			box-shadow: 0 12px 28px rgba(15, 58, 94, 0.16);
			color: #334155;
			font-family: Inter, sans-serif;
			font-size: 12.5px;
			line-height: 1.45;
			pointer-events: none;
			opacity: 0;
			visibility: hidden;
			transition: opacity 0.14s ease, visibility 0.14s ease;
		}
		.magnet-option-tooltip.is-visible {
			opacity: 1;
			visibility: visible;
		}
		.magnet-option-tooltip strong {
			display: block;
			color: #0284C7;
			font-size: 13px;
			font-weight: 700;
			margin-bottom: 3px;
		}
	</style>
	<script>
	(function() {
		var descriptions = {
			'Incoterms': 'Standard international shipping terms (e.g., FOB, CIF, EXW, DDP) defining buyer and seller responsibilities for freight costs, customs, and risk.',
			'Express Delivery': 'Priority, expedited transit for time-sensitive cargo.',
			'Insurance': 'Cargo insurance coverage protecting your goods against loss or damage during transit.',
			'Packaging': 'Protective packing, palletizing, or crating of goods before transport.'
		};

		// 1. Add details icon right next to "Goods Information" heading
		document.querySelectorAll('.elementor-31 .label-text h5').forEach(function(h5) {
			if (h5.textContent.trim() === 'Goods Information' && !h5.dataset.detailsAdded) {
				h5.dataset.detailsAdded = '1';
				h5.classList.add('magnet-goods-heading-row');

				var infoWrap = document.createElement('span');
				infoWrap.className = 'magnet-goods-info-wrap';
				infoWrap.innerHTML =
					'<span role="button" tabindex="0" class="magnet-goods-info-btn" aria-label="View Goods Information options details">' +
						'<svg width="11" height="11" viewBox="0 0 12 12" fill="none" aria-hidden="true">' +
							'<path d="M6 1V11M1.67 3.5L10.33 8.5M10.33 3.5L1.67 8.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>' +
						'</svg>' +
					'</span>' +
					'<div class="magnet-goods-popover" role="tooltip">' +
						'<div class="magnet-goods-popover-title">Available Service Options</div>' +
						'<ul class="magnet-goods-popover-list">' +
							'<li><strong>Incoterms:</strong> ' + descriptions['Incoterms'] + '</li>' +
							'<li><strong>Express Delivery:</strong> ' + descriptions['Express Delivery'] + '</li>' +
							'<li><strong>Insurance:</strong> ' + descriptions['Insurance'] + '</li>' +
							'<li><strong>Packaging:</strong> ' + descriptions['Packaging'] + '</li>' +
						'</ul>' +
					'</div>';
				h5.appendChild(infoWrap);

				var infoBtn = infoWrap.querySelector('.magnet-goods-info-btn');
				infoBtn.addEventListener('click', function(e) {
					e.preventDefault();
					infoWrap.classList.toggle('is-open');
				});
				document.addEventListener('click', function(e) {
					if (!infoWrap.contains(e.target)) {
						infoWrap.classList.remove('is-open');
					}
				});
			}
		});

		// 2. Per-option hover tooltip inside the Goods Information dropdown
		var select = document.querySelector('.elementor-31 select[name="menu-516"]');
		if (!select || select.dataset.optionDetailsBound) return;
		select.dataset.optionDetailsBound = '1';

		Array.prototype.forEach.call(select.options, function(opt) {
			var key = (opt.value || opt.textContent || '').trim();
			if (descriptions[key]) {
				opt.setAttribute('title', descriptions[key]);
			}
		});

		var tooltip = document.createElement('div');
		tooltip.className = 'magnet-option-tooltip';
		tooltip.setAttribute('role', 'tooltip');
		document.body.appendChild(tooltip);

		function showTooltip(el, label, text) {
			tooltip.innerHTML = '<strong>' + label + '</strong>' + text;
			var rect = el.getBoundingClientRect();
			var top = Math.max(12, rect.top);
			var left = rect.right + 10;
			if (left + 290 > window.innerWidth) {
				left = Math.max(12, rect.left - 290);
			}
			tooltip.style.top = top + 'px';
			tooltip.style.left = left + 'px';
			tooltip.classList.add('is-visible');
		}

		function hideTooltip() {
			tooltip.classList.remove('is-visible');
		}

		function bindNiceSelectOptions() {
			var wrapSpan = select.closest('.wpcf7-form-control-wrap');
			if (!wrapSpan) return;
			var options = wrapSpan.querySelectorAll('.nice-select .option');
			if (!options.length) return;

			options.forEach(function(optEl) {
				if (optEl.dataset.tooltipBound) return;
				optEl.dataset.tooltipBound = '1';
				var label = (optEl.dataset.value || optEl.textContent || '').trim();
				var text = descriptions[label];
				if (!text) return;

				optEl.setAttribute('title', text);
				optEl.addEventListener('mouseenter', function() {
					showTooltip(optEl, label, text);
				});
				optEl.addEventListener('mouseleave', hideTooltip);
				optEl.addEventListener('click', hideTooltip);
			});
		}

		bindNiceSelectOptions();
		setTimeout(bindNiceSelectOptions, 400);
	})();
	</script>
	<?php
}, 99 );
