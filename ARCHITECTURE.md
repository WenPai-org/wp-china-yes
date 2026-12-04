# WPCY.COM 架构说明 (`WenPai-org/wp-china-yes`)

本文档面向维护 `WenPai-org/wp-china-yes` 主发布仓库的开发者，说明 4.0 架构内核在完成 `<=500L` 模块化重构后的目录边界、核心入口、离线测试命令以及发版回滚检查项。

## 1. 定位与技术栈

- **仓库定位**：文派叶子（WPCY.COM）WordPress 中国大陆连接优化与生态基础设施插件公开发布主仓（插件版本 `3.9.3`，已运行完整 4.0 模块化内核并移除旧版 3.x 框架目录），支持单站点与 WordPress Multisite 网络启用。
- **后端运行环境**：PHP `>=8.0`（`.github/workflows/ci.yml` 矩阵覆盖 PHP `8.0` 至 `8.4`）、WordPress `>=4.9`（Tested up to `7.2`），使用 Composer PSR-4 自动加载（命名空间 `WenPai\ChinaYes\` 映射至 `src/`）。
- **后台界面与开发工具链**：生产后台由内置 PHP 渲染套件 `lib/wenpai-admin-ui/php/load.php` 与轻量原生脚本 `assets/js/wpcy-admin.js` 驱动，不依赖运行时 Webpack 打包；开发校验依赖定义在 `composer.json` 与 `package.json`，包含 PHPCS（WPCS）、PHPStan、PHPUnit、Playwright 与本地 wp-env 集成环境。

## 2. 模块化目录地图（<=500L 重构后）

在 `<=500L` 重构后，所有超长 PHP 业务类与视图类均拆分为同目录 `*Trait.php` 伴生文件，PSR-4 命名空间与外部调用签名保持稳定。

### 2.1 顶层入口、内置 UI 套件与静态资源

| 目录/文件 | 职责说明 |
| --- | --- |
| `wp-china-yes.php` | 插件主入口：定义常量、提供 `wpcy_is_available()` 探针、加载内置 UI 套件与 Composer 自动加载后调用 `Plugin::boot()` |
| `uninstall.php` | 卸载清理脚本：删除 Provider 选项、向导状态、忽略公告及签名缓存，保留主配置 `wp_china_yes` |
| `lib/wenpai-admin-ui/php/load.php` | 内置 PHP 后台 UI 套件入口，设置与组件逻辑拆入 `lib/wenpai-admin-ui/php/traits/` |
| `lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256` | 内置 UI 套件文件完整性 SHA-256 校验清单 |
| `assets/js/wpcy-admin.js` | 后台主脚本，加载与协调各功能子脚本 |
| `assets/js/wpcy-admin-core.js` | 后台公共交互与请求工具 |
| `assets/js/wpcy-admin-overview.js` | 总览页脚本，协同 `assets/js/wpcy-admin-diagnose.js`、`assets/js/wpcy-admin-settings.js`、`assets/js/wpcy-admin-wizard.js` |
| `assets/js/wpcy-apps.js` | 应用中心与桥接脚本，协同 `assets/js/wpcy-apps-bridge.js`、`assets/js/wpcy-manifest-ui.js`、`assets/js/wpcy-notice-center.js`、`assets/js/wpcy-probes.js`、`assets/js/wpcy-providers.js` |
| `assets/css/wpcy-admin.css` | 后台样式主表，配套 `assets/css/wpcy-notice-center.css` |
| `prototypes/wpcy/build.php` | 后台静态 HTML 原型构建与一致性检查脚本 |
| `scripts/build-release.sh` | 发布包构建脚本，生成 `wp-china-yes-<version>.zip` 与 SHA-256 文件 |
| `scripts/sync-version.sh` | 同步插件版本号脚本，配套 `scripts/changelog-cut.sh`、`scripts/lint-naming.php`、`scripts/sign-ruleset.php`、`scripts/build-wpcy-tokens.py` |

### 2.2 `src/` 业务域与伴生 Trait 分组

- **核心内核 (`src/Core/`)**：
  - 引导与容器：`src/Core/Plugin.php`、`src/Core/Container.php`、`src/Core/ModuleRegistry.php`、`src/Core/Environment.php`。
  - 日志与更新：`src/Core/Logger.php`、`src/Core/SelfUpdater.php`、`src/Core/LogScrubber.php` + `src/Core/LogScrubberMaskTrait.php`。
- **配置与 Schema (`src/Config/`)**：
  - 存储与校验：`src/Config/Repository.php` + `src/Config/RepositoryInternalsTrait.php`、`src/Config/Schema.php` + `src/Config/SchemaSectionsTrait.php`、`src/Config/Validator.php`。
  - 默认值与场景档：`src/Config/Defaults.php`、`src/Config/Profile.php`、`src/Config/ProfileSuggest.php`。
- **后台控制器与视图 (`src/Admin/`)**：
  - 入口与辅助：`src/Admin/AdminModule.php` + `src/Admin/AdminModuleWidgetsTrait.php`、`src/Admin/AdminAssetEnqueuer.php`、`src/Admin/KitRenderer.php`、`src/Admin/RecoveryPage.php`、`src/Admin/MaintenanceModule.php`、`src/Admin/WhiteLabel.php`。
  - 公告与通知：`src/Admin/Announcements/AnnouncementsModule.php` + `src/Admin/Announcements/AnnouncementsStorageTrait.php`；`src/Admin/NoticeControl/NoticeControlModule.php`、`src/Admin/NoticeControl/NoticeCenter.php`、`src/Admin/NoticeControl/PromoRules.php`。
  - 总览与功能视图：`src/Admin/Views/OverviewView.php`、`src/Admin/Views/OverviewWidgets.php` + `src/Admin/Views/OverviewWidgetsToolsTrait.php`、`src/Admin/Views/FeaturesView.php` + `src/Admin/Views/FeaturesViewDetailsTrait.php`、`src/Admin/Views/ServicesView.php` + `src/Admin/Views/ServicesViewRowsTrait.php`。
  - 设置与向导视图：`src/Admin/Views/SettingsView.php`、`src/Admin/Views/DiagnoseView.php`、`src/Admin/Views/WizardView.php`、`src/Admin/Views/OutboundView.php`、`src/Admin/Views/LicensesView.php`、`src/Admin/Views/WhiteLabelView.php`。
- **连接优化 (`src/Connectivity/`)**：
  - WordPress.org 镜像：`src/Connectivity/WordPressOrg/WordPressOrgModule.php` + `src/Connectivity/WordPressOrg/WordPressOrgHttpTrait.php`、`src/Connectivity/WordPressOrg/MirrorProbe.php`、`src/Connectivity/WordPressOrg/Origins.php`。
  - 公共前端资源：`src/Connectivity/PublicAssets/PublicAssetsModule.php`、`src/Connectivity/PublicAssets/AssetMap.php`、`src/Connectivity/PublicAssets/BrowserFallbackLoader.php`。
  - Manifest 验签与路由：`src/Connectivity/PublicAssets/Manifest.php` + `src/Connectivity/PublicAssets/ManifestStorageTrait.php`、`src/Connectivity/PublicAssets/ManifestRouter.php`、`src/Connectivity/PublicAssets/ManifestVerifier.php` + `src/Connectivity/PublicAssets/ManifestVerifierHelpersTrait.php`。
  - 其余连接模块：`src/Connectivity/Avatar/AvatarModule.php`、`src/Connectivity/IconPhotos/IconPhotosModule.php`、`src/Connectivity/AdminLocale/AdminLocaleModule.php`、`src/Connectivity/DashboardFeeds/DashboardFeedsModule.php`、`src/Connectivity/Heartbeat/HeartbeatModule.php`。
- **REST 与 WP-CLI (`src/Rest/`, `src/Cli/`)**：
  - REST 路由与核心控制器：`src/Rest/RestModule.php` + `src/Rest/RestModuleRoutesTrait.php`、`src/Rest/Permissions.php`、`src/Rest/DocumentWriter.php` + `src/Rest/DocumentWriterHelpersTrait.php`、`src/Rest/AppsController.php` + `src/Rest/AppsControllerHelpersTrait.php`。
  - 领域 REST 控制器：`src/Rest/SettingsController.php`、`src/Rest/NetworkSettingsController.php`、`src/Rest/DiagnosticsController.php`、`src/Rest/ManifestController.php`、`src/Rest/CatalogController.php`、`src/Rest/SuiteController.php`、`src/Rest/ToolsController.php`、`src/Rest/RecoveryController.php`。
  - WP-CLI 入口：`src/Cli/wp-cli.php` 与 `src/Cli/StatusCommand.php`、`src/Cli/DoctorCommand.php`、`src/Cli/ConfigCommand.php`、`src/Cli/MigrateCommand.php`。
- **诊断、隐私、提供商、应用与服务**：
  - 诊断：`src/Diagnostics/Checker.php` + `src/Diagnostics/CheckerProbeTrait.php`、`src/Diagnostics/ConflictDetector.php` + `src/Diagnostics/ConflictDetectorScanTrait.php`、`src/Diagnostics/DiagnosticsModule.php`、`src/Diagnostics/HealthAudit.php`、`src/Diagnostics/SiteHealth.php`。
  - 隐私：`src/Privacy/DataResidency/DataResidencyModule.php` + `src/Privacy/DataResidency/DataResidencyModuleHelpersTrait.php`、`src/Privacy/DataResidency/Ruleset.php` + `src/Privacy/DataResidency/RulesetVerifyTrait.php`、`src/Privacy/SiteBlocklist/SiteBlocklistModule.php`、`src/Privacy/rulesets/baseline.json`。
  - 提供商：`src/Providers/ProviderService.php` + `src/Providers/ProviderServiceHelpersTrait.php`、`src/Providers/Store.php` + `src/Providers/StorePersistenceTrait.php`、`src/Providers/SecretBox.php`、`src/Providers/UpdateBridge.php`、`src/Providers/UrlGuard.php`、`src/Providers/WcAmClient.php`。
  - 应用中心：`src/Apps/AppsModule.php`、`src/Apps/Index.php` + `src/Apps/IndexStorageTrait.php`、`src/Apps/Bridge.php`、`src/Apps/ManifestVerifier.php`。
  - 云服务与绑定：`src/Services/Catalog/CatalogModule.php`、`src/Services/Entitlements/EntitlementsModule.php` + `src/Services/Entitlements/EntitlementsCacheTrait.php`、`src/Services/SiteBinding/SiteBindingModule.php` + `src/Services/SiteBinding/SiteBindingHelpersTrait.php`。
  - 迁移与数据统计：`src/Migration/Runner.php`、`src/Migration/Mappers.php` + `src/Migration/MappersHelpersTrait.php`、`src/Migration/Backup.php`、`src/Stats/Events.php` + `src/Stats/EventsRenderTrait.php`、`src/Stats/Counters.php`。
  - 遥测与字体集成：`src/Telemetry/Report.php` + `src/Telemetry/ReportCollectorsTrait.php`、`src/Integrations/Windfonts/WindfontsModule.php`。

## 3. 核心入口与数据流

- **启动与按场景挂载**：`wp-china-yes.php` 加载 `lib/wenpai-admin-ui/php/load.php` 与 Composer 自动加载后调用 `WenPai\ChinaYes\Core\Plugin::boot()`。`Plugin` 实例化 `Container`、`Environment` 与 `ModuleRegistry`，仅在当前请求场景（前台、后台、REST、WP-CLI、Cron）匹配时执行对应模块的 `register()`，避免无关 Hook 开销。
- **REST 路由边界**：`src/Rest/RestModule.php` 在命名空间 `wpcy/v1` 注册设置、网络设置、诊断、Manifest、目录、数据驻留、恢复动作与站点绑定端点，所有写操作统一经 `src/Rest/Permissions.php` 校验管理员与多站点 Super Admin 权限。
- **WP-CLI 入口**：CLI 场景下由 `Core\Plugin::boot()` 引入 `src/Cli/wp-cli.php`，以 `WPCY_CLI_REGISTERED` 防重入，注册 `wp wpcy status`、`wp wpcy doctor`、`wp wpcy config`、`wp wpcy migrate` 四个子命令，并挂接 `Diagnostics\SiteHealth`。
- **读写边界与验真约束**：所有插件配置统一由 `src/Config/Repository.php` 读写（包含多站点网络级与站点级继承顺序及 Schema 校验）；公共资源 Manifest、应用索引与数据驻留规则均通过 Ed25519 验签后方可进入缓存；外部 Provider 密钥经 `src/Providers/SecretBox.php` 加密持久化，日志输出前由 `src/Core/LogScrubber.php` 脱敏。

## 4. 离线验证与测试命令

所有 PHPUnit 单元测试均依托 `tests/bootstrap-unit.php` 的本地 Stub 运行，无需启动 WordPress 数据库：

```bash
# 1. PHP 语法全量扫描
find src tests wp-china-yes.php uninstall.php -name '*.php' -print0 | xargs -0 -n1 php -l

# 2. 一键运行编码规范（PHPCS）、静态分析（PHPStan）与 17 个 PHPUnit 套件
composer check

# 3. 分步执行单项检查
composer lint
composer analyse
composer test:unit

# 4. 定向运行单个测试套件与自更新单测
vendor/bin/phpunit --testsuite rest
vendor/bin/phpunit --testsuite connectivity
php tests/unit-self-updater.php

# 5. 前端原生脚本语法、原型一致性、令牌与内置 UI 套件哈希校验
node --check assets/js/wpcy-admin.js
php prototypes/wpcy/build.php --check
(cd lib/wenpai-admin-ui && grep -v '^#' VENDOR_MANIFEST.sha256 | sha256sum -c -)
npm run tokens:check
npm run format:check
```

若本机已启动本地 WordPress 测试环境（`npm run env:start`），可继续执行集成与端到端回归：

```bash
bash tests/wordpress-smoke.sh
bash tests/integration-cli.sh
bash tests/integration-providers.sh
bash tests/integration-recovery.sh
bash tests/integration-stats.sh
bash tests/integration-windfonts.sh
npm run test:e2e
```

## 5. 发版前检查与回滚提示

### 5.1 打包与递归目录校验
- 调整版本时先运行 `scripts/sync-version.sh` 统一插件头与常量，再运行 `bash scripts/build-release.sh` 在 `dist/` 生成 `wp-china-yes-<version>.zip` 与 `.sha256` 文件。
- `scripts/build-release.sh` 使用 `rsync -a` 递归同步 `src/`、`lib/wenpai-admin-ui/` 与 `assets/`，随后在临时目录运行 `composer install --no-dev --optimize-autoloader` 生成优化类图并删除 `composer.json` 与 `composer.lock`。重构拆分出的全部 `*Trait.php` 与 `lib/wenpai-admin-ui/php/traits/` 必须保留在既有 `src/`、`lib/` 目录树下，防止被排除规则遗漏。
- 打包脚本与 `.github/workflows/ci.yml` 强制门禁：归档必须包含 `lib/wenpai-admin-ui/php/load.php` 与 `assets/js/wpcy-admin.js`，且严禁包含 `tests/`、`docs/`、`prototypes/`、`scripts/` 或已删除的旧版 3.x 目录（`framework/`、`Service/`、`client/`、`templates/`）。

### 5.2 安全约束与回滚路径
- 发版前需确认 `lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256` 校验全绿，规则集变更均通过 `scripts/sign-ruleset.php` 签名，且归档内不存在任何本地私钥或测试夹具。
- 线上异常回滚时，直接覆盖恢复上一版本的 `wp-china-yes-<prev>.zip` 插件目录；如需应急恢复连通性，可通过 `wp wpcy config` 或隐藏恢复页 `src/Admin/RecoveryPage.php` 重置连接策略。由于 `uninstall.php` 不删除 `wp_china_yes` 主配置且 `src/Migration/Backup.php` 保存迁移备份，版本回退不会丢失站点配置。
