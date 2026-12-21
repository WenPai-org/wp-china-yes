"""v0.16.0 lint gates: Cravatar fallback asset, zero-HTTP trait guard, billing copy hygiene, internal-tier leak, and EcoServiceGuard subset validation."""
from __future__ import annotations

import re
from html.parser import HTMLParser
from pathlib import Path

CANONICAL_ECO_SERVICE_IDS = frozenset(
    {
        "wenpai_license",
        "wpbridge_updates",
        "wordyeah_edge_sync",
        "deerlogin_sso",
        "wenpai_wallet",
        "wenpai_data_antispam",
        "huiyu_image_audit",
        "motusnap_visual",
        "feimail_transactional",
        "wpmind_ai_gateway",
        "wpsss_storage",
        "cybercdn_edge",
        "admincdn_assets",
        "windfonts_cloud",
        "motucloud_media",
        "wpcy_icp_compliance",
        "wenpai_shortlink",
        "cocobook_kb_mcp",
        "cravatar_media",
        "chatwoot_support",
        "telemetry_bugsink",
    }
)

MEDIA_PLUGIN_HINTS = ("photo", "image", "avatar", "media", "gallery", "motu", "wpphoto", "wpavatar")

_OUTBOUND_HTTP_RE = re.compile(r"\b(?:curl_init|wp_remote_get|wp_remote_post|wp_remote_request)\s*\(")
_PROMO_BILLING_RE = re.compile(r"(?:0\s*积分|首次免费|限时免费|省\s*\d+\s*积分)")
_INTERNAL_TIER_RE = re.compile(r"\b(?:Tier\s+[0-3]|cloud_moat|cloud_byo|agent_only|L[0-3](?!\s*Fail-Open))\b")
_ECO_CALL_RE = re.compile(
    r"(?:new\s+(?:\\?WenPai\\PluginCore\\Ecosystem\\)?EcoServiceGuard\s*\([^;]{0,600}|ecosystem_services_panel(?:_html)?\s*\([^;]{0,1200})",
    re.S,
)
_QUOTED_ID_RE = re.compile(r"['\"]([a-z][a-z0-9_]{2,40})['\"]")
_SKIP_DIRS = {"lib", "vendor", "node_modules", "tests", ".git", "dist", "build"}
_WALLET_FILE_TOKENS = ("wallet", "billing", "pricing")


class _VisibleTextCollector(HTMLParser):
    """Extract visible text chunks outside <script>, <style>, and comments."""

    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self._skip_depth = 0
        self.chunks: list[tuple[int, str]] = []

    def handle_starttag(self, tag: str, attrs: list) -> None:
        if tag.lower() in {"script", "style"}:
            self._skip_depth += 1

    def handle_endtag(self, tag: str) -> None:
        if tag.lower() in {"script", "style"} and self._skip_depth > 0:
            self._skip_depth -= 1

    def handle_data(self, data: str) -> None:
        if self._skip_depth == 0 and data.strip():
            self.chunks.append((self.getpos()[0], data))


def _ver_tuple(raw: str) -> tuple[int, ...]:
    nums = [int(p) for p in re.findall(r"\d+", raw.split("-", 1)[0])]
    return tuple(nums) if nums else (0,)


def lint_v016_kit(root: Path, vendored: bool = False) -> list[dict]:
    """Run v0.16.0 kit-level rules (cravatar-fallback-asset & v016-trait-guard)."""
    findings: list[dict] = []

    # 1. cravatar-fallback-asset: enforce on kit repo and vendored kits >= 0.16.0 (or any copy with assets/).
    ver_file = root / "VERSION"
    ver_ok = ver_file.is_file() and _ver_tuple(ver_file.read_text(errors="replace").strip()) >= (0, 16, 0)
    assets_dir = root / "assets"
    if (not vendored and (ver_file.is_file() or assets_dir.is_dir())) or ver_ok or assets_dir.is_dir():
        webp = assets_dir / "cravatar-mp.webp"
        svg = assets_dir / "cravatar-mp.svg"
        if svg.is_file():
            findings.append(
                {
                    "file": str(svg),
                    "kind": "ASSET",
                    "rule": "cravatar-fallback-asset",
                    "why": "hand-drawn cravatar-mp.svg is forbidden; ship official assets/cravatar-mp.webp",
                }
            )
        if not webp.is_file():
            findings.append(
                {
                    "file": str(webp),
                    "kind": "ASSET",
                    "rule": "cravatar-fallback-asset",
                    "why": "missing required bundled asset assets/cravatar-mp.webp",
                }
            )
        else:
            raw = webp.read_bytes()
            if len(raw) == 0 or len(raw) > 4096:
                findings.append(
                    {
                        "file": str(webp),
                        "kind": "ASSET",
                        "rule": "cravatar-fallback-asset",
                        "why": f"assets/cravatar-mp.webp exceeds 4096-byte budget ({len(raw)} bytes)",
                    }
                )
            elif raw[:4] != b"RIFF" or raw[8:12] != b"WEBP":
                findings.append(
                    {
                        "file": str(webp),
                        "kind": "ASSET",
                        "rule": "cravatar-fallback-asset",
                        "why": "assets/cravatar-mp.webp does not have a valid RIFF....WEBP header",
                    }
                )

    # 2. v016-trait-guard: zero outbound HTTP inside php/traits/trait-wenpai-admin-ui-*.php.
    traits_dir = root / "php" / "traits"
    if traits_dir.is_dir():
        for path in sorted(traits_dir.glob("trait-wenpai-admin-ui-*.php")):
            text = path.read_text(errors="replace")
            for idx, line in enumerate(text.splitlines(), 1):
                stripped = line.lstrip()
                if stripped.startswith(("*", "//", "/*")):
                    continue
                if _OUTBOUND_HTTP_RE.search(line):
                    findings.append(
                        {
                            "file": f"{path.relative_to(root).as_posix()}:{idx}",
                            "kind": "PHP",
                            "rule": "v016-trait-guard",
                            "why": "UI render trait must never perform outbound HTTP calls",
                        }
                    )

    return findings


def lint_v016_prototypes(root: Path) -> list[dict]:
    """Scan prototype HTML visible text for internal tier/mode leaks (internal-tier-leak)."""
    proto = root / "prototypes"
    if not proto.is_dir():
        return []
    findings: list[dict] = []
    for path in sorted(p for p in proto.rglob("*.html") if p.is_file()):
        parser = _VisibleTextCollector()
        parser.feed(path.read_text(errors="replace"))
        parser.close()
        rel = path.relative_to(root).as_posix()
        for line_no, text in parser.chunks:
            m = _INTERNAL_TIER_RE.search(text)
            if m:
                findings.append(
                    {
                        "file": f"{rel}:{line_no}",
                        "kind": "COPY",
                        "rule": "internal-tier-leak",
                        "why": f"internal code '{m.group(0)}' leaked into visible prototype copy",
                        "needle": m.group(0),
                    }
                )
                break
    return findings


def lint_v016_plugin(plugin_root: Path) -> tuple[list[dict], list[dict]]:
    """Run v0.16.0 plugin-level rules: billing-copy-hygiene, internal-tier-leak, eco-declared-subset."""
    hard: list[dict] = []
    warns: list[dict] = []
    slug = plugin_root.name.lower()
    is_media_plugin = any(hint in slug for hint in MEDIA_PLUGIN_HINTS)

    for path in sorted(plugin_root.rglob("*")):
        if not path.is_file() or path.suffix.lower() not in {".php", ".html", ".js"}:
            continue
        rel_parts = path.relative_to(plugin_root).parts
        if any(part in _SKIP_DIRS for part in rel_parts):
            continue
        rel = path.relative_to(plugin_root).as_posix()
        lower_name = path.name.lower()
        text = path.read_text(errors="replace")

        # billing-copy-hygiene (exclude dedicated wallet/billing/pricing files)
        if not any(tok in lower_name for tok in _WALLET_FILE_TOKENS):
            for idx, line in enumerate(text.splitlines(), 1):
                m = _PROMO_BILLING_RE.search(line)
                if m:
                    hard.append(
                        {
                            "file": f"{rel}:{idx}",
                            "kind": "COPY",
                            "rule": "billing-copy-hygiene",
                            "why": f"promotional credit label '{m.group(0)}' in non-wallet UI file",
                            "needle": m.group(0),
                        }
                    )

        # internal-tier-leak in template/view files
        if path.suffix.lower() in {".php", ".html"} and any(d in rel for d in ("templates/", "views/", "admin/")):
            for idx, line in enumerate(text.splitlines(), 1):
                if line.lstrip().startswith(("*", "//", "/*")):
                    continue
                for qm in re.finditer(r"['\"]([^'\"]{2,160})['\"]", line):
                    val = qm.group(1)
                    if not re.search(r"[\u4e00-\u9fff]", val):
                        continue
                    tm = _INTERNAL_TIER_RE.search(val)
                    if tm:
                        hard.append(
                            {
                                "file": f"{rel}:{idx}",
                                "kind": "COPY",
                                "rule": "internal-tier-leak",
                                "why": f"internal code '{tm.group(0)}' leaked into user-facing copy",
                                "needle": tm.group(0),
                            }
                        )

        # eco-declared-subset
        if path.suffix.lower() == ".php" and ("EcoServiceGuard" in text or "ecosystem_services_panel" in text):
            for cm in _ECO_CALL_RE.finditer(text):
                chunk = cm.group(0)
                line_no = text.count("\n", 0, cm.start()) + 1
                for sm in re.finditer(r"['\"]id['\"]\s*=>\s*['\"]([a-z0-9_]+)['\"]", chunk):
                    sid = sm.group(1)
                    if sid not in CANONICAL_ECO_SERVICE_IDS:
                        hard.append(
                            {
                                "file": f"{rel}:{line_no}",
                                "kind": "ANTI-CLONE",
                                "rule": "eco-declared-subset",
                                "why": f"unknown ecosystem service id '{sid}' (not in canonical 21-service dictionary)",
                                "needle": sid,
                            }
                        )
                    elif sid == "huiyu_image_audit" and not is_media_plugin:
                        warns.append(
                            {
                                "file": f"{rel}:{line_no}",
                                "kind": "ANTI-CLONE",
                                "rule": "eco-declared-subset",
                                "why": "non-media plugin declared 'huiyu_image_audit'; verify image audit is genuinely used",
                                "needle": sid,
                            }
                        )

    return hard, warns
