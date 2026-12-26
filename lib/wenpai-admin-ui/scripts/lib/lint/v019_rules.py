"""v0.19.0 lint gates (wenpai-admin-lint.py v2.0): runtime safety, CSS loophole closure,
EcoServiceGuard positional ID check, helper key contracts, hard copy bans, and kit self-copy lint."""
from __future__ import annotations

import re
from pathlib import Path

from .copy_and_tier import COPY_STRING_RE, _is_non_ui_copy_file
from .css_rules import EMBED_CSS, THEME_PRESET_CSS, TOKENS_CSS, WPCY_TOKENS_CSS, _COMMENT, _URL
from .kit_lint import _disabled_lines, iter_plugin_page_files, iter_product_css, strip_php_comments
from .v016_rules import CANONICAL_ECO_SERVICE_IDS

_SKIP_DIRS = {"lib", "vendor", "node_modules", "tests", ".git", "dist", "build"}

# Hard copy bans (case-insensitive for ASCII, exact/regex for CJK & patterns).
_COPY_HARD_BANS_CI = (
    "前往",
    "立即",
    "一键",
    "无损",
    "始终免费",
    "保持免费",
    "永久免费",
    "我已知晓",
    "暂无",
    "（推荐）",
    "（默认）",
    "（可选）",
    "（wpmind）",
    "（wpsss）",
    "（wpbridge）",
    "（wpfonts）",
    "（wordyeah）",
    "文派云",
    "实景编辑",
    "视觉标注",
    "心思点数",
    "站群",
    "git it write",
    "ed25519",
    "example.com",
    "example.org",
    "example.net",
    "127.0.0.1",
    "配置心思",
)
_COPY_HARD_RE = (
    (re.compile(r"\bblog\s+\d+\b", re.I), "internal blog ID leaked in UI copy"),
    (re.compile(r"\bAdminCDN\b"), "AdminCDN must use lowercase 'adminCDN'"),
    (re.compile(r"\b(?:WPMaps|WPDocs|WPFonts|WPPhoto|WPCaptcha|WPSlug|WPSSS|WPMind|WPBridge|WPBee|WPAvatar|WPComments)\s*·\s*[\u4e00-\u9fff]{2,}"), "avoid 'English · 中文' concat in nav/gate copy"),
)
_CJK_QUOTED_RE = re.compile(r"""'((?:[^'\\]|\\.)*[\u4e00-\u9fff](?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*[\u4e00-\u9fff](?:[^"\\]|\\.)*)" """)
_CJK_STR_RE = re.compile(r"""'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)" """)
_HTML_ATTR_RE = re.compile(r"""\b(?:placeholder|title)\s*=\s*(?:"([^"]+)"|'([^']+)')""", re.I)
_CJK_CHAR_RE = re.compile(r"[\u4e00-\u9fff]")
_PURE_URL_RE = re.compile(r"^https?://\S+$", re.I)

_GHOST_CLASS_RE = re.compile(r"""(?:\.(?:field-k|wenpai-empty|wenpai-seg)(?![a-zA-Z0-9_-])|class\s*=\s*["'][^"']*\b(?:field-k|wenpai-empty|wenpai-seg)\b)""")
_BROAD_TIER_C_SEL_RE = re.compile(r"""\[data-wenpai-product\s*\^=\s*["']wei-["']\]""")
_ICON_SVG_CALL_RE = re.compile(r"""Wenpai_Admin_Icons::svg\s*\(\s*['"]([a-z0-9_-]+)['"]""")
_UI_HELPER_ICON_RE = re.compile(
    r"""Wenpai_Admin_UI::(?:row|card_open|section|next|disclosure|empty_state|notice|unlock_gate|stat_hub|statbar|status_row|help_page)(?:_html)?\s*\([^;]{0,900}['"]icon['"]\s*=>\s*['"]([a-z0-9_-]+)['"]""",
    re.S,
)
_LEFT_STRIPE_RE = re.compile(r"\bborder-(?:left|inline-start)\s*:\s*3px\s+solid\b", re.I)
_VAR_WENPAI_RE = re.compile(r"var\(\s*(--wenpai-[a-z0-9-]+)")
_INLINE_STYLE_TAG_RE = re.compile(r"<style\b[^>]*>(.*?)</style>", re.I | re.S)
_INLINE_STYLE_ATTR_RE = re.compile(r"""\bstyle\s*=\s*(?:"([^"]+)"|'([^']+)')""", re.I)
_HEX_RE = re.compile(r"#[0-9a-fA-F]{3,8}\b")
_BOLD_WEIGHT_RE = re.compile(r"\bfont-weight\s*:\s*(?:[5-9]00|bold|bolder)\b", re.I)

_REMOTE_HTTP_RE = re.compile(r"\bwp_remote_(?:get|post|request)\s*\(")
_RENDER_FN_RE = re.compile(r"\bfunction\s+(?:render_\w+|page_\w+|display_\w+|view_\w+)\s*\(", re.I)
_PRE_INIT_TD_RE = re.compile(
    r"add_action\s*\(\s*['\"]plugins_loaded['\"]\s*,[^;]{0,600}load_plugin_textdomain\s*\(",
    re.S,
)
_PRE_INIT_I18N_HOOK_RE = re.compile(
    r"add_action\s*\(\s*['\"]plugins_loaded['\"]\s*,\s*(?:static\s+)?function\s*\([^)]*\)\s*\{([^}]{0,1200})\}",
    re.S,
)
_I18N_CALL_RE = re.compile(r"\b(?:__|esc_html__|esc_attr__|_e|esc_html_e|_x)\s*\(")

_PASSWORD_INPUT_RE = re.compile(r"<input\b[^>]*\btype\s*=\s*['\"]password['\"][^>]*>", re.I | re.S)
_SECRET_PLAINTEXT_VAL_RE = re.compile(
    r"<input\b[^>]*\btype\s*=\s*['\"]password['\"][^>]*\bvalue\s*=\s*['\"][^'\"]*(?:\$|echo|esc_attr)[^'\"]*['\"][^>]*>",
    re.I | re.S,
)
_LITERAL_MASK_RE = re.compile(r"""['"]\*{6,}['"]""")

_RAW_ERR_UI_RE = re.compile(r"(?:echo|print|sprintf|esc_html|esc_attr|notice_html|notice)\s*\([^;\n]{0,200}->(?:get_error_message|getMessage)\s*\(")
_JS_HTML_ERR_RE = re.compile(r"""\.html\s*\([^)\n]{0,120}\b(?:err|error|msg|message)\b""", re.I)
_ERROR_LOG_SQL_RE = re.compile(r"\berror_log\s*\(\s*\$sql\b", re.I)
_JS_CONFIRM_ALERT_RE = re.compile(r"(?:(?<![.\w$])(?:confirm|alert)|window\.(?:confirm|alert))\s*\(")

_ECO_CTOR_RE = re.compile(
    r"new\s+(?:\\?WenPai\\PluginCore\\Ecosystem\\)?EcoServiceGuard\s*\(\s*[^,]+,\s*(?:array\s*\(|\[)([^\)\]]+)\s*(?:\)|\])",
    re.S,
)
_HELP_ITEMS_RE = re.compile(
    r"Wenpai_Admin_UI::help(?:_page)?(?:_html)?\s*\(.{0,1500}['\"]items['\"]\s*=>\s*(?:array\s*\(|\[)",
    re.S,
)
_NOTICE_TYPE_RE = re.compile(
    r"Wenpai_Admin_UI::notice(?:_html)?\s*\([^;]{0,400}['\"]type['\"]\s*=>",
    re.S,
)
_UNLOCK_INLINE_OUTSIDE_RE = re.compile(
    r"</div>\s*(?:\?>\s*<\?php\s*)?(?:echo\s+)?Wenpai_Admin_UI::unlock_gate(?:_html)?\s*\([^;]{0,600}['\"]inline['\"]\s*=>\s*true",
    re.S,
)
_UNLOCK_ACTIVE_NO_DESC_RE = re.compile(
    r"Wenpai_Admin_UI::unlock_gate(?:_html)?\s*\(([^;]{0,800})\)",
    re.S,
)

# Kit self-copy violations forbidden inside wenpai-admin-ui/php/, src/js/, and strings.json (KIT-05 / v0.19.1).
_KIT_SELF_COPY_BANS = (
    "前往网络设置",
    "前往快捷充值",
    "点击复制",
    "立即启用",
    "立即结束接管",
    "无损降级预览",
    "无损暂停",
    "无损回退",
    "mirror.example.net",
    "（WPMind）",
)


def _iter_plugin_php(plugin_root: Path) -> list[Path]:
    out: list[Path] = []
    for path in sorted(plugin_root.rglob("*.php")):
        if not path.is_file():
            continue
        if any(part in _SKIP_DIRS for part in path.relative_to(plugin_root).parts):
            continue
        out.append(path)
    return out


def _iter_admin_js(plugin_root: Path) -> list[Path]:
    out: list[Path] = []
    for sub in ("assets/js", "js/admin", "js"):
        d = plugin_root / sub
        if not d.is_dir():
            continue
        for path in sorted(d.rglob("*.js")):
            if not path.is_file() or path.name.endswith(".min.js"):
                continue
            rel = path.relative_to(plugin_root).as_posix().lower()
            if any(tok in rel for tok in ("frontend", "front-", "public", "block-", "editor-")):
                continue
            if path not in out:
                out.append(path)
    return out


def _collect_defined_wenpai_vars(kit_root: Path | None) -> set[str]:
    defined: set[str] = set()
    if kit_root is None or not kit_root.is_dir():
        return defined
    for css_name in (TOKENS_CSS, "wenpai-admin.css"):
        f = kit_root / "css" / css_name
        if f.is_file():
            for m in re.finditer(r"(--wenpai-[a-z0-9-]+)\s*:", f.read_text(errors="replace")):
                defined.add(m.group(1))
    return defined


def _collect_valid_icon_keys(kit_root: Path | None) -> set[str]:
    keys: set[str] = {"feather"}
    if kit_root is None or not kit_root.is_dir():
        return set()
    paths_php = kit_root / "icons" / "paths.php"
    if paths_php.is_file():
        for m in re.finditer(r"['\"]([a-z0-9_-]+)['\"]\s*=>\s*['\"]", paths_php.read_text(errors="replace")):
            keys.add(m.group(1))
    brands_php = kit_root / "php" / "data" / "brand-icons.php"
    if brands_php.is_file():
        for m in re.finditer(r"^\s*['\"]([a-z0-9_-]+)['\"]\s*=>\s*array\s*\(", brands_php.read_text(errors="replace"), re.M):
            keys.add(m.group(1))
    return keys if len(keys) > 1 else set()


def lint_kit_self_copy(kit_root: Path) -> list[dict]:
    """Ensure wenpai-admin-ui PHP, src/js, and strings.json never emit banned copy (KIT-05 / v0.19.1)."""
    findings: list[dict] = []
    php_dir = kit_root / "php"
    if php_dir.is_dir():
        for path in sorted(php_dir.rglob("*.php")):
            if not path.is_file():
                continue
            raw = path.read_text(errors="replace")
            stripped = strip_php_comments(raw)
            rel = path.relative_to(kit_root).as_posix()
            for needle in _KIT_SELF_COPY_BANS:
                idx = stripped.find(needle)
                if idx != -1:
                    line_no = stripped.count("\n", 0, idx) + 1
                    findings.append(
                        {
                            "file": f"{rel}:{line_no}",
                            "kind": "COPY",
                            "rule": "kit-self-copy",
                            "why": f"kit PHP contains banned copy '{needle}'",
                            "needle": needle,
                        }
                    )
            if path.name == "trait-wenpai-admin-ui-help-telemetry.php":
                idx = stripped.find(">已关闭<")
                if idx != -1:
                    line_no = stripped.count("\n", 0, idx) + 1
                    findings.append(
                        {
                            "file": f"{rel}:{line_no}",
                            "kind": "COPY",
                            "rule": "kit-self-copy",
                            "why": "help-telemetry switch off-state must use '未开启', not '已关闭'",
                        }
                    )
    scan_extras: list[Path] = []
    js_dir = kit_root / "src" / "js"
    if js_dir.is_dir():
        scan_extras.extend(sorted(p for p in js_dir.glob("*.js") if p.is_file()))
    strings_file = kit_root / "strings.json"
    if strings_file.is_file():
        scan_extras.append(strings_file)
    for path in scan_extras:
        raw = path.read_text(errors="replace")
        rel = path.relative_to(kit_root).as_posix()
        for needle in _KIT_SELF_COPY_BANS:
            idx = raw.find(needle)
            if idx != -1:
                line_no = raw.count("\n", 0, idx) + 1
                findings.append(
                    {
                        "file": f"{rel}:{line_no}",
                        "kind": "COPY",
                        "rule": "kit-self-copy",
                        "why": f"kit asset contains banned copy '{needle}'",
                        "needle": needle,
                    }
                )
    return findings


def _check_copy_string(val: str, rel: str, line_no: int, findings: list[dict], seen: set[tuple[int, str]]) -> None:
    s = val.strip()
    if not s or _PURE_URL_RE.match(s):
        return
    low = s.lower()
    for term in _COPY_HARD_BANS_CI:
        if term in low:
            sig = (line_no, term)
            if sig not in seen:
                seen.add(sig)
                findings.append(
                    {
                        "file": f"{rel}:{line_no}",
                        "kind": "COPY",
                        "rule": "copy-hard-bans",
                        "why": f"banned UI copy '{term}'",
                        "needle": term,
                    }
                )
    for rx, why in _COPY_HARD_RE:
        m = rx.search(s)
        if m:
            sig = (line_no, m.group(0))
            if sig not in seen:
                seen.add(sig)
                findings.append(
                    {
                        "file": f"{rel}:{line_no}",
                        "kind": "COPY",
                        "rule": "copy-hard-bans",
                        "why": f"{why}: '{m.group(0)}'",
                        "needle": m.group(0),
                    }
                )


def _lint_css_loopholes(plugin_root: Path, kit_root: Path | None) -> list[dict]:
    findings: list[dict] = []
    defined_vars = _collect_defined_wenpai_vars(kit_root)
    for path in iter_product_css(plugin_root):
        raw = path.read_text(errors="replace")
        rel = path.relative_to(plugin_root).as_posix()
        disabled_ghost = _disabled_lines(raw, {"ghost-class", "all"})
        disabled_stripe = _disabled_lines(raw, {"no-3px-left-stripe", "all"})
        disabled_tok = _disabled_lines(raw, {"undefined-wenpai-token", "all"})
        clean = _URL.sub(lambda m: re.sub(r"[^\n]", " ", m.group(0)), _COMMENT.sub(lambda m: re.sub(r"[^\n]", " ", m.group(0)), raw))

        for m in _GHOST_CLASS_RE.finditer(clean):
            ln = clean.count("\n", 0, m.start()) + 1
            if ln not in disabled_ghost:
                findings.append({"file": f"{rel}:{ln}", "kind": "GHOST-CLASS", "rule": "ghost-class", "why": f"nonexistent kit class '{m.group(0).strip()}'"})

        for m in _LEFT_STRIPE_RE.finditer(clean):
            ln = clean.count("\n", 0, m.start()) + 1
            if ln not in disabled_stripe:
                findings.append({"file": f"{rel}:{ln}", "kind": "CSS", "rule": "no-3px-left-stripe", "why": "3px left vertical color stripe is forbidden in kit UI"})

        disabled_broad = _disabled_lines(raw, {"broad-tier-c-selector", "all"})
        for m in _BROAD_TIER_C_SEL_RE.finditer(clean):
            ln = clean.count("\n", 0, m.start()) + 1
            if ln not in disabled_broad:
                findings.append({"file": f"{rel}:{ln}", "kind": "CSS", "rule": "broad-tier-c-selector", "why": "broad [data-wenpai-product^=\"wei-\"] selector in product CSS leaks across sibling Tier-C plugins; scope to exact plugin slug or load kit Tier-C theme"})

        if defined_vars:
            local_decls = set(re.findall(r"(--wenpai-[a-z0-9-]+)\s*:", clean))
            allowed = defined_vars | local_decls
            for m in _VAR_WENPAI_RE.finditer(clean):
                tok = m.group(1)
                if tok not in allowed:
                    ln = clean.count("\n", 0, m.start()) + 1
                    if ln not in disabled_tok:
                        findings.append({"file": f"{rel}:{ln}", "kind": "CSS", "rule": "undefined-wenpai-token", "why": f"undefined kit token '{tok}' (not declared in wenpai-tokens.css)"})
    return findings


def _lint_php_runtime_and_contracts(plugin_root: Path, php_files: list[Path], kit_root: Path | None = None) -> tuple[list[dict], list[dict]]:
    hard: list[dict] = []
    warns: list[dict] = []
    page_set = {p.resolve() for p in iter_plugin_page_files(plugin_root)}
    valid_icons = _collect_valid_icon_keys(kit_root)

    for path in php_files:
        raw = path.read_text(errors="replace")
        rel = path.relative_to(plugin_root).as_posix()
        rel_low = rel.lower()
        stripped = strip_php_comments(raw)
        is_view = (
            path.resolve() in page_set
            or any(seg in rel_low for seg in ("/templates/", "/views/", "/admin/", "renderer", "page.php", "settings-page"))
        )
        is_ajax_rest_cron = any(tok in rel_low for tok in ("ajax", "rest", "cron", "cli", "updater", "client", "http"))

        # 1. Ghost classes in PHP templates
        d_ghost = _disabled_lines(raw, {"ghost-class", "all"})
        for m in _GHOST_CLASS_RE.finditer(stripped):
            ln = stripped.count("\n", 0, m.start()) + 1
            if ln not in d_ghost:
                hard.append({"file": f"{rel}:{ln}", "kind": "GHOST-CLASS", "rule": "ghost-class", "why": f"nonexistent kit class '{m.group(0).strip()}'"})

        # 1b. Unknown kit icon keys (triggers _doing_it_wrong in WP_DEBUG and falls back to 'info')
        if valid_icons:
            d_ico = _disabled_lines(raw, {"unknown-icon-key", "all"})
            seen_ico: set[tuple[int, str]] = set()
            for rx in (_ICON_SVG_CALL_RE, _UI_HELPER_ICON_RE):
                for im in rx.finditer(stripped):
                    ikey = im.group(1)
                    if ikey.startswith("dashicons-") or ikey in valid_icons:
                        continue
                    ln = stripped.count("\n", 0, im.start(1)) + 1
                    if ln not in d_ico and (ln, ikey) not in seen_ico:
                        seen_ico.add((ln, ikey))
                        hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "unknown-icon-key", "why": f"unregistered kit icon key '{ikey}' (triggers _doing_it_wrong and falls back to 'info')"})

        # 2. Inline <style> / style= raw hex or font-weight >= 500 in admin views
        if is_view:
            d_sty = _disabled_lines(raw, {"inline-style", "all"})
            for sm in _INLINE_STYLE_TAG_RE.finditer(stripped):
                body = sm.group(1)
                ln = stripped.count("\n", 0, sm.start()) + 1
                if ln in d_sty:
                    continue
                if _HEX_RE.search(body) or _BOLD_WEIGHT_RE.search(body):
                    hard.append({"file": f"{rel}:{ln}", "kind": "CSS", "rule": "inline-style-violation", "why": "inline <style> in admin view contains raw hex color or font-weight >= 500"})
            for am in _INLINE_STYLE_ATTR_RE.finditer(stripped):
                val = am.group(1) or am.group(2) or ""
                ln = stripped.count("\n", 0, am.start()) + 1
                if ln in d_sty:
                    continue
                if _HEX_RE.search(val) or _BOLD_WEIGHT_RE.search(val):
                    hard.append({"file": f"{rel}:{ln}", "kind": "CSS", "rule": "inline-style-violation", "why": "inline style= in admin view contains raw hex color or font-weight >= 500"})

        # 3. no-sync-http-on-render
        d_http = _disabled_lines(raw, {"no-sync-http-on-render", "all"})
        if is_view and not is_ajax_rest_cron:
            for hm in _REMOTE_HTTP_RE.finditer(stripped):
                ln = stripped.count("\n", 0, hm.start()) + 1
                if ln in d_http:
                    continue
                ctx_before = stripped[max(0, hm.start() - 400):hm.start()]
                if any(guard in ctx_before for guard in ("$_POST", "wp_ajax_", "register_rest_route", "wp_doing_ajax", "REQUEST_METHOD")):
                    continue
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "no-sync-http-on-render", "why": "synchronous wp_remote_* HTTP call inside admin view/render path; load cached data on GET and probe via AJAX/POST"})
        elif not is_ajax_rest_cron:
            for fm in _RENDER_FN_RE.finditer(stripped):
                window = stripped[fm.start():fm.start() + 1800]
                hm = _REMOTE_HTTP_RE.search(window)
                if hm and "$_POST" not in window[:hm.start()]:
                    ln = stripped.count("\n", 0, fm.start() + hm.start()) + 1
                    if ln not in d_http:
                        hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "no-sync-http-on-render", "why": "synchronous wp_remote_* HTTP call inside render method"})

        # 4. no-pre-init-i18n
        d_i18n = _disabled_lines(raw, {"no-pre-init-i18n", "all"})
        for tm in _PRE_INIT_TD_RE.finditer(stripped):
            ln = stripped.count("\n", 0, tm.start()) + 1
            if ln not in d_i18n:
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "no-pre-init-i18n", "why": "load_plugin_textdomain() hooked to plugins_loaded; move to init (WP 6.7+ JIT i18n)"})
        for im in _PRE_INIT_I18N_HOOK_RE.finditer(stripped):
            if _I18N_CALL_RE.search(im.group(1)):
                ln = stripped.count("\n", 0, im.start()) + 1
                if ln not in d_i18n:
                    hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "no-pre-init-i18n", "why": "i18n translation call inside plugins_loaded callback; defer until init"})
        if path.parent == plugin_root:
            # Top-level plugin boot file: detect __() outside any function/class block (brace depth 0)
            depth = 0
            for idx, line in enumerate(stripped.splitlines(), 1):
                if depth == 0 and _I18N_CALL_RE.search(line) and idx not in d_i18n:
                    hard.append({"file": f"{rel}:{idx}", "kind": "RULE", "rule": "no-pre-init-i18n", "why": "top-level i18n call during plugin boot before init"})
                depth += line.count("{") - line.count("}")
                depth = max(0, depth)

        # 5. secret-input-mask
        d_sec = _disabled_lines(raw, {"secret-input-mask", "all"})
        for pm in _PASSWORD_INPUT_RE.finditer(stripped):
            tag = pm.group(0)
            ln = stripped.count("\n", 0, pm.start()) + 1
            if ln in d_sec:
                continue
            if "data-wenpai-secret" not in tag:
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "secret-input-mask", "why": "<input type=\"password\"> missing data-wenpai-secret=\"1\"; use Wenpai_Admin_UI::secret_input_html()"})
            if _SECRET_PLAINTEXT_VAL_RE.match(tag):
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "secret-input-mask", "why": "password/secret input echoes value= into HTML; keep value=\"\" and mark saved state"})
        for lm in _LITERAL_MASK_RE.finditer(stripped):
            ln = stripped.count("\n", 0, lm.start()) + 1
            if ln not in d_sec and is_view:
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "secret-input-mask", "why": "literal '********' secret mask in admin UI; use kit secret saved state"})

        # 6. no-raw-error-in-ui & error_log($sql)
        d_err = _disabled_lines(raw, {"no-raw-error-in-ui", "all"})
        if is_view or "admin_notices" in stripped:
            for em in _RAW_ERR_UI_RE.finditer(stripped):
                ln = stripped.count("\n", 0, em.start()) + 1
                if ln not in d_err:
                    hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "no-raw-error-in-ui", "why": "raw ->get_error_message() / ->getMessage() exposed in admin UI; map to safe user-facing copy"})
        for sm in _ERROR_LOG_SQL_RE.finditer(stripped):
            ln = stripped.count("\n", 0, sm.start()) + 1
            if ln not in d_err:
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "no-raw-error-in-ui", "why": "unconditional error_log($sql) leaks SQL statements to server logs"})

        # 7. eco-guard-canonical-id (positional array args in new EcoServiceGuard($slug, [...]))
        d_eco = _disabled_lines(raw, {"eco-guard-canonical-id", "eco-declared-subset", "all"})
        if "EcoServiceGuard" in stripped:
            for cm in _ECO_CTOR_RE.finditer(stripped):
                arr_body = cm.group(1)
                for qm in re.finditer(r"['\"]([a-z0-9_]+)['\"]", arr_body):
                    sid = qm.group(1)
                    if sid not in CANONICAL_ECO_SERVICE_IDS:
                        ln = stripped.count("\n", 0, cm.start(1) + qm.start()) + 1
                        if ln not in d_eco:
                            hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "eco-guard-canonical-id", "why": f"invalid EcoServiceGuard service id '{sid}' (not in canonical catalog)"})

        # 8. helper-key-contract
        d_hk = _disabled_lines(raw, {"helper-key-contract", "all"})
        for m in _HELP_ITEMS_RE.finditer(stripped):
            ln = stripped.count("\n", 0, m.start()) + 1
            if ln not in d_hk:
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "helper-key-contract", "why": "help()/help_page() group uses 'items' key; use canonical 'steps' (title/body)"})
        for m in _NOTICE_TYPE_RE.finditer(stripped):
            ln = stripped.count("\n", 0, m.start()) + 1
            if ln not in d_hk:
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "helper-key-contract", "why": "notice()/notice_html() uses 'type' key; use canonical 'level' (info|ok|warn|bad)"})
        for m in _UNLOCK_INLINE_OUTSIDE_RE.finditer(stripped):
            ln = stripped.count("\n", 0, m.start()) + 1
            if ln not in d_hk:
                hard.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "helper-key-contract", "why": "inline unlock_gate() placed outside .field-ctl; render inside Wenpai_Admin_UI::field_row() or .field-ctl"})
        for m in _UNLOCK_ACTIVE_NO_DESC_RE.finditer(stripped):
            body = m.group(1)
            if re.search(r"['\"]active['\"]\s*=>\s*true\b", body) and "active_desc" not in body and "hide_when_active" not in body:
                ln = stripped.count("\n", 0, m.start()) + 1
                if ln not in d_hk:
                    warns.append({"file": f"{rel}:{ln}", "kind": "RULE", "rule": "helper-key-contract", "why": "unlock_gate() with active=>true omits 'active_desc'; pass concise active_desc or hide_when_active=>true"})

        # 9. copy-hard-bans in UI PHP files (including raw CJK strings & placeholder/title attrs)
        if is_view and not _is_non_ui_copy_file(plugin_root, path):
            d_copy = _disabled_lines(raw, {"copy", "copy-hard-bans", "all"})
            seen_copy: set[tuple[int, str]] = set()
            for cm in COPY_STRING_RE.finditer(stripped):
                val = cm.group(1) if cm.group(1) is not None else (cm.group(2) or "")
                ln = stripped.count("\n", 0, cm.start()) + 1
                if ln not in d_copy:
                    _check_copy_string(val, rel, ln, hard, seen_copy)
            for am in _HTML_ATTR_RE.finditer(stripped):
                val = am.group(1) or am.group(2) or ""
                ln = stripped.count("\n", 0, am.start()) + 1
                if ln not in d_copy:
                    _check_copy_string(val, rel, ln, hard, seen_copy)
            for qm in _CJK_STR_RE.finditer(stripped):
                val = qm.group(1) if qm.group(1) is not None else (qm.group(2) or "")
                if not _CJK_CHAR_RE.search(val) and not any(tok in val.lower() for tok in ("example.com", "example.org", "example.net", "127.0.0.1", "git it write", "ed25519", "admincdn")):
                    continue
                ln = stripped.count("\n", 0, qm.start()) + 1
                if ln not in d_copy:
                    _check_copy_string(val, rel, ln, hard, seen_copy)

    return hard, warns


def _lint_admin_js(plugin_root: Path) -> list[dict]:
    findings: list[dict] = []
    for path in _iter_admin_js(plugin_root):
        raw = path.read_text(errors="replace")
        rel = path.relative_to(plugin_root).as_posix()
        # Strip JS comments while keeping line numbers
        clean = re.sub(r"/\*.*?\*/", lambda m: re.sub(r"[^\n]", " ", m.group(0)), raw, flags=re.S)
        clean = re.sub(r"(?<!:)//[^\n]*", "", clean)
        d_dlg = _disabled_lines(raw, {"no-window-confirm-alert", "all"})
        d_err = _disabled_lines(raw, {"no-raw-error-in-ui", "all"})
        d_copy = _disabled_lines(raw, {"copy", "copy-hard-bans", "all"})

        for m in _JS_CONFIRM_ALERT_RE.finditer(clean):
            ln = clean.count("\n", 0, m.start()) + 1
            if ln not in d_dlg:
                findings.append({"file": f"{rel}:{ln}", "kind": "JS", "rule": "no-window-confirm-alert", "why": "blocking confirm()/alert() is forbidden in admin JS; use kit confirmation gate/dialog"})

        for m in _JS_HTML_ERR_RE.finditer(clean):
            ln = clean.count("\n", 0, m.start()) + 1
            if ln not in d_err:
                findings.append({"file": f"{rel}:{ln}", "kind": "JS", "rule": "no-raw-error-in-ui", "why": "rendering error text with .html() risks DOM XSS; use .text() / textContent"})

        seen_copy: set[tuple[int, str]] = set()
        for qm in _CJK_STR_RE.finditer(clean):
            val = qm.group(1) if qm.group(1) is not None else (qm.group(2) or "")
            if not _CJK_CHAR_RE.search(val) and not any(tok in val.lower() for tok in ("example.com", "example.org", "example.net", "127.0.0.1", "ed25519", "admincdn")):
                continue
            ln = clean.count("\n", 0, qm.start()) + 1
            if ln not in d_copy:
                _check_copy_string(val, rel, ln, findings, seen_copy)
    return findings


def lint_v019_plugin(plugin_root: Path, kit_root: Path | None = None) -> tuple[list[dict], list[dict]]:
    """Run all v0.19.0 (wenpai-admin-lint v2.0) hard rules and warnings."""
    hard: list[dict] = []
    warns: list[dict] = []
    php_files = _iter_plugin_php(plugin_root)
    hard.extend(_lint_css_loopholes(plugin_root, kit_root))
    php_hard, php_warns = _lint_php_runtime_and_contracts(plugin_root, php_files, kit_root)
    hard.extend(php_hard)
    warns.extend(php_warns)
    hard.extend(_lint_admin_js(plugin_root))
    return hard, warns
