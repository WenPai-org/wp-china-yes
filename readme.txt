=== WPCY.COM ===
Contributors: wenpai
Tags: china, performance, mirror, gravatar, cdn
Requires at least: 4.9
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 4.0.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

文派叶子（WPCY.COM）：WordPress 中国生态基础设施插件，提供国内镜像加速与故障回源、Cravatar、公共前端库加速、统一站点通行证与连接诊断能力。

== Description ==

文派叶子（WPCY.COM）面向中国大陆 WordPress 站点，提供 WordPress.org 镜像加速与自动故障回源、Cravatar 头像加速、公共前端资源加速、文派多站点全网统筹与云服务工作空间接入能力。

4.0.0 要求站点运行 **PHP 8.0 及以上**（`Requires PHP: 8.0`），并支持从 3.x 配置自动平滑迁移；旧版 3.9.3 仍在运行 PHP 7.4 的站点须先升级 PHP 至 8.0+ 后再更新。

== Installation ==

1. 确认服务器 PHP 版本不低于 **8.0**（WordPress 4.9+，已验证至 WordPress 7.2）。
2. 从项目 Release 或文派云桥（updates.wenpai.net）获取完整发布 ZIP 包；源码归档不包含构建产物，不能直接安装。
3. 在 WordPress 后台上传并启用；从 3.x 原地覆盖升级会自动无损迁移原有镜像与加速配置。

== Frequently Asked Questions ==

= 从 3.9.x 升级到 4.0.0 会丢失配置吗？ =

不会。4.0.0 支持从 3.9.x 原地升级并自动迁移原有镜像、加速与头像配置。升级前请确认服务器 PHP 版本已达到 8.0 及以上。

= 镜像节点异常时会影响网站正常更新吗？ =

不会。文派叶子内置自动故障回源机制，检测到镜像节点不可达或响应异常时会自动回退原始上游地址。

= 跨境电商站点（WooCommerce）适合使用吗？ =

适合。可在「设置」中切换「跨境站」或「混合站」场景，按需加速后台并自动绕过支付与物流结算接口。

= 启用文派头像、文派云桥等独立插件后会冲突吗？ =

不会。安装并启用对应独立插件后，文派叶子会自动协同接管，避免重复加速或配置冲突。

== Screenshots ==

1. 概览工作台：查看核心通道状态、近 7 日加速趋势与核心节点测速。
2. 设置页：一键切换国内站、跨境站或混合站场景并管理核心加速通道。
3. 功能页：配置前后台语言分离、后台减噪、外链治理、维护模式与 AI 协同。
4. 诊断页：执行国内化体检与一键修复、连通性测速、安全自检与发信检测。

== Changelog ==

= 4.0.0 =

* **升级前提**：最低 PHP 版本提升至 **PHP 8.0**（`Requires PHP: 8.0`），兼容 WordPress 4.9 至 7.2；支持从 3.9.x 配置自动迁移。
* 全新 4.0 架构与管理后台：集成 `wenpai-admin-ui v0.18.7` 与 `wenpai-plugin-core v0.4.5` 双核底座，提供概览、设置、功能、服务、通行证与诊断分屏工作台，支持简单/标准/高级三种界面模式、生态品牌图标及 WordPress 7.2 原生侧边栏图标。
* 扩展套件与白标能力：新增插件安装页「文派」标签页接入，补全菲邮、赛博论坛连接、文派多站点等套件菜单与 OEM 白标规则，并排除平台内部自用插件。
* 加速与互联能力：新增 `recaptcha.net` 路由、WooCommerce 按需加速与支付通道绕过、文派多站点全网策略与防篡改锁定、统一站点通行证以及 WordPress 7.0+ Abilities 治理能力。
* 诊断与打包合规：新增 SMTP 审计、套件检测与在线诊断联动入口；发布包内置 `wpcy-integrity.json` 完整性清单与严格构建排除规则；停用与卸载完整清理计划任务并默认关闭匿名遥测。

= 3.9.3 =

* 镜像故障时自动回到原始上游。
* 移除错误的站点自身资源公共 CDN 重写。
* 修复设置损坏、服务重复初始化、权限检查和 PHP 版本声明。
