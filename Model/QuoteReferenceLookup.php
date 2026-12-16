<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Reads what the quote reference check needs about the quotes a purchase order names: their store, the PunchOut
 * session that created them, and which of their lines were already ordered.
 *
 * Reads the tables directly. Magento_PunchOut's repository returns one punchout_quote row per quote, but a quote can
 * have several: one for the session that created it, and one for every edit or inspect session that later named it.
 */
class QuoteReferenceLookup
{
    /**
     * Magento_PunchOut treats every start operation other than these as a create (Model/Session.php).
     */
    private const NON_CREATING_OPERATIONS = ['edit', 'inspect'];

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var Json
     */
    private $json;

    /**
     * @param ResourceConnection $resource
     * @param Json $json
     */
    public function __construct(ResourceConnection $resource, Json $json)
    {
        $this->resource = $resource;
        $this->json = $json;
    }

    /**
     * @param int[] $quoteIds
     * @return array<int, int> store id by quote id, for the quotes that exist
     */
    public function getQuoteStoreIds(array $quoteIds): array
    {
        $connection = $this->resource->getConnection('checkout');
        $select = $connection->select()
            ->from($this->resource->getTableName('quote', 'checkout'), ['entity_id', 'store_id'])
            ->where('entity_id IN (?)', $quoteIds);
        $result = [];
        foreach ($connection->fetchPairs($select) as $quoteId => $storeId) {
            $result[(int) $quoteId] = (int) $storeId;
        }
        return $result;
    }

    /**
     * A quote counts as created by PunchOut when a punchout_quote row binds it to a session that started with a
     * create operation. Rows written by edit or inspect sessions do not count: those sessions take their quote id
     * from the request, so they can be bound to a quote PunchOut never created.
     *
     * @param int[] $quoteIds
     * @return array<int, array> by quote id, the params of the latest create session bound to it; quotes no create
     *     session is bound to are left out
     */
    public function getPunchoutCreateParams(array $quoteIds): array
    {
        $connection = $this->resource->getConnection('checkout');
        $select = $connection->select()
            ->from($this->resource->getTableName('punchout_quote', 'checkout'), ['entity_id', 'quote_id', 'params'])
            ->where('quote_id IN (?)', $quoteIds)
            ->order('entity_id ASC');
        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $params = $this->getCreatingSessionParams($row['params'] ?? null);
            if ($params !== null) {
                $result[(int) $row['quote_id']] = $params;
            }
        }
        return $result;
    }

    /**
     * @param int[] $quoteItemIds
     * @return array<int, array{quote_id: int, sku: string}> by quote item id, for the items that exist
     */
    public function getQuoteItems(array $quoteItemIds): array
    {
        $connection = $this->resource->getConnection('checkout');
        $select = $connection->select()
            ->from($this->resource->getTableName('quote_item', 'checkout'), ['item_id', 'quote_id', 'sku'])
            ->where('item_id IN (?)', $quoteItemIds);
        $result = [];
        foreach ($connection->fetchAll($select) as $row) {
            $result[(int) $row['item_id']] = ['quote_id' => (int) $row['quote_id'], 'sku' => (string) $row['sku']];
        }
        return $result;
    }

    /**
     * Item level, like the check SalesService runs when it builds the order: a cart can be ordered in parts, by
     * several purchase orders or a change order, so only lines that were already ordered count.
     *
     * @param int[] $quoteItemIds
     * @return int[] the quote item ids an order item was already placed from
     */
    public function getOrderedQuoteItemIds(array $quoteItemIds): array
    {
        $connection = $this->resource->getConnection('sales');
        $select = $connection->select()
            ->distinct()
            ->from($this->resource->getTableName('sales_order_item', 'sales'), ['quote_item_id'])
            ->where('quote_item_id IN (?)', $quoteItemIds);
        return array_map('intval', $connection->fetchCol($select));
    }

    /**
     * Rows whose params cannot be read do not count, so an unreadable row never lets a quote through.
     *
     * @param string|null $serializedParams
     * @return array|null the params, or null when the row is not a create session
     */
    private function getCreatingSessionParams(?string $serializedParams): ?array
    {
        if ($serializedParams === null || $serializedParams === '') {
            return null;
        }
        try {
            $params = $this->json->unserialize($serializedParams);
        } catch (\InvalidArgumentException $e) {
            return null;
        }
        if (!is_array($params)) {
            return null;
        }
        return in_array((string) ($params['operation'] ?? ''), self::NON_CREATING_OPERATIONS, true) ? null : $params;
    }
}
