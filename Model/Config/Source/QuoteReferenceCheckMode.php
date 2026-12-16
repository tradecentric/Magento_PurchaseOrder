<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * What happens when a purchase order's line references do not point to a usable PunchOut cart.
 */
class QuoteReferenceCheckMode implements OptionSourceInterface
{
    public const WARN = 'warn';
    public const ENFORCE = 'enforce';

    /**
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::ENFORCE, 'label' => __('Enforce (refuse the order)')],
            ['value' => self::WARN, 'label' => __('Warn (log the problem, accept the order)')],
        ];
    }
}
