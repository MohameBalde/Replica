#!/bin/bash
# monter.sh <vidéo> : rend l'image en 2 parts, ajoute le son, sort un MP4 vertical pour WhatsApp et TikTok.
set -e; cd "$(dirname "$0")"; v=$1; V=${2:-../voix/fin}; mkdir -p sortie
../voix/w/bin/python son.py $v $V sortie/$v.wav
node rendu.mjs $v sortie/$v-1.mp4 1/2 & node rendu.mjs $v sortie/$v-2.mp4 2/2 & wait
printf "file '$v-1.mp4'\nfile '$v-2.mp4'\n" > sortie/$v.txt
ffmpeg -y -loglevel error -f concat -safe 0 -i sortie/$v.txt -i sortie/$v.wav -c:v libx264 -preset slow -crf 21 -maxrate 3M -bufsize 6M -profile:v high -pix_fmt yuv420p -af loudnorm=I=-15:TP=-1.2:LRA=9 -ar 48000 -c:a aac -b:a 160k -shortest -movflags +faststart sortie/wanllan-$v.mp4
ffprobe -v error -show_entries format=duration,size -of csv=p=0 sortie/wanllan-$v.mp4
