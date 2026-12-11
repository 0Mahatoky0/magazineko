(function () {
    'use strict';

    var DEFAULT_LOADING_TEXT = 'En cours...';
    var SAFETY_RESET_MS = 10000;
    var activeTimers = new WeakMap();

    document.documentElement.dataset.uiFeedbackReady = '1';

    function findSubmitButton(form, submitter) {
        if (
            submitter instanceof HTMLElement
            && form.contains(submitter)
            && (submitter.matches('button[type="submit"], button:not([type]), input[type="submit"]'))
        ) {
            return submitter;
        }

        return form.querySelector('button[type="submit"], button:not([type]), input[type="submit"]');
    }

    function setButtonLoading(button, loadingText) {
        if (!button) {
            return;
        }

        if (button.dataset.originalLabel === undefined) {
            button.dataset.originalLabel = button.tagName === 'INPUT'
                ? button.value
                : button.textContent;
        }

        var label = loadingText || button.dataset.loadingText || DEFAULT_LOADING_TEXT;
        button.disabled = true;
        button.setAttribute('aria-disabled', 'true');

        if (button.tagName === 'INPUT') {
            button.value = label;
        } else {
            button.textContent = label;
        }
    }

    function resetButtonLoading(button) {
        if (!button) {
            return;
        }

        button.disabled = false;
        button.removeAttribute('aria-disabled');

        if (button.dataset.originalLabel !== undefined) {
            if (button.tagName === 'INPUT') {
                button.value = button.dataset.originalLabel;
            } else {
                button.textContent = button.dataset.originalLabel;
            }
            delete button.dataset.originalLabel;
        }
    }

    function resetFormLoading(form) {
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        var timerId = activeTimers.get(form);
        if (timerId !== undefined) {
            window.clearTimeout(timerId);
            activeTimers.delete(form);
        }

        delete form.dataset.uiSubmitting;
        form.removeAttribute('aria-busy');

        form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach(resetButtonLoading);
    }

    function resetAllForms() {
        document.querySelectorAll('form[data-ui-submitting="1"]').forEach(resetFormLoading);
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        if (form.dataset.uiSubmitting === '1') {
            event.preventDefault();
            return;
        }

        var confirmMessage = form.dataset.confirm;
        if (confirmMessage && !window.confirm(confirmMessage)) {
            event.preventDefault();
            return;
        }

        if (!form.noValidate && typeof form.checkValidity === 'function' && !form.checkValidity()) {
            return;
        }

        var submitter = event.submitter || null;

        queueMicrotask(function () {
            if (event.defaultPrevented) {
                return;
            }

            var button = findSubmitButton(form, submitter);
            form.dataset.uiSubmitting = '1';
            form.setAttribute('aria-busy', 'true');
            setButtonLoading(button, form.dataset.loadingText);

            var timerId = window.setTimeout(function () {
                resetFormLoading(form);
            }, SAFETY_RESET_MS);
            activeTimers.set(form, timerId);
        });
    });

    window.addEventListener('pageshow', resetAllForms);

    window.MagazinekoUI = {
        setButtonLoading: setButtonLoading,
        resetButtonLoading: resetButtonLoading,
        resetFormLoading: resetFormLoading,
    };
})();
