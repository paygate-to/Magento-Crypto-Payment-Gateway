/**
 * Crypto payment box: copy the address, and keep the payment status up to date.
 * An underpaid order can still be completed with a further payment, so checking continues until paid.
 */
define([], function () {
    'use strict';

    return function (config, element) {
        var box = element.querySelector('[data-role="paygate-status"]'),
            copy = element.querySelector('[data-role="paygate-copy"]'),
            status = config.status,
            shown = box ? box.textContent.trim() : '';

        if (copy) {
            copy.addEventListener('click', function () {
                var input = element.querySelector('[data-role="paygate-address"]'),
                    done = function () {
                        copy.querySelector('span').textContent = config.copiedText;
                    };

                var copied = false;

                input.select();

                try {
                    copied = document.execCommand('copy');
                } catch (e) {
                    copied = false;
                }

                if (copied) {
                    done();
                } else if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(input.value).then(done);
                }
            });
        }

        function show(state, message) {
            var details = element.querySelector('[data-role="paygate-details"]');

            box.className = 'message ' + (state === 'paid' ? 'success' : (state === 'failed' || state === 'cancelled' || state === 'error' ? 'error' : 'notice'));
            box.firstElementChild.textContent = shown = message;

            if ((state === 'paid' || state === 'cancelled') && details) {
                details.hidden = true;
            }
        }

        function check() {
            fetch(config.statusUrl, {cache: 'no-store', credentials: 'same-origin'}).then(function (response) {
                return response.json();
            }).then(function (json) {
                if (json.message && json.message !== shown) {
                    status = json.status;
                    show(status, json.message);
                }

                if (status !== 'paid' && status !== 'cancelled' && status !== 'unknown') {
                    setTimeout(check, 30000);
                }
            }).catch(function () {
                show('error', config.errorText);
                setTimeout(check, 60000);
            });
        }

        if (box && status !== 'paid' && status !== 'cancelled') {
            setTimeout(check, 30000);
        }
    };
});
