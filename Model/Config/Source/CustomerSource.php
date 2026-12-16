<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Where a purchase order's customer account comes from.
 */
class CustomerSource implements OptionSourceInterface
{
    const CONTACT_EMAIL = 'contact_email';
    const CART_CUSTOMER = 'cart_customer';

    /**
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::CONTACT_EMAIL, 'label' => __('PO Contact Email')],
            ['value' => self::CART_CUSTOMER, 'label' => __('PunchOut Cart Customer')],
        ];
    }
}
