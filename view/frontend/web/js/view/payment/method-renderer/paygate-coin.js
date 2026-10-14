/**
 * Individual coins: the customer picks a coin; after "Place Order" the order confirmation page shows
 * the QR code, the exact amount and the address.
 */
define([
    'Magento_Checkout/js/view/payment/default',
    'mage/translate'
], function (Component, $t) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'PayGate_CryptoPayment/payment/paygate-coin',
            selectedCoin: ''
        },

        /**
         * @return {exports}
         */
        initObservable: function () {
            this._super().observe(['selectedCoin']);

            if (this.getCoins().length === 1) {
                this.selectedCoin(this.getCoins()[0].id);
            }

            return this;
        },

        /**
         * @return {Object}
         */
        getMethodConfig: function () {
            return (window.checkoutConfig.payment || {})[this.getCode()] || {};
        },

        /**
         * @return {String}
         */
        getDescription: function () {
            return this.getMethodConfig().description || '';
        },

        /**
         * @return {Array}
         */
        getCoins: function () {
            return this.getMethodConfig().coins || [];
        },

        /**
         * @return {String}
         */
        getSelectedLogo: function () {
            var id = this.selectedCoin(),
                coin = this.getCoins().filter(function (item) {
                    return item.id === id;
                })[0];

            return coin ? coin.logo : '';
        },

        /**
         * @return {Object}
         */
        getData: function () {
            return {
                method: this.getCode(),
                'additional_data': {
                    coin: this.selectedCoin() || ''
                }
            };
        },

        /**
         * A coin must be chosen before the order is placed.
         *
         * @return {Boolean}
         */
        validate: function () {
            if (!this.selectedCoin()) {
                this.messageContainer.addErrorMessage({message: $t('Please select a cryptocurrency to pay with.')});

                return false;
            }

            return this._super();
        }
    });
});
