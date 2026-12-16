<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Model;

/**
 * Compares the buyer organisation that sent a purchase order with the one whose PunchOut session created the cart.
 *
 * Both come from the buyer's cXML From credential, which Gateway copies the same way into both documents: the first
 * Header/From/Credential of the PunchOutSetupRequest becomes params.header.from of the PunchOut session
 * (Magento_PunchOut stores it in punchout_quote.params), and the first Header/From/Credential of the OrderRequest
 * becomes the purchase order header's from_domain and from_identity.
 *
 * This identifies the buyer organisation, not the user: users of one organisation share it.
 */
class PunchoutBuyerMatcher
{
    public const MATCH = 'match';
    public const MISMATCH = 'mismatch';
    /** The cart has a buyer, but the purchase order carries no From identity. Treated as a different buyer. */
    public const NO_ORDER_BUYER = 'no_order_buyer';
    /** The PunchOut session that created the cart carries no From identity with a domain, as with OCI buyers. */
    public const NO_CART_BUYER = 'no_cart_buyer';

    /**
     * @param array $createParams the params of the PunchOut session that created the cart
     * @param string|null $orderDomain the purchase order header's from_domain
     * @param string|null $orderIdentity the purchase order header's from_identity
     * @return string one of the constants above
     */
    public function compare(array $createParams, ?string $orderDomain, ?string $orderIdentity): string
    {
        $cartCredentials = $this->getCredentials($createParams);
        if (!$cartCredentials) {
            return self::NO_CART_BUYER;
        }
        $orderIdentity = $this->normalize($orderIdentity);
        if ($orderIdentity === '') {
            return self::NO_ORDER_BUYER;
        }
        $orderDomain = $this->normalize($orderDomain);
        foreach ($cartCredentials as [$domain, $identity]) {
            if ($identity === $orderIdentity && $domain === $orderDomain) {
                return self::MATCH;
            }
        }
        return self::MISMATCH;
    }

    /**
     * @param array $createParams
     * @return string[] the domains of the cart's From credentials, for the log; never the identities
     */
    public function getCartDomains(array $createParams): array
    {
        return array_values(array_unique(array_column($this->getCredentials($createParams), 0)));
    }

    /**
     * params.header.from is a serialized Gateway Identity: a "data" entry, then one entry per credential with
     * "domain" and "value". Only those two are read.
     *
     * @param array $createParams
     * @return array<int, array{0: string, 1: string}> [domain, identity] pairs, normalized
     */
    private function getCredentials(array $createParams): array
    {
        $from = $createParams['header']['from'] ?? null;
        if (!is_array($from)) {
            return [];
        }
        $credentials = [];
        foreach ($from as $key => $credential) {
            if ($key === 'data' || !is_array($credential) || !isset($credential['value'])
                || !is_scalar($credential['value'])
            ) {
                continue;
            }
            $identity = $this->normalize((string) $credential['value']);
            if ($identity === '') {
                continue;
            }
            $domain = isset($credential['domain']) && is_scalar($credential['domain'])
                ? $this->normalize((string) $credential['domain'])
                : '';
            // Without a domain the identity could belong to any numbering scheme: it is not compared.
            if ($domain !== '') {
                $credentials[] = [$domain, $identity];
            }
        }
        return $credentials;
    }

    /**
     * cXML compares credential domains and identities without regard to case.
     *
     * @param string|null $value
     * @return string
     */
    private function normalize(?string $value): string
    {
        return strtolower(trim((string) $value));
    }
}
