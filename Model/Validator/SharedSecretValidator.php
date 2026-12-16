<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Validator;

use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Psr\Log\LoggerInterface;
use Punchout2Go\PurchaseOrder\Api\StoreAwareInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;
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
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @var string|int|null
     */
    protected $storeId = null;

    /**
     * @param Data $helper
     * @param ValidationResultFactory $resultFactory
     * @param LoggerInterface $logger the authentication log, written whatever the module's Logging setting
     */
    public function __construct(
        Data $helper,
        ValidationResultFactory $resultFactory,
        LoggerInterface $logger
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
        $reason = $mode === SharedSecretMode::OFF ? null : $this->findMismatch($container);

        if ($reason !== null && $mode === SharedSecretMode::ENFORCE) {
            $this->logger->error('Purchase order refused: ' . $reason . '.');
            return $this->resultFactory->create([
                'errors' => [__(PuchoutApiKeyValidator::AUTHENTICATION_FAILED)]
            ]);
        }

        if ($reason !== null) {
            $this->logger->error('Purchase order accepted in shared secret warn mode, but ' . $reason . '.');
        }
        return $this->resultFactory->create(['errors' => []]);
    }

    /**
     * @param PunchoutValidatorContainerInterface $container
     * @return string|null why the request's shared secret is not accepted, or null when it matches
     */
    private function findMismatch(PunchoutValidatorContainerInterface $container): ?string
    {
        $configuredSecret = $this->helper->getSharedSecret($this->storeId);
        if ($configuredSecret === '') {
            return 'no shared secret is configured for this store view, or it cannot be decrypted';
        }
        if (!hash_equals($configuredSecret, $container->getSharedSecret())) {
            return 'the request shared secret does not match';
        }
        return null;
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
