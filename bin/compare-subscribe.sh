#!/usr/bin/env bash
# Compare subscribe output between main site and this service.
# Usage: ./bin/compare-subscribe.sh <token> [main_base_url] [svc_base_url]
set -euo pipefail
TOKEN="${1:?token required}"
MAIN="${2:-http://127.0.0.1:7001}"
SVC="${3:-http://127.0.0.1:7002}"
UA="${UA:-clash}"

PATH_JSON=$(curl -fsS "$SVC/_health")
SUB_PATH=$(php -r '$j=json_decode(stream_get_contents(STDIN), true); $p=$j["subscribe_path"]??""; if($p===""){fwrite(STDERR,"subscribe_path empty in DB\n"); exit(1);} echo $p;' <<<"$PATH_JSON")

echo "Using path=/$SUB_PATH/{token} UA=$UA"
echo "--- main ---"
curl -fsS -A "$UA" "$MAIN/$SUB_PATH/$TOKEN" | wc -c
echo "--- service ---"
curl -fsS -A "$UA" "$SVC/$SUB_PATH/$TOKEN" | wc -c
echo "Done (compare byte sizes / diff manually if needed)."
