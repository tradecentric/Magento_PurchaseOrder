<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Model\Validator;

use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Api\HeaderInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Logger\StoreLoggerInterface;
use Punchout2Go\PurchaseOrder\Model\Config\Source\SharedSecretMode;
use Punchout2Go\PurchaseOrder\Model\Validator\PuchoutApiKeyValidator;
use Punchout2Go\PurchaseOrder\Model\Validator\SharedSecretValidator;

class SharedSecretValidatorTest extends TestCase
{
    private const STORE_ID = 6;
    private const SECRET = 'store-shared-secret';

    /**
     * @var Data|\PHPUnit\Framework\MockObject\MockObject
     */
    private $helper;

    /**
     * @var StoreLoggerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $logger;

    /**
     * @var SharedSecretValidator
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

        $this->validator = new SharedSecretValidator($this->helper, $resultFactory, $this->logger);
        $this->validator->setStoreId(self::STORE_ID);
    }

    /**
     * @return array
     */
    public static function casesProvider(): array
    {
        $refused = [PuchoutApiKeyValidator::AUTHENTICATION_FAILED];
        return [
            'off: not configured, anything sent' => [SharedSecretMode::OFF, '', 'anything', [], 0],
            'off: mismatch is ignored' => [SharedSecretMode::OFF, self::SECRET, 'wrong', [], 0],
            'warn: match' => [SharedSecretMode::WARN, self::SECRET, self::SECRET, [], 0],
            'warn: mismatch is logged and accepted' => [SharedSecretMode::WARN, self::SECRET, 'wrong', [], 1],
            'warn: nothing sent is logged and accepted' => [SharedSecretMode::WARN, self::SECRET, '', [], 1],
            'warn: not configured is logged and accepted' => [SharedSecretMode::WARN, '', 'anything', [], 1],
            'enforce: match' => [SharedSecretMode::ENFORCE, self::SECRET, self::SECRET, [], 0],
            'enforce: mismatch is refused' => [SharedSecretMode::ENFORCE, self::SECRET, 'wrong', $refused, 1],
            'enforce: nothing sent is refused' => [SharedSecretMode::ENFORCE, self::SECRET, '', $refused, 1],
            'enforce: not configured fails closed' => [SharedSecretMode::ENFORCE, '', '', $refused, 1],
        ];
    }

    /**
     * @dataProvider casesProvider
     * @param string $mode
     * @param string $configured
     * @param string $sent
     * @param array $expectedErrors
     * @param int $expectedLogs
     */
    public function testModes(
        string $mode,
        string $configured,
        string $sent,
        array $expectedErrors,
        int $expectedLogs
    ): void {
        $this->helper->method('getSharedSecretMode')->with(self::STORE_ID)->willReturn($mode);
        $this->helper->method('getSharedSecret')->with(self::STORE_ID)->willReturn($configured);
        $this->logger->expects($this->exactly($expectedLogs))->method('error')
            ->with($this->callback(function ($message) use ($sent) {
                return strpos($message, self::SECRET) === false && ($sent === '' || strpos($message, $sent) === false);
            }));

        $this->assertSame($expectedErrors, $this->validate($this->container($sent)));
    }

    public function testHeaderSharedSecretIsNotUsed(): void
    {
        $this->helper->method('getSharedSecretMode')->willReturn(SharedSecretMode::ENFORCE);
        $this->helper->method('getSharedSecret')->willReturn(self::SECRET);
        $header = $this->createMock(HeaderInterface::class);
        $header->method('getSharedSecret')->willReturn(self::SECRET);

        $errors = $this->validate($this->container('', $header));

        $this->assertSame([PuchoutApiKeyValidator::AUTHENTICATION_FAILED], $errors);
    }

    public function testSecretIsNotReadWhenOff(): void
    {
        $this->helper->method('getSharedSecretMode')->willReturn(SharedSecretMode::OFF);
        $this->helper->expects($this->never())->method('getSharedSecret');

        $this->assertSame([], $this->validate($this->container('anything')));
    }

    /**
     * @param string $sharedSecret
     * @param HeaderInterface|null $header
     * @return PunchoutValidatorContainerInterface
     */
    private function container(string $sharedSecret, ?HeaderInterface $header = null): PunchoutValidatorContainerInterface
    {
        $container = $this->createMock(PunchoutValidatorContainerInterface::class);
        $container->method('getSharedSecret')->willReturn($sharedSecret);
        $container->method('getHeader')->willReturn($header ?? $this->createMock(HeaderInterface::class));
        return $container;
    }

    /**
     * @param PunchoutValidatorContainerInterface $container
     * @return string[]
     */
    private function validate(PunchoutValidatorContainerInterface $container): array
    {
        return array_map('strval', $this->validator->validate($container)->getErrors());
    }
}
