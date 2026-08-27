#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
SVC="$ROOT/subscribe-service"

cp "$ROOT"/app/Protocols/*.php "$SVC"/app/Protocols/
cp "$ROOT"/app/Support/AbstractProtocol.php "$SVC"/app/Support/
cp "$ROOT"/app/Support/ProtocolManager.php "$SVC"/app/Support/
cp "$ROOT"/app/Utils/Helper.php "$SVC"/app/Utils/
cp "$ROOT"/app/Utils/CacheKey.php "$SVC"/app/Utils/
cp "$ROOT"/app/Utils/Dict.php "$SVC"/app/Utils/
cp "$ROOT"/app/Models/Server.php "$SVC"/app/Models/
cp "$ROOT"/app/Models/Plan.php "$SVC"/app/Models/
# re-strip HasFactory if present
if grep -q HasFactory "$SVC/app/Models/Plan.php"; then
  sed -i.bak '/HasFactory/d' "$SVC/app/Models/Plan.php" && rm -f "$SVC/app/Models/Plan.php.bak"
fi
cp "$ROOT"/resources/rules/default.clash.yaml "$SVC"/resources/rules/
cp "$ROOT"/resources/rules/default.sing-box.json "$SVC"/resources/rules/
cp "$ROOT"/resources/rules/default.surge.conf "$SVC"/resources/rules/
cp "$ROOT"/resources/rules/default.surfboard.conf "$SVC"/resources/rules/

echo "Synced protocols/rules from main Xboard into subscribe-service."
