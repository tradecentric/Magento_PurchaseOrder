<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Model\Validator;

use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Logger\StoreLoggerInterface;
use Punchout2Go\PurchaseOrder\Model\Validator\EnabledValidator;
use Punchout2Go\PurchaseOrder\Model\Validator\PuchoutApiKeyValidator;

class EnabledValidatorTest extends TestCase
{
    private const STORE_ID = 4;

    /**
     * @var Data|\PHPUnit\Framework\MockObject\MockObject
     */
    private $helper;

    /**
     * @var StoreLoggerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $logger;

    /**
     * @var EnabledValidator
     */
    private $validator;

    protected function setUp(): void
    {
        $this->helper = $this->createMock(Data::class);
        $this->logger = $this->createMock(StoreLoggerInterface::class);
        $resultFactory = $this->createMock(ValidationResultFactory::class);
        $resultFactory->method('create')->willReturnCallback(function (array $data) {
            return new ValidationResult($data['errors']);
        });

        $this->validator = new EnabledValidator($this->helper, $resultFactory, $this->logger);
        $this->validator->setStoreId(self::STORE_ID);
    }

    public function testRequestIsRefusedWhenDisabled(): void
    {
        $this->helper->method('isEnabled')->with(self::STORE_ID)->willReturn(false);
        $this->logger->expects($this->once())->method('error');

        $errors = $this->validate();

        $this->assertSame([PuchoutApiKeyValidator::AUTHENTICATION_FAILED], $errors);
    }

    public function testRequestPassesWhenEnabled(): void
    {
        $this->helper->method('isEnabled')->with(self::STORE_ID)->willReturn(true);
        $this->logger->expects($this->never())->method('error');

        $this->assertSame([], $this->validate());
    }

    /**
     * @return string[]
     */
    private function validate(): array
    {
        $result = $this->validator->validate($this->createMock(PunchoutValidatorContainerInterface::class));
        return array_map('strval', $result->getErrors());
    }
}
