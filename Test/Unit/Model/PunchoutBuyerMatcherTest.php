<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Model\PunchoutBuyerMatcher;

class PunchoutBuyerMatcherTest extends TestCase
{
    /**
     * params.header.from as Gateway serializes it: a "data" entry, then one entry per credential.
     *
     * @param array $credentials
     * @return array
     */
    private static function params(array $credentials): array
    {
        return ['operation' => 'create', 'header' => ['from' => ['data' => []] + $credentials]];
    }

    public static function compareProvider(): array
    {
        $cart = self::params([['data' => [], 'value' => 'AN0100', 'domain' => 'NetworkID']]);
        return [
            'same buyer' => [$cart, 'NetworkID', 'AN0100', PunchoutBuyerMatcher::MATCH],
            'case and spaces are ignored' => [$cart, 'networkid', ' an0100 ', PunchoutBuyerMatcher::MATCH],
            'order has no domain' => [$cart, null, 'AN0100', PunchoutBuyerMatcher::MISMATCH],
            'cart credential has no domain: not compared' => [
                self::params([['value' => 'AN0100']]),
                'DUNS',
                'AN0100',
                PunchoutBuyerMatcher::NO_CART_BUYER,
            ],
            'another buyer' => [$cart, 'NetworkID', 'AN0200', PunchoutBuyerMatcher::MISMATCH],
            'same identity in another domain' => [$cart, 'DUNS', 'AN0100', PunchoutBuyerMatcher::MISMATCH],
            'order has no identity' => [$cart, 'NetworkID', '', PunchoutBuyerMatcher::NO_ORDER_BUYER],
            'cart session has no header (OCI)' => [
                ['operation' => 'create', 'body' => []],
                'NetworkID',
                'AN0100',
                PunchoutBuyerMatcher::NO_CART_BUYER,
            ],
            'neither side has a buyer (OCI)' => [
                ['operation' => 'create'],
                null,
                '',
                PunchoutBuyerMatcher::NO_CART_BUYER,
            ],
            'cart session has an empty From' => [
                self::params([]),
                'NetworkID',
                'AN0100',
                PunchoutBuyerMatcher::NO_CART_BUYER,
            ],
            'cart credential without a value' => [
                self::params([['domain' => 'NetworkID', 'value' => '']]),
                'NetworkID',
                'AN0100',
                PunchoutBuyerMatcher::NO_CART_BUYER,
            ],
            'any of several cart credentials' => [
                self::params([['value' => 'X', 'domain' => 'DUNS'], ['value' => 'AN0100', 'domain' => 'NetworkID']]),
                'NetworkID',
                'AN0100',
                PunchoutBuyerMatcher::MATCH,
            ],
        ];
    }

    /**
     * @dataProvider compareProvider
     */
    public function testCompare(array $params, ?string $domain, ?string $identity, string $expected): void
    {
        $this->assertSame($expected, (new PunchoutBuyerMatcher())->compare($params, $domain, $identity));
    }

    public function testCartDomainsNeverIncludeIdentitiesOrOtherData(): void
    {
        $params = self::params([
            ['data' => ['note' => 'other data'], 'value' => 'AN0100', 'domain' => 'NetworkID'],
            ['value' => 'AN0101', 'domain' => 'NetworkID'],
        ]);

        $this->assertSame(['networkid'], (new PunchoutBuyerMatcher())->getCartDomains($params));
    }
}
