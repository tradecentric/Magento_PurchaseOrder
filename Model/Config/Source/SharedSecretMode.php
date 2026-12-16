<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * How the shared secret sent with a purchase order is checked.
 */
class SharedSecretMode implements OptionSourceInterface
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
            ['value' => self::WARN, 'label' => __('Warn (log mismatches, accept the order)')],
            ['value' => self::ENFORCE, 'label' => __('Enforce (refuse mismatches)')],
        ];
    }
}
