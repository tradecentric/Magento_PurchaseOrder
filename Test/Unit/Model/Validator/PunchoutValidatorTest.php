<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Model\Validator;

use Magento\Framework\ObjectManager\TMapFactory;
use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\RunsOnlyOnValidRequestInterface;
use Punchout2Go\PurchaseOrder\Model\Validator\EnabledValidator;
use Punchout2Go\PurchaseOrder\Model\Validator\PunchoutValidator;

class PunchoutValidatorTest extends TestCase
{
    public function testRunsEveryValidatorAndReportsEachMessageOnce(): void
    {
        $validators = [
            $this->validator(['Mode \'x\' is not valid']),
            $this->validator(['Authentication failed']),
            $this->validator([]),
            $this->validator(['Authentication failed']),
        ];

        $errors = $this->createValidator($validators)
            ->validate($this->createMock(PunchoutValidatorContainerInterface::class))
            ->getErrors();

        $this->assertSame(['Mode \'x\' is not valid', 'Authentication failed'], array_map('strval', $errors));
    }

    public function testPassesTheStoreIdToStoreAwareValidators(): void
    {
        // EnabledValidator is both a validator and store aware.
        $storeAware = $this->createMock(EnabledValidator::class);
        $storeAware->expects($this->once())->method('setStoreId')->with(7)->willReturnSelf();
        $storeAware->method('validate')->willReturn(new ValidationResult([]));

        $validator = $this->createValidator([$storeAware]);
        $validator->setStoreId(7);
        $result = $validator->validate($this->createMock(PunchoutValidatorContainerInterface::class));

        $this->assertTrue($result->isValid());
    }

    public function testSkipsAValidatorThatRunsOnlyOnAValidRequestOnceOneFailed(): void
    {
        $dependent = $this->createMock(RunsOnlyOnValidRequestInterface::class);
        $dependent->expects($this->never())->method('validate');

        $errors = $this->createValidator([$this->validator(['Authentication failed']), $dependent])
            ->validate($this->createMock(PunchoutValidatorContainerInterface::class))
            ->getErrors();

        $this->assertSame(['Authentication failed'], array_map('strval', $errors));
    }

    public function testRunsAValidatorThatRunsOnlyOnAValidRequestWhenEveryEarlierOnePassed(): void
    {
        $dependent = $this->createMock(RunsOnlyOnValidRequestInterface::class);
        $dependent->expects($this->once())->method('validate')->willReturn(new ValidationResult([__('Refused')]));

        $errors = $this->createValidator([$this->validator([]), $dependent])
            ->validate($this->createMock(PunchoutValidatorContainerInterface::class))
            ->getErrors();

        $this->assertSame(['Refused'], array_map('strval', $errors));
    }

    /**
     * @param array $validators
     * @return PunchoutValidator
     */
    private function createValidator(array $validators): PunchoutValidator
    {
        $resultFactory = $this->createMock(ValidationResultFactory::class);
        $resultFactory->method('create')->willReturnCallback(function (array $data) {
            return new ValidationResult($data['errors']);
        });
        $mapFactory = $this->createMock(TMapFactory::class);
        $mapFactory->method('create')->willReturn(new \ArrayIterator($validators));

        return new PunchoutValidator($resultFactory, $mapFactory, []);
    }

    /**
     * @param string[] $messages
     * @return PunchoutValidatorInterface
     */
    private function validator(array $messages): PunchoutValidatorInterface
    {
        $validator = $this->createMock(PunchoutValidatorInterface::class);
        $validator->method('validate')->willReturn(new ValidationResult(array_map('__', $messages)));
        return $validator;
    }
}
