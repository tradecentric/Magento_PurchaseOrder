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

/**
 * Refuses purchase orders for a store view where the Purchase Order API is not enabled.
 */
class EnabledValidator implements PunchoutValidatorInterface, StoreAwareInterface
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
        if ($this->helper->isEnabled($this->storeId)) {
            return $this->resultFactory->create(['errors' => []]);
        }
        $this->logger->error('Purchase order refused: the Purchase Order API is not enabled for this store view.');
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
