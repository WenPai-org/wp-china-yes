"""v0.18.9 / v0.18.10 lint guards: internal leak copy, brand casing, unlock_gate placement & copy hygiene."""
from __future__ import annotations

import re
from pathlib import Path

from .copy_and_tier import COPY_STRING_RE, _is_non_ui_copy_file
from .kit_lint import _disabled_lines

_SKIP_DIRS = {"lib", "vendor", "node_modules", "tests", ".git", "dist", "build"}
_EXTRA_NON_UI_TOKENS = {
    "agent",
    "updater",
    "telemetry",
    "sitehealth",
    "cron",
    "uninstall",
}
_HOST_DIAG_SUBSTRINGS = ("help", "diagnostic", "health", "manifest")

_INTERNAL_HOST_RE = re.compile(r"\b(?:license|updates)\.wenpai\.net\b", re.IGNORECASE)
_RAW_SLUG_RE = re.compile(r"\b(?:wp-china-yes|wordyeah-captcha)\b")
_ADMINCDN_CASE_RE = re.compile(r"\bAdminCDN\b")
_PURE_URL_RE = re.compile(r"^https?://\S+$", re.IGNORECASE)
_CODE_SPAN_RE = re.compile(r"<code>.*?</code>|`[^`]+`", re.IGNORECASE | re.DOTALL)
_CJK_RE = re.compile(r"[\u4e00-\u9fff]")
_UI_KEY_RE = re.compile(
    r"""['"](?:title|desc|feature_title|feature_desc|active_desc|cta_label|manage_label|label|text|lede|subtitle|empty_text)['"]\s*=>"""
)
_QUOTED_STR_RE = re.compile(r"'((?:[^'\\]|\\.)*)'|\"((?:[^\"\\]|\\.)*)\"")
_UI_KEY_NAMES = frozenset(
    {
        "title",
        "desc",
        "feature_title",
        "feature_desc",
        "active_desc",
        "cta_label",
        "manage_label",
        "label",
        "text",
        "lede",
        "subtitle",
        "empty_text",
    }
)

_PHP_COMMENT_RE = re.compile(r"/\*.*?\*/|//[^\n]*", re.DOTALL)
_UNLOCK_GATE_CALL_RE = re.compile(r"Wenpai_Admin_UI::unlock_gate(?:_html)?\s*\(")
_UNLOCK_GATE_BLOCK_RE = re.compile(
    r"""(?:Wenpai_Admin_UI::unlock_gate(?:_html)?\s*(?P<open1>\()|['"]requires_plugin_args['"]\s*=>\s*(?:array\s*(?P<open2>\()|(?P<open3>\[)))"""
)
_OVERVIEW_ANCHOR_RE = re.compile(
    r"Wenpai_Admin_UI::(?:card_open|stat_hub|module_grid|statbar)(?:_html)?\s*\("
)
_DEFENSIVE_FREE_PHRASES = ("始终免费", "保持免费")
_UNLOCK_GATE_DESC_MAX_CJK = 30
_PHP_I18N_OPEN_RE = re.compile(r"(?:__|esc_html__|esc_attr__|_x|esc_html_x|esc_attr_x)\s*\(\s*")


def _strip_php_comments(text: str) -> str:
    """Replace PHP comments with spaces while preserving line numbers."""
    return _PHP_COMMENT_RE.sub(lambda m: re.sub(r"[^\n]", " ", m.group(0)), text)


def _is_skipped_copy_file(plugin_root: Path, path: Path) -> bool:
    if _is_non_ui_copy_file(plugin_root, path):
        return True
    rel = path.relative_to(plugin_root).as_posix().lower()
    tokens = set(re.split(r"[/._-]+", rel))
    return bool(_EXTRA_NON_UI_TOKENS.intersection(tokens))


def _is_host_diag_file(rel_lower: str) -> bool:
    return any(tok in rel_lower for tok in _HOST_DIAG_SUBSTRINGS)


def _check_leak_in_string(
    raw: str,
    rel: str,
    line_no: int,
    allow_hosts: bool,
) -> dict | None:
    stripped = raw.strip()
    if not stripped or _PURE_URL_RE.match(stripped):
        return None
    scrubbed = _CODE_SPAN_RE.sub(" ", stripped)

    sm = _RAW_SLUG_RE.search(scrubbed)
    if sm:
        return {
            "file": f"{rel}:{line_no}",
            "kind": "COPY",
            "rule": "no-internal-leak-copy",
            "why": f"raw plugin slug '{sm.group(0)}' exposed in visible UI copy; use the official Chinese brand name",
            "needle": sm.group(0),
        }

    if not allow_hosts:
        hm = _INTERNAL_HOST_RE.search(scrubbed)
        if hm:
            return {
                "file": f"{rel}:{line_no}",
                "kind": "COPY",
                "rule": "no-internal-leak-copy",
                "why": f"internal API hostname '{hm.group(0)}' exposed in visible UI copy",
                "needle": hm.group(0),
            }
    return None


def _check_admincdn_case(raw: str, rel: str, line_no: int) -> dict | None:
    stripped = raw.strip()
    if not stripped or _PURE_URL_RE.match(stripped):
        return None
    scrubbed = _CODE_SPAN_RE.sub(" ", stripped)
    m = _ADMINCDN_CASE_RE.search(scrubbed)
    if not m:
        return None
    return {
        "file": f"{rel}:{line_no}",
        "kind": "COPY",
        "rule": "brand-case-admincdn",
        "why": "wrong brand casing 'AdminCDN' in visible UI copy; use official lowercase 'adminCDN'",
        "needle": m.group(0),
    }


def _lint_no_internal_leak_copy(plugin_root: Path, php_files: list[Path]) -> list[dict]:
    findings: list[dict] = []
    for path in php_files:
        if _is_skipped_copy_file(plugin_root, path):
            continue
        rel = path.relative_to(plugin_root).as_posix()
        rel_lower = rel.lower()
        allow_hosts = _is_host_diag_file(rel_lower)
        is_ui_view = any(part in rel_lower for part in ("admin", "templates", "views"))

        text = path.read_text(errors="replace")
        disabled = _disabled_lines(text, {"copy", "no-internal-leak-copy", "all"})
        seen_lines: set[tuple[int, str]] = set()

        # 1. Translated visible UI strings inside __() / esc_html__() / etc.
        for m in COPY_STRING_RE.finditer(text):
            line_no = text.count("\n", 0, m.start()) + 1
            if line_no in disabled:
                continue
            val = m.group(1) if m.group(1) is not None else m.group(2)
            hit = _check_leak_in_string(val, rel, line_no, allow_hosts)
            if hit:
                key = (line_no, hit["needle"])
                if key not in seen_lines:
                    seen_lines.add(key)
                    findings.append(hit)

        # 2. Bare (non-i18n) CJK UI helper title/desc/label strings in admin/templates/views.
        if is_ui_view:
            for line_no, line in enumerate(text.splitlines(), 1):
                if line_no in disabled:
                    continue
                if line.lstrip().startswith(("*", "//", "/*")):
                    continue
                if not _UI_KEY_RE.search(line):
                    continue
                for qm in _QUOTED_STR_RE.finditer(line):
                    val = qm.group(1) if qm.group(1) is not None else qm.group(2)
                    if val in _UI_KEY_NAMES or not _CJK_RE.search(val):
                        continue
                    hit = _check_leak_in_string(val, rel, line_no, allow_hosts)
                    if hit:
                        key = (line_no, hit["needle"])
                        if key not in seen_lines:
                            seen_lines.add(key)
                            findings.append(hit)

    return findings


def _lint_brand_case_admincdn(plugin_root: Path, php_files: list[Path]) -> list[dict]:
    findings: list[dict] = []
    for path in php_files:
        if _is_skipped_copy_file(plugin_root, path):
            continue
        text = path.read_text(errors="replace")
        if "AdminCDN" not in text:
            continue
        rel = path.relative_to(plugin_root).as_posix()
        rel_lower = rel.lower()
        is_ui_view = any(part in rel_lower for part in ("admin", "templates", "views"))
        disabled = _disabled_lines(text, {"copy", "brand-case-admincdn", "all"})
        seen_lines: set[int] = set()

        # 1. Translated visible UI strings inside __() / esc_html__() / etc.
        for m in COPY_STRING_RE.finditer(text):
            line_no = text.count("\n", 0, m.start()) + 1
            if line_no in disabled or line_no in seen_lines:
                continue
            val = m.group(1) if m.group(1) is not None else m.group(2)
            hit = _check_admincdn_case(val, rel, line_no)
            if hit:
                seen_lines.add(line_no)
                findings.append(hit)

        # 2. Bare (non-i18n) UI helper key strings in admin/templates/views.
        if is_ui_view:
            for line_no, line in enumerate(text.splitlines(), 1):
                if line_no in disabled or line_no in seen_lines:
                    continue
                if line.lstrip().startswith(("*", "//", "/*")):
                    continue
                if not _UI_KEY_RE.search(line):
                    continue
                for qm in _QUOTED_STR_RE.finditer(line):
                    val = qm.group(1) if qm.group(1) is not None else qm.group(2)
                    if val in _UI_KEY_NAMES:
                        continue
                    hit = _check_admincdn_case(val, rel, line_no)
                    if hit:
                        seen_lines.add(line_no)
                        findings.append(hit)
                        break

    return findings


def _extract_balanced(text: str, open_pos: int) -> tuple[str, int]:
    """Extract balanced (...) or [...] substring starting at open_pos, respecting PHP strings."""
    open_ch = text[open_pos]
    close_ch = ")" if open_ch == "(" else "]"
    depth = 0
    i = open_pos
    n = len(text)
    in_quote: str | None = None
    while i < n:
        ch = text[i]
        if in_quote is not None:
            if ch == "\\":
                i += 2
                continue
            if ch == in_quote:
                in_quote = None
            i += 1
            continue
        if ch in ("'", '"'):
            in_quote = ch
        elif ch == open_ch:
            depth += 1
        elif ch == close_ch:
            depth -= 1
            if depth == 0:
                return text[open_pos : i + 1], i + 1
        i += 1
    return text[open_pos:], n


def _extract_key_string_values(block: str, block_start: int, key: str) -> list[tuple[str, int]]:
    """Extract string values assigned to 'key' => '...' or 'key' => __( '...', 'domain' )."""
    key_re = re.compile(rf"""['"]{re.escape(key)}['"]\s*=>\s*""")
    results: list[tuple[str, int]] = []
    for km in key_re.finditer(block):
        pos = km.end()
        i18n_m = _PHP_I18N_OPEN_RE.match(block, pos)
        if i18n_m:
            pos = i18n_m.end()
        str_m = _QUOTED_STR_RE.match(block, pos)
        if not str_m:
            continue
        val = str_m.group(1) if str_m.group(1) is not None else str_m.group(2)
        results.append((val, block_start + km.start()))
    return results


def _lint_unlock_gate_copy_hygiene(plugin_root: Path, php_files: list[Path]) -> list[dict]:
    warns: list[dict] = []
    for path in php_files:
        if _is_skipped_copy_file(plugin_root, path):
            continue
        text = path.read_text(errors="replace")
        if "unlock_gate" not in text and "requires_plugin_args" not in text:
            continue
        clean = _strip_php_comments(text)
        rel = path.relative_to(plugin_root).as_posix()
        disabled = _disabled_lines(text, {"copy", "unlock-gate-copy-hygiene", "all"})
        seen: set[tuple[int, str]] = set()

        for bm in _UNLOCK_GATE_BLOCK_RE.finditer(clean):
            open_pos = next(
                (bm.start(g) for g in ("open1", "open2", "open3") if bm.start(g) != -1),
                -1,
            )
            if open_pos < 0:
                continue
            call_line = text.count("\n", 0, bm.start()) + 1
            block, _ = _extract_balanced(clean, open_pos)

            # 1. feature_desc defensive self-justification & 30-CJK copy budget.
            for val, abs_off in _extract_key_string_values(block, open_pos, "feature_desc"):
                line_no = text.count("\n", 0, abs_off) + 1
                if call_line in disabled or line_no in disabled:
                    continue
                for phrase in _DEFENSIVE_FREE_PHRASES:
                    if phrase in val:
                        sig = (line_no, phrase)
                        if sig not in seen:
                            seen.add(sig)
                            warns.append(
                                {
                                    "file": f"{rel}:{line_no}",
                                    "kind": "COPY",
                                    "rule": "unlock-gate-copy-hygiene",
                                    "why": (
                                        f"unlock_gate feature_desc contains defensive self-justification '{phrase}'; "
                                        "state the capability neutrally without over-explaining free status"
                                    ),
                                    "needle": phrase,
                                }
                            )
                cjk_count = len(_CJK_RE.findall(val))
                if cjk_count > _UNLOCK_GATE_DESC_MAX_CJK:
                    sig = (line_no, "feature_desc_len")
                    if sig not in seen:
                        seen.add(sig)
                        warns.append(
                            {
                                "file": f"{rel}:{line_no}",
                                "kind": "COPY",
                                "rule": "unlock-gate-copy-hygiene",
                                "why": (
                                    f"unlock_gate feature_desc has {cjk_count} Chinese characters "
                                    f"(exceeds {_UNLOCK_GATE_DESC_MAX_CJK}); tighten to one crisp line"
                                ),
                                "needle": val,
                            }
                        )

            # 2. manage_label forbidden '前往' prefix (copy.md §2).
            for val, abs_off in _extract_key_string_values(block, open_pos, "manage_label"):
                line_no = text.count("\n", 0, abs_off) + 1
                if call_line in disabled or line_no in disabled:
                    continue
                stripped = val.strip()
                if stripped.startswith("前往"):
                    sig = (line_no, stripped)
                    if sig not in seen:
                        seen.add(sig)
                        warns.append(
                            {
                                "file": f"{rel}:{line_no}",
                                "kind": "COPY",
                                "rule": "unlock-gate-copy-hygiene",
                                "why": (
                                    f"unlock_gate manage_label '{stripped}' uses forbidden '前往' prefix (copy.md §2); "
                                    "use '打开设置' or a 2-4 char verb-object label"
                                ),
                                "needle": stripped,
                            }
                        )

    return warns


def _lint_unlock_gate_placement(plugin_root: Path, php_files: list[Path]) -> list[dict]:
    warns: list[dict] = []
    for path in php_files:
        stem = path.stem.lower()
        if path.name.lower() != "overview.php" and "overview" not in stem:
            continue
        text = path.read_text(errors="replace")
        if "unlock_gate" not in text:
            continue
        clean = _strip_php_comments(text)
        gate_m = _UNLOCK_GATE_CALL_RE.search(clean)
        if not gate_m:
            continue
        anchor_m = _OVERVIEW_ANCHOR_RE.search(clean)
        if not anchor_m or gate_m.start() >= anchor_m.start():
            continue
        line_no = text.count("\n", 0, gate_m.start()) + 1
        disabled = _disabled_lines(text, {"unlock-gate-placement", "anti-clone", "all"})
        if line_no in disabled:
            continue
        rel = path.relative_to(plugin_root).as_posix()
        warns.append(
            {
                "file": f"{rel}:{line_no}",
                "kind": "ANTI-CLONE",
                "rule": "unlock-gate-placement",
                "why": (
                    "unlock_gate() appears in overview before the first card_open()/stat_hub()/module_grid()/statbar(); "
                    "place linkage gates inside an overview/settings card or below primary stats, never as a floating top banner"
                ),
            }
        )
    return warns


def lint_v018_plugin(plugin_root: Path) -> tuple[list[dict], list[dict]]:
    """Run v0.18.9/v0.18.10 plugin-level guards: leak/brand-case (hard) and unlock-gate placement/copy hygiene (warn)."""
    php_files: list[Path] = []
    for path in sorted(plugin_root.rglob("*.php")):
        if not path.is_file():
            continue
        rel_parts = path.relative_to(plugin_root).parts
        if any(part in _SKIP_DIRS for part in rel_parts):
            continue
        php_files.append(path)

    hard = _lint_no_internal_leak_copy(plugin_root, php_files)
    hard.extend(_lint_brand_case_admincdn(plugin_root, php_files))
    warns = _lint_unlock_gate_placement(plugin_root, php_files)
    warns.extend(_lint_unlock_gate_copy_hygiene(plugin_root, php_files))
    return hard, warns
