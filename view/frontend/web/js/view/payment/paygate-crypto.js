/**
 * Registers the PayGate.to crypto payment method renderers.
 */
define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push(
        {
            type: 'paygate_crypto',
            component: 'PayGate_CryptoPayment/js/view/payment/method-renderer/paygate-coin'
        },
        {
            type: 'paygate_crypto_multi',
            component: 'PayGate_CryptoPayment/js/view/payment/method-renderer/paygate-multi'
        }
    );

    return Component.extend({});
});
