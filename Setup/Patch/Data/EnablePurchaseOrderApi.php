<?php
declare(strict_types=1);

namespace Punchout2Go\PurchaseOrder\Setup\Patch\Data;

use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Punchout2Go\PurchaseOrder\Helper\Data;

/**
 * Switches the Enabled setting on wherever an API key is set, so a store view that receives purchase orders today
 * keeps receiving them after the upgrade. A store view without a key stays off (the config.xml default), and so
 * does every store view of a new install.
 *
 * Enabled is written at the same scope the key comes from: default, website or store view. A store view's
 * effective Enabled value therefore equals "has an effective API key", and Enabled = No set later at default or
 * website scope switches off every store view that inherits from that scope.
 *
 * The key is read through the scope config at each scope, i.e. the effective value Magento uses at runtime:
 * core_config_data merged with app/etc/env.php and app/etc/config.php. Reading core_config_data alone would leave
 * a store whose key is set in one of those files switched off.
 *
 * Runs once per install, through Magento's patch tracking.
 */
class EnablePurchaseOrderApi implements DataPatchInterface
{
    /**
     * @var ReinitableConfigInterface
     */
    private $config;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var WriterInterface
     */
    private $configWriter;

    /**
     * @param ReinitableConfigInterface $config
     * @param StoreManagerInterface $storeManager
     * @param WriterInterface $configWriter
     */
    public function __construct(
        ReinitableConfigInterface $config,
        StoreManagerInterface $storeManager,
        WriterInterface $configWriter
    ) {
        $this->config = $config;
        $this->storeManager = $storeManager;
        $this->configWriter = $configWriter;
    }

    /**
     * @return void
     */
    public function apply(): void
    {
        // Read what is stored now, not a configuration cached before this setup run changed it.
        $this->config->reinit();

        $defaultHasKey = $this->hasApiKey(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null);
        if ($defaultHasKey) {
            $this->saveEnabled(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0, true);
        }

        $websiteHasKey = [];
        foreach ($this->storeManager->getWebsites(false) as $website) {
            $websiteId = (int) $website->getId();
            $websiteHasKey[$websiteId] = $this->hasApiKey(ScopeInterface::SCOPE_WEBSITES, $websiteId);
            if ($websiteHasKey[$websiteId] !== $defaultHasKey) {
                $this->saveEnabled(ScopeInterface::SCOPE_WEBSITES, $websiteId, $websiteHasKey[$websiteId]);
            }
        }

        foreach ($this->storeManager->getStores(false) as $store) {
            $storeId = (int) $store->getId();
            $inheritedHasKey = $websiteHasKey[(int) $store->getWebsiteId()] ?? $defaultHasKey;
            $storeHasKey = $this->hasApiKey(ScopeInterface::SCOPE_STORES, $storeId);
            if ($storeHasKey !== $inheritedHasKey) {
                $this->saveEnabled(ScopeInterface::SCOPE_STORES, $storeId, $storeHasKey);
            }
        }

        // The writer saves to core_config_data only, and setup:upgrade cleans no cache after the data patches. The
        // reinit() above cached Enabled = 0 (it reloads the config cache when that cache is on), so without a
        // second reinit() every order would be refused until the cache is flushed. It runs on the same connection
        // as the patch's transaction, so it reads the values saved above.
        $this->config->reinit();
    }

    /**
     * @param string $scope
     * @param int|null $scopeId
     * @return bool
     */
    private function hasApiKey(string $scope, ?int $scopeId): bool
    {
        return strlen((string) $this->config->getValue(Data::XML_PATH_API_KEY, $scope, $scopeId)) > 0;
    }

    /**
     * @param string $scope
     * @param int $scopeId
     * @param bool $enabled
     * @return void
     */
    private function saveEnabled(string $scope, int $scopeId, bool $enabled): void
    {
        $this->configWriter->save(Data::XML_PATH_ENABLED, $enabled ? '1' : '0', $scope, $scopeId);
    }

    /**
     * @return array
     */
    public static function getDependencies(): array
    {
        return [EncryptAuthenticationCredentials::class];
    }

    /**
     * @return array
     */
    public function getAliases(): array
    {
        return [];
    }
}
