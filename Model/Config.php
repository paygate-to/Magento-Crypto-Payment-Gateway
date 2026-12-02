<?php
/**
 * Settings of the PayGate.to crypto payment methods.
 */
namespace PayGate\CryptoPayment\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    const METHOD_COIN = 'paygate_crypto';
    const METHOD_MULTI = 'paygate_crypto_multi';

    /** Order status "Awaiting crypto payment" (state: Pending Payment), see Setup/Patch/Data/AddPendingStatus. */
    const PENDING_STATUS = 'paygate_crypto_pending';


    /** Payout wallet per network family accepted by crypto/multi-hosted-wallet.php */
    const MULTI_WALLETS = ['evm', 'btc', 'bitcoincash', 'ltc', 'doge', 'solana', 'trc20', 'xmr', 'zec', 'ton', 'xrp'];

    /** Underpaid tolerance: share of the order total that must arrive. */
    const TOLERANCES = [
        '1' => '0%',
        '0.99' => '1%',
        '0.98' => '2%',
        '0.97' => '3%',
        '0.96' => '4%',
        '0.95' => '5%',
        '0.94' => '6%',
        '0.93' => '7%',
        '0.92' => '8%',
        '0.91' => '9%',
        '0.90' => '10%',
    ];

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    public function __construct(ScopeConfigInterface $scopeConfig)
    {
        $this->scopeConfig = $scopeConfig;
    }

    /**
     * @param string $method
     * @return bool
     */
    public static function isOwnMethod($method)
    {
        return in_array((string) $method, [self::METHOD_COIN, self::METHOD_MULTI], true);
    }

    /**
     * @param string $path
     * @param int|null $storeId
     * @return string
     */
    private function value($path, $storeId)
    {
        return trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId));
    }

    /**
     * @param string $method
     * @param string $field
     * @param int|null $storeId
     * @return string
     */
    public function getMethodValue($method, $field, $storeId = null)
    {
        return $this->value('payment/' . $method . '/' . $field, $storeId);
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getApiDomain($storeId = null)
    {
        return self::apiHost($this->value('payment/paygate_crypto_common/api_domain', $storeId));
    }

    /**
     * @param int|null $storeId
     * @return string
     */
    public function getCheckoutDomain($storeId = null)
    {
        return self::checkoutHost($this->getMethodValue(self::METHOD_MULTI, 'checkout_domain', $storeId));
    }

    /**
     * API host for an "API Domain" value: a dedicated PayGate endpoint (api-….paygate.to) or your
     * own API domain. The shared api.paygate.to no longer accepts store traffic: '' when not set up.
     *
     * @param string $value
     * @return string
     */
    public static function apiHost($value)
    {
        $host = self::normaliseHost($value, '');

        if (preg_match('/^api-(?:[a-z0-9]{1,34}-)?[0-9a-f]{24}\.paygate\.to$/', $host)) {
            return $host;
        }

        return self::isPayGateHost($host) ? '' : $host;
    }

    /**
     * Your own checkout domain; PayGate addresses such as checkout.paygate.to are not accepted ('' when not set up).
     *
     * @param string $value
     * @return string
     */
    public static function checkoutHost($value)
    {
        $host = self::normaliseHost($value, '');

        return self::isPayGateHost($host) ? '' : $host;
    }

    /**
     * PayGate's own addresses (paygate.to / paygate.sbs and their subdomains).
     *
     * @param string $host
     * @return bool
     */
    public static function isPayGateHost($host)
    {
        return $host === 'paygate.to' || $host === 'paygate.sbs' || (bool) preg_match('/\.paygate\.(to|sbs)$/', (string) $host);
    }

    /**
     * @param int|null $storeId
     * @return float between 0.90 and 1
     */
    public function getTolerance($storeId = null)
    {
        $tolerance = $this->value('payment/paygate_crypto_common/tolerance', $storeId);

        return isset(self::TOLERANCES[$tolerance]) ? (float) $tolerance : 0.99;
    }

    /**
     * @param int|null $storeId
     * @return bool
     */
    public function customerPaysFees($storeId = null)
    {
        return (bool) (int) $this->value('payment/paygate_crypto_common/fees', $storeId);
    }

    /**
     * Saved per-coin configuration: id => [enabled, wallet, label, chain, logo].
     *
     * @param int|null $storeId
     * @return array
     */
    public function getCoinConfig($storeId = null)
    {
        $config = json_decode($this->getMethodValue(self::METHOD_COIN, 'coins', $storeId), true);

        return is_array($config) ? $config : [];
    }

    /**
     * Coins that are ticked AND have a payout wallet, with their API path.
     *
     * @param int|null $storeId
     * @return array
     */
    public function getEnabledCoins($storeId = null)
    {
        $coins = [];

        foreach ($this->getCoinConfig($storeId) as $coinId => $coin) {
            $coinId = (string) $coinId;

            if (is_array($coin) && Api::isCoinId($coinId) && !empty($coin['enabled']) && !empty($coin['wallet']) && Api::isAddress((string) $coin['wallet'])) {
                $coin['id'] = $coinId;
                $coin['path'] = Api::coinPath($coinId);
                $coins[$coinId] = $coin;
            }
        }

        return $coins;
    }

    /**
     * Configured Multicoin payout wallets, keyed by network family.
     *
     * @param int|null $storeId
     * @return array
     */
    public function getMultiWallets($storeId = null)
    {
        $wallets = [];

        foreach (self::MULTI_WALLETS as $family) {
            $wallet = $this->getMethodValue(self::METHOD_MULTI, 'wallet_' . $family, $storeId);

            if ($wallet !== '' && Api::isAddress($wallet)) {
                $wallets[$family] = $wallet;
            }
        }

        return $wallets;
    }

    /**
     * Normalise a domain setting to a bare host name. Anything that is not a plain host name gives
     * $default.
     *
     * @param string $value
     * @param string $default
     * @return string
     */
    public static function normaliseHost($value, $default)
    {
        $host = strtolower(trim((string) $value));
        $host = (string) preg_replace('#^https?://#', '', $host);
        $parts = explode('/', $host, 2);
        $host = rtrim($parts[0], '.');

        if ($host === '' || !preg_match('/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $host)) {
            return $default;
        }

        return $host;
    }
}
