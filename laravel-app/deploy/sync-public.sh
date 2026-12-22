#!/bin/bash
# FF ARENA — copy public assets from the project to the domain folder (split layout).
# Run after every update:   bash ~/ff_arena/deploy/sync-public.sh
# Never touches index.php (the split front controller) or uploads/ (team logos).
set -euo pipefail
PROJECT="$(cd "$(dirname "$0")/.." && pwd)"
MARKER="$PROJECT/.public_path"
[ -f "$MARKER" ] || { echo "Missing $MARKER (one line: absolute path of the domain folder)."; exit 1; }
PUBLIC="$(head -n1 "$MARKER" | tr -d '[:space:]')"
[ -d "$PUBLIC" ] || { echo "Public folder $PUBLIC does not exist."; exit 1; }
[ "$PUBLIC" != "$PROJECT/public" ] || { echo "Public folder is the project's own public/ — nothing to sync."; exit 0; }

rm -rf "$PUBLIC/build.new"
cp -a "$PROJECT/public/build" "$PUBLIC/build.new"
rm -rf "$PUBLIC/build.old"; [ -d "$PUBLIC/build" ] && mv "$PUBLIC/build" "$PUBLIC/build.old"
mv "$PUBLIC/build.new" "$PUBLIC/build"
rm -rf "$PUBLIC/build.old"
rm -rf "$PUBLIC/icons"; cp -a "$PROJECT/public/icons" "$PUBLIC/icons"
for f in .htaccess sw.js manifest.webmanifest offline.html favicon.png robots.txt; do
  [ -f "$PROJECT/public/$f" ] && cp -a "$PROJECT/public/$f" "$PUBLIC/$f"
done
mkdir -p "$PUBLIC/uploads/logos"
echo "Public assets synced to $PUBLIC"
