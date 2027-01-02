#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

cmd="${1:-verify-all}"

verify_vendor_manifest() {
  if [ -f lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256 ]; then
    if command -v sha256sum >/dev/null 2>&1; then
      (cd lib/wenpai-admin-ui && grep -v '^#' VENDOR_MANIFEST.sha256 | sha256sum -c - >/dev/null)
    else
      (cd lib/wenpai-admin-ui && grep -v '^#' VENDOR_MANIFEST.sha256 | shasum -a 256 -c - >/dev/null)
    fi
  fi
}

run_lint() {
  find . \( -path ./vendor -o -path ./node_modules -o -path ./.git -o -path ./dist -o -path ./build -o -path ./.plugin-check-pkg \) -prune -o -name '*.php' -print0 | xargs -0 -n1 -P 8 php -l >/dev/null
  if command -v node >/dev/null 2>&1 && [ -f assets/js/wpcy-admin.js ]; then
    node --check assets/js/wpcy-admin.js
  fi
  if [ -f prototypes/wpcy/build.php ]; then
    php prototypes/wpcy/build.php --check >/dev/null
  fi
  verify_vendor_manifest
  if [ -x vendor/bin/phpcs ]; then
    composer lint
  fi
  if [ -x vendor/bin/phpstan ]; then
    composer analyse
  fi
  echo "LINT PASS (wp-china-yes)"
}

run_test() {
  php tests/unit-autoload-fallback.php
  php tests/unit-self-updater.php
  php tests/unit-slow-resource-ruleset.php
  if [ -f tests/unit-golden-template-v0162.php ]; then
    php tests/unit-golden-template-v0162.php
  fi
  if [ -x vendor/bin/phpunit ]; then
    composer test:unit
  fi
  echo "TEST PASS (wp-china-yes)"
}

run_package() {
  local tmp_dir pkg_dir zip_out
  tmp_dir="$(mktemp -d)"
  trap 'rm -rf "$tmp_dir"' RETURN
  if [ "${GATE_FULL_RELEASE:-0}" = "1" ]; then
    ARTIFACT_DIR="$tmp_dir" bash scripts/build-release.sh >/dev/null
    unzip -tq "$tmp_dir"/wp-china-yes-*.zip >/dev/null
  else
    pkg_dir="$tmp_dir/wp-china-yes"
    zip_out="$tmp_dir/wp-china-yes-4.0.0.zip"
    mkdir -p "$pkg_dir"
    rsync -a "$ROOT/" "$pkg_dir/" \
      --exclude '.git' \
      --exclude '.gitignore' \
      --exclude '.github/' \
      --exclude '.tushuo/' \
      --exclude '.wordpress-org/' \
      --exclude '.distignore' \
      --exclude '.wp-env.json' \
      --exclude 'dist/' \
      --exclude 'build/' \
      --exclude 'tests/' \
      --exclude 'scripts/' \
      --exclude 'docs/' \
      --exclude 'prototypes/' \
      --exclude 'AGENTS.md' \
      --exclude 'ARCHITECTURE.md' \
      --exclude 'DESIGN.md' \
      --exclude 'SECURITY.md' \
      --exclude 'wenpai-plugin.json' \
      --exclude 'vendor/' \
      --exclude 'node_modules/' \
      --exclude 'src/Admin/app/' \
      --exclude 'webpack.config.js' \
      --exclude '.eslintrc.js' \
      --exclude '.eslintignore' \
      --exclude '.prettierrc.js' \
      --exclude '.prettierignore' \
      --exclude '.stylelintrc.json' \
      --exclude '.stylelintignore' \
      --exclude '.editorconfig' \
      --exclude '.nvmrc' \
      --exclude 'phpcs.xml.dist' \
      --exclude 'phpstan.neon.dist' \
      --exclude 'phpunit.xml.dist' \
      --exclude 'composer.json' \
      --exclude 'composer.lock' \
      --exclude 'package.json' \
      --exclude 'package-lock.json' \
      --exclude '.gitkeep'
    (cd "$tmp_dir" && zip -qr "$zip_out" wp-china-yes)
    unzip -tq "$zip_out" >/dev/null
  fi
  echo "PACKAGE PASS (wp-china-yes)"
}

case "$cmd" in
  lint) run_lint ;;
  test) run_test ;;
  package) run_package ;;
  verify-all) run_lint && run_test && run_package ;;
  *) echo "Usage: $0 {lint|test|package|verify-all}" >&2; exit 2 ;;
esac
