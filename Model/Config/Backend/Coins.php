<?php
/**
 * "Accepted Coins" setting: the coin table posted by the admin form (coin id => enabled, wallet),
 * stored as JSON with a label/chain/logo snapshot of each coin.
 *
 * Only coin ids from the live PayGate list (or already saved) are kept. If the coin list could not
 * be shown, nothing is posted for the table and the saved coins are kept as they are.
 */
namespace PayGate\CryptoPayment\Model\Config\Backend;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use PayGate\CryptoPayment\Model\Api;
use PayGate\CryptoPayment\Model\Config;

class Coins extends Value
{
    /**
     * @var Api
     */
    private $api;

    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        Api $api,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        $this->api = $api;
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $posted = $this->getValue();

        if (!is_array($posted)) {
            // Nothing posted for the table (coin list unavailable): keep what is saved.
            $saved = $this->getOldValue();
            $this->setValue(is_string($saved) && $saved !== '' ? $saved : '{}');

            return parent::beforeSave();
        }

        $saved = json_decode((string) $this->getOldValue(), true);
        $saved = is_array($saved) ? $saved : [];
        $apiDomain = Config::normaliseHost((string) $this->_config->getValue('payment/paygate_crypto_common/api_domain', $this->getScope() ?: 'default', $this->getScopeCode()), Config::DEFAULT_API_DOMAIN);
        $map = $this->api->getCoinMap($apiDomain, false) + $saved;
        $coins = [];
        $errors = [];

        foreach ($posted as $coinId => $row) {
            $coinId = (string) $coinId;

            if (!is_array($row) || !Api::isCoinId($coinId) || !isset($map[$coinId])) {
                continue;
            }

            $wallet = trim((string) (isset($row['wallet']) ? $row['wallet'] : ''));
            $enabled = !empty($row['enabled']);

            if ($wallet === '' && !$enabled) {
                continue;
            }

            if ($wallet !== '' && !Api::isAddress($wallet)) {
                $errors[] = __('The payout wallet for %1 looks invalid.', Api::coinLabel($map[$coinId]));
            }

            $coins[$coinId] = [
                'enabled' => $enabled ? 1 : 0,
                'wallet' => $wallet,
                'label' => isset($map[$coinId]['label']) ? (string) $map[$coinId]['label'] : strtoupper($coinId),
                'chain' => isset($map[$coinId]['chain']) ? (string) $map[$coinId]['chain'] : '',
                'logo' => isset($map[$coinId]['logo']) ? (string) $map[$coinId]['logo'] : '',
            ];
        }

        $usable = false;

        foreach ($coins as $coin) {
            $usable = $usable || ($coin['enabled'] && $coin['wallet'] !== '');
        }

        if ((int) $this->getFieldsetDataValue('active') && !$usable) {
            $errors[] = __('Individual coins: enable at least one coin and enter its payout wallet address, otherwise no cryptocurrency can be offered at checkout.');
        }

        if ($errors) {
            throw new LocalizedException(__('%1', implode(' ', array_map('strval', $errors))));
        }

        ksort($coins);
        $this->setValue((string) json_encode($coins));

        return parent::beforeSave();
    }
}
