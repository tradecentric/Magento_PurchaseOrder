<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Model;

use Magento\Framework\Validation\ValidationException;
use Magento\Framework\Validation\ValidationResult;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Api\HeaderInterface;
use Punchout2Go\PurchaseOrder\Api\PunchoutData\PunchoutQuoteInterface;
use Punchout2Go\PurchaseOrder\Api\SalesServiceInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterfaceFactory;
use Punchout2Go\PurchaseOrder\Api\Validator\RequestValidatorInterface;
use Punchout2Go\PurchaseOrder\Logger\StoreLoggerInterface;
use Punchout2Go\PurchaseOrder\Model\PunchoutOrderManager;
use Punchout2Go\PurchaseOrder\Model\PunchoutQuote;
use Punchout2Go\PurchaseOrder\Model\PunchoutQuoteExtender;
use Punchout2Go\PurchaseOrder\Model\Service\PunchoutQuoteService;
use Punchout2Go\PurchaseOrder\Model\Validator\PuchoutApiKeyValidator;

class PunchoutOrderManagerTest extends TestCase
{
    private const STORE_ID = 2;

    /**
     * @var RequestValidatorInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $requestValidator;

    /**
     * @var SalesServiceInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $orderService;

    /**
     * @var PunchoutQuoteExtender|\PHPUnit\Framework\MockObject\MockObject
     */
    private $quoteExtender;

    /**
     * @var PunchoutQuoteService|\PHPUnit\Framework\MockObject\MockObject
     */
    private $quoteService;

    /**
     * @var PunchoutOrderManager
     */
    private $manager;

    /**
     * @var array what the validator container was created with
     */
    private $containerData = [];

    protected function setUp(): void
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(self::STORE_ID);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStore')->with('default')->willReturn($store);

        $this->requestValidator = $this->createMock(RequestValidatorInterface::class);
        $this->requestValidator->method('setStoreId')->with(self::STORE_ID)->willReturnSelf();

        $containerFactory = $this->createMock(PunchoutValidatorContainerInterfaceFactory::class);
        $containerFactory->method('create')->willReturnCallback(function (array $data) {
            $this->containerData = $data;
            return $this->createMock(PunchoutValidatorContainerInterface::class);
        });

        $this->orderService = $this->createMock(SalesServiceInterface::class);
        $this->quoteExtender = $this->createMock(PunchoutQuoteExtender::class);
        $this->quoteService = $this->createMock(PunchoutQuoteService::class);

        $this->manager = new PunchoutOrderManager(
            $this->quoteExtender,
            $this->orderService,
            $storeManager,
            $this->requestValidator,
            $containerFactory,
            $this->createMock(StoreLoggerInterface::class),
            $this->quoteService
        );
    }

    public function testRefusedRequestCreatesNoQuoteAndNoOrder(): void
    {
        $this->requestValidator->method('validate')
            ->willReturn(new ValidationResult([__(PuchoutApiKeyValidator::AUTHENTICATION_FAILED)]));
        $this->quoteService->expects($this->never())->method('setPunchoutQuote');
        $this->quoteExtender->expects($this->never())->method('extend');
        $this->orderService->expects($this->never())->method('createQuote');
        $this->orderService->expects($this->never())->method('createOrder');

        $this->expectException(ValidationException::class);

        $this->create('');
    }

    public function testTheValidatorsReceiveThePurchaseOrderLines(): void
    {
        $this->requestValidator->method('validate')->willReturn(new ValidationResult([]));

        $this->create(base64_encode('store-api-key'));

        $this->assertArrayHasKey('items', $this->containerData);
        $this->assertSame([], $this->containerData['items']);
    }

    public function testValidRequestCreatesTheOrder(): void
    {
        $this->requestValidator->method('validate')->willReturn(new ValidationResult([]));
        $extendedQuote = $this->createMock(PunchoutQuoteInterface::class);
        $this->quoteExtender->expects($this->once())->method('extend')->willReturn($extendedQuote);
        $this->orderService->expects($this->once())->method('createOrder')->with($extendedQuote)->willReturn(1001);

        $this->assertSame(1001, $this->create(base64_encode('store-api-key')));
    }

    /**
     * @param string $apiKey
     * @return int|null
     */
    private function create(string $apiKey): ?int
    {
        return $this->manager->create(
            $this->createMock(HeaderInterface::class),
            new PunchoutQuote('USD', '10.00', '0.00', '', '0.00', ''),
            [],
            'session-1',
            'production',
            '',
            $apiKey,
            'default'
        );
    }
}
