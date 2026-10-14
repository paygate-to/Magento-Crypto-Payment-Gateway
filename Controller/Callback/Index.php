<?php
/**
 * Payment confirmation from PayGate (individual coins and Multicoin):
 * GET {store}/paygatecrypto/callback/index?order=...&nonce=...&coin=...&value_coin=...&txid_in=...
 *
 * Order of checks: the order's nonce, then PayGate's RSA signature over the exact callback URL, and
 * only then any payment value. Every parameter is read from the signed query string itself.
 * Payments add up: the order is paid once the coin amount quoted to the customer has arrived within
 * 3 hours (same coin), or once the total received, valued in the order currency, reaches the order
 * total x tolerance (+ estimated blockchain fee when the customer pays fees). Answers plain "ok"
 * once handled so PayGate stops retrying.
 */
namespace PayGate\CryptoPayment\Controller\Callback;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\OrderFactory;
use PayGate\CryptoPayment\Model\Api;
use PayGate\CryptoPayment\Model\Config;
use PayGate\CryptoPayment\Model\OrderPayment;
use PayGate\CryptoPayment\Model\PaymentRecord;
use PayGate\CryptoPayment\Model\Signature;
use Psr\Log\LoggerInterface;

class Index implements HttpGetActionInterface
{
    /** The coin amount shown to the customer is honoured for this long (seconds), whatever the rate does. */
    const RATE_LOCK = 10800;

    /**
     * @var HttpRequest
     */
    private $request;

    /**
     * @var RawFactory
     */
    private $rawFactory;

    /**
     * @var OrderFactory
     */
    private $orderFactory;

    /**
     * @var PaymentRecord
     */
    private $records;

    /**
     * @var LockManagerInterface
     */
    private $lockManager;

    /**
     * @var Signature
     */
    private $signature;

    /**
     * @var Api
     */
    private $api;

    /**
     * @var OrderPayment
     */
    private $orderPayment;

    /**
     * @var LoggerInterface
     */
    private $logger;

    public function __construct(
        HttpRequest $request,
        RawFactory $rawFactory,
        OrderFactory $orderFactory,
        PaymentRecord $records,
        LockManagerInterface $lockManager,
        Signature $signature,
        Api $api,
        OrderPayment $orderPayment,
        LoggerInterface $logger
    ) {
        $this->request = $request;
        $this->rawFactory = $rawFactory;
        $this->orderFactory = $orderFactory;
        $this->records = $records;
        $this->lockManager = $lockManager;
        $this->signature = $signature;
        $this->api = $api;
        $this->orderPayment = $orderPayment;
        $this->logger = $logger;
    }

    /**
     * @return Raw
     */
    public function execute()
    {
        try {
            return $this->handle();
        } catch (\Exception $e) {
            $this->logger->error('Callback error: ' . $e->getMessage());

            return $this->reply(500, 'Error, please retry');
        }
    }

    /**
     * @return Raw
     */
    private function handle()
    {
        $params = Signature::callbackParams($this->request);
        $incrementId = $this->param($params, 'order');
        $nonce = $this->param($params, 'nonce');

        if ($incrementId === '' || !preg_match('/^[\x21-\x7E]{1,50}$/', $incrementId)) {
            return $this->reply(400, 'Missing order');
        }

        if (!$this->records->getByIncrementId($incrementId)) {
            return $this->reply(404, 'Unknown order');
        }

        $payment = $this->records->findBySecret($incrementId, 'nonce', $nonce);

        if (!$payment) {
            return $this->reply(403, 'Invalid nonce');
        }

        /** @var Order $order */
        $order = $this->orderFactory->create()->loadByIncrementIdAndStoreId($incrementId, (int) $payment['store_id']);

        if (!$order->getId() || !Config::isOwnMethod($order->getPayment()->getMethod())) {
            // The order is saved right after the payment address is created; ask PayGate to retry.
            return $this->reply(409, 'Order not ready, please retry');
        }

        // PayGate's RSA signature over the exact URL, before any payment value is trusted.
        $check = $this->signature->verify($this->request, (string) $payment['callback_url']);

        if (!$check['verified']) {
            $this->orderPayment->addNote($order, (string) __('[Security] Rejected a payment callback whose PayGate signature did not verify (%1). No order status was changed.', $check['reason']));

            return $this->reply(403, 'Invalid callback signature');
        }

        // Unconfirmed (pending) transactions never change the order; the confirmed callback follows.
        if ($this->param($params, 'pending') === '1') {
            return $this->reply(200, 'ok');
        }

        $paidCoin = strtolower($this->param($params, 'coin'));
        $valueCoin = $this->param($params, 'value_coin');
        $txidIn = $this->param($params, 'txid_in');
        $txidOut = $this->param($params, 'txid_out');
        $txidOut = Api::isTxid($txidOut) ? $txidOut : '';

        if (!Api::isCoinId($paidCoin) || !preg_match('/^\d{1,20}(\.\d{1,18})?$/', $valueCoin) || (float) $valueCoin <= 0 || !Api::isTxid($txidIn) || strpos($txidIn, ',') !== false) {
            return $this->reply(400, 'Invalid payment data');
        }

        // One callback at a time per order: a retry arriving while the first is still running waits.
        $lock = 'paygate_crypto_payment_' . $payment['entity_id'];

        if (!$this->lockManager->lock($lock, 20)) {
            return $this->reply(409, 'Busy, please retry');
        }

        try {
            $payment = $this->records->getByIncrementId($incrementId, (int) $payment['store_id']);
            $order = $this->orderFactory->create()->load($order->getId());

            return $this->process($order, $payment, $paidCoin, $valueCoin, $txidIn, $txidOut);
        } finally {
            $this->lockManager->unlock($lock);
        }
    }

    /**
     * @param Order $order reloaded under the order lock
     * @param array $payment payment record, reloaded under the order lock
     * @param string $paidCoin
     * @param string $valueCoin
     * @param string $txidIn
     * @param string $txidOut
     * @return Raw
     */
    private function process(Order $order, array $payment, $paidCoin, $valueCoin, $txidIn, $txidOut)
    {
        $entityId = (int) $payment['entity_id'];

        if ($payment['status'] === 'paid') {
            // Paid earlier but the order was not invoiced (e.g. an error while invoicing): finish it.
            if ($order->getState() !== Order::STATE_CANCELED && !(float) $order->getTotalPaid() && ($order->canInvoice() || $order->getState() === Order::STATE_HOLDED)) {
                $this->orderPayment->markPaid($order, (string) $payment['txid_out'] !== '' ? (string) $payment['txid_out'] : (string) $payment['txid_in'], (string) __('[Payment completed] Total received ~%1 %2. TXID: %3', $this->money($payment['received_total']), $payment['currency'], $payment['txid_in']));
                $order = $this->orderFactory->create()->load($order->getId());
            }

            // A new transaction after payment: note it once so a refund can be considered.
            if ($this->records->addExtraTxid($entityId, $txidIn)) {
                $this->orderPayment->addNote($order, (string) __('[Notice] Another payment of %1 %2 arrived after this order was paid. TXID: %3. Please review; a refund may be due.', $valueCoin, strtoupper($paidCoin), $txidIn));
            }

            return $this->reply(200, 'ok');
        }

        // This exact transaction was already counted.
        if (in_array($txidIn, explode(',', (string) $payment['txids']), true)) {
            return $this->reply(200, 'ok');
        }

        $currency = (string) $payment['currency'];
        $path = Api::coinPath($paidCoin);
        $apiHost = Config::normaliseHost((string) $payment['api_host'], Config::DEFAULT_API_DOMAIN);
        $info = $this->api->get($apiHost, $path . '/info.php');

        if (!isset($info['prices'][$currency]) || !is_numeric($info['prices'][$currency])) {
            return $this->reply(502, 'Could not value the payment, please retry');
        }

        $valueFiat = (float) $valueCoin * (float) $info['prices'][$currency];
        $required = (float) $payment['amount'] * (float) $payment['tolerance'];

        if ((int) $payment['fees']) {
            $fees = $this->api->get($apiHost, $path . '/fees.php');

            if (!isset($fees['estimated_cost_currency'][$currency]) || !is_numeric($fees['estimated_cost_currency'][$currency])) {
                return $this->reply(502, 'Could not value the payment, please retry');
            }

            $required += (float) $fees['estimated_cost_currency'][$currency];
        }

        $sameCoin = $payment['mode'] === 'coin' && $paidCoin === (string) $payment['coin'];

        $added = $this->records->addTransaction($entityId, [
            'paid_coin' => $paidCoin,
            'value_coin' => $valueCoin,
            'value_fiat' => $valueFiat,
            'same_coin' => $sameCoin,
            'txid_in' => $txidIn,
            'txid_out' => $txidOut,
        ]);

        if (!$added) {
            return $this->reply(200, 'ok');
        }

        $payment = $this->records->getByIncrementId((string) $payment['increment_id'], (int) $payment['store_id']);
        $received = (float) $payment['received_total'];

        // Rate lock: the exact coin amount quoted to the customer is honoured for 3 hours.
        $locked = $sameCoin
            && (int) $payment['quote_age'] <= self::RATE_LOCK
            && (float) $payment['received_coin'] + 0.000000005 >= (float) $payment['display_total'] * (float) $payment['tolerance'];

        $notice = '';

        if ($payment['mode'] === 'coin' && !$sameCoin) {
            $notice = (string) __('[Notice] Customer paid in %1 instead of %2; verifying the received value.', strtoupper($paidCoin), $payment['coin_label']) . ' ';
        }

        if ($order->getState() === Order::STATE_CANCELED) {
            $this->orderPayment->addNote($order, $notice . (string) __('[Attention] PayGate confirmed a payment of %1 %2 (~%3 %4) for this cancelled order. TXID: %5. Please review the order.', $valueCoin, strtoupper($paidCoin), $this->money($valueFiat), $currency, $txidIn));

            return $this->reply(200, 'ok');
        }

        if ($locked || $received + 0.00001 >= $required) {
            $this->records->setPaid($entityId);
            $this->orderPayment->markPaid($order, $txidOut !== '' ? $txidOut : $txidIn, $notice . (string) __('[Payment completed] Customer sent %1 %2 (total received ~%3 %4). TXID: %5', $valueCoin, strtoupper($paidCoin), $this->money($received), $currency, $txidIn));

            return $this->reply(200, 'ok');
        }

        $this->records->setUnderpaid($entityId);
        $this->orderPayment->holdForReview($order, $notice . (string) __('[Payment underpaid] Received %1 %2 (~%3 %4); total received ~%5 %6, required minimum: %7 %8. TXID: %9. The customer can send the rest to the same address; the order is on hold until then.', $valueCoin, strtoupper($paidCoin), $this->money($valueFiat), $currency, $this->money($received), $currency, $this->money($required), $currency, $txidIn));

        return $this->reply(200, 'ok');
    }

    /**
     * @param float $value
     * @return string
     */
    private function money($value)
    {
        return number_format((float) $value, 2, '.', '');
    }

    /**
     * @param array $params
     * @param string $key
     * @return string
     */
    private function param(array $params, $key)
    {
        return isset($params[$key]) && is_string($params[$key]) ? trim($params[$key]) : '';
    }

    /**
     * @param int $code
     * @param string $text
     * @return Raw
     */
    private function reply($code, $text)
    {
        $result = $this->rawFactory->create();
        $result->setHttpResponseCode($code);
        $result->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
        $result->setHeader('Cache-Control', 'no-store', true);
        $result->setContents($text);

        return $result;
    }
}
