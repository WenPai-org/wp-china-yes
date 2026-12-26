"""Copy bans, product tier checks, and prototype directory lint."""
from __future__ import annotations

import re
from pathlib import Path

from .css_rules import (
    TOKENS_CSS,
    WPCY_TOKENS_CSS,
    _FALLBACK,
    inline_styles,
    lint_inline_styles,
    raw_colors,
    spacing_scale,
)
from .kit_lint import (
    CONSUMER_CSS_SKIP,
    THIRD_PARTY_CSS,
    _disabled_lines,
    iter_plugin_page_files,
    iter_product_css,
    lint_plugin_colors,
    lint_plugin_helpers,
    lint_plugin_pages,
    lint_plugin_rules,
    lint_plugin_spacing,
    lint_plugin_vendor_floor,
)

TIERS_CANDIDATES = (
    Path(__file__).resolve().parents[4] / "docs" / "design" / "wenpai-admin-ui" / "tiers.yml",
    Path.home() / "Projects" / "linuxjoy" / "docs" / "design" / "wenpai-admin-ui" / "tiers.yml",
)
PAGE_FAILS = {
    "kit page uses form-table",
    "product still uses wpcy-app",
    "B plugin vendored the PHP shell",
    "D plugin loads the shell",
    "C plugin uses wenpai blue",
}
BANNED_COPY_SUBSTR = (
    "配额",
    "遥测",
    "上报",
    "占位",
    "暂无数据",
    "生产可用",
    "整体上",
    "控制面",
    "SoT",
    "Task Board",
    "joy board",
    "observe-only",
    "版本化责任",
    "本版不做",
    "不负责",
    "killSwitch",
    "Ed25519",
    "keyId",
    "example.com",
    "example.org",
    "dry_run",
    "immutable_pkg",
    "dynamic_css",
    "Quorum",
    "Vantages",
    "文派对象存储",
    "文派桥接",
    "Git It Write",
)
BANNED_COPY_RE = (
    (re.compile(r"插件不(?:切|下载|请求|上传|提供|支持|负责|做|改|承担|兼容)"), "capability disclaimer"),
    (re.compile(r"不提供.{0,8}(上传|切分|下载|转换)"), "capability disclaimer"),
)
COPY_I18N_FUNCS = (
    "esc_html__",
    "esc_attr__",
    "esc_html_e",
    "esc_attr_e",
    "__",
    "_e",
    "_x",
    "_ex",
    "_n",
    "_nx",
)
COPY_STRING_RE = re.compile(
    r"\b(?:" + "|".join(COPY_I18N_FUNCS) + r")\s*\(\s*(?:'((?:[^'\\]|\\.)*)'|\"((?:[^\"\\]|\\.)*)\")"
)
COPY_BANNED_FILE = ".wenpai-copy-banned.txt"
NON_UI_COPY_TOKENS = {
    "ability",
    "abilities",
    "rest",
    "api",
    "cli",
    "privacy",
}


def _is_non_ui_copy_file(plugin_root: Path, path: Path) -> bool:
    """Skip backend REST/Abilities/API/Audit/CLI/Privacy files from UI copy bans."""
    rel = path.relative_to(plugin_root).as_posix().lower()
    tokens = set(re.split(r"[/._-]+", rel))
    return bool(NON_UI_COPY_TOKENS.intersection(tokens))


def plugin_copy_bans(plugin_root: Path) -> list[str]:
    extra: list[str] = []
    path = plugin_root / COPY_BANNED_FILE
    if not path.is_file():
        return extra
    for line in path.read_text(errors="replace").splitlines():
        text = line.split("#", 1)[0].strip()
        if text:
            extra.append(text)
    return extra


def product_sources(plugin_root: Path) -> list[Path]:
    files = iter_plugin_page_files(plugin_root)
    for path in sorted(plugin_root.glob("*.php")):
        if path not in files:
            files.append(path)
    return files


def lint_copy(plugin_root: Path) -> list[dict]:
    banned = list(BANNED_COPY_SUBSTR) + plugin_copy_bans(plugin_root)
    findings: list[dict] = []
    for path in product_sources(plugin_root):
        if path.suffix != ".php":
            continue
        if _is_non_ui_copy_file(plugin_root, path):
            continue
        text = path.read_text(errors="replace")
        disabled = _disabled_lines(text, {"copy", "all"})
        rel = path.relative_to(plugin_root).as_posix()
        for match in COPY_STRING_RE.finditer(text):
            line_no = text.count("\n", 0, match.start()) + 1
            if line_no in disabled:
                continue
            string = match.group(1) if match.group(1) is not None else match.group(2)
            for needle in banned:
                if needle in string:
                    findings.append(
                        {
                            "file": f"{rel}:{line_no}",
                            "kind": "COPY",
                            "why": f"banned copy: {needle}",
                            "needle": string[:80],
                        }
                    )
                    break
            else:
                for pattern, why in BANNED_COPY_RE:
                    if pattern.search(string):
                        findings.append(
                            {
                                "file": f"{rel}:{line_no}",
                                "kind": "COPY",
                                "why": f"banned copy pattern: {why}",
                                "needle": string[:80],
                            }
                        )
                        break
    return findings


def load_tiers() -> dict[str, str]:
    out: dict[str, str] = {}
    tiers_path = next((p for p in TIERS_CANDIDATES if p.is_file()), None)
    if tiers_path is None:
        return out
    for line in tiers_path.read_text(errors="replace").splitlines():
        text = line.split("#", 1)[0].strip()
        if not text or ":" not in text:
            continue
        name, tier = (part.strip() for part in text.split(":", 1))
        if tier in {"A", "B", "C", "D"}:
            out[name] = tier
    return out


def color_files(plugin_root: Path) -> list[Path]:
    skip_dirs = {"node_modules", "vendor", ".git", "dist", "tests", "build"}
    vendored_kit = (plugin_root / "lib" / "wenpai-admin-ui").resolve()
    found: list[Path] = []
    for path in plugin_root.rglob("*"):
        if not path.is_file() or path.suffix.lower() not in {".css", ".scss", ".php", ".js"}:
            continue
        if skip_dirs.intersection(path.parts):
            continue
        try:
            path.resolve().relative_to(vendored_kit)
            continue
        except ValueError:
            pass
        found.append(path)
    return found


def lint_tier(plugin_root: Path, tier: str) -> list[dict]:
    findings: list[dict] = []
    if tier == "C":
        has_accent_override = False
        for path in color_files(plugin_root):
            text = path.read_text(errors="replace").lower()
            if "3858e9" in text:
                findings.append({"file": str(path), "kind": "CSS", "why": "C plugin uses wenpai blue"})
            if re.search(r"wenpai_palette\s*=\s*['\"]wenpai['\"]|wei-palette-wenpai|data-wei-palette\s*=\s*['\"]wenpai['\"]", text):
                findings.append({"file": str(path), "kind": "CSS", "why": "C plugin exposes forbidden WenPai blue palette backdoor"})
            if path.suffix.lower() in {".css", ".scss"} and "--wenpai-accent:" in text:
                has_accent_override = True
        if (plugin_root / "lib" / "wenpai-admin-ui").is_dir() and not has_accent_override:
            findings.append(
                {
                    "file": str(plugin_root),
                    "kind": "CSS",
                    "why": "C plugin vendors wenpai-admin-ui without a scoped Weixiaoduo --wenpai-accent override",
                }
            )
        return findings
    if tier == "B":
        shell = plugin_root / "lib" / "wenpai-admin-ui" / "php"
        if shell.is_dir():
            findings.append({"file": str(shell), "kind": "PHP", "why": "B plugin vendored the PHP shell"})
        for path in product_sources(plugin_root):
            text = path.read_text(errors="replace")
            if "Wenpai_Admin_Shell" in text or "wenpai_admin_ui" in text:
                findings.append({"file": str(path), "kind": "PHP" if path.suffix == ".php" else "JS", "why": "B plugin vendored the PHP shell"})
        return findings
    if tier != "D":
        return findings
    needles = ("wenpai-app", "wenpai_admin_ui", "Wenpai_Admin_Shell")
    for path in product_sources(plugin_root):
        text = path.read_text(errors="replace")
        if any(needle in text for needle in needles):
            findings.append({"file": str(path), "kind": "PHP" if path.suffix == ".php" else "JS", "why": "D plugin loads the shell"})
    return findings


def lint_prototype_dir(proto_dir: Path) -> tuple[list[dict], str | None, int]:
    """Lint a standalone prototype HTML directory (without requiring vendored kit)."""
    if not proto_dir.is_dir():
        return [], f"missing directory {proto_dir}", 0
    htmls = sorted(p for p in proto_dir.rglob("*.html") if p.is_file())
    if not htmls:
        return [], "0 prototype html", 0
    findings: list[dict] = []
    for p in htmls:
        t = p.read_text(errors="replace")
        rel = p.relative_to(proto_dir).as_posix()
        if "wenpai-admin.css" in t:
            if TOKENS_CSS not in t:
                findings.append({"file": rel, "kind": "HTML", "why": f"prototype missing {TOKENS_CSS}"})
            elif t.index(TOKENS_CSS) > t.index("wenpai-admin.css"):
                findings.append({"file": rel, "kind": "HTML", "why": f"{TOKENS_CSS} must load before wenpai-admin.css"})
            if "wenpai-admin-wp.css" not in t:
                findings.append({"file": rel, "kind": "HTML", "why": "prototype missing wenpai-admin-wp.css"})
            elif t.index("wenpai-admin-wp.css") < t.index("wenpai-admin.css"):
                findings.append({"file": rel, "kind": "HTML", "why": "overlay before surface css"})
            if "wenpai-ui-page" not in t:
                findings.append({"file": rel, "kind": "HTML", "why": "prototype body missing wenpai-ui-page"})
        for ln in inline_styles(t):
            findings.append({"file": f"{rel}:{ln}", "kind": "HTML", "rule": INLINE_RULE, "why": "inline style attribute in prototype; use a kit class"})
    return findings, None, len(htmls)


