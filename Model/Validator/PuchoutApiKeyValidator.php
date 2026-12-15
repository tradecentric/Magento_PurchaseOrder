<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Validator;

use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Logger\StoreLoggerInterface;

/**
 * Class ApiKeyValidator
 * @package Punchout2Go\PurchaseOrder\Model
 */
class PuchoutApiKeyValidator extends \Magento\Framework\Validator\AbstractValidator
{
    /**
     * The one message every authentication failure returns, so a caller cannot tell the reasons apart.
     */
    public const AUTHENTICATION_FAILED = 'Authentication failed';

    /**
     * @var Data
     */
    protected $helper;

    /**
     * @var StoreLoggerInterface|null
     */
    protected $logger;

    /**
     * @param Data $helper
     * @param StoreLoggerInterface|null $logger
     */
    public function __construct(Data $helper, ?StoreLoggerInterface $logger = null)
    {
        $this->helper = $helper;
        $this->logger = $logger;
    }

    /**
     * Accepts the request only when a non-empty API key is configured for the store view and the request key,
     * strictly base64-decoded, matches it. An unset or undecryptable configured key refuses every request.
     *
     * @param mixed $apiKey
     * @param null $storeId
     * @return bool
     */
    public function isValid($apiKey, $storeId = null)
    {
        $this->_clearMessages();

        $configuredKey = $this->helper->getApiKey($storeId);
        $requestKey = is_string($apiKey) ? base64_decode($apiKey, true) : false;

        if ($configuredKey === '') {
            $reason = 'no API key is configured for this store view, or it cannot be decrypted';
        } elseif ($requestKey === false) {
            $reason = 'the request API key is not valid base64';
        } elseif (!hash_equals($configuredKey, $requestKey)) {
            $reason = 'the request API key does not match';
        } else {
            return true;
        }

        if ($this->logger) {
            $this->logger->error('Purchase order refused: ' . $reason . '.');
        }
        $this->_addMessages([self::AUTHENTICATION_FAILED]);
        return false;
    }
}
