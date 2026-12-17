<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Model\Validator;

use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Punchout2Go\PurchaseOrder\Api\HeaderInterface;
use Punchout2Go\PurchaseOrder\Api\PunchoutData\QuoteItemInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Model\PunchoutBuyerMatcher;
use Punchout2Go\PurchaseOrder\Model\QuoteReferenceLookup;
use Punchout2Go\PurchaseOrder\Model\Validator\QuoteReferenceValidator;

/**
 * Layout used below, unless a test says otherwise: quotes 100 and 101 are PunchOut carts of store view 1 (website 1;
 * store view 2 is also in website 1, store view 3 in website 2), no line was ordered, both carts were created by buyer
 * AN0100, and the purchase order comes from AN0100. Line n of quote Q names quote item Q * 10 + n, which belongs to
 * quote Q.
 */
class QuoteReferenceValidatorTest extends TestCase
{
    private const STORE_ID = 1;

    /**
     * @var array<int, int>
     */
    private $quoteStores = [100 => self::STORE_ID, 101 => self::STORE_ID];

    /**
     * @var array<int, array> params of the create session, by quote id
     */
    private $createParams;

    /**
     * @var string
     */
    private $orderFromIdentity = 'AN0100';

    /**
     * @var array<int, int> quote id by quote item id
     */
    private $itemQuotes = [];

    /**
     * @var int[] quote item ids already ordered
     */
    private $ordered = [];

    /**
     * @var array<int, int[]> the quote item ids of each ordered-lines lookup
     */
    private $orderedLookups = [];

    /**
     * @var bool|int[] true, or the store views where Allow Reorder is on
     */
    private $allowReorder = false;

    /**
     * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $logger;

    /**
     * @var QuoteReferenceValidator
     */
    private $validator;

    protected function setUp(): void
    {
        $lookup = $this->createMock(QuoteReferenceLookup::class);
        $lookup->method('getQuoteStoreIds')->willReturnCallback(function (array $ids) {
            return array_intersect_key($this->quoteStores, array_flip($ids));
        });
        $this->createParams = [100 => self::createParams('AN0100'), 101 => self::createParams('AN0100')];
        $lookup->method('getPunchoutCreateParams')->willReturnCallback(function (array $ids) {
            return array_intersect_key($this->createParams, array_flip($ids));
        });
        foreach ([100, 101] as $quoteId) {
            for ($n = 1; $n <= 3; $n++) {
                $this->itemQuotes[$quoteId * 10 + $n] = $quoteId;
            }
        }
        $lookup->method('getItemQuoteIds')->willReturnCallback(function (array $ids) {
            return array_intersect_key($this->itemQuotes, array_flip($ids));
        });
        $lookup->method('getOrderedQuoteItemIds')->willReturnCallback(function (array $ids) {
            $this->orderedLookups[] = $ids;
            return array_values(array_intersect($this->ordered, $ids));
        });

        $helper = $this->createMock(Data::class);
        $helper->method('isAllowedReorder')->willReturnCallback(function ($storeId) {
            return $this->allowReorder === true || in_array($storeId, (array) $this->allowReorder, true);
        });

        $resultFactory = $this->createMock(ValidationResultFactory::class);
        $resultFactory->method('create')->willReturnCallback(function (array $data) {
            return new ValidationResult($data['errors']);
        });

        $this->logger = $this->createMock(LoggerInterface::class);
        $this->validator = new QuoteReferenceValidator(
            $lookup,
            new PunchoutBuyerMatcher(),
            $helper,
            $resultFactory,
            $this->logger,
            $this->storeManager()
        );
        $this->validator->setStoreId(self::STORE_ID);
    }

    public function testAcceptsAPunchoutCartOfThisStoreView(): void
    {
        $this->logger->expects($this->never())->method('error');

        $this->assertSame([], $this->validate([100, 100]));
    }

    public function testAcceptsLinesFromSeveralPunchoutCarts(): void
    {
        $this->assertSame([], $this->validate([100, 101]));
    }

    /**
     * Each case replaces one property of the layout above.
     *
     * @return array
     */
    public static function refusalProvider(): array
    {
        return [
            'quote does not exist' => [['quoteStores' => [101 => self::STORE_ID]], 'quote_not_found'],
            'quote of another website' => [
                ['quoteStores' => [100 => 3, 101 => self::STORE_ID]],
                'quote_from_another_website',
            ],
            'quote of a store view that no longer exists' => [
                ['quoteStores' => [100 => 9, 101 => self::STORE_ID]],
                'quote_from_another_website',
            ],
            'quote not created by a PunchOut session (a storefront cart, or one only an edit session named)' => [
                ['createParams' => [101 => self::createParams('AN0100')]],
                'quote_not_created_by_punchout',
            ],
            'line already ordered' => [['ordered' => [1001]], 'line_already_ordered'],
        ];
    }

    /**
     * @dataProvider refusalProvider
     * @param array $layout
     * @param string $reason
     */
    public function testRefusesWithOneGenericMessageAndLogsTheReason(array $layout, string $reason): void
    {
        foreach ($layout as $property => $value) {
            $this->$property = $value;
        }
        $this->logger->expects($this->once())->method('error')->with(
            $this->anything(),
            ['reason' => $reason, 'quote_id' => 100, 'store_id' => self::STORE_ID]
        );

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validate([100]));
    }

    public function testRefusesWhenAnyOfSeveralCartsFails(): void
    {
        unset($this->createParams[101]);

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validate([100, 101]));
    }

    public function testAcceptsACartInAnotherStoreViewOfTheWebsite(): void
    {
        $this->quoteStores[100] = 2;

        $this->assertSame([], $this->validate([100]));
    }

    public function testAcceptsTheLinesOfAPartlyOrderedCartThatWereNotOrdered(): void
    {
        // A split requisition or change order: line 1 was ordered by an earlier purchase order, this one sends line 2.
        // Placing the first order removed line 2 from the cart, so its quote_item row no longer exists.
        $this->ordered = [1001];
        unset($this->itemQuotes[1002]);

        $this->assertSame([], $this->validateLines([[100, 1002]]));
    }

    public function testAcceptsAnOrderedCartWhenAllowReorderIsOn(): void
    {
        $this->ordered = [1001];
        $this->allowReorder = true;

        $this->assertSame([], $this->validate([100]));
    }

    public function testRefusesALineReferenceThatCannotBeRead(): void
    {
        $item = $this->createMock(QuoteItemInterface::class);
        $item->method('getMagentoQuoteId')->willThrowException(new ValidatorException(__('Incorrect data')));
        $this->logger->expects($this->once())->method('error')->with(
            $this->anything(),
            ['reason' => 'malformed_line_reference', 'store_id' => self::STORE_ID]
        );

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validateItems([$item]));
    }

    public function testRefusesAPurchaseOrderWithoutLines(): void
    {
        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validateItems([]));
    }

    public function testTheRefusalMessageNamesNoQuote(): void
    {
        unset($this->quoteStores[100]);

        $messages = $this->validate([100]);

        $this->assertStringNotContainsString('100', $messages[0]);
    }

    public function testRefusesACartAnotherBuyerCreated(): void
    {
        $this->orderFromIdentity = 'AN0200';
        $this->logger->expects($this->once())->method('error')->with($this->anything(), [
            'reason' => 'buyer_mismatch',
            'quote_id' => 100,
            'store_id' => self::STORE_ID,
            'order_from_domain' => 'NetworkID',
            'cart_from_domains' => ['networkid'],
        ]);

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validate([100]));
    }

    public function testRefusesWhenAnyCartAnotherBuyerCreated(): void
    {
        $this->createParams[101] = self::createParams('AN0200');

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validate([100, 101]));
    }

    public function testACartWithoutABuyerIdentityIsAcceptedAndLogged(): void
    {
        // An OCI start request carries no From credential.
        $this->createParams[100] = ['operation' => 'create', 'body' => []];
        $this->logger->expects($this->never())->method('error');
        $this->logger->expects($this->once())->method('warning')->with(
            $this->anything(),
            $this->callback(function (array $context) {
                return $context['reason'] === PunchoutBuyerMatcher::NO_CART_BUYER && $context['quote_id'] === 100;
            })
        );

        $this->assertSame([], $this->validate([100]));
    }

    public function testAnOrderWithoutABuyerIdentityIsRefusedForACartThatHasOne(): void
    {
        $this->orderFromIdentity = '';
        $this->logger->expects($this->once())->method('error')->with(
            $this->anything(),
            $this->callback(function (array $context) {
                return $context['reason'] === PunchoutBuyerMatcher::NO_ORDER_BUYER;
            })
        );

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validate([100]));
    }

    public function testAnOrderWithoutABuyerIdentityIsAcceptedForACartWithoutOne(): void
    {
        $this->orderFromIdentity = '';
        $this->createParams[100] = ['operation' => 'create', 'body' => []];
        $this->logger->expects($this->never())->method('error');

        $this->assertSame([], $this->validate([100]));
    }

    public function testACartProblemIsReportedBeforeTheBuyer(): void
    {
        $this->orderFromIdentity = 'AN0200';
        $this->ordered = [1001];
        $this->logger->expects($this->once())->method('error')->with(
            $this->anything(),
            ['reason' => 'line_already_ordered', 'quote_id' => 100, 'store_id' => self::STORE_ID]
        );

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validate([100]));
    }

    public static function lineNotInCartProvider(): array
    {
        return [
            'a line names an item of another cart' => [[[100, 1001], [100, 1011]], 'line_not_in_cart'],
            'the only line names an item of another cart' => [[[100, 1011]], 'line_not_in_cart'],
        ];
    }

    /**
     * @dataProvider lineNotInCartProvider
     * @param array $lines
     * @param string $reason
     */
    public function testRefusesALineWhoseItemIsNotInItsCart(array $lines, string $reason): void
    {
        $this->logger->expects($this->once())->method('error')->with(
            $this->anything(),
            ['reason' => $reason, 'quote_id' => 100, 'store_id' => self::STORE_ID]
        );

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validateLines($lines));
    }

    public function testAcceptsALineWhoseItemNoLongerExists(): void
    {
        // The item was removed from the cart when an earlier purchase order was placed for its other lines.
        $this->assertSame([], $this->validateLines([[100, 1001], [100, 1009]]));
    }

    public function testALineWhoseItemNoLongerExistsStillNeedsAValidCart(): void
    {
        $this->orderFromIdentity = 'AN0200';
        $this->logger->expects($this->once())->method('error')->with(
            $this->anything(),
            $this->callback(function (array $context) {
                return $context['reason'] === 'buyer_mismatch';
            })
        );

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validateLines([[100, 1009]]));
    }

    public function testAcceptsACustomOptionLine(): void
    {
        // Magento_PunchOut sends a custom option as its own line, with the item's reference.
        $this->assertSame([], $this->validateLines([[100, 1001], [100, 1001], [101, 1011]]));
    }

    public function testALineNotInTheCartIsCheckedBeforeTheBuyer(): void
    {
        $this->orderFromIdentity = 'AN0200';
        $this->logger->expects($this->once())->method('error')->with(
            $this->anything(),
            ['reason' => 'line_not_in_cart', 'quote_id' => 100, 'store_id' => self::STORE_ID]
        );

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validateLines([[100, 1011]]));
    }

    public static function malformedLineProvider(): array
    {
        return [
            'no quote id' => [[[100, 1001], [-1, 5]]],
            'no quote item id' => [[[100, 1001], [100, 0]]],
        ];
    }

    /**
     * @dataProvider malformedLineProvider
     * @param array $lines
     */
    public function testRefusesWhenAnyLineHasNoReadableReference(array $lines): void
    {
        $this->logger->expects($this->once())->method('error')->with(
            $this->anything(),
            ['reason' => 'malformed_line_reference', 'store_id' => self::STORE_ID]
        );

        $this->assertSame([QuoteReferenceValidator::REFUSED], $this->validateLines($lines));
    }

    public function testOrderedLinesAreNotLookedUpWhenAllowReorderIsOnForEveryCart(): void
    {
        $this->allowReorder = true;

        $this->assertSame([], $this->validate([100, 101]));
        $this->assertSame([], $this->orderedLookups);
    }

    public function testOnlyTheLinesOfCartsWithoutAllowReorderAreLookedUp(): void
    {
        $this->quoteStores[101] = 2;
        $this->allowReorder = [2];
        $this->ordered = [1011];

        $this->assertSame([], $this->validate([100, 101]));
        $this->assertSame([[1001]], $this->orderedLookups);
    }

    public function testAllowReorderIsReadForTheCartsStoreView(): void
    {
        // The cart sits in store view 2 of the same website, where Allow Reorder is on; it is off for store view 1.
        $this->quoteStores[100] = 2;
        $this->allowReorder = [2];
        $this->ordered = [1001];

        $this->assertSame([], $this->validate([100]));
    }

    /**
     * @return StoreManagerInterface
     */
    private function storeManager(): StoreManagerInterface
    {
        $websites = [1 => 1, 2 => 1, 3 => 2];
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(function ($storeId) use ($websites) {
            if (!isset($websites[$storeId])) {
                throw new \Magento\Framework\Exception\NoSuchEntityException(__('No such store'));
            }
            $store = $this->createMock(StoreInterface::class);
            $store->method('getWebsiteId')->willReturn($websites[$storeId]);
            return $store;
        });
        return $storeManager;
    }

    /**
     * @param string $fromIdentity
     * @return array params of a cXML create session, as Gateway sends them
     */
    private static function createParams(string $fromIdentity): array
    {
        return [
            'operation' => 'create',
            'header' => [
                'from' => ['data' => [], ['data' => [], 'value' => $fromIdentity, 'domain' => 'NetworkID']],
            ],
        ];
    }

    /**
     * @param int[] $quoteIds one per purchase order line
     * @return string[]
     */
    private function validate(array $quoteIds): array
    {
        $lines = [];
        $next = [];
        foreach ($quoteIds as $quoteId) {
            $next[$quoteId] = ($next[$quoteId] ?? 0) + 1;
            $lines[] = [$quoteId, $quoteId * 10 + $next[$quoteId]];
        }
        return $this->validateLines($lines);
    }

    /**
     * @param array $lines [quote id, quote item id] per line
     * @return string[]
     */
    private function validateLines(array $lines): array
    {
        $items = [];
        foreach ($lines as $line) {
            $item = $this->createMock(QuoteItemInterface::class);
            $item->method('getMagentoQuoteId')->willReturn($line[0]);
            $item->method('getMagentoItemId')->willReturn($line[1]);
            $items[] = $item;
        }
        return $this->validateItems($items);
    }

    /**
     * @param QuoteItemInterface[] $items
     * @return string[]
     */
    private function validateItems(array $items): array
    {
        $container = $this->createMock(PunchoutValidatorContainerInterface::class);
        $container->method('getItems')->willReturn($items);
        $header = $this->createMock(HeaderInterface::class);
        $header->method('getFromDomain')->willReturn('NetworkID');
        $header->method('getFromIdentity')->willReturn($this->orderFromIdentity);
        $container->method('getHeader')->willReturn($header);
        return array_map('strval', $this->validator->validate($container)->getErrors());
    }
}
