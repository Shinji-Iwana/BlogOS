#!/bin/sh
# AI の処理（XServer のサーバーパネルの Cron から毎分起動する。BLOGOS_DEPLOYMENT.md 5章。D-164-01）。
#
# AI の API 実行（単発・まとめて実行・画像の生成）は、Queue「ai」に入る。これを2本で同時に処理する。
# Cron には、次の2つを登録する（数字が、何本目か）。
#   /bin/sh <BlogOS のフォルダ>/scripts/xserver/queue-worker-ai.sh 1
#   /bin/sh <BlogOS のフォルダ>/scripts/xserver/queue-worker-ai.sh 2
#
# ・flock：1本目・2本目それぞれ、同時に1つだけ動かす（すでに動いていれば何もしない）。2本は同じ Queue から、空いている方が次の処理を取る
# ・同期・Google・定期実行・PageSpeed は、queue-worker.sh（Queue「default」「pagespeed」）が処理する。AI が混んでいても、同期は待たない
# ・--stop-when-empty：たまった処理を片付けたら終わる。--max-time：1つの起動が処理を続ける上限の秒数

LANE=${1:-1}
case "$LANE" in
    1|2) ;;
    *) echo "usage: queue-worker-ai.sh 1|2" >&2; exit 1 ;;
esac

BLOGOS_DIR=$(cd "$(dirname "$0")/../.." && pwd)

exec /usr/bin/flock -n "$BLOGOS_DIR/storage/framework/queue-worker-ai-$LANE.lock" \
    /usr/bin/php8.4 "$BLOGOS_DIR/artisan" queue:work --queue=ai --stop-when-empty --max-time=3300 \
    >> /dev/null 2>&1
