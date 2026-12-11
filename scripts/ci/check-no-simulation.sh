#!/usr/bin/env bash
# Definition of done (D-046): runtime code must not contain mock, simulated or fake behaviour.
# Searches runtime source in /web and /api for the words mock, simulate and fake. Allowed:
#   - tests (*.test.ts, api/tests), which must use fakes
#   - web/lib/mock/**, the sample-data backend; it is never bundled in live builds, which
#     scripts/check-live-bundle.mjs proves on every CI run
#   - web/lib/api.ts, the one switch that selects that backend (NEXT_PUBLIC_DATA_MODE=mock)
#   - api/database/factories/**, model factories used only by tests and staging seeders
#   - Laravel's `faker_locale` setting in api/config/app.php
set -euo pipefail
cd "$(dirname "$0")/../.."

paths=()
for p in web/app web/components web/lib api/app api/bootstrap api/config api/routes api/database; do
  [ -e "$p" ] && paths+=("$p")
done

hits=$(grep -rniE 'mock|simulat|fake' "${paths[@]}" \
  --include='*.ts' --include='*.tsx' --include='*.php' --include='*.mjs' \
  | grep -vE '^web/lib/mock/' \
  | grep -vE '\.test\.tsx?:' \
  | grep -vE '^web/lib/api\.ts:' \
  | grep -vE '^api/database/factories/' \
  | grep -vE "^api/config/app\.php:[0-9]+:.*'faker_locale'" \
  || true)

if [ -n "$hits" ]; then
  echo "Runtime code mentions mock/simulate/fake (D-046):"
  echo "$hits"
  exit 1
fi
echo "No mock, simulated or fake behaviour in runtime code."
