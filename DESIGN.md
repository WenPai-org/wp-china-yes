# 文派叶子（WPCY.COM / wp-china-yes）设计规范

本插件的 WordPress 后台壳层、通用令牌、400 字重、间距刻度、图标与文案规范统一遵循公共设计规范：
[WenPai Admin UI DESIGN.md](https://feicode.com/WenPai-org/wenpai-admin-ui/src/branch/main/DESIGN.md)

本文件仅记录文派叶子作为 WordPress 本土化生态中枢独有的多模块布局、品牌图标库、通知中心与宿主共存规范。

## 1. 后台原型：多模块运维中枢

- **顶级菜单与职责分屏**：通过 `Wenpai_Admin_Menu::register( array( 'top_level' => true ) )` 注册至 `admin.php?page=wpcy`，顶栏按职责拆分概览、功能、服务、诊断、设置等独立视图；二级钻取页与顶栏保持 `1120px` 满宽齐平。
- **首屏与异步探测**：概览页聚焦站点场景、线路测速与国内化健康摘要。所有外部节点测速、目录拉取与诊断均走异步 AJAX 与短周期缓存退避，PHP 渲染期严禁发起同步外部请求。
- **同域服务接管**：服务页如实呈现各共享能力域的实时接管关系（独立专业插件启用时自动接管，停用后自动回退），不堆砌无意义统计条或装饰圆点。
- **样式作用域**：产品专属样式位于 `assets/css/wpcy-admin.css`，严格读取 `var(--wenpai-*)` 令牌，禁止裸色硬编码与全局类名覆盖。

## 2. 品牌色边界与矢量图标库

- **前后台色相分界**：官网与商店品牌绿 `#2E9E6E` 仅用于品牌徽标与仓库/商店视觉资产；后台主按钮、选中 Tab 与交互链接统一使用 `--wenpai-accent`（`#3858e9`）。
- **生态品牌图标库**：`assets/icons/brand/` 集中维护文派及生态产品的单色与圆角矢量标（`*-mark.svg`、`*-rounded.svg`），用于产品目录、安装标签页与服务卡片标识；页内常规功能图标继续使用套件 Remix Icon。
- **WordPress 侧栏菜单图标**：侧栏主菜单采用 `assets/icons/brand/wpcy-menu-wp72.svg` 单色镂空线框 SVG（`fill="white"`、`fill-rule="evenodd"`），确保在浅色与深色侧栏配色下光学重量与原生图标一致。

## 3. 通知中心与 WordPress 宿主共存

- **通知中心隔离**：`assets/css/wpcy-notice-center.css` 仅作用于受控通知容器，不破坏 WordPress 核心 `admin_notices` 或第三方插件告警。
- **原生安装页「文派」标签页**：`plugin-install.php?tab=wenpai` 完整沿用 WordPress 原生 `.plugin-card` 排版，图标使用真实静态 SVG 地址，不写自定义 CSS 覆写原生卡片。
- **菜单收纳与全套白标**：开启可选后台菜单收纳（`admin.group_suite_menus`）后按核心分组整理生态插件菜单；开启白标模式（`WPCY_WHITELABEL` 或自定义品牌名）后全站隐藏官方外链、默认品牌标识与未安装插件推荐槽位。

## 4. 核心样式与视觉资产索引

| 文件 / 目录 | 作用域 | 职责 |
|---|---|---|
| `assets/css/wpcy-admin.css` | `.wenpai-app` | 中枢概览、测速网格与服务目录专属样式 |
| `assets/css/wpcy-notice-center.css` | 通知中心容器 | 受控通知抽屉与分级提示样式，不污染核心通知条 |
| `assets/icons/brand/*-mark.svg` | 后台目录与卡片 | 文派及合作生态产品的单色与圆角品牌矢量标 |
| `assets/icons/brand/wpcy-menu-wp72.svg` | `#adminmenu` | 20×20 单色镂空线框侧栏菜单图标 |

## 5. 商店与仓库视觉资产

- 资源目录：`.wordpress-org/`（已写入 `.distignore`，不打入发行安装 ZIP）
- 商店品牌强调色：`#2E9E6E`
- 视觉原型：`layered-telemetry-sheets`（叠层加速遥测面板构图，含浅色与深色两版横幅及 OG 卡片）

## 6. 本地检查

- 综合质量检查：`bash scripts/gate.sh verify-all`
- 代码与前端检查：按仓库 `composer.json` / `package.json` 脚本执行
