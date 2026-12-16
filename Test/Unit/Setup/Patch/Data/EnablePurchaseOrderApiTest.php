<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Test\Unit\Setup\Patch\Data;

use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Punchout2Go\PurchaseOrder\Helper\Data;
use Punchout2Go\PurchaseOrder\Setup\Patch\Data\EnablePurchaseOrderApi;
use Punchout2Go\PurchaseOrder\Setup\Patch\Data\EncryptAuthenticationCredentials;

/**
 * The patch reads the API key through the scope config, which is where Magento merges app/etc/env.php and
 * app/etc/config.php over core_config_data. It has no database access of its own, so a key that exists only in
 * env.php (no core_config_data row) is seen exactly like one saved in admin.
 *
 * Layout used below: website 1 has store views 1 and 2, website 2 has store view 3.
 */
class EnablePurchaseOrderApiTest extends TestCase
{
    /**
     * @var ReinitableConfigInterface|\PHPUnit\Framework\MockObject\MockObject
     */
    private $config;

    /**
     * @var array
     */
    private $saved = [];

    /**
     * @var string[] reinit / read / save, in call order
     */
    private $calls = [];

    /**
     * @var EnablePurchaseOrderApi
     */
    private $patch;

    protected function setUp(): void
    {
        $this->config = $this->createMock(ReinitableConfigInterface::class);

        $website1 = $this->createMock(WebsiteInterface::class);
        $website1->method('getId')->willReturn(1);
        $website2 = $this->createMock(WebsiteInterface::class);
        $website2->method('getId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getWebsites')->with(false)->willReturn([$website1, $website2]);
        $storeManager->method('getStores')->with(false)->willReturn([
            $this->store(1, 1),
            $this->store(2, 1),
            $this->store(3, 2),
        ]);

        $writer = $this->createMock(WriterInterface::class);
        $writer->method('save')->willReturnCallback(function ($path, $value, $scope, $scopeId) {
            $this->assertSame(Data::XML_PATH_ENABLED, $path);
            $this->saved[] = [$scope, $scopeId, $value];
            $this->calls[] = 'save';
        });

        $this->patch = new EnablePurchaseOrderApi($this->config, $storeManager, $writer);
    }

    public function testKeyAtDefaultScopeEnablesAtDefaultScopeOnly(): void
    {
        // Every store view inherits Enabled from default, so Enabled = No at default switches them all off later.
        $this->givenEffectiveKeys(['default' => '0:3:key']);

        $this->patch->apply();

        $this->assertSame([['default', 0, '1']], $this->saved);
    }

    public function testStoreViewThatClearsAnInheritedKeyStaysOff(): void
    {
        $this->givenEffectiveKeys(['default' => '0:3:key', 'stores' => [2 => '']]);

        $this->patch->apply();

        $this->assertSame([['default', 0, '1'], ['stores', 2, '0']], $this->saved);
    }

    public function testKeyHeldOnlyInEnvPhpAtWebsiteScopeEnablesThatWebsite(): void
    {
        // app/etc/env.php: system/websites/<code>/punchout2go_purchaseorder/authentication/api_key, no DB row.
        $this->givenEffectiveKeys(['websites' => [2 => '0:3:key-from-env-php']]);

        $this->patch->apply();

        $this->assertSame([['websites', 2, '1']], $this->saved);
    }

    public function testKeyHeldOnlyInEnvPhpAtStoreViewScopeEnablesThatStoreView(): void
    {
        $this->givenEffectiveKeys(['stores' => [1 => '0:3:key-from-env-php']]);

        $this->patch->apply();

        $this->assertSame([['stores', 1, '1']], $this->saved);
    }

    public function testNewInstallWithoutKeysEnablesNothing(): void
    {
        $this->givenEffectiveKeys([]);

        $this->patch->apply();

        $this->assertSame([], $this->saved);
    }

    public function testReloadsTheConfigurationBeforeReadingItAndAfterSaving(): void
    {
        // Before: drop a configuration cached before this setup run. After: the writer saves to core_config_data
        // only, so without a second reload the config cache keeps Enabled = 0 and every order is refused.
        $this->config->expects($this->exactly(2))->method('reinit')->willReturnCallback(function () {
            $this->calls[] = 'reinit';
            return $this->config;
        });
        $this->givenEffectiveKeys(['default' => '0:3:key', 'stores' => [3 => '']]);

        $this->patch->apply();

        // Consecutive repeats collapsed: reads of default, then websites and store views; saves at default, store 3.
        $this->assertSame(['reinit', 'read', 'save', 'read', 'save', 'reinit'], $this->collapseRepeats($this->calls));
    }

    public function testRunsAfterTheCredentialEncryptionPatch(): void
    {
        $this->assertSame([EncryptAuthenticationCredentials::class], EnablePurchaseOrderApi::getDependencies());
    }

    /**
     * Builds the effective value at every scope the way Magento resolves it: a store view inherits from its
     * website, a website from default, unless the narrower scope sets its own value.
     *
     * @param array $set ['default' => value, 'websites' => [id => value], 'stores' => [id => value]]
     */
    private function givenEffectiveKeys(array $set): void
    {
        $storeWebsite = [1 => 1, 2 => 1, 3 => 2];
        $this->config->method('getValue')->willReturnCallback(
            function ($path, $scope, $scopeId) use ($set, $storeWebsite) {
                $this->assertSame(Data::XML_PATH_API_KEY, $path);
                $this->assertContains($scope, ['default', 'websites', 'stores']);
                $this->calls[] = 'read';
                $websites = $set['websites'] ?? [];
                $stores = $set['stores'] ?? [];

                if ($scope === 'stores' && array_key_exists($scopeId, $stores)) {
                    return $stores[$scopeId];
                }
                $websiteId = $scope === 'stores' ? $storeWebsite[$scopeId] : $scopeId;
                if ($scope !== 'default' && array_key_exists($websiteId, $websites)) {
                    return $websites[$websiteId];
                }
                return $set['default'] ?? null;
            }
        );
    }

    /**
     * @param string[] $calls
     * @return string[] the calls with consecutive repeats collapsed into one
     */
    private function collapseRepeats(array $calls): array
    {
        $collapsed = [];
        foreach ($calls as $call) {
            if (end($collapsed) !== $call) {
                $collapsed[] = $call;
            }
        }
        return $collapsed;
    }

    /**
     * @param int $storeId
     * @param int $websiteId
     * @return StoreInterface
     */
    private function store(int $storeId, int $websiteId): StoreInterface
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn($storeId);
        $store->method('getWebsiteId')->willReturn($websiteId);
        return $store;
    }
}
