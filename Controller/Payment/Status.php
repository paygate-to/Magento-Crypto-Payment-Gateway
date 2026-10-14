<?php
/**
 * Live payment status (JSON) for the payment box. Needs the order number and its payment key.
 */
namespace PayGate\CryptoPayment\Controller\Payment;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use PayGate\CryptoPayment\Model\PaymentRecord;
use PayGate\CryptoPayment\Model\PaymentView;

class Status implements HttpGetActionInterface
{
    /**
     * @var RequestInterface
     */
    private $request;

    /**
     * @var JsonFactory
     */
    private $jsonFactory;

    /**
     * @var PaymentRecord
     */
    private $records;

    /**
     * @var PaymentView
     */
    private $view;

    public function __construct(RequestInterface $request, JsonFactory $jsonFactory, PaymentRecord $records, PaymentView $view)
    {
        $this->request = $request;
        $this->jsonFactory = $jsonFactory;
        $this->records = $records;
        $this->view = $view;
    }

    /**
     * @return Json
     */
    public function execute()
    {
        $order = (string) $this->request->getParam('order');
        $key = (string) $this->request->getParam('key');
        $record = preg_match('/^[\x21-\x7E]{1,50}$/', $order) ? $this->records->findBySecret($order, 'status_key', $key) : [];

        if (!$record) {
            $data = ['status' => 'unknown', 'message' => ''];
        } else {
            $data = ['status' => (string) $record['status'], 'message' => $this->view->statusMessage($record)];
        }

        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store', true);

        return $result->setData($data);
    }
}
