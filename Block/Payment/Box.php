<?php
/**
 * Crypto payment box: on the order confirmation page (the order just placed) and on the payment
 * page (the record is set by the controller).
 */
namespace PayGate\CryptoPayment\Block\Payment;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use PayGate\CryptoPayment\Model\Config;
use PayGate\CryptoPayment\Model\PaymentRecord;
use PayGate\CryptoPayment\Model\PaymentView;

class Box extends Template
{
    /**
     * @var CheckoutSession
     */
    private $checkoutSession;

    /**
     * @var PaymentRecord
     */
    private $records;

    /**
     * @var PaymentView
     */
    private $view;

    /**
     * @var array|null
     */
    private $record;

    public function __construct(Context $context, CheckoutSession $checkoutSession, PaymentRecord $records, PaymentView $view, array $data = [])
    {
        $this->checkoutSession = $checkoutSession;
        $this->records = $records;
        $this->view = $view;
        parent::__construct($context, $data);
    }

    /**
     * @return array record, or []
     */
    public function getRecord()
    {
        if ($this->record !== null) {
            return $this->record;
        }

        $record = $this->getData('record');

        if (!is_array($record)) {
            $record = [];
            $order = $this->checkoutSession->getLastRealOrder();

            if ($order && $order->getId() && Config::isOwnMethod($order->getPayment()->getMethod())) {
                $record = $this->records->getByIncrementId((string) $order->getIncrementId(), (int) $order->getStoreId());
            }
        }

        $this->record = $record ?: [];

        return $this->record;
    }

    /**
     * @return string
     */
    public function getStatusMessage()
    {
        return $this->view->statusMessage($this->getRecord());
    }

    /**
     * @return string
     */
    public function getHostedUrl()
    {
        return $this->view->hostedUrl($this->getRecord());
    }

    /**
     * @return string
     */
    public function getViewUrl()
    {
        return $this->view->viewUrl($this->getRecord());
    }

    /**
     * @return string
     */
    public function getStatusUrl()
    {
        return $this->view->statusUrl($this->getRecord());
    }

    /**
     * "Please send {amount} {coin} to the following address:" with the amount and coin in bold.
     *
     * @return string escaped HTML
     */
    public function getSendHtml()
    {
        $record = $this->getRecord();
        $text = $this->escapeHtml(__('Please send %1 %2 to the following address:', '%amount%', '%coin%'));

        return strtr($text, [
            '%amount%' => '<strong>' . $this->escapeHtml((string) $record['display_total']) . '</strong>',
            '%coin%' => '<strong>' . $this->escapeHtml((string) $record['coin_label']) . '</strong>',
        ]);
    }

    /**
     * True on the dedicated payment page (the link to it is then not shown).
     *
     * @return bool
     */
    public function isPaymentPage()
    {
        return is_array($this->getData('record'));
    }

    /**
     * @return string
     */
    protected function _toHtml()
    {
        return $this->getRecord() ? parent::_toHtml() : '';
    }
}
