<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Validator;

use Magento\Framework\ObjectManager\TMapFactory;
use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Punchout2Go\PurchaseOrder\Api\StoreAwareInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\RequestValidatorInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\RunsOnlyOnValidRequestInterface;

/**
 * Class PunchoutValidator
 * @package Punchout2Go\PurchaseOrder\Model\Validator
 */
class PunchoutValidator implements RequestValidatorInterface
{
    /**
     * @var array
     */
    protected $validators = [];

    /**
     * @var array
     */
    protected $resultFactory = [];

    /**
     * @var null
     */
    protected $storeId = null;

    /**
     * PunchoutValidator constructor.
     * @param ValidationResultFactory $resultFactory
     * @param TMapFactory $mapFactory
     * @param array $validators
     */
    public function __construct(
        ValidationResultFactory $resultFactory,
        TMapFactory $mapFactory,
        array $validators
    ) {
        $this->resultFactory = $resultFactory;
        $this->validators = $mapFactory->create([
            'array' => $validators,
            'type' => PunchoutValidatorInterface::class
        ]);
    }

    /**
     * Runs every validator, except that one marked RunsOnlyOnValidRequestInterface is skipped once an earlier one
     * failed. Errors with the same text are reported once: the authentication validators all return the same
     * generic message.
     *
     * @param PunchoutValidatorContainerInterface $container
     * @return ValidationResult
     */
    public function validate(PunchoutValidatorContainerInterface $container): ValidationResult
    {
        $result = [];
        foreach ($this->validators as $validator) {
            if ($result && $validator instanceof RunsOnlyOnValidRequestInterface) {
                continue;
            }
            if ($validator instanceof StoreAwareInterface) {
                $validator->setStoreId($this->storeId);
            }
            foreach ($validator->validate($container)->getErrors() as $error) {
                $result[(string) $error] = $error;
            }
        }
        return $this->resultFactory->create(['errors' => array_values($result)]);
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
