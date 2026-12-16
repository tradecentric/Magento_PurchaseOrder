<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\QuoteElementProvider;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Psr\Log\LoggerInterface;
use Punchout2Go\PurchaseOrder\Api\PunchoutData\PunchoutQuoteInterface;
use Punchout2Go\PurchaseOrder\Api\QuoteBuildContainerInterface;
use Punchout2Go\PurchaseOrder\Api\QuoteElementHandlerInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Model\Config\Source\CustomerSource;

/**
 * Chooses the customer account a purchase order is placed on, by the Customer Source setting.
 */
class CustomerHandler implements QuoteElementHandlerInterface
{
    const MISMATCH_MESSAGE = 'Purchase order contact email and PunchOut cart point to different customers.';

    /**
     * @var CustomerRepositoryInterface
     */
    protected $customerRepository;

    /**
     * @var CartRepositoryInterface
     */
    protected $cartRepository;

    /**
     * @var Data
     */
    protected $helper;

    /**
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @param CustomerRepositoryInterface $customerRepository
     * @param CartRepositoryInterface|null $cartRepository
     * @param Data|null $helper
     * @param LoggerInterface|null $logger
     */
    public function __construct(
        CustomerRepositoryInterface $customerRepository,
        ?CartRepositoryInterface $cartRepository = null,
        ?Data $helper = null,
        ?LoggerInterface $logger = null
    ) {
        $this->customerRepository = $customerRepository;
        $this->cartRepository = $cartRepository ?? ObjectManager::getInstance()->get(CartRepositoryInterface::class);
        $this->helper = $helper ?? ObjectManager::getInstance()->get(Data::class);
        $this->logger = $logger ?? ObjectManager::getInstance()->get(LoggerInterface::class);
    }

    /**
     * @param QuoteBuildContainerInterface $quoteBuilder
     * @param PunchoutQuoteInterface $punchoutQuote
     * @throws LocalizedException
     */
    public function handle(QuoteBuildContainerInterface $quoteBuilder, PunchoutQuoteInterface $punchoutQuote): void
    {
        $customerSource = $this->helper->getCustomerSource($punchoutQuote->getStoreId());
        $emailCustomer = $this->findContactEmailCustomer($punchoutQuote);
        $cartCustomer = $this->findCartCustomer($punchoutQuote);

        $this->logMismatch($punchoutQuote, $customerSource, $emailCustomer, $cartCustomer);

        $customer = $customerSource === CustomerSource::CART_CUSTOMER ? $cartCustomer : $emailCustomer;
        if ($customer) {
            $quoteBuilder->setCustomer($customer);
        }
    }

    /**
     * @param PunchoutQuoteInterface $punchoutQuote
     * @return CustomerInterface|null
     * @throws LocalizedException
     */
    protected function findContactEmailCustomer(PunchoutQuoteInterface $punchoutQuote): ?CustomerInterface
    {
        try {
            return $this->customerRepository->get($punchoutQuote->getContact()->getEmail());
        } catch (NoSuchEntityException $e) {
            return null;
        }
    }

    /**
     * @param PunchoutQuoteInterface $punchoutQuote
     * @return CustomerInterface|null
     */
    protected function findCartCustomer(PunchoutQuoteInterface $punchoutQuote): ?CustomerInterface
    {
        try {
            $cart = $this->cartRepository->get($punchoutQuote->getMagentoQuoteId());
            if ((string) $cart->getStoreId() !== (string) $punchoutQuote->getStoreId()) {
                return null;
            }
            $customerId = (int) $cart->getCustomer()->getId();
            if ($cart->getCustomerIsGuest() || !$customerId) {
                return null;
            }
            return $this->customerRepository->getById($customerId);
        } catch (\Throwable $e) {
            // A missing or unreadable cart is left for the rest of the build to handle, as it was before.
            return null;
        }
    }

    /**
     * Logs no customer details: only what is needed to find the order and count the stores affected.
     *
     * @param PunchoutQuoteInterface $punchoutQuote
     * @param string $customerSource
     * @param CustomerInterface|null $emailCustomer
     * @param CustomerInterface|null $cartCustomer
     */
    protected function logMismatch(
        PunchoutQuoteInterface $punchoutQuote,
        string $customerSource,
        ?CustomerInterface $emailCustomer,
        ?CustomerInterface $cartCustomer
    ): void {
        $emailCustomerId = $emailCustomer ? (int) $emailCustomer->getId() : null;
        $cartCustomerId = $cartCustomer ? (int) $cartCustomer->getId() : null;
        if ($emailCustomerId === $cartCustomerId) {
            return;
        }

        if ($emailCustomerId && $cartCustomerId) {
            $reason = 'different_customers';
        } elseif ($emailCustomerId) {
            $reason = 'cart_has_no_customer';
        } else {
            $reason = 'email_has_no_customer';
        }

        try {
            $quoteId = $punchoutQuote->getMagentoQuoteId();
        } catch (\Throwable $e) {
            $quoteId = null;
        }

        $this->logger->warning(self::MISMATCH_MESSAGE, [
            'reason' => $reason,
            'customer_source' => $customerSource,
            'quote_id' => $quoteId,
            'store_id' => $punchoutQuote->getStoreId(),
        ]);
    }
}
