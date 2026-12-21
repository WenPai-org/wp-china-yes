"""Anti-clone structural checks for wenpai-admin-ui plugins.

Catches cookie-cutter copying of another plugin's page skeleton (e.g. WPCY / Bisheng)
and buried backend capabilities that never got wired into the plugin's UI.
"""
from __future__ import annotations

import re
from pathlib import Path

SKIP_DIRS = {"lib", "vendor", "node_modules", "tests", ".git", "dist", "build"}

FOREIGN_SIGNATURES: dict[str, tuple[str, ...]] = {
    "bisheng": (
        "从模板起步",
        "便携页面包",
        "编辑页眉页脚",
    ),
    "wp-china-yes": (
        "国内化体检",
        "场景装机包",
        "前后台语言分离",
    ),
}

AJAX_REG_RE = re.compile(r"add_action\s*\(\s*['\"]wp_ajax_(?!nopriv_)([a-zA-Z0-9_-]+)['\"]")
AJAX_IGNORE_RE = re.compile(
    r"(?:heartbeat|dismiss|notice|cron|gutenberg|block_|mce_|media_modal|autosave|ping|closed-postboxes|meta-box)",
    re.IGNORECASE,
)
TAB_ID_RE = re.compile(r"['\"]id['\"]\s*=>\s*['\"]([a-z0-9_-]+)['\"]")
QUICK_BAR_CALL_RE = re.compile(r"Wenpai_Admin_UI::quick_bar(?:_html)?\s*\(")
TAB_LINK_RE = re.compile(r"(?:['\"]tab['\"]\s*=>\s*['\"]([a-z0-9_-]+)['\"]|[?&]tab=([a-z0-9_-]+))")


def _iter_files(plugin_root: Path, suffixes: tuple[str, ...]) -> list[Path]:
    out: list[Path] = []
    for path in sorted(plugin_root.rglob("*")):
        if not path.is_file() or path.suffix.lower() not in suffixes:
            continue
        rel_parts = path.relative_to(plugin_root).parts
        if any(part in SKIP_DIRS for part in rel_parts):
            continue
        out.append(path)
    return out


def _collect_shell_tab_ids(php_files: list[Path]) -> set[str]:
    tabs: set[str] = set()
    for path in php_files:
        text = path.read_text(errors="replace")
        if "'tabs'" not in text and '"tabs"' not in text and "$tabs" not in text:
            continue
        for m in re.finditer(r"(?:['\"]tabs['\"]\s*=>|\$tabs\s*=)\s*(?:\[|array\s*\()", text):
            chunk = text[m.start() : m.start() + 2500]
            for tm in TAB_ID_RE.finditer(chunk):
                tabs.add(tm.group(1))
    return tabs


def _check_nav_duplicate_quick_bar(plugin_root: Path, php_files: list[Path], shell_tabs: set[str]) -> list[dict]:
    findings: list[dict] = []
    if not shell_tabs:
        return findings
    for path in php_files:
        text = path.read_text(errors="replace")
        if "quick_bar" not in text:
            continue
        rel = path.relative_to(plugin_root).as_posix()
        for m in QUICK_BAR_CALL_RE.finditer(text):
            line_no = text.count("\n", 0, m.start()) + 1
            block = text[m.start() : m.start() + 2400]
            end_idx = block.find(");")
            if end_idx > 0:
                block = block[:end_idx]
            dup_tabs: list[str] = []
            for tm in TAB_LINK_RE.finditer(block):
                tab_id = tm.group(1) or tm.group(2) or ""
                if tab_id not in shell_tabs:
                    continue
                window = block[max(0, tm.start() - 40) : min(len(block), tm.end() + 140)]
                if any(k in window for k in ("'action'", '"action"', "action=", "'section'", '"section"', "section=", "data-")):
                    continue
                if tab_id not in dup_tabs:
                    dup_tabs.append(tab_id)
            if len(dup_tabs) >= 2:
                findings.append(
                    {
                        "file": f"{rel}:{line_no}",
                        "kind": "ANTI-CLONE",
                        "rule": "nav-duplicate-quick-bar",
                        "why": f"quick_bar duplicates top shell tabs ({', '.join(dup_tabs)}); replace with real plugin actions or remove quick_bar",
                    }
                )
    return findings


def _check_foreign_clone(plugin_root: Path, php_files: list[Path]) -> list[dict]:
    findings: list[dict] = []
    slug = plugin_root.name.lower()
    for owner, phrases in FOREIGN_SIGNATURES.items():
        if slug == owner or owner in slug:
            continue
        for path in php_files:
            rel = path.relative_to(plugin_root).as_posix()
            if "templates/" not in rel and "admin/" not in rel and "views/" not in rel:
                continue
            text = path.read_text(errors="replace")
            for phrase in phrases:
                idx = text.find(phrase)
                if idx != -1:
                    line_no = text.count("\n", 0, idx) + 1
                    findings.append(
                        {
                            "file": f"{rel}:{line_no}",
                            "kind": "ANTI-CLONE",
                            "rule": "foreign-product-clone",
                            "why": f"template contains {owner}-specific copy '{phrase}'; design from this plugin's own domain",
                        }
                    )
    return findings


def _check_buried_ajax(plugin_root: Path, php_files: list[Path], js_files: list[Path]) -> list[dict]:
    registered: dict[str, str] = {}
    for path in php_files:
        text = path.read_text(errors="replace")
        rel = path.relative_to(plugin_root).as_posix()
        for m in AJAX_REG_RE.finditer(text):
            action = m.group(1)
            if AJAX_IGNORE_RE.search(action):
                continue
            if action not in registered:
                line_no = text.count("\n", 0, m.start()) + 1
                registered[action] = f"{rel}:{line_no}"

    if len(registered) < 3:
        return []

    ui_corpus_parts: list[str] = []
    for path in js_files:
        ui_corpus_parts.append(path.read_text(errors="replace"))
    for path in php_files:
        lines = path.read_text(errors="replace").splitlines()
        cleaned = [ln for ln in lines if "wp_ajax_" not in ln]
        ui_corpus_parts.append("\n".join(cleaned))
    ui_corpus = "\n".join(ui_corpus_parts)

    buried: list[tuple[str, str]] = []
    for action, where in sorted(registered.items()):
        if action in ui_corpus:
            continue
        # Also allow prefix-concatenated JS dispatch like prefix + '_rollback'
        parts = action.split("_", 1)
        if len(parts) == 2 and f"'{parts[1]}'" in ui_corpus or (len(parts) == 2 and f'"{parts[1]}"' in ui_corpus):
            continue
        buried.append((action, where))

    if not buried:
        return []

    ratio = len(buried) / max(1, len(registered))
    names = ", ".join(a for a, _ in buried[:8])
    suffix = f" (+{len(buried) - 8} more)" if len(buried) > 8 else ""
    severity = "FAIL" if (len(buried) >= 4 and ratio >= 0.4) else "WARN"
    return [
        {
            "file": buried[0][1],
            "kind": "ANTI-CLONE",
            "rule": "buried-backend-actions",
            "level": severity,
            "why": f"{len(buried)}/{len(registered)} admin AJAX actions unreferenced in UI/JS ({names}{suffix}); audit backend capabilities before templating UI",
        }
    ]


def lint_plugin_anti_clone(plugin_root: Path) -> tuple[list[dict], list[dict]]:
    """Return (hard_findings, warn_findings) for anti-clone structural checks."""
    php_files = _iter_files(plugin_root, (".php",))
    js_files = _iter_files(plugin_root, (".js", ".ts", ".tsx", ".jsx"))
    shell_tabs = _collect_shell_tab_ids(php_files)

    hard: list[dict] = []
    warns: list[dict] = []

    hard.extend(_check_nav_duplicate_quick_bar(plugin_root, php_files, shell_tabs))
    hard.extend(_check_foreign_clone(plugin_root, php_files))

    for item in _check_buried_ajax(plugin_root, php_files, js_files):
        if item.get("level") == "FAIL":
            hard.append(item)
        else:
            warns.append(item)

    return hard, warns
