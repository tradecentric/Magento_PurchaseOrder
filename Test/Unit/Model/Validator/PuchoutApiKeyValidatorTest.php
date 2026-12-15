<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Model\Validator;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Logger\StoreLoggerInterface;
use Punchout2Go\PurchaseOrder\Model\Validator\PuchoutApiKeyValidator;

/**
 * Uses the real Data helper, so the configured key goes through the same read and decrypt path as in production.
 */
class PuchoutApiKeyValidatorTest extends TestCase
{
    private const STORE_ID = 3;
    private const STORED_VALUE = '0:3:stored-ciphertext';
    private const KEY = 'store-api-key';

    /**
     * @var ScopeConfigInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $scopeConfig;

    /**
     * @var EncryptorInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $encryptor;

    /**
     * @var StoreLoggerInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $logger;

    /**
     * @var PuchoutApiKeyValidator
     */
    private $validator;

    protected function setUp(): void
    {
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->encryptor = $this->createMock(EncryptorInterface::class);
        $context = $this->createMock(Context::class);
        $context->method('getScopeConfig')->willReturn($this->scopeConfig);
        $this->logger = $this->createMock(StoreLoggerInterface::class);

        $this->validator = new PuchoutApiKeyValidator(
            new Data(new Json(), $this->encryptor, $context),
            $this->logger
        );
    }

    public function testMatchingKeyIsAccepted(): void
    {
        $this->storeKey(self::STORED_VALUE, self::KEY);
        $this->logger->expects($this->never())->method('error');

        $this->assertTrue($this->validator->isValid(base64_encode(self::KEY), self::STORE_ID));
        $this->assertSame([], $this->validator->getMessages());
    }

    public function testEmptyKeyIsRefusedWhenNoKeyIsConfigured(): void
    {
        $this->storeKey(null, '');
        $this->encryptor->expects($this->never())->method('decrypt');

        $this->assertRefused('');
    }

    public function testAnyKeyIsRefusedWhenNoKeyIsConfigured(): void
    {
        $this->storeKey('', '');

        $this->assertRefused(base64_encode(self::KEY));
    }

    public function testEmptyKeyIsRefusedWhenConfiguredKeyCannotBeDecrypted(): void
    {
        // Encryptor::decrypt() returns '' for an unsupported format or an unknown key version.
        $this->storeKey(self::STORED_VALUE, '');

        $this->assertRefused('');
    }

    public function testKeyIsRefusedWhenDecryptionThrows(): void
    {
        $this->scopeConfig->method('getValue')->willReturn(self::STORED_VALUE);
        $this->encryptor->method('decrypt')->willThrowException(new \Exception('Unsupported key version'));

        $this->assertRefused(base64_encode(self::KEY));
    }

    public function testWrongKeyIsRefusedWithoutLoggingEitherKey(): void
    {
        $this->storeKey(self::STORED_VALUE, self::KEY);
        $this->logger->expects($this->once())->method('error')->with($this->callback(function ($message) {
            return strpos($message, self::KEY) === false && strpos($message, 'wrong-key') === false;
        }));

        $this->assertFalse($this->validator->isValid(base64_encode('wrong-key'), self::STORE_ID));
        $this->assertSame([PuchoutApiKeyValidator::AUTHENTICATION_FAILED], $this->validator->getMessages());
    }

    public function testKeyThatIsNotStrictBase64IsRefused(): void
    {
        $this->storeKey(self::STORED_VALUE, self::KEY);
        // A lenient base64_decode() skips the '*' and would decode this to the configured key.
        $encoded = base64_encode(self::KEY);
        $notStrict = substr($encoded, 0, 4) . '*' . substr($encoded, 4);

        $this->assertRefused($notStrict);
    }

    public function testNonStringKeyIsRefused(): void
    {
        $this->storeKey(self::STORED_VALUE, self::KEY);

        $this->assertRefused(null);
    }

    public function testMessagesFromARefusedRequestDoNotCarryOver(): void
    {
        $this->storeKey(self::STORED_VALUE, self::KEY);

        $this->assertFalse($this->validator->isValid(base64_encode('wrong-key'), self::STORE_ID));
        $this->assertTrue($this->validator->isValid(base64_encode(self::KEY), self::STORE_ID));
        $this->assertSame([], $this->validator->getMessages());
    }

    public function testWorksWithoutALogger(): void
    {
        $this->storeKey('', '');
        $context = $this->createMock(Context::class);
        $context->method('getScopeConfig')->willReturn($this->scopeConfig);
        $validator = new PuchoutApiKeyValidator(new Data(new Json(), $this->encryptor, $context));

        $this->assertFalse($validator->isValid('', self::STORE_ID));
        $this->assertSame([PuchoutApiKeyValidator::AUTHENTICATION_FAILED], $validator->getMessages());
    }

    /**
     * @param string|null $stored value read from the store view's configuration
     * @param string $decrypted what the encryptor returns for it
     */
    private function storeKey(?string $stored, string $decrypted): void
    {
        $this->scopeConfig->method('getValue')
            ->with(Data::XML_PATH_API_KEY, ScopeInterface::SCOPE_STORE, self::STORE_ID)
            ->willReturn($stored);
        $this->encryptor->method('decrypt')->willReturn($decrypted);
    }

    /**
     * @param mixed $requestKey
     */
    private function assertRefused($requestKey): void
    {
        $this->assertFalse($this->validator->isValid($requestKey, self::STORE_ID));
        $this->assertSame([PuchoutApiKeyValidator::AUTHENTICATION_FAILED], $this->validator->getMessages());
    }
}
