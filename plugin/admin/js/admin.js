/**
 * FalconDebugger Admin JavaScript
 */
(function () {
    'use strict';

    // Copy API key to clipboard with feedback.
    document.querySelectorAll('[data-falcon-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById(btn.dataset.falconCopy);
            if (!target) return;

            navigator.clipboard.writeText(target.textContent).then(function () {
                var orig = btn.textContent;
                btn.textContent = 'Copied!';
                setTimeout(function () { btn.textContent = orig; }, 2000);
            }).catch(function () {
                // Fallback: select text for manual copy.
                var range = document.createRange();
                range.selectNodeContents(target);
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
            });
        });
    });

    // Also handle the inline copy button in settings (without data attribute).
    var inlineCopyBtn = document.querySelector('.button-small[onclick]');
    if (inlineCopyBtn) {
        inlineCopyBtn.removeAttribute('onclick');
        inlineCopyBtn.addEventListener('click', function () {
            var target = document.getElementById('falcon-api-key');
            if (!target) return;
            navigator.clipboard.writeText(target.textContent).then(function () {
                var orig = inlineCopyBtn.textContent;
                inlineCopyBtn.textContent = 'Copied!';
                setTimeout(function () { inlineCopyBtn.textContent = orig; }, 2000);
            }).catch(function () {
                var range = document.createRange();
                range.selectNodeContents(target);
                var sel = window.getSelection();
                sel.removeAllRanges();
                sel.addRange(range);
            });
        });
    }
})();
