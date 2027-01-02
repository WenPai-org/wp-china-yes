<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".wordpress-org/og-1200x630-dark.png">
    <source media="(prefers-color-scheme: light)" srcset=".wordpress-org/og-1200x630.png">
    <img alt="文派叶子（WPCY.COM）" src=".wordpress-org/og-1200x630.png" width="100%">
  </picture>
</p>

# 文派叶子（WPCY.COM）

开源 WordPress 与 WooCommerce 中国站点加速与生态底座，由文派（广州）科技有限公司维护，遵循 GPLv3+ 开源无加密发布。

文派叶子（WPCY.COM）面向中国大陆及跨境中文 WordPress 站点，解决 WordPress 核心与扩展更新慢、公共前端库与头像加载受阻、后台冗余请求与通知杂乱等问题，同时提供多站点统筹、国内化体检与生态插件互联能力。

## 4.0.0 核心能力

- **国内 / 跨境 / 混合场景联动**：根据服务器与访客分布一键切换「国内站」「跨境站」「混合站」场景；支持 WooCommerce 按需加速与支付通道自动绕过，确保结算与物流接口稳定直连。
- **核心资源与公共服务加速**：集成 WordPress.org 核心、插件、主题与翻译语言包镜像加速，镜像异常时自动回退原始上游；支持公共前端库、Google Fonts / [文风字体](https://windfonts.com)、[Cravatar 初认头像](https://cravatar.com/)、图库以及 `recaptcha.net` 国内路由加速。
- **后台减噪与外链治理**：按活跃插件智能清理后台促销广告与冗余通知（支持白名单豁免），支持前后台语言分离、外链治理与飞行模式（按精确主机名屏蔽外部 API 请求）。
- **多站点统筹与生态套件互联**：支持 WordPress 多站点全网策略下发、配置防篡改锁定与子站清理；内置插件安装页「文派」标签页与统一站点通行证，并与文派云桥、文派心思、文派素格、文派头像、文派智储等独立开源插件顺畅协同。
- **标准 / 极简 / Agent 三种运行模式**：日常可使用标准模式或仅保留概览、设置与诊断的极简模式；自动化运维场景支持 Agent 模式，可通过 `WPCY_UI_MODE`、`WPCY_AGENT_LOCK` 常量锁定表单，并注册 WordPress 7.0+ Abilities 治理能力。
- **商业白标 OEM 与代理商交付**：面向建站机构提供无侵入品牌白标与代理商模式，可通过统一接口或 `WPCY_WHITELABEL` 常量定制品牌名、图标风格、公告源、文档与支持链接，不改动插件源码，也不影响后续在线更新。
- **国内化体检与可逆修复**：内置连接诊断、插件冲突检测、SMTP 发信审计、慢资源检查、安全头与收录体检，以及可随时回滚的优化开关；发布包随附 `wpcy-integrity.json` 完整性清单与 WP-CLI 核验命令。

## 界面预览

![文派叶子概览工作台](.wordpress-org/screenshot-1.png)

![文派叶子场景与核心加速设置](.wordpress-org/screenshot-2.png)

## 运行环境

- **WordPress**：4.9 及以上（推荐 6.5+，已测试至 WordPress 7.2）
- **PHP**：8.0 及以上（`Requires PHP: 8.0`）
- **部署形态**：支持单站点与 WordPress 多站点（Multisite）

> **从 3.x 升级提示**：4.0.0 支持从 3.9.x 原地升级并自动迁移原有镜像、加速与头像配置。仍在运行 PHP 7.4 的站点请先将 PHP 升级至 8.0 或更高版本后再更新。

## 安装与在线试用

### 安装发布包

1. 从 [GitHub Releases](https://github.com/WenPai-org/wp-china-yes/releases) 或文派云桥（`updates.wenpai.net`）下载最新完整发布 ZIP 包（源码归档不包含前端与依赖构建产物，请勿直接安装源码 ZIP）。
2. 在 WordPress 后台进入「插件 → 安装新插件 → 上传插件」，选择发布 ZIP 包并启用；也可手动解压上传至 `wp-content/plugins/` 目录后在后台启用。

### 浏览器在线试用

无需部署服务器或注册账号，直接在浏览器中启动中文 WordPress 沙盒体验文派叶子 4.0.0：

- [打开 WordPress Playground 在线试用文派叶子](https://play.wenpai.net/playground.html?blueprint-url=https://play.wenpai.net/blueprints/wp-china-yes.json&brand=wenpai)

## 相关链接

- 官方网站：https://wpcy.com
- 使用文档：https://wpcy.com/document
- 更新日志：https://wpcy.com/changelog/wp-china-yes （版本明细见 [CHANGELOG.md](CHANGELOG.md)）
- 社区支持：https://meta.cyberforums.com/c/wenpai/2

## 许可协议与商标声明

本项目遵循 [GNU General Public License v3.0 或更高版本](LICENSE)（GPLv3+）开源发布，代码完全开放无加密。

**Copyright © 2026-2027 文派（广州）科技有限公司**。任何个人与组织均可在严格遵守 GPLv3+ 协议的前提下自由使用、修改、自建服务源或分叉发行本项目，同时须遵守中华人民共和国法律法规，并尊重文派（广州）科技有限公司的版权、商标、商誉及其他合法权益（详见 [copyright.txt](copyright.txt)）。
