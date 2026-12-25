{{--
    同期の開始待ち・実行中の間だけ、api.sync.status を定期的に読み、id="sync-state" の表示を更新する。
    終わったら、結果を表示するため画面を読み込み直す（D-01-05。画面のパネル・声の会話中は、終わるまで待つ。D-59）。受け取る値：$syncStatus
    ・画面を開いたときに開始待ち・実行中なら、すぐに読み始める
    ・開いた後に同期が始まったときは、ironman のトップページの 10秒ごとの読み直し（api.reactor.status の sync。js/script.js が
      blogos:reactor-status で知らせる）で気づいて読み始める（AI の稼働状況の同期と同じ時に切り替える。D-210-02）
--}}
<script>
    // 開始待ち・実行中の間だけ状態を読み、終わったら結果を表示するため読み込み直す
    (function () {
        const stateElement = document.getElementById('sync-state');
        if (!stateElement) {
            return;
        }
        const labels = { queued: '同期の開始を待っています…', running: '同期を実行中です…' };
        let polling = false;

        const poll = async function () {
            try {
                const response = await fetch(@json(route('api.sync.status')), { headers: { 'Accept': 'application/json' } });
                if (response.ok) {
                    const status = await response.json();
                    if (status.state === 'idle') {
                        // 画面のパネルを開いている間・声の会話中は、終わるまで読み込み直しを待つ（D-59）
                        if (window.BlogOS && window.BlogOS.reloadWhenIdle) {
                            stateElement.innerHTML = '<strong>同期が終わりました。</strong>';
                            window.BlogOS.reloadWhenIdle();
                        } else {
                            window.location.reload();
                        }
                        return;
                    }
                    stateElement.innerHTML = '<strong>' + labels[status.state] + '</strong>';
                }
            } catch (e) {
                // 通信の失敗は、次の読み込みで再度試す
            }
            setTimeout(poll, 5000);
        };

        const begin = function (state) {
            if (polling || !labels[state]) {
                return;
            }
            polling = true;
            stateElement.innerHTML = '<strong>' + labels[state] + '</strong>';
            setTimeout(poll, 5000);
        };

        if (@json($syncStatus['state']) !== 'idle') {
            polling = true;
            setTimeout(poll, 5000);
        }
        document.addEventListener('blogos:reactor-status', (event) => begin(event.detail && event.detail.sync));
    })();
</script>
