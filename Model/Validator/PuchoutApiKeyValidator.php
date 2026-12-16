<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Validator;

use Psr\Log\LoggerInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;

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
     * @var LoggerInterface|null
     */
    protected $logger;

    /**
     * @param Data $helper
     * @param LoggerInterface|null $logger the authentication log, written whatever the module's Logging setting
     */
    public function __construct(Data $helper, ?LoggerInterface $logger = null)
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

        $reason = $this->findRefusalReason($apiKey, $storeId);
        if ($reason === null) {
            return true;
        }

        if ($this->logger) {
            $this->logger->error('Purchase order refused: ' . $reason . '.');
        }
        $this->_addMessages([self::AUTHENTICATION_FAILED]);
        return false;
    }

    /**
     * The configured key is checked first, so hash_equals() never compares two empty strings.
     *
     * @param mixed $apiKey
     * @param null $storeId
     * @return string|null why the request is refused, or null when its key matches
     */
    private function findRefusalReason($apiKey, $storeId): ?string
    {
        $configuredKey = $this->helper->getApiKey($storeId);
        if ($configuredKey === '') {
            return 'no API key is configured for this store view, or it cannot be decrypted';
        }

        $requestKey = is_string($apiKey) ? base64_decode($apiKey, true) : false;
        if ($requestKey === false) {
            return 'the request API key is not valid base64';
        }

        return hash_equals($configuredKey, $requestKey) ? null : 'the request API key does not match';
    }
}
