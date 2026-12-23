"""Static host-surface checks (S1-S10) per HOST-SURFACES-STD-2026-24.

Audits WordPress out-of-shell surfaces (Block Editor, block.json, Admin Bar,
Admin Notices, post.php enqueue scoping, Frontend CSS isolation, Plugin Row,
new-tab rel="noopener noreferrer", mandatory wp-china-yes recommendation, and
mandatory wpmind linkage for AI features).
"""
from __future__ import annotations

import json
import re
from pathlib import Path

SKIP_DIRS = {".git", "vendor", "node_modules", "tests", "lib", "dist", "build", "prototypes"}
ALLOWED_BLOCK_PREFIXES = ("wenpai/", "weixiaoduo/", "bisheng/", "cyberforums/")

_REMOVE_NOTICES_RE = re.compile(
    r"""remove_all_actions\s*\(\s*['"](?:admin_notices|all_admin_notices|network_admin_notices)['"]\s*\)"""
)
_EDITOR_HOOK_RE = re.compile(r"""enqueue_block_editor_assets""")
_KIT_CSS_REF_RE = re.compile(r"""wenpai-admin(?:-wp)?\.css""")
_KIT_LOADER_FULL_RE = re.compile(r"""Wenpai_Admin_Loader::enqueue\s*\(([^)]*)\)""")
_POST_PHP_RE = re.compile(r"""['"]post\.php['"]""")
_POST_SCOPE_GUARD_RE = re.compile(
    r"""post_type|get_current_screen|typenow|get_post_type|attachment|is_block_editor"""
)
_ADMIN_BAR_HOOK_RE = re.compile(r"""admin_bar_menu""")
_ADD_NODE_RE = re.compile(r"""->add_node\s*\(\s*(?:array\s*\(|\[)(.*?)(?:\)|\])\s*\)""", re.S)
_PARENT_KEY_RE = re.compile(r"""['"]parent['"]\s*=>""")
_PLUGIN_ROW_HOOK_RE = re.compile(r"""plugin_action_links|plugin_row_meta""")
_PLUGIN_ROW_SPAM_RE = re.compile(r"""升级专业版|五星好评|加微信|Upgrade\s+to\s+Pro|Buy\s+Pro|购买\s*VIP""", re.I)
_TARGET_BLANK_TAG_RE = re.compile(r"""<a\b[^>]*\btarget\s*=\s*['"]_blank['"][^>]*>""", re.I)
_REL_ATTR_RE = re.compile(r"""\brel\s*=\s*['"]([^'"]+)['"]""", re.I)
_AFFILIATED_CALL_RE = re.compile(r"""affiliated_plugins(?:_html)?\s*\((.{0,600}?)\)""", re.S)
_AI_FEATURE_RE = re.compile(
    r"""openai_api_key|deepseek_api_key|ai_provider|AI\s*生成|AI\s*翻译|AI\s*写作|AI\s*审|AI\s*摘要|智能生成别名|chat/completions""",
    re.I,
)
_WPMIND_REF_RE = re.compile(r"""wpmind|文派心思""", re.I)
_CSS_COMMENT_RE = re.compile(r"""/\*.*?\*/""", re.S)
_CSS_RULE_HEAD_RE = re.compile(r"""([^{}@]+)\{""")
_BARE_FRONT_SELECTORS = {
    "a", "p", "h1", "h2", "h3", "h4", "h5", "h6", "button", "input", "select", "textarea",
    "table", "ul", "ol", "li", "body", "html", ".card", ".btn", ".button", ".modal", ".notice",
}
_FRONT_CSS_NAME_RE = re.compile(r"""(?:^|[-_])(front|frontend|public|embed|widget|shortcode)(?:[-_.]|$)""", re.I)


def _iter_runtime_files(plugin_root: Path, exts: tuple[str, ...]):
    for path in sorted(plugin_root.rglob("*")):
        if not path.is_file():
            continue
        if any(part in SKIP_DIRS for part in path.relative_to(plugin_root).parts):
            continue
        if path.suffix.lower() in exts:
            yield path


def _finding(rule: str, rel: str, why: str, needle: str = "") -> dict:
    item = {"kind": "SURFACE", "rule": rule, "file": rel, "why": why}
    if needle:
        item["needle"] = needle
    return item


def _check_block_json(plugin_root: Path) -> list[dict]:
    findings: list[dict] = []
    for path in _iter_runtime_files(plugin_root, (".json",)):
        if path.name != "block.json":
            continue
        rel = path.relative_to(plugin_root).as_posix()
        try:
            data = json.loads(path.read_text(errors="replace"))
        except Exception as exc:
            findings.append(_finding("S5:SURFACE_BLOCK_JSON_CONTRACT", rel, f"invalid block.json: {exc}"))
            continue
        if not isinstance(data, dict):
            continue
        api_ver = data.get("apiVersion", 0)
        if not isinstance(api_ver, int) or api_ver < 3:
            findings.append(_finding("S5:SURFACE_BLOCK_JSON_CONTRACT", rel, f"block.json apiVersion={api_ver!r} (< 3)"))
        name = str(data.get("name", ""))
        if not name.startswith(ALLOWED_BLOCK_PREFIXES):
            findings.append(_finding("S5:SURFACE_BLOCK_JSON_CONTRACT", rel, f"block.json namespace must start with {ALLOWED_BLOCK_PREFIXES}", name))
        if not str(data.get("title", "")).strip():
            findings.append(_finding("S5:SURFACE_BLOCK_JSON_CONTRACT", rel, "block.json missing title"))
        if not data.get("icon"):
            findings.append(_finding("S5:SURFACE_BLOCK_JSON_CONTRACT", rel, "block.json missing icon"))
    return findings


def _check_front_css(plugin_root: Path) -> list[dict]:
    findings: list[dict] = []
    for path in _iter_runtime_files(plugin_root, (".css",)):
        rel = path.relative_to(plugin_root).as_posix()
        low = rel.lower()
        if "admin" in low and not _FRONT_CSS_NAME_RE.search(path.name):
            continue
        if not _FRONT_CSS_NAME_RE.search(path.name) and "/public/" not in f"/{low}" and "/front/" not in f"/{low}":
            continue
        css = _CSS_COMMENT_RE.sub("", path.read_text(errors="replace"))
        seen: set[str] = set()
        for m in _CSS_RULE_HEAD_RE.finditer(css):
            head = m.group(1).strip()
            if not head or head.startswith("@"):
                continue
            for raw_sel in head.split(","):
                full_sel = raw_sel.strip()
                if any(ch in full_sel for ch in (" ", ">", "+", "~")):
                    continue
                sel = full_sel.split(":", 1)[0].strip()
                if sel in _BARE_FRONT_SELECTORS and sel not in seen:
                    seen.add(sel)
                    findings.append(
                        _finding(
                            "S4:SURFACE_FRONT_CSS_GLOBAL_POLLUTION",
                            rel,
                            f"unscoped global selector {sel!r} in frontend CSS (wrap in .wp<slug>-*)",
                            sel,
                        )
                    )
    return findings


def lint_plugin_surfaces(plugin_root: Path) -> list[dict]:
    """Run S1-S10 host-surface checks on a plugin root."""
    findings: list[dict] = []
    findings.extend(_check_block_json(plugin_root))
    findings.extend(_check_front_css(plugin_root))

    top_bar_nodes = 0
    top_bar_files: list[str] = []
    has_wpcy_affiliated = False
    has_ai_feature = False
    has_wpmind_ref = False
    first_ai_file = ""
    plugin_slug = plugin_root.name.lower()

    for path in _iter_runtime_files(plugin_root, (".php", ".js", ".jsx", ".ts", ".tsx")):
        rel = path.relative_to(plugin_root).as_posix()
        text = path.read_text(errors="replace")
        is_php = path.suffix.lower() == ".php"

        if is_php:
            for am in _AFFILIATED_CALL_RE.finditer(text):
                args_txt = am.group(1)
                if "wp-china-yes" in args_txt or ("'only'" not in args_txt and '"only"' not in args_txt):
                    has_wpcy_affiliated = True
        if _AI_FEATURE_RE.search(text):
            has_ai_feature = True
            if not first_ai_file:
                first_ai_file = rel
        if _WPMIND_REF_RE.search(text):
            has_wpmind_ref = True

        # S1: Kit CSS / full loader leaked inside block-editor enqueue handler
        if is_php and _EDITOR_HOOK_RE.search(text):
            is_mixed_admin_trait = bool(re.search(r"admin_enqueue_scripts|is_screen|enqueueSettingsAssets", text))
            if not is_mixed_admin_trait:
                if _KIT_CSS_REF_RE.search(text):
                    findings.append(_finding("S1:SURFACE_EDITOR_KIT_LEAK", rel, "block editor asset hook references wenpai-admin(-wp).css"))
                for m in _KIT_LOADER_FULL_RE.finditer(text):
                    arg = m.group(1)
                    if "full" not in arg or "false" not in arg.lower():
                        findings.append(_finding("S1:SURFACE_EDITOR_KIT_LEAK", rel, "block editor file invokes Wenpai_Admin_Loader::enqueue() without full => false"))
                        break

        # S2: Global notice abuse (remove_all_actions)
        if is_php and _REMOVE_NOTICES_RE.search(text):
            findings.append(_finding("S2:SURFACE_GLOBAL_NOTICE_ABUSE", rel, "must not call remove_all_actions on admin_notices"))

        # S3: Unscoped post.php asset enqueue check
        if is_php and _POST_PHP_RE.search(text) and "wp_enqueue_" in text and not _POST_SCOPE_GUARD_RE.search(text):
            findings.append(_finding("S3:SURFACE_POST_PHP_UNSCOPED", rel, "enqueues assets on post.php without post_type/screen scope guard"))

        # S6: Admin bar top-level node count
        if is_php and _ADMIN_BAR_HOOK_RE.search(text):
            for m in _ADD_NODE_RE.finditer(text):
                if not _PARENT_KEY_RE.search(m.group(1)):
                    top_bar_nodes += 1
                    top_bar_files.append(rel)

        # S7: Plugin row marketing spam
        if is_php and _PLUGIN_ROW_HOOK_RE.search(text):
            m = _PLUGIN_ROW_SPAM_RE.search(text)
            if m:
                findings.append(_finding("S7:SURFACE_PLUGIN_ROW_SPAM", rel, f"promotional wording in plugin row links: {m.group(0)!r}", m.group(0)))

        # S8: target="_blank" without noopener + noreferrer
        for m in _TARGET_BLANK_TAG_RE.finditer(text):
            tag = m.group(0)
            rm = _REL_ATTR_RE.search(tag)
            rel_tokens = set(rm.group(1).lower().split()) if rm else set()
            if "noopener" not in rel_tokens or "noreferrer" not in rel_tokens:
                findings.append(_finding("S8:SURFACE_NEW_TAB_A11Y", rel, 'target="_blank" anchor missing rel="noopener noreferrer"'))
                break

    if top_bar_nodes > 1:
        findings.append(
            _finding(
                "S6:SURFACE_ADMIN_BAR_OVERLOAD",
                top_bar_files[0],
                f"registers {top_bar_nodes} top-level admin bar nodes (max 1 per plugin)",
            )
        )

    # S9: Mandatory wp-china-yes recommendation for all non-WPCY plugins
    if plugin_slug != "wp-china-yes" and not has_wpcy_affiliated:
        findings.append(
            _finding(
                "S9:SURFACE_MISSING_WPCY_REC",
                plugin_root.name,
                "plugin must recommend wp-china-yes (文派叶子) via affiliated_plugins()",
            )
        )

    # S10: Mandatory wpmind linkage for any plugin implementing AI capabilities
    if plugin_slug != "wpmind" and has_ai_feature and not has_wpmind_ref:
        findings.append(
            _finding(
                "S10:SURFACE_AI_MISSING_WPMIND",
                first_ai_file,
                "plugin exposes AI capabilities without integrating wpmind (文派心思)",
            )
        )

    return findings
