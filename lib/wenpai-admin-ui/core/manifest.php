<?php
/**
 * Ordered class file manifest for WenPai Plugin Core.
 *
 * Returned as a plain relative-path array so wenpai_plugin_core_boot() builds
 * a deterministic PSR-4 classmap without unordered glob() scans or Composer.
 *
 * @package WenPai\PluginCore
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

return array(
	'Registry/EcosystemCatalog.php',
	'Security/SecretBox.php',
	'Security/LogScrubberPatterns.php',
	'Security/LogScrubber.php',
	'Security/CryptoAndScrubber.php',
	'Http/UrlValidator.php',
	'Http/CircuitBreaker.php',
	'Http/SignedRequestBuilder.php',
	'Http/SafeHttpClient.php',
	'Storage/OptionMergeHelper.php',
	'Storage/MultisiteOptionStore.php',
	'Jobs/BatchLock.php',
	'Storage/SchemaMigrator.php',
	'Ecosystem/AllowlistExporter.php',
	'Ecosystem/EcoServiceGuard.php',
	'Passport/IdentitySanitizer.php',
	'Passport/PassportClient.php',
	'Wallet/CardCodeNormalizer.php',
	'Wallet/WalletStatusParser.php',
	'Wallet/WalletClient.php',
	'Updater/UpdaterIntegrityGuard.php',
	'Updater/UpdaterInfoFormatter.php',
	'Updater/UpdaterClient.php',
	'Updater/CommercialUpdaterClient.php',
	'ControlPlane/AgentControlState.php',
	'Telemetry/UsageBeacon.php',
	'Ecosystem/SuiteRegistrar.php',
	'Ecosystem/PackageInstaller.php',
	'Ecosystem/InstallTab.php',
	'Abilities/AbilityContract.php',
	'Abilities/WriteGuardStore.php',
	'Abilities/WriteGuard.php',
	'Environment/EnvironmentGuard.php',
);
