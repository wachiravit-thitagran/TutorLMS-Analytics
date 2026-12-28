#!/usr/bin/env bash
# Rebuild assets/dist from assets/src. CI fails when the committed dist differs from this output.
set -euo pipefail
cd "$(dirname "$0")/.."
npx --yes esbuild@0.25.0 assets/src/dashboard.js --minify --outfile=assets/dist/dashboard.js
npx --yes esbuild@0.25.0 assets/src/dashboard.css --minify --outfile=assets/dist/dashboard.css
