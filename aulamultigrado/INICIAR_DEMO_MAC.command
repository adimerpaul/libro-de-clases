#!/bin/bash
cd "$(dirname "$0")"
PORT=8093
python3 -m http.server $PORT >/tmp/ecosistema43.log 2>&1 &
sleep 1
open "http://localhost:$PORT"
wait
