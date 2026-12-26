"""Kit tree, prototype, and plugin page/CSS lint checks."""
from __future__ import annotations

import json
import re
from pathlib import Path

from .css_rules import (
    INLINE_BASELINE,
    INLINE_RULE,
    SPACING_RULE,
    TEMPLATE_SKIP_PARTS,
    TOKENS_CSS,
    TYPOGRAPHY_RULE,
    EMBED_CSS,
    THEME_PRESET_CSS,
    WPCY_TOKENS_CSS,
    _FALLBACK,
    _spacing_finding,
    _typography_finding,
    lint_inline_styles,
    raw_colors,
    spacing_hits,
    spacing_offscale,
    spacing_scale,
    typography_hits,
)

def lint_kit(root: Path, vendored: bool = False) -> tuple[list[dict], int, int]:
    findings: list[dict] = []
    css_dir = root / "css"
    php_dir = root / "php"
    css_files = sorted(css_dir.glob("*.css")) if css_dir.is_dir() else []
    php_files = sorted(php_dir.rglob("*.php")) if php_dir.is_dir() else []

    banned_css = (
        (":root", "token on :root"),
        (".wpcy-", "old wpcy prefix"),
        (".wpsss-", "product selector in kit"),
        (".wpslug-", "product selector in kit"),
        (".hero-w", "leaf hero"),
        (".eco", "leaf eco block"),
    )
    tokens_css = css_dir / TOKENS_CSS
    # A vendored kit older than 0.3 has no tokens file and still carries raw
    # colors; that is the kit's debt, not the plugin's. Only judge copies that
    # ship tokens (or the kit repo itself).
    check_colors = (not vendored) or tokens_css.is_file()
    if css_files and not tokens_css.is_file() and not vendored:
        findings.append({"file": str(tokens_css), "kind": "CSS", "why": "missing generated tokens file (run scripts/build-tokens.py)"})
    for f in css_files:
        text = f.read_text(errors="replace")
        if f.name == EMBED_CSS and f.stat().st_size >= 6144:
            findings.append({"file": str(f), "kind": "CSS", "why": f"{EMBED_CSS} exceeds 6144-byte budget ({f.stat().st_size} bytes)"})
        if check_colors and f.name not in ({TOKENS_CSS, WPCY_TOKENS_CSS, EMBED_CSS} | THEME_PRESET_CSS):
            for line, prop, value in raw_colors(text):
                findings.append({"file": f"{f}:{line}", "kind": "CSS", "why": f"raw color in {prop}; use a --wenpai-* token", "needle": value})
        for needle, why in banned_css:
            # This file is generated from tokens.json for the React stack.
            # Hand-written .wpcy-* elsewhere in the PHP kit remains invalid.
            if needle == ".wpcy-" and f.name == WPCY_TOKENS_CSS:
                continue
            if needle == ".eco":
                if re.search(r"(?<![A-Za-z0-9_-])\.eco(?![A-Za-z0-9_-])|(?<![A-Za-z0-9_-])eco-", text):
                    findings.append({"file": str(f), "kind": "CSS", "why": why})
                continue
            if needle in text:
                findings.append({"file": str(f), "kind": "CSS", "why": why, "needle": needle})

    handle_ok = False
    class_guard = 0
    class_decl = 0
    trait_guard = 0
    trait_decl = 0
    for f in php_files:
        text = f.read_text(errors="replace")
        if "wenpai-admin-ui" in text and "STYLE_HANDLE" in text:
            handle_ok = True
        if "class Wenpai_Admin_" in text:
            class_decl += 1
            if "class_exists" in text:
                class_guard += 1
        if "trait Wenpai_Admin_" in text:
            trait_decl += 1
            if "trait_exists" in text:
                trait_guard += 1
        if "function wenpai_admin_ui_register" in text and "function_exists" not in text:
            findings.append({"file": str(f), "kind": "PHP", "why": "register without function_exists"})

    if class_decl and class_guard < class_decl:
        findings.append(
            {
                "file": str(php_dir),
                "kind": "PHP",
                "why": f"class_exists missing ({class_guard}/{class_decl})",
            }
        )
    if trait_decl and trait_guard < trait_decl:
        findings.append(
            {
                "file": str(php_dir),
                "kind": "PHP",
                "why": f"trait_exists missing ({trait_guard}/{trait_decl})",
            }
        )
    if php_files and not handle_ok:
        loader = php_dir / "class-wenpai-admin-loader.php"
        if loader.exists() and "wenpai-admin-ui" not in loader.read_text(errors="replace"):
            findings.append({"file": str(loader), "kind": "PHP", "why": "handle not wenpai-admin-ui"})

    shell = php_dir / "class-wenpai-admin-shell.php"
    if shell.is_file():
        shell_text = shell.read_text(errors="replace")
        if "wenpai-main" not in shell_text:
            findings.append({"file": str(shell), "kind": "PHP", "why": "shell missing wenpai-main"})
        if 'class="foot"' not in shell_text and "class='foot'" not in shell_text:
            findings.append({"file": str(shell), "kind": "PHP", "why": "shell missing footer.foot"})
        if "wenpai-foot" in shell_text:
            findings.append({"file": str(shell), "kind": "PHP", "why": "shell uses wenpai-foot not foot"})
        if "wenpai-mode" in shell_text:
            findings.append({"file": str(shell), "kind": "PHP", "why": "shell uses wenpai-mode not mode"})

    js_file = root / "js" / "wenpai-admin.js"
    if js_file.is_file():
        js_text = js_file.read_text(errors="replace")
        if "form.action" in js_text:
            findings.append({"file": str(js_file), "kind": "JS", "why": "js reads form.action"})

    wp_css = css_dir / "wenpai-admin-wp.css"
    if wp_css.is_file():
        wp_text = wp_css.read_text(errors="replace")
        if "max-width: none" not in wp_text and "max-width:none" not in wp_text:
            findings.append({"file": str(wp_css), "kind": "CSS", "why": "overlay missing .card max-width none"})
        if not re.search(r"\.notice \+ \.notice \{\s*margin-top:\s*(12px|var\(--wenpai-space-3\))", wp_text):
            findings.append({"file": str(wp_css), "kind": "CSS", "why": "overlay missing notice sibling 12px"})
        if "overflow-wrap: anywhere" not in wp_text and "overflow-wrap:anywhere" not in wp_text:
            findings.append({"file": str(wp_css), "kind": "CSS", "why": "overlay missing native notice wrap"})
        if "#wpbody-content > .fade" not in wp_text:
            findings.append({"file": str(wp_css), "kind": "CSS", "why": "overlay missing #wpbody-content > .fade"})
        if not vendored:
            if not re.search(
                r"body\.wenpai-ui-page\s+#wpbody-content\s*\{[^}]*\bdisplay\s*:\s*flow-root\b",
                wp_text,
                re.S,
            ):
                findings.append({"file": str(wp_css), "kind": "CSS", "why": "overlay missing display: flow-root BFC on #wpbody-content"})
            if re.search(
                r"(?:#wpbody-content|\.wenpai-main)\s*>\s*\.notice[^{]*\{[^}]*\bclear\s*:\s*both\b",
                wp_text,
                re.S,
            ):
                findings.append({"file": str(wp_css), "kind": "CSS", "why": "overlay must not set clear: both on notice bars"})
            if not re.search(
                r"\.wenpai-main\s*>\s*\.notice[^{]*\{[^}]*\bclear\s*:\s*none\b",
                wp_text,
                re.S,
            ):
                findings.append({"file": str(wp_css), "kind": "CSS", "why": "overlay missing clear: none on .wenpai-main > .notice"})

    return findings, len(css_files), len(php_files)


def lint_prototypes(root: Path) -> tuple[list[dict], str | None]:
    proto = root / "prototypes"
    if not proto.is_dir():
        return [], "0 prototype html"
    htmls = sorted(p for p in proto.rglob("*.html") if p.is_file())
    if not htmls:
        return [], "0 prototype html"
    findings: list[dict] = []
    for f in htmls:
        text = f.read_text(errors="replace")
        if "wenpai-admin.css" not in text:
            continue
        i_css = text.find("wenpai-admin.css")
        i_wp = text.find("wenpai-admin-wp.css")
        i_tok = text.find(TOKENS_CSS)
        if i_tok < 0:
            findings.append({"file": str(f), "kind": "HTML", "why": "prototype missing wenpai-tokens.css"})
        elif i_tok > i_css:
            findings.append({"file": str(f), "kind": "HTML", "why": "wenpai-tokens.css must load before wenpai-admin.css"})
        if i_wp < 0:
            findings.append({"file": str(f), "kind": "HTML", "why": "prototype missing wenpai-admin-wp.css"})
        elif i_wp < i_css:
            findings.append({"file": str(f), "kind": "HTML", "why": "overlay before surface css"})
        if "wenpai-ui-page" not in text:
            findings.append({"file": str(f), "kind": "HTML", "why": "prototype body missing wenpai-ui-page"})
    return findings, None


def _under_templates(plugin_root: Path, path: Path) -> bool:
    try:
        return path.relative_to(plugin_root).parts[0] == "templates"
    except ValueError:
        return False


def iter_plugin_page_files(plugin_root: Path) -> list[Path]:
    out: list[Path] = []
    templates = plugin_root / "templates"
    if templates.is_dir():
        out.extend(sorted(templates.rglob("*.php")))
        out.extend(sorted(templates.rglob("*.html")))
    for sub in ("includes", "admin", "views", "inc", "src"):
        sub_dir = plugin_root / sub
        if sub_dir.is_dir():
            out.extend(sorted(sub_dir.rglob("*.php")))
            if sub in ("admin", "views"):
                out.extend(sorted(sub_dir.rglob("*.html")))
    for js_sub in ("assets/js", "js/admin", "js"):
        js_dir = plugin_root / js_sub
        if js_dir.is_dir():
            for jf in sorted(js_dir.rglob("*.js")):
                if jf not in out and not jf.name.endswith(".min.js"):
                    out.append(jf)
    cleaned: list[Path] = []
    for path in out:
        posix = path.as_posix()
        if "lib/wenpai-admin-ui" in posix:
            continue
        cleaned.append(path)
    return cleaned


HELPER_LITERALS = (
    'class="card-head"',
    'class="card-foot',
    'class="simple-row',
    'class="tile',
    'class="pill',
    'class="wenpai-gate"',
    'class="seg"',
    'class="next"',
    'class="empty"',
)
_HELPER_CLASS_RE = re.compile(
    r'''(?:class\s*=\s*["'][^"']*\b(card-head|card-foot|simple-row|tile|pill|wenpai-gate|seg|next|empty)\b|<section\b[^>]*class\s*=\s*["'][^"']*\b(card)\b)'''
)


def lint_plugin_helpers(plugin_root: Path) -> list[dict]:
    """Warn when product templates hand-write kit components (word-boundary regex)."""
    out: list[dict] = []
    for path in iter_plugin_page_files(plugin_root):
        rel = path.relative_to(plugin_root).as_posix().lower()
        if any(part in rel for part in TEMPLATE_SKIP_PARTS):
            continue
        text = path.read_text(errors="replace")
        rel_print = path.relative_to(plugin_root).as_posix()
        for i, line in enumerate(text.splitlines(), 1):
            m = _HELPER_CLASS_RE.search(line)
            if m:
                matched = m.group(1) or m.group(2) or m.group(0)
                out.append(
                    {
                        "file": f"{rel_print}:{i}",
                        "kind": "HELPER",
                        "why": "hand-written kit component; use Wenpai_Admin_UI",
                        "needle": f'class="{matched}"',
                    }
                )
    return out


def lint_plugin_pages(plugin_root: Path) -> tuple[list[dict], str | None]:
    files = iter_plugin_page_files(plugin_root)
    if not files:
        return [], "0 plugin templates/js"
    findings: list[dict] = []
    for path in files:
        rel = path.relative_to(plugin_root).as_posix().lower()
        text = path.read_text(errors="replace")
        kind = "JS" if path.suffix == ".js" else "PHP"
        skip_form = any(part in rel for part in TEMPLATE_SKIP_PARTS)
        in_templates = _under_templates(plugin_root, path)
        kit_page = in_templates or ("wenpai-app" in text) or ("wenpai-main" in text)
        if (not skip_form) and kit_page and "form-table" in text:
            findings.append({"file": str(path), "kind": kind, "why": "kit page uses form-table"})
        if _re.search(r"\bwpcy-app\b", text):
            findings.append({"file": str(path), "kind": kind, "why": "product still uses wpcy-app"})
    return findings, None


import re as _re
PLUGIN_RULES = (
    (_re.compile(r"\badd_menu_page\s*\("), "top-level menu; use Wenpai_Admin_Menu::register(['top_level' => true])"),
    (_re.compile(r"add_\w+_page\s*\([^;]*,\s*8[0-2]\s*\)"), "menu position 80-82 is reserved"),
    (_re.compile(r"admin\.php\?page=|admin_url\(\s*[\x27\"]admin\.php[\x27\"]"), "hardcoded admin.php; use Wenpai_Admin_Menu::url"),
    (_re.compile(r"class=[\x27\"][^\x27\"]*\b(wenpai-top|wenpai-brand)\b|class=[\x27\"]foot[\x27\"]"), "hand-written chrome; use Wenpai_Admin_Shell"),
    (_re.compile(r"[\x27\"]wenpai_whitelabel_brand[\x27\"]"), "unknown hook wenpai_whitelabel_brand; use wenpai_plugin_display"),
)

_HUB_ONLY_CATALOG_RE = _re.compile(r"[\x27\"](?:show_all_drawer|show_partners)[\x27\"]\s*=>\s*true\b", _re.I)
_WENPAI_HEADER_NAME_RE = _re.compile(r"^\s*\*?\s*Plugin Name:\s*(.+)$", _re.M)
_WENPAI_HEADER_AUTHOR_RE = _re.compile(r"^\s*\*?\s*Author:\s*(.+)$", _re.M)
_WENPAI_HEADER_AUTHOR_URI_RE = _re.compile(r"^\s*\*?\s*Author URI:\s*(.+)$", _re.M)

_DISABLE_LINE_RE = _re.compile(r"wenpai-lint-disable-line(?:\s+([a-z0-9_-]+))?", _re.I)
_DISABLE_NEXT_RE = _re.compile(r"wenpai-lint-disable-next-line(?:\s+([a-z0-9_-]+))?", _re.I)


def strip_php_comments(text: str) -> str:
    """Replace PHP comments (//, #, /* */) with spaces while preserving line breaks and strings."""
    out: list[str] = []
    i = 0
    n = len(text)
    in_single = False
    in_double = False
    while i < n:
        ch = text[i]
        nxt = text[i + 1] if i + 1 < n else ""
        if in_single:
            out.append(ch)
            if ch == "\\" and i + 1 < n:
                out.append(nxt)
                i += 2
                continue
            if ch == "'":
                in_single = False
            i += 1
            continue
        if in_double:
            out.append(ch)
            if ch == "\\" and i + 1 < n:
                out.append(nxt)
                i += 2
                continue
            if ch == '"':
                in_double = False
            i += 1
            continue
        if ch == "'":
            in_single = True
            out.append(ch)
            i += 1
        elif ch == '"':
            in_double = True
            out.append(ch)
            i += 1
        elif ch == "/" and nxt == "*":
            out.append("  ")
            i += 2
            while i < n:
                if text[i] == "*" and i + 1 < n and text[i + 1] == "/":
                    out.append("  ")
                    i += 2
                    break
                out.append("\n" if text[i] == "\n" else " ")
                i += 1
        elif (ch == "/" and nxt == "/") or ch == "#":
            while i < n and text[i] != "\n":
                out.append(" ")
                i += 1
        else:
            out.append(ch)
            i += 1
    return "".join(out)


def _disabled_lines(text: str, scopes: set[str]) -> set[int]:
    """Return 1-based line numbers exempted by wenpai-lint-disable-(next-)?line."""
    disabled: set[int] = set()
    for i, line in enumerate(text.splitlines(), 1):
        m_next = _DISABLE_NEXT_RE.search(line)
        if m_next:
            scope = (m_next.group(1) or "").lower()
            if not scope or scope == "--" or scope in scopes:
                disabled.add(i + 1)
        m_line = _DISABLE_LINE_RE.search(line)
        if m_line:
            scope = (m_line.group(1) or "").lower()
            if not scope or scope == "--" or scope in scopes:
                disabled.add(i)
    return disabled


def lint_plugin_vendor_floor(plugin_root: Path) -> list[dict]:
    """Vendored kit older than the floor breaks class loading (complete() glob fix)."""
    ver_file = plugin_root / "lib" / "wenpai-admin-ui" / "VERSION"
    if not ver_file.is_file():
        return []
    ver = ver_file.read_text(errors="replace").strip()
    def vkey(t: str) -> tuple:
        return tuple(int(x) for x in t.split(".") if x.isdigit())
    try:
        ok = vkey(ver) >= vkey(VENDOR_FLOOR)
    except ValueError:
        ok = False
    if ok:
        return []
    return [{"file": str(ver_file.relative_to(plugin_root)), "kind": "RULE", "why": f"vendored kit {ver or '(empty)'} is below floor {VENDOR_FLOOR}; complete() class loading breaks", "needle": ver}]


def lint_plugin_rules(plugin_root):
    findings = []
    used_shell = False
    scanned_php = 0
    for path in sorted(plugin_root.rglob("*.php")):
        posix = path.as_posix()
        if "lib/wenpai-admin-ui" in posix or "/vendor/" in posix or "/node_modules/" in posix:
            continue
        relative = path.relative_to(plugin_root)
        if relative.parts and relative.parts[0] in {"tests", "docs", "prototypes", "dist", "build"}:
            continue
        scanned_php += 1
        text = path.read_text(errors="replace")
        if "Wenpai_Admin_Shell::open" in text:
            used_shell = True
        disabled = _disabled_lines(text, {"rule", "plugin-rules", "all"})
        stripped = strip_php_comments(text)
        for i, line in enumerate(stripped.splitlines(), 1):
            if i in disabled:
                continue
            for rx, why in PLUGIN_RULES:
                if rx.search(line):
                    findings.append({"file": f"{relative}:{i}", "kind": "RULE", "why": why})
            if plugin_root.name != "wp-china-yes" and _HUB_ONLY_CATALOG_RE.search(line):
                findings.append(
                    {
                        "file": f"{relative}:{i}",
                        "kind": "RULE",
                        "why": "show_all_drawer / show_partners is reserved for wp-china-yes hub; feature plugins list only integrated companions via 'only'",
                    }
                )
    for root_php in sorted(plugin_root.glob("*.php")):
        head = root_php.read_text(errors="replace")[:2048]
        m_name = _WENPAI_HEADER_NAME_RE.search(head)
        if not m_name:
            continue
        pname = m_name.group(1).strip()
        if not any(tok in pname for tok in ("文派", "笔笙", "墨图")):
            continue
        rel_main = root_php.relative_to(plugin_root).as_posix()
        m_auth = _WENPAI_HEADER_AUTHOR_RE.search(head)
        if not m_auth or m_auth.group(1).strip() != "文派开源":
            findings.append(
                {
                    "file": rel_main,
                    "kind": "RULE",
                    "why": "WenPai plugin header Author must be '文派开源'",
                }
            )
        m_uri = _WENPAI_HEADER_AUTHOR_URI_RE.search(head)
        if not m_uri or m_uri.group(1).strip().rstrip("/") != "https://wpcy.com":
            findings.append(
                {
                    "file": rel_main,
                    "kind": "RULE",
                    "why": "WenPai plugin header Author URI must be 'https://wpcy.com'",
                }
            )
    if scanned_php > 0 and not used_shell:
        findings.append({"file": str(plugin_root), "kind": "RULE", "why": "plugin never calls Wenpai_Admin_Shell::open"})
    return findings


CONSUMER_CSS_SKIP = ("lib/wenpai-admin-ui", "/vendor/", "/node_modules/", "/dist/", "/build/", ".min.css")
# Vendored third-party code keeps its own colors; the kit cannot retoken it.
THIRD_PARTY_CSS = ("plugin-update-checker", "/third-party/", "/puc-")
NATIVE_EDITOR_DIRS = {"editor", "gutenberg", "block-editor", "blocks", "block", "frontend", "front", "public", "canvas"}
NATIVE_EDITOR_FILES = {"editor.css", "gutenberg.css", "block-editor.css", "front.css", "frontend.css", "public.css", "canvas.css"}
NON_ADMIN_CSS_PREFIXES = ("front-", "frontend-", "public-", "canvas-", "block-", "editor-")
NON_ADMIN_CSS_SUFFIXES = ("-front.css", "-frontend.css", "-public.css", "-canvas.css")
VENDOR_FLOOR = "0.18.11"


def iter_product_css(plugin_root: Path) -> list[Path]:
    """The product's own admin CSS: no vendored, third-party, scratch, frontend, canvas, block or native editor files."""
    out: list[Path] = []
    for path in sorted(plugin_root.rglob("*.css")):
        posix = path.as_posix()
        if any(part in posix for part in CONSUMER_CSS_SKIP):
            continue
        if any(part in posix for part in THIRD_PARTY_CSS):
            continue
        relative = path.relative_to(plugin_root)
        if relative.parts and relative.parts[0] in {"tests", "docs", "prototypes"}:
            continue
        if any(part.startswith(".tmp") for part in relative.parts[:-1]):
            continue
        lower_name = path.name.lower()
        lower_dirs = {p.lower() for p in relative.parts[:-1]}
        if lower_name in NATIVE_EDITOR_FILES or NATIVE_EDITOR_DIRS.intersection(lower_dirs):
            continue
        if lower_name.startswith(NON_ADMIN_CSS_PREFIXES) or lower_name.endswith(NON_ADMIN_CSS_SUFFIXES):
            continue
        head = path.read_text(errors="replace")[:512]
        if "wenpai-lint-frontend-only" in head:
            continue
        out.append(path)
    return out


def lint_plugin_spacing(plugin_root: Path, scale: dict[float, str]) -> list[dict]:
    """Consumer mode: on-scale hand-written spacing in the product's admin CSS.

    Same file set as lint_plugin_colors. Defaults to WARN (products carry a
    large backlog); --strict-spacing / --strict turn it into FAIL.
    """
    out: list[dict] = []
    for path in iter_product_css(plugin_root):
        rel = path.relative_to(plugin_root).as_posix()
        for line, prop, written, use in spacing_hits(path.read_text(errors="replace"), scale):
            out.append(_spacing_finding(rel, line, prop, written, use, "SPACING"))
    return out


def lint_plugin_colors(plugin_root: Path) -> list[dict]:
    """Consumer mode: raw colors in the product's own admin CSS.

    Native editor assets follow WordPress components, not kit tokens (D-21).
    Other product CSS defaults to WARN; --strict-colors turns it into FAIL.
    Hex inside a var(--wenpai-*, #hex) fallback is reported separately: it
    duplicates a token value and drifts when the token changes.
    """
    out: list[dict] = []
    for path in iter_product_css(plugin_root):
        text = path.read_text(errors="replace")
        rel = path.relative_to(plugin_root).as_posix()
        for line, prop, value in raw_colors(text):
            why = "token fallback duplicates a value" if _FALLBACK.search(value) else f"raw color in {prop}"
            out.append({"file": f"{rel}:{line}", "kind": "COLOR", "why": why, "needle": value})
    return out


def lint_plugin_typography(plugin_root: Path) -> list[dict]:
    """Consumer mode: disallowed font-weight (>400/bold) or <12px font-size in product admin CSS.

    Same file scope as lint_plugin_colors. Defaults to WARN; --strict-typography / --strict turn it into FAIL.
    """
    out: list[dict] = []
    for path in iter_product_css(plugin_root):
        rel = path.relative_to(plugin_root).as_posix()
        for line, prop, value, why in typography_hits(path.read_text(errors="replace")):
            out.append(_typography_finding(rel, line, prop, value, why))
    return out


