<?php
/**
 * Crypto payment details on the order, invoice and credit memo pages and in the order e-mails.
 *
 * Customers (order e-mail, account) see what to pay and a link to the payment page while the order
 * is unpaid. The admin also sees the payment status, amounts received and transaction ids.
 */
namespace PayGate\CryptoPayment\Block;

use Magento\Framework\App\Area;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\Template\Context;
use Magento\Payment\Block\Info as BaseInfo;
use Magento\Sales\Model\Order\Payment;
use PayGate\CryptoPayment\Model\PaymentRecord;
use PayGate\CryptoPayment\Model\PaymentView;

class Info extends BaseInfo
{
    /**
     * @var string
     */
    protected $_template = 'PayGate_CryptoPayment::info/crypto.phtml';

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

    public function __construct(Context $context, PaymentRecord $records, PaymentView $view, array $data = [])
    {
        $this->records = $records;
        $this->view = $view;
        parent::__construct($context, $data);
    }

    /**
     * Payment record of the order, or [].
     *
     * @return array
     */
    public function getRecord()
    {
        if ($this->record === null) {
            $this->record = [];
            $info = $this->getInfo();

            if ($info instanceof Payment && $info->getOrder() && $info->getOrder()->getIncrementId()) {
                $order = $info->getOrder();
                $this->record = $this->records->getByIncrementId((string) $order->getIncrementId(), (int) $order->getStoreId());
            }
        }

        return $this->record;
    }

    /**
     * @return bool
     */
    private function isAdminView()
    {
        return !$this->getIsSecureMode() && $this->_appState->getAreaCode() === Area::AREA_ADMINHTML;
    }

    /**
     * Link to the payment page while the order is unpaid (customer-facing only).
     *
     * @return string
     */
    public function getPaymentPageUrl()
    {
        $record = $this->getRecord();

        if (!$record || !PaymentView::isPayable($record) || $this->isAdminView()) {
            return '';
        }

        return $this->view->viewUrl($record);
    }

    /**
     * @param DataObject|array|null $transport
     * @return DataObject
     */
    protected function _prepareSpecificInformation($transport = null)
    {
        $transport = parent::_prepareSpecificInformation($transport);
        $record = $this->getRecord();

        if (!$record) {
            return $transport;
        }

        $data = [];

        if (!$this->isAdminView() && !PaymentView::isPayable($record)) {
            // Paid or cancelled: the customer only needs the payment method title.
            return $transport;
        }

        if ($record['mode'] === 'coin') {
            $data[(string) __('Amount due')] = $record['display_total'] . ' ' . $record['coin_label'];
            $data[(string) __('Payment address')] = (string) $record['address_in'];
        }

        if ($this->isAdminView()) {
            $statuses = ['pending' => __('Waiting for payment'), 'failed' => __('Underpaid'), 'paid' => __('Paid'), 'cancelled' => __('Cancelled')];
            $data[(string) __('Crypto payment')] = $record['mode'] === 'coin' ? (string) __('Individual coin') : (string) __('Multicoin (hosted checkout)');
            $data[(string) __('Status')] = isset($statuses[$record['status']]) ? (string) $statuses[$record['status']] : (string) $record['status'];

            if ((float) $record['received_total'] > 0) {
                $data[(string) __('Received')] = number_format((float) $record['received_total'], 2, '.', '') . ' ' . $record['currency'];
            }

            if ((string) $record['txids'] !== '') {
                $data[(string) __('Transactions')] = str_replace(',', "\n", (string) $record['txids']);
            }

            if ((string) $record['txid_out'] !== '') {
                $data[(string) __('Last payout TXID')] = (string) $record['txid_out'];
            }

            if ((string) $record['ipn_token'] !== '') {
                $data[(string) __('IPN token (for PayGate support)')] = (string) $record['ipn_token'];
            }
        }

        return $transport->addData($data);
    }
}
