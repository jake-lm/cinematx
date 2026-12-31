#!/bin/sh
# Quick proofs of the slides named, on one sheet: proof.sh out.png 1 4 6
cd "$(dirname "$0")" || exit 1; out=$1; shift; d=$(mktemp -d); i=0
for n in "$@"; do i=$((i+1)); node shoot.mjs "$n" "$d/$i.png" "${SAMPLES:-45}" "${SCALE:-0.6}" 55 & [ $((i % 2)) = 0 ] && wait; done; wait
c=2; [ $i = 3 ] && c=3; [ $i = 1 ] && c=1; ffmpeg -loglevel error -y -i "$d/%d.png" -vf "scale=800:-1,tile=${c}x$(((i + c - 1) / c)):padding=8" -frames:v 1 "$out"
