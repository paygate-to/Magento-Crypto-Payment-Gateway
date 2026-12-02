<?php
/**
 * What the customer sees about a crypto payment: status message, hosted checkout URL, and the links
 * to the payment page and its live status.
 */
namespace PayGate\CryptoPayment\Model;

use Magento\Framework\Url;

class PaymentView
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var Url
     */
    private $urlBuilder;

    public function __construct(Config $config, Url $urlBuilder)
    {
        $this->config = $config;
        $this->urlBuilder = $urlBuilder;
    }

    /**
     * Status text for the payment box (plain text, escaped where it is output).
     *
     * @param array $record
     * @return string
     */
    public function statusMessage(array $record)
    {
        if ($record['status'] === 'paid') {
            return (string) __('Payment received. Thank you!');
        }

        if ($record['status'] === 'cancelled') {
            return (string) __('This order was cancelled. Please do not send a payment. If you already paid, please contact us.');
        }

        if ($record['status'] !== 'failed') {
            return (string) __('Waiting for payment');
        }

        $received = (float) $record['received_coin'];
        $remaining = (float) $record['display_total'] - $received;

        if ($record['mode'] === 'coin' && $received > 0 && $remaining > 0) {
            return (string) __(
                'We received %1 %2, which is less than the amount due. Please send the remaining %3 %2 to the same address.',
                Api::coinAmount($received),
                (string) $record['coin_label'],
                Api::coinAmount($remaining)
            );
        }

        return (string) __('Payment failed: you may have sent an incorrect amount or token. Please contact us.');
    }

    /**
     * True while the customer may still pay (waiting, or underpaid and can send the rest).
     *
     * @param array $record
     * @return bool
     */
    public static function isPayable(array $record)
    {
        return in_array((string) $record['status'], ['pending', 'failed'], true);
    }

    /**
     * Hosted checkout URL (Multicoin), on your custom checkout domain when one is set.
     *
     * @param array $record
     * @return string
     */
    public function hostedUrl(array $record)
    {
        if ($record['mode'] !== 'multi' || (string) $record['payment_token'] === '' || !self::isPayable($record)) {
            return '';
        }

        $storeId = (int) $record['store_id'];

        // payment_token is passed exactly as returned by PayGate (already URL-encoded).
        $url = 'https://' . $this->config->getCheckoutDomain($storeId) . '/crypto/hosted.php?payment_token=' . $record['payment_token']
            . '&add_fees=' . ((int) $record['fees'] ? '1' : '0')
            . '&domain=' . rawurlencode($this->config->getCheckoutDomain($storeId));

        foreach (['logo' => 'logo_url', 'background' => 'background_color', 'theme' => 'theme_color', 'button' => 'button_color'] as $param => $field) {
            $value = $this->config->getMethodValue(Config::METHOD_MULTI, $field, $storeId);

            if ($value !== '') {
                $url .= '&' . $param . '=' . rawurlencode($value);
            }
        }

        return $url;
    }

    /**
     * Payment page of the order (works for guests; needs the order's payment key).
     *
     * @param array $record
     * @return string
     */
    public function viewUrl(array $record)
    {
        return $this->urlBuilder->setScope((int) $record['store_id'])->getUrl('paygatecrypto/payment/view', [
            '_secure' => true,
            '_nosid' => true,
            '_query' => ['order' => (string) $record['increment_id'], 'key' => (string) $record['status_key']],
        ]);
    }

    /**
     * Live status (JSON) of the order's payment.
     *
     * @param array $record
     * @return string
     */
    public function statusUrl(array $record)
    {
        return $this->urlBuilder->setScope((int) $record['store_id'])->getUrl('paygatecrypto/payment/status', [
            '_secure' => true,
            '_nosid' => true,
            '_query' => ['order' => (string) $record['increment_id'], 'key' => (string) $record['status_key']],
        ]);
    }
}
