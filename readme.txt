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

文派叶子（WPCY.COM）面向中国大陆 WordPress 站点，提供 WordPress.org 镜像加速与自动故障回源、Cravatar 头像加速、公共前端资源加速、文派多站点全网统筹与三司云服务工作空间接入能力。

4.0.0 要求站点运行 **PHP 8.0 及以上**（`Requires PHP: 8.0`），并支持从 3.x 配置自动平滑迁移；旧版 3.9.3 仍在运行 PHP 7.4 的站点须先升级 PHP 至 8.0+ 后再更新。

== Installation ==

1. 确认服务器 PHP 版本不低于 **8.0**（WordPress 4.9+，已验证至 WordPress 7.2）。
2. 从项目 Release 或文派云桥（updates.wenpai.net）获取完整发布 ZIP 包；源码归档不包含构建产物，不能直接安装。
3. 在 WordPress 后台上传并启用；从 3.x 原地覆盖升级会自动无损迁移原有镜像与加速配置。

== Changelog ==

= 4.0.0 =

* **升级前提**：最低 PHP 版本提升至 **PHP 8.0**（`Requires PHP: 8.0`），兼容至 WordPress 7.2；支持从 3.9.3 配置平滑无损迁移。
* 全新 4.0 架构与后台界面：接入 `wenpai-admin-ui v0.17.0` 与 `wenpai-plugin-core v0.2.0` 双核底座，提供概览、设置、功能、服务、通行证与诊断分屏工作台。
* 新增文派多站点（M1）全网策略统筹、锁定键防篡改与子站菜单隐藏开关。
* 新增三司云服务工作空间协议与站点通行证自动签发流程，接入 `wp-china-yes/status` Core Ability 与生态服务守护（`EcoServiceGuard`）。
* 完善生命周期清理：停用与卸载完整清理全部计划任务钩子，默认关闭零 PII 匿名遥测，提供离线演示数据与声明式图说配方。

= 3.9.3 =

* 镜像故障时自动回到原始上游。
* 移除错误的站点自身资源公共 CDN 重写。
* 修复设置损坏、服务重复初始化、权限检查和 PHP 版本声明。
