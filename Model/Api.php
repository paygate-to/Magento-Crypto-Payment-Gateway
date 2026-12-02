<?php
/**
 * PayGate.to crypto API client.
 *
 * - API host: the merchant's dedicated API endpoint (e.g. api-yourshop-1a2b….paygate.to) or own API
 *   domain from the "API Domain" setting. The shared api.paygate.to no longer accepts store traffic;
 *   with no host set, no request is made.
 * - Coin list: the live list from crypto/info.php, flattened into one map keyed by coin id
 *   ("btc", "erc20_usdc", "avax-c_usdc.e"); the API path of a coin is its id with "_" replaced by "/".
 *   Cached for an hour; the last known list is kept if PayGate cannot be reached.
 * See https://paygate.to/docs/crypto-payment-api/
 */
namespace PayGate\CryptoPayment\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\HTTP\Client\CurlFactory;

class Api
{
    const CACHE_TAG = 'PAYGATE_CRYPTO';

    /**
     * @var CurlFactory
     */
    private $curlFactory;

    /**
     * @var CacheInterface
     */
    private $cache;

    public function __construct(CurlFactory $curlFactory, CacheInterface $cache)
    {
        $this->curlFactory = $curlFactory;
        $this->cache = $cache;
    }

    /**
     * GET https://{host}/crypto/{path}?{query} and decode the JSON answer.
     *
     * @param string $host
     * @param string $path e.g. "info.php" or "erc20/usdc/convert.php"
     * @param array $query unencoded values
     * @return array|null
     */
    public function get($host, $path, array $query = [])
    {
        if ((string) $host === '') {
            return null;
        }

        $url = 'https://' . $host . '/crypto/' . ltrim($path, '/');

        if ($query) {
            $url .= '?' . http_build_query(array_map('strval', $query), '', '&', PHP_QUERY_RFC3986);
        }

        return $this->request($url, null);
    }

    /**
     * POST a JSON body to https://{host}/crypto/{path} and decode the JSON answer.
     *
     * @param string $host
     * @param string $path
     * @param array $payload
     * @return array|null
     */
    public function postJson($host, $path, array $payload)
    {
        if ((string) $host === '') {
            return null;
        }

        return $this->request('https://' . $host . '/crypto/' . ltrim($path, '/'), (string) json_encode($payload));
    }

    /**
     * @param string $url
     * @param string|null $jsonBody POST body, or null for GET
     * @return array|null null on a network error, a non-2xx status or a non-JSON answer
     */
    private function request($url, $jsonBody)
    {
        try {
            $curl = $this->curlFactory->create();
            $curl->setTimeout(30);
            $curl->setOption(CURLOPT_CONNECTTIMEOUT, 15);
            $curl->setOption(CURLOPT_FOLLOWLOCATION, false);
            $curl->setOption(CURLOPT_SSL_VERIFYPEER, true);
            $curl->setOption(CURLOPT_SSL_VERIFYHOST, 2);
            $curl->addHeader('Accept', 'application/json');
            $curl->addHeader('User-Agent', 'Magento-PayGate-Crypto/1.0');

            if ($jsonBody === null) {
                $curl->get($url);
            } else {
                $curl->addHeader('Content-Type', 'application/json');
                $curl->post($url, $jsonBody);
            }

            $status = (int) $curl->getStatus();
            $body = (string) $curl->getBody();
        } catch (\Exception $e) {
            return null;
        }

        if ($status < 200 || $status >= 300) {
            return null;
        }

        $data = json_decode($body, true);

        return is_array($data) ? $data : null;
    }

    /**
     * Live coin list, cached for an hour. When PayGate cannot be reached the last known list is used.
     *
     * @param string $host
     * @param bool $force skip the one-hour cache
     * @return array coin id => [id, ticker, chain, label, logo, path]
     */
    public function getCoinMap($host, $force = false)
    {
        $freshKey = 'paygate_crypto_coins_' . md5($host);
        $staleKey = $freshKey . '_last';

        if (!$force) {
            $cached = json_decode((string) $this->cache->load($freshKey), true);

            if (is_array($cached) && $cached) {
                return $cached;
            }
        }

        $data = $this->get($host, 'info.php');
        $map = is_array($data) ? self::flattenCoins($data) : [];

        if ($map) {
            $json = (string) json_encode($map);
            $this->cache->save($json, $freshKey, [self::CACHE_TAG], 3600);
            $this->cache->save($json, $staleKey, [self::CACHE_TAG], 30 * 86400);

            return $map;
        }

        $stale = json_decode((string) $this->cache->load($staleKey), true);

        return is_array($stale) ? $stale : [];
    }

    /**
     * Flatten the crypto/info.php answer into a coin map keyed by coin id.
     *
     * @param array $data
     * @return array
     */
    public static function flattenCoins(array $data)
    {
        $map = [];

        foreach ($data as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }

            if (isset($entry['ticker'])) {
                $coin = self::coinEntry('', $entry);

                if ($coin) {
                    $map[$coin['id']] = $coin;
                }

                continue;
            }

            foreach ($entry as $child) {
                if (is_array($child) && isset($child['ticker'])) {
                    $coin = self::coinEntry((string) $key, $child);

                    if ($coin) {
                        $map[$coin['id']] = $coin;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * @param string $chain
     * @param array $entry
     * @return array|null
     */
    private static function coinEntry($chain, array $entry)
    {
        $ticker = strtolower((string) $entry['ticker']);
        $chain = strtolower($chain);
        $id = $chain !== '' ? $chain . '_' . $ticker : $ticker;

        if (!self::isCoinId($id)) {
            return null;
        }

        $logo = isset($entry['logo']) ? (string) $entry['logo'] : '';

        if (!preg_match('#^https://[^\s"\'<>]+$#i', $logo)) {
            $logo = '';
        }

        return [
            'id' => $id,
            'ticker' => $ticker,
            'chain' => $chain,
            'label' => isset($entry['coin']) ? (string) $entry['coin'] : strtoupper($ticker),
            'logo' => $logo,
            'path' => self::coinPath($id),
        ];
    }

    /**
     * A coin id as used by PayGate: lowercase letters, digits, "." and "-", with one optional "_".
     *
     * @param string $id
     * @return bool
     */
    public static function isCoinId($id)
    {
        $id = (string) $id;

        return (bool) preg_match('/^[a-z0-9.-]{1,32}(_[a-z0-9.-]{1,32})?$/', $id) && strpos($id, '..') === false;
    }

    /**
     * API path of a coin id ("erc20_usdc" -> "erc20/usdc").
     *
     * @param string $id
     * @return string
     */
    public static function coinPath($id)
    {
        return str_replace('_', '/', strtolower((string) $id));
    }

    /**
     * Display label, e.g. "USD Coin (ERC20)".
     *
     * @param array $coin
     * @return string
     */
    public static function coinLabel(array $coin)
    {
        $label = isset($coin['label']) ? (string) $coin['label'] : '';

        if (!empty($coin['chain'])) {
            $label .= ' (' . strtoupper((string) $coin['chain']) . ')';
        }

        return $label;
    }

    /**
     * A wallet or pay-in address that is safe to store and display. An XRP Ledger wallet may end
     * with a destination tag: r...?dt=777.
     *
     * @param string $address
     * @return bool
     */
    public static function isAddress($address)
    {
        return (bool) preg_match('#^[A-Za-z0-9:._+/=-]{8,200}(\?dt=[0-9]{1,10})?$#', (string) $address);
    }

    /**
     * A blockchain transaction id as sent in a callback.
     *
     * @param string $txid
     * @return bool
     */
    public static function isTxid($txid)
    {
        return (bool) preg_match('#^[A-Za-z0-9:._+/=-]{1,255}$#', (string) $txid);
    }

    /**
     * Coin amount without trailing zeros, e.g. "0.00123".
     *
     * @param float $value
     * @return string
     */
    public static function coinAmount($value)
    {
        return rtrim(rtrim(number_format((float) $value, 8, '.', ''), '0'), '.');
    }
}
