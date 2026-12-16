<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Punchout2Go\PurchaseOrder\Model\Config\Source\BuyerCheckMode;
use Punchout2Go\PurchaseOrder\Model\Config\Source\CartContentsCheckMode;
use Punchout2Go\PurchaseOrder\Model\Config\Source\QuoteReferenceCheckMode;
use Punchout2Go\PurchaseOrder\Model\Config\Source\SharedSecretMode;

/**
 * @package Punchout2Go\PurchaseOrder\Helper
 */
class Data extends AbstractHelper
{
    const XML_PATH_API_KEY = 'punchout2go_purchaseorder/authentication/api_key';
    const XML_PATH_ENABLED = 'punchout2go_purchaseorder/authentication/enabled';
    const XML_PATH_QUOTE_REFERENCE_CHECK = 'punchout2go_purchaseorder/authentication/quote_reference_check';
    const XML_PATH_BUYER_CHECK = 'punchout2go_purchaseorder/authentication/buyer_check';
    const XML_PATH_CART_CONTENTS_CHECK = 'punchout2go_purchaseorder/authentication/cart_contents_check';
    const XML_PATH_SHARED_SECRET = 'punchout2go_purchaseorder/authentication/shared_secret';
    const XML_PATH_SHARED_SECRET_MODE = 'punchout2go_purchaseorder/authentication/shared_secret_mode';
    const XML_PATH_ALLOW_REORDER = "punchout2go_purchaseorder/orders/allow_reorder";
    const XML_PATH_CHECK_AVAILABILITY = "punchout2go_purchaseorder/orders/check_availability";
    const XML_PATH_IS_ALLOW_QTY_EDIT = "punchout2go_purchaseorder/orders/allow_qty_edits";
    const XML_PATH_ALLOW_PRICE_EDIT = "punchout2go_purchaseorder/orders/allow_unitprice_edits";
    const XML_PATH_APPLY_SHIPPING = "punchout2go_purchaseorder/orders/apply_provided_shipping";
    const XML_PATH_SHIPPING_POLICY = "punchout2go_purchaseorder/orders/shipping_policy";
    const XML_PATH_PAYMENT_METHOD = "punchout2go_purchaseorder/orders/payment_method";
    const XML_PATH_APPLY_TAXES = "punchout2go_purchaseorder/orders/apply_provided_tax";
    const XML_PATH_NOTIFY_CUSTOMER = "punchout2go_purchaseorder/orders/notify_customer";
    const XML_PATH_ORDER_SUCCESS_STATUS = "punchout2go_purchaseorder/orders/successful_order_status";
    const XML_PATH_IS_LOGGING = "punchout2go_purchaseorder/system/logging";

    const SUPPLIER_ID_PATTERN = '/^([^\/]+)\/([^\/]+)$/';

    /**
     * @var Json
     */
    protected $serializer;

    /**
     * @var EncryptorInterface
     */
    protected $encryptor;

    /**
     * @param Json $serializer
     * @param EncryptorInterface $encryptor
     * @param Context $context
     */
    public function __construct(
        Json $serializer,
        EncryptorInterface $encryptor,
        Context $context
    ) {
        $this->serializer = $serializer;
        $this->encryptor = $encryptor;
        parent::__construct($context);
    }

    /**
     * api_key is stored via the Encrypted config backend model (type="obscure"). ScopeConfigInterface::getValue()
     * does not decrypt automatically - that only happens when the backend model itself is loaded (e.g. the admin
     * config form) - so the ciphertext read here has to be decrypted explicitly.
     *
     * Returns an empty string when no key is set or the stored value cannot be decrypted; callers must treat
     * an empty key as "not configured" and refuse the request.
     *
     * @param null $storeId
     * @return string
     */
    public function getApiKey($storeId = null): string
    {
        return $this->getDecryptedValue(static::XML_PATH_API_KEY, $storeId);
    }

    /**
     * Whether this store view accepts purchase orders at all.
     *
     * @param null $storeId
     * @return bool
     */
    public function isEnabled($storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_ENABLED,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * Same storage and empty-string behaviour as getApiKey().
     *
     * @param null $storeId
     * @return string
     */
    public function getSharedSecret($storeId = null): string
    {
        return $this->getDecryptedValue(static::XML_PATH_SHARED_SECRET, $storeId);
    }

    /**
     * @param null $storeId
     * @return string one of the SharedSecretMode constants; an unknown value counts as "off", the default
     */
    public function getSharedSecretMode($storeId = null): string
    {
        $mode = (string) $this->scopeConfig->getValue(
            static::XML_PATH_SHARED_SECRET_MODE,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return in_array($mode, [SharedSecretMode::WARN, SharedSecretMode::ENFORCE], true)
            ? $mode
            : SharedSecretMode::OFF;
    }

    /**
     * @param null $storeId
     * @return string one of the QuoteReferenceCheckMode constants; an unknown value counts as "enforce", the default
     */
    public function getQuoteReferenceCheckMode($storeId = null): string
    {
        $mode = (string) $this->scopeConfig->getValue(
            static::XML_PATH_QUOTE_REFERENCE_CHECK,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return $mode === QuoteReferenceCheckMode::WARN
            ? QuoteReferenceCheckMode::WARN
            : QuoteReferenceCheckMode::ENFORCE;
    }

    /**
     * @param null $storeId
     * @return string one of the BuyerCheckMode constants; an unknown value counts as "warn", the default
     */
    public function getBuyerCheckMode($storeId = null): string
    {
        $mode = (string) $this->scopeConfig->getValue(
            static::XML_PATH_BUYER_CHECK,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return in_array($mode, [BuyerCheckMode::OFF, BuyerCheckMode::ENFORCE], true) ? $mode : BuyerCheckMode::WARN;
    }

    /**
     * @param null $storeId
     * @return string one of the CartContentsCheckMode constants; an unknown value counts as "warn", the default
     */
    public function getCartContentsCheckMode($storeId = null): string
    {
        $mode = (string) $this->scopeConfig->getValue(
            static::XML_PATH_CART_CONTENTS_CHECK,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        return in_array($mode, [CartContentsCheckMode::OFF, CartContentsCheckMode::ENFORCE], true)
            ? $mode
            : CartContentsCheckMode::WARN;
    }

    /**
     * Values saved through the Encrypted config backend model (type="obscure") are not decrypted by
     * ScopeConfigInterface::getValue(), so they are decrypted here. A value that cannot be decrypted (unsupported
     * format, unknown key version) comes back as an empty string.
     *
     * @param string $path
     * @param null $storeId
     * @return string
     */
    private function getDecryptedValue(string $path, $storeId = null): string
    {
        $value = (string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE, $storeId);
        if (!strlen($value)) {
            return '';
        }
        try {
            return (string) $this->encryptor->decrypt($value);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * @param null $storeId
     * @return bool
     */
    public function isAllowedReorder($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_ALLOW_REORDER,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return bool
     */
    public function isItemsAvailabilityCheck($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_CHECK_AVAILABILITY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return bool
     */
    public function isAllowedQtyEdit($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_IS_ALLOW_QTY_EDIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return bool
     */
    public function isAllowedUnitPriceEdit($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_ALLOW_PRICE_EDIT,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return bool
     */
    public function isAllowedProvidedShipping($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_APPLY_SHIPPING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return mixed[]
     */
    public function getShippingPolicy($storeId = null)
    {
        $value = (string) $this->scopeConfig->getValue(
            static::XML_PATH_SHIPPING_POLICY,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
        if (!strlen($value)) {
            return [];
        }
        try {
            return (array) $this->serializer->unserialize($value);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * @param null $storeId
     * @return mixed|string
     */
    public function getDefaultShippingMethod($storeId = null)
    {
        $shipping = (string) current(array_column($this->getShippingPolicy($storeId), 'shipping_policy'));
        if (!strlen($shipping)) {
            return '';
        }
        list ($method,) = explode('_', $shipping);
        return $method;
    }

    /**
     * @param null $storeId
     * @return mixed|string
     */
    public function getDefaultCarrierMethod($storeId = null)
    {
        $shipping = (string) current(array_column($this->getShippingPolicy($storeId), 'shipping_policy'));
        if (!strlen($shipping)) {
            return '';
        }
        list (, $carrier) = explode('_', $shipping);
        return $carrier;
    }

    /**
     * @param null $storeId
     * @return string
     */
    public function getDefaultPaymentMethod($storeId = null)
    {
        return (string) $this->scopeConfig->getValue(
            static::XML_PATH_PAYMENT_METHOD,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return bool
     */
    public function isAllowedTaxes($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_APPLY_TAXES,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return bool
     */
    public function isCustomerNotify($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_NOTIFY_CUSTOMER,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return string
     */
    public function getOrderSuccessStatus($storeId = null)
    {
        return (string) $this->scopeConfig->getValue(
            static::XML_PATH_ORDER_SUCCESS_STATUS,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    /**
     * @param null $storeId
     * @return bool
     */
    public function isLogging($storeId = null)
    {
        return $this->scopeConfig->isSetFlag(
            static::XML_PATH_IS_LOGGING,
            ScopeInterface::SCOPE_STORE,
            $storeId
        );
    }

    public static function prepareTaxTotalName(string $title): string {
        return 'total_' . strtolower(str_replace(' ', '_', $title));
    }
}
