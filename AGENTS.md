# 文派叶子（WPCY.COM）代理执行契约

- 仓元真源：`wenpai-plugin.json`（`slug=wp-china-yes` / `channel=wporg` / `multisite_profile=M1`）
- 品牌与文档链接：插件内所有面向用户的文档与帮助链接统一指向 `https://wpcy.com/document`（写作源在 `docs.cocobook.com`，经 `wpdocs` 渲染至 `wpcy.com`）；产品主页为 `https://wpcy.com/`。
- 统一验证入口：
  - `bash scripts/gate.sh lint`
  - `bash scripts/gate.sh test`
  - `bash scripts/gate.sh package`
  - `bash scripts/gate.sh verify-all`
- 结构与工程红线：
  - 单业务 PHP 文件 `<=500L`，严禁在常规页面请求中发起同步外部 HTTP 阻塞调用。
  - 严禁修改 `lib/wenpai-admin-ui/`，保持 `VENDOR_MANIFEST.sha256` 校验 100% 完整。
  - 严禁暂存 `vendor/`、`node_modules/`、`.codegraph/`、`build/`、`dist/` 或 `__pycache__/`。
  - 多站点配置读写遵循 `MultisiteOptionStore`，子站严禁回显网络级敏感凭据。
- 仓库专项红线：公开稳定版本号严格冻结在 `3.9.3`；代码唯一真源位于 GitHub `WenPai-org/wp-china-yes`（`main` 分支），FeiCode 仅作为自动镜像仓。
