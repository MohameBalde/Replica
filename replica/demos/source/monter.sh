#!/bin/bash
# monter.sh <vidéo> [dossier voix] : rend l'image en 4 parts, ajoute le son, puis alleger.sh sort le MP4 final.
set -e; cd "$(dirname "$0")"; v=$1; V=${2:-../voix/fin}; mkdir -p sortie final
python3 -c 'import soundfile' 2>/dev/null && PY=python3 || PY=../voix/w/bin/python; $PY son.py $v $V sortie/$v.wav
: > sortie/$v.txt; for i in 1 2 3 4; do node rendu.mjs $v sortie/$v-$i.mp4 $i/4 & echo "file '$v-$i.mp4'" >> sortie/$v.txt; done; wait
./alleger.sh $v
