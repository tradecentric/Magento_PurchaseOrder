<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Api\Validator;

/**
 * Marks a validator that runs only when every validator before it passed, for example a check that reads the
 * database and is pointless on a request that already failed authentication.
 */
interface RunsOnlyOnValidRequestInterface extends PunchoutValidatorInterface
{
}
