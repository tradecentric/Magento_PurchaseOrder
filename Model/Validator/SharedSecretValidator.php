<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Validator;

use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Punchout2Go\PurchaseOrder\Api\StoreAwareInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Logger\StoreLoggerInterface;
use Punchout2Go\PurchaseOrder\Model\Config\Source\SharedSecretMode;

/**
 * Checks the request's top-level sharedSecret against the store view's configured Shared Secret.
 *
 * Off: not checked. Warn: a missing or mismatching secret is logged and the order is accepted. Enforce: it is
 * refused, and so is every request when no Shared Secret is configured. Only the top-level value is compared,
 * never header.shared_secret, which carries the buyer's own credential and differs per buyer.
 */
class SharedSecretValidator implements PunchoutValidatorInterface, StoreAwareInterface
{
    /**
     * @var Data
     */
    protected $helper;

    /**
     * @var ValidationResultFactory
     */
    protected $resultFactory;

    /**
     * @var StoreLoggerInterface
     */
    protected $logger;

    /**
     * @var string|int|null
     */
    protected $storeId = null;

    /**
     * @param Data $helper
     * @param ValidationResultFactory $resultFactory
     * @param StoreLoggerInterface $logger
     */
    public function __construct(
        Data $helper,
        ValidationResultFactory $resultFactory,
        StoreLoggerInterface $logger
    ) {
        $this->helper = $helper;
        $this->resultFactory = $resultFactory;
        $this->logger = $logger;
    }

    /**
     * @param PunchoutValidatorContainerInterface $container
     * @return ValidationResult
     */
    public function validate(PunchoutValidatorContainerInterface $container): ValidationResult
    {
        $mode = $this->helper->getSharedSecretMode($this->storeId);
        if ($mode === SharedSecretMode::OFF) {
            return $this->resultFactory->create(['errors' => []]);
        }

        $configuredSecret = $this->helper->getSharedSecret($this->storeId);
        if ($configuredSecret === '') {
            $reason = 'no shared secret is configured for this store view, or it cannot be decrypted';
        } elseif (!hash_equals($configuredSecret, $container->getSharedSecret())) {
            $reason = 'the request shared secret does not match';
        } else {
            return $this->resultFactory->create(['errors' => []]);
        }

        if ($mode === SharedSecretMode::WARN) {
            $this->logger->error('Purchase order accepted in shared secret warn mode, but ' . $reason . '.');
            return $this->resultFactory->create(['errors' => []]);
        }

        $this->logger->error('Purchase order refused: ' . $reason . '.');
        return $this->resultFactory->create([
            'errors' => [__(PuchoutApiKeyValidator::AUTHENTICATION_FAILED)]
        ]);
    }

    /**
     * @param $storeId
     * @return StoreAwareInterface
     */
    public function setStoreId($storeId): StoreAwareInterface
    {
        $this->storeId = $storeId;
        return $this;
    }
}
