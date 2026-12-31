#!/bin/sh
# Saves each slide as a PNG beside this file. Needs the local site running on 8080.
cd "$(dirname "$0")" || exit 1
for n in 1 2 3 4 5 6 7; do
  "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome" --headless=new --user-data-dir="${TMPDIR:-/tmp}/ctx-slides" --hide-scrollbars \
    --force-device-scale-factor=1 --window-size=1080,1350 --virtual-time-budget=6000 --screenshot="$PWD/0$n.png" "http://localhost:8080/brand/posts/who-we-are/slides.php?n=$n" 2>/dev/null
done
