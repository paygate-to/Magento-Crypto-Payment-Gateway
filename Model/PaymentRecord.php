<?php
/**
 * Crypto payment records (table paygate_crypto_payment), one per order.
 *
 * Updates that move money are single atomic SQL statements, so a repeated or concurrent callback
 * can never count a transaction twice or credit a paid order again.
 */
namespace PayGate\CryptoPayment\Model;

use Magento\Framework\App\ResourceConnection;

class PaymentRecord
{
    const TABLE = 'paygate_crypto_payment';

    /**
     * @var ResourceConnection
     */
    private $resource;

    public function __construct(ResourceConnection $resource)
    {
        $this->resource = $resource;
    }

    /**
     * @return \Magento\Framework\DB\Adapter\AdapterInterface
     */
    private function connection()
    {
        return $this->resource->getConnection('sales');
    }

    /**
     * @return string
     */
    private function table()
    {
        return $this->resource->getTableName(self::TABLE, 'sales');
    }

    /**
     * Payment record of an order, or []. quote_age is the age of the quote in seconds.
     *
     * @param string $incrementId
     * @param int|null $storeId null: any store
     * @return array
     */
    public function getByIncrementId($incrementId, $storeId = null)
    {
        $connection = $this->connection();
        $select = $connection->select()->from($this->table())->where('increment_id = ?', (string) $incrementId)->limit(1);

        if ($storeId !== null) {
            $select->where('store_id = ?', (int) $storeId);
        }

        $row = $connection->fetchRow($select);

        if (!$row) {
            return [];
        }

        $quotedAt = strtotime($row['quoted_at'] . ' UTC');
        $row['quote_age'] = $quotedAt ? max(0, time() - $quotedAt) : PHP_INT_MAX;

        return $row;
    }

    /**
     * Record of an order whose secret (callback nonce or payment page key) matches. Order numbers are
     * only unique per store, so every record with this number is checked.
     *
     * @param string $incrementId
     * @param string $field "nonce" or "status_key"
     * @param string $secret
     * @return array
     */
    public function findBySecret($incrementId, $field, $secret)
    {
        if ((string) $secret === '' || !in_array($field, ['nonce', 'status_key'], true)) {
            return [];
        }

        $connection = $this->connection();
        $rows = $connection->fetchAll($connection->select()->from($this->table(), ['entity_id', 'store_id', $field])->where('increment_id = ?', (string) $incrementId));

        foreach ($rows as $row) {
            if ((string) $row[$field] !== '' && hash_equals((string) $row[$field], (string) $secret)) {
                return $this->getByIncrementId($incrementId, (int) $row['store_id']);
            }
        }

        return [];
    }

    /**
     * Create the record of an order, or replace its quote while nothing has been received yet
     * (the same order placed again after an error).
     *
     * @param array $data
     * @return bool
     */
    public function save(array $data)
    {
        $connection = $this->connection();
        $fields = [
            'mode' => (string) $data['mode'],
            'coin' => isset($data['coin']) ? (string) $data['coin'] : '',
            'coin_label' => isset($data['coin_label']) ? (string) $data['coin_label'] : '',
            'address_in' => isset($data['address_in']) ? (string) $data['address_in'] : '',
            'payment_token' => isset($data['payment_token']) ? (string) $data['payment_token'] : '',
            'ipn_token' => isset($data['ipn_token']) ? (string) $data['ipn_token'] : '',
            'display_total' => isset($data['display_total']) ? (string) $data['display_total'] : '',
            'qr_code' => isset($data['qr_code']) ? (string) $data['qr_code'] : '',
            'amount' => (float) $data['amount'],
            'currency' => (string) $data['currency'],
            'tolerance' => (float) $data['tolerance'],
            'fees' => !empty($data['fees']) ? 1 : 0,
            'api_host' => (string) $data['api_host'],
            'nonce' => (string) $data['nonce'],
            'status_key' => (string) $data['status_key'],
            'callback_url' => (string) $data['callback_url'],
            'quoted_at' => gmdate('Y-m-d H:i:s'),
        ];

        $existing = $this->getByIncrementId($data['increment_id'], (int) $data['store_id']);

        if ($existing) {
            if ($existing['status'] !== 'pending' || (string) $existing['txids'] !== '') {
                return false;
            }

            $connection->update($this->table(), $fields, ['entity_id = ?' => (int) $existing['entity_id']]);

            return true;
        }

        $fields['increment_id'] = (string) $data['increment_id'];
        $fields['store_id'] = (int) $data['store_id'];
        $fields['status'] = 'pending';
        $fields['txids'] = '';

        return $connection->insert($this->table(), $fields) > 0;
    }

    /**
     * Add a confirmed blockchain transaction. Payments add up, so a customer who sent too little can
     * send the rest to the same address.
     *
     * @param int $entityId
     * @param array $data paid_coin, value_coin, value_fiat, same_coin, txid_in, txid_out
     * @return bool true only for the call that added the transaction
     */
    public function addTransaction($entityId, array $data)
    {
        $sql = 'UPDATE ' . $this->connection()->quoteIdentifier($this->table()) . ' SET'
            . ' received_total = received_total + :fiat,'
            . ' received_coin = received_coin + :coin,'
            . " txids = IF(txids IS NULL OR txids = '', :tx1, CONCAT(txids, ',', :tx2)),"
            . ' paid_coin = :paid, value_coin = :val, txid_in = :tx3, txid_out = :out'
            . " WHERE entity_id = :id AND status <> 'paid' AND (txids IS NULL OR FIND_IN_SET(:tx4, txids) = 0)";

        $statement = $this->connection()->query($sql, [
            'fiat' => number_format((float) $data['value_fiat'], 6, '.', ''),
            'coin' => $data['same_coin'] ? number_format((float) $data['value_coin'], 10, '.', '') : '0',
            'tx1' => (string) $data['txid_in'],
            'tx2' => (string) $data['txid_in'],
            'tx3' => (string) $data['txid_in'],
            'tx4' => (string) $data['txid_in'],
            'paid' => (string) $data['paid_coin'],
            'val' => (string) $data['value_coin'],
            'out' => (string) $data['txid_out'],
            'id' => (int) $entityId,
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * Mark the record paid. True only for the call that made the change.
     *
     * @param int $entityId
     * @return bool
     */
    public function setPaid($entityId)
    {
        return $this->connection()->update($this->table(), ['status' => 'paid'], ['entity_id = ?' => (int) $entityId, 'status <> ?' => 'paid']) > 0;
    }

    /**
     * Remember a transaction that arrived after the order was paid (so it is noted once).
     *
     * @param int $entityId
     * @param string $txid
     * @return bool true only the first time this transaction is seen
     */
    public function addExtraTxid($entityId, $txid)
    {
        $sql = 'UPDATE ' . $this->connection()->quoteIdentifier($this->table())
            . " SET txids = IF(txids IS NULL OR txids = '', :tx1, CONCAT(txids, ',', :tx2))"
            . " WHERE entity_id = :id AND (txids IS NULL OR FIND_IN_SET(:tx3, txids) = 0)";

        return $this->connection()->query($sql, ['tx1' => (string) $txid, 'tx2' => (string) $txid, 'tx3' => (string) $txid, 'id' => (int) $entityId])->rowCount() > 0;
    }

    /**
     * The order was cancelled: the payment page stops asking for a payment.
     *
     * @param string $incrementId
     * @param int $storeId
     * @return void
     */
    public function setCancelled($incrementId, $storeId)
    {
        $this->connection()->update(
            $this->table(),
            ['status' => 'cancelled'],
            ['increment_id = ?' => (string) $incrementId, 'store_id = ?' => (int) $storeId, 'status IN (?)' => ['pending', 'failed']]
        );
    }

    /**
     * Mark the record underpaid (more can still be sent to the same address).
     *
     * @param int $entityId
     * @return void
     */
    public function setUnderpaid($entityId)
    {
        $this->connection()->update($this->table(), ['status' => 'failed'], ['entity_id = ?' => (int) $entityId, 'status = ?' => 'pending']);
    }
}
