<?php
/**
 * Creates the PayGate crypto payment while the order is being placed.
 *
 * Individual coin: convert -> optional blockchain fee -> coin minimum -> unique pay-in address ->
 * QR code. The customer sees the QR code, amount and address on the order confirmation page.
 * Multicoin: a hosted session is created and the customer is sent to the hosted checkout page.
 *
 * Any failure throws, so the order is not placed and the customer stays on the checkout with a
 * clear message. Orders start as "Pending Payment"; the order e-mail carries the payment details.
 */
namespace PayGate\CryptoPayment\Gateway\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Url;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use PayGate\CryptoPayment\Model\Api;
use PayGate\CryptoPayment\Model\Config;
use PayGate\CryptoPayment\Model\PaymentRecord;
use Psr\Log\LoggerInterface;

class InitializeCommand implements CommandInterface
{
    /**
     * @var Config
     */
    private $config;

    /**
     * @var Api
     */
    private $api;

    /**
     * @var PaymentRecord
     */
    private $records;

    /**
     * @var Url
     */
    private $urlBuilder;

    /**
     * @var LoggerInterface
     */
    private $logger;

    public function __construct(Config $config, Api $api, PaymentRecord $records, Url $urlBuilder, LoggerInterface $logger)
    {
        $this->config = $config;
        $this->api = $api;
        $this->records = $records;
        $this->urlBuilder = $urlBuilder;
        $this->logger = $logger;
    }

    /**
     * @param array $commandSubject
     * @return null
     * @throws LocalizedException
     */
    public function execute(array $commandSubject)
    {
        /** @var Payment $payment */
        $payment = SubjectReader::readPayment($commandSubject)->getPayment();
        /** @var Order $order */
        $order = $payment->getOrder();
        $method = (string) $payment->getMethod();
        $storeId = (int) $order->getStoreId();
        $incrementId = (string) $order->getIncrementId();
        $currency = strtoupper((string) $order->getOrderCurrencyCode());
        $total = round((float) $order->getGrandTotal(), 2);

        if ($total <= 0) {
            throw new LocalizedException(__('The order total must be greater than zero to pay with cryptocurrency.'));
        }

        // One callback secret and payment page key for the life of the order number.
        $existing = $this->records->getByIncrementId($incrementId, $storeId);
        $nonce = !empty($existing['nonce']) ? (string) $existing['nonce'] : bin2hex(random_bytes(16));
        $statusKey = !empty($existing['status_key']) ? (string) $existing['status_key'] : bin2hex(random_bytes(16));
        $callbackUrl = $this->urlBuilder->setScope($storeId)->getUrl('paygatecrypto/callback/index', [
            '_secure' => true,
            '_nosid' => true,
            '_query' => ['order' => $incrementId, 'nonce' => $nonce],
        ]);

        $api = $this->config->getApiDomain($storeId);

        // The store's own API endpoint (and, for Multicoin, its own checkout domain) is required
        if ($api === '' || ($method !== Config::METHOD_COIN && $this->config->getCheckoutDomain($storeId) === '')) {
            throw new LocalizedException(__('This payment method is not set up yet. Please choose another payment method or contact us.'));
        }
        $record = [
            'increment_id' => $incrementId,
            'store_id' => $storeId,
            'amount' => $total,
            'currency' => $currency,
            'tolerance' => $this->config->getTolerance($storeId),
            'fees' => $this->config->customerPaysFees($storeId),
            'api_host' => $api,
            'nonce' => $nonce,
            'status_key' => $statusKey,
            'callback_url' => $callbackUrl,
        ];

        if ($method === Config::METHOD_COIN) {
            $record += $this->createCoinPayment($payment, $order, $api, $storeId, $total, $currency, $callbackUrl);
        } else {
            $record += $this->createMultiPayment($order, $api, $storeId, $total, $currency, $callbackUrl);
        }

        if (!$this->records->save($record)) {
            throw new LocalizedException(__('A payment was already received for this order number. Please contact us.'));
        }

        $payment->setAdditionalInformation('paygate_status_key', $statusKey);
        $payment->setAdditionalInformation('paygate_mode', $record['mode']);

        if ($record['mode'] === 'coin') {
            $payment->setAdditionalInformation('paygate_coin_label', $record['coin_label']);
            $payment->setAdditionalInformation('paygate_amount_due', $record['display_total']);
            $payment->setAdditionalInformation('paygate_address_in', $record['address_in']);
        }

        $stateObject = SubjectReader::readStateObject($commandSubject);
        $stateObject->setData('state', Order::STATE_PENDING_PAYMENT);
        $stateObject->setData('status', $this->pendingStatus($method, $storeId, $order));
        $stateObject->setData('is_notified', false);

        return null;
    }

    /**
     * @return array record fields
     * @throws LocalizedException
     */
    private function createCoinPayment(Payment $payment, Order $order, $api, $storeId, $total, $currency, $callbackUrl)
    {
        $coins = $this->config->getEnabledCoins($storeId);
        $coinId = (string) $payment->getAdditionalInformation('paygate_coin');

        if (!isset($coins[$coinId])) {
            throw new LocalizedException(__('Please select a valid cryptocurrency to pay with.'));
        }

        $coin = $coins[$coinId];
        $path = $coin['path'];

        // 1) Order total in the selected coin.
        $convert = $this->api->get($api, $path . '/convert.php', ['value' => number_format($total, 2, '.', ''), 'from' => strtolower($currency)]);

        if (!isset($convert['value_coin']) || !is_numeric($convert['value_coin'])) {
            $this->logger->error('Order ' . $order->getIncrementId() . ': ' . $path . '/convert.php failed for ' . $currency . ' on ' . $api . '.');
            throw new LocalizedException(__('Payment could not be processed, please try again (unsupported store currency).'));
        }

        $payin = (float) $convert['value_coin'];

        // 2) Optionally add the estimated blockchain fee.
        if ($this->config->customerPaysFees($storeId)) {
            $fees = $this->api->get($api, $path . '/fees.php');

            if (!isset($fees['estimated_cost_currency']['USD']) || !is_numeric($fees['estimated_cost_currency']['USD'])) {
                throw new LocalizedException(__('Failed to get estimated blockchain fees, please try again.'));
            }

            // The payment is checked later against the fee in the order currency.
            if (!isset($fees['estimated_cost_currency'][$currency])) {
                throw new LocalizedException(__('Payment could not be processed, please try again (unsupported store currency).'));
            }

            $feeCoin = $this->api->get($api, $path . '/convert.php', ['value' => (string) $fees['estimated_cost_currency']['USD'], 'from' => 'usd']);

            if (!isset($feeCoin['value_coin']) || !is_numeric($feeCoin['value_coin'])) {
                throw new LocalizedException(__('Failed to get estimated blockchain fees, please try again.'));
            }

            $payin += (float) $feeCoin['value_coin'];
        }

        // 3) Coin minimum: anything below it would be stuck at the pay-in address.
        $info = $this->api->get($api, $path . '/info.php');

        if (!isset($info['minimum']) || !is_numeric($info['minimum'])) {
            throw new LocalizedException(__('Payment could not be processed, please try again (failed to fetch the coin minimum).'));
        }

        // Payments are valued in the order currency when they arrive.
        if (!isset($info['prices'][$currency]) || !is_numeric($info['prices'][$currency])) {
            throw new LocalizedException(__('Payment could not be processed, please try again (unsupported store currency).'));
        }

        if ($payin < (float) $info['minimum']) {
            throw new LocalizedException(__('The order total is below the minimum allowed for the selected coin. Please choose another coin.'));
        }

        // 4) Unique pay-in address bound to this order's callback.
        $wallet = $this->api->get($api, $path . '/wallet.php', ['address' => $coin['wallet'], 'callback' => $callbackUrl]);

        if (!isset($wallet['address_in']) || !is_string($wallet['address_in']) || !Api::isAddress($wallet['address_in'])) {
            $this->logger->error('Order ' . $order->getIncrementId() . ': ' . $path . '/wallet.php gave no usable address on ' . $api . '.');
            throw new LocalizedException(__('Payment could not be processed due to incorrect payout wallet settings, please contact us.'));
        }

        // 5) QR code of the pay-in address.
        $qr = $this->api->get($api, $path . '/qrcode.php', ['address' => $wallet['address_in']]);

        if (!isset($qr['qr_code']) || !is_string($qr['qr_code']) || !preg_match('#^[A-Za-z0-9+/=]+$#', $qr['qr_code'])) {
            throw new LocalizedException(__('Unable to generate the payment QR code, please try again.'));
        }

        return [
            'mode' => 'coin',
            'coin' => $coinId,
            'coin_label' => Api::coinLabel($coin),
            'address_in' => $wallet['address_in'],
            'ipn_token' => isset($wallet['ipn_token']) && is_string($wallet['ipn_token']) ? $wallet['ipn_token'] : '',
            'display_total' => Api::coinAmount($payin),
            'qr_code' => $qr['qr_code'],
        ];
    }

    /**
     * @return array record fields
     * @throws LocalizedException
     */
    private function createMultiPayment(Order $order, $api, $storeId, $total, $currency, $callbackUrl)
    {
        $wallets = $this->config->getMultiWallets($storeId);

        if (!$wallets) {
            throw new LocalizedException(__('No payout wallet is configured, please contact us.'));
        }

        // Payments are valued in the order currency when they arrive: refuse a currency PayGate
        // does not price (checked on USDC Polygon, which every network family shares prices with).
        $probe = $this->api->get($api, 'polygon/usdc/info.php');

        if (is_array($probe) && isset($probe['prices']) && is_array($probe['prices']) && !isset($probe['prices'][$currency])) {
            throw new LocalizedException(__('Payment could not be processed, please try again (unsupported store currency).'));
        }

        if ($this->config->customerPaysFees($storeId)) {
            $probe = $this->api->get($api, 'polygon/usdc/fees.php');

            if (is_array($probe) && isset($probe['estimated_cost_currency']) && is_array($probe['estimated_cost_currency']) && !isset($probe['estimated_cost_currency'][$currency])) {
                throw new LocalizedException(__('Payment could not be processed, please try again (unsupported store currency).'));
            }
        }

        $response = $this->api->postJson($api, 'multi-hosted-wallet.php', $wallets + [
            'fiat_amount' => $total,
            'fiat_currency' => $currency,
            'callback' => $callbackUrl,
        ]);

        $token = isset($response['payment_token']) && is_string($response['payment_token']) ? $response['payment_token'] : '';

        if ($token === '' || !preg_match('#^[A-Za-z0-9%._~+/=-]+$#', $token)) {
            $this->logger->error('Order ' . $order->getIncrementId() . ': multi-hosted-wallet.php gave no payment token on ' . $api . '.');
            throw new LocalizedException(__('Payment could not be initialised, please try again or contact us.'));
        }

        return [
            'mode' => 'multi',
            'payment_token' => $token,
            'ipn_token' => isset($response['ipn_token']) && is_string($response['ipn_token']) ? $response['ipn_token'] : '',
        ];
    }

    /**
     * The configured "pending" status if it belongs to the Pending Payment state.
     *
     * @param string $method
     * @param int $storeId
     * @param Order $order
     * @return string
     */
    private function pendingStatus($method, $storeId, Order $order)
    {
        $status = $this->config->getMethodValue($method, 'order_status', $storeId);
        $allowed = $order->getConfig()->getStateStatuses(Order::STATE_PENDING_PAYMENT);

        return ($status !== '' && isset($allowed[$status])) ? $status : Order::STATE_PENDING_PAYMENT;
    }
}
