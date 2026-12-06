/* SiteBrainly AI Chatbot – settings page helpers. */
(function () {
	'use strict';

	document.addEventListener('click', function (event) {
		var copyBtn = event.target.closest('[data-sbai-copy]');
		if (copyBtn) {
			var input = document.getElementById(copyBtn.getAttribute('data-sbai-copy'));
			if (!input) {
				return;
			}
			var done = function () {
				var label = copyBtn.textContent;
				copyBtn.textContent = copyBtn.getAttribute('data-copied') || 'Copied';
				setTimeout(function () { copyBtn.textContent = label; }, 1600);
			};
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(input.value).then(done, function () {
					input.select();
				});
			} else {
				input.select();
				try { document.execCommand('copy'); done(); } catch (e) {}
			}
			return;
		}

		var confirmBtn = event.target.closest('[data-sbai-confirm]');
		if (confirmBtn && !window.confirm(confirmBtn.getAttribute('data-sbai-confirm'))) {
			event.preventDefault();
		}
	});
})();
