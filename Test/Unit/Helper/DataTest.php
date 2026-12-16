<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Helper;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Helper\Context;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Model\Config\Source\BuyerCheckMode;
use Punchout2Go\PurchaseOrder\Model\Config\Source\CartContentsCheckMode;
use Punchout2Go\PurchaseOrder\Model\Config\Source\QuoteReferenceCheckMode;
use Punchout2Go\PurchaseOrder\Model\Config\Source\SharedSecretMode;

/**
 * Class DataTest
 * @package Punchout2Go\PurchaseOrder\Test\Unit\Helper
 */
class DataTest extends TestCase
{
    protected $context;

    protected $scopeConfig;

    protected $encryptor;

    protected $helper;

    protected function setUp(): void
    {
        $this->context = $this->getMockBuilder(Context::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->scopeConfig = $this->getMockBuilder(ScopeConfigInterface::class)
            ->getMockForAbstractClass();

        $this->encryptor = $this->getMockBuilder(EncryptorInterface::class)
            ->getMockForAbstractClass();

        $this->context->expects($this->any())
            ->method('getScopeConfig')
            ->willReturn($this->scopeConfig);
        $this->helper = new Data(new Json(), $this->encryptor, $this->context);
    }

    public function testGetApiKey()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_API_KEY,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn('test 123');
        $this->encryptor->expects($this->once())->method('decrypt')
            ->with('test 123')->willReturn('decrypted 123');
        $this->assertEquals('decrypted 123', $this->helper->getApiKey());

    }

    public function testGetApiKeyEmpty()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_API_KEY,
            ScopeInterface::SCOPE_STORE,
            1
        )->willReturn('');
        $this->encryptor->expects($this->never())->method('decrypt');
        $this->assertEquals('', $this->helper->getApiKey(1));
    }

    public function testIsAllowedReorder()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_ALLOW_REORDER,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn(false);
        $this->assertFalse($this->helper->isAllowedReorder());
    }

    public function testIsItemsAvailabilityCheck()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_CHECK_AVAILABILITY,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn(true);
        $this->assertTrue($this->helper->isItemsAvailabilityCheck());
    }

    public function testIsAllowedQtyEdit()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_IS_ALLOW_QTY_EDIT,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn(true);
        $this->assertTrue($this->helper->isAllowedQtyEdit());
    }

    public function testIsAllowedUnitPriceEdit()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_ALLOW_PRICE_EDIT,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn(true);
        $this->assertTrue($this->helper->isAllowedUnitPriceEdit());
    }

    public function testIsAllowedProvidedShipping()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_APPLY_SHIPPING,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn(true);
        $this->assertTrue($this->helper->isAllowedProvidedShipping());
    }

    public function testGetShippingPolicy()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHIPPING_POLICY,
            ScopeInterface::SCOPE_STORE,
            1
        )->willReturn('{"test":"test"}');
        $this->assertEquals(['test' => 'test'], $this->helper->getShippingPolicy(1));
    }

    public function testGetShippingPolicyEmpty()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHIPPING_POLICY,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn('');
        $this->assertEquals([], $this->helper->getShippingPolicy());
    }

    public function testGetShippingPolicyWrongString()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHIPPING_POLICY,
            ScopeInterface::SCOPE_STORE,
            2
        )->willReturn('{1234}');
        $this->assertEquals([], $this->helper->getShippingPolicy(2));
    }

    public function testGetDefaultShippingMethod()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHIPPING_POLICY,
            ScopeInterface::SCOPE_STORE,
            1
        )->willReturn('[{"shipping_policy":"method_carrier"}]');

        $this->assertEquals('method', $this->helper->getDefaultShippingMethod(1));
    }

    public function testGetDefaultShippingMethodEmptyString()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHIPPING_POLICY,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn('');
        $this->assertEquals('', $this->helper->getDefaultShippingMethod());
    }

    public function testGetDefaultCarrierMethod()
    {

        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHIPPING_POLICY,
            ScopeInterface::SCOPE_STORE,
            1
        )->willReturn('[{"shipping_policy":"method_carrier"}]');
        $this->assertEquals('carrier', $this->helper->getDefaultCarrierMethod(1));
    }

    public function testGetDefaultCarrierMethodEmptyString()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHIPPING_POLICY,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn('');
        $this->assertEquals('', $this->helper->getDefaultCarrierMethod());
    }

    public function testGetDefaultPaymentMethod()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_PAYMENT_METHOD,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn('test 123');
        $this->assertEquals('test 123', $this->helper->getDefaultPaymentMethod());
    }

    public function testIsAllowedTaxes()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_APPLY_TAXES,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn(false);
        $this->assertEquals(false, $this->helper->isAllowedTaxes());
    }

    public function testIsCustomerNotify()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_NOTIFY_CUSTOMER,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn(false);
        $this->assertEquals(false, $this->helper->isCustomerNotify());
    }

    public function testGetOrderSuccessStatus()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_ORDER_SUCCESS_STATUS,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn('test 123');
        $this->assertEquals('test 123', $this->helper->getOrderSuccessStatus());
    }

    public function testIsLogging()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_IS_LOGGING,
            ScopeInterface::SCOPE_STORE,
            null
        )->willReturn(true);
        $this->assertTrue($this->helper->isLogging());
    }

    public function testGetApiKeyUndecryptable()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_API_KEY,
            ScopeInterface::SCOPE_STORE,
            2
        )->willReturn('0:3:ciphertext');
        $this->encryptor->expects($this->once())->method('decrypt')
            ->willThrowException(new \Exception('Unsupported key version'));
        $this->assertSame('', $this->helper->getApiKey(2));
    }

    public function testGetApiKeyWhenTheEncryptorFailsWithAnError()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->willReturn('legacy-plaintext-key');
        $this->encryptor->expects($this->once())->method('decrypt')
            ->willThrowException(new \Error('Call to undefined function mcrypt_module_open()'));
        $this->assertSame('', $this->helper->getApiKey(2));
    }

    public function testIsEnabled()
    {
        $this->scopeConfig->expects($this->once())->method('isSetFlag')->with(
            Data::XML_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            2
        )->willReturn(true);
        $this->assertTrue($this->helper->isEnabled(2));
    }

    public function testGetSharedSecret()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHARED_SECRET,
            ScopeInterface::SCOPE_STORE,
            2
        )->willReturn('0:3:ciphertext');
        $this->encryptor->expects($this->once())->method('decrypt')
            ->with('0:3:ciphertext')->willReturn('shared secret');
        $this->assertSame('shared secret', $this->helper->getSharedSecret(2));
    }

    public function testGetSharedSecretEmpty()
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->willReturn(null);
        $this->encryptor->expects($this->never())->method('decrypt');
        $this->assertSame('', $this->helper->getSharedSecret(2));
    }

    /**
     * @return array
     */
    public static function sharedSecretModeProvider(): array
    {
        return [
            'off' => ['off', SharedSecretMode::OFF],
            'warn' => ['warn', SharedSecretMode::WARN],
            'enforce' => ['enforce', SharedSecretMode::ENFORCE],
            'unset' => [null, SharedSecretMode::OFF],
            'unknown' => ['ENFORCE', SharedSecretMode::OFF],
        ];
    }

    /**
     * @dataProvider sharedSecretModeProvider
     * @param string|null $stored
     * @param string $expected
     */
    public function testGetSharedSecretMode($stored, string $expected)
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_SHARED_SECRET_MODE,
            ScopeInterface::SCOPE_STORE,
            2
        )->willReturn($stored);
        $this->assertSame($expected, $this->helper->getSharedSecretMode(2));
    }

    /**
     * @return array
     */
    public static function quoteReferenceCheckModeProvider(): array
    {
        return [
            'warn' => ['warn', QuoteReferenceCheckMode::WARN],
            'enforce' => ['enforce', QuoteReferenceCheckMode::ENFORCE],
            'unset counts as enforce' => [null, QuoteReferenceCheckMode::ENFORCE],
            'unknown counts as enforce' => ['off', QuoteReferenceCheckMode::ENFORCE],
        ];
    }

    /**
     * @dataProvider quoteReferenceCheckModeProvider
     * @param string|null $stored
     * @param string $expected
     */
    public function testGetQuoteReferenceCheckMode($stored, string $expected)
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_QUOTE_REFERENCE_CHECK,
            ScopeInterface::SCOPE_STORE,
            2
        )->willReturn($stored);
        $this->assertSame($expected, $this->helper->getQuoteReferenceCheckMode(2));
    }

    public static function buyerCheckModeProvider(): array
    {
        return [
            'off' => ['off', BuyerCheckMode::OFF],
            'warn' => ['warn', BuyerCheckMode::WARN],
            'enforce' => ['enforce', BuyerCheckMode::ENFORCE],
            'unset counts as warn' => [null, BuyerCheckMode::WARN],
            'unknown counts as warn' => ['strict', BuyerCheckMode::WARN],
        ];
    }

    /**
     * @dataProvider buyerCheckModeProvider
     * @param string|null $stored
     * @param string $expected
     */
    public function testGetBuyerCheckMode($stored, string $expected)
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_BUYER_CHECK,
            ScopeInterface::SCOPE_STORE,
            2
        )->willReturn($stored);
        $this->assertSame($expected, $this->helper->getBuyerCheckMode(2));
    }

    public static function cartContentsCheckModeProvider(): array
    {
        return [
            'off' => ['off', CartContentsCheckMode::OFF],
            'enforce' => ['enforce', CartContentsCheckMode::ENFORCE],
            'unset counts as warn' => [null, CartContentsCheckMode::WARN],
            'unknown counts as warn' => ['strict', CartContentsCheckMode::WARN],
        ];
    }

    /**
     * @dataProvider cartContentsCheckModeProvider
     * @param string|null $stored
     * @param string $expected
     */
    public function testGetCartContentsCheckMode($stored, string $expected)
    {
        $this->scopeConfig->expects($this->once())->method('getValue')->with(
            Data::XML_PATH_CART_CONTENTS_CHECK,
            ScopeInterface::SCOPE_STORE,
            2
        )->willReturn($stored);
        $this->assertSame($expected, $this->helper->getCartContentsCheckMode(2));
    }
}
