#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
cp "$root/js/dynamicfields.js" "$root/public/js/dynamicfields.js"
cp "$root/js/dynamicfields_glpi11.js" "$root/public/js/dynamicfields_glpi11.js"
cp "$root/css/dynamicfields.css" "$root/public/css/dynamicfields.css"
echo "Assets sincronizados em public/."
