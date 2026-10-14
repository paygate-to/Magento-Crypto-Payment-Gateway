<?php
/**
 * A payout wallet address (any network). Empty means the network is not accepted.
 */
namespace PayGate\CryptoPayment\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;
use PayGate\CryptoPayment\Model\Api;

class Address extends Value
{
    /**
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $address = trim((string) $this->getValue());
        $this->setValue($address);

        if ($address !== '' && !Api::isAddress($address)) {
            $label = $this->getData('field_config/label');

            throw new LocalizedException(__('Multicoin: the wallet "%1" looks invalid.', $label ? (string) $label : $this->getPath()));
        }

        return parent::beforeSave();
    }
}
