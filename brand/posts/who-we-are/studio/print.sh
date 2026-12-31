#!/bin/sh
# The finished slides, a minute or two each: print.sh [slide numbers]. Needs the local site on 8080.
cd "$(dirname "$0")" || exit 1
for n in ${*:-1 2 3 4 5 6 7}; do node shoot.mjs "$n" "../0$n.png" "${SAMPLES:-75}" 1 400 2; done
