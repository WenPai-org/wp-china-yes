"""CSS raw color, spacing token, and inline-style lint helpers."""
from __future__ import annotations

import json
import re
import sys
from html.parser import HTMLParser
from pathlib import Path

TEMPLATE_SKIP_PARTS = ("gutenberg", "block-editor", "list-table")

# Raw colors. Only token CSS generated from tokens/tokens.json may hold them.
TOKENS_CSS = "wenpai-tokens.css"
WPCY_TOKENS_CSS = "wpcy-tokens.css"
EMBED_CSS = "wenpai-embed.css"
THEME_PRESET_CSS = {"wenpai-theme-weixiaoduo.css"}
_COMMENT = re.compile(r"/\*.*?\*/", re.S)
_URL = re.compile(r"url\([^)]*\)", re.I)
_DECL = re.compile(r"([a-z-]+)\s*:\s*([^;{}]+)")
_HEX = re.compile(r"#[0-9a-fA-F]{3,8}\b")
_FUNC = re.compile(r"\b(?:rgba?|hsla?)\(", re.I)
_FALLBACK = re.compile(r"var\(\s*--[a-z0-9-]+\s*,\s*#[0-9a-fA-F]{3,8}\b", re.I)


def raw_colors(text: str) -> list[tuple[int, str, str]]:
    """Return (line, property, value) for declarations that carry a raw color.

    Selectors such as #wpbody-content are ignored: only text inside { } that
    looks like `prop: value` is checked. url(...) payloads (data-URI chevrons)
    and comments are blanked first, keeping line numbers.
    """
    def blank(m: re.Match) -> str:
        return re.sub(r"[^\n]", " ", m.group(0))

    clean = _URL.sub(blank, _COMMENT.sub(blank, text))
    hits: list[tuple[int, str, str]] = []
    depth = 0
    i = 0
    n = len(clean)
    while i < n:
        ch = clean[i]
        if ch == "{":
            depth += 1
        elif ch == "}":
            depth = max(0, depth - 1)
        elif depth > 0:
            m = _DECL.match(clean, i)
            if m and (i == 0 or not (clean[i - 1].isalnum() or clean[i - 1] in "-_")):
                prop, value = m.group(1), m.group(2)
                if _HEX.search(value) or _FUNC.search(value):
                    line = clean.count("\n", 0, i) + 1
                    hits.append((line, prop, value.strip()))
                i = m.end()
                continue
        i += 1
    return hits


# Rule spacing-token: margin / padding / gap / inset values must use the
# spacing scale (tokens/tokens.json group "space") instead of hand-written px.
SPACING_RULE = "spacing-token"
_SPACING_PROP = re.compile(r"^(?:margin|padding|inset)(?:-[a-z-]+)?$|^(?:row-|column-)?gap$")
_LENGTH = re.compile(r"(?<![\w.#-])(-?)(\d*\.?\d+)(px|rem|em)\b")
_FUNC_CALL = re.compile(r"[a-z-]+\([^()]*\)", re.I)
_TOKEN_LENGTH = re.compile(r"^\s*(\d*\.?\d+)(px|rem)\s*$")
# Same shape as stylelint's own disable comments, with a required `-- reason`.
_DISABLE = re.compile(r"/\*\s*wenpai-lint-disable-(next-line|line)\s+([a-z, -]+?)\s*(?:--\s*(.*?))?\s*\*/")
ROOT_FONT_PX = 16.0  # wp-admin leaves <html> at the browser default; rem is resolvable, em is not.


def _px(num: str, unit: str) -> float:
    return float(num) * (ROOT_FONT_PX if unit == "rem" else 1.0)


def spacing_scale(root: Path) -> tuple[dict[float, str], str]:
    """Map px value → token var name, read from the kit's own token sources.

    The kit repo has tokens/tokens.json. A vendored copy only ships the CSS
    generated from it, so fall back to the `--wenpai-space-*` lines there.
    Returns ({}, "") when neither exists; callers must then SKIP the rule.
    """
    scale: dict[float, str] = {}
    src = root / "tokens" / "tokens.json"
    if src.is_file():
        group = json.loads(src.read_text(encoding="utf-8")).get("groups", {}).get("space", {})
        prefix = group.get("prefix", "--wenpai-space-")
        for key, spec in group.get("tokens", {}).items():
            m = _TOKEN_LENGTH.match(str(spec.get("value", "")))
            if m:
                scale.setdefault(_px(m.group(1), m.group(2)), f"{prefix}{key}")
        return scale, "tokens/tokens.json"
    css = root / "css" / TOKENS_CSS
    if css.is_file():
        for m in re.finditer(r"(--wenpai-space-[\w-]+)\s*:\s*(\d*\.?\d+)(px|rem)\s*;", css.read_text(errors="replace")):
            scale.setdefault(_px(m.group(2), m.group(3)), m.group(1))
        return scale, f"css/{TOKENS_CSS}"
    return scale, ""


def _css_declarations(text: str) -> list[tuple[int, str, str]]:
    """(line, property, value) for every declaration inside { }; comments blanked."""
    def blank(m: re.Match) -> str:
        return re.sub(r"[^\n]", " ", m.group(0))

    clean = _URL.sub(blank, _COMMENT.sub(blank, text))
    out: list[tuple[int, str, str]] = []
    depth = 0
    i = 0
    n = len(clean)
    while i < n:
        ch = clean[i]
        if ch == "{":
            depth += 1
        elif ch == "}":
            depth = max(0, depth - 1)
        elif depth > 0:
            m = _DECL.match(clean, i)
            if m and (i == 0 or not (clean[i - 1].isalnum() or clean[i - 1] in "-_")):
                out.append((clean.count("\n", 0, i) + 1, m.group(1), m.group(2).strip()))
                i = m.end()
                continue
        i += 1
    return out


def _exemptions(text: str, rule: str) -> tuple[set[int], list[int]]:
    """Lines exempted from `rule`, and lines whose exemption has no reason."""
    lines: set[int] = set()
    bare: list[int] = []
    for no, line in enumerate(text.splitlines(), 1):
        for m in _DISABLE.finditer(line):
            rules = {r.strip() for r in m.group(2).split(",")}
            if rule not in rules:
                continue
            target = no + 1 if m.group(1) == "next-line" else no
            if not (m.group(3) or "").strip():
                bare.append(no)
                continue
            lines.add(target)
    return lines, bare


def spacing_hits(text: str, scale: dict[float, str]) -> list[tuple[int, str, str, str]]:
    """(line, property, written, suggestion) for on-scale hand-written spacing.

    Not reported: 0, auto, %, em (depends on the element's font size), values
    off the scale, custom properties, and anything inside a function call
    (calc / var / min / max / clamp): those are computed, not hand-written
    scale steps. Negative on-scale values are reported; the kit spells them
    calc(var(--wenpai-space-N) * -1).
    """
    exempt, bare = _exemptions(text, SPACING_RULE)
    hits: list[tuple[int, str, str, str]] = [(no, "", "", "exemption without a reason") for no in bare]
    for line, prop, value in _css_declarations(text):
        if prop.startswith("--") or not _SPACING_PROP.match(prop) or line in exempt:
            continue
        if value.count(")") > value.count("("):
            continue  # an @supports (gap: …) condition, not a declaration
        flat = value
        while True:
            nxt = _FUNC_CALL.sub(lambda m: " " * len(m.group(0)), flat)
            if nxt == flat:
                break
            flat = nxt
        for m in _LENGTH.finditer(flat):
            if m.group(3) == "em":
                continue
            px = _px(m.group(2), m.group(3))
            name = scale.get(px)
            if not name:
                continue
            use = f"calc(var({name}) * -1)" if m.group(1) else f"var({name})"
            hits.append((line, prop, m.group(0), use))
    return sorted(hits)


def spacing_offscale(text: str, scale: dict[float, str]) -> list[str]:
    """Hand-written px/rem spacing lengths that are not on the scale (report only)."""
    out: list[str] = []
    for _line, prop, value in _css_declarations(text):
        if prop.startswith("--") or not _SPACING_PROP.match(prop) or value.count(")") > value.count("("):
            continue
        flat = value
        while True:
            nxt = _FUNC_CALL.sub(lambda m: " " * len(m.group(0)), flat)
            if nxt == flat:
                break
            flat = nxt
        for m in _LENGTH.finditer(flat):
            if m.group(3) != "em" and _px(m.group(2), m.group(3)) not in scale and float(m.group(2)) != 0:
                out.append(m.group(0))
    return out


def _spacing_finding(rel: str, line: int, prop: str, written: str, use: str, kind: str) -> dict:
    if not prop:
        return {"file": f"{rel}:{line}", "kind": kind, "rule": SPACING_RULE, "why": f"wenpai-lint-disable {SPACING_RULE} needs `-- <reason>`"}
    return {"file": f"{rel}:{line}", "kind": kind, "rule": SPACING_RULE, "why": f"hand-written {written} in {prop}; use {use}", "needle": written}


# Rule typography: D-02 forbids font-weight 500-900/bold/bolder, and v0.15.0 sets 12px as the font-size floor.
TYPOGRAPHY_RULE = "typography"
_BOLD_WEIGHT = re.compile(r"^(?:[5-9]00|bold|bolder)(?:\s*!important)?$", re.I)
_FONT_SIZE_LEN = re.compile(r"^(\d*\.?\d+)(px|rem)(?:\s*!important)?$", re.I)
MIN_FONT_SIZE_PX = 12.0


def typography_hits(text: str) -> list[tuple[int, str, str, str]]:
    """Return (line, prop, value, why) for disallowed font-weight or <12px font-size."""
    exempt, bare = _exemptions(text, TYPOGRAPHY_RULE)
    hits: list[tuple[int, str, str, str]] = [
        (no, "", "", f"wenpai-lint-disable {TYPOGRAPHY_RULE} needs `-- <reason>`") for no in bare
    ]
    for line, prop, value in _css_declarations(text):
        if prop.startswith("--") or line in exempt:
            continue
        val = value.strip()
        if prop == "font-weight" and _BOLD_WEIGHT.match(val):
            hits.append((line, prop, val, f"disallowed font-weight {val}; kit uses pure 400 (D-02)"))
        elif prop == "font-size":
            m = _FONT_SIZE_LEN.match(val)
            if m:
                px = _px(m.group(1), m.group(2).lower())
                if 0 < px < MIN_FONT_SIZE_PX:
                    hits.append((line, prop, val, f"hardcoded font-size {val} is below 12px minimum"))
    return sorted(hits)


def _typography_finding(rel: str, line: int, prop: str, value: str, why: str) -> dict:
    item = {"file": f"{rel}:{line}", "kind": "TYPOGRAPHY", "rule": TYPOGRAPHY_RULE, "why": why}
    if value:
        item["needle"] = value
    return item


# Rule inline-style: prototypes/**/*.html must not grow style="…" attributes.
INLINE_RULE = "inline-style"
INLINE_BASELINE = "prototypes/inline-style-baseline.json"
_DATA_WIDTH_PROPS = {"width", "inline-size"}


class _StyleAttrs(HTMLParser):
    """Collect (line, style) of style attributes outside <svg> subtrees."""

    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.hits: list[tuple[int, str]] = []
        self._svg = 0

    def _record(self, attrs: list) -> None:
        for name, value in attrs:
            if name == "style" and value is not None:
                self.hits.append((self.getpos()[0], value))

    def handle_starttag(self, tag: str, attrs: list) -> None:
        if self._svg:
            self._svg += tag == "svg"
            return
        self._record(attrs)
        if tag == "svg":
            self._svg = 1

    def handle_startendtag(self, tag: str, attrs: list) -> None:
        if not self._svg:
            self._record(attrs)

    def handle_endtag(self, tag: str) -> None:
        if tag == "svg" and self._svg:
            self._svg -= 1


def _data_width_only(style: str) -> bool:
    props = [d.split(":", 1)[0].strip().lower() for d in style.split(";") if d.strip()]
    return bool(props) and all(p in _DATA_WIDTH_PROPS for p in props)


def inline_styles(text: str) -> list[int]:
    """Lines of style="…" attributes that are not data widths."""
    parser = _StyleAttrs()
    parser.feed(text)
    parser.close()
    return [line for line, style in parser.hits if not _data_width_only(style)]


def lint_inline_styles(root: Path, htmls: list[Path]) -> tuple[list[dict], list[str]]:
    """Findings for files above their baseline count, plus notes for files below it."""
    base_file = root / INLINE_BASELINE
    baseline: dict[str, int] = {}
    if base_file.is_file():
        baseline = {k: int(v) for k, v in json.loads(base_file.read_text(encoding="utf-8")).get("files", {}).items()}
    findings: list[dict] = []
    notes: list[str] = []
    for f in htmls:
        rel = f.relative_to(root).as_posix()
        lines = inline_styles(f.read_text(errors="replace"))
        allowed = baseline.get(rel, 0)
        if len(lines) > allowed:
            for line in lines:
                findings.append({"file": f"{rel}:{line}", "kind": "HTML", "rule": INLINE_RULE, "why": f"inline style attribute ({len(lines)} in file, baseline {allowed}); use a kit class"})
        elif len(lines) < allowed:
            notes.append(f"{rel}: {len(lines)} inline style(s), baseline {allowed}; lower it in {INLINE_BASELINE}")
    for rel in sorted(set(baseline) - {f.relative_to(root).as_posix() for f in htmls}):
        notes.append(f"{rel}: in {INLINE_BASELINE} but the file is gone; drop the entry")
    return findings, notes


def skip(reason: str) -> int:
    print(f"SKIP {reason}")
    return 0


