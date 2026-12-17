<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model\Validator;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Validation\ValidationResult;
use Magento\Framework\Validation\ValidationResultFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Punchout2Go\PurchaseOrder\Api\PunchoutData\QuoteItemInterface;
use Punchout2Go\PurchaseOrder\Api\StoreAwareInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\PunchoutValidatorContainerInterface;
use Punchout2Go\PurchaseOrder\Api\Validator\RunsOnlyOnValidRequestInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Model\PunchoutBuyerMatcher;
use Punchout2Go\PurchaseOrder\Model\QuoteReferenceLookup;

/**
 * Accepts a purchase order only when every line names a quote and item, every quote it names is a PunchOut cart of
 * this website whose lines were not already ordered, every line's item belongs to the quote it names, and the buyer
 * who sent the order created each cart. Runs before any quote is loaded, created or changed, and only on a request
 * that passed authentication. There are no settings: every failure refuses the order, except a cart with no buyer
 * identity to compare (as with OCI buyers), which is accepted and logged.
 */
class QuoteReferenceValidator implements RunsOnlyOnValidRequestInterface, StoreAwareInterface
{
    /**
     * The one message every refusal returns. It never names a quote id.
     */
    public const REFUSED = 'The purchase order does not reference a valid PunchOut cart.';

    /**
     * @var QuoteReferenceLookup
     */
    protected $lookup;

    /**
     * @var PunchoutBuyerMatcher
     */
    protected $buyerMatcher;

    /**
     * @var Data
     */
    protected $helper;

    /**
     * @var ValidationResultFactory
     */
    protected $resultFactory;

    /**
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var string|int|null
     */
    protected $storeId = null;

    /**
     * @param QuoteReferenceLookup $lookup
     * @param PunchoutBuyerMatcher $buyerMatcher
     * @param Data $helper
     * @param ValidationResultFactory $resultFactory
     * @param LoggerInterface $logger written whatever the module's Logging setting
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        QuoteReferenceLookup $lookup,
        PunchoutBuyerMatcher $buyerMatcher,
        Data $helper,
        ValidationResultFactory $resultFactory,
        LoggerInterface $logger,
        StoreManagerInterface $storeManager
    ) {
        $this->lookup = $lookup;
        $this->buyerMatcher = $buyerMatcher;
        $this->helper = $helper;
        $this->resultFactory = $resultFactory;
        $this->logger = $logger;
        $this->storeManager = $storeManager;
    }

    /**
     * @param PunchoutValidatorContainerInterface $container
     * @return ValidationResult
     */
    public function validate(PunchoutValidatorContainerInterface $container): ValidationResult
    {
        $lines = $this->getReferencedLines($container->getItems());
        if (!$lines || count($lines) < count($container->getItems())) {
            return $this->refuse(['reason' => 'malformed_line_reference']);
        }

        $quoteIds = array_values(array_unique(array_column($lines, 0)));
        $createParams = $this->lookup->getPunchoutCreateParams($quoteIds);
        $problem = $this->findCartProblem($quoteIds, $lines, $createParams)
            ?? $this->findLineNotInCart($lines);
        if ($problem !== null) {
            return $this->refuse($problem);
        }
        return $this->checkBuyer($quoteIds, $createParams, $container);
    }

    /**
     * Every distinct quote is checked, not only the first line's: a purchase order can combine lines from more than
     * one PunchOut cart.
     *
     * @param int[] $quoteIds
     * @param array<int, array{0: int, 1: int}> $lines [quote id, quote item id] per line
     * @param array<int, array> $createParams
     * @return array|null why the order is refused, or null when every quote passes
     */
    private function findCartProblem(array $quoteIds, array $lines, array $createParams): ?array
    {
        $storeIds = $this->lookup->getQuoteStoreIds($quoteIds);
        foreach ($quoteIds as $quoteId) {
            if (!isset($storeIds[$quoteId])) {
                return ['reason' => 'quote_not_found', 'quote_id' => $quoteId];
            }
            if (!$this->isSameWebsite($storeIds[$quoteId])) {
                return ['reason' => 'quote_from_another_website', 'quote_id' => $quoteId];
            }
        }
        foreach ($quoteIds as $quoteId) {
            if (!isset($createParams[$quoteId])) {
                return ['reason' => 'quote_not_created_by_punchout', 'quote_id' => $quoteId];
            }
        }

        // Allow Reorder is read for the quote's store view, as SalesService does when it builds the order. Only the
        // lines of carts where it is off are looked up: sales_order_item has no index on quote_item_id.
        $checkedLines = array_values(array_filter($lines, function (array $line) use ($storeIds): bool {
            return !$this->helper->isAllowedReorder($storeIds[$line[0]]);
        }));
        if (!$checkedLines) {
            return null;
        }
        $ordered = $this->lookup->getOrderedQuoteItemIds(array_values(array_unique(array_column($checkedLines, 1))));
        foreach ($checkedLines as [$quoteId, $itemId]) {
            if (in_array($itemId, $ordered, true)) {
                return ['reason' => 'line_already_ordered', 'quote_id' => $quoteId];
            }
        }
        return null;
    }

    /**
     * Magento shares a quote across the store views of a website and moves it when the shopper switches store view,
     * so a PunchOut cart can sit in another store view of the same website.
     *
     * @param int $quoteStoreId
     * @return bool
     */
    private function isSameWebsite(int $quoteStoreId): bool
    {
        if ((string) $quoteStoreId === (string) $this->storeId) {
            return true;
        }
        try {
            return (int) $this->storeManager->getStore($quoteStoreId)->getWebsiteId()
                === (int) $this->storeManager->getStore($this->storeId)->getWebsiteId();
        } catch (NoSuchEntityException $e) {
            return false;
        }
    }

    /**
     * A line whose item no longer exists is let through: placing an earlier order for part of a cart removes the
     * cart's other items, so a later purchase order for those lines names items that are gone. The cart and buyer
     * checks still apply to it.
     *
     * @param array<int, array{0: int, 1: int}> $lines
     * @return array|null why the order is refused, or null when no line's item belongs to another quote
     */
    private function findLineNotInCart(array $lines): ?array
    {
        $itemQuoteIds = $this->lookup->getItemQuoteIds(array_values(array_unique(array_column($lines, 1))));
        foreach ($lines as [$quoteId, $itemId]) {
            if (isset($itemQuoteIds[$itemId]) && $itemQuoteIds[$itemId] !== $quoteId) {
                return ['reason' => 'line_not_in_cart', 'quote_id' => $quoteId];
            }
        }
        return null;
    }

    /**
     * A cart whose creating session carries no From identity (OCI buyers) cannot be compared: the order is accepted
     * and the gap is logged. A cart that has one is never accepted for an order without one.
     *
     * @param int[] $quoteIds
     * @param array<int, array> $createParams
     * @param PunchoutValidatorContainerInterface $container
     * @return ValidationResult
     */
    private function checkBuyer(
        array $quoteIds,
        array $createParams,
        PunchoutValidatorContainerInterface $container
    ): ValidationResult {
        $header = $container->getHeader();
        $notCompared = null;
        foreach ($quoteIds as $quoteId) {
            $outcome = $this->buyerMatcher->compare(
                $createParams[$quoteId],
                $header->getFromDomain(),
                $header->getFromIdentity()
            );
            $context = [
                'quote_id' => $quoteId,
                'store_id' => $this->storeId,
                'order_from_domain' => (string) $header->getFromDomain(),
                'cart_from_domains' => $this->buyerMatcher->getCartDomains($createParams[$quoteId]),
            ];
            if ($outcome === PunchoutBuyerMatcher::MISMATCH || $outcome === PunchoutBuyerMatcher::NO_ORDER_BUYER) {
                $reason = $outcome === PunchoutBuyerMatcher::MISMATCH ? 'buyer_mismatch' : $outcome;
                return $this->refuse(['reason' => $reason] + $context);
            }
            if ($outcome !== PunchoutBuyerMatcher::MATCH && $notCompared === null) {
                $notCompared = ['reason' => $outcome] + $context;
            }
        }

        if ($notCompared !== null) {
            $this->logger->warning(
                'Purchase order accepted: a cart it names has no buyer identity to compare with the order\'s.',
                $notCompared
            );
        }
        return $this->accept();
    }

    /**
     * @return ValidationResult
     */
    private function accept(): ValidationResult
    {
        return $this->resultFactory->create(['errors' => []]);
    }

    /**
     * The reason is logged; the caller only gets the generic message.
     *
     * @param array $context
     * @return ValidationResult
     */
    private function refuse(array $context): ValidationResult
    {
        $this->logger->error(
            'Purchase order refused: it does not reference a valid PunchOut cart.',
            $context + ['store_id' => $this->storeId]
        );
        return $this->resultFactory->create(['errors' => [__(self::REFUSED)]]);
    }

    /**
     * @param QuoteItemInterface[] $items
     * @return array<int, array{0: int, 1: int}> [quote id, quote item id] for each line whose reference can be read;
     *     the others are left out
     */
    private function getReferencedLines(array $items): array
    {
        $lines = [];
        foreach ($items as $item) {
            try {
                $quoteId = $item->getMagentoQuoteId();
                $itemId = $item->getMagentoItemId();
            } catch (\Exception $e) {
                continue;
            }
            if ($quoteId > 0 && $itemId > 0) {
                $lines[] = [$quoteId, $itemId];
            }
        }
        return $lines;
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
