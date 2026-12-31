#!/bin/bash
# alleger.sh <vidéo> : version finale, moins de 16 Mo pour WhatsApp.
cd "$(dirname "$0")"; v=$1; ffmpeg -y -loglevel error -f concat -safe 0 -i sortie/$v.txt -i sortie/$v.wav -c:v libx264 -preset medium -crf 23 -maxrate 1550k -bufsize 4M -profile:v high -pix_fmt yuv420p -af loudnorm=I=-15:TP=-1.2:LRA=9 -ar 48000 -c:a aac -b:a 128k -shortest -movflags +faststart final/wanllan-$v.mp4
echo "$v $(stat -c %s final/wanllan-$v.mp4 | awk '{printf "%.1f Mo",$1/1e6}') $(ffmpeg -hide_banner -i final/wanllan-$v.mp4 -af ebur128=peak=true -vn -f null - 2>&1 | grep -E '^ +(I|Peak):' | tr -s ' \n' ' ')"
