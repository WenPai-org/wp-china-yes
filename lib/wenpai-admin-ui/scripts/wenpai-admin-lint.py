#!/usr/bin/env python3
"""Lint a wenpai-admin-ui kit tree (and, with --plugin-root, product admin pages).

0 css/php files → SKIP, never PASS.
0 prototype html / 0 plugin templates → SKIP that subcheck; do not treat the skip as PASS.
"""
from __future__ import annotations

import argparse
import json
import re
import sys
from html.parser import HTMLParser
from pathlib import Path


_SCRIPTS_DIR = str(Path(__file__).resolve().parent)
if _SCRIPTS_DIR not in sys.path:
    sys.path.insert(0, _SCRIPTS_DIR)

from lib.lint.css_rules import *  # noqa: E402,F401,F403
from lib.lint.css_rules import _FALLBACK, _spacing_finding, _typography_finding  # noqa: E402,F401
from lib.lint.kit_lint import *  # noqa: E402,F401,F403
from lib.lint.copy_and_tier import *  # noqa: E402,F401,F403
from lib.lint.anti_clone import lint_plugin_anti_clone  # noqa: E402
from lib.lint.surface_checks import lint_plugin_surfaces  # noqa: E402
from lib.lint.v016_rules import (  # noqa: E402
    lint_v016_kit,
    lint_v016_plugin,
    lint_v016_prototypes,
)
from lib.lint.v018_rules import lint_v018_plugin  # noqa: E402
from lib.lint.v019_rules import lint_kit_self_copy, lint_v019_plugin  # noqa: E402
from lib.lint.v019_rules import lint_kit_self_copy, lint_v019_plugin  # noqa: E402


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--root", default="", help="kit repo root")
    ap.add_argument("--plugin-root", default="", help="plugin root; lints lib/wenpai-admin-ui plus templates")
    ap.add_argument("--prototype-dir", default="", help="standalone prototype HTML directory (no vendored kit required)")
    ap.add_argument("--tier", default="", help="A B C or D; default is tiers.yml by directory name")
    ap.add_argument("--json", action="store_true")
    ap.add_argument("--strict-colors", action="store_true", help="with --plugin-root: raw colors in product CSS FAIL instead of WARN")
    ap.add_argument("--strict-spacing", action="store_true", help="with --plugin-root: hand-written on-scale spacing in product CSS FAIL instead of WARN")
    ap.add_argument("--strict-typography", action="store_true", help="with --plugin-root: font-weight >400/bold or <12px font-size in product CSS FAIL instead of WARN")
    ap.add_argument("--strict", action="store_true", help="with --plugin-root: enable --strict-colors, --strict-spacing, and --strict-typography")
    ap.add_argument("--check-surfaces", action="store_true", help="with --plugin-root: also run S1-S10 WordPress host-surface checks (HOST-SURFACES-STD-2026-24)")
    args = ap.parse_args()

    if args.prototype_dir:
        pdir = Path(args.prototype_dir).resolve()
        p_findings, p_skip, n_html = lint_prototype_dir(pdir)
        if p_skip:
            return skip(p_skip)
        result = {
            "prototype_dir": str(pdir),
            "html": n_html,
            "findings": p_findings,
            "status": "FAIL" if p_findings else "PASS",
        }
        if args.json:
            print(json.dumps(result, ensure_ascii=False, indent=2))
        else:
            print(f"{result['status']} html={n_html} findings={len(p_findings)}")
            for item in p_findings:
                rule = f" [{item['rule']}]" if item.get("rule") else ""
                print(f"  {item['kind']}{rule} {item['file']}: {item['why']}")
        return 1 if p_findings else 0

    plugin_root: Path | None = None
    tier = ""
    tier_c_findings: list[dict] = []
    if args.plugin_root:
        plugin_root = Path(args.plugin_root).resolve()
        tier = (args.tier or load_tiers().get(plugin_root.name, "A")).upper()
        if tier in {"B", "D"} or (tier == "C" and not (plugin_root / "lib" / "wenpai-admin-ui").is_dir()):
            findings = lint_tier(plugin_root, tier)
            result = {
                "root": str(plugin_root),
                "tier": tier,
                "findings": findings,
                "status": "FAIL" if findings else "PASS",
            }
            if args.json:
                print(json.dumps(result, ensure_ascii=False, indent=2))
            else:
                print(f"{result['status']} tier={tier} findings={len(findings)}")
                for item in findings:
                    print(f"  {item['kind']} {item['file']}: {item['why']}")
            return 1 if findings else 0
        if tier == "C":
            tier_c_findings = lint_tier(plugin_root, "C")
        root = plugin_root / "lib" / "wenpai-admin-ui"
        if not root.is_dir():
            print(f"FAIL missing {root}")
            return 1
    elif args.root:
        root = Path(args.root).resolve()
    else:
        print("usage: --root <kit> or --plugin-root <plugin>", file=sys.stderr)
        return 2

    css_dir = root / "css"
    php_dir = root / "php"
    if not css_dir.is_dir() and not php_dir.is_dir():
        return skip("no css/ or php/ under --root")

    findings, n_css, n_php = lint_kit(root, vendored=plugin_root is not None)
    if not n_css and not n_php:
        return skip("0 css/php files")
    findings.extend(lint_v016_kit(root, vendored=plugin_root is not None))
    if plugin_root is None:
        findings.extend(lint_kit_self_copy(root))
    if tier_c_findings:
        findings.extend(tier_c_findings)

    scale, scale_src = spacing_scale(root)
    # Kit CSS is judged in the kit repo only. A vendored copy is a released
    # kit; its spacing debt is the kit's, not the plugin's (same as colors).
    spacing_status: str | None = None
    if plugin_root is None:
        kit_css = [f for f in sorted(css_dir.glob("*.css")) if f.name not in (TOKENS_CSS, WPCY_TOKENS_CSS, EMBED_CSS) and not f.name.startswith("wenpai-theme-")] if css_dir.is_dir() else []
        if not scale or not kit_css:
            spacing_status = "SKIP"
        else:
            spacing_findings = []
            for f in kit_css:
                rel = f.relative_to(root).as_posix()
                for line, prop, written, use in spacing_hits(f.read_text(errors="replace"), scale):
                    spacing_findings.append(_spacing_finding(rel, line, prop, written, use, "CSS"))
            findings.extend(spacing_findings)
            spacing_status = "FAIL" if spacing_findings else "PASS"

    proto_findings, proto_skip = lint_prototypes(root)
    findings.extend(proto_findings)
    proto_notes: list[str] = []
    if not proto_skip:
        inline_findings, proto_notes = lint_inline_styles(root, sorted(p for p in (root / "prototypes").rglob("*.html") if p.is_file()))
        proto_findings.extend(inline_findings)
        findings.extend(inline_findings)
        v16_proto = lint_v016_prototypes(root)
        proto_findings.extend(v16_proto)
        findings.extend(v16_proto)

    strict_spacing = args.strict or args.strict_spacing
    strict_colors = args.strict or args.strict_colors
    strict_typography = args.strict or args.strict_typography
    plugin_skip: str | None = None
    helper_findings: list[dict] = []
    spacing_product: list[dict] = []
    typography_product: list[dict] = []
    anti_clone_warns: list[dict] = []
    surface_findings: list[dict] = []
    if plugin_root is not None:
        page_findings, plugin_skip = lint_plugin_pages(plugin_root)
        findings.extend(page_findings)
        findings.extend(lint_copy(plugin_root))
        findings.extend(lint_plugin_vendor_floor(plugin_root))
        findings.extend(lint_plugin_rules(plugin_root))
        ac_hard, anti_clone_warns = lint_plugin_anti_clone(plugin_root)
        findings.extend(ac_hard)
        v16_hard, v16_warns = lint_v016_plugin(plugin_root)
        findings.extend(v16_hard)
        anti_clone_warns.extend(v16_warns)
        v18_hard, v18_warns = lint_v018_plugin(plugin_root)
        findings.extend(v18_hard)
        anti_clone_warns.extend(v18_warns)
        v19_hard, v19_warns = lint_v019_plugin(plugin_root, root)
        findings.extend(v19_hard)
        anti_clone_warns.extend(v19_warns)
        if args.check_surfaces:
            surface_findings = lint_plugin_surfaces(plugin_root)
            findings.extend(surface_findings)
        color_findings = lint_plugin_colors(plugin_root)
        helper_findings = lint_plugin_helpers(plugin_root)
        typography_product = lint_plugin_typography(plugin_root)
        if scale:
            spacing_product = lint_plugin_spacing(plugin_root, scale)
    else:
        color_findings = []

    if proto_skip:
        proto_status = "SKIP"
    elif proto_findings:
        proto_status = "FAIL"
    elif (root / "prototypes").is_dir():
        proto_status = "PASS"
    else:
        proto_status = "SKIP"

    if plugin_root is None:
        plugin_status = None
    elif plugin_skip:
        plugin_status = "SKIP"
    elif any(item.get("why") in PAGE_FAILS for item in findings) or any(item.get("kind") in {"RULE", "COPY", "ANTI-CLONE", "SURFACE"} for item in findings):
        plugin_status = "FAIL"
    else:
        plugin_status = "PASS"

    result = {
        "root": str(root),
        "tier": tier or None,
        "css": n_css,
        "php": n_php,
        "findings": findings,
        "status": "FAIL" if findings else "PASS",
        "prototypes": proto_status,
        "plugin_pages": plugin_status,
        "plugin_pages_skip": plugin_skip,
        "prototypes_skip": proto_skip,
        "product_colors": color_findings,
        "product_colors_level": ("FAIL" if strict_colors else "WARN") if plugin_root is not None else None,
        "spacing": spacing_status,
        "spacing_scale": scale_src or None,
        "product_spacing": spacing_product,
        "product_spacing_level": (("FAIL" if strict_spacing else "WARN") if scale else "SKIP") if plugin_root is not None else None,
        "product_typography": typography_product,
        "product_typography_level": ("FAIL" if strict_typography else "WARN") if plugin_root is not None else None,
        "anti_clone_warns": anti_clone_warns,
        "surface_findings": surface_findings if args.check_surfaces else None,
        "prototype_notes": proto_notes,
    }
    if args.json:
        print(json.dumps(result, ensure_ascii=False, indent=2))
    else:
        extra = f" prototypes={proto_status}"
        if spacing_status is not None:
            extra += f" spacing={spacing_status}"
        if plugin_status is not None:
            extra += f" plugin_pages={plugin_status}"
            if plugin_skip:
                extra += f" ({plugin_skip})"
        print(f"{result['status']} css={n_css} php={n_php} findings={len(findings)}{extra}")
        for item in findings:
            rule = f" [{item['rule']}]" if item.get("rule") else ""
            print(f"  {item['kind']}{rule} {item['file']}: {item['why']}")
        for note in proto_notes:
            print(f"NOTE {INLINE_RULE} {note}")
        if color_findings:
            level = "FAIL" if strict_colors else "WARN"
            print(f"{level} product colors: {len(color_findings)} raw color declaration(s) outside kit tokens")
            for item in color_findings:
                print(f"  {level} {item['file']}: {item['why']}: {item['needle']}")
        if plugin_root is not None and not scale:
            print(f"SKIP product spacing: no spacing scale in {root} (tokens/tokens.json or css/{TOKENS_CSS})")
        if spacing_product:
            level = "FAIL" if strict_spacing else "WARN"
            print(f"{level} product spacing: {len(spacing_product)} hand-written on-scale spacing value(s) [{SPACING_RULE}]")
            for item in spacing_product:
                print(f"  {level} [{SPACING_RULE}] {item['file']}: {item['why']}")
        if typography_product:
            level = "FAIL" if strict_typography else "WARN"
            print(f"{level} product typography: {len(typography_product)} font-weight/font-size violation(s) [{TYPOGRAPHY_RULE}]")
            for item in typography_product:
                print(f"  {level} [{TYPOGRAPHY_RULE}] {item['file']}: {item['why']}")
        if helper_findings:
            print(f"WARN hand-written helpers: {len(helper_findings)} (use Wenpai_Admin_UI; error in 0.4)")
            for item in helper_findings:
                print(f"  WARN {item['file']}: {item['why']}: {item['needle']}")
        if anti_clone_warns:
            for item in anti_clone_warns:
                print(f"WARN ANTI-CLONE [{item['rule']}] {item['file']}: {item['why']}")
    if strict_colors and color_findings:
        return 1
    if strict_spacing and spacing_product:
        return 1
    if strict_typography and typography_product:
        return 1
    return 1 if findings else 0


if __name__ == "__main__":
    sys.exit(main())
