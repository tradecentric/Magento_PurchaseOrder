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
use Punchout2Go\PurchaseOrder\Model\Config\Source\BuyerCheckMode;
use Punchout2Go\PurchaseOrder\Model\Config\Source\CartContentsCheckMode;
use Punchout2Go\PurchaseOrder\Model\Config\Source\QuoteReferenceCheckMode;
use Punchout2Go\PurchaseOrder\Model\PunchoutBuyerMatcher;
use Punchout2Go\PurchaseOrder\Model\QuoteReferenceLookup;

/**
 * Accepts a purchase order only when every quote its lines name is a PunchOut cart of this website whose lines were
 * not already ordered, and that the buyer who sent the order created. Runs before any quote is loaded, created
 * or changed, and only on a request that passed authentication.
 *
 * Three settings: the PunchOut Cart Check covers the cart (exists, this website, created by a PunchOut session, lines
 * not already ordered), the Cart Contents Check that the lines match the cart's items, and the Buyer Check who
 * created it. The last two run on every cart a PunchOut create session is bound to, also in cart check warn mode.
 *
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
        // A line whose reference cannot be read is a cart problem, but in warn mode the readable lines are still
        // checked: one bad line must not switch off the cart contents and buyer checks for the others.
        if (!$lines || count($lines) < count($container->getItems())) {
            $refusal = $this->cartProblem(['reason' => 'malformed_line_reference']);
            if ($refusal !== null || !$lines) {
                return $refusal ?? $this->accept();
            }
        }

        $quoteIds = array_values(array_unique(array_column($lines, 0)));
        $createParams = $this->lookup->getPunchoutCreateParams($quoteIds);
        $problem = $this->findCartProblem($quoteIds, $lines, $createParams);
        if ($problem !== null) {
            $refusal = $this->cartProblem($problem);
            if ($refusal !== null) {
                return $refusal;
            }
        }
        // Only the carts a PunchOut create session is bound to can be compared.
        $comparable = array_keys(array_intersect_key(array_flip($quoteIds), $createParams));
        $refusal = $this->checkCartContents($comparable, $lines);
        return $refusal ?? $this->checkBuyer($comparable, $createParams, $container);
    }

    /**
     * Every distinct quote is checked, not only the first line's: a purchase order can combine lines from more than
     * one PunchOut cart.
     *
     * @param int[] $quoteIds
     * @param array<int, array{0: int, 1: int, 2: string}> $lines [quote id, quote item id, part number] per line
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

        $itemIds = array_values(array_filter(array_unique(array_column($lines, 1))));
        $ordered = $itemIds ? $this->lookup->getOrderedQuoteItemIds($itemIds) : [];
        foreach ($lines as [$quoteId, $itemId]) {
            // Read for the quote's store view, as SalesService does when it builds the order.
            if (in_array($itemId, $ordered, true) && !$this->helper->isAllowedReorder($storeIds[$quoteId])) {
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
     * Every line must name an item of the cart it references, and each cart must have at least one line whose part
     * number is its item's SKU. Not every line: Magento_PunchOut sends a custom option as its own line, with the
     * item's reference and the option's SKU.
     *
     * @param int[] $quoteIds
     * @param array<int, array{0: int, 1: int, 2: string}> $lines
     * @return ValidationResult|null the refusal, or null when the order may go on
     */
    private function checkCartContents(array $quoteIds, array $lines): ?ValidationResult
    {
        $mode = $this->helper->getCartContentsCheckMode($this->storeId);
        if ($mode === CartContentsCheckMode::OFF || !$quoteIds) {
            return null;
        }
        $problem = $this->findContentsProblem($quoteIds, $lines);
        if ($problem === null) {
            return null;
        }
        $context = $problem + ['store_id' => $this->storeId];
        if ($mode !== CartContentsCheckMode::ENFORCE) {
            $this->logger->warning(
                'Purchase order accepted in cart contents check warn mode, but its lines do not match the cart.',
                $context
            );
            return null;
        }
        $this->logger->error('Purchase order refused: its lines do not match the cart they reference.', $context);
        return $this->refuse();
    }

    /**
     * @param int[] $quoteIds
     * @param array<int, array{0: int, 1: int, 2: string}> $lines
     * @return array|null
     */
    private function findContentsProblem(array $quoteIds, array $lines): ?array
    {
        $checked = array_flip($quoteIds);
        $items = $this->lookup->getQuoteItems(array_values(array_filter(array_unique(array_column($lines, 1)))));
        $skuMatched = [];
        foreach ($lines as [$quoteId, $itemId, $partId]) {
            if (!isset($checked[$quoteId])) {
                continue;
            }
            if (!isset($items[$itemId]) || $items[$itemId]['quote_id'] !== $quoteId) {
                return ['reason' => 'line_not_in_cart', 'quote_id' => $quoteId];
            }
            if ($this->normalizeSku($partId) !== ''
                && $this->normalizeSku($partId) === $this->normalizeSku($items[$itemId]['sku'])
            ) {
                $skuMatched[$quoteId] = true;
            }
        }
        foreach ($quoteIds as $quoteId) {
            if (!isset($skuMatched[$quoteId])) {
                return ['reason' => 'no_line_matches_cart_sku', 'quote_id' => $quoteId];
            }
        }
        return null;
    }

    /**
     * @param string $sku
     * @return string
     */
    private function normalizeSku(string $sku): string
    {
        return strtolower(trim($sku));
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
        $mode = $this->helper->getBuyerCheckMode($this->storeId);
        if ($mode === BuyerCheckMode::OFF) {
            return $this->accept();
        }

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
                return $this->buyerMismatch($mode, ['reason' => $reason] + $context);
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
     * @param array $context
     * @return ValidationResult|null the refusal, or null in warn mode, where the problem is only logged
     */
    private function cartProblem(array $context): ?ValidationResult
    {
        $context += ['store_id' => $this->storeId];
        if ($this->helper->getQuoteReferenceCheckMode($this->storeId) === QuoteReferenceCheckMode::WARN) {
            $this->logger->warning(
                'Purchase order accepted in PunchOut cart check warn mode, but its line references failed the check.',
                $context
            );
            return null;
        }
        $this->logger->error('Purchase order refused: its line references failed the PunchOut cart check.', $context);
        return $this->refuse();
    }

    /**
     * @param string $mode
     * @param array $context
     * @return ValidationResult
     */
    private function buyerMismatch(string $mode, array $context): ValidationResult
    {
        if ($mode !== BuyerCheckMode::ENFORCE) {
            $this->logger->warning(
                'Purchase order accepted in buyer check warn mode, but a cart it names was created by another buyer.',
                $context
            );
            return $this->accept();
        }
        $this->logger->error('Purchase order refused: a cart it names was created by another buyer.', $context);
        return $this->refuse();
    }

    /**
     * @return ValidationResult
     */
    private function accept(): ValidationResult
    {
        return $this->resultFactory->create(['errors' => []]);
    }

    /**
     * @return ValidationResult
     */
    private function refuse(): ValidationResult
    {
        return $this->resultFactory->create(['errors' => [__(self::REFUSED)]]);
    }

    /**
     * @param QuoteItemInterface[] $items
     * @return array<int, array{0: int, 1: int, 2: string}> [quote id, quote item id, part number] for each line whose
     *     reference can be read; the others are left out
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
            if ($quoteId > 0) {
                $lines[] = [$quoteId, $itemId, (string) $item->getSupplierId()];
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
