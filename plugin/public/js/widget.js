/**
 * FalconDebugger Widget — modal, keyboard shortcut, auto-capture, AJAX submit.
 */
(function () {
    'use strict';

    if (typeof falconWidget === 'undefined') {
        return;
    }

    var cfg = falconWidget;
    var i18n = cfg.i18n;
    var isSubmitting = false;

    document.addEventListener('DOMContentLoaded', init);

    function init() {
        var modal = document.getElementById('falcon-modal');
        var form = document.getElementById('falcon-feedback-form');
        var successMsg = document.getElementById('falcon-success-msg');
        var floatingBtn = document.getElementById('falcon-floating-btn');

        if (!modal || !form) return;

        // Populate i18n labels.
        setText('falcon-modal-title', i18n.title);
        setText('falcon-label-type', i18n.typeLabel);
        setText('falcon-opt-bug', i18n.bug);
        setText('falcon-opt-feature', i18n.feature);
        setText('falcon-label-priority', i18n.priority);
        setText('falcon-opt-low', i18n.low);
        setText('falcon-opt-medium', i18n.medium);
        setText('falcon-opt-high', i18n.high);
        setText('falcon-opt-critical', i18n.critical);
        setText('falcon-label-title', i18n.titleLabel);
        setText('falcon-label-description', i18n.description);

        var cancelBtn = modal.querySelector('.falcon-modal-cancel');
        var submitBtn = modal.querySelector('.falcon-modal-submit');
        if (cancelBtn) cancelBtn.textContent = i18n.cancel;
        if (submitBtn) submitBtn.textContent = i18n.submit;

        // Open modal.
        function openModal() {
            modal.classList.add('falcon-modal-open');
            form.style.display = '';
            successMsg.style.display = 'none';
            isSubmitting = false;
            var titleInput = document.getElementById('falcon-title');
            if (titleInput) titleInput.focus();
        }

        // Close modal.
        function closeModal() {
            modal.classList.remove('falcon-modal-open');
            form.reset();
            isSubmitting = false;
        }

        // Focus trap — keep Tab/Shift+Tab within modal.
        function trapFocus(e) {
            if (!modal.classList.contains('falcon-modal-open')) return;
            if (e.key !== 'Tab') return;

            var focusable = modal.querySelectorAll(
                'input, select, textarea, button, [tabindex]:not([tabindex="-1"])'
            );
            if (focusable.length === 0) return;

            var first = focusable[0];
            var last = focusable[focusable.length - 1];

            if (e.shiftKey) {
                if (document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                }
            } else {
                if (document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        }

        // Keyboard shortcuts.
        document.addEventListener('keydown', function (e) {
            // Ctrl+Shift+F to open.
            if (e.ctrlKey && e.shiftKey && e.key === 'F') {
                e.preventDefault();
                openModal();
            }
            // Escape to close.
            if (e.key === 'Escape' && modal.classList.contains('falcon-modal-open')) {
                closeModal();
            }
            // Focus trap.
            trapFocus(e);
        });

        // Backdrop click closes.
        var backdrop = modal.querySelector('.falcon-modal-backdrop');
        var closeBtn = modal.querySelector('.falcon-modal-close');
        if (backdrop) backdrop.addEventListener('click', closeModal);
        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

        // Floating button.
        if (floatingBtn) {
            floatingBtn.addEventListener('click', openModal);
        }

        // Admin bar link.
        var adminBarLink = document.getElementById('wp-admin-bar-falcon-report-bug');
        if (adminBarLink) {
            adminBarLink.addEventListener('click', function (e) {
                e.preventDefault();
                openModal();
            });
        }

        // Form submit.
        form.addEventListener('submit', function (e) {
            e.preventDefault();

            if (isSubmitting) return;
            isSubmitting = true;

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = i18n.sending;
            }

            var formData = new FormData();
            formData.append('action', 'falcon_submit_feedback');
            formData.append('nonce', cfg.nonce);
            formData.append('falcon_type', form.falcon_type.value);
            formData.append('falcon_priority', form.falcon_priority.value);
            formData.append('falcon_title', form.falcon_title.value);
            formData.append('falcon_description', form.falcon_description.value);

            // Auto-capture.
            formData.append('falcon_page_url', window.location.href);
            formData.append('falcon_user_agent', navigator.userAgent);
            formData.append('falcon_screen_size', window.innerWidth + 'x' + window.innerHeight);
            formData.append('falcon_wp_version', cfg.wpVersion);
            formData.append('falcon_blog_id', cfg.blogId);
            formData.append('falcon_site_url', cfg.siteUrl);
            formData.append('falcon_site_name', cfg.siteName);

            fetch(cfg.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            })
                .then(function (res) {
                    if (!res.ok) throw new Error(res.statusText);
                    return res.json();
                })
                .then(function (data) {
                    if (data.success) {
                        form.style.display = 'none';
                        successMsg.textContent = i18n.success;
                        successMsg.style.display = 'block';
                        setTimeout(closeModal, 2000);
                    } else {
                        successMsg.textContent = i18n.error;
                        successMsg.className = 'falcon-success falcon-error';
                        successMsg.style.display = 'block';
                    }
                })
                .catch(function () {
                    successMsg.textContent = i18n.error;
                    successMsg.className = 'falcon-success falcon-error';
                    successMsg.style.display = 'block';
                })
                .finally(function () {
                    isSubmitting = false;
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = i18n.submit;
                    }
                });
        });
    }

    function setText(id, text) {
        var el = document.getElementById(id);
        if (el) el.textContent = text;
    }
})();
