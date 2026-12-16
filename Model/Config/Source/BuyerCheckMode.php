<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * What happens when the buyer who sent a purchase order is not the buyer whose PunchOut session created the cart.
 */
class BuyerCheckMode implements OptionSourceInterface
{
    public const OFF = 'off';
    public const WARN = 'warn';
    public const ENFORCE = 'enforce';

    /**
     * @return array
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::OFF, 'label' => __('Off (not checked)')],
            ['value' => self::WARN, 'label' => __('Warn (log a different buyer, accept the order)')],
            ['value' => self::ENFORCE, 'label' => __('Enforce (refuse a different buyer)')],
        ];
    }
}
