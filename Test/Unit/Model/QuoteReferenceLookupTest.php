<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Model\QuoteReferenceLookup;

class QuoteReferenceLookupTest extends TestCase
{
    /**
     * @var AdapterInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $connection;

    /**
     * @var string[]
     */
    private $connectionNames = [];

    /**
     * @var QuoteReferenceLookup
     */
    private $lookup;

    protected function setUp(): void
    {
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('distinct')->willReturnSelf();
        $select->method('order')->willReturnSelf();
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('select')->willReturn($select);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturnCallback(function ($name) {
            $this->connectionNames[] = $name;
            return $this->connection;
        });
        $resource->method('getTableName')->willReturnArgument(0);

        $this->lookup = new QuoteReferenceLookup($resource, new Json());
    }

    public function testOnlyCreateSessionsCount(): void
    {
        $this->connection->method('fetchAll')->willReturn([
            ['entity_id' => '1', 'quote_id' => '10', 'params' => json_encode(['operation' => 'create'])],
            // Magento_PunchOut treats a start without an operation as a create.
            ['entity_id' => '2', 'quote_id' => '11', 'params' => json_encode(['body' => []])],
            ['entity_id' => '3', 'quote_id' => '12', 'params' => json_encode(['operation' => 'edit'])],
            ['entity_id' => '4', 'quote_id' => '13', 'params' => json_encode(['operation' => 'inspect'])],
            ['entity_id' => '5', 'quote_id' => '14', 'params' => 'not json'],
            ['entity_id' => '6', 'quote_id' => '15', 'params' => null],
            ['entity_id' => '7', 'quote_id' => '15', 'params' => json_encode('a string')],
            // An edit session on a PunchOut cart adds a row; the create row still counts.
            ['entity_id' => '8', 'quote_id' => '16', 'params' => json_encode(['operation' => 'create', 'n' => 1])],
            ['entity_id' => '9', 'quote_id' => '16', 'params' => json_encode(['operation' => 'edit'])],
        ]);

        $result = $this->lookup->getPunchoutCreateParams([10, 11, 12, 13, 14, 15, 16]);

        ksort($result);
        $this->assertSame([10, 11, 16], array_keys($result));
        $this->assertSame(['operation' => 'create', 'n' => 1], $result[16]);
        $this->assertSame(['checkout'], $this->connectionNames);
    }

    public function testTheLatestCreateSessionWins(): void
    {
        // Rows come back in entity_id order.
        $this->connection->method('fetchAll')->willReturn([
            ['entity_id' => '1', 'quote_id' => '10', 'params' => json_encode(['operation' => 'create', 'n' => 1])],
            ['entity_id' => '2', 'quote_id' => '10', 'params' => json_encode(['operation' => 'create', 'n' => 2])],
        ]);

        $this->assertSame([10 => ['operation' => 'create', 'n' => 2]], $this->lookup->getPunchoutCreateParams([10]));
    }

    public function testGetQuoteStoreIds(): void
    {
        $this->connection->method('fetchPairs')->willReturn(['10' => '1', '11' => '2']);

        $this->assertSame([10 => 1, 11 => 2], $this->lookup->getQuoteStoreIds([10, 11, 12]));
    }

    public function testGetQuoteItems(): void
    {
        $this->connection->method('fetchAll')->willReturn([
            ['item_id' => '7', 'quote_id' => '10', 'sku' => 'A'],
        ]);

        $this->assertSame([7 => ['quote_id' => 10, 'sku' => 'A']], $this->lookup->getQuoteItems([7, 8]));
        $this->assertSame(['checkout'], $this->connectionNames);
    }

    public function testGetOrderedQuoteItemIdsReadsTheSalesConnection(): void
    {
        $this->connection->method('fetchCol')->willReturn(['10']);

        $this->assertSame([10], $this->lookup->getOrderedQuoteItemIds([10, 11]));
        $this->assertSame(['sales'], $this->connectionNames);
    }
}
