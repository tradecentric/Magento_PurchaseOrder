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

    public function testReloadsTheConfigurationBeforeReadingIt(): void
    {
        $reloaded = false;
        $this->config->expects($this->once())->method('reinit')->willReturnCallback(function () use (&$reloaded) {
            $reloaded = true;
            return $this->config;
        });
        $this->config->method('getValue')->willReturnCallback(function () use (&$reloaded) {
            $this->assertTrue($reloaded, 'The configuration was read before it was reloaded.');
            return null;
        });

        $this->patch->apply();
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
                $default = $set['default'] ?? null;
                if ($scope === 'default') {
                    return $default;
                }
                if ($scope === 'websites') {
                    return array_key_exists($scopeId, $set['websites'] ?? [])
                        ? $set['websites'][$scopeId]
                        : $default;
                }
                $this->assertSame('stores', $scope);
                if (array_key_exists($scopeId, $set['stores'] ?? [])) {
                    return $set['stores'][$scopeId];
                }
                $websiteId = $storeWebsite[$scopeId];
                return array_key_exists($websiteId, $set['websites'] ?? [])
                    ? $set['websites'][$websiteId]
                    : $default;
            }
        );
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
