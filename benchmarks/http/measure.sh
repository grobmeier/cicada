#!/bin/sh
set -eu
cd "$(dirname "$0")"
mkdir -p runs
for i in 1 2 3; do
    sh run.sh "$i" > "runs/$i.tmp"
    mv "runs/$i.tmp" "runs/$i.json"
done
python3 analyse.py
