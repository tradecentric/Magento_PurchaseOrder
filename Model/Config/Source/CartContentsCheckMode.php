<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * What happens when a purchase order's lines do not match the contents of the PunchOut cart they name.
 */
class CartContentsCheckMode implements OptionSourceInterface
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
            ['value' => self::WARN, 'label' => __('Warn (log lines that do not match the cart, accept the order)')],
            ['value' => self::ENFORCE, 'label' => __('Enforce (refuse lines that do not match the cart)')],
        ];
    }
}
