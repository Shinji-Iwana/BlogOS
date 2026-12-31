# BlogOS 設計決定記録

**バージョン:** 1.0.0
**最終更新日:** 2026-09-26（項目13〜17を追加）

---

## 1. 本書の目的

本書は、BlogOSの設計に関する決定事項を、決定日・内容・理由・影響範囲とともに記録する。

設計書（REQUIREMENTS / ARCHITECTURE / DATABASE / WORDPRESS_API / DEVELOPMENT_RULES / 品質基準）は「現在の正しい設計」を定義する。
本書は「その設計がいつ・なぜそう決まったか」を記録する。

* 設計書と本書が食い違う場合は、設計書の反映漏れとして扱い、本書の決定日以降の内容を確認したうえで設計書を修正する。
* 決定を変更する場合は、既存の記録を書き換えず、新しい決定として追記し、旧決定に「→ D-xx-xx により変更」と記す。
* 現在の実装状況は本書ではなく `BLOGOS_CURRENT_STATUS.md` に記録する。

### 記録の経緯

2026-09-23、設計書6ファイルとCLAUDE.mdを監査し、矛盾・不足・重複・曖昧さを12項目に整理した。
各項目について選択肢を比較し、利用者（BlogOS所有者）が決定した内容を本書に記録する。

### 節番号について

項目1〜12の各決定の「影響」に書いた節番号（例：REQUIREMENTS §12-7）は、**監査時点（2026-09-23、改訂前）の各文書の節番号**である。改訂後の文書では、節番号が変わっている場合がある。項目13以降は、**改訂後（v2.0.0以降）の節番号**である（D-15-12）。

### ID の付け方

`D-<項目番号>-<連番>`（例：D-01-03 は項目1の3番目の決定）

---

## 2. 決定一覧

### 項目1：参照元・正本・下書き・競合

**D-01-01 「情報源」の用語を分割する**
* 決定：「情報源」を次の2つに分けて定義する。
  * **参照元**：画面表示・検索・分析・AI入力が読むデータの場所。常にBlogOS DB。
  * **正本**：データが食い違ったときに正とする側。データ種別ごとに定める（D-01-02）。
* 理由：CLAUDE.md §37「BlogOS DBを情報源とする原則」とWORDPRESS_API §67「WordPressを情報源とする原則」が別の意味で同じ語を使い、正反対に読めたため。
* 影響：CLAUDE.md、ARCHITECTURE、WORDPRESS_API、DEVELOPMENT_RULES

**D-01-02 データ種別ごとの正本**
* 決定：

| データ | 正本 | BlogOS DBの位置付け |
| --- | --- | --- |
| WordPress由来（投稿・固定ページ・カテゴリ・タグ・ユーザー・メディア・設定・カスタム投稿タイプ等） | WordPress | 最後に同期・反映した時点の写し |
| 反映前の編集案・新規記事 | BlogOS | 正本。WordPressへの反映成功後、正本はWordPressへ移る |
| BlogOS独自データ（評価・AI出力・管理情報・履歴・同期記録） | BlogOS | 正本 |
| Google由来の指標 | Google | 取得時点の写し（取得期間を記録） |

* 理由：反映前チェックと反映後のDB更新、毎日の同期によってDBとWordPressの差は最小化できるが、WordPress管理画面での直接編集など、BlogOSを経由しない変更は起こりうるため。
* 影響：ARCHITECTURE、DATABASE

**D-01-03 毎日の同期と手動同期**
* 決定：WordPressとの同期（APIで取得 → DBとの差分チェック）を毎日1回自動実行する。画面に「今すぐ同期」ボタンを設ける。
* 理由：BlogOSを経由しない変更を定期的に検出するため。
* 影響：REQUIREMENTS §8-2・§12-4・§12-5、ARCHITECTURE、WORDPRESS_API

**D-01-04 同期で差分を検出したときの扱い**
* 決定：
  * 対象レコードに作業中の編集案が**ない**場合：WordPressの値でDBを更新し、履歴を記録し、通知する。
  * 編集案が**ある**場合：「競合」として通知し、人間が判断する。DBは自動更新しない。
* 理由：通常の変更は手間なく取り込み、BlogOS側の作業と衝突する場面だけ人が判断できるようにするため。
* 影響：ARCHITECTURE、DATABASE、WORDPRESS_API

**D-01-05 ログイン時・ダッシュボードの通知**
* 決定：ログイン時やダッシュボードでは、直近の同期結果と未解決の差分・競合を**DBから読んで**表示する。ログインのたびにWordPress APIは呼ばない。
* 理由：ブログ数×API数の通信でログインが遅くなることを避け、APIを呼ぶ場面を限定する（D-01-10）ため。
* 影響：REQUIREMENTS、ARCHITECTURE

**D-01-06 反映前の編集案を別テーブルで管理する**
* 決定：BlogOS上の編集案（AIの案・人の修正・新規記事）は、WordPress由来のテーブルとは別の編集案テーブルで管理する。編集案は外部に渡す識別子として `uuid` を持つ。
* 理由：`posts` 等を直接書き換えると、同期で上書きされる、差分検出が成り立たない、未反映の変更が履歴に混ざる、という問題が起きるため。
* 影響：DATABASE（DATABASE §3 の `article_revisions` を含めて整理）

**D-01-07 新規記事の扱い**
* 決定：WordPress未作成の記事は、反映に成功するまで編集案テーブルだけで管理する。反映成功後、WordPressの返却値から `posts`（または `pages`）の行を作る。`posts.wordpress_id` は常に必須とする。
* 影響：DATABASE §6-4

**D-01-08 反映直前の競合チェック**
* 決定：編集案には、編集の起点となったWordPressの `modified_gmt`（基準バージョン）を記録する。WordPressへ反映する直前に最新の `modified_gmt` を取得して比較し、異なれば反映を中止して差分を人に示す。自動マージは行わない。
* 理由：WordPress側の変更を上書きしてデータを失うことを防ぐため。AI処理中に元記事が変更された場合も同じ仕組みで検知できる。
* 影響：WORDPRESS_API、DEVELOPMENT_RULES §315〜§318

**D-01-09 反映後のDB更新と反映記録**
* 決定：
  * WordPressへの反映に成功したら、必ずWordPressの返却値でDBを更新し、履歴を記録する（「必要に応じて」ではない）。
  * 反映操作ごとに反映記録（`wordpress_push_operations`）を先に作成し、状態を `pending` → `sent` → `wp_succeeded` → `completed`（または `failed` / `unknown`）の順に進める。WordPressの応答（`wordpress_id`、`modified_gmt`）は受信直後に最優先で保存する。
  * `sent` / `unknown` / `wp_succeeded` の反映記録がある編集案は、再反映できないようにロックする。
  * `wp_succeeded` のまま止まった反映は、保存したWordPress IDで再取得してDB更新だけをやり直す（毎日の同期の最初に回復処理を行う）。
  * `unknown` は人が確認する。
* 理由：WordPress更新成功後にDB更新が失敗した場合、または通信のタイムアウトで結果が分からない場合に、二重作成や上書きを防ぎ、回復できるようにするため。
* 影響：ARCHITECTURE §20-3、DATABASE、WORDPRESS_API §66、DEVELOPMENT_RULES §245

**D-01-10 WordPress APIを直接呼んでよい場面**
* 決定：次の場面に限定する。①API確認画面 ②ブログ登録・接続確認 ③同期 ④反映と反映直前の競合確認 ⑤反映結果の取得。
* 影響：CLAUDE.md §37、ARCHITECTURE、WORDPRESS_API §44

**D-01-11 BlogOS独自情報を別テーブルに分ける**
* 決定：WordPress APIの取得結果を保持するテーブルには、WordPress由来の列だけを持たせる。BlogOS独自の情報は別テーブルで管理する。同期処理はWordPress由来の列だけを更新する。
* 影響：DATABASE §2-4・§6-2・§33-3

**D-01-12 新規作成がタイムアウトしたときの確認方法**
* 決定：
  * 当面は人が確認する（反映直前の時刻以降に作成された下書きを表示し、人が照合する）。
  * WordPress側では、投稿メタ `_blogos_draft_id` を `register_post_meta`（`show_in_rest`、編集権限のあるユーザーだけに読み書きを許可する `auth_callback`）で登録し、BlogOSが新規作成時に編集案のUUIDを書き込めるようにする。
  * 登録処理は、テーマの基盤である `Theme-SI-Original` の `functions.php` から読み込む別ファイル（例：`inc/blogos-connector.php`）に置く。
  * BlogOSは、ブログの接続確認時にこのメタが有効かどうかを判定する。無効なブログでは人による確認で運用する。
* 理由：Theme-SI-Originalは新しいテーマを作る際の基盤としてコピーされ、Gitで管理されるため、処理の漏れやテーマ切り替えによる機能の消失が起きにくい。
* 注意：STINGER8で運用している間は、この機能は無効。基盤を修正しても、既にコピーした派生テーマには自動では反映されない。
* 影響：WORDPRESS_API（WordPress側の拡張に関する新しい節）、ARCHITECTURE

---

### 項目2：ID命名と変更元

**D-02-01 内部の主キー**
* 決定：すべてのテーブルで自動採番の `id`（bigint）を主キーとする。外部に渡す必要があるものだけ別の列として `uuid` を持つ。
* 影響：DATABASE §25

**D-02-02 WordPress IDの列名**
* 決定：
  * そのテーブル自身のWordPress IDは `wordpress_id`。
  * `id` は常にBlogOSの内部IDとし、WordPress IDを入れてはならない。
  * WordPress由来データの一意制約は `blog_id + wordpress_id` に統一する。
* 理由：DEVELOPMENT_RULES §44（`posts.id` にWordPress IDを持つ場合がある）がID分離の原則と矛盾していたため。
* 影響：DATABASE §6-4・§16-3・§27-1、WORDPRESS_API §42、DEVELOPMENT_RULES §44・§45

**D-02-03 他データへの参照の持ち方と列名**
* 決定：
  * WordPress IDは受け取ったとおりに必ず保存し、内部の外部キーは参照先が存在すれば設定する（存在しなければNULL）。両方を持つ。
  * 参照の列名は、テーブル名ではなく**WordPress APIのフィールド名（役割）**を基準にする。

| APIのフィールド | 内部の外部キー | WordPress ID |
| --- | --- | --- |
| `author` | `author_id` | `wordpress_author_id` |
| `parent` | `parent_id` | `wordpress_parent_id` |
| `featured_media` | `featured_media_id` | `wordpress_featured_media_id` |
| `post`（メディアの添付先） | `post_id` / `page_id` | `wordpress_post_id` |

  * `blog_id` と、多対多の中間テーブルの列（`post_id`、`category_id` 等）は、テーブル名を基準にする。
  * BlogOS内だけで使うテーブルは、内部IDだけで参照する。
  * WordPress IDは、差分チェックとWordPressへの反映に使う。
* 理由：取得順序に依存せず保存でき、参照先が未取得の状態を検出できるため。
* 影響：DATABASE、WORDPRESS_API §63

**D-02-04 数値IDを持たないデータのキー**
* 決定：statuses・types・taxonomies は `blog_id + slug` を一意キーとし、列名はWordPress APIに合わせる。
* 影響：DATABASE §21〜§23・§27

**D-02-05 URLとIDの扱い**
* 決定：
  * 選択中のブログは `blogs.is_selected` で持ち、URLには含めない。
  * ルートパラメータの名前から、内部IDかWordPress IDかが分かるようにする（例：DB確認画面・業務画面は `{post}`、API確認画面は `{wordpressId}`）。
  * 更新系のフォームには、画面表示時の `blog_id` を hidden 項目として含め、送信時に現在の `is_selected` と照合する。一致しなければ処理を止めて警告する。
  * 自動処理（同期・Job・Command）は `is_selected` を使わず、対象ブログを明示的に受け取る。
  * 切り替えは1トランザクションで行う（全ブログの選択を解除 → 対象ブログを選択）。
  * 将来、複数ユーザーに対応する際は、ユーザー単位の選択に移行する。
* 理由：DBのフラグ方式では、複数タブで別のブログを操作してしまう危険、自動処理が選択中のブログしか扱わない危険があるため。
* 影響：DATABASE §4、DEVELOPMENT_RULES §32・§85〜§90・§149

**D-02-06 `blog_id` の意味**
* 決定：`blog_id` は常に `blogs.id`（BlogOS内部のID）を指す。WordPressマルチサイトのサイトIDが必要になった場合は `wordpress_site_id` と呼ぶ。
* 影響：DATABASE、WORDPRESS_API §55

**D-02-07 変更元（source）**
* 決定：
  * 「変更元（source）」「実行契機（trigger）」「実行者（actor）」を別の概念として扱う。DATABASE §40 の「データソース」は、正本の区分（D-01-02）と変更元に統合して廃止する。
  * 変更元の列挙値：

| 値 | 意味 | 記録されるテーブル |
| --- | --- | --- |
| `wp_initial_sync` | ブログ登録時の初回取得（新しく作られたレコード） | WordPress由来 |
| `wp_sync` | 同期で取り込んだWordPress側の変更 | WordPress由来 |
| `blogos_push` | BlogOSから反映し、WordPressが返した結果 | WordPress由来 |
| `blogos_recovery` | 反映記録からの回復処理 | WordPress由来 |
| `blogos_manual` | BlogOS画面での手動編集 | BlogOS独自 |
| `ai` | BlogOSのAI機能による生成・評価 | BlogOS独自 |
| `system` | 移行処理・バッチなどの内部処理 | すべて |

  * AIはWordPress由来のテーブルを直接変更しない（D-01-06、D-07-01）。そのため、WordPress由来のテーブルの履歴に `ai` は現れない。
  * 「なぜ変わったか」は自由記述ではなく、関連する記録へのひも付け（`sync_run_id`、反映記録のID、AI実行記録のID）で表す。
  * 列は文字列型とし、値はPHPのBacked Enumで管理する。
  * WordPressの標準APIでは、WordPress側で誰が変更したかは取得できない。
* 理由：DATABASE §24-3、WORDPRESS_API §80〜§82、DEVELOPMENT_RULES §52 で値が3通りあり、確定していなかったため。
* 影響：DATABASE §24・§40、WORDPRESS_API §80〜§82、DEVELOPMENT_RULES §50〜§52・§336・§337

---

### 項目3：認証・認証情報・動作環境

**D-03-01 BlogOSへのログイン**
* 決定：利用者1人のログインを設ける（Laravel標準の `users`、新規登録画面なし、Seederで1人を登録）。複数ユーザーと権限は未決定のまま残す。
* 理由：BlogOSはWordPressへ公開できる認証情報を持ち、外部のサーバー（XServer）に置かれるため。
* 影響：REQUIREMENTS §12-7、ARCHITECTURE §30-5、DATABASE

**D-03-02 WordPress認証情報の保存**
* 決定：
  * ブログごとのApplication Passwordは、専用テーブル（例：`blog_credentials`）にLaravelの `encrypted` キャストで暗号化して保存する。
  * `APP_KEY` はDBのバックアップとは別に保管する。鍵の差し替えは `APP_PREVIOUS_KEYS` を使う手順で行う。
* 理由：ブログごとに異なる認証情報を .env で持つと、ブログを追加するたびに再デプロイが必要になるため。`blogs` と同じテーブルに置くと、誤って一緒に出力する危険があるため。
* 影響：ARCHITECTURE §25、DATABASE、WORDPRESS_API §31・§110-12、DEVELOPMENT_RULES §109〜§112・§170

**D-03-03 画面での認証情報の扱い**
* 決定：登録した認証情報は再表示せず、「設定済み（最終確認日時）」とだけ表示する。変更は上書きのみとし、「接続確認」ボタンを設ける。API確認画面では `Authorization` ヘッダーを必ず伏せ字にする。
* 影響：WORDPRESS_API、DEVELOPMENT_RULES §169・§302

**D-03-04 WordPress側で使うユーザー**
* 決定：BlogOS専用のWordPressユーザーは作らず、管理者（BlogOS所有者）のApplication Passwordを使う。Application Passwordは「BlogOS」という名前で専用に発行し、漏えいが疑われたらそれだけを無効化する。
* 補足：管理者権限のため、`/settings` と `/users` の `context=edit` を利用できる。保存する項目は、取得できる範囲ではなく必要な範囲で決める（D-05-04）。
* 影響：WORDPRESS_API §31・§32

**D-03-05 Google・AIの認証情報**
* 決定：AIのAPIキーは .env で持つ（BlogOS全体で1つ）。GoogleのOAuthトークンはGoogleアカウント単位でDBに暗号化して保存し、ブログごとの対応先（GA4のプロパティ、Search Consoleのサイト、AdSenseのアカウント）は別に持つ。詳細はGoogle連携の設計時に決める。
* 影響：ARCHITECTURE §19・§25、DATABASE §36

**D-03-06 HTTPSと動作環境**
* 決定：
  * BlogOSとWordPressの両方でHTTPSを必須とする。
  * 動作環境はXServer。ブラウザで利用し、PCとスマートフォンの両方で使えるよう、画面サイズに応じた表示（レスポンシブ）にする。
  * REQUIREMENTSに非機能要件の章を追加する。
* 影響：REQUIREMENTS（非機能要件の章を新設）、ARCHITECTURE

---

### 項目4：同期の記録・取得条件・実行方式

**D-04-01 同期の実行記録**
* 決定：次の3テーブルで記録する。
  * `sync_runs`：1回の同期ごとに1行（`blog_id`、実行契機 `initial` / `scheduled` / `manual` / `recovery`、状態 `running` / `succeeded` / `partial` / `failed`、開始・終了日時）
  * `sync_run_resources`：同期1回×リソース種別ごとの件数（取得・新規・更新・変更なし・削除検知・エラー）と状態
  * `sync_issues`：人が対応すべき問題（取得エラー、参照先が未解決、競合、削除を検知）。対象、内容、解決日時を持つ
* 同期で更新が発生した場合は、各履歴テーブル（`category_histories` 等）にも記録し、`sync_run_id` をひも付ける。
* 影響：DATABASE §30・§39、WORDPRESS_API §68・§69

**D-04-02 反映記録テーブル**
* 決定：D-01-09 の反映記録を `wordpress_push_operations`（仮称）として設ける。同期の実行記録とは別のテーブルとする。
* 影響：DATABASE

**D-04-03 レコード単位の同期状態**
* 決定：`sync_status` のような状態の列は持たない。各テーブルには `synced_at`（最後に照合した日時）と `wordpress_modified_gmt` だけを持ち、問題の有無は `sync_issues` で判断する。
* 理由：同じ情報を二重に持つと食い違いの原因になるため。
* 影響：DATABASE、DEVELOPMENT_RULES §246

**D-04-04 `blogs` の同期状態**
* 決定：`blogs` に同期状態・最終同期日時の列は持たず、直近の `sync_runs` から判断する。
* 影響：DATABASE §4-2

**D-04-05 差分の検出方式**
* 決定：
  * 投稿・固定ページ・メディア・カスタム投稿タイプは、`_fields=id,modified_gmt` でIDと更新日時だけを全件取得し、DBと比較して新規・変更・削除を判定する。そのうえで、新規・変更があったものだけ `include[]` で詳細を取得する。
  * 更新日時を持たないカテゴリ・タグ・ユーザー等は、毎回全件を取得して比較する。
* 理由：`modified_after` だけでは削除を検知できず、時刻のずれによる取りこぼしの危険があるため。
* 影響：WORDPRESS_API §38〜§41・§110-10

**D-04-06 同期時のAPI取得条件**
* 決定：`context=edit`。`status=publish,future,draft,pending,private,trash` を明示する。`per_page=100`。同期では `_embed` を使わない。本文は `raw` と `rendered` の両方を保存する。
* 影響：WORDPRESS_API §8・§12

**D-04-07 XServerでの実行方式**
* 決定：
  * XServerのcronから `php artisan schedule:run` を実行し、毎日の同期を登録する。
  * Queueはdatabaseドライバーを使う。cronから `queue:work --stop-when-empty --max-time=<秒数>` を定期起動する（共用サーバーでは処理プロセスを常駐できないため）。
  * 「今すぐ同期」とAIの実行はJobとして登録するだけにし、画面は状態を定期的に読んで表示する。
  * ブログ単位でロックする（キャッシュロック＋`running` 状態の `sync_runs` の確認。異常終了に備えて一定時間で解除）。
  * トランザクションは1レコード単位（本体・関連・履歴）とする。
* 確認事項：XServerのcronの最短間隔と、PHPの実行時間の上限（CLI・Web）。
* 影響：REQUIREMENTS §12-5、ARCHITECTURE §30-1・§30-3、DEVELOPMENT_RULES §177・§178

**D-04-08 保存期間**
* 決定：`sync_runs` / `sync_run_resources` は1年。`sync_issues` は解決から1年。`wordpress_push_operations` は完了後1年とし、未完了のものは削除しない。期間を過ぎたものは定期処理で削除する。運用状況を見て短縮する可能性がある。
* 影響：DATABASE §37

---

### 項目5：ユーザー・補助情報・本文・履歴

**D-05-01 WordPressユーザーのテーブル**
* 決定：テーブル名は `authors` とする（Laravelの `users` との衝突を避けるため）。管理者の認証情報でUsers APIが返すユーザーを全員保存する。履歴は `author_histories`。
* 影響：REQUIREMENTS §6-6、ARCHITECTURE §13-2・§16-3・§21-1、DATABASE §16・§17

**D-05-02 テーブル名に `wordpress_` を付けない**
* 決定：WordPress由来のテーブル名に `wordpress_` は付けない。

**D-05-03 参照列の命名**
* 決定：D-02-03 のとおり、参照列はAPIのフィールド名（役割）を基準にする。

**D-05-04 WordPressユーザーの保存項目**
* 決定：`wordpress_id`、`name`、`slug`、`url`、`description`、`link`、`avatar_urls`、`roles` を保存する。`username`（ログイン名）、`email`、`capabilities` は保存しない。
* 理由：ログイン名は不正ログインの標的となり、メールアドレスは個人情報で用途がないため。
* 影響：DATABASE §16

**D-05-05 statuses・types・taxonomies**
* 決定：3テーブルとも作り（一意キーは `blog_id + slug`）、毎日の同期で取得する。それぞれ履歴テーブル（`status_histories` 等）を持つ。
* 理由：サイトの言語に合わせた表示名をそのまま使え、カスタム投稿タイプの検出の基盤になるため。表示名が変わった経緯を確認できるようにするため。
* 影響：DATABASE §21〜§23、WORDPRESS_API §21・§62・§89

**D-05-06 投稿からstatuses等への外部キー**
* 決定：外部キーは持たず、`posts.status`・`posts.type` 等にAPIの値をそのまま文字列で保存する。取得順序は依存関係に基づく順とし、実装の優先度は同時とする。
* 影響：DATABASE §21-3、WORDPRESS_API §21-3・§62・§89

**D-05-07 本文の列**
* 決定：`title_raw` / `title_rendered`、`content_raw` / `content_rendered`、`excerpt_raw` / `excerpt_rendered` を持つ（固定ページ・カスタム投稿タイプも同じ）。差分判定と履歴は `raw` で行う。`rendered` は品質評価・AI入力・プレビューに使う。
* 理由：`rendered` はテーマやプラグインの変更でも値が変わるため、比較に使うと実際には変わっていない変更まで検出するため。
* 影響：DATABASE §6・§8

**D-05-08 日時の列**
* 決定：`wordpress_date` / `wordpress_date_gmt` / `wordpress_modified` / `wordpress_modified_gmt` とする。比較と並べ替えにはGMTの値を使う。
* 影響：DATABASE、DEVELOPMENT_RULES §152

**D-05-09 履歴の粒度**
* 決定：変更した項目ごとに1行とし、変更前後の値は全文を保存する。同時に起きた変更は `change_set_id` でまとめる。
* 影響：DATABASE §24

**D-05-10 テーブルの状態確認**
* 決定：各テーブルの件数・データ量・履歴の増え方を画面で確認できるようにする（MariaDB / MySQL の `information_schema` から取得）。
* 影響：REQUIREMENTS §7-6、ARCHITECTURE

---

### 項目6：品質基準

**D-06-01 改修範囲の指定**
* 決定：実行のたびに改修範囲（例：軽微な改善 / 構成の見直し / 全面改修）を指定する。指定がなければ軽微な改善とする。全面改修は人が指定した場合だけ行う。（2026-09-26 に D-27-02 で補足：人が「点数で自動判別」を選んだ場合は、点数から全面改修を選ぶことがある）
* 理由：品質基準書 §5-12（最小限の改修）と §10-3（全面改修を許容）が矛盾していたため。
* 影響：品質基準 §5-12・§10-3

**D-06-02 合格判定**
* 決定：「必須条件」と「点数」の2段階で判定する。必須条件（例：誤情報なし、推測なし、コードの動作確認済み、タイトルと内容の一致、孤立記事でない）を1つでも満たさなければ公開不可。その他のチェック項目は採点の観点とする。

| 点数 | 判定 |
| --- | --- |
| 95〜100点 | 公開可 |
| 90〜94点 | 公開不可（改善して再評価） |
| 89点以下 | 公開不可（大幅な改善が必要） |

* 影響：品質基準 §1-5・§11

**D-06-03 △の点数**
* 決定：△は配点の50%とし、切り上げない（0.5点単位）。合格ラインは95.0点。
* 理由：切り上げでは、1点の項目で△と○が同じ点数になるため。

**D-06-04 テンプレートと分類の集約**
* 決定：記事の構成は第5章を唯一の定義とする。記事種類は4種類（親ロードマップ・子ロードマップ・集客記事・収益記事）、集客記事の細分類は Know / Do / Solve / Compare / 実践。検索意図は Know / Do / Solve / Compare（Mixedは組み合わせとして表す）。

**D-06-05 判断の優先順位**
* 決定：正確性 ＞ 読者の理解（初心者第一）＞ 品質の点数 ＞ SEO ＞ 統一性 ＞ 収益。§1-1 のみで定義する。

**D-06-06 細かな衝突の修正**
* 決定：まとめの直前にはCTAを置き、広告はH2の間に置く。コード例は「再現に必要な部分は省略せず、無関係な部分は載せない」。文章だけの記事は「原則として図・表・コードのいずれかを含める」。実行モードに「記事構成作成モード」を加える（順序：SEO分析 → 構成作成 → 品質診断 → 改修／新規作成 → HTML出力）。

**D-06-07 未作成文書の扱い**
* 決定：「AI実行テンプレート」「HTMLルール」は未作成の文書として明記する。付録Aの「既存実装」という判断基準の記述は削除する。

**D-06-08 評価項目の一本化**
* 決定：評価項目は品質基準の9分類を唯一の定義とし、REQUIREMENTS §7-13 と DATABASE §34-2 は品質基準を参照する。

**D-06-09 品質基準のバージョン管理**
* 決定：品質基準（共通基準・ブログ別の定義）にバージョン番号と変更履歴を付け、評価結果には評価時のバージョンを記録する。

**D-06-10 複数ブログへの適用**
* 決定：品質基準を**共通基準**（基本原則、採点の仕組み、SEO・UX・収益の倫理、AIの実行ルール）と**ブログ別の定義**（想定読者、コンセプト、記事種類、CTAの種類、ロードマップの構成、HTMLルール、採点項目の適用可否）に分ける。現行の内容は、共通基準とIT技術ブログ用の定義に分割する。
* 理由：現在はIT技術ブログのみだが、今後追加するブログは異なるジャンルになる想定のため。
* 影響：品質基準全体、REQUIREMENTS §6-10、DATABASE

---

### 項目7：BlogOSのAI機能

**D-07-01 AIの自動実行範囲**
* 決定：

| 段階 | 内容 | 自動実行 |
| --- | --- | --- |
| 0：分析・提案 | 品質診断、SEO分析、構成案、改善案 | 可（人の操作をきっかけに） |
| 1：編集案の作成 | 編集案テーブルにだけ書き込む | 可（人の操作をきっかけに） |
| 2：WordPressへの反映 | 下書きとして更新など | 不可。必ず人が承認する |
| 3：重大な操作 | 公開・削除・WordPressの設定変更 | 不可。人が承認し、さらに確認画面を挟む |

* AIが作成した記事の自動公開は**行わない**（WORDPRESS_API §110-11 を確定）。
* 影響：REQUIREMENTS §12-3・§12-6、ARCHITECTURE §18、WORDPRESS_API §110-11、DEVELOPMENT_RULES §55・§240・§321

**D-07-02 AIを実行するきっかけ**
* 決定：人が画面で実行したときだけ動かす。定期実行はしない。（2026-09-26 に D-25-02 で変更：まとめて実行と、有効にした場合だけの条件による自動の再評価（品質診断だけ）を加えた）
* 理由：定期実行で記事が更新され、再評価が必要になるケースは基本的にないため。

**D-07-03 AIの実行回数と受け入れ**
* 決定：
  * 1回の指示につき1回だけ実行する（繰り返し回数は設定値で、初期値は1）。
  * AIの出力を受け入れるかは人が判断する（許容ラインは設定値で、初期値は90点）。受け入れた場合は、人が直すか、不足点だけを直すようAIに依頼する。受け入れない場合は作り直すか破棄する。
  * 公開には、人が「必須条件をすべて満たし、95点以上」と確定することが必要（D-06-02）。
  * 「動作確認済み」など、AIでは判定できない項目は「要人間確認」としてAIの採点から外す。画面には「AIの点数」と「人が確定した点数」を別々に表示する。
  * 評価結果には、評価した主体（AI／人）、項目ごとの判定、品質基準のバージョンを記録する。
* 理由：毎回繰り返し実行すると費用がかさむため。
* 影響：品質基準 §10-1・§10-4・§12-6、DATABASE §34

**D-07-04 AIの入出力の保存**
* 決定：`ai_generations` に、実行方式、提供元、モデル、推論の深さ、AI実行テンプレートのIDとバージョン、品質基準のバージョン、入出力の全文、トークン数・費用の目安、状態、エラー、関連する編集案・評価へのひも付けを保存する。採用された出力は無期限、採用されなかったものは1年保存する。認証情報と、保存しないと決めた個人情報はAIに送らない。
* 影響：DATABASE §35・§44-3

**D-07-05 テンプレート・品質基準の置き場所**
* 決定：AI実行テンプレート、品質基準（共通基準・ブログ別の定義）の正本は、リポジトリ内のファイル（例：`resources/ai/templates/`、`resources/quality/common/`、`resources/quality/blogs/{ブログ}/`）とし、Gitで管理する。`docs/BLOGOS_QUALITY_STANDARD.md` は案内の文書にする。
* 理由：BlogOSが実行時に読み込んでAIに渡すものであり、バージョン管理が必要なため。

**D-07-06 実行方式（手動／API）**
* 決定：
  * 当面は手動実行を標準とする（BlogOSが指示文を作成 → 利用者がChatGPTに貼り付け → 回答をBlogOSに貼り付け → BlogOSが保存・反映）。
  * 最初から、実行モードごとに手動とAPI実行を切り替えられる設計にする（共通のインターフェースと2つの実装）。
  * 利用予定のサービスはChatGPT（OpenAI）。ChatGPTの契約とAPIの契約は別物であり、API実行にはOpenAI APIの契約とAPIキーが必要。API契約は切り替え処理を実装する時期に行う。
  * API実行時の標準モデルは設定で指定する（コードに直接書かない）。
* 影響：REQUIREMENTS §12-2、ARCHITECTURE §18

**D-07-07 生成方法の記録**
* 決定：
  * AI実行ごとに、実行方式（`api` / `manual`）、提供元、モデル（API実行では応答に含まれる正確なモデル名。手動実行では利用プランと画面に表示されたモデル名を選択または入力）、推論の深さ、テンプレートと品質基準のバージョンを記録する。
  * AIを使わない記事は「人（AI不使用）」と記録する。
  * 編集案には、AIの出力のまま反映したか人が修正したかと、修正の量を記録する。
  * 記事からは「記事 → 反映記録 → 編集案 → AI実行記録」のひも付けで、どの版をどの方法で作ったかを時系列でたどれるようにする。
* 理由：モデルの世代交代（例：gpt-6 → gpt-7）や、手動と自動の違いが評価に与える影響を比較できるようにするため。
* 影響：DATABASE §35

**D-07-08 費用と実行の制限**
* 決定：月の費用上限と1回あたりのトークン上限を設定値として持つ。AIの呼び出しはJobとして実行する。
* 参考：作業ごとの標準モデルは gpt-6-sol、軽い作業は gpt-6-luna、gpt-6-astra は人が選んだときだけ（2026-09時点の料金による試算で、月80回の実行につき約$10〜20）。
* 影響：ARCHITECTURE §18

**D-07-09 「AI」の呼び分け**
* 決定：「BlogOSのAI機能」（BlogOSに組み込む機能）と「開発支援AI」（Claude Code等）を呼び分ける。
* 影響：DEVELOPMENT_RULES §204〜§210・§365〜§367、CLAUDE.md

---

### 項目8：記事の管理情報とGoogleデータの対応付け

**D-08-01 「記事」の参照方法**
* 決定：記事単位のテーブル（編集案、管理情報、評価、AI実行記録、反映記録、記事内メディア等）は、`post_id` と `page_id` をどちらもNULL許容で持ち、「必ずどちらか一方だけに値が入る」制約を付ける。
* 理由：ロードマップ記事が固定ページで作られる可能性があり、ポリモーフィック関連では外部キー制約を付けられないため。

**D-08-02 記事の管理情報**
* 決定：`article_managements`（記事1件につき1行）に、`blog_id`、`post_id` / `page_id`、`article_type`、`article_subtype`、`main_search_intent`、`sub_search_intents`、`work_status`、`memo` を持つ。記事種類の選択肢はブログ別の定義に従い、DBでは文字列で持つ。

**D-08-03 キーワード**
* 決定：別テーブル `article_keywords`（キーワード、主／副）で持つ。

**D-08-04 記事同士の関係と内部リンク**
* 決定：設計上の関係（人が登録する）を `article_relations`、本文から同期時に抽出する実際の内部リンクを `internal_links` として分けて持つ。「内部リンク分析」を将来の拡張から外し、コンテンツ管理の段階に入れる。
* 影響：REQUIREMENTS §10・§11

**D-08-05 Googleデータと記事の対応付け**
* 決定：`posts` / `pages` に、WordPressの `link` から作った正規化済みのパスを持たせる。Googleのデータは受け取ったURLをそのまま保存し、対応する記事（`post_id` / `page_id`）を解決できれば設定する。過去のURL（履歴）でも照合できるようにする。粒度と保存期間はGoogle連携の設計時に決める。
* 影響：DATABASE §36

**D-08-06 編集案・反映記録の固定ページ対応**
* 決定：D-08-01 に合わせ、編集案テーブルと反映記録テーブルにも `page_id` を持たせる。

---

### 項目9：削除

**D-09-01** WordPress側での「ゴミ箱に移動」は、ステータスの変更（`status = trash`）として扱い、履歴に残す。

**D-09-02** WordPress側での完全削除（ゴミ箱を含むIDの一覧から消えたもの）は、専用の列 `wordpress_deleted_at` で論理削除し、履歴と `sync_issues` に記録して通知する。評価・AI出力・管理情報は残す。Laravel標準の `deleted_at` は使わない。

**D-09-03** 削除の判定は、IDの一覧をエラーなく最後まで取得できた場合だけ行う。一度に一定の割合（初期値10%）を超えて消えた場合は削除として扱わず、`sync_issues` に登録して人の確認を待つ。

**D-09-04** カテゴリ・タグ・メディアの削除を検知したら、DB上でそれに関連していた投稿を詳細まで再取得する（関連の付け替えでは投稿の `modified_gmt` が変わらないため）。

**D-09-05** BlogOSから削除する場合、投稿・固定ページは既定で「ゴミ箱に移動」とし、完全削除（`force=true`）はさらに確認画面を挟んだ場合だけ行う。カテゴリ・タグ・メディアは常に完全削除になるため、必ず確認画面を挟む。いずれも反映記録を通して実行する（D-07-01 の段階3）。

**D-09-06** BlogOSでのブログ削除は2段階とする。既定はアーカイブ（`blogs.archived_at`。同期・反映・AIの対象外にし、元に戻せる）。完全削除は別の操作とし、確認のためにブログのURLを入力させる（登録時と同じ正規化処理を通して照合する）。いずれもWordPress側には何もしない。

**D-09-07** 外部キーの削除時の動作は、`blogs` に属するテーブルは CASCADE、WordPress由来のデータ同士は RESTRICT、NULLを許す参照（`author_id` 等）は SET NULL とする（WordPress IDの列は受け取ったとおりの値を残す）。

**D-09-08** 編集案は「破棄」の状態にするだけで行は残す。評価・AI出力・同期の記録は、保存期間を過ぎたら定期処理で物理削除する。

* 影響（項目9全体）：REQUIREMENTS §7-1、DATABASE §26-2・§31・§44-5、WORDPRESS_API §41、DEVELOPMENT_RULES §238・§239

---

### 項目10：細かな不足事項

**D-10-01 WordPressのサイト設定**
* 決定：WordPress由来の設定は、別テーブル `blog_settings`（`blog_id`、キー、値）に、あらかじめ決めたキーだけを保存し、履歴テーブルを持つ。保存するキーは `title`、`description`、`url`、`home`、`timezone_string`、`gmt_offset`、`date_format`、`time_format`、`language`、`posts_per_page`、`show_on_front`、`page_on_front`、`page_for_posts`、`default_category`、`site_icon`、`site_logo`。`blogs` にはBlogOS側で管理する情報だけを残す（登録したURL、BlogOS上の表示名、`archived_at`、`is_selected`）。DATABASE §5 の `blog_histories` は整理する。
* → 「登録したURL」は D-13-01 により `blogs.home`（ホームURL）に変更。
* 影響：REQUIREMENTS §6-1、DATABASE §4・§5、WORDPRESS_API §11

**D-10-02 メディア**
* 決定：`alt_text`、`width`、`height`、`filesize`、`sizes`（JSON）、`mime_type`、`media_type`、`source_url` を持つ。添付先は `wordpress_post_id` として受け取ったとおりに保存し、記事を解決できれば `post_id` / `page_id` を設定する。本文中で使われているメディアは `article_media`（同期時に本文から抽出）とし、`post_media` は廃止する。
* 影響：DATABASE §18・§20、WORDPRESS_API §20

**D-10-03 APIのレスポンス原文**
* 決定：API確認画面は表示のたびにAPIを呼び出して表示し、原文はDBに保存しない。ただし、同期・反映でエラーになった場合の応答本文は**全文を**、`sync_issues` または反映記録に保存する（リクエストの `Authorization` ヘッダーは保存しない）。REQUIREMENTS §7-3 の「APIレスポンス保持」は「DTOがメモリ上で保持する」意味に書き直す。
* 理由：切り詰めると、原因の特定に必要な部分が失われる可能性があるため。
* 影響：REQUIREMENTS §7-3、DATABASE §44-7、WORDPRESS_API §43-3・§71・§110-8

**D-10-04 カスタム投稿タイプ・カスタムタクソノミー**
* 決定：
  * REST APIで公開されているものは**すべて同期の対象**とする。WordPress内部の種類（`wp_` で始まる投稿タイプとタクソノミー、`nav_menu_item`、`nav_menu`）は対象外とし、`attachment` は `media` で扱う。公開されていないものは「REST APIで非公開」と表示する。
  * 共通テーブル `custom_contents`（`type` で区別。列構成は `posts` と同じ）、`custom_terms`（`taxonomy` で区別）、`custom_content_terms` と、それぞれの履歴テーブルに保存する。一意キーは `blog_id + wordpress_id`。
  * **同期と閲覧だけ**とし、編集案・反映・品質評価の対象外とする。「記事」の定義（投稿と固定ページ）は変えない。
* 理由：WordPress APIの利用自体に費用はかからず、確認が主目的で変更は基本的に発生しないため。
* 影響：DATABASE、WORDPRESS_API §29・§30・§110-2・§110-3

**D-10-05 APIの対象範囲**
* 決定：WORDPRESS_API §61 を「対象」（API Root、Settings、Posts、Pages、Categories、Tags、Users、Media、Statuses、Types、Taxonomies、カスタム投稿タイプ／タクソノミー）と「将来の候補」（Comments、Search、Revisions、Block関連、Themes、Templates、Navigation、Global Styles、プラグイン独自のAPI）に分ける。
* 影響：WORDPRESS_API §61・§88・§89

---

### 項目11：実装上のルール

**D-11-01 Repository** 例外は設けず、DBへのアクセスはすべてRepositoryを経由する。Bladeの中での遅延読み込みは禁止し、開発環境では `Model::preventLazyLoading()` で検出する。（ARCHITECTURE §9-3、DEVELOPMENT_RULES §47）

**D-11-02 Controllerの名前空間**

| 名前空間 | 用途 |
| --- | --- |
| `Controllers\WordPressApi` | API確認画面 |
| `Controllers\Database` | DB確認画面 |
| `Controllers\Api` | BlogOS自身がJSONを返すエンドポイント（同期状態の取得など） |
| 機能ごとの名前空間 | 業務画面 |

ルート名の先頭とビューのディレクトリも `wp-api.` / `wordpress-api/`、`database.` / `database/` に揃える。（DEVELOPMENT_RULES §141〜§143）

**D-11-03 ディレクトリ構成** `app/Clients/{WordPress,OpenAi}/`、`app/DTO/WordPress/`、`app/Services/{機能}/`、`app/Repositories/`、`app/Enums/`、`app/Jobs/`、`app/Ai/`。（ARCHITECTURE §22）

**D-11-04 ルート名とController** ルート名はドット区切りで `機能.操作`（例：`posts.index`、`wp-api.categories.show`、`database.categories.index`）。Controllerは画面ごとではなくリソースごとに作り、`index` / `show` 等で操作を分ける。（CLAUDE.md §20、DEVELOPMENT_RULES §31・§70）

**D-11-05 用語集** ARCHITECTUREに用語集を設け、次の用語を定義する。
* API確認画面：WordPress APIをその場で呼び出して結果を表示する画面
* エンドポイント一覧：BlogOSが対象とするWordPress APIの一覧
* DB確認画面：BlogOS DBの保存内容・履歴・テーブルの状態を表示する画面
* 業務画面：記事管理・編集案・同期・評価などの画面

**D-11-06 コメントの言語** 日本語で書く。「既存の方針に合わせ」という根拠の記述は削除する。（DEVELOPMENT_RULES §283）

---

### 項目12：文書体系

**D-12-01 文書の担当範囲と優先順位**
* 決定：CLAUDE.md の1か所だけで定義し、他の文書は参照する。

| 優先度 | 文書 | 担当範囲 |
| --- | --- | --- |
| 1 | REQUIREMENTS | 何を実現するか |
| 2 | ARCHITECTURE | 構造、データの流れ、用語集 |
| 3 | DATABASE ／ WORDPRESS_API（同格） | DBはデータの保存方法、APIはWordPressとの通信方法 |
| 4 | DEVELOPMENT_RULES | 実装の方法 |
| 別枠 | 品質基準（`resources/quality/`） | 記事の品質だけを扱う |
| 別枠 | CLAUDE.md | Claude Codeの作業手順（仕様は定義しない） |
| 例外 | WordPress・Laravelの公式仕様 | それらの製品の挙動に関する事実は公式仕様を優先する |

品質基準の「最上位」は「記事品質に関する基準」に、CLAUDE.md の「最上位の作業ルール」は「Claude Codeの作業手順の基準」に書き換える。

**D-12-02 監査結果の分類と開発時の優先順位**
* 監査結果の分類：一致 / 不足（未実装）/ 相違 / バグ / 過剰（不要・重複）/ 設計上の懸念 / 要確認（CURRENT_STATUSでも使う）。
* 開発時の優先順位（DEVELOPMENT_RULESのみで定義）：正確な仕様理解 ＞ データ整合性 ＞ セキュリティ ＞ 設計との一貫性 ＞ 保守性 ＞ 可読性 ＞ テスト容易性 ＞ 拡張性 ＞ パフォーマンス ＞ UI ＞ 実装速度。

**D-12-03 重複の削減**

| 規則 | 定義する場所 |
| --- | --- |
| 参照元・正本・AIの段階 | ARCHITECTURE |
| ID命名・履歴・削除・保存期間 | DATABASE |
| 取得条件・差分判定・反映手順 | WORDPRESS_API |
| エラー処理・セキュリティ・テスト・Git | DEVELOPMENT_RULES |
| 現在実装との関係・文書の役割分担 | CLAUDE.md |

DEVELOPMENT_RULESは重複を削り、章ごとにまとめ直す（目安は現在の半分程度）。WORDPRESS_APIのWordPress API解説は参考として残す。

**D-12-04 決定記録と版管理** 本書（`BLOGOS_DECISIONS.md`）を設け、各設計書の冒頭にバージョンと最終更新日を付ける。

**D-12-05 技術スタック**
* 決定：PHP 8.3以上、Laravel 13系。DBは開発環境・XServerともにMySQL（`DB_CONNECTION=mysql`）。非機能要件の章に記載する。
* 確認事項：XServer上のDBエンジン（MySQL / MariaDB）と正確なバージョン、PHPのバージョン。
* 補足：`.env.example` は `DB_CONNECTION=sqlite` のままのため、CURRENT_STATUSで差異として扱う。

**D-12-06 設計書修正の進め方**
* ① 本書を作成 → ② REQUIREMENTS → ARCHITECTURE → DATABASE → WORDPRESS_API → DEVELOPMENT_RULES → CLAUDE.md の順に修正 → ③ 品質基準を共通基準とIT技術ブログ用の定義に分割 → ④ CURRENT_STATUSを作成 → ⑤ 実装の優先順位を決定。
* 各文書を修正するたびに差分を示して確認を得る。細かな文言の修正はまとめて行い、判断が必要な箇所だけ確認する。

---

### 項目13：DB設計書の改訂時に追加で決めた事項（2026-09-24）

DB設計書をv2.0.0に改訂する際、既存の決定を具体化するために次の事項を決めた。

**D-13-01 ブログの識別にホームURLを使う**
* 決定：`blogs` にはブログのホームURLを `home` として持ち、UNIQUEとする。WordPressの「サイトアドレス」（`home`）を使い、「WordPressアドレス」（`url`）は使わない。登録時はAPI Discoveryで得た `home` を正規化して保存する。正規化では、スキームの違い・ホスト名の大文字小文字・末尾のスラッシュを吸収する。同期で `home` の変更を検知した場合は自動更新せず、`sync_issues` に登録して人が確認する。
* 理由：WordPressのREST APIのURLはサイトアドレスを基準に作られるため。対象ブログでは `url` が `http://`、`home` が `https://` になっており、APIで使うのは `home` の方であるため。同じブログの二重登録を防ぎ、完全削除時のURL照合（D-09-06）にも使うため。
* 影響：DATABASE 5-2・11-3・13-4、REQUIREMENTS 6-1

**D-13-02 ブログに適用する品質基準** `blogs.quality_profile` に、適用するブログ別の定義（`resources/quality/blogs/{識別子}`）を持つ。（DATABASE 5-2）

**D-13-03 カテゴリ・タグの投稿数** WordPressの `count` は保存しない。関連テーブルから算出でき、保存すると投稿が増えるたびに履歴が増えるため。（DATABASE 6-3）

**D-13-04 新規作成・削除の履歴** 新規作成（初回取得を含む）は `field = __created`、完全削除の検知は `__deleted`、復活は `__restored` の1行だけを記録する。初回取得で全レコード×全項目の履歴ができることを避けるため。（DATABASE 8-2）

**D-13-05 関連の変更の履歴** 投稿のカテゴリ・タグの付け替えは、`post_histories` に項目名 `categories` / `tags`、値はWordPress IDの一覧として記録する。（DATABASE 6-1）

**D-13-06 履歴の実行者** 履歴に `user_id` を持ち、手動編集した利用者・反映を承認した利用者を記録する（D-02-07 の「実行者」を具体化）。（DATABASE 8-2）

**D-13-07 反映記録の対象** 反映記録は記事以外（カテゴリ・タグ・メディア）も対象とし、`post_id`・`page_id`・`category_id`・`tag_id`・`media_id` のうち多くとも1つに値が入る制約を付ける。（DATABASE 10-4）

**D-13-08 評価結果の持ち方** AIの評価と人の評価を別の行とし、人が確定したものを `is_confirmed` で区別する。編集案も評価できる。（DATABASE 9-5）

**D-13-09 未決定事項の追加** 「設定値（AIの実行方式、費用の上限、受け入れの目安の点数、削除判定の割合など）をconfigとDBのどちらに置くか」「履歴と評価結果の保存期間」を未決定事項とする。（DATABASE 16章）

---

### 項目14：品質基準の分割時に決めた事項（2026-09-24）

旧 `BLOGOS_QUALITY_STANDARD.md` を `resources/quality/` へ分割する際（D-06-10、D-07-05）、次の事項を決めた。

**D-14-01 識別子** IT技術ブログのブログ別の定義の識別子（`blogs.quality_profile` の値・フォルダ名）を `si-note` とする。

**D-14-02 ファイル構成** 共通基準を `common/` の4ファイル（principles・scoring・writing・ai-and-operation）、si-noteの定義を `blogs/si-note/` の5ファイル（profile・article-types・site-design・tech-content・html-rules）に分ける。BlogOSのAI機能に必要な部分だけを渡せるよう、話題ごとにファイルを分けた。`docs/BLOGOS_QUALITY_STANDARD.md` は案内だけとする。

**D-14-03 バージョン** 共通基準とブログ別の定義は、それぞれ独立してバージョンを管理する（初版はいずれも1.0.0）。採点項目のキー・配点・必須条件の変更はマイナーバージョン以上、文言だけの修正はパッチバージョンを上げる。

**D-14-04 必須条件** 必須条件を `req.no_misinformation`、`req.no_speculation`、`req.verified`、`req.title_match`、`req.not_orphan` の5つとする。ブログ別の定義で追加できる。`req.verified` と `req.not_orphan` は、ブログの性質上該当しない場合だけ対象外にできる。

**D-14-05 評価項目のキーと判定者** 9分類・49項目（合計100点）の採点項目にキー（例：`intent.main`）を付け、評価結果に記録する値とする。各項目に判定者（AI・人／人）を定め、「人」の項目はAIが「要人間確認」とする。

**D-14-06 対象外の項目の換算** ブログ別の定義で対象外とした採点項目は配点から除外し、残りの満点を100点に換算する。

**D-14-07 分類名の一般化** 共通基準では、分類②を「初心者でも理解できる」から「読者の理解しやすさ」（キー `reader.*`）に改めた。「初心者」はsi-noteの想定読者として定義する。

**D-14-08 改修範囲の定義** 軽微な改善（既定。見出しの構成を維持）／構成の見直し（見出しの変更可、主要な内容は維持）／全面改修（人が指定した場合だけ）と定義する。どの範囲でも誤った情報は必ず修正する。

**D-14-09 集客記事の収益導線の位置** 旧版の「まとめの前またはまとめの後」を、「まとめの直前」に統一する（D-06-06 の「まとめの直前はCTA」に合わせる）。

**D-14-10 AIが経験していないことを書かない** AIは「実際に試した」「実務で使っている」など、自らが経験していないことを事実として書かない。実体験・検証の内容は、人が提供したものだけを使う。

* 影響：`resources/quality/` 全体、CLAUDE.md 3-1・4章

---

### 項目15：改訂後の設計書の整合性の見直し（2026-09-25）

改訂後の設計書（docs/ 7ファイル、CLAUDE.md、resources/quality/ 10ファイル）を突き合わせ、見つかった不備を次のとおり決めた。

**D-15-01 点数と判定の範囲** 点数は、対象項目で100点に換算した値（小数第1位まで）とする。判定は「95.0点以上／90.0点以上95.0点未満／90.0点未満」とする。DBの `score` も小数第1位とする。（→ D-06-02 の判定表の表記を置き換える）（quality `common/scoring.md` 4〜5章、DATABASE 9-5）

**D-15-02 記事種類単位の対象外** 採点項目の対象外を、ブログ単位に加えて記事種類単位でも定められるようにする。si-noteでは、親ロードマップの `nav.parent`、ロードマップ記事の `coverage.common_problems`・`coverage.solutions`・`reader.try_it` を対象外とし、記事種類ごとの `nav.parent`・`nav.child` の意味を定める。記事ごとに個別に対象外とすることはできない。（quality `common/scoring.md` 4章、`blogs/si-note/article-types.md` 6-1）

**D-15-03 競合の解消** 競合は、人が「WordPressの変更を取り込む（編集案の基準の版を更新）」「編集案を破棄する」「編集案で上書きする（確認画面あり）」のいずれかを選んで解消する。（WORDPRESS_API 21-2、ARCHITECTURE 3-3、DATABASE 9-1）

**D-15-04 BlogOS独自データの履歴** `article_draft_histories` と `article_management_histories` を設ける。キーワードと記事同士の関係の変更は `article_management_histories` に記録する。変更元 `blogos_manual`・`ai` の記録先を明確にする。（DATABASE 4章・8-3・9-1・9-2、REQUIREMENTS 7-15）

**D-15-05 カテゴリ・タグ・メディアの反映** これらは編集案を持たない。承認時の入力内容を `request_summary` に、画面を開いた時点の値を `base_values` に保存し、反映直前に最新の値と比べて競合を確認する。（WORDPRESS_API 21-3、DATABASE 10-4、ARCHITECTURE 13-5）

**D-15-06 重複の解消** REQUIREMENTS 3-3・5-2・9-6 の表を要件の文に改め、定義はARCHITECTURE（3-2・3-4・18-2）を参照する。ARCHITECTURE 25章のセキュリティの表を方針だけにし、詳細はDEVELOPMENT_RULES 13章で定義する（Application Passwordの発行ルールをDEVELOPMENT_RULES 13-2 に移した）。

**D-15-07 実行契機 `recovery`** 回復処理は通常、定期同期・手動同期の最初に行い、実行契機はその同期のものとする。`recovery` は回復処理だけを単独で手動実行した場合に使う。（WORDPRESS_API 12章、DATABASE 10-1）

**D-15-08 同期の問題の重複防止** 同じ対象・同じ種類の未解決の `sync_issues` がある場合は、新しい行を作らず既存の行を更新する。（DATABASE 10-3、WORDPRESS_API 15-4）

**D-15-09 未解決の参照の再照合** 記事の新規作成・`link` の変更・メディアの新規作成時に、未解決の内部リンク・本文中のメディアを再照合する。（DATABASE 7-1、WORDPRESS_API 15-5）

**D-15-10 列挙値のキー** `article_managements.work_status`（`not_started` / `needs_revision` / `in_progress` / `in_review` / `done`）と `article_relations.relation_type`（`parent` / `child` / `previous` / `next` / `related` / `advanced` / `comparison` / `troubleshooting` / `monetization`）の値を定義する。各ブログでの意味はブログ別の定義で定める。（DATABASE 9-2・9-4、quality `blogs/si-note/site-design.md` 2-1）

**D-15-11 品質基準のバージョンの揃え方** 共通基準の全ファイルは常に同じバージョンにそろえる。ブログ別の定義のフォルダ内も同様とする。（quality `README.md` 4章）

**D-15-12 その他の表記** 決定記録の節番号の注記を「項目1〜12は改訂前、項目13以降は改訂後」に改める。CLAUDE.md 3-3 の「命名」を「クラス・ルート等の命名（DBの列名はDATABASE）」に改める。ARCHITECTURE 29章の用語集に「ホームURL」「必須条件」「改修範囲」「品質基準のバージョン」を追加する。

**D-15-13 必須条件と重複する採点項目の置き換え** 必須条件を満たせば常に満点となり、差がつかない4項目を置き換える。配点は変えない（合計100点）。

| 旧 | 新 | 配点 |
| --- | --- | --- |
| `accuracy.verified`（`req.verified` と重複） | `accuracy.environment_shown`：検証した環境・バージョン・確認した日付を明記 | 3 |
| `trust.verified_content`（`req.verified` と重複） | `trust.sources_cited`：根拠となる公式情報・出典を示している | 1 |
| `trust.code_checked`（`req.verified` と重複） | `trust.limitations`：前提条件・制約・できないことを明記 | 1 |
| `trust.no_guess`（`req.no_speculation` と重複） | `trust.balanced`：デメリット・リスクも示している | 1 |

新しい4項目はいずれも判定者を「AI・人」とし、採点項目のうち判定者が「人」だけの項目（要人間確認）は9から6に減る（`intent.competitors`、`accuracy.official`、`accuracy.up_to_date`、`original.experience`、`ux.mobile`、`trust.official_checked`）。品質基準はまだ使用していないため、共通基準のバージョンは1.0.0のまま確定する。（quality `common/scoring.md` 3章）

---

### 項目16：現在の実装の調査で決めた事項（2026-09-26）

`BLOGOS_CURRENT_STATUS.md` の要確認事項への回答として、次の事項を決めた。

**D-16-01 テーマの切り替え** 画面の見た目をテーマとして切り替える機能（`config/blogos.php` の `theme`、`resources/views/themes/{テーマ名}/`）を残す。当面は `blank`（装飾なし）で機能を作り、システムの構築後に `ironman` を作り込み、その後も他のテーマを追加できるようにする。テーマは見た目だけを担当し、データ・業務処理・ルートはテーマによって変えない。（ARCHITECTURE 6-1・22章、REQUIREMENTS 13-1）

**D-16-02 Google連携の試作** 現在のGoogle連携（GA4・Search Console・AdSenseのAPI確認画面）は試作とし、分析機能の段階で設計に沿って作り直す。現在のコードはGitの履歴に残っている。（CURRENT_STATUS 3-11）

**D-16-03 公開リポジトリでの秘密情報** リポジトリは公開（Public）である。Gitの履歴に含まれた管理者のパスワードは漏えいしたものとして扱い、パスワードの変更を主な対策とする。初期状態のSeederで作られた Test User は削除する。（CURRENT_STATUS 2章 P0・P1）

---

### 項目17：ログインの認証情報と記録（2026-09-26）

**D-17-01 管理者の認証情報をソースコードに書かない** `AdminUserSeeder` は、管理者のメールアドレス・パスワードを環境変数（`ADMIN_EMAIL`・`ADMIN_PASSWORD`）から読む。パスワードの値は当面変更しない（利用者の判断）。（DATABASE 5-1、DEVELOPMENT_RULES 13-1）

**D-17-02 テスト用ユーザーを作らない** `DatabaseSeeder` から Test User の作成を削除する。既に作成された Test User（ローカル・XServerとも）は、Migrationで削除し、XServerでも再発しないようにする。（DATABASE 5-1）

**D-17-03 ログイン履歴** ログインの成功・失敗とログアウトを `login_histories` に記録する（パスワードは記録しない）。管理者のパスワードを当面変更しないため、不正なログインの有無を確認できるようにする。保存期間は1年。（DATABASE 5-1・14章、REQUIREMENTS 13-3、DEVELOPMENT_RULES 13-1）

**D-17-06 ログインの試行回数の制限** 同じメールアドレスとIPアドレスの組み合わせで5回失敗したら、1分間ログインを止める（Laravel標準のRateLimiter）。止めた試行は `login_histories` に `login_locked` として記録する。管理者のパスワードが公開リポジトリの履歴に残っているため。（2026-09-26。DATABASE 5-1、DEVELOPMENT_RULES 13-1）

**D-17-04 開発の順序** 開発フェーズは要件定義書 11章の順（基盤 → コンテンツ管理 → 分析（Google）→ 品質評価・AI）とする。開発支援AIを使える約1か月で主要機能が間に合わない場合は、契約を継続して作り込む。（`BLOGOS_IMPLEMENTATION_PLAN.md`）

**D-17-05 XServerの現状** XServerには配置済みで、MySQLも用意されている。Seederはローカルと同じもので、`blogs`・`blog_histories` のMigrationは動作確認済み。ローカルと異なる部分がある。（`BLOGOS_IMPLEMENTATION_PLAN.md`）

---

### 項目18：段階2の実装で決めた事項（2026-09-27）

**D-18-01 ブログ登録の手順** 登録は1回の送信で行う。サーバー側で WORDPRESS_API 29章の確認（API Discovery、ホームURLの確定と重複の確認、認証の確認、必要なエンドポイント、WordPress側の拡張の判定、サイト設定の取得）を行い、すべて通った場合だけ保存する。確認結果は登録後の詳細画面に表示する。パスワードをセッション等に保持しないため、確認画面を挟む2段階の形にはしない。

**D-18-02 登録時の認証情報は必須** 同期は `context=edit` で行う（D-04-06）ため、ブログ登録時に認証情報を必須とする。

**D-18-03 .env の共通認証情報の廃止** `WP_APP_USER`・`WP_APP_PASSWORD`（`config/services.php` の `wp`）は使わない。ブログごとの認証情報（`blog_credentials`）だけを使う（D-03-02）。

**D-18-04 API Rootの探し方** `<入力URL>/wp-json/` で見つからない場合は、入力URLのHTMLの `<link rel="https://api.w.org/">` から探す。以後の通信は、確定したホームURL＋`/wp-json` を使う。

**D-18-06 ローカル専用の信頼する証明書** ローカルPCではNortonのウェブシールドがHTTPS通信を検査するため、PHP（Herd）の標準の証明書リストでは外部サイトの証明書を検証できない。証明書の検証は止めずに、Herdの証明書リストにNortonのルート証明書を加えたファイル（リポジトリの外。例：`C:\Users\shinr\.config\blogos\ca-bundle-local.pem`）を作り、ローカルの `.env` の `HTTP_CA_BUNDLE` で指定したときだけ、HTTP通信の検証に使う。XServerでは設定しない。（config/blogos.php、AppServiceProvider、DEVELOPMENT_RULES 14章）

**D-18-05 旧画面の削除** 旧ブログ登録画面（`Database\BlogRegisterController`、iframeのポップアップ）と、ルートのなかった旧ブログ変更履歴詳細を削除した。ブログが1件もないときは、トップページからブログ登録へのリンクで誘導する。

### 項目19：段階3（同期の仕組み）の実装で決めた事項（2026-09-26）

**D-19-01 削除判定の最小件数** 一覧から消えた件数が2件（`config/blogos.php` の `sync.mass_deletion_minimum`）に満たない場合は、割合（D-09-03）に関係なく削除として扱う。投稿者・定義情報など件数の少ないリソースでは、1件の削除でも割合の上限を超えてしまうため。

**D-19-02 定義情報の `show_in_rest` は保存しない** `/wp/v2/types`・`/wp/v2/taxonomies` はREST APIで公開されているものだけを返すため、`types`・`taxonomies` に `show_in_rest` の列を持たない。（DATABASE 7章）

**D-19-03 日時のタイムゾーン** DBにはUTCで保存する（`config/app.php` の `timezone` は `UTC` のまま）。画面では表示用のタイムゾーン（`config/blogos.php` の `display_timezone`。初期値 `Asia/Tokyo`）に変換して表示し（`App\Support\DisplayTime`）、定期実行の時刻もこのタイムゾーンで指定する（毎日の同期は日本時間3:00）。段階3より前に作った画面（ログイン履歴など）は、作り直す際に合わせる。

**D-19-04 サイトアドレスの変更の記録** 同期で、WordPressのサイトアドレス（`home`）が `blogs.home` と異なることを検知した場合は、`sync_issues` に `home_changed` として記録する（D-13-01 の具体化）。

**D-19-05 `sync_issues` の対象と検出日時** 対象は `resource_type` と `resource_key`（WordPress IDまたはslug。参照先の未解決では「WordPress ID:参照の種類」）で表す。同じ問題を1行にまとめる（D-15-08）ため、`first_detected_at`・`last_detected_at` を持つ。

**D-19-06 旧 `categories` の作り直し** 旧設計の `categories`・`category_histories` は、新しい構造のテーブルに作り直した（旧データは同期で取り込み直す）。

**D-19-07 同期の実行方式** 同期はブログ単位のロック（キャッシュのロック、1時間）で重複を防ぐ。Jobは時間の上限30分・再試行なし（失敗は次の同期で取り込む）。「今すぐ同期」はJobとして登録し、Queueの処理が始まるまでの「開始待ち」はキャッシュに記録して画面に表示する。開始待ち・実行中は、重ねて登録しない。画面は開始待ち・実行中の間だけ `api.sync.status` を5秒ごとに読む。

**D-19-08 投稿のカテゴリ・タグの履歴** 投稿のカテゴリ・タグの変更は、DBに存在して実際に関連付けたものどうしで比べる。DBにないカテゴリ等を含む投稿で、取得のたびに履歴が増えることを防ぐため。

**D-19-09 同期の画面** 「今すぐ同期」と同期の問題の画面は `Controllers\Sync`（ルート名 `sync.*`）、同期の記録とWordPress由来のテーブルの閲覧は DB確認画面（`Controllers\Database`、ルート名 `database.sync-runs.*`・`database.wordpress-records.*`）とする。同期の問題は、画面で対応した内容を記録して解決済みにする。

### 項目20：段階4（記事管理と反映）の実装で決めた事項（2026-09-26）

**D-20-01 CHECK制約を付ける列の削除時の動作** MySQLでは、CHECK制約で使う列に ON DELETE SET NULL を付けられない。記事の参照（`post_id` / `page_id` 等の「どちらか一方」「多くとも一方」）と反映記録の対象の列は CASCADE とする。投稿・固定ページは同期で物理削除しない（論理削除）ため、CASCADEが働くのはブログの完全削除のときだけである。（DATABASE 11-2）

**D-20-02 編集案のカテゴリ・タグの列** 反映時に設定するカテゴリ・タグは `wordpress_category_ids` / `wordpress_tag_ids`（WordPress IDの一覧。JSON）、アイキャッチ画像は `wordpress_featured_media_id` とする（D-02-02 の命名）。既存記事の更新では、DBの現在の値から変わる項目だけを送る。

**D-20-03 WordPress側の拡張の判定結果の保存** 判定結果は `blog_credentials.connector_extension` に保存し、登録時・認証情報の更新時・接続確認時に更新する。

**D-20-04 競合の判定** 作業中の編集案がある記事は、WordPressの `modified_gmt` と編集案の基準の版（`base_wordpress_modified_gmt`）が異なる場合に競合とする（同期・反映直前とも同じ規則）。関連の付け替え（削除されたカテゴリ等による取得し直し）で版が変わらない場合は、競合とせずに取り込む。競合の解消の「編集案で上書きする」は、DBと基準の版を最新にしてから、通常の反映の確認画面へ進む。

**D-20-05 反映と同期の排他** 反映・競合の解消は、同期と同じブログ単位のロックの中で行う。同期中に反映しようとした場合は、待たずに（5秒で）中止し、画面で知らせる。回復処理は同期のロックの中で行う。

**D-20-06 HTTP 5xx の扱い** 反映の送信に対してWordPressが 5xx を返した場合は、処理が途中まで進んだ可能性があるため `unknown`（結果が不明）とし、人が確認する。4xx は `failed` とする。

**D-20-07 本文からの抽出の対象** 内部リンクは、ブログのホームURLと同じサイトの絶対URLと `/` で始まるパスを対象とし、管理画面・アップロードしたファイル・フィード等のパスを除く。本文中のメディアは、同じサイトの画像だけを対象とする（アフィリエイトの計測用の画像を除く）。抽出の仕組みを入れる前に取り込んだ記事は、`php artisan articles:extract` で抽出する。実データ（si-note）では、内部リンク509件のうち458件を記事に照合できた。照合できないものには、`xxx.html` の仮のリンク（37件）と、カテゴリのページへのリンクが含まれる。

**D-20-08 公開の確認** 反映の後に記事が公開の状態（`publish`・`future`）になる場合は、公開済みの記事の更新を含めて、承認とは別に「公開されることの確認」を求める（ARCHITECTURE 18-2 の段階3）。予約投稿（日時の指定）は、編集案の画面では扱わない。

**D-20-09 記事種類の選択肢** 記事種類・細分類は、ブログの品質基準のブログ別の定義（`article-types.md` の「1.」「1-1.」の表の値）から選ばせ、それ以外の値を受け付けない。定義がないブログでは自由入力とする。

**D-20-10 画面の構成** 記事・編集案・反映の確認・競合の解消は `Controllers\Articles`（ルート名 `articles.*`・`drafts.*`）、反映記録は `Controllers\Push`（`push-operations.*`）、カテゴリ・タグ・メディアの更新・削除は `Controllers\Terms`（`terms.*`）とする。反映の処理は、共通の処理（`PushOperationRunner`）・記事（`ArticlePushService`）・カテゴリ等（`TermPushService`）・回復処理（`PushRecoveryService`）に分ける。

**D-20-11 WordPress側の拡張のファイル** `Theme/Theme-SI-Original` に `functions.php` と `inc/blogos-connector.php` を作成した（このテーマのフォルダには、それまで `style.css` と `assets` だけがあり、Gitの管理下にない）。si-note は STINGER8 で運用しているため、拡張は無効のままである。

**D-20-12 実際の反映の確認** 実際のブログへの書き込みの確認は、既存の記事に触れず、テスト記事を公開しない方法（下書きの作成 → 更新 → ゴミ箱 → 完全削除）で行う。

### 項目21：段階5（Google連携の作り直し）で決めた事項（2026-09-26）

**D-21-01 認証方式** GA4・Search Console・AdSense とも OAuth（利用者のGoogleアカウントでのログイン）に統一する。BlogOSの画面からログインし、トークンは `google_accounts` に暗号化して保存する。サービスアカウントは使わない。OAuthの同意画面が「テスト」の状態では更新用のトークンが7日で失効するため、「本番」にしておく。

**D-21-02 GA4の粒度** ページ×日の指標に加えて、ページ×流入元（既定のチャネルグループ）×日の指標を保存する。ブログ全体の日ごとの指標も保存する（ユーザー数はページ単位の値を足し合わせられないため）。

**D-21-03 Search Consoleの粒度** ページ×日と、ページ×検索クエリ×日を保存する。ブログ全体の日ごとの指標も保存する（Googleがプライバシーのために省くクエリがあり、クエリ別の合計はページ別の合計と一致しないため）。

**D-21-04 AdSenseの粒度** ブログ（ドメイン）×日の収益の指標を保存する。AdSense APIがページ単位の集計を返す場合は、ページ×日も保存する（実装時に確認する）。

**D-21-05 保存期間** Googleのデータは無期限に保存する。量はDB確認画面で確認し、必要になったら見直す。

**D-21-06 Google APIの呼び出し方** Google APIは、WordPressと同じく、LaravelのHTTPクライアントで REST API を呼ぶ（`app/Clients/Google`）。Googleの公式ライブラリは独自のHTTPクライアントを使うため、テストで偽の応答に差し替えられず、証明書の設定（D-18-06）も効かないため。試作で使っていたライブラリ（`google/apiclient`、`google/analytics-data`）は、試作の削除とあわせて外す。

**D-21-07 取得の実行** Googleのデータは、毎日の同期の後（日本時間5:00）に、ブログごとにJobとして取得する。直近の数日は毎回取得し直す。初めて取得するときは、Search Consoleは16か月前から、GA4・AdSenseは同じ期間を取得する。

**D-21-08 過去のURLの照合（最後の部分）** URLから記事を探すときは、現在のパス、履歴の過去の link の順に照合し、それでも見つからない場合は、パスの最後の部分（例：`483.html`、スラッグ）が、ただ1つの記事の最後の部分と一致すれば、その記事とする。カテゴリ・タグ・投稿者・ページ送りのページは対象外とする。si-note ではカテゴリのスラッグを変更しており（`/javascript/form/483.html` → `/js/js-form/483.html`）、BlogOSが履歴を持つ前の過去のURLへのアクセス・リンクを照合するため。Googleの指標と内部リンクの両方に使う（`ArticlePathRepository`）。

**D-21-09 実データでの確認結果** si-note で、GA4（2026-03-19から）・Search Console（2026-03-21から）・AdSense（2025-05-26から）を取得した（初回は約2分）。AdSense のドメインでの絞り込み（`DOMAIN_NAME`）は使える。ページ単位の集計（`PAGE_URL`）は、APIが受け付けても1年分で0行であり、si-note では記事ごとの収益を取得できない。記事ごとの収益の表示は、データがある場合だけ行う（ブログ全体の収益は表示できる）。

### 項目22：段階6（品質評価・BlogOSのAI機能）の実装で決めた事項（2026-09-26）

**D-22-01 品質基準の読み込み** 採点項目・必須条件・配点・判定者・バージョンは、品質基準のファイルの表（キーを `...` で書いた行）から読み込み、コードに書かない。記事種類ごとの対象外は `article-types.md` の「記事種類ごとの採点の扱い」の表、ブログ単位の対象外は `profile.md` の「採点項目の適用」の節で「対象外」を含む行に書いたキーとする（`App\Services\Quality\QualityStandardLoader`）。

**D-22-02 AIの評価での判定者の扱い** AIの評価では、判定者が「人」の採点項目・必須条件を、AIの出力に関係なく「要人間確認」にする。ただし `req.no_misinformation` は「AIは指摘のみ」のため、AIが × とした場合は × を残す（誤りの可能性を人に示すため）。

**D-22-03 評価の確定** 確定できるのは、人の評価で、全ての採点項目と必須条件を ○・△・× で判定したものだけとする。AIの評価は、人が評価するときの初期値にできる（人が見直して、新しい評価として保存する）。

**D-22-04 手動実行の流れと記録** BlogOSが指示文を作る → 利用者がコピーしてChatGPT等で実行する → 回答と、使ったモデル（必須）・利用プラン・推論の深さを貼り付ける → BlogOSが取り込む。回答を読み取れない場合は失敗として記録し（回答は残す）、直した回答を貼り付け直せる。

**D-22-05 出力の形式** 品質診断はJSON（```json のコードブロック）、記事改修・新規記事作成は `=== 見出し ===` で区切った節（タイトル・スラッグ・抜粋・本文・変更点・自己評価・確認が必要な点）とする。長い本文をJSONの文字列にすると、エスケープの誤りが起きやすいため。SEO分析・構成作成は、回答を記録するだけとする（段階0：分析・提案）。

**D-22-06 改修の対象** 既存記事の改修は、作業中の編集案があればその編集案を対象にし（指示文にもその内容を渡す）、なければ記事から編集案を作って取り込む。AIの出力は、変更元 `ai` として編集案の履歴に残す。

**D-22-07 人の修正の量** AIの出力をもとにした編集案を人が修正したら、`human_edited` を true にし、`edit_ratio` を「AIが出力した本文と現在の本文の、行の違いの割合」（0〜1）とする。

**D-22-08 API実行** 実行方式を切り替える仕組み（共通のインターフェースと、手動・APIの2つの実装）を作った。API実行は、OpenAI API の契約の後に実装するまで使えない（実行方式を api にしたモードは、実行時にエラーにする）。

**D-22-09 AI実行テンプレート** `resources/ai/templates/` に、5つの実行モード（SEO分析・構成作成・品質診断・記事改修・新規記事作成）のテンプレート（1.0.0）と README を作成した。各テンプレートの冒頭で、指示文に含める品質基準のファイルを指定する。HTML出力のテンプレートは、`html-rules.md` ができてから作る。あわせて、共通基準の「AI実行テンプレート（未作成）」の記載を削除し、共通基準を 1.0.1 にした（文言の修正）。

**D-22-10 指示文の長さ** 実データ（si-note）での指示文は、約26,000〜55,000文字（品質診断 約35,000、記事改修 約55,000）。ChatGPTの入力の上限に当たる場合は、テンプレートの「品質基準のファイル」を減らして調整する（コードの変更は不要）。

**D-22-11 回答の貼り付け（2026-09-26）** (1) ローカルの `php artisan serve` は、決まった環境変数しか子プロセスへ渡さないため、Windowsでは `TEMP`・`TMP` が渡らず、PHPの一時フォルダが書き込めない場所になる。16KBを超える送信（日本語約5,000文字以上の回答の貼り付け）が「Unable to create temporary file」「POST data can't be buffered」で失われたため、`AppServiceProvider` で `TEMP`・`TMP` を渡す対象に加えた（XServerでは起きない）。(2) ChatGPTの画面からコピーした回答に入る出典の目印（`:contentReference[oaicite:0]{index=0}` など）は、読み取りの前に取り除く。

### 項目23：メタディスクリプション（2026-09-26）

**D-23-01 メタディスクリプションを扱う** 品質基準では、メタディスクリプションを全ての記事種類のテンプレートの2番目に置き（`article-types.md`）、書き方を定め（`writing.md` 3-2）、採点項目 `seo.meta_description`（2点）で評価する。WordPressの標準APIにはないため、SEOプラグイン AIOSEO が投稿・固定ページのAPIに加える項目から取得し、`posts`・`pages` に `meta_description_raw`（記事に設定した説明）と `meta_description_rendered`（実際に出力される説明）を保存する。si-note では、公開済みの投稿のうち10件（Excelの記事）が未設定で、AIOSEOが本文から自動で作った説明が出力されている。

**D-23-02 反映** 編集案のメタディスクリプションは、標準の投稿・固定ページのAPIに `aioseo_meta_data.description` として送る（WORDPRESS_API 31-1）。書き込めることは、si-note で下書きのテスト投稿を使って確認した（テスト投稿は完全に削除した）。

**D-23-03 編集案** 編集案に `meta_description` を持ち、記事から編集案を作るときは、記事に設定した説明を写す（未設定なら空）。空で反映すると、AIOSEOの自動の説明に戻る。

**D-23-04 BlogOSのAI機能** 指示文の記事の情報に、メタディスクリプション（未設定の場合は、自動の説明とともに未設定であること）を含める。記事改修・新規記事作成の出力に「=== メタディスクリプション ===」を加え（テンプレート 1.1.0）、品質診断では `seo.meta_description` をこの値で判定するよう指示する（テンプレート 1.0.1）。

**D-23-05 全件の取得し直し** 保存する項目を増やしたときのため、`php artisan blogs:sync --full`（更新日時に関係なく、全ての記事・メディアの詳細を取得し直す）を加えた。`--now`・`--full` での実行は、実行契機を「手動同期」として記録する。

**D-23-06 差分の判定の修正** 全件の取得し直しで、次の2つの不具合が分かったため直した。(1) `*_rendered` の列（WordPressが作ったHTML・説明）の変化を、変更として履歴に記録していた。記事を編集しなくても、テーマやプラグインで変わるため、D-05-07 のとおり差分の判定と履歴に使わないようにした。(2) MySQLのJSON型はキーの順序を並べ替えて保存するため、メディアの `sizes` が毎回変更と判定されていた。キーの順序をそろえて比べるようにした。直した後の全件の取得し直しでは、変更は0件だった。ローカルの開発用DBには、直す前に記録された履歴（投稿・固定ページの `content_rendered`・`meta_description_rendered`、メディアの `sizes`）が残っている（XServerのDBにはない）。

### 項目24：AIのAPI実行（2026-09-26）

**D-24-01 呼び出し方** OpenAI の Responses API（`POST /v1/responses`）を、LaravelのHTTPクライアントで呼ぶ（`app/Clients/OpenAi`。ライブラリは加えない）。1回の指示文を送るだけで会話は続けないため、OpenAI側に保存させない（`store: false`）。APIキーは全ブログ共通で .env の `OPENAI_API_KEY` に置く。

**D-24-02 切り替え** 実行方式（手動／API）は、AI実行の画面で実行ごとに選ぶ（初期値は `config/blogos.php` の `ai.methods`。当面は全モードで手動）。API実行では、モデルと推論の深さも選ぶ（初期値は `ai.api.defaults`：全モード gpt-6-sol、SEO分析・構成作成は low、品質診断・記事改修・新規記事作成は medium）。選べるのは gpt-6-luna・gpt-6-sol・gpt-6-astra と、推論の深さ none・low・medium・high（費用がかさむ xhigh・max は選べない。gpt-6-astra は none に対応していない）。

**D-24-03 費用** 料金（1Mトークンあたりの米ドル。2026-09-26 に公式の料金表で確認）は設定に持ち、実行ごとに費用の目安を記録する（キャッシュが効いた入力は安い単価、推論のトークンは出力の単価）。実行の前に「今月（日本時間の月初から）の費用の目安＋今回の最大の費用（入力は文字数をトークン数とみなし、出力は上限いっぱい）」が月の上限（`BLOGOS_AI_MONTHLY_BUDGET_USD`、初期値 $10）を超えるなら実行しない。1回の出力（推論を含む）の上限は 48,000 トークン。OpenAI側の上限・通知とは別に、BlogOSでも確かめる。

**D-24-04 失敗と実行し直し** 料金がかかるため、Jobは自動で再実行しない。失敗（通信エラー・HTTPエラー・出力の上限での打ち切り・取り込めない出力）は実行記録に残し、課金された分の費用も記録する。人が画面から「同じ指示文でもう一度実行」すると、新しい実行記録を作る（前の記録の費用は残す）。同じJobが2回動いても、APIは1回だけ呼ぶ（実行記録の `started_at` で印を付ける）。Queueの `retry_after` は、最も長いJob（1800秒）より長い1900秒にした（短いと、処理中のJobを別の `queue:work` がもう一度取り出すため）。

**D-24-05 接続の確認** `php artisan ai:check` で、短い指示を1回だけ送り、APIキーが使えるか確かめる（gpt-6-luna、費用は $0.001 未満、実行記録には残さない）。テストでは OpenAI API を呼ばない（`phpunit.xml` でAPIキーを空にし、`Http::fake` を使う）。

**D-24-06 実データでの確認** 利用者が OpenAI API を契約し、手動実行（ChatGPT Free・GPT-5.6 Luna・Instant）で品質診断した2記事を、API実行で比べた。記事1：手動 42.0点・gpt-6-sol medium 36.3点・gpt-6-luna medium 38.6点。記事2：手動 61.3点・sol 56.3点・luna 61.3点。1回の費用の目安は sol 約$0.07、luna 約$0.004（入力は文字数の約0.6倍のトークン、出力は約4,000〜5,000トークン、1回35秒前後）。

### 項目25：まとめて実行と、条件による自動の再評価（2026-09-26）

**D-25-01 標準のモデル** 当面は gpt-6-luna（推論の深さ medium）を全ての実行モードの標準にする（D-24-06 の比較で、普段使う ChatGPT と同じ系統で、点数も近く、費用は sol の約1/17のため）。gpt-6-sol は、実行ごとに選べるようにしておき、luna の評価は良いのにアクセス・収益が伸びない記事の見直しや、記事の作成・改修で人の修正の量が多い場合に使う。品質診断の点数の推移を比べるときは、同じモデルの評価どうしで比べる。

**D-25-02 自動実行の範囲（D-07-02 の変更）** D-07-02（人が画面で実行したときだけ動かす）を、次のとおり変える。(1) まとめて実行：人が画面から、品質診断・記事改修を、選んだ記事に1記事ずつAPI実行する（人の操作がきっかけのため、D-07-02 の範囲内）。(2) 条件による自動の再評価：ブログのAIの設定で有効にした場合だけ、毎日（日本時間6:00）、再評価の条件に当てはまる記事を品質診断する。自動で行うのは品質診断（段階0）だけで、記事の改修（段階1）と反映は自動で行わない（D-07-01 は変えない）。自動の再評価は初期値を無効にし、有効・無効と、使うモデル・推論の深さ（初期値 gpt-6-luna・medium）をブログごとに画面で設定する。1記事ずつの実行（手動・API）は、これまでどおり使える。

**D-25-03 まとめて実行の動き** 対象は公開中の投稿・固定ページ。品質診断は「全て」「未評価」「再評価の条件に当てはまる」「最新の評価の点数が基準に満たない」から、記事改修は「点数が基準に満たない」（初期値 90点未満、改修範囲は初期値 軽微）から選ぶ。記事ごとにJobを登録し、Queueの処理で1記事ずつ実行する（記事ごとにAI実行記録を作る）。待機中・実行中の記事は、別のまとめて実行の対象にしない。APIキーがない・月の費用の上限を超える場合は、残りの記事を実行せずに止める（`stopped`）。人が取り消すと、待機中の記事は実行しない（実行中の記事は最後まで実行する）。費用の目安は、同じ実行モード・モデルの過去のAPI実行の平均から計算して、実行前に表示する。

**D-25-04 再評価の条件** 記事が変わっていなければ、再評価しても点数の違いはAIのぶれだけになるため、毎週などの一律の再評価はしない。記事ごとの最新の評価（編集案の評価を除く。人の評価を含む）と比べ、次のいずれかに当てはまる記事を再評価する（複数に当てはまる場合は先の理由を記録し、この順に優先する）。未評価 / 1. 評価した後に記事が更新された（`wordpress_modified_gmt`） / 2. 品質基準（共通基準・ブログ別の定義）または品質診断のテンプレートのバージョンが変わった / 3. この記事へのリンクの数が、評価した時点（`article_evaluations.inbound_link_count`）から変わった（孤立記事・導線の判定が変わるため。この列を記録していない以前の評価は比べない） / 4. アクセスが落ちた：直近28日（Googleの数値が確定しない直近3日を除く）の Search Console のクリック数または GA4 の表示回数が、その前の28日より30%以上減った（前の期間がクリック20・表示50未満の記事は、ぶれが大きいため見ない。前回の評価から28日以上たった記事だけ） / 5. 前回の評価から90日が過ぎた。自動の再評価は1日にブログごと30件まで（超えた分は翌日以降）。数値は `config/blogos.php` の `ai.auto_reevaluation` で変えられる。AdSense の記事ごとの収益は取得できないため（D-21-09）、収益は条件に含めない。

**D-25-05 コマンド** `php artisan ai:auto-reevaluate`（毎日のcron。`--dry-run` で対象の記事と理由を表示するだけ）。実データ（si-note）では、公開中の記事のうち179件が未評価として対象になった（評価済みの2記事を除く）。

### 項目26：診断の後の編集案の作成（2026-09-26）

**D-26-01 流れ** 「評価 → 人が改修を実行 → 人が編集案を確認」を、「評価 → 自動で編集案を作成 → 人が編集案を確認」にする。品質診断のまとめて実行（手動・自動の再評価）で、全ての記事の診断が終わったら、基準に満たない記事（その診断の点数が基準未満、または必須条件を満たさない）の記事改修を、続けてまとめて実行する（`ai_batches.parent_batch_id` で元の品質診断にひも付け、対象は `after_diagnosis`）。1記事ずつの品質診断では行わない（結果を見て人が改修を実行する）。

**D-26-02 D-07-01 との関係** 編集案の作成は段階1のため、AIが行ってよい範囲のまま。自動の再評価の後の編集案の作成は、人の操作をきっかけにしない段階1になるため、ブログのAIの設定で有効・無効を切り替えられるようにした（`blog_ai_settings.auto_revision_enabled`。自動の再評価そのものが初期値で無効のため、こちらの初期値は有効）。WordPressへの反映（段階2）は、これまでどおり人が編集案を確認して行う。

**D-26-03 人の作業を上書きしない** まとめて実行の記事改修（診断の後の作成を含む）では、作業中の編集案がある記事は改修しない（「実行しない」として理由を記録する）。1記事ずつの改修では、これまでどおり作業中の編集案を改修する（D-22-06。人が画面で選んで実行するため）。

**D-26-04 設定** 基準の初期値は受け入れの目安の点数（90点。D-07-03）、改修範囲は軽微、モデル・推論の深さは記事改修の標準（gpt-6-luna・medium）。手動のまとめて実行では、実行ごとに画面で変えられる（初期値で有効）。自動の再評価では、基準と改修範囲は初期値のまま、モデル・推論の深さをブログのAIの設定で変えられる。費用の上限・取り消しで品質診断が途中で止まった場合は、編集案を作らない。

### 項目27：改修後の診断・改修範囲の自動判別・管理情報の案（2026-09-26）

**D-27-01 改修の後の編集案の品質診断** まとめて実行の記事改修（診断の後の作成を含む）では、改修でできた編集案を続けて品質診断し、改修前（記事の最新の評価）と改修後（編集案の評価）の点数を `ai_batch_items.score_before`・`score_after` に記録する。モデルは、元の品質診断のまとめて実行と同じもの（なければ品質診断の標準）を使い、点数を同じ条件で比べられるようにする。まとめて実行の結果の画面と、編集案の画面（記事の最新の評価と、編集案の評価）で確認できる。編集案の診断から、さらに改修が続くことはない。1記事ずつの改修では、これまでどおり人が編集案の画面から品質診断を実行する。

**D-27-02 改修範囲の自動判別（D-06-01 の補足）** まとめて実行の記事改修と、自動の再評価の後の改修で、改修範囲に「点数で自動判別」を選べるようにし、初期値にした。改修前の点数が70点以上なら軽微な改善、40点以上なら構成の見直し、それ未満なら全面改修にする（点数がなければ軽微な改善。基準は `config/blogos.php` の `ai.revision_scope_by_score`）。D-06-01 の「全面改修は人が指定した場合だけ」は、人がこの自動判別を選んだこと（手動のまとめて実行の画面、または自動の再評価のAIの設定）を人の指定とみなす。判別した改修範囲は、記事ごとに `ai_batch_items.revision_scope` と AI実行記録に残す。自動の再評価の後の改修範囲は、ブログのAIの設定（`blog_ai_settings.auto_revision_scope`）で自動判別・軽微・構成の見直し・全面改修から選ぶ。

**D-27-03 記事の管理情報の案** 記事種類・細分類・キーワード・検索意図が登録されていないと、採点が全ての項目を対象にし（記事種類ごとの対象外が効かない）、改修でキーワードがずれるおそれがあるため、AIで案を作り、人が確認して登録する仕組みを作った。実行モード「管理情報の案」（テンプレート `management_suggestion.md` 1.0.0、標準 gpt-6-luna・medium）で、記事の内容・タイトル・Search Console の検索クエリから案を作り、`article_management_suggestions` に確認待ちとして保存する（段階0。記事の管理情報は変えない）。記事種類・細分類は、ブログ別の定義にない値を空にする。同じ記事の新しい案を作ると、前の確認待ちの案は「新しい案に置き換え」にする。「管理情報の案の確認」の画面で、人が値を直してから、チェックした案をまとめて登録・不採用にする。登録は管理情報の履歴に、変更元 `ai`・登録した人として記録する。まとめて実行の対象は「管理情報（記事種類とメインキーワード）が未登録の記事」または「全て」で、確認待ちの案がある記事は除く。1記事ずつも記事の画面から作れる。実データ（si-note）では、指示文は約22,500文字で、公開中の181件すべてが未登録だった。

### 項目28：編集案のプレビュー（2026-09-27）

**D-28-01 方式** 編集案の画面から、左に変更前（WordPressの今の記事）、右に編集案を、実際のサイトの表示で並べて比べる。正確な表示のため、WordPress自身に表示させる（案2）。WordPress側の拡張（`Theme-SI-Original` の `inc/blogos-connector.php`）に、保存せずに渡した内容で表示する仕組みを加えた（WORDPRESS_API 25-2）。表示するのは保存済みの編集案。

**D-28-02 アクセス解析・広告・表示回数に数えない** BlogOSのサーバーが表示用のURLのページを取得し、スクリプト・noscript・イベント属性を取り除いてから、BlogOSの画面の枠（iframe）で表示する。枠の中身には `Content-Security-Policy: script-src 'none'` を付け、スクリプトを一切動かさない。そのため、GA4・AdSense には数えられない（AdSense の広告を不正に表示させることにもならない）。WordPress側でも、プレビューの表示はテーマの表示回数（`post_views_count`）に数えない。スクリプトで動く部分（広告・コードのコピーのボタン・メニューの開閉など）は表示されない。

**D-28-03 表示の形** PC表示（幅1200px）とスマホ表示（幅390px。スマートフォンのブラウザの名乗りで取得し、テーマのスマホ用の表示にする）を切り替えられる。枠の幅に合わせて縮めて表示し、左右のスクロールを連動できる。リンクは新しいタブで開く。新規記事は、同じ種類の最新の公開済みの記事を土台にし、タイトル・本文・抜粋だけを差し替える（カテゴリ・日付・関連記事などは土台の記事のもの）。WordPressが返した表示用のURLが、ブログのURLでなければ取得しない。

### 項目29：日本語のスラッグ（2026-09-27）

**D-29-01 保存と表示** WordPress は日本語のスラッグを URL 用に符号化した形（例：`%e3%83%87%e3%83%bc%e3%82%bf`）で保存し、API でもその形で返す。BlogOS は、WordPress 由来のテーブル（`posts`・`pages`・`tags` 等の `slug`）にはその形のまま保存し（同期の差分の判定のため）、画面では読める形に戻して表示する（`App\Support\Slug::display`）。DB確認の画面は、保存した値と、読める形を並べて表示する。si-note では、投稿169件・タグ2件・メディア1件が日本語のスラッグだった。

**D-29-02 編集と反映** 編集案には読める形で写す（WordPress に送ると、WordPress が符号化する）。反映の前の比較・カテゴリとタグの更新の比較・競合の判定・完全削除の確認の入力では、符号化した形と読める形、大文字と小文字の違いを同じとみなす（`Slug::same`）。以前に作った編集案（符号化した形のまま）も、画面では読める形で表示し、変えていなければ反映で送らない。

### 項目30：収益用の教材（2026-09-27）

**D-30-01 教材の登録** 記事で紹介する教材（書籍・Udemy・スクール）を `materials` に登録する。書籍は Amazon と楽天の2つのアフィリエイトのリンク（もしも経由）、Udemy・スクールは1つのリンクを持つ。リンクは URL か、`<a href>` を含むHTML（もしもの管理画面でコピーしたもの）で入力でき、URL にして保存する。記事との照合のため、同じ教材の別のリンク（`extra_urls`）と、アフィリエイトではない商品ページ（`product_url`）も持てる。書籍の ASIN・ISBN は、Amazon のリンクから分かれば補う。状態は「使う／使わない」。記事で使っている教材は削除せず「使わない」にする。

**D-30-02 記事との照合** 記事の本文にある、アフィリエイトのサービスを経由するリンク（もしも・楽天アフィリエイト・Udemy の紹介リンク・Amazon の紹介リンク）を読み取り、登録した教材と照合して、記事で使っている教材を `article_materials` に記録する（`App\Services\Materials\MaterialLinkService`）。リンクは、書き方やもしもの `a_id` が違っても同じ教材と分かる識別子で比べる（もしもの遷移先の ASIN・楽天ブックスの番号・Udemy の紹介リンクの記号など。`App\Support\AffiliateLink::key`）。照合は、同期で本文を取り込むたびと、教材を登録・更新したときに行う。本文からなくなった教材の記録は消す（人が登録した記録は残す）。別のサイトへの普通のリンク（si-note の snnsk.com の Excel 講座など）は、教材として扱わない（人の判断）。

**D-30-03 既存のリンクからの登録** 既存の記事にあるリンクを教材ごとにまとめて表示し、人が名前・種類を確かめて登録できる。同じ見出しの下にある「Amazonで見る」「楽天で見る」は同じ書籍、別の記事で組み合わせて使われているリンクも同じ教材とみなす（リンクの文字が書名のときは書名ごと）。Udemy は講座名が同じならリンクが違っても同じ講座とみなす。実データ（si-note）では、書籍19件・Udemy6件・スクール4件（DMM WEBCAMP 2件・AWSの問題集2件）が見つかった。JavaScript の記事のほぼ全部（約125件）が、同じ書籍2冊・Udemy 2講座・スクール1件を紹介していた。

**D-30-04 選ぶための情報と、AIによる調査** 記事に合う教材を選ぶため、教材に、カテゴリ（ブログのカテゴリ）・分野の語句・対象のバージョン・対象のレベル・向いている場面（品質基準の「紹介する場面」を値にしたもの）・学べる内容・向いている人／向いていない人・メリット・注意点・出版日（Udemy は最終更新日）・版・前の版（`previous_material_id`）を持たせる。これらは、実行モード「教材の調査」（`material_research.md`）でAIが調べ、案（`material_suggestions`）として保存し、人が写す項目を選んで教材に写す。調べ方は3つを組み合わせる：(A) Web検索（OpenAI の `web_search`。API実行だけ。1回の実行で8回まで。検索の回数と料金を実行記録に残し、月の費用の上限の判定に含める）、(B) 販売サイト等のページの文章の貼り付け（サイトごとに形式が違っても、決まった項目に当てはめさせ、ページにない項目は空にさせる）、(C) 書籍は楽天ブックス書籍検索API（楽天ウェブサービスのアプリID `RAKUTEN_APPLICATION_ID`。未設定なら使わない）の結果を指示文に入れる。価格は保存しない（スクールだけ、費用の目安と確認した日を持つ）。

**D-30-05 新しい教材の候補** 実行モード「教材の候補探し」（`material_discovery.md`）で、カテゴリを指定し、そのカテゴリの記事のタイトルを渡して、登録済みでない教材の候補をAIに探させる。候補はアフィリエイトのリンクを含めず、人が内容を確かめ、もしも・Udemy でリンクを作って貼り付けてから登録する。登録済みの教材・確認待ちの候補と、ISBN・商品ページ・名前が同じものは除く。

**D-30-06 二段階の判別** 記事に合う教材は、一段目でBlogOSが機械的に候補を絞り（記事のカテゴリとその親のカテゴリ、タイトル・キーワード・カテゴリ名・タグと、教材のカテゴリ・分野の語句の一致。親ロードマップは紹介しない、子ロードマップは体系的に学べる教材だけ。候補は8件まで。`App\Services\Materials\MaterialMatcher`）、二段目でAIが品質基準に照らして使うか・どれを使うかを判断する（0件も正しい答えとする）。古い教材も一段目では除かない（旧バージョンの記事があるため）。記事の対象のバージョンを管理情報（`article_managements.target_versions`）に持たせ、管理情報の案（1.1.0）でAIに案を出させる。記事改修・新規記事作成への組み込み（本文には目印だけを書かせ、BlogOSがリンクのHTMLに置き換える）は、HTMLのルール（`html-rules.md`）と一緒に行う。

**D-30-07 見直しと定期チェック** 教材を「使わない」にした・新しい版を登録した・教材の情報を更新した・記事が更新された（WordPress の更新日時）場合に、その教材を使う記事を「見直しが必要」にする（`article_materials.reviewed_at` との比較）。ただし、情報が空だった教材に初めて情報を入れた場合は対象にしない（既存のリンクを登録して調べたときに、全記事が対象になるのを避けるため）。実行モード「記事の教材の見直し」（`material_review.md`）で、AIが今の教材ごとに「このまま／差し替え／外す」と追加の候補を判断し（`article_material_reviews`）、人が確認する。記事は自動では変えず、差し替えは記事の改修で行う。まとめて実行でも見直せる。教材の定期チェックは、AIの設定で有効にしたブログだけ、毎日6:30に、前回の調査から6か月が過ぎた教材を1日5件まで調べ直す（Web検索を使うAPI実行）。新しい版・後継・同じ著者の関連の教材は候補に、情報の変化は情報の案になる。

**D-30-08 品質基準の変更（共通基準・si-note 1.1.0）** 人の判断により、「読んでいない書籍を推奨しない」「内容を確認せずに紹介しない」「実際に内容を確認していないものを推奨しない」を外し、記事の内容に沿った教材として、公開されている情報に基づいて紹介し、読んだ・受講したかのような書き方をしないことにした（`common/writing.md` 7-3、`si-note/tech-content.md` 5-2・5-3）。広告であることの表示（ステマ規制）を追加した（`common/writing.md` 7-4。文言・位置は `html-rules.md` で決める）。紹介する教材の選び方と数の上限（集客記事・子ロードマップは書籍2件・Udemy2件・スクール1件まで）を追加した（`si-note/tech-content.md` 5-6）。採点の項目は変えていないが、基準の内容を変えたためマイナーバージョンを上げた。バージョンが変わったため、評価済みの記事は「再評価の条件（2）」に当てはまる。

**D-30-09 書籍の商品ページ（2026-09-28）** 書籍は、Amazon と楽天ブックスで商品ページのURLが違うため、`amazon_product_url`・`rakuten_product_url` を別に持つ（人の指摘）。空なら、アフィリエイトのリンク（もしも）の遷移先から補う（`https://www.amazon.co.jp/dp/ASIN`・`https://books.rakuten.co.jp/rb/番号/` の形にそろえる）。`product_url` は、Udemy の講座ページ・スクールの公式サイト・書籍の出版社のページに使う。Udemy・スクールも、リンクに遷移先が入っていれば（もしも経由など）、空の `product_url` に補う。AIの案で `product_url` に Amazon・楽天のページが入っていた場合は、それぞれの欄に分ける。教材の調査・候補探しのテンプレートを 1.1.0 にした（出力に2つの欄を追加）。登録済みの教材は、Migration で補った（si-note：書籍の Amazon 9件・楽天19件、スクール2件）。

**D-30-10 AIの回答のJSONの書き間違いと、取り込み直し（2026-09-28）** 教材の調査の実行で、AIの回答のJSONに、閉じかっこの直前の余分な「,」があり、取り込めなかった。JSONを読み取るすべての実行モード（品質診断・管理情報の案・教材）で、この書き間違いだけは直してから読み取る（文字列の中は変えない）。あわせて、回答はあるが取り込めずに失敗したAPI実行は、AI実行記録の画面から、保存済みの回答で取り込み直せるようにした（APIは呼ばないため、料金はかからない）。

### 項目31：API実行の費用の計算（2026-09-28）

**D-31-01 料金表の直し** BlogOS の費用の目安（$3.23）が、実際に使った額（$10 − 残高 $6.43 = $3.57）より約1割少なかった。OpenAI の Usage の画面と比べると、入力のトークン数は一致しており（差は記録していない接続の確認 `ai:check` の1回・16トークンだけ）、原因は料金表の漏れだった。公式のモデルのページ（2026-09-28 に確認）のとおり、次を加えた。(1) キャッシュの書き込み：キャッシュされていない入力は、OpenAI が自動でキャッシュに書き込み、入力の1.25倍の料金になる（luna $0.125・sol $2.50・astra $12.50 / 1M。1,024トークン未満の入力はキャッシュされないため入力の料金）。(2) 長い入力：1回の入力が272,000トークンを超えたら、その1回すべてを 入力・キャッシュは2倍、出力は1.5倍。(3) Web検索は、検索の動作（`action.type` が `search`）だけを数える（ページを開く・ページの中を探す動作は料金の対象ではない。OpenAI の画面では6回、BlogOS は8回と数えていた）。直した計算では $3.5951 で、実際の額との差は約 $0.025（うち $0.02 は以前の数え方の Web検索）。

**D-31-02 記録の計算し直し** `ai:recalculate-costs`（`--dry-run` あり）で、保存済みのトークン数から費用の目安を計算し直した（730件）。料金表の設定の誤りを直したときだけ使い、OpenAI が料金を変えた場合は使わない（過去の実行は、その時の料金で請求されているため）。

**D-31-03 料金表の毎日の照合** 料金の変更に追いつくため、料金表を DB（`ai_prices`）に移し（`config/blogos.php` の値は初期値と、料金表にないモデルの値）、毎日4:30に `ai:check-prices` で OpenAI の公式のページと照合する。モデルごとのページ（入力・キャッシュ済みの入力・キャッシュの書き込み・出力、長い入力の規則）と、料金ページ（Web検索 `Web search (all models) … / 1k calls`）を、AIを使わずに読んで料金の部分だけを取り出す（料金はかからない）。API実行のたびには照合しない（ページが大きく実行が遅くなり、OpenAI のサイトが読めないと BlogOS の実行まで止まるため。料金の変更は頻繁ではない）。値上がりは自動で反映する（目安が高めになる方向で、上限の判定は安全側のため）。値下がりは、ページの読み違いで使いすぎを止められなくなるのを避けるため、AIの設定の画面で人が確認して反映する（反映しないこともできる。公式のページが元の値に戻ったら、確認待ちは不要にする）。ページから料金を読み取れない・ありえない値のときは、今の料金表のままにする。変更は `ai_price_changes`、照合の結果は `ai_price_checks` に記録し、確認待ち・読み取れなかった料金・直近7日の変更を、トップページとAIの設定の画面で知らせる。

**D-31-04 OpenAI の残高の見込み（D-07-08 の見直し）** OpenAI の API は前払い（チャージした残高から引かれる）で、課金は月に数回のことも、数か月に1回のこともあるため、月の支出の上限（固定の $10）だけでは判断できない。BlogOS から OpenAI の残高は取得できず（管理者用のキーが必要なため使わない）、課金もできないため、人が OpenAI の画面で見た残高（Credit balance）と、課金した額を「AIの費用と残高」の画面で登録する（`ai_credit_entries`）。残高の見込み ＝ 最後に登録した残高 ＋ その後の課金 − その後のAPI実行の費用の目安。見込みが $3（`BLOGOS_AI_CREDIT_WARNING_USD`）以下で画面（トップページ・AIの各画面）で知らせ、「見込み − 今回の最大の費用」が残しておく額 $0.50（`BLOGOS_AI_CREDIT_RESERVE_USD`。見込みのずれへの備え）を下回るならAPI実行をしない（残しておく額の2倍以下で「止まっている、またはまもなく止まる」と知らせる）。残高が未登録なら止めずに、登録を促す。実際の残高を登録すると、その時点の見込みとの差を記録し、見込みは実際の残高から計算し直す（ずれは自動で直る）。30日以上登録していなければ、照合を促す。ずれが大きいときに原因を調べられるよう、OpenAI の Usage の画面と同じ単位（UTC の日付・モデルごとの Requests・Input tokens・Output tokens・Web Searches）で BlogOS の記録を表示する。月の支出の上限（`BLOGOS_AI_MONTHLY_BUDGET_USD`）は任意にし、空なら設けない。

### 項目32：記事で使う画像（2026-09-28）

**D-32-01 種類ごとの作り方** 品質基準で多くの記事に図解・画面例が必要なため、記事の改修・作成に組み込む前に、画像の仕組みを用意した（`images`）。種類ごとに作り方を分ける。図解（フロー図・構造図など）は、文章のモデル（gpt-6-luna）が SVG で作る。イラスト（例え話・概念のイメージ）とアイキャッチは、画像モデル（`gpt-image-2.5-flare`。Images API）で作るか、ChatGPT 等で作ってアップロードする。スクリーンショット・実行結果は、人が撮ってアップロードする（AI が作った画面は事実ではないため。実行結果は、今のまま記事の中の文字（コードの枠）で載せる）。実行モード「図の作成」（`image_design.md`）では、AI が図ごとに SVG とイラストのどちらが合うかを理由と一緒に選ぶ（正確さが必要な図は SVG。画像モデルは日本語や矢印の正確さが苦手なため、イラストは文字を入れず、説明はキャプションに書く）。イラストを選び、API実行だった場合は、続けて画像モデルで作る。人が比べたいときは「もう一方の形式でも作る」で別の形式の画像を作り、並べて選ぶ（常に両方は作らない。料金のため）。

**D-32-02 SVG の図の PNG への変換** WordPress は標準では SVG を受け付けず、XServer には日本語のフォントがない可能性が高いため、BlogOS の画面（利用者のブラウザ）で SVG を描いて、2倍の大きさの PNG にして保存する（ボタン1つ。PC の日本語のフォントで描くため文字化けしない）。SVG の元のデータは残し、画面で直せる（直したら PNG にし直す）。AI が作った・人が直した SVG は、保存するときにスクリプト・イベント属性・外部への参照・HTML の埋め込み・DOCTYPE を取り除く（`App\Support\SvgSanitizer`）。画面では SVG を `<img>` で表示する（スクリプトは動かない）。

**D-32-03 アイキャッチ** 今の si-note は、技術ごとの共通の画像（4枚）を使い回しているため、それを続ける。カテゴリごとのアイキャッチ（WordPress のメディア）を登録し（`category_eyecatches`）、子のカテゴリに設定がなければ親のカテゴリの設定を使う。登録の目安として、そのカテゴリの記事でいちばん多く使われているアイキャッチを表示する。画像を作るのは、新しい技術のカテゴリを始めるときだけ。

**D-32-04 確認と WordPress への登録** 画像は案として保存し、ファイル・alt・ファイル名（英小文字・数字・ハイフン）がそろってから人が確認済みにする（品質基準の「alt は必須、ファイル名は内容が分かる名前」）。確認済みの画像を、反映の共通の仕組みで WordPress のメディアに登録する（`POST /wp/v2/media`、ファイルと一緒にタイトル・alt・キャプションを送り、反映記録に残す）。si-note で、テスト画像を登録してすぐ完全削除し、確認した（メディア #3373）。アップロードする画像は、ブラウザで横幅1600pxまでに縮めてから送る。記事の本文への組み込み（目印の置き換え、スクリーンショットの依頼の一覧、新しい記事のアイキャッチの設定）は、HTMLのルールと一緒に行う。

**D-32-05 画像の費用** 画像モデルは、文章の入力 $5・画像の入力 $8・画像の出力 $30 / 1Mトークン（標準の処理）。応答のトークン数から費用を計算し、AI実行記録（`image_generation`）に残して、残高の見込みに含める。実行前は、品質ごとの出力のトークン数の見積もり（low 1,500・medium 4,000・high 12,000）で最大の費用を見て、残高の見込みで判定する。画像モデルの料金も、毎日の料金表の照合の対象にした（料金ページの表）。画像モデルは、OpenAI の組織の本人確認（Organization Verification）が必要な場合があり、そのときは対処を添えて失敗として記録する。新しい契約は要らない（同じ API キー・残高を使う）。

### 項目33：HTMLのルール（2026-09-29）

**D-33-01 基にする記事** si-note の HTML のルール（`resources/quality/blogs/si-note/html-rules.md`）は、投稿（WordPress ID：24）の HTML を基に作る。部品は、今のテーマ（Theme-SI-Note・Theme-SI-Original）の class を使う。確定するまでは、AI実行の指示文に含めない。確定時に、共通基準と si-note のバージョンを 1.2.0 に上げる。

**D-33-02 広告と教材の紹介の位置** 広告（WP QUADS に登録した AdSense の広告ユニット）は、id=1（rectangle-top）を導入文の後、id=2（rectangle-middle）と id=4（rectangle-middle2。長い記事だけ）を本文の H2 の間、id=3（rectangle-bottom）をまとめの前に置く。これに合わせ、共通基準の「導入文の直後・まとめの直前に広告を置かない」を「ファーストビュー（タイトルから導入文まで）に置かない。位置と数はブログ別の定義で定める」に改めた（D-06-06 の変更）。教材の紹介（収益導線・CTA）は FAQ の前に移し、「教材の紹介 → FAQ → 広告 → まとめ」とする（D-14-09 の変更。CTA と広告を連続させないため）。

**D-33-03 BlogOS が入れるもの** 広告のショートコード、広告を含むことの表示（ステマ規制。教材がある記事だけ、記事の冒頭に「本記事にはプロモーション（アフィリエイト広告）を含みます。」）、教材の枠の見出しの「PR」の印は、AI に書かせず BlogOS が入れる（書き忘れ・位置の誤り・文言の揺れを防ぐため）。法律上の規制の対象は広告主だが、ASP の規約で表示が求められる。AdSense の広告は Google が「広告」と表示するため対象にしない。

**D-33-04 既存の記事の書き方の置き換え** 次のものは、記事を改修するときに置き換える。テーマの教材のショートコード（`[aws_book_box_beginner]` など。同じ紹介文を全記事で使う形）は、記事ごとの教材の目印にする（すべて置き換えたら `parts/` を削除する）。FAQ の構造化データ（JSON-LD）は削除する（2023年から、FAQ のリッチリザルトは政府・医療のサイトだけのため）。`/wp-content/img/` の画像は、WordPress のメディアライブラリの画像にする（どの記事で使うかは BlogOS で管理する）。コードの言語の class は、記事の内容の言語にする。

**D-33-05 記事種類ごとの教材の数** 今はどの記事も教材5件（書籍2・Udemy2・スクール1）だが、記事種類の役割に合わせて上限を分ける（`tech-content.md` 5-6）。子ロードマップは、読者が学習計画を立てる場面で、教材を紹介する中心の場所として今のまま（5件まで）。集客記事は、1つの疑問を解決しに来た読者に5件は重く、「押し売りしない」「本文より目立たせない」と衝突しやすいため、合計3件まで（各種類1件、0件も可、スクールは独学でつまずきやすい内容だけ）。親ロードマップは、詳しい教材は子ロードマップにあるため合計3件まで（ステップごとに置く今の設計は続け、子と同じ教材は避ける）。収益記事は、比較の対象の種類ごとに3〜5件（収益記事のルールを作るときに見直す）。あわせて、親・子ロードマップの CTA の記載が今の運用と逆になっていたのを直した（`article-types.md` 2-4・3-4）。

**D-33-06 記事へのリンクの目印** ロードマップ・次に読む記事・関連記事のリンクは、AI に HTML を書かせず、記事の目印（`[[記事:ID]]`）を書かせ、BlogOS が今の URL とタイトルに置き換える。固定ページ 2063 に、投稿24の古いタイトルのリンクが残っていたため。

**D-33-07 残りの部品** 注意の枠は子テーマに `caution-box` を作る（親テーマの STINGER の装飾は使わない）。実行結果は `language-text` のコードの枠にし、画面の結果はスクリーンショットにする。画像のキャプションは使わない。教材の枠に、書籍・Udemy は注意点、スクールは費用・期間の目安と向いていない人を書く（品質基準のデメリットの記載に合わせる）。表に class を付けない。id=4 の広告は、本文 6,000字以上かつ `h2` 6個以上の記事だけ。テーマに見た目・機能がないもの（`pr-note`・`pr-label`・`caution-box`・Prism の autoloader・`summary-box`・`reason`・表の横スクロール）は、`html-rules.md` 6章にまとめ、BlogOS の作業の後のテーマの作業で行う。

**D-33-08 問題集とアフィリエイトのプログラムの状態** 資格の記事で紹介しているオンライン問題集（zero to one。もしも経由）を管理するため、教材の種類に「問題集・オンライン教材」（`question_bank`）を加えた（費用・利用期間を載せる。資格の記事だけ1件まで。`tech-content.md` 5-7、枠は既存の `cert-box`）。あわせて、ASP のプログラム（提携先の広告。もしもは広告 p_id ごと、Udemy・Amazon・楽天はサービスごと）と状態（提携中・申請中・否認・提携終了・未確認）を管理する（`affiliate_programs`）。提携中でないプログラムのリンクしかない教材は、AI の教材の候補から外し、記事で使っている場合は差し替えを促す（画面「アフィリエイトのプログラム」に、提携中でないプログラムのリンクがある記事を出す）。記事のリンクから自動で登録したプログラムは「未確認」とし、今の記事を止めないよう使える扱いにして、人に確認を促す。プログラムに教材の種類を登録すると、リンクから教材を登録するときの種類に使う（スクールとして登録した問題集を直す機能もある）。あわせて、ロードマップの一段目の候補を「体系的に学べる教材」にした（親ロードマップも紹介するため。D-33-05）。

**D-33-09 リンクの定期確認（提携終了の検知）** DMM WEBCAMP（もしも p_id 1000。121記事で使用）の提携が、気づかないうちに終わっていた（リンク先が「お探しのページは見つかりませんでした」）。ASP には提携の状態を取得できる公開の API がないため、BlogOS が週1回（月曜 06:45。`affiliate:check-links`、画面の「リンクを今すぐ確かめる」）、記事で使っているプログラム（提携中・未確認）ごとにリンクを1本だけ開いて確かめる。もしもは、提携が終わった広告のリンクを `/af/www/expiration` へ転送するため、最初の転送先だけを見る（広告主のサイトは開かない。実際の DMM のリンクで確認した）。それ以外（Udemy など）は転送をたどり、行き先がエラーなら疑いとする。クリックの数への影響を小さくするため、プログラムごとに1本・週1回とする。状態は自動では変えず、「提携終了の疑い」としてトップページと画面で知らせ、人が ASP の管理画面で確かめて直す。DMM WEBCAMP を使っている121記事は、記事の改修のときに差し替える（利用者の判断）。

**D-33-10 確定とバージョン** `html-rules.md` を確定し、共通基準と si-note を 1.2.0 に上げた（2026-09-29。広告・CTA の位置、教材の位置・数、問題集、HTML のルールの追加。採点の項目は変えていない）。バージョンが変わったため、評価済みの記事は「再評価の条件（2）」に当てはまる。記事改修・新規記事作成の AI 実行テンプレートへの組み込みは、次の作業（BlogOS の目印の置き換え・広告のショートコードの挿入を含む）で行う。

### 項目34：記事改修・新規記事作成への組み込み（2026-09-29）

**D-34-01 AIの指示文（記事改修・新規記事作成 1.2.0）** 品質基準に `html-rules.md` を加え、本文はブロックエディターのコメントではなく HTML のルールどおりに書かせる。広告のショートコード・広告を含むことの表示・PR の印・FAQ の構造化データは書かせない（BlogOS が入れる・外す）。指示文に、記事の一覧（目印 `[[記事:WordPress の ID]]` 付き。投稿と固定ページの ID は重ならない）、紹介してよい教材の候補（一段目の絞り込みの結果。提携中でない教材は差し替えを促す）、この記事の画像を入れる。出力に「=== 画像の依頼 ===」（JSON の配列）を加えた。新規記事の画面でカテゴリを選べるようにした（教材の候補とアイキャッチに使う）。

**D-34-02 仕上げ（App\Services\Articles\ArticleHtmlFinisher）** AIの出力を編集案に取り込むとき、BlogOS が本文を仕上げる。(1) 古い書き方を外す（FAQ の構造化データ、テーマの教材のショートコード、広告のショートコード、前の表示・PR の印）。(2) 目印を置き換える：`[[教材:ID]]` は提携中のリンク（書籍は Amazon・楽天のボタン）、`[[記事:ID]]` は公開中ならリンク、公開していなければタイトルだけ（コメントで目印を残し、公開後に仕上げ直すとリンクになる）、`[[画像:ID]]` は WordPress のメディアの `img`。(3) 広告を含むことの表示（教材のリンクがある記事の冒頭）、教材の枠の見出しの PR の印、広告（id=1 は最初の本文の H2 の前、id=2 は本文の中ほど、id=4 は長い記事だけ、id=3 は FAQ の後）を入れる。広告の ID・表示の文言・画像の上限は `config/blogos.php` の `article_html`（品質基準のブログ別の定義ごと）に持つ。仕上げで人に伝えることは編集案（`article_drafts.finish_notes`）に残す。編集案の画面の「目印を置き換え直す」で、いつでも仕上げ直せる（画像を WordPress に登録した後など）。

**D-34-03 画像の依頼** AIが依頼した画像は、編集案に結び付けて画像の登録（案）を作る（`images.article_draft_id`）。上限は図解3枚・イラスト1枚（超えた分は作らず、目印を残して人に消してもらう）。図解は費用が小さいため、続けて API で SVG の図を作る（利用者の判断。APIキーがない・残高が足りない場合は作らず、画像の画面の「図を作る」から作る）。イラストは自動では作らず、人が図と比べたいときに画像の画面で作る（AIの依頼の指示文を残す）。スクリーンショットは、編集案の画面に撮影の依頼として出す。

**D-34-04 目印が残っている編集案は反映しない** 置き換えられていない目印（WordPress に登録していない画像など）が本文にあると、読者に目印の文字が見えるため反映しない（利用者の判断）。使わない場合は、人が本文から目印を削除して反映する。

**D-34-05 まだ行わないこと** 収益記事の比較表から教材の解説へのページ内リンクの `id` の付与（最初の収益記事を作るときに作る）、既存の記事の `/wp-content/img/` の画像のメディアライブラリへの移し替え（改修では `<img>` をそのまま残させる）、公開された記事へのリンクの自動の切り替え（今は人が「目印を置き換え直す」を押す。今後の検討事項 5）。

**D-34-06 画像の目印の結び付け（2026-10-01）** 本番の編集案で、画像の案は作られているのに、本文にその画像の目印がない（どこに置く画像か分からない）ものがあった。記事改修・新規記事作成のテンプレートの「画像の依頼」の例の `key` に説明文（「新規1（本文の [[画像:新規1]] と同じ）」）を書いていたため、AI がそれをそのまま写し、本文の `[[画像:新規1]]` を作った画像の目印に付け替えられなかった。例を `"新規1"` だけにし（テンプレート 1.2.7）、読み取りでは key から「新規N」を取り出す（数字だけも「新規N」にする）。すでにできた編集案は、「目印を置き換え直す」で、保存済みの AI の回答の画像の依頼を読み直し、画像の名前（決まらなければ順番）でこの編集案の画像と結び付け直す。まとめて直すコマンド `drafts:repair-image-markers`（一度だけ使う）。

### 項目35：用語の説明の基準（2026-09-29）

**D-35-01 ITに触れたことがない人を基準にする** 作り直した改修案（投稿24）に、用語の補足が1つもなかった。品質基準に説明の対象の定めがなく（「初心者がつまずく用語」だけ）、AIの判断に任されていたため。利用者の判断により、ITに触れたことがない人が理解できない一番の原因は、聞き覚えのないカタカナの用語・英字の略語が説明なしに出てくることであり、このブログの要とする。si-note の想定読者に「ITに触れたことがない人」を明記して書くときの基準にし、`profile.md` 3-5 用語の説明（対象：カタカナの用語・英字の略語・漢字の専門用語。対象外：日常で使う語。迷ったら説明する。記事ごとに初出で説明する。説明の中に説明していない用語を使わない。1文に用語を詰め込まない）を追加した。`reader.terms` は、説明のない用語が1つでもあれば ○ にしない。`html-rules.md` 3-4 を合わせて書き直した。si-note を 1.3.0、記事改修・新規記事作成のテンプレートを 1.2.1 にした（改修では、改修範囲にかかわらず補足を加えさせる）。

**D-35-02 本文にある用語だけを、日常の言葉で説明する** 作り直した改修案（編集案 #186）で、本文に出てこない用語（属性・関数・メソッドなど6語）の補足が作られ、読者が混乱する状態だった。説明の対象を「その記事の本文に実際に出てくる語」に限り、補足の見出しの表記を本文に合わせ、説明文では専門用語を別の専門用語で言い換えない（日常の言葉で書く）ことを明記した（si-note 1.3.1、テンプレート 1.2.2）。あわせて、BlogOS の仕上げで、本文（その補足の枠の外）に出てこない用語の補足を見つけ、編集案の画面で知らせる（「DOM（ドム）」のような括弧・「・」で区切った語は、どれかが本文にあればよい。自動では消さない：表記の揺れで正しい補足を消さないため）。既存の記事の補足46件では誤って知らせるものはなかった。

**D-35-03 決まった形の部品は BlogOS が枠に直す** 親ロードマップ（固定ページ 2204）の改修案で、AIが FAQ を `faq-box` を使わず見出しと段落で書き、テーマの FAQ のデザインが当たらなかった（テーマの CSS は投稿・固定ページのどちらにも当たる。子ロードマップでは枠を使っていた）。ほかにも、まとめの見出しが枠の外にあり、その間に広告が入る、関連記事が枠の外にある、FAQ の見出しが重複する、などのずれがあった。AIに100%守らせるのは難しいため、仕上げで次を直す：枠のない FAQ（「よくある質問」「FAQ」の見出し・質問の h3・回答）を `faq-box` の形にする、`faq-box` の直前の重複した見出しを外す、枠の外の「まとめ」の見出しを `summary-box` に入れる（枠がなければ作る）、見出しとリストだけの「次に読む記事」「関連記事」を `next-article-box`・`related-box` で囲む。`point-box` がない場合は知らせる（内容は作れないため）。広告の判定で「まとめ：…」の見出しもまとめとして扱う。テンプレートを 1.2.3 にし、省略してはいけない枠を明記した。

**D-35-04 教材の紹介が出なかった理由と対策** 作り直した改修案（投稿24・固定ページ 2204・2063）に、教材の紹介が1つもなかった。組み込みは動いていた（指示文に教材の候補が入っていた）が、登録済みの教材29件のうち28件は情報（学べる内容・向いている場面など）を調べておらず名前とリンクだけだったため、AIが品質基準（公開されている情報に基づき推測で書かない）に従って「内容を確認できない」と紹介を外していた。ロードマップは「体系的に学べる」場面の教材だけを候補にするため、候補がなかった。対策：(1) 情報を調べていない教材（学べる内容がない）は、一段目の候補に入れない。(2) 候補の情報は公開情報から調べて人が確認したものであり、その範囲で紹介文を書くこと、「確認できない」を理由に外さないこと、外すのは品質基準の選び方に当てはまる場合だけであることを指示文に明記した（テンプレート 1.2.4）。(3) 教材の紹介がない編集案は、画面で知らせる。教材の情報は、教材の画面の「AIで調べる」（まとめて調べる）で調べ、案を人が確認して登録する。

**D-35-05 本文に出てこない用語の補足を削除する** BlogOS の仕上げ（`ArticleHtmlFinisher`）で、本文（その補足の枠の外）に出てこない用語の補足（`supplement-box`）を、編集案の画面で知らせるのをやめ、削除する（ほぼ全ての記事で多く出て、確かめる手間がかかるため。WordPress への反映は人が確かめてから行うため、自動で消してよい。利用者の判断）。D-35-02 の「自動では消さない」を改める。見分け方は D-35-02 と同じ（括弧・「・」で区切った語は、どれかが本文にあれば残す）。ほかの補足の説明文にだけ出てくる用語の補足は、その補足を消すと本文に出てこなくなるため、消せるものがなくなるまで繰り返す。中に別の div がある形の違う枠は消さない。表記の揺れ（本文と補足の見出しの書き方の違い）で、正しい補足が消えることがある（消したことは知らせないため、編集案のプレビュー（変更前と比較）で確かめる）。html-rules.md の 3-4 の、BlogOS の動きの説明の1文を直した（AI への書き方の決まりは変わらないため、si-note のバージョンは上げない）。

### 項目36：タイトル・メタディスクリプションのルール（2026-09-29）

**D-36-01 基準** si-note の公開中の投稿170件は、91%に【JavaScript入門】などの書き出しがあり、タイトルの長さの中央値は56文字（158件が32文字超）、メタディスクリプションの未設定が10件だった。書き出しの固定そのものは Google の評価を下げないが、検索結果で切れずに見える先頭（パソコンで30〜35文字ほど）を使い、検索された語が後ろに押し出され、同じサイトの記事が並ぶと区別しにくい。利用者の判断により、共通基準 `writing.md` 3-1 に「先頭28文字以内にメインキーワードと検索意図、全体40文字程度まで、似たタイトルにしない」、3-2 に「80〜120文字、先頭50文字ほどに要点、すべての記事に設定、重複させない」を追加した（共通基準 1.3.0）。si-note は `article-types.md` 1-2 に記事種類ごとのタイトルの型を追加し、【〈技術〉入門】はタイトルの最後に置き、【初心者向け】は使わず、ロードマップ・収益記事には付けないことにした（si-note 1.4.0）。記事改修・新規記事作成のテンプレートを 1.2.5 にした。

**D-36-02 BlogOS での確認** AIを使わない機械的な確認（`App\Services\Articles\ArticleTitleChecker`。数値は `config/blogos.php` の `title_checks`）：タイトルの文字数、先頭の【…】、先頭28文字の中のメインキーワード（空白で区切った語ごと。最後の【…】にある語はよい）、メタディスクリプションの未設定・文字数・メインキーワード、ほかの公開中の記事との重複。編集案の画面に出すほか、画面「タイトル・メタディスクリプションの改善の候補」（`articles.titles`）で、公開中の記事を Search Console の直近90日の指標とあわせて一覧にし、掲載順位ごとのクリック率の目安との差（取りこぼしのクリック）の多い順に並べる。

**D-36-03 既存の記事の直し方（検討中）** 利用者の案：インデックス未登録の記事は検索結果に出ていないため、タイトルを変えても失うものがなく、まとめて直して様子を見る。ただし「クロール済み - インデックス未登録」は Google が読んだうえで登録を見送った状態で、タイトルだけでは改善しにくく本文を含む改修が必要。記事ごとの登録状態と理由は、Search Console の URL 検査 API（今の読み取りの権限で使える）で取得できるため、今後の検討事項 14 で取り込んでから、未登録の記事をまとめて改修する案を出した。

### 項目37：インデックスの登録状態（2026-09-29）

**D-37-01 取得の方法** 記事ごとのインデックスの登録状態を、Search Console の URL 検査 API（`urlInspection/index:inspect`）で調べる。今の Google 連携の権限（`webmasters.readonly`）で使え、無料（プロパティごとに1日2,000件まで）。毎日 05:30（`google:inspect-index`）と画面の「今すぐ調べる」（Queue）で、まだ調べていない記事・反映で変わった記事・前に調べてから日数が過ぎた記事（登録済み30日・未登録7日）の順に、1日300件まで調べる。記事ごとに最新の状態を `google_index_statuses` に持ち、分類が変わったら前の分類と日時を残す（改修の効果を追うため）。1日の上限・権限のエラーでは止める。

**D-37-02 分類と改修の方針** coverageState（英語で受け取る）から、登録済み・クロール済み - インデックス未登録（本文の質・独自性・内部リンクを含めた改修）・検出 - インデックス未登録（内部リンクを増やす）・Google が知らない URL・重複・除外・その他に分ける。記事改修の指示文の記事の情報に、登録状態と改修の方針を入れる。画面「インデックスの登録状態」（`google.index-status`）に、分類ごとの件数と、登録済み以外の記事を出す。

**D-37-03 既存の記事の改修** 利用者の判断：今は表示回数の多い記事でも1日3回ほどで、タイトルを変えたときのクリック率の揺れは問題にならないため、全記事をまとめて改修の対象にしてよい（D-36-03 はこれで決定）。記事改修のまとめて実行で、「Google のインデックスに登録されていない記事」と「公開中の全ての記事」を選べるようにした（評価していない記事は、品質基準の全体を見て改修する）。インデックス未登録の記事を先に改修し、登録状態の変化を追う。Google への登録のリクエストは API ではできないため、必要なら Search Console の画面で行う。

### 項目38：WordPress の更新の確認（2026-09-29）

**D-38-01 確認の方法** WordPress 本体・プラグイン・テーマの更新を、BlogOS で毎日（04:45。`wordpress:check-updates`、画面の「今すぐ確認する」）確認する。インストール中のバージョンは、REST API（`/wp/v2/plugins`・`/wp/v2/themes`。BlogOS の WordPress のユーザーに管理者の権限がある）と、公開中の RSS の generator（本体）から読み、WordPress.org の公開の API（無料・登録不要）の最新のバージョンと比べる。WordPress.org で公開停止になったプラグイン（`error: closed`）と、WordPress.org にないもの（自作・有料）も見分ける。結果は `wordpress_components`（ブログごとの最新の状態）に持ち、トップページに更新・公開停止の件数を出す。

**D-38-02 更新は WordPress の管理画面で行う** REST API にはプラグインを更新する機能がなく、テーマの接続部分で更新させると、失敗したときにサイトが表示されなくなり BlogOS からは直せないため、BlogOS は知らせるだけにする。脆弱性のデータベース（Wordfence など）との照合は、必要になったときに検討する。

**D-38-03 si-note の整理** 確認の結果を受けて、利用者が無効のプラグイン（7件）と使っていないテーマを削除した（STINGER8 は Theme-SI-Original の元として残した）。有効な `html-on-pages`（固定ページの URL の末尾に .html を付ける）は、2023-07-24 に WordPress.org で公開停止（ガイドライン違反）になっており、2009年から更新されていない。si-note の固定ページの URL（/js.html、/js/js-basic.html、/contact.html など）はこのプラグインで作られているため、止めると URL が変わりリンク切れになる。同じ処理をテーマ（子テーマ）に移してからプラグインを止める案を出した。

### 項目39：公開された記事へのリンクの切り替え（2026-09-29）

**D-39-01 まだ WordPress にない記事を指す** 記事の目印に `[[記事:下書き123]]`（BlogOS の新規記事の編集案の番号）を加えた。公開されるまではタイトルだけにし、見えない目印 `<!-- blogos:下書き:123 -->` を残す。反映されて WordPress の記事になれば、その記事として扱う。記事改修・新規記事作成の指示文の記事の一覧に、作業中の新規記事の編集案も載せる（子カテゴリの記事・ロードマップの自動作成の前提）。

**D-39-02 公開されたらリンクに切り替える編集案を自動で作る** 同期（毎日・手動）の終わりと、BlogOS から公開の状態で反映に成功したときに、タイトルだけで載せている記事（`<!-- blogos:記事:ID -->`・`<!-- blogos:下書き:ID -->`）のうち、指している記事が公開されたものを探し、記事ごとにリンクに切り替える編集案を作る（`App\Services\Articles\LinkSwitchService`。AIは使わず、仕上げで置き換える。`article_drafts.auto_reason = link_switch`）。作業中の編集案がある記事には作らず、画面で知らせる（人の作業を上書きしないため）。WordPress への反映は、画面「リンクの切り替え」で人が確認してまとめて行う（1回20件まで。BlogOS が人の承認なしに WordPress を変えないため。利用者の判断）。まとめて反映は、この編集案だけにする。

### 項目40：記事の企画（2026-09-29）

**D-40-01 実行モード「記事の企画」** 子カテゴリの、まだ記事にしていない内容（記事の案：タイトル案・キーワード・検索意図・記事種類・ロードマップのステップ・優先度・理由・根拠の URL）と、親カテゴリの、足りない子カテゴリ（名前・スラッグ・範囲・位置・最初に書く記事の案）を、AIに出させる（`topic_planning`。テンプレート 1.0.0）。指示文には、カテゴリの構成と記事の数、親の下全体の記事のタイトルとメインキーワード（重複を避けるため）、作業中の新しい記事、カテゴリのロードマップ（固定ページ〈スラッグ〉.html）の学習のステップ、Search Console の検索語句（子カテゴリはそのカテゴリの記事の語句だけ）を入れる。Web 検索を使う API 実行を標準にする（公式の資料の目次・ほかの入門サイトの範囲と比べて抜けを見つける。1回約 $0.05。利用者の判断）。

**D-40-02 案の確認** 案は `topic_suggestions` に保存し、画面「記事の企画」で人が採用・見送りを選ぶ。同じカテゴリ・同じ種類の確認待ちの案は、企画し直すと置き換える。既存の記事・作業中の新しい記事とメインキーワードが同じ、またはタイトルにメインキーワードの語がすべて含まれる案には「重複の可能性」を付ける（子カテゴリの案は、同じ名前・スラッグのカテゴリ）。記事の案からは、キーワード・記事種類・カテゴリ・企画の理由を入れた状態で新規記事の作成の画面を開ける。子カテゴリの案を採用しても、WordPress のカテゴリはすぐには作らない（空のカテゴリを増やさないため。最初の記事をまとめて公開するときに作る。利用者の判断）。

**D-40-03 AIを使わない手がかり** 同じ画面に、記事の少ないカテゴリ（2件以下）と、記事が合っていない検索語句（直近90日で平均掲載順位が20位より下）を出す。記事のない「基礎」だけのカテゴリ（Java・Python など）と、AWS の記事のないカテゴリは、今後の自動作成で記事を作るため残す（利用者の判断）。

### 項目41：カテゴリの立ち上げ（2026-09-29。(a) ①〜⑤）

**D-41-01 流れ** 今後の検討事項 1〜4（子カテゴリ・記事・子ロードマップ・親ロードマップの自動作成）を、「カテゴリの立ち上げ」としてまとめる（利用者の判断）。①親カテゴリ → ②子カテゴリ（既存の子カテゴリ、または記事の企画で採用した子カテゴリの案）→ ③記事の企画（子カテゴリごとに10件）→ ④記事の編集案（採用した案から API でまとめて作る）→ ⑤子ロードマップの編集案 → ⑥初回の公開（人が選んだ5記事と子ロードマップ。WordPress のカテゴリはこのとき作る）→ ⑦残りの記事の公開（確認できたものから）→ ⑧親ロードマップ。各段階で人が確認・承認する。作る順番は (a) ①〜⑤、(b) ⑥・⑦、(c) ⑧ に分ける。親ロードマップの固定ページは、子ロードマップの URL（/親/子.html）を正しくするため、最初に WordPress の下書きとして作る（(b) で作る）。

**D-41-02 (a) の作り** `category_launches`（親カテゴリ・状態）と `category_launch_children`（既存の子カテゴリ、または子カテゴリの案。子ロードマップの編集案）に持つ。(a) は既存の親カテゴリから始める（新しい親カテゴリを WordPress に作るのは (b)）。③は記事の企画に「立ち上げの子カテゴリ」を渡し、WordPress にまだない子カテゴリでも、名前・スラッグ・範囲で企画させる（案は `topic_suggestions.launch_child_id` で結ぶ）。④は採用した案ごとに新規記事作成を API 実行し（タイトル案・ステップ・同じ子カテゴリの記事の一覧を補足に入れる。作成中の実行は `topic_suggestions.article_generation_id`、できた編集案は `article_draft_id` と `article_drafts.category_launch_child_id`）、残高の見込みなどで止まったら続けない。⑤は、すべての編集案がそろってから、編集案の目印（`[[記事:下書きN]]`）を並べて子ロードマップ（固定ページ・`child_roadmap`）を作らせる。費用の目安は子カテゴリ1つで約 $0.3。記事の企画のテンプレートに、人が提供した情報（補足）が入っていなかったため追加した（1.0.1）。

**D-41-03 (b) ⑥・⑦ 公開** 立ち上げの画面で、子カテゴリごとに公開する記事の編集案と子ロードマップを選び（初回は目印の残っていない5記事、2回目からは残りすべてを初めから選んでおく）、人が承認してまとめて公開する（`App\Services\Topics\CategoryLaunchPublishService`）。(1) WordPress にまだない子カテゴリを作る（`TermPushService::createCategory`。同じスラッグがあれば、それを使う）。(2) 記事の編集案にカテゴリ（とカテゴリのアイキャッチ）を設定し、仕上げ直して（公開済みになった記事へのリンクにする）公開する。(3) 子ロードマップは記事の後に公開し、親ロードマップの固定ページ（スラッグが親カテゴリのスラッグで親のページがないもの）の子のページにする（`article_drafts.wordpress_parent_id`。URL を /親/子.html にするため）。親ロードマップのページがなければ、WordPress の下書き（「〈親〉ロードマップ（準備中）」）として先に作り、⑧で中身を作るための作業中の編集案を残す（`category_launches.parent_roadmap_draft_id`）。先に公開した記事から後に公開した記事へのリンクは、リンクの切り替え（D-39）の編集案になる。新しい技術（親カテゴリ）は、立ち上げの画面から WordPress にカテゴリを作ってから始める（記事のないカテゴリは WordPress の画面には出ない）。

**D-41-04 (c) ⑧ 親ロードマップ** すべての子カテゴリの子ロードマップの編集案がそろってから、立ち上げの画面で作る（API 実行）。親ロードマップの固定ページ（なければ WordPress の下書きとして作る）の記事改修として作る（`CategoryLaunchService::generateParentRoadmap`）。BlogOS が仮に作った「準備中」のページ（WordPress の下書き）は全面改修で html-rules.md 2-1 の親ロードマップを初めから作り、公開中の親ロードマップ（例：/js.html）は構成の見直しで、新しい子ロードマップを学習の順番に合うステップに加える。子ロードマップは `[[記事:下書きN]]`（公開済みならリンク、未公開ならタイトルだけ）、立ち上げ以外の既存の子ロードマップ（親ロードマップの子のページ）は `[[記事:ID]]` で渡す。記事種類は、管理情報がなければ渡した値（`parent_roadmap`）を使う（`PromptBuilder`）。公開は、AI が中身を作った作業中の編集案（「準備中」のまま公開しないため）を、人が確認して「公開する」を押したときだけ行う。公開した時点で、立ち上げの記事・子ロードマップがすべて公開済みなら、立ち上げを「完了」にする。

### 項目42：ブログ全体の内部リンクの確認（2026-09-29）

**D-42-01 判定** 同期で本文から取り出した内部リンク（`internal_links`）から判定する（WordPress・外部のサイトにはアクセスしない。`App\Services\Articles\InternalLinkChecker`）。リンク切れ（ない URL・公開していない記事へのリンク・ないカテゴリの一覧）、古い URL（記事はあるが URL が今と違う。WordPress の転送で開けている）、カテゴリの一覧へのリンク（ロードマップのページがある場合だけ）、孤立記事（公開中のほかの記事からリンクされていない投稿・ロードマップのページ）、ロードマップに載っていない投稿（カテゴリの子ロードマップからリンクされていない）、内部リンクがない投稿（参考）。トップ・タグ・投稿者などの一覧へのリンクは問題にしない。ロードマップのページは、カテゴリの立ち上げ（D-41）・テーマのパンくずと同じ決まりで探す。画面は「内部リンクの確認」（/links/check）、トップページにリンク切れの件数を出す。si-note では、リンク切れ42件（ほとんどが仮の `xxx.html`）・古い URL 2件・カテゴリの一覧 2件・孤立記事69件だった。

**D-42-02 直し方** 古い URL とカテゴリの一覧（→ ロードマップ）は、リンクの切り替え（D-39）の編集案で機械的に直す（元のリンクと同じ書き方の URL にし、目印の切り替えがない記事は仕上げを通さない）。リンク切れは、記事改修の指示文の「この記事の内部リンクの問題」に入れ、AI に内容に合う記事の目印に置き換えるか外させる（まとめて実行の対象「内部リンクが切れている記事」）。孤立記事・ロードマップに載っていない記事は、記事改修・新規記事作成の指示文の記事の一覧で「（リンクが少ない記事）」の印を付け、関連記事・次に読む記事に優先して選ばせる（テンプレート 1.2.6）。外部のサイトへのリンク切れの確認は、今回は作らない（教材のリンクは毎週の確認がある。D-33-09）。

### 項目43：OpenAI API の1分あたりの上限（2026-09-29）

**D-43-01 待って送り直す** 本番で教材の調査をまとめて実行したときに、HTTP 429（1分あたりのトークン数の上限。gpt-6-luna は 20万トークン/分。Web 検索を含む教材の調査は1件で約6万トークン）で失敗した。1分あたりの上限の 429 は、OpenAI が案内する時間（`Retry-After` の見出し、なければメッセージの「try again in 9.353s」。読み取れなければ20秒）に1秒を足して待ち、送り直す（`OpenAiClient`）。待つ時間の合計は180秒まで（`MAX_RATE_LIMIT_WAIT`。超える場合は、今までどおり失敗として記録し、人が実行し直す）。断られたリクエストには料金がかからないため、D-24 の「失敗しても自動では再実行しない」（料金がかかるため）とは分けて扱う。クレジットの不足（`insufficient_quota`。これも 429）は、待っても直らないため送り直さない。API 実行の Job の時間切れは、待つ時間の分を足した。

**D-43-02 余分な閉じ括弧** 本番の教材の調査で、AI の回答の JSON が、全体を閉じた後にもう一度「}」を書いていた（余分な「,」もあった）ため、取り込めずに失敗した。余分な「,」を直しても読めない場合は、先頭の括弧から対応する閉じ括弧まで（文字列の中の括弧は数えない）を読む（`AiOutputParser::decode`）。取り込めなかった API 実行は、保存済みの回答で取り込み直せる（料金はかからない。D-30-10）。

### 項目44：定期実行の確認と変更（2026-09-30）

**D-44-01 画面** 定期実行の時刻と内容が、プログラム（`routes/console.php`）に固定で書かれ、画面から確認・変更できなかった（利用者の指摘）。画面「定期実行」（/scheduled-tasks）で、9つの定期実行の内容・時刻・次の実行・前回の結果を確認し、時刻（毎日／毎週と曜日、分の単位）と有効・無効を変えられるようにした。一覧と既定の時刻は `App\Support\ScheduledTasks`、変えた設定は `scheduled_task_settings` にあり、Scheduler への登録は `bootstrap/app.php` の `withSchedule` から `ScheduledTaskService::register()` で行う（`schedule:run` のたびに設定を読むため、サーバーでの作業は要らない）。古い記録の削除は、止めると記録が増え続けるため無効にできない。自動の再評価と教材の定期チェックは、料金がかかるため、有効・無効は AI の設定で決め（D-25・D-30）、この画面では時刻だけを変える。前に終わっていてほしい定期実行（Google の取得・インデックスの確認・自動の再評価などは同期の後）より前か同じ時刻にすると、前回かかった時間も含めて注意を出す（保存はする）。「今すぐ実行」は Queue で1回実行する（料金がかかる2つは出さない。実行中なら重ねない）。1時間ごとなどの細かい設定は作らない。

**D-44-02 実行の記録** 実行ごとに `scheduled_task_runs` に、開始・終了・かかった時間・予定の時刻（開始の遅れ）・きっかけ（定期実行／今すぐ実行と、実行した人）・処理件数・変更件数・問題の件数・対象のブログの数・コマンドの出力・失敗の理由・メモリの使用量を残す（利用者の依頼。開始・終了と件数以外の項目は開発が選んだ）。定期実行は Scheduler の中でコマンドを実行し、実行中の記録の ID を Context に入れる。コマンドは件数を `report()` で加える。同期と Google の取得は Queue に登録するだけのため、登録した処理が Context を受け継ぎ、処理が終わったときに件数を加え、すべて終わった時点で記録を閉じる（終了の時刻が、実際の処理の終わりになる）。定期実行から登録した同期・取得の失敗は、定期実行の記録に失敗として残す（Queue の失敗にはしない）。3時間以上「実行中」のままの記録は、途中で止まった可能性として表示する。トップページで、前回が失敗した定期実行と、26時間以上定期実行が動いていないこと（cron の停止の疑い）を知らせる。コマンドを SSH で直接実行した場合は記録しない。記録は1年で削除する。

**D-44-03 XServer の MySQL の timestamp** 本番（XServer）の MySQL は、1つのテーブルで2つ目以降の、初期値のない NOT NULL の `timestamp` 列を作れない（初期値が 0000-00-00 になり、エラー 1067）。`scheduled_task_runs.started_at` は null を許す形にした（値は必ず入れる）。今後の Migration でも、`timestamp` 列は `nullable()` にする。途中で止まった Migration をやり直せるよう、1つ目のテーブルがあれば作らない。

### 項目45：教材のカテゴリでの絞り込み（2026-10-01）

**D-45-01 カテゴリで見る** 教材は記事のカテゴリで候補が決まるため、「カテゴリで絞り込む → 記事に使える教材を確かめる → 足りなければ増やす」の流れにする（利用者の提案）。教材の画面に、カテゴリごとの公開中の記事の数と、種類ごとの記事で紹介に使える教材の数（このカテゴリに登録＋親カテゴリに登録）の表を出し、記事があるのに0件の種類を赤字にする。カテゴリで絞り込むと、親カテゴリに登録した教材も出す（記事で候補になる範囲と同じ）。教材ごとに「記事で紹介に使えるか」と使えない理由（状態が有効でない・情報を調べていない・提携中でない）を出す（判定は MaterialMatcher と同じ条件。`MaterialCoverageService`）。カテゴリを選んだときは、そのカテゴリを入れた候補探し（D-30）への導線を出し、調べていない教材は今までどおり一覧でチェックしてまとめて調べる。新しいテーブルは作らない。

### 項目46：タイトルが変わった記事へのリンクの文字（2026-10-01）

**D-46-01 リンクの文字を追いかけて直す** 記事へのリンクの文字は、仕上げのときのリンク先のタイトルで決まるため、後からリンク先のタイトルが変わると、ほかの記事の編集案と公開中の記事で古いタイトルのままになる（利用者の指摘）。順番（先にタイトルを直す）で合わせず、リンク先のタイトルが変わったら BlogOS が追いかけて直す（`ArticleLinkTextUpdater`）。リンクの文字が、リンク先の記事の以前のタイトル（同期・反映の履歴の `title_raw`）と同じものだけを直し、人が書いた文字や、中に別のタグがあるリンクは変えない。作業中の編集案は、同期・反映の後にその場で直す（WordPress は変えない。反映の結果待ちは除く。直したことは仕上げの注意と履歴に残る）。仕上げ（「目印を置き換え直す」を含む）でも直す。公開中の記事は、リンクの切り替え（D-39）の編集案で直し、人が確認して反映する（作業中の編集案がある記事は、その編集案で直るため作らない。仕上げを通さず、リンクの文字だけを直す）。全記事の改修をやり直す間は、ほとんどの直しが改修の編集案に取り込まれる。

### 項目47：評価の作り直し（品質基準 2.0.0。2026-10-03）

**D-47-01 方針** 合計点だけでは何に強く何に弱いかが分からず、大きな項目（例：SEO 10点）では何がどう悪いか・改修で直ったかを示せなかった（利用者の指摘。ChatGPT の意見も参考にした）。評価を4層（①公開の条件 ②総合品質100点 ③観点ごとの適合度 ④実績）にし、点数の分け方より、指摘 → 改修での対応 → 改修後の確認を1本の線でつなぐことを中心にする。進め方：S1 品質基準 2.0.0（案は `docs/BLOGOS_QUALITY_STANDARD_2_DRAFT.md`）、S2 品質診断の指摘と観点の表示、S3 記事改修の対応表と改修後の確認、S4 実績の画面。S3 まで全記事の改修のやり直しは待つ。

**D-47-02 品質基準 2.0.0（S1）** 共通基準 `scoring.md`：採点項目を確かめられる単位に分け、全項目に ○・△ の判定の基準と観点を付けた。11分類（①検索意図15 ②記事の型15 ③理解15 ④網羅10 ⑤正確10 ⑥検索結果・SEO12 ⑦独自価値8 ⑧信頼5 ⑨読みやすさ4 ⑩回遊3 ⑪収益化3）。観点は9つ（`intent` `type` `people` `seo` `ctr` `reader` `ux` `nav` `mon`）で、1つの判定を関係する観点に集計する（別々に採点しない）。People-first は Google の評価そのものではない。si-note `article-types.md` 6章：記事の型（Know・Do・Solve・Compare・実践は細分類、ロードマップ・収益記事は記事種類）ごとの項目（各15点）、★（必須）の項目が × なら点数に関係なく公開不可、観点の重要度（改善の優先度に使う）。細分類が未登録の集客記事は、記事の型の項目を対象外として換算する。収益化は、合う教材がなく紹介しない記事では ○（導線を増やすほど高得点にしない）。共通・si-note とも 2.0.0。

**D-47-03 品質診断の指摘と観点の表示（S2）** 品質診断（テンプレート 2.0.0）は、判定の基準で判定し、○ でない項目ごとに指摘（どこが・何が足りないか・どう直すか）を出す。`article_evaluations` に細分類・★の × の項目・観点ごとの適合度を、`article_evaluation_details` に指摘を保存する。評価の画面に、★の判定、観点ごとの適合度（重要な観点が90%未満なら目立たせ、下げている項目を出す）、項目ごとの判定の基準と指摘を出す。記事改修の指示文の「優先して改善する点」に、指摘をそのまま入れる。まだ WordPress にない新規記事の編集案の品質診断は、編集案を作ったときの記事種類・細分類で採点する（新規記事の作成に `細分類の値` を渡す）。品質基準のバージョンが変わったため、全記事が再評価の条件に当てはまる。

**D-47-04 指摘への対応と改修後の確認（S3）** 記事改修を始めるときに、元にした評価（編集案の最新の評価、なければ記事の最新の評価）の ○ でない項目（要人間確認を除く）に番号を付け、「直すべき指摘」として指示文に入れ、`revision_findings` に記録する。記事改修（テンプレート 1.3.0）は「=== 指摘への対応 ===」で番号ごとに、直した・一部直した・直さなかった（理由）を出す（人の実体験など AI が用意できないものは、推測で作らず理由を書く）。編集案の品質診断（テンプレート 2.1.0）は、前回の改修の指摘ごとに、解消・一部解消・未解消と確かめた結果を出す（まとめて実行の改修の後の診断（D-27）でも行う）。編集案の画面に「指摘と対応」（改修前・改修後の点数と観点ごとの適合度、指摘 → 対応 → 改修後の判定、件数）を出す。未解消・一部解消の指摘は、改修後の評価の指摘として、次の改修に引き継がれる。

**D-47-05 実績の画面（S4）** 画面「記事の実績と次にやること」（/analytics/performance）に、公開中の記事ごとの Search Console（表示回数・クリック・クリック率・平均掲載順位）・GA4（ページビュー・エンゲージ率）の数字（直近28日か90日。Search Console のデータがある最後の日まで。前の同じ長さの期間と比べる）、インデックスの登録状態、最新の品質評価（点数と、検索結果で選ばれるか・検索意図の適合度）を並べる（`ArticlePerformanceService`）。実績は点数にせず、決まった規則で次にやることを出す：インデックス未登録、クリック率が低い（表示100回以上で、掲載順位ごとの一般的な目安の半分より低い）、評価は高いのにクリック率が低い（検索結果で選ばれるかの適合度が90%以上なのに低い → 検索結果・検索意図を見直す）、あと一歩で1ページ目（11〜20位・表示50回以上）、読まれずに離脱（セッション30以上でエンゲージ率40%未満）、検索結果にほとんど表示されない（登録済みで表示10回未満）、クリックが減っている（前の期間10回以上から3割以上減）。次にやることがある記事を先に、表示回数の多い順に並べ、記事ごとに改修案の作成へのリンクを出す。アフィリエイトの収益（保留）と AdSense の記事ごとの収益（API から得られない。D-21-09）は入れない。

**D-47-06 編集案の観点ごとの適合度の表** 編集案の画面の「指摘と対応」の、改修前・改修後の観点ごとの適合度は、品質評価の詳細の「観点ごとの適合度」と同じ形にする（以前は、改修前・改修後を行に、観点を列にして、割合だけを出していた）。観点を行に出し、列は「適合度：改修前（点数）」「適合度：改修後（点数）」で、バーと割合で出す（点数は評価の画面へのリンク。評価がなければ「未評価」）。どちらにも値のない観点は出さない。バーの部品は共通（`quality/evaluations/axis-bar`。利用者の要望）。

### 項目48：自動の再評価の順番（2026-10-03）

**D-48-01 条件はそのまま、順番を問題の大きさにする** 再評価の条件（D-25-04：未評価・記事の更新・品質基準とテンプレートの更新・リンクの増減・アクセスの減少・定期的な見直し）は、何かが変わったときだけで、品質基準 2.0.0 の観点の点数は条件に入れない（変わっていない記事の診断し直しは、AI のぶれしか生まないため。利用者の判断）。1日の上限の中でどの記事から再評価するかは、理由の順・記事の順から、問題の大きさの順に改めた（品質基準 2.0.0 でほぼ全記事が「品質基準の更新」に当てはまり、記事の ID の順に処理されるため）。1段目：インデックス未登録・前回の点数が40点未満（全面改修が必要）・記事の型の★の項目が ×、2段目：前回の点数が70点未満（構成の見直しが必要）・まだ評価していない、3段目：それ以外。同じ段の中では理由の順、その後は直近の Search Console の表示回数の多い順（`ReevaluationDetector`）。インデックス未登録は、きっかけ（条件）には加えず、順番にだけ使う。まとめて実行の「再評価の条件に当てはまる記事」・AI の設定の今日の対象・`ai:auto-reevaluate --dry-run` に、優先の理由を表示する。

### 項目49：テーマの切り替えとフォルダの構成（2026-10-04）

**D-49-01 テーマは画面「設定」で選ぶ** 使うテーマを `config/blogos.php` の `theme` から、画面「設定」→「画面のテーマ」で選ぶ形に改めた。選んだテーマは BlogOS 全体の設定（ブログごとではない）として、新しいテーブル `system_settings`（キーと値。最初は `theme` だけ）に保存する。選んでいない・登録から消えたテーマが保存されている場合は、`config/themes.php` の `default`（`blank`）で表示する。本番も、選ぶまでは blank のまま。ironman は制作中（`status` が `wip`）と表示し、選ぶことはできる（利用者の判断）。

**D-49-02 テーマの登録と、共通の画面の上書き** テーマは `config/themes.php` に登録する（名前・説明・状態）。`resources/views/` の画面を共通の画面とし、`resources/views/themes/{テーマ名}/` に同じ名前の View を置いた場合だけ、そのテーマのときにそちらを使う（`ApplyTheme` が View を探す場所の先頭に加える）。これまでトップページだけがテーマごとの View（`themes/blank/index`・`themes/ironman/index`）で、ironman のトップページはアークリアクターだけでお知らせ・各画面への入口がなかったため、トップページを共通の `dashboard/index`・`dashboard/content` に移し、ironman はアークリアクターを加えて `dashboard.content` を読み込む形にした。blank は何も上書きしない。CSS・JavaScript はこれまでどおり `public/themes/{テーマ名}/css/style.css`・`js/script.js` を全画面で読み込み、更新日時を付けてブラウザの古いキャッシュを使わないようにした。`<body>` に `theme-{テーマ名}` を付ける。テーマの追加の手順は `resources/views/themes/README.md`。

**D-49-03 テーマの考え方** blank：装飾なし。機能を作ったときに、とりあえず出して確かめるためのテーマ。ironman：映画「アイアンマン」の世界観（アークリアクター・HUD）。共通の画面の `style="…"` の直接の指定は、テーマの CSS で変えられるように直す（D-49-04）。

**D-49-04 ironman の作り込みの進め方と、共通の CSS（T1）** ironman は次の順で作り込む（利用者の了承。2026-10-04）：T1 土台（共通の画面をテーマで変えられる形にする。blank の見た目は変えない）→ T2 ironman の基本（全画面の色・文字・部品・ヘッダー、スクロールできない・背景が白いままの問題の修正、不要なファイルの整理、動きを減らす設定への対応）→ T3 トップページ（アークリアクターと状態のパネル。アークリアクターは作成途中で、機械感・大きさなどをここで作り直す）→ T4 よく使う画面から順に仕上げ → T5 スマートフォン・読みやすさ・負荷。色は HUD の青白い光を基本にし、スーツの赤と金をボタン・注意・要対応だけに使う。大きな動きはトップページのアークリアクターだけにする。書体は英字の見出しに Orbitron か Rajdhani、日本語に Noto Sans JP（Google Fonts）。T1 として、どのテーマでも最初に読み込む共通の CSS `public/css/blogos.css` を追加し、共通の画面の `style="…"` のうち、テーマで変えたい見た目（文字の色・行の強調・背景・枠線・等幅）を意味ごとの class（`text-muted`・`text-error`・`text-warn`・`text-ok`・`row-attention` など）に、表の `border="1" cellpadding="4" cellspacing="0"` を `table.data` に、共通のヘッダーの見た目を class に置き換えた。幅・余白・文字の寄せなど画面ごとの配置は `style="…"` に残す。置き換えの前後で、blank の54画面の表示が同じであることを画像で確かめた。ログイン画面とサイト内検索の画面は、共通の枠（`layouts.app`）を使わないため対象外。

**D-49-05 ironman の基本の見た目（T2）** ironman の CSS を作り直した：色・書体・光を変数にまとめ（`tokens.css`）、全画面の部品（`components/` の header・text・table・form・box）を追加し、共通の画面の class を上書きする。全画面に効いていた「高さ100%・はみ出しを隠す」（長い画面がスクロールできない）と、背景が白いまま文字だけ水色の問題を直し、アークリアクターはトップページの本文の中の領域に収めた。共通の枠に本文の枠 `<main class="site-main">` を加えた（blank では何もしない）。中身が空の CSS 7つ・使われていない `card.css`・使われていない Animation 4つ・同じ名前の Animation の重複を整理し、定義のなかったページの表示の Animation を定義した。OS の「アニメーションを減らす」を選んでいる場合はすべての動きを止める。`images/arc-reactor.png` は画面では使っていないが、アークリアクターの完成のイメージとして T3 で使うため残す。

**D-49-06 アークリアクターの作り直し（T3-1）** アークリアクターを、div を重ねる CSS（約60個の要素・約30の CSS ファイル・JavaScript）から、1つの SVG（`themes/ironman/components/reactor.blade.php`）に作り直した（利用者の了承。2026-10-04）。形は参考画像（`images/arc-reactor.png`）を基準にする。金属は黒に近い鏡面の金属とし、鋭い白い映り込みの帯（輪ごとに向きを変える）と、コアの青い光の映り込みで金属に見せる（利用者の指摘：最初の明るい灰色の金属は陳腐に見えた）。外から、段になった鋼の外枠（外の縁・外の帯・内の帯・内の縁、継ぎ目とボルト各10か所）、10個のコイル（土台の板・一段高い縁・窓の上下の棒・左右の留め金・ねじと、コイルの間の支え。窓の中を、外枠の HUD と同じ蛍光色の電気が流れる：うっすら光り続ける線の上を、短い光と、ときどき明滅する長い光が流れる）、コアを囲む金属の輪、金属で縁取った三角のコア（Mark VI。後ろに広がる光、光る帯、中を通る明るい線）、金属の輪で囲んだ中心の光、前面のガラスの映り込み。金属は動かさず、光の脈打ち・コイルの青い線の流れ・周りの HUD の円の回転だけを CSS で動かす。座標は、角度と半径から Blade の中で求める。光の色は CSS の変数で決め、`$reactorState`（normal：青／warning：金／critical：赤。赤は脈打ちと線の流れを速くする）と `$reactorBusy`（HUD の円を速く回す）で変える。SVG の部品の名前（id）は、リアクターごとに変える。コイルは部品（`reactor-coils.blade.php`）に分けた。形を2つ用意し、`config/themes.php` の ironman の `reactor_variant`（または `$reactorVariant`）で選ぶ：1＝基本、2＝コアの一番外側に三角の金属（頂点を留め具でコアを囲む金属の輪につなぐ）と、コアの背面に外側と同じコイルを小さくして逆向きに回すものを足した形。利用者が 2 を採用した（2026-10-04）。2 の外側の三角の金属は、辺の太さをコアを囲む金属の輪と同じ 13 にする。コア（中心の光・コアの光・三角）の脈打ちは、利用者の指摘（変化が弱い）で強くした：3秒ごと（赤は1.5秒）に、速く明るくなってゆっくり落ち、中心の光は少しふくらむ。大きさは直径 240〜340px。古いリアクターの CSS・JavaScript は削除した。トップページの状態のパネルと、状態とリアクターの色のつなぎ込みは T3-2・T3-3 で行う。

**D-49-07 トップページの状態のパネルと入口（T3-2・T3-3）** トップページのお知らせと同じデータから、領域ごとの状態（問題なし・注意・要対応）を決める `DashboardStatusService` を追加した（同期：失敗は要対応、未解決の問題・未同期は注意／定期実行：停止の疑い・失敗は要対応／WordPress：公開停止のプラグインは要対応、更新は注意／AI の残高：止まる見込み・料金表の読み取り失敗は要対応、残高の注意・未登録・値下がりの確認待ちは注意／内部リンク：リンク切れは要対応、切り替え・修正の編集案は注意／教材・提携：提携終了の疑いは要対応）。全体の状態は最も悪いパネル（要対応があれば critical、注意があれば warning）で、同期の開始待ち・実行中は busy とする。各画面への入口は `App\Support\DashboardLinks` の1か所にまとめ（記事・AI・収益・画像・分析・管理）、どのテーマでもここから出す（blank は種類ごとに1行）。共通のトップページは、お知らせ（`dashboard/notices`）と入口（`dashboard/links`）の部品に分け、同期の「今すぐ同期」（`partials/sync-run-form`）と実行中の表示の更新（`partials/sync-poll`）も部品にした。ironman のトップページは、SYSTEM STATUS の帯、アークリアクター（全体の状態の色、busy で HUD の円が速く回る）と左右3つずつの状態のパネル（同期のパネルに「今すぐ同期」）、お知らせ（同期を除く）、種類ごとの入口のパネル。狭い画面では、アークリアクター → パネルの順に縦に並べる。

**D-49-08 テーマの CSS の読み込みと、黒い背景・白い文字** ironman を選んでも背景が白いままになる問題があった（利用者の指摘）。テーマの入口の style.css には更新日時を付けていたが、そこから @import で読み込む CSS（base.css・background.css など）には付いておらず、ブラウザが以前の版（背景を白のままにしていた版）を使い続けたため。テーマの CSS は、style.css の @import を BlogOS が読み取り、1つずつ更新日時を付けて `<link>` で読み込む形に改めた（`ThemeService::stylesheets`。style.css には @import だけを書き、読み込まれる側の CSS では @import を使わない）。あわせて、ironman は全画面の背景を黒、文字の基本を白とし、トップページのパネルの背景を透明にした。パネルの文字・リンクは白で、状態を表す部分（英字の札・光る点・状態の英字・今の値・枠の色）だけを状態の色にする（利用者の判断）。

**D-49-09 アークリアクターから状態のパネルへの線** パソコンの幅（1025px 以上。パネルがアークリアクターの左右に並ぶとき）では、アークリアクターの外枠の縁から各パネルへ、斜めに出て横に折れる HUD の線を引く（利用者の要望。狭い画面では引かない）。線の色はパネルの状態の色で、光がアークリアクターからパネルへ流れる。パネルの高さは中身で変わるため、表示した後に位置を測って描き、大きさが変わったら描き直す（`public/themes/ironman/js/dashboard/connectors.js`）。テーマの画面ごとの JavaScript は、更新日時を付けるため、テーマの View から `ThemeService::assetUrl` で読み込む（`script.js` の `loadScript()` は更新日時が付かない）。

**D-49-10 パネルの背景** トップページのパネルの背景を、透明（D-49-08）から、パネルの状態の色をうっすら含んだ色に改めた（利用者の判断：ironman の世界観に合う）。上ほど少し濃く（約11% → 4%）、内側にかすかな光を入れる。状態の色が変わると、背景の色も変わる。

**D-49-11 画面の区切りとボタンの種類（T4）** T4 は、よく使う画面から順に、共通の画面に意味の class を加えて ironman の CSS で見た目を決める（blank の見た目は変えない）。区切りは `.panel`（`<section>`・`<fieldset>`・`<form>` に付ける。最初の h2・legend が見出しの行になり、`data-code` の英字の札を前に出す。トップページのパネルと同じ土台：`components/panel.css`）。ボタンは、何も付けない＝主な操作（スーツの赤と金）、`btn-secondary`＝補助の操作（HUD の青白い線）、`btn-danger`＝取り消せない・壊す操作（赤い線と赤い文字）、`a.button-link`＝主な操作へのリンク。最初に「編集案」の画面に入れた（指摘と対応・画像と目印・編集・状態と反映・変更履歴を区切り、「破棄する」を btn-danger、「作業中に戻す」「目印を置き換え直す」を btn-secondary、「反映の確認へ」を button-link）。続けて、記事の一覧（絞り込みの欄）・記事の詳細・AI のまとめて実行（条件の欄・対象・記事ごとの結果）・評価の作成と詳細に入れた（記事の実績は、区切りもボタンもないため、変更なし）。見出し（h2）ごとの区切りはスクリプトで付け、blank の表示が変わらないことを画像で確かめた。

**D-49-12 ironman の完成（T4 の残り・T5）** 残りの全画面に、見出し（h2）ごとの区切り `.panel`（すでに `<section>` の中にある見出しは、その `<section>` に付ける）と、ボタンの種類（削除・破棄・解除・取り消しは btn-danger、絞り込み・確認・調べる・今すぐ実行・不採用・見送り・コピー・ログアウトなどは btn-secondary）、一覧の絞り込みの欄の FILTER のパネルを入れた。blank の全54画面の表示が変わらないことを画像で確かめた。T5 として、狭い画面（640px 以下）で表の文字と余白・見出し・パネルの余白を小さくし、いちばん目立たない文字の色を、黒い背景で読める明るさにした。CSS は約15ファイルと Google Fonts で、負荷の問題はない。ironman の状態を「使用できる」（`config/themes.php` の `status` を `ready`）にした。


### 項目50：表を横スクロールなしで見せる（2026-10-04）

**D-50-01 表は画面の幅に収め、収まらなければカードの形にする** 項目の多い表で、表の最下部までスクロールしてから横にスクロールし、また上に戻って確かめるのは不親切なため（利用者の指摘）、どのテーマでも、どの画面でも、表を横スクロールなしで見せる。(1) 一覧の表（`table.data`）は画面の幅に収める（セルの中の長い英数字・URL も折り返す。入力欄は置かれている場所の幅まで、fieldset は中身の幅より縮めてよい）。(2) それでも収まらない表と、列が細くなりすぎる表（見出しのセルが約2文字分より細い、または4行以上に折れる）は、共通の JavaScript（`public/js/blogos.js`）が `table.data.stacked` にし、行ごとのカードの形（各値の前に列の見出し）で見せる。表示した後に測り、画面の大きさが変わったとき・折りたたみを開いたときに測り直す。見た目は `public/css/blogos.css`（blank）と ironman の `components/table.css`。全画面を、幅 520px・1024px・1280px で、ページ全体と横スクロールの枠のはみ出しがないことを確かめた。


### 項目51：ログイン画面のテーマ（2026-10-04）

**D-51-01 ログイン前の画面にもテーマを当てる** ログイン画面は、ヘッダー（設定・ブログの切り替え）を出せないため共通の枠（`layouts.app`）を使っておらず、テーマが効いていなかった。ページの頭（共通とテーマの CSS・JavaScript の読み込み）を `layouts/head` に分け、ヘッダーのないログイン前の画面の枠 `layouts/guest`（`<body>` に `page-guest`）を加えて、ログイン画面をその枠にした。入力欄は `auth/login-form` に分け、ironman は `themes/ironman/auth/login` で、画面の中央にアークリアクター・BlogOS の名前（SYSTEM ACCESS）・入力欄のパネル（LOGIN）を並べる（`components/login.css`）。テーマを当てるとき（`ThemeService::apply`）に、前に見つけた View の場所を忘れさせる（同じ処理の中で2回目に開いた画面にも、テーマの View を使うため）。


### 項目52：残りの画面のテーマ（2026-10-04）

**D-52-01 サイト内検索とエラーの画面** テーマが効いていない画面を洗い出し、サイト内検索とエラーの画面に当てた。サイト内検索は共通の枠（`layouts.app`）にし、検索の欄を SEARCH のパネル、結果を一覧の表（`table.data`）にした（見出しの「si-note.com」の決め打ちは、選択中のブログの名前にした）。エラーの画面（401・403・404・419・422・429・500・503）は、ログイン前でも出るため、ヘッダーのない枠（`layouts.guest`）の共通の形 `errors/page` で、何が起きたか・どうすればよいか・トップページ（ログイン前はログイン画面）への入口を出す。400番台は、BlogOS が添えた日本語の理由（`abort(404, 'ブログが選択されていません。')` など）も出し、Laravel が自動で付ける英語の理由と500番台の理由は出さない。どこからも使われていない Laravel の初期の `welcome.blade.php` は削除した。編集案のプレビューの中身（WordPress の記事をブログのテーマで表示する）と画像のファイルは、テーマの対象外とする。


### 項目53：カテゴリの一覧（2026-10-04）

**D-53-01 カテゴリの一覧の画面** カテゴリを確認する画面がなかったため（編集の画面は DB 確認の画面からしか開けなかった）、画面「カテゴリ」（/categories）を加えた（利用者の要望）。親子の順に、名前（カテゴリのページへのリンク）・説明（未設定はそう表示）・スラッグ・記事の数（そのカテゴリに直接付いている記事。WordPress の「カウント」と同じ）を並べ、各行の「編集」から、既存の編集の画面（承認して WordPress へ反映、反映の直前の競合の確認）で更新する。新しいカテゴリの登録の画面は作らず、「カテゴリの立ち上げ」で作る（利用者の判断）。トップページの入口（記事）に加えた。

**D-53-02 スラッグを変えるときの警告と確認** si-note の記事の URL は「/親カテゴリのスラッグ/子カテゴリのスラッグ/記事のID.html」のため、カテゴリのスラッグを変えると、カテゴリのページと、そのカテゴリ・子孫のカテゴリの全記事の URL が変わる。編集の画面で、影響する記事の数（重複は1件）と URL の例（入力に合わせて変わった後の URL も）、検索エンジンの評価・外部からのリンク・Search Console・内部リンクへの影響を出し、「URL が変わることを理解したうえで変更します」のチェックと、反映の前の確認の画面を経てから反映する。チェックがなければ、BlogOS は反映を受け付けない（タグも同じ。タグのページの URL が変わる）。

**D-53-03 カテゴリの説明の扱い** 説明は、今のブログのテーマ（Theme-SI-Original）のカテゴリのページ（archive.php）には表示していない。AIOSEO の設定によっては、カテゴリのページの検索結果の説明文（meta description）に使われる。検索順位を直接上げるものではなく、カテゴリのページを検索結果に出す場合の説明文、またはテーマで表示する場合のページの紹介文として意味を持つ。BlogOS では、教材を AI で調べるときの手がかり（MaterialPromptValues）に使う。


### 項目54：ヘッダーのログアウト（2026-10-04）

**D-54-01 ログアウトはヘッダーのアイコン** トップページの最下部にあったログアウトのボタンをやめ、ヘッダーのブログ名のボタンの右隣に、ログアウトのアイコン（電源の形。押すとログアウトしてログイン画面に戻る）を置いた（利用者の要望）。ログイン後の全画面で使える。blank は枠線のある小さなボタン、ironman は設定・ブログ名と同じ HUD の札で、マウスを乗せると赤く光る。


### 項目55：トップページのブログ名（2026-10-04）

**D-55-01 ブログ名はヘッダーだけに出す** 選択中のブログの名前はヘッダーに出ているため、トップページの SYSTEM STATUS の帯の右と、お知らせの先頭の「現在のブログ：」をやめた（利用者の判断。blank も同じ）。ブログを選んでいないときだけ、お知らせに「ブログが選択されていません。画面上部のボタンから選択してください。」と出す。


### 項目56：ヘッダーの下のメニューバー（2026-10-04）

**D-56-01 メニューバー** どの画面からでも開けるよう、ログイン後の全画面のヘッダーの下にメニューバーを置いた（利用者の要望）。トップページの入口のパネルと同じく、種類ごとに英字の札と名前（例：SETTING 設定）を並べ、押すとその下に項目が開く（`<details>`。1つを開いたら他を閉じ、外を押したとき・Esc で閉じる：`public/js/blogos.js`）。項目は `App\Support\MenuItems` に1行を加えて増やす。最初は「SETTING 設定 → 画面のテーマ」（設定の画面の画面のテーマの欄 `#theme`）だけ。ironman では、ヘッダーとメニューバーをまとめた枠（`.site-top`）をスクロールしても上に残し、画面の中の場所へ移動したときに移動先の頭が隠れないよう、上に間を空ける。


### 項目57：テーマ切替ポップアップ（2026-10-04）

**D-57-01 テーマの切り替えはポップアップ** 設定の画面の「画面のテーマ」の選び方を、ヘッダーのブログ切替ポップアップと同じ形（選択肢の枠に名前・説明・使用中、「切替」「キャンセル」）のテーマ切替ポップアップに改め、ヘッダー（`layouts/header`）に置いて全画面で開けるようにした（利用者の要望）。メニューの「SETTING 設定 → 画面のテーマ」で開く（`data-modal-open="theme-switch-modal"`。画面は移らない）。背景・「キャンセル」・Esc で閉じる。切り替えた後は、開いていた画面に戻る。設定の画面からは、画面のテーマの欄をなくした。ポップアップには説明の文と「← 使用中」の印を出さない（使用中のテーマは選択済みで分かる。利用者の判断）。メニューの英字の札（SETTING）は、トップページの入口と同じく、blank では出さず名前だけにする。


### 項目58：音声の操作（ジャービス。2026-10-05）

**D-58-01 方式と進め方** BlogOS を声で操作できるようにする（利用者の要望。映画「アイアンマン」のジャービスのイメージ）。方式は3つを切り替えられる前提で、C（聞き取りも返事も OpenAI。順番に処理し、1往復ずつ）をメインにし、リアルタイムにしたくなったら D（リアルタイム会話 mini）、物足りなければ E（同 標準）を試す（利用者の判断）。段階1：C の方式で、見る道具だけ・画面・設定・費用の記録。段階2：操作する道具（確認つき）。段階3：D・E（リアルタイム会話）。各段階で、利用者が実際に話して試してから次に進む。

**D-58-02 方式 C の流れ（段階1）** ブラウザで、ヘッダーのマイクのボタン（ironman はトップページのアークリアクターも）を押してから、もう一度押すか、話し終えて1.5秒黙るまで（1回30秒まで）を録音し（`public/js/voice.js`）、BlogOS に送る（`POST /voice/turn`。1分10回まで）。BlogOS は、OpenAI で文字にし（gpt-transcribe。BlogOS の言葉とカテゴリの名前をヒントにする）、文章の AI（gpt-6-luna。推論なし）に道具（`App\Services\Voice\VoiceTools`）を渡して返事を決め（道具を呼んだら結果を渡して判断し直す。最大4回）、返事を声にして（gpt-4o-mini-tts。選んだ声と話し方の指示）返す（`VoiceService`）。ブラウザは、聞き取った文字と返事を会話の欄に出し、声を再生し、画面を移る命令なら再生の後に移る。直前の4往復をセッションに覚え、「それを開いて」のような続きの発言に使う。状態は `<body>` の class（voice-listening・voice-thinking・voice-speaking）で表し、ironman ではアークリアクターの光と回転が変わる。返事が AI の音声であることを会話の欄に出す（OpenAI の利用規約）。

**D-58-03 道具（段階1：見るだけ）** 画面を開く（トップページ・設定と、トップページの入口 DashboardLinks の画面）、今の状況（トップページの状態のパネル。`DashboardDataService` をトップページと共通にした）、AI の残高と今月の費用、記事の件数（インデックス未登録・点数の低い記事・未評価・作業中の編集案）、記事を探す・開く。データを書き換える道具は持たない。WordPress への反映・削除・承認は声ではしない（段階2の操作も、確認を挟む）。

**D-58-04 設定と費用** 設定は画面「AIの設定」の「音声の操作（全ブログ共通）」（system_settings の voice.*：有効・方式・声（13種類。初期値 cedar）・話し方の指示）。D・E は「準備中」で選べない。マイクのボタンは、有効にしていて OpenAI の API キーがあるときだけ出す。マイクは HTTPS か localhost の画面でだけ使える（ローカルの Herd は `herd secure blogos`）。1回のやり取りを `voice_turns` に残し（聞き取った文字・返事・道具・録音の長さ・モデル・トークン数・費用）、費用は「AIの費用と残高」の残高の見込みと今月の費用・月の上限に含める。実行の前に、1回の最大の費用で残高と上限を確かめる。音声のモデルの料金は、config/blogos.php の voice.prices（2026-10-05 に公式の料金ページで確認）で計算し、毎日の公式ページとの照合には段階3で加える。返事の声の費用は、文字数から話す時間を見積もる（1秒7文字）。

**D-58-05 確認つきの操作（段階2）** 声でできる操作として、同期の開始（start_sync）と、品質診断のまとめて実行（run_quality_diagnosis。対象は点数未満・未評価・再評価の条件・インデックス未登録、1回30件まで、モデルと推論の深さは品質診断の標準）を加えた（`App\Services\Voice\VoiceActions`）。操作の道具を呼んだ時点では実行せず、内容と費用の目安（同じモデルの過去の品質診断の平均×件数）を「確認待ち」としてセッションに覚え、AI がそれを伝えて尋ねる。利用者が次の発言で同意したら confirm_action で実行し、断ったら cancel_action で消す。確認待ちは90秒で消え、同じ発言の中での確認（AI が尋ねずに済ませる）と、選択中のブログが変わった後の確認は BlogOS が断る。実行は、画面のボタンと同じ処理（SyncDispatcher・AiBatchService）で、品質診断は登録後にまとめて実行の画面を開く。WordPress への反映・削除・承認は、引き続き声ではしない。

**D-58-06 リアルタイム会話（段階3。方式 D・E）** 方式 D（gpt-realtime-2.1-mini）・E（gpt-realtime-2.1）を選べるようにした（`App\Services\Voice\VoiceRealtimeService`）。ボタンを押すと、BlogOS が OpenAI から、その場限りの鍵（client_secrets）を受け取ってブラウザに渡し（本当の API キーは渡さない）、ブラウザが OpenAI と直接つながる（WebRTC。`public/js/voice.js`）。会話の設定（指示と話し方・道具（方式 C と同じ）・声・利用者の発言の文字起こし（gpt-4o-mini-transcribe）・話し終わりの判定（semantic_vad））は、鍵を作るときに渡す。会話を開いている間は、ボタンを押し直さずに続けて話せる。もう一度押す・Esc・60秒話しかけない・5分たつ、のどれかで終わり、画面を移る命令は返事が終わってから移る（会話も終わる）。AI が呼んだ道具は、ブラウザが BlogOS に頼んで実行し（`POST /voice/realtime/tool`）、結果を AI に返す。確認つきの操作は、ブラウザが利用者の話し始めるたびに数える発言の番号で、次の発言でだけ確認を受け付ける（方式 C と同じ決まり）。AI の応答ごとに、使用量（音声と文字のトークン数）をブラウザが送り（`POST /voice/realtime/usage`）、料金（config/blogos.php の voice.realtime.prices。2026-10-05 に確認）と文字起こしの費用から計算して voice_turns に残す。会話を始める前に、5分聞いて話し続けた場合の費用で、残高と月の上限を確かめる。音声のモデルの料金を、毎日の公式ページとの照合（料金表 ai_prices）に加えることは、音声の使い方が固まってから行う（今は設定の料金で計算する）。

### 項目59：画面のパネル（2026-10-05）

**D-59-01 画面を移らずに、横から出るパネルに開く** リアルタイム会話（D-58-06）では、画面を移るとページ全体を読み込み直すため、OpenAI との接続が切れて会話が終わり、続けて画面を開くたびにボタンを押し直す必要があった。そこで、声で開く画面と、トップページのリンク・メニューを、画面を移らずに、右から出る「画面のパネル」（`layouts/header` の `#screen-drawer`。中に画面をそのまま入れて表示する）に開くようにした（利用者の案。テーマ切替のようなポップアップは画面の真ん中のアークリアクターを隠すため、横から出るパネルにした）。会話は切れず、AI も直前のやり取りを覚えたまま、続けて別の画面を開ける。パネルの中の画面は、ヘッダーとメニューを出さない（`layouts/head` で、ほかの画面の中に表示されているかを、表示する前に判定する）。パネルの上の帯に「全画面で開く」（パネルの中の今の画面を、ふつうの画面として開く）と「×」を置き、×・Esc・声の「閉じて」（道具 close_screen）・パネルの中のトップページへのリンクで閉じる。パネルの中で、ほかのサイトへのリンクは新しいタブで開く。トップページ以外の画面のリンクは、今までどおり画面を移る（トップページ以外の画面で声で画面を開いた場合も、パネルに開く。トップページを開く命令だけ、返事の後に画面を移る）。方式 C でも同じく、パネルで開ける画面は、返事を待たずに開く。

**D-59-02 見た目** パネルの幅は、パソコン 62%（最大1100px）・タブレット 75%・スマホは全体。上の端はヘッダーとメニューの下にし、ヘッダーのマイクのボタンとメニューを使えるようにする。パネルを開いている間、会話の欄は左下に出す（スマホは重ねる）。ironman のトップページでは、パネルを開いている間、左の空いた所にアークリアクターだけを出し（状態のパネル・お知らせ・入口は隠す）、聞いている・考えている・話している の反応が見えるようにした。パネルの上の帯の左端の点も、声の操作の状態で光る（スマホでアークリアクターが隠れるときの代わり）。

**D-59-03 読み込み直しと、ほかのサイトの中での表示** 同期の終わりに画面を読み込み直す処理（`partials/sync-poll`）は、パネルを開いている間と声の会話中は、終わるまで待つ（会話が切れないように）。BlogOS の画面を、ほかのサイトの中に入れて表示させないよう、すべての画面に `X-Frame-Options: SAMEORIGIN` を付けた（`App\Http\Middleware\SameOriginFrames`。BlogOS 自身のパネルは同じサイトなので表示できる）。

### 項目60：ヘッダーと上の帯の見た目・設定の入口（2026-10-05）

**D-60-01 設定の入口は「管理」** ヘッダーの「BlogOS」の横の「設定」ボタンをやめ、トップページの入口の「管理」（SYSTEM）の先頭に「設定」を移した（`App\Support\DashboardLinks`。利用者の要望）。トップページ・メニューから開くと、画面のパネル（D-59）に開く。声で開く画面の「設定」も、この入口から作る。

**D-60-02 上の帯とポップアップの見た目（ironman）** ヘッダーとメニューバーの間の線をなくし、1つの帯に見せる（帯の下の線と光は、メニューバーの下に引く）。帯・メニューの項目・ブログ切替とテーマ切替のポップアップは、HUD のパネルと同じ、青をうっすら含んだ透ける色にし、後ろをすりガラスのようにぼかす（スクロールして下を通る本文で、文字が読みにくくならないように）。ポップアップの外側の暗さは60%（45%では、ポップアップが目立たなかった。利用者の確認）。blank は、間の線をなくしただけ。

**D-60-03 音声の方式の呼び方** 音声の操作の方式（D-58）を、画面では A・B・C と呼ぶ（検討のときの案の記号 C・D・E のままだと、A・B がないように見えるため。利用者の要望）。A＝これまでの C（順番に処理）、B＝D（リアルタイム会話 mini）、C＝E（同 標準）。保存する値（system_settings の voice.mode・voice_turns.mode）とプログラムの中の記号は c・d・e のまま（データの移し替えをしない）。この文書の D-58 の C・D・E は、検討のときの記号のまま残す。

### 項目61：音声操作のポップアップ（2026-10-05）

**D-61-01 音声操作の設定は、メニューのポップアップ** メニューの「設定」（SETTING）の中、「画面のテーマ」の上に「AI」を加え（押すと横に開く下の階層。スマホは下に開く）、その中の「音声操作」で、テーマ切替・ブログ切替と同じ形の音声操作ポップアップを開くようにした（`resources/views/voice/settings-modal`。`App\Support\MenuItems`。利用者の要望）。中身は、画面「AIの設定」にあった「音声の操作」の欄（説明・有効・方式・声・話し方の指示）を移したもので、「AIの設定」の画面からは消した（音声の設定はブログごとではなく BlogOS 全体の設定のため）。保存した後は開いていた画面に戻り、入力の誤りで戻ったときは、ポップアップを開いたままにして誤りを出す（`data-modal-autoopen`）。ポップアップを閉じる仕組み（×・背景・Esc）は、`class="site-modal"` のポップアップで共通にした。

**D-61-02 説明はツールチップ** 音声操作ポップアップの説明の文（使い方・方式ごとの動きとモデル・費用・声・話し方）は、ポップアップの中に並べず、各項目の横の「?」のツールチップに出す（利用者の要望）。マウスを乗せる・押す（スマホ）・Tab で選ぶと出し、外を押す・Esc・スクロールで消す。ツールチップは、ほかの画面でも使える共通の部品にした（`resources/views/partials/tip`・`public/js/blogos.js`。`data-tip` に説明の文を入れる）。ポップアップの中でも切れないよう、画面に固定した枠に出す。API キーがないときの注意と、入力の誤りは、今までどおり本文に出す。

### 項目62：残高・課金の登録のポップアップ（2026-10-05）

**D-62-01 登録はメニューのポップアップ** 画面「AIの費用と残高」の「登録する」の欄を、メニューの「設定 → AI」の「音声操作」の上に移した（利用者の要望）。「OpenAIの画面で見た残高を登録」と「課金した額を登録」を別の項目にし、それぞれ音声操作と同じ形のポップアップで開く（`resources/views/ai/credits/modals`）。「AIの費用と残高」の画面からは登録の欄を消し、説明の文と、残高のお知らせ（`partials/ai-credit-notice`）のリンクから、同じポップアップを開けるようにした。説明の文は、各項目の「?」のツールチップに出す（D-61-02）。登録した後は開いていた画面に戻り、入力の誤りで戻ったときは、ポップアップを開いたままにして誤りを出す。

**D-62-02 日時の欄の初期値は今** 日時の欄（これまでは「空なら今」）に、ポップアップを開いた時刻（日本時間）を初めから入れる（`data-default-now`。開くたびに入れ直す）。あわせて、日時が今より後かの判定を、入力を日本時間として読んでから行うようにした（以前の検証 before_or_equal:now は入力を UTC として読むため、日本時間の今を9時間先と判断して断っていた。空のまま登録していたため表に出ていなかった）。

### 項目63：定期実行の設定のポップアップ（2026-10-05）

**D-63-01 WordPress との同期の定期実行は、メニューからも変えられる** メニューの「設定」の「AI」と「画面のテーマ」の間に「定期実行」（押すと横に開く下の階層）を加え、その中の「WordPressとの同期」で、テーマ切替・課金の登録と同じ形のポップアップを開くようにした（`resources/views/scheduled-tasks/modal`。利用者の要望）。中身は、画面「定期実行」の「いつ」（毎日・毎週と曜日・時刻）と「有効」だけで、今すぐ実行のボタンは付けない。保存は画面「定期実行」と同じ処理（`scheduled-tasks.update`）で、保存した後は開いていた画面に戻る（画面「定期実行」から保存した場合も、その画面に戻る）。入力の誤りで戻ったときは、ポップアップを開いたままにする。順番の注意（Google の取得より後の時刻など）は、ポップアップの中にも出す。説明は「?」のツールチップ。ポップアップは定期実行のキーを渡して作るため、ほかの定期実行も1行で加えられる。画面「定期実行」の設定の欄は、今回は残す（利用者の判断）。

**D-63-02 メニューに出す定期実行** メニューの「設定 → 定期実行」には、WordPress との同期・WordPress の更新の確認・Google のデータの取得・インデックスの登録状態の確認・教材の定期チェック・AI の料金表の照合・古い記録の削除を、この順に出す（利用者の指定）（`App\Support\ScheduledTasks::MENU`。メニューの項目とポップアップは、この一覧から作る）。古い記録の削除は、止められない定期実行のため、有効のチェックを、チェックしたまま変えられない形で出し、理由をツールチップで出す（時刻は変えられる）。自動の再評価（有効・無効は AI の設定で決める）と、アフィリエイトのリンクの確認は、まだ出さない。メニューとポップアップの題名では、次の名前で呼ぶ（利用者の指定。`menu_label`。画面「定期実行」と実行の記録では、元の名前のまま）：WordPress の更新の確認 →「WordPressの更新確認」、Google のデータの取得 →「Googleとの同期」、インデックスの登録状態の確認 →「Googleのインデックス確認」、教材の定期チェック →「教材の照合」、AI の料金表の照合 →「AI料金表の照合」、自動の再評価 →「記事の再評価」（D-64）、アフィリエイトのリンクの確認 →「アフィリエイト提携先との同期」。アフィリエイト提携先との同期は、記事の再評価の下・教材の照合の上に出す（利用者の指定。これで、画面「定期実行」のすべての定期実行がメニューにある）。

**D-63-04 いつ・有効は、メニューだけで変える** すべての定期実行の設定がメニューのポップアップに移ったため、画面「定期実行」の「いつ」の列（時刻・有効の入力と保存）をなくした（利用者の判断）。画面「定期実行」は、内容・次の実行・前回・今すぐ実行と、実行の記録を出す。「内容」の右に「設定」の列を置き、「設定」ボタンを押すと、その定期実行のポップアップを開く。

**D-63-06 ポップアップに次の実行と前回** メニューの定期実行のポップアップ（9つ）の最下部のボタンの上（有効のチェックの下）に、画面「定期実行」と同じ「次の実行」（無効なら「無効」）と「前回」（状態・開始の日時・かかった時間。まだなら「まだ実行していません」）を1行ずつ出す（利用者の要望。`scheduled-tasks/run-info`）。前回の処理・変更の件数と、記録へのリンクは出さない。設定と最後の実行の記録は、メニューの全ポップアップの分をまとめて読む。

**D-63-07 画面「定期実行」の次の実行・前回の列をなくす** 次の実行と前回はポップアップに出すため、画面「定期実行」の表の「次の実行」「前回」の列をなくした（利用者の判断）。表は、内容・設定・今すぐ実行。

**D-63-08 定期実行の履歴の画面** メニューの「履歴」の「WordPressとの同期」の下に「定期実行」を加え、新しい画面「定期実行の履歴」（`/scheduled-tasks/runs`）を開くようにした（利用者の要望）。画面「定期実行」の下にあった「実行の記録」と「件数の意味」を移し、題名の下に「トップページに戻る」、その下に絞り込み条件（定期実行。選ぶとすぐしぼり込む。メニューと同じ順）を置く。以前の各行の「記録を見る」の代わり。「1年で削除します」は、題名の横の「?」のツールチップに出す。画面「定期実行」には、定期実行の履歴へのリンクを置く。

**D-63-09 メニューの即時実行** メニューの「設定」の「定期実行」の上に「即時実行」（押すと横に開く下の階層）を加え、その中の「WordPressの更新確認」で、画面「定期実行」の「今すぐ実行」と同じ処理をする（利用者の判断。画面「WordPress の更新」の「今すぐ確認する」（選択中のブログだけ・その場で確認・記録なし）ではなく、全てのブログを Queue で確認し、定期実行の履歴に記録を残す方）。押すと「今すぐ実行しますか？」と確認し、開いていた画面に戻って「Queue に登録しました」と出す（トップページでも、登録と、実行中で始められない理由を出す）。メニューには、画面「定期実行」で今すぐ実行のある定期実行を全て（WordPressとの同期・WordPressの更新確認・Googleとの同期・Googleのインデックス確認・アフィリエイト提携先との同期・AI料金表の照合・古い記録の削除）、メニューの「設定 → 定期実行」と同じ順に出す（`ScheduledTasks::runNowKeys()`。料金がかかる記事の再評価・教材の照合は、今すぐ実行がないため出さない。利用者の指定）。

**D-63-10 画面「定期実行」をなくす** 設定（いつ・有効）はメニューの「設定 → 定期実行」、今すぐ実行は「設定 → 即時実行」、記録は「履歴 → 定期実行」（定期実行の履歴）に移ったため、画面「定期実行」（`/scheduled-tasks`）をなくした（利用者の判断）。トップページの定期実行のパネルのリンクは「定期実行の履歴」（定期実行の履歴の画面）にし、トップページの入口の「管理」の「定期実行」も「定期実行の履歴」にした。時刻の順番の注意は、設定のポップアップに出す。あわせて、画面「WordPress の更新」の「今すぐ確認する」（選択中のブログだけ・その場で確認）もなくし、確認は定期実行と、メニューの即時実行で行う。

**D-63-11 メニューの「情報」と WordPress情報** メニューバーの「設定」の右に「情報」（INFO）を加え、その中の「WordPress」で画面「WordPress の更新」を開くようにした。画面の名前は「WordPress情報」にし、トップページの WordPress のパネル（と blank の注意）のリンクの文言も「WordPress情報」にした。トップページの入口の「管理」からは「WordPress の更新」と「定期実行の履歴」をなくした（メニューの「情報 → WordPress」と「履歴 → 定期実行」から開く。定期実行のパネルのリンクは残す）（利用者の判断）。

**D-63-12 WordPress API情報** メニューの「情報」の「WordPress」の下に「WordPress API」を加え、画面「WordPress API確認」（`wp-api.home`）を開くようにした。画面の名前は「WordPress API情報」にし（各エンドポイントの画面の見出しも同じ）、「設定ページに戻る」は「トップページに戻る」にした。設定の画面の「WordPress API確認」の欄と、トップページの入口の「管理」の「WordPress API確認」はなくした（利用者の判断）。

**D-63-13 ログインの履歴** メニューの「履歴」の「定期実行」の下に「ログイン」を加え、画面「ログイン履歴」（`database.login-histories.index`）を開くようにした。画面の名前は「ログインの履歴」にし、「設定ページに戻る」は「トップページに戻る」にした。設定の画面の「セキュリティ」の欄（ログイン履歴への入口）はなくした（利用者の判断）。

**D-63-14 履歴の画面の名前** 履歴の画面の名前を「WordPressとの同期履歴」「定期実行履歴」「ログイン履歴」にした（「の履歴」を「履歴」に。利用者の判断）。トップページのパネルのリンク、ほかの画面からのリンク、即時実行の後の案内の文も同じ名前にした。

**D-63-15 メニューの項目の名前は、画面の名前と同じ** メニューの「履歴」の項目を「WordPressとの同期履歴」「定期実行履歴」「ログイン履歴」、「情報」の項目を「WordPress情報」「WordPress API情報」にした（開く画面の名前と同じ。利用者の判断）。ポップアップの説明などに書いたメニューの道順（例：「履歴 → 定期実行履歴」）も同じ名前にした。

**D-63-16 ブログ情報の同期履歴** メニューの「履歴」の「ログイン履歴」の下に「ブログ情報の同期履歴」を加え、画面「ブログ変更履歴一覧」（`database-blog-history-list`）を開くようにした。画面の名前も「ブログ情報の同期履歴」にした。トップページの入口の「管理」の「ブログ変更履歴一覧」はなくした（利用者の判断）。

**D-63-17 「AI料金表の同期」「教材情報の同期」** 定期実行の名前を、「AI料金表の照合」（`ai:check-prices`）は「AI料金表の同期」、「教材の照合」（`materials:check`）は「教材情報の同期」にした（利用者の判断）。メニュー（定期実行・即時実行）、設定のポップアップの題名、定期実行履歴、トップページの失敗・順番の注意に出る名前（`ScheduledTasks` の label・menu_label）、教材のコマンドの出力、AIの費用の画面の説明も同じ名前にした。AIの設定の画面の「公式のページと照合する」などの、処理の説明の文は変えない。その後、「AI料金表の同期」は「API料金表の同期」にした（API 実行の料金表のため。利用者の判断）。

**D-63-18 Google連携の画面の「取得」をなくす・即時実行の契機は手動** Google連携の画面の「取得」の欄（説明の文と「今すぐ取得する」。選択中のブログだけを取得した）をなくし、取得は定期実行とメニューの「設定 → 即時実行 → Googleとの同期」（全ブログ。定期実行履歴に記録が残る）で行う（利用者の判断）。取得の範囲の説明（直近の数日は毎回取得し直す・初めては約16か月前から）は、「Googleとの同期」の設定のポップアップの説明（?）に移した（`ScheduledTasks` の tip）。時刻は書かない（ポップアップで変えられ、次の実行も出るため）。あわせて、メニューの即時実行で動かした同期・Google の取得は、同期の記録・取得の記録の契機を「手動」にし、送った人も残す（これまでは「定期」だった）。コマンドは、定期実行の記録の Context（`scheduled_task_trigger`・`scheduled_task_user_id`）から契機を決める。即時実行で動かせるほかの定期実行（WordPress の更新確認・インデックス確認・提携先の確認・料金表・古い記録の削除）は、それぞれの記録に契機を持たない（定期実行履歴の「きっかけ」で分かる）。

**D-63-19 Google連携をメニューのポップアップに移す** メニューの「設定」の「AI」の下に「Google」を加え、その中に「アカウント」「Google Analytics 4」「Search Console」「AdSense」のポップアップ（`google/modals`）を置いた（利用者の判断）。画面「Google連携」の「Googleアカウント」の欄はアカウントのポップアップに、「このブログの対応先」の欄はサービスごとのポップアップに移した。対応先の候補は、ポップアップの「候補を読み込む」で、そのサービスの分だけを、画面を移らずに読む（`google.candidates`。これまでは3つのサービスの分を一度に読んで画面を開き直した）。保存・解除・接続の解除・Googleアカウントの接続の後は、開いていた画面（接続は、接続を始めた画面）に戻り、同じポップアップを開いて結果を出す（session の `google_modal`）。入力の誤りもポップアップに出す（`_form`）。接続の解除は、ブログを選んでいなくてもできる。画面「Google連携」に残った取得の記録と保存している行数は、画面「Googleとの同期履歴」（`google.fetch-runs.index`・`/google/fetch-runs`）にし、メニューの「履歴」の「WordPressとの同期履歴」の下に置いた。`/google`（`google.settings`）はなくした。トップページの入口の「分析」の「Google連携の設定」はなくし、分析・AdSense・記事の実績・インデックスの登録状態の画面の案内は、メニューの道順（AdSense と Search Console は、押すとそのポップアップを開くリンク）にした。

**D-63-20 アフィリエイト提携先の登録をポップアップに移す** メニューの「設定」の「画面のテーマ」の上に「アフィリエイト提携先を登録」を加え、画面「アフィリエイトのプログラム」の「プログラムを登録する」の欄を、そのポップアップ（`materials/programs/modal`。題名は「アフィリエイト提携先を登録」）に移した（利用者の判断）。説明は「?」のツールチップに出す。登録の後は、開いていた画面に戻り、ポップアップを開いて結果を出す（session の `affiliate_program_modal`）。入力の誤りもポップアップに出す（`_form`）。ブログを選んでいないときは、ブログを選ぶよう出す。画面「アフィリエイトのプログラム」の説明に、ポップアップを開くリンクを置いた。

**D-63-21 ブログの登録をポップアップに移す** メニューの「設定」の「画面のテーマ」の下に「ブログを登録」を加え、画面「ブログ登録」（`blogs.create`・`/blogs/create`）を、そのポップアップ（`blogs/create-modal`。題名は「ブログを登録」）に移した（利用者の判断）。画面はなくした。Application Password の説明は「?」のツールチップに出す。登録できたら、これまでどおりそのブログの詳細の画面を開く。入力の誤りや WordPress を確認できなかったときは、開いていた画面に戻り、ポップアップを開いたままにして誤りを出す（`_form`。Application Password は入れ直す）。トップページの入口の「管理」の「ブログを登録する」はなくし（メニューから開く）、ブログが1件もないときの「ブログを登録する」は、押すとポップアップを開くリンクにした。

**D-63-22 メニューの「ブログ」と認証情報のポップアップ** メニューの「設定」の「画面のテーマ」の下に「ブログ」（下の階層）を加え、「ブログを登録」をその中に移し、その下に「認証情報」を加えた（利用者の判断）。「認証情報」は、画面「認証情報」（`blogs.credentials.edit`・`/blogs/credentials` の GET）の中身（選択中のブログ・現在の状態・接続確認・更新（上書き））のポップアップ（`blogs/credentials/modal`）を開く。画面はなくした。更新・接続確認の後は、開いていた画面に戻り、ポップアップを開いて結果を出す（session の `credential_modal`）。入力の誤りもポップアップに出す（`_form`。Application Password は入れ直す）。ブログを選んでいないときは、ブログを選ぶよう出す。設定の画面の「認証情報…ページへ」は、ポップアップを開くリンクにした。

**D-63-23 画面「設定」をなくす** 画面「設定」（`settings`・`/settings`）に残っていたのが、選択中のブログの表示と認証情報のポップアップを開くリンクだけになったため、画面をなくした（利用者の判断）。設定は、すべてメニューの「設定」のポップアップで行う。トップページの入口の「管理」の「設定」もなくした。画面のテーマの切り替え（`settings.theme.update`）は残す。

**D-63-24 メニューの名前（OpenAI）** メニューの「設定」の「AI」を「OpenAI」に、その中の「課金した額を登録」を「課金額を登録」（ポップアップの題名も同じ）に、定期実行の「API料金表の同期」を「OpenAI API料金表との同期」（`ScheduledTasks` の label・menu_label）にした（利用者の判断）。画面の案内・音声操作のエラーの文・残高不足でAPI実行を止めたときの文に書いたメニューの道順も、新しい名前にした。トップページの入口の種類「AI」は変えない。

**D-63-25 定期実行・即時実行のメニューの順** メニューの「設定 → 定期実行」の順を、WordPressとの同期・WordPressの更新確認・Googleとの同期・Googleのインデックス確認・OpenAI API料金表との同期・アフィリエイト提携先との同期・教材情報の同期・記事の再評価・古い記録の削除にした（`ScheduledTasks::MENU`。利用者の指定）。「設定 → 即時実行」も同じ順（料金がかかる教材情報の同期・記事の再評価は出さない）。

**D-63-26 メニューの「設定」「履歴」の順** メニューの「設定」の中を、画面のテーマ・ブログ・Google・OpenAI・アフィリエイト提携先を登録・即時実行・定期実行の順に、「履歴」の中を、ログイン履歴・ブログ情報の同期履歴・WordPressとの同期履歴・Googleとの同期履歴・定期実行履歴の順にした（`MenuItems::GROUPS`。利用者の指定）。

**D-63-27 OpenAI API料金表との同期履歴** AIの設定の画面の「料金表の変更の記録」（新しい順10件）を、画面「OpenAI API料金表との同期履歴」（`ai.prices.history`・`/ai/prices/history`。新しい順200件と最後の照合。トップページに戻るリンク付き）に分け、メニューの「履歴」の「Googleとの同期履歴」の下に置いた（利用者の判断）。料金表は全ブログ共通のため、ブログを選んでいなくても開ける。確認待ち（値下がり）の反映・反映しないは、これまでどおりAIの設定の画面で行う。AIの設定の画面には、新しい画面へのリンクを置いた。

**D-63-28 OpenAI API料金表情報と、今すぐ照合をなくす** AIの設定の画面の「今すぐ公式のページと照合する」（`ai.prices.check`）は、メニューの「設定 → 即時実行 → OpenAI API料金表との同期」と同じ照合（`AiPriceCheckService::check()`）のため、なくした（利用者の判断。即時実行は Queue で動き、定期実行履歴に記録が残る）。AIの設定の画面の「API実行の料金表」（文章・画像のモデルと Web 検索、音声の操作のモデルの料金、最後の照合）は、画面「OpenAI API料金表情報」（`ai.prices.index`・`/ai/prices`。トップページに戻るリンク付き。全ブログ共通のため、ブログを選んでいなくても開ける）に分け、メニューの「情報」の「WordPress API情報」の下に置いた。値下がりの確認待ち（反映する・反映しない）と、読み取れなかった料金の注意は、AIの設定の画面に残した。トップページの料金表のお知らせのリンクは、値下がりの確認待ちがあればAIの設定の画面、なければ新しい画面へ。画面「AIの費用と残高」の「API実行の料金表」のリンクも新しい画面へ。

**D-63-29 料金表のお知らせの書き出し** トップページの料金表のお知らせの書き出し「AIの料金表：」と、ironman テーマの「AI の残高」パネルの行の書き出し「料金表：」を、「OpenAI API料金表：」にそろえた（利用者の判断）。

**D-63-30 記事の再評価の繰り返しを確かめるコマンド** 記事の再評価の繰り返し（D-65）で点数が上がらない・基準を超える編集案が出ない原因を本番の記録で確かめるため、読み取りだけのコマンド `blogos:report-revision-rounds`（`--days`・`--article=post:ID`）を作った。全体では、回ごとの点数の変化・○ から下がった項目・○ に上がった項目・最後の診断で ○ にならなかった項目・改修で「直さなかった」指摘を、記事ごとでは、回ごとの点数・判定が変わった項目・指摘への対応と確かめた結果・図とリンクと教材の項目の判定の理由・編集案の目印の数・本文の変更の記録の数を出す。調べる仮説は、①AI が直せない項目（確認した環境・情報の時点・スクリーンショット）で95点にほぼ届かない、②編集案の診断で目印（`[[画像:]]`・`[[記事:]]`・`[[教材:]]`）の中身が見えない、③毎回全項目を採点し直し、全文を書き直すため点数がぶれる、④下がった回の編集案が残る。

**D-63-05 画面「定期実行」の名前も、メニューと同じ** 画面「定期実行」の名前（一覧の内容・今すぐ実行の確認・実行の記録・件数の意味）を、メニューとポップアップの題名と同じ名前（`ScheduledTasks::menuLabel`）にした（利用者の要望）。順番の注意の文の中の名前と、記録のデータ（task_key）は変えない。

**D-63-03 教材の定期チェックは、メニューのポップアップ** 画面「AIの設定」の「教材の定期チェック」の欄を、メニューの「設定 → 定期実行 → 教材の定期チェック」のポップアップに移し、AIの設定の画面からは消した（利用者の要望）。ポップアップでは、いつ（全ブログ共通の定期実行の時刻）と、有効（選択中のブログの AI の設定 blog_ai_settings.material_check_enabled。ブログごと）を、まとめて保存する（`scheduled-tasks.update-blog`。`ScheduledTasks` の `blog_setting`）。説明（調べ直す期間・1日の件数・料金・教材の案の確認）は、ツールチップに出す。画面「AIの設定」の保存では、教材の定期チェックの有効・無効を変えない。以前の画面に出していた「今日調べる教材の件数」は、全画面のメニューで毎回数えないよう、出さない。

### 項目64：記事の再評価のポップアップ（2026-10-05）

**D-64-01 条件による自動の再評価は、メニューのポップアップ** 画面「AIの設定」の「条件による自動の再評価」の欄（有効・モデルと推論の深さ・診断の後の編集案の作成）を、メニューの「設定 → 定期実行」の「教材の照合」の上の「記事の再評価」のポップアップに移し、AIの設定の画面からは消した（利用者の要望）。ポップアップには、いつ（全ブログ共通の定期実行の時刻）も加え、選択中のブログの設定とまとめて保存する（`ai.settings.update`。時刻は送ったときだけ保存する）。項目が多いため、ほかの定期実行と共通のポップアップではなく、専用の View にした（`resources/views/ai/settings/reevaluation-modal`。`ScheduledTasks` の `modal_view`）。説明（再評価の条件・1日の件数・編集案の作成の決まり）は、ツールチップに出す。保存した後は開いていた画面に戻り、入力の誤り（モデルで選べない推論の深さなど）で戻ったときは、ポップアップを開いたままにする。画面「AIの設定」には、API実行の料金表と、自動の再評価の今日の対象の記事を残す。

### 項目65：記事の再評価で、基準を満たすまで改修を繰り返す（2026-10-05）

**D-65-01 繰り返し** 記事の再評価（自動の再評価）で、診断の結果が基準に満たない記事は、改修 → 編集案の診断を、基準を満たすまで、上限の回数まで繰り返す（利用者の要望）。上限は、ブログごとに記事の再評価のポップアップで 1〜5回から選ぶ（初期値3回。blog_ai_settings.auto_revision_max_rounds。1回なら繰り返さない）。改修しても点数が上がらなかった記事は、上限の前でも止める（同じ指摘で費用をかけ続けないため）。止めた理由（点数が上がらなかった・上限まで改修しても届かなかった）は、記事ごとのメッセージに残し、人が確認する。回ごとに「まとめて実行」を登録し（前の回が全部終わってから、まだ基準に満たない記事だけ。target_parameters の round・max_rounds・drafts）、1つの処理に詰めない（時間切れを避け、回ごとの点数の上がり方を画面で見られるように）。画面から始めるまとめて実行は、今までどおり1回。

**D-65-02 1日の上限** 1日に自動で再評価する記事の上限（30件）は、最初の品質診断の記事の数だけを数える。繰り返しの改修と、改修の後の診断は数えない（以前は、診断の後の改修も同じ数に入っていた）。

**D-65-03 編集案がある記事** 記事の再評価で、記事に作業中の編集案があれば、記事（WordPress の内容）ではなく編集案を診断する（以前は記事を診断し、作業中の編集案があるため改修もせず、診断の費用だけかかっていた）。AI が作ったままの編集案（origin が AI で、人が手を入れていない）は、その編集案を改修し、繰り返しも続ける。人が手を入れた編集案は、診断して点数を残すだけで、改修しない（人の作業を上書きしないため）。前回の診断の後に編集案が変わっていなければ、診断し直さない（毎日同じ編集案を診断しないため）。

### 項目66：処理ごとの費用の内訳（2026-10-06）

**D-66-01 処理ごとの内訳の表** 画面「AIの費用と残高」に「処理ごとの内訳」の表を加えた（利用者の要望。日ごと・モデルごとの表だけでは、何の処理にどれだけトークンと費用がかかっているかが分からないため）。処理（品質診断・記事改修などの実行モード、音声の操作は方式 A・B・C ごと）と、きっかけ（人が実行／自動：定期実行とその続きの処理。ai_generations.requested_by がないもの）と、使ったモデル（音声の操作は、聞き取り・判断・返事の声のモデル。利用者の要望で追加）ごとに、Requests・Input tokens・うちキャッシュ済み・Output tokens・Web Searches・費用の目安・1回あたり・割合を、費用の多い順に出す。期間は、日ごとの表と同じ（直近7・30・90日。UTC の日付）。日ごと・モデルごとの表（OpenAI の Usage の画面と比べる）は、そのまま残す。

### 項目67：画面「AdSense」（2026-10-06）

**D-67-01 AdSense のホームと同じ見方の画面** 選択中のブログの AdSense を、AdSense の画面のホームと同じ見方のカードで出す画面「AdSense」を作った（`/analytics/adsense`。利用者の要望。置き場所は、できたものを見てから利用者が決める。トップページの「分析」の入口から開く）。カードは、推定収益額（本日・昨日・過去7日間・今月と、それぞれ先週の同じ曜日・前の7日間・前年同期との比較）、残高と前回の支払い、パフォーマンス（過去7日間とその前の7日間：ページビュー・ページのインプレッション収益（ページ RPM）・表示回数・クリック数・CPC・ページ CTR と、日ごとの小さな線のグラフ）、広告ユニット・国・入札方法・トラフィックソース（過去7日間の推定収益額・割合と、その前の7日間）。過去7日間は、AdSense と同じく昨日までの7日間。

**D-67-02 取り方** 本日の数値と、残高・前回の支払いは、画面を開いたときに AdSense API に問い合わせる（reports:generate の TODAY と payments。30分は結果を使い回し、「最新にする」で取り直す。失敗しても画面は出す）。残高と支払いは AdSense のアカウント全体の値（ブログごとには分けられない）。それ以外は、毎日の同期（Googleとの同期）で保存した数値から計算する。広告ユニット・国・入札方法・トラフィックソースごと×日は、毎日の同期で直近28日以上を取り直して保存する（google_adsense_dimension_daily）。AdSense API が受け付けない分け方は、保存せずに実行記録の補足に残す。ページのインプレッション収益・CPC・ページ CTR は、保存した推定収益額・ページビュー・クリック数から計算する（新しく取らない）。権限は、今の AdSense の読み取りのまま。

### 項目68：料金表の音声のモデル（2026-10-06）

**D-68-01 料金表に音声のモデルを出す** 画面「AIの設定」の「API実行の料金表」に、「音声の操作のモデル」の表を加えた（利用者の要望。処理ごとの内訳に音声のモデルが出るのに、料金表になかったため）。聞き取りのモデル（1分あたり）・返事の声のモデル（1分あたり。文字数から話す時間を見積もる）・リアルタイム会話のモデル（音声と文字の、入力・キャッシュ済みの入力・出力。1Mトークンあたり）と、どの方式で使っているかを出す。方式 A の判断のモデルは、文章のモデルの料金で計算するため、そちらの表を見る。

**D-68-02 音声のモデルも照合する** 音声の操作のモデルの料金も、料金表（ai_prices）に入れ、毎日の公式のページとの照合の対象にした（利用者の要望。D-58-06 で後回しにしていたもの）。聞き取りのモデル（1分あたり）とリアルタイム会話のモデル（音声と文字の、入力・キャッシュ済みの入力・出力）は料金のページの表から、返事の声のモデル（文字の入力・音声の出力。100万トークンあたり）はモデルのページから読む（返事の声は料金のページの表にないため）。値上がりは自動で反映し、値下がりは人が確認する（ほかのモデルと同じ）。返事の声の1分あたりの料金は、音声の出力 × 1分の音声のトークン数（1,250。設定）で計算する（以前の設定の1分 $0.015 と同じ値になる）。音声の費用の計算（VoiceService・VoiceRealtimeService）は、料金表の値を使う（`App\Services\Voice\VoicePrices`。料金表になければ設定の値）。料金表には、今の設定の値を初めの値として入れた（Migration）。

### 項目69：メニューの「履歴」（2026-10-06）

**D-69-01 履歴のメニュー** メニューバーの「設定」の左に「履歴」（HISTORY）を加え、その中の「WordPressとの同期」で、同期の記録の画面を開くようにした（`App\Support\MenuItems`。利用者の要望。トップページでは、ほかのメニューと同じく横の画面のパネルに開く）。同期の記録の画面の題名を「WordPressとの同期の履歴」にし、トップページの同期のパネル・同期の状態の欄・取り込んだデータの画面のリンクの名前も同じにした。同期の記録の画面は、実行ごとに折りたたみ、押すと対象ごとの表が開く（初めは全て閉じる）。

**D-69-02 画面の題名にブログ名を付けない** BlogOS はブログを選んだ状態が前提で、ヘッダーに選択中のブログ名が出ているため、画面の題名の後ろに付けていたブログ名（例：「AIの設定（ブログ名）」）を、全ての画面で外した（利用者の判断。ヘッダーにブログ名を出す前の名残だった）。

### 項目70：記事の再評価の繰り返しで点数が上がらない問題（2026-10-07）

本番の記録（D-63-30 のコマンド。28記事）で、2回目の改修の後の診断が平均 −1.0点（22件中13件で下がった）、最後の診断で基準以上は3記事だった。原因と対応は次のとおり（利用者の判断）。

**D-70-01 情報の時点（採点の基準の変更）** 28記事全てで `accuracy.environment_shown`（確認した環境）と `trust.update_info`（情報の時点）が最後まで ○ にならず、改修でも「人の確認の情報がない」として直さなかった（AI が直せない項目で、AI の点数の満点の約89点から4点を失い、95点にほぼ届かない）。人の動作確認とスクリーンショットの負担を外すため、`accuracy.environment_shown` を「情報の時点・対象のバージョン・根拠」、`trust.update_info` を「情報の時点（年月）と対象のバージョン」にした（共通基準 2.1.0）。記事の冒頭（この記事で分かることの直後）に、情報の時点の段落（`info-as-of`。`html-rules.md` 3-16）を書く。人が動作を確認していない内容を「確認した」と書かない。人の動作確認は、必須条件 `req.verified`（人が判定）で見る。あわせて、`type.do_result` は画面の表示が結果の場合にスクリーンショットの依頼の目印と画面の説明でもよい、`nav.child` は導線を張る先の記事がまだない場合は ○ とした（si-note 2.1.0）。SEO・Google の評価の上では、試していないことを書かずに情報の時点と根拠を示せば、信頼の面はおおむね満たせると判断した。

**D-70-02 診断に画像の目印の中身を渡す** 編集案の本文の `[[画像:ID]]` が診断からは目印のままで、「図を確認できない」として `reader.diagrams`・`original.diagrams` を △・× にしていた（同じ本文でも回によって △ と × が揺れた）。編集案の診断の指示文に、目印ごとの種類・題名・描く内容・alt と作成済みかを渡し、作成中の画像も内容のとおりに作られるものとして判定させる（品質診断テンプレート 2.2.0）。

**D-70-03 直していない所を崩さない** 改修の後に ○ から下がった項目の上位が、メタディスクリプション（14件）・タイトルの魅力（13件）・FAQ（10件）・図や表の配置（9件）・タイトルの形（9件）だった。改修のたびにタイトル・メタディスクリプションを書き直していたことと、診断が毎回全項目を判定し直すことによる。(1) タイトル・メタディスクリプションは、その指摘（`seo.title_keyword`・`seo.title_appeal`・`seo.title_form`・`seo.meta_description`）を渡した改修だけ AI の出力を使い、それ以外は今のものを使う（BlogOS が決める。評価がない記事の改修は、これまでどおり AI の出力）。(2) 改修の指示文に「指摘にない項目に関わる部分は、必要な場合を除き変えない」を加えた（記事改修テンプレート 1.4.0）。(3) 編集案の診断に、改修の元にした評価の判定と理由を渡し、前回 ○ の項目は、その部分の本文が変わって基準を満たさなくなった場合だけ下げ、下げる理由に変わった箇所を書かせる。

**D-70-04 点数が下がった回は前の版に戻す** 回ごとに同じ編集案を上書きしていたため、2回目で下がって止まると、点数の低い版が残っていた（例：87.0点 → 79.2点）。前の回の編集案を改修した回で点数が下がった場合は、編集案の変更の記録から、その改修の前の版（タイトル・本文・抜粋・メタディスクリプション）に戻して止め、記事ごとのメッセージに残す（`DraftService::restoreBeforeAiOutput`）。人が手を入れた編集案は戻さない。戻した編集案の評価は下がった回のものが最新のため、次の記事の再評価で診断し直される。

**D-70-05 その記事の改修では直せない指摘を外す** 必須条件 `req.not_orphan`（孤立記事でない）は、ほかの記事からこの記事へのリンクが要り、その記事を改修しても直らない（AI は毎回「この記事の編集だけでは設置できない」と答えていた）。改修の指摘に入れず（`RevisionFindingService::NOT_FIXABLE_BY_REVISION`）、満たさない必須条件がこれだけの記事は、点数が基準以上なら改修しない・繰り返しを止める。孤立記事は、子ロードマップの編集案で直す（D-70-06）。

**D-70-06 孤立記事をロードマップに載せる** サイトの設計（記事は必ずロードマップのどこかに所属する。子ロードマップにはカテゴリの公開済みの記事を全て載せる。`site-design.md`・`html-rules.md` 3-15）に従い、孤立記事を直す場所は、まずそのカテゴリの子ロードマップとした（利用者の判断）。記事の再評価（`ai:auto-reevaluate`）で、改修まで有効にしたブログでは、子ロードマップに載っていない記事（内部リンクの確認の「ロードマップに載っていない記事」。孤立記事を含む）を子ロードマップのページごとにまとめ、そのページの改修を API で実行して編集案にする（`RoadmapLinkService`。1日3ページまで。モデルは記事の再評価の改修の設定）。改修の指示は「人が提供した情報」の「ロードマップに載せる記事」（記事の目印 `[[記事:WordPressのID]]`・タイトル・主の検索意図・対象のバージョン）を、内容に合うステップに載せることだけとし、品質の指摘は渡さず（記録もしない）、タイトル・メタディスクリプションは変えない。ロードマップのページに作業中の編集案がある場合と、同じページの改修を実行中の場合は作らない（人の作業を消さない・二重に作らない）。記事の編集案の画面には、その記事を載せるロードマップの編集案へのリンクを出す。反映は人が行い、記事とロードマップの反映の順番は問わない（記事は公開済みのため）。カテゴリのロードマップのページがない記事は作らず、内部リンクの確認の画面の孤立記事の理由に「カテゴリの立ち上げで作ってください」と出す。同じカテゴリのほかの記事の関連記事・次に読む記事からのリンクは、何記事も同時に書き換えることになるため、今回は扱わない。

**D-70-07 繰り返しの目標を 95点にする** 見直しの後の本番の記録（直近1日）で、基準（90点）以上の編集案が24記事になったが、多くは 90〜94点で止まっていた。品質基準の合格（`scoring.md`：95点以上）に合わせ、受け入れの目安の点数（`blogos.ai.acceptance_score`。記事の再評価の繰り返しの目標・まとめて実行の基準の初期値・AI 実行記録の受け入れの目安）を 90 から 95 にした（利用者の判断）。前の目標に届いて止まった、AI が作ったままの編集案（その回のまとめて実行の目標（`below_score`）以上・今の目標未満）は、記事に再評価の理由がなくても、記事の再評価で診断し直して改修を続ける（理由「目標の点数の引き上げ」。あと少しで届くため、1日の上限の中で先に回す）。点数が上がらない・上限の回数・前の版に戻した、で止まった編集案は、毎日同じ費用をかけ続けないため、改修し直さない（編集案が変われば、ふだんどおり診断し直す）。

**D-70-08 項目ごとの判定の理由を確かめる** 最後まで ○ にならない項目の上位（`reader.terms` 専門用語の説明・`intent.no_extra_search` 追加の検索が要らない）の原因（基準が厳しすぎるのか、改修の直し方が足りないのか）を本番の記録で確かめるため、`blogos:report-revision-rounds` に `--items`（項目のキーをカンマ区切り）・`--limit` を加えた。項目ごとに、最後の診断の判定の内訳と、○ でない記事の判定の理由・指摘（どこが・何が足りないか・どう直すか）・最後の改修での対応（直した・一部直した・直さなかったと、その理由）を出す（読み取りだけ）。

**D-70-09 専門用語の説明・追加の検索が要らない、の基準を確かめられる範囲にする** D-70-08 のコマンドの本番の結果（`reader.terms`：△26・×24・○6、`intent.no_extra_search`：△45・○11）から、原因は基準が広すぎることと分かった。`reader.terms` は「この記事で分かること」（本文より必ず前にある）・内部リンクの文字（BlogOS が記事のタイトルにする）・コードの中の名前・日常の言葉・BlogOS が入れる表示まで、初出の直後の説明を求められていた。`intent.no_extra_search` は、ほぼすべてが「実際に動かした結果・確認した環境・公式情報との照合結果がない」ことを理由にしていた（D-70-01 で外した動作確認が、この項目に入り込んでいた）。あわせて、改修が「実行確認をしていない」「公開前に確認が必要」などの文を本文に書いていた。対応（利用者の判断）：(A) `reader.terms` は、本文で初めて出る段落の中かその直後で説明すればよいとし、説明の対象にしない箇所（内部リンクの文字・教材の書名・BlogOS が入れる表示・コードの中の名前。コードは直後の説明で理解に必要な部分を説明する）と日常の言葉の例、判定（説明が遅い・ない語が1〜2個で △、3個以上で ×）を `profile.md` 3-5 に加えた。(B) `intent.no_extra_search` は、前提・手順・期待される結果・つまずく点・次の一歩が記事の中で完結しているかで判定し、実際に動かした結果・確認した環境・公式情報との照合結果の有無では判定しない（`req.verified`・`accuracy.official` で人が見る）。読者ごとに違う内容は、何をどこで確認すればよいかを書けば完結とする（共通基準 2.2.0・si-note 2.2.0）。(C) 改修・新規記事作成で、確認していないこと・人への依頼を本文に書かず「確認が必要な点」に書く、今の本文にあれば削除する、とした（記事改修 1.5.0・新規記事作成 1.2.9）。(D) 品質診断で、BlogOS が入れる部分（広告を含むことの表示・PR の印・広告）を判定の対象にしない、とした（品質診断 2.3.0）。品質基準のバージョンを上げたため、全ての記事が再び「品質基準・テンプレートの更新」で再評価の対象になる。

### 項目71：サーバー情報（2026-10-07）

**D-71-01 サーバーの状態を BlogOS で見る** メニューの「情報」に「サーバー情報」の画面を加えた（利用者の要望。`App\Services\ServerStatusService`）。開いたときに読み取るだけで、DB への書き込み・削除はしない。全ブログ共通のため、ブログを選んでいなくても開ける。出すもの：(1) サーバーの負荷（ロードアベレージ・CPU の数・PHP のバージョン・メモリと時間の上限）。XServer は共用のサーバーのため、ほかの利用者の分も含む目安とする。(2) DB の全体の容量と、テーブルごとの件数（数える）・容量（MySQL の管理情報。容量の大きい順）。(3) 古い記録の削除（`model:prune`）の対象の記録ごとの、件数・一番古い記録・今削除の対象の件数（各モデルの `prunable()`。削除が働いているかを見る）。(4) キューの待っている処理・処理中・失敗した処理。(5) BlogOS のフォルダの中のログ・保存ファイル・一時ファイルの容量。契約上のディスクの残りと、BlogOS だけの CPU の使用量は PHP から正しく読み取れないため出さない（サーバーパネルで確認する）。推移の記録は、使ってみて必要になってから加える。画面のアニメーションは見ている人のブラウザで動くため、サーバーの負荷にはならない。

**D-71-02 DB の使用率** DB の容量の上限は MySQL から読み取れないため、XServer のサーバーパネル（データベース → MySQL設定）の値（5000MB）を設定 `blogos.server.db_capacity_mb`（`BLOGOS_DB_CAPACITY_MB`。空にすると使用率を出さない）に入れ、使用率を出す（利用者の要望）。使用率は、データと索引の合計を上限で割る（本番で、データと索引の合計 274.4MB とサーバーパネルの値 275.5MB がほぼ一致した）。

**D-71-03 サーバーの基本情報** サーバーパネルの「サーバー情報」のうち、サーバー番号・ホスト名・IPアドレスを、サーバー情報の画面の先頭に出す（利用者の要望）。サーバー番号はホスト名の先頭（`sv12345.xserver.jp` の `sv12345`）、IPアドレスは画面を開いたときの受け口（`SERVER_ADDR`。なければホスト名から引く）から読む。読めないものは「読み取れない」と出す。OS・CPU・メモリーも出したが、PHP から読める値がサーバーパネルの表示と合わず、混乱を招くため外した（利用者の判断）。画面の上に、XServer のサーバーパネル（ログインの画面。設定 `blogos.server.panel_url`）へのリンクを出す（別のタブで開く）。

**D-71-04 WordPress の DB** サーバー情報の画面に、WordPress の DB も BlogOS の DB と同じ形（使用率・テーブルごとの件数と容量）で出す（利用者の要望）。XServer の DB は DB ごとに別のユーザーで、BlogOS の DB のユーザーは WordPress の DB を見られないため、サーバーパネルで WordPress の DB のアクセス権所有ユーザーに BlogOS の DB のユーザーを足した（利用者の判断。テーブルごとまで見たいことと、BlogOS を扱うのは利用者だけであることから。XServer のアクセス権は読み取りだけに絞れず、権限の上では BlogOS から WordPress の DB を書き換えられる。WordPress のサイトヘルスの API から全体の容量だけを読む案もあった）。BlogOS は読むだけ（select）にする。BlogOS の DB のユーザーで見える、ほかの DB を全て出し（MySQL の管理用の DB は除く）、WordPress の DB なら設定（options の home）の URL から登録しているブログを探して名前を出す（`ServerStatusService::otherDatabases`）。見える DB がなければ、アクセス権の足し方を出す。

**D-71-05 サーバーの負荷を出さない** サーバーの負荷の欄（ロードアベレージ・PHP が使えるメモリの上限・画面の処理の時間の上限）を外し、PHP のバージョンだけをサーバーの基本情報に移した（利用者の判断）。ロードアベレージは共用のサーバー全体の値で、サーバーパネルのリソースモニター（契約ごとの CPU・メモリー・転送量）と意味が違う。契約ごとの使用量（cgroup）は、本番で `/sys/fs/cgroup` の値を読めなかったため、使用率で出すのは見送った。負荷は、サーバーパネルのリソースモニターで見る。cgroup v1 の場所（`/sys/fs/cgroup/memory` など）も確かめたが、読めたのはサーバー全体などの大きな単位の値（メモリーの使用量 約13.3GB。リソースモニターの契約の分は最大 0.9GB）で、契約の分（`u_snnsk0115`）は読めなかった。

**D-71-06 名前と並び** 画面とメニューの名前を「サーバー情報」から「XServer情報」にし、メニューの「情報」の並びを、XServer情報・WordPress情報・WordPress API情報・OpenAI API料金表情報の順にした（利用者の判断）。

**D-71-07 DB（BlogOS）の WordPress のデータのテーブル** XServer情報の DB（BlogOS）の「テーブルごとの件数と容量」で、取り込んだ WordPress のデータの11テーブル（posts・pages など）を、取り込んだ WordPress のデータの画面と同じ形にする（利用者の要望）。テーブルの欄は「名前（テーブル名）」で、名前をそのテーブルの一覧へのリンクにし、列は、テーブル・件数・うちWordPress側で削除済み・容量（データと索引）の順にする。ほかのテーブルは今のまま（テーブル名だけで、削除済みの欄は空。のちに D-80-01 で、全テーブルを日本語名で出すことにした）。件数・削除済みの件数は、この画面のほかの件数と同じく全ブログの分（取り込んだ WordPress のデータの画面は、選択中のブログの分）。一覧は選択中のブログの分を出すため、ブログを選んでいなければリンクにしない。WordPress の DB の欄は変えない。

**D-71-08 BlogOS の DB のブログごとの内訳** XServer情報の DB（BlogOS）は全ブログを合わせた値のため、全体の使用率・データと索引はそのままに、その下にブログごとと「共通（ブログに属さない）」の内訳（容量・使用率・全体に占める割合）を出し、テーブルごとの表にも、ブログごとの「件数／容量」の列を足す（利用者の要望。WordPress の DB はブログごとに DB が分かれているため、今のままでブログごとに見られる）。件数は数えた値。容量は、MySQL がテーブル単位でしか持たないため見積もりで、テーブルの容量（データと索引）を、行のデータの長さの合計の割合でブログに分ける（件数の割合より、本文の長い記事の多いブログを正しく反映する。索引などの分も同じ割合）。どのブログの行かは blog_id（blogs は id）で決め、blog_id のないテーブルは外部キーを1つたどった親のテーブル（AIの一括処理の対象 → AIの一括処理 など）の blog_id で決める。どちらもない行（利用者・キュー・料金表など）・blog_id が空の行・行のないテーブルの容量（MySQL が最低限とる分）は「共通」に入れる。アーカイブしたブログも、データが残っているため出す（「（アーカイブ）」と付ける）。画面を開くたびに数えていたが、重いため定期実行で計算するようにした（D-71-09。`ServerStatusService::blogBreakdown`）。

**D-71-09 内訳は定期実行で計算する** 内訳の計算（D-71-08）は、テーブルの全ての行のデータの長さを数えるため重く（本番で XServer情報の画面が開くまで約4秒。データが増えるほど遅くなる）、画面を開いたときには計算せず、定期実行「DBの使用量の計算」（`database:measure-usage`）で計算して DB に保存し、画面は最新の結果を読むだけにする（利用者の判断。結果を数分使い回す案・容量を件数の割合で分ける案もあった）。保存は、計算1回につき1行の `database_usage_measurements`（計算した日時・全体の容量・上限・かかった時間・定期実行の記録）と、「テーブル × ブログ（共通は blog_id が空）」ごとの `database_usage_items`（件数・容量の見積もり）に分ける（JSON にまとめず、一覧・詳細の画面で行として確かめられ、ブログごとの増え方も追えるため）。90日より古い計算は、古い記録の削除で消す（内訳も一緒に消える）。この定期実行は決まった時刻ではなく、その日の定期実行が全て終わった後に動く（利用者の要望。`after_all`）：定期実行が1つ終わるたびに、今日（日本時間）動く予定の定期実行（有効で、毎日のもの・毎週のうち今日の曜日のもの）が全て今日の定期実行として終わっていて、動いている定期実行がなく、今日まだ登録していなければ、Queue に定期実行として登録する（「今すぐ実行」は数えない。古い記録の削除は止められず毎日動くため、毎日1回は計算される。`ScheduledTaskService::startAfterAll`）。設定のポップアップでは時刻を変えられず「毎日、その日の定期実行が全て終わった後」と出し、有効・無効だけ変えられる。メニューの「設定 → 即時実行」からも計算できる。画面では「〇〇 時点」と計算にかかった時間・計算の記録へのリンクを出し、割合は計算の時点の全体・上限で出す。まだ計算していなければ、そう出す。新しい2つのテーブルも、ほかのテーブルと同じく日本語名・一覧・詳細・列の説明を付ける（D-80）。

### 項目72：履歴の画面の形をそろえる（2026-10-07）

**D-72-01 履歴の画面の形** メニューの「履歴」の6画面（ログイン履歴・ブログ情報の同期履歴・WordPressとの同期履歴・Googleとの同期履歴・OpenAI API料金表との同期履歴・定期実行履歴）を、同じ形にそろえた（利用者の要望）。題名の横に説明のツールチップ、その下にトップページに戻るリンク（と、最後の照合などの情報・しぼり込み）、パネルの中に表の題名・「表示件数：〇件（新しい順、最大〇件）」・表の順に出す。表の題名には件数を付けない。

**D-72-02 全ての履歴をページに分ける** 6画面とも、定期実行履歴と同じく、新しい順に1ページ最大50件（`App\Support\HistoryPage::PER_PAGE`）で、ページに分けて全件を出す（利用者の判断。以前は画面ごとに最大200・100・30件などで、それより古い記録は出なかった）。表示件数の行は「表示件数：〇件（新しい順、最大50件。全〇件をページに分けて表示）」（`partials/history-count`）、表の下にページの送りを出す。ブログ情報の同期履歴の2つの表は、別々にページを送る（ページの番号の名前を `page`・`settings_page` に分ける）。

**D-72-03 最後の実行の行** 6画面とも、トップページに戻るリンクの下に、一番新しい記録の日時と結果を1行で出す（利用者の要望。`partials/history-last`）。ログイン履歴「最後の記録」（ログイン成功などの種類）・ブログ情報の同期履歴「最後の同期」（選択中のブログの WordPress との同期。サイト設定は同期で取り込むため）・WordPressとの同期履歴「最後の同期」・Googleとの同期履歴「最後の取得」（サービスと結果）・OpenAI API料金表との同期履歴「最後の照合」（以前から）・定期実行履歴「最後の実行」（内容と状態。しぼり込んでいれば、その定期実行の）。

**D-72-04 日時は全て日本時間で出す** ログイン履歴の「最後の記録」（日本時間）と表の一番上（UTC のまま）が9時間ずれていた（利用者の指摘）。DB の日時は UTC で保存しているため、画面に出す日時は全て `App\Support\DisplayTime`（D-19-03）で日本時間にする。UTC のまま出していた、ログイン履歴・ブログ情報の同期履歴の表、ブログの一覧・詳細（登録・更新・アーカイブの日時、認証の最終確認・最後の失敗、サイト設定の同期日時）、認証情報のポップアップの最後の失敗を直した。画面で見るものは全て日本時間にそろえる（利用者の判断。画面によって日本時間と UTC が混ざると混乱するため。保存と処理・AI への指示文は UTC のままでよい）。変更の記録の変更前・変更後と、取り込んだデータの列の値は、名前が `_at`・`_gmt` で終わる日時を日本時間にする（`DisplayTime::value`。WordPress の `date`・`modified` はサイトのタイムゾーンの時刻で保存しているため、そのまま）。WordPress API情報の画面の応答の本文は、`_gmt` の日時と、同じ名前の `_gmt` がある日時（`date`・`modified` など）と、タイムゾーン付きの日時を、応答のヘッダーは Date・Last-Modified・Expires を、日本時間にして「（日本時間）」を付ける（`DisplayTime::apiBody`・`apiHeaders`）。

**D-72-05 情報の画面の形** メニューの「情報」の XServer情報・WordPress情報・OpenAI API料金表情報を、履歴の画面と同じ形にした（利用者の要望。WordPress API情報は対象外）。画面の説明の文を題名の横のツールチップに移し、トップページに戻るリンクの下に、最後の実行の行（XServer情報「最後の読み取り」（開いた日時）・WordPress情報「最後の確認」（WordPressの更新確認の定期実行・即時実行の、一番新しい実行と状態。なければ確認した日時）・OpenAI API料金表情報「最後の照合」（成功・一部失敗））を出す。表はパネルに入れ、パネルの題名に件数を付けない。記録の一覧ではないため、ページには分けず、件数が変わる表（WordPress情報）だけ「表示件数：〇件」を出す。表やパネルの下の補足の文は、その項目（サーバー番号・使用率）やパネルの題名（古い記録の削除・キュー・ファイル・料金表の2つの表）のツールチップに移す（利用者の判断）。WordPress情報は、本体・プラグイン・テーマをそれぞれのパネルに分け、最後の確認の結果は、定期実行の記録がなければ確認した日時から「成功」とする。WordPress API情報は、対象のブログをパネルの題名にしてパネルで出し、各エンドポイントの画面の戻るリンクを「WordPress API情報に戻る」にした。

**D-72-07 取り込んだ WordPress のデータの一覧** 取り込んだ WordPress のデータの11画面（投稿・固定ページ・メディアなど）を、WordPress API情報の画面と同じ形にした（利用者の要望）。絞り込みの条件はパネル「条件」（ironman では「FILTER 条件」）、件数と表はパネル「レコード」（ironman では「RECORD レコード」）にまとめ、1ページ最大50件（以前は100件）で、件数は「表示件数：〇件（{並びの列}昇順、最大50件。全〇件をページに分けて表示）」の形で出す（`partials/history-count` に並び順を渡せるようにした）。並びは、これまでどおり一覧の最初の列（wordpress_id・slug）の昇順。

**D-72-08 レコードの詳細の列の説明** 取り込んだ WordPress のデータのレコードの詳細の画面（11テーブル）は、レコードの全ての列を出している（確認済み）。列の名前の横の「?」に、何を保持する列かの説明を出す（利用者の要望。`App\Support\WordPressColumns`。テーブルごとの説明を優先し、なければ共通の説明）。全ての列に説明があることをテストで確かめる（列を足したら説明も足す）。

**D-72-09 レコードの詳細の画面の形** 取り込んだ WordPress のデータのレコードの詳細の画面を、次のようにした（利用者の要望）。(1) パネル「列の値」を「詳細」（ironman では「DETAIL 詳細」）にする。(2) 「カテゴリ・タグ」を「関連」（ironman では「RELATION 関連」）にし、詳細の列の値からつながるデータを全て出す（ブログ・投稿者・アイキャッチ画像・親・添付先・投稿タイプ・投稿ステータス・タクソノミー。投稿はカテゴリ・タグも。取り込んだデータにないものは値だけ出す。`WordPressRecordController::RELATIONS`）。(3) 「変更履歴（新しい順、最大500件）」を「変更履歴」（ironman では「HISTORY 変更履歴」）にし、ほかの履歴の画面と同じく表示件数の行と1ページ最大50件のページ送りにする。履歴は「日時・変更の元・項目」の行だけを出し、押すと、その履歴の全ての項目を詳細と同じ並べ方で開く。履歴の項目名にも、詳細と同じく「?」で何を保持する列かの説明を出す（`WordPressColumns::describeHistory`。全ての履歴の列に説明があることをテストで確かめる）。

**D-72-10 WordPress API情報の詳細の表** WordPress API情報の画面で、1件のデータの応答（各データの詳細と、API Root・Settings）は、レスポンス本文を開かなくても見られるよう、レスポンスヘッダーの上に「詳細」の表を出す（利用者の要望）。取り込んだデータの詳細の画面と同じく、全ての項目を削らずに並べ、項目名は折り返さず、「?」で何を保持する項目かの説明を出し、長い値は開いて見る形にする。入れ子の項目は、まとまりの名前の行（例：_links → self → 0 → href）を押すと中の項目の表が開く形にする（「.」でつなぐと項目名の列が長くなりすぎたため。利用者の判断。`wordpress-api/fields`）。説明の「?」は、入れ子でない一番上の項目だけに付け、入れ子のまとまりとその中の項目には付けない（プラグインの項目（aioseo_head_json など）に説明がなく、_links の中は全て同じ説明で意味が薄かったため。利用者の判断）。値が数字・文字だけの一覧は1行にまとめる。API Root の routes（全ての API の道筋と引数）は量が多いため、まとめて1行（JSON）で出す。日時は日本時間に直す（`App\Support\WordPressApiFields`）。

**D-72-11 WordPress API情報の詳細の題名** 詳細の画面の題名を「WordPress API情報：カテゴリ（1）」から「WordPress API情報：カテゴリ：{名前}」にした（利用者の要望）。名前は、投稿・固定ページ・メディアはタイトル（入力したそのままの文字）、そのほかは name。取り出せなければ ID（`ApiInspectionService::name`）。

**D-72-12 WordPress API情報の条件の表** 条件のパネルの中を、名前と入力欄を交互に並べた表（色・枠なし。`.filter-table`）にした（利用者の要望）。1行目は context・page・per_page、2行目は status・search、3行目は orderby・order（並び替えできる一覧だけ）（一覧の画面だけ。詳細の画面は context だけ）。名前は「?」付きで折り返さず、「取得」は表の下の右端に置く。入力欄・選択欄は同じ幅にして列の位置をそろえる。API Root・Settings（1件だけを返す）は、指定する条件がないため、条件のパネルを出さない（利用者の指摘）。

**D-72-13 WordPress API情報の一覧** 一覧の画面を、次のようにした（利用者の要望。`ApiInspectionService::ORDERBY`・`COLUMNS`）。(1) X-WP-Total・X-WP-TotalPages に「?」で説明を付ける。(2) 並び替えできる一覧（投稿・固定ページ・メディア・カテゴリ・タグ・ユーザー）は、初めは ID の昇順（orderby=id・order=asc）で取得し、条件の3行目に orderby（データの種類ごとの選択肢）・order を置く。ステータス・投稿タイプ・タクソノミーは、WordPress API が並び替えに対応していない（名前をキーにしたまとまりで返す）ため、今のまま。(3) 一覧の表の列を、データの種類ごとに決めた（投稿：ID・status・名前・タイトル。メディア：ID・status・名前・タイトル・mime_type。固定ページ：ID・status・slug・名前・タイトル。そのほか：ID・slug・名前・タイトル）。名前・タイトル以外の列は折り返さない。

**D-72-14 関連を詳細にまとめる** 取り込んだ WordPress のデータの詳細の画面の「関連」のパネル（D-72-09）をなくし、詳細の表にまとめる（利用者の要望）。値はそのまま出し、つながる先がある列は、値の横に「（リンク）」で出す（例：parent_id の横に「（JavaScript #1）」、blog_id の横にブログの名前）。つながる先がない（値が空・0）ときは、何も出さない（「（なし）」とも出さない）。列ではなく別の表でつなぐもの（投稿のカテゴリ・タグ。今はこの2つだけ）は、関連のパネルに残して分ける（そのテーブルの値として持つものと、値ではないが関連しているものを分けて確かめるため。利用者の判断）。関連のパネルは、そうしたつながりがあるテーブル（投稿）だけに出し、ないときは「なし」と出す。

**D-72-15 変更履歴の値のつながる先** 変更履歴の各行の表も、詳細と同じく、つながる先がある列は値の横に「（リンク）」で出す（利用者の要望。`WordPressRecordController::historyLinks`）。blog_id はブログ、そのレコードを指す列（例：category_id）はこのレコード、wordpress_push_operation_id は反映記録、sync_run_id は同期の記録（WordPressとの同期履歴へ）、user_id は変えた人の名前（リンクなし）。変更前・変更後（old_value・new_value）は、変えた項目（field）がつながる先を持つ列（例：parent_id）のときに、その値のつながる先を出す。空なら出さない。つながる先の求め方は、詳細と共通（`resolve`）。

**D-72-06 パネルの動きを全ての画面で** ironman テーマの、パネルにマウスを乗せたときの光と枠を流れる電気が、トップページのパネル（`.hud-panel`）にしかなかった（線を置く `js/dashboard/panel-flow.js` をトップページだけで読み込み、CSS も `.hud-panel` だけだった）。トップページの横の画面のパネルの中と、全画面の各画面のパネル（`.panel`）でも動くよう、線を置く処理を全画面共通の `js/script.js`（`startPanelFlow`）に、見た目を `components/panel.css` に移した（利用者の要望。`panel-flow.js` は削除）。

### 項目73：ironman テーマの動きの負荷（2026-10-07）

Chrome のタスクマネージャーで、トップページを開いているだけで CPU 約30（1コアを使い切って100）、動きを減らす設定で約0.5だった。アークリアクターと線を止めて状態のパネルにマウスを乗せている間だけ動かす試し（後で破棄）では、止めている間 5〜9・動いている間 25〜27 で、負荷のほとんどはアークリアクターと分かった。進め方（利用者の判断）：(1) アークリアクターを重ねた SVG に分け、見た目を変えずに根本的に軽くなるか試す。(2) 負荷を抑えたいときのため、アニメーションごとに有効・無効を切り替える設定（設定 → 画面のテーマのポップアップ。ブラウザごとに覚える。負荷の目安を添える。アークリアクターは動かす条件を選べる）を作る。(3) アークリアクターからの線は、全ての状態のパネル・入口のパネルにつなぎ、普段は出さず、マウスを乗せている間だけ出して流す（パネルの中身と数が変わる予定のため）。その後、ウルトラワイドの画面に限った配置を調整する。

**D-73-01 アークリアクターを重ねた SVG に分ける** 1枚の SVG の中で一部が動くと、ブラウザは SVG 全体（にじみの計算を含む）を描き直していた。同じ大きさの SVG（`.reactor-layer`）を下から順に重ね、動かない金属は動く部分の上下に分けて置き、回転・脈打ちは重ねた SVG そのものに付けた（ブラウザが描き直さずに動かせる）。描く中身・色・重なりの順は1枚のときと同じにし、部品（defs）は一番下の SVG に置いてほかの SVG からも使う。1枚のときに、脈打ちの CSS の filter・opacity が要素の filter・opacity の指定より優先されて効いていなかった2か所（三角の後ろの光・中心の光）は、見た目を変えないよう指定を外した。描き直しが残るのは、線の模様が流れるコイルの電気・コイルごとにずらして脈打つ窓の光・形 2 のコアの背面のコイル。HUD の円は SVG の箱の真ん中で回すため、Safari で拡大すると中心がずれる件も直った（以前は SVG の中の座標で中心を指定していた）。本番で CPU は約30から25〜28に下がった。

**D-73-02 アニメーションの設定** 設定 → 画面のテーマのポップアップに「アニメーション」の欄を加え（ironman だけ）、動きごとに動かす・止めるを選べるようにした。負荷は機器・画面の大きさで変わるため、このブラウザだけに保存する（localStorage の `blogos.animations`。表示する前に html の `data-anim-*` に写す：`layouts/head`）。変えるとすぐ反映し、ほかのタブ・横の画面のパネルの中にも反映する（storage の知らせ）。項目と負荷の目安：アークリアクター（大。常に動かす／次のときだけ動かす（トップページのパネルにマウスを乗せている間・音声の操作中・同期の実行中。複数選べる）／止める。止めている間は、光の脈打ちの一番暗いところで止め、回転・電気の流れは止めた位置のまま）・背景の格子の光（中）・アークリアクターからの線の電気（小）・パネルの枠の電気（小）・ボタンとメニューの枠の電気（小）・ポップアップの枠の電気（小）・点滅（ごく小）・時計の秒（ごく小。止めると分まで出す）・画面を開いたときの動き（ごく小）。「全て動かす」「全て止める」も置く。初めの値は全て動かす。その後、設定の欄を ironman の選択欄の中に移し、ironman を選んでいるときだけ変えられ、「切替」を押したときに保存する形にした（変えたときにすぐ反映するのはやめた。利用者の判断）。テーマの説明はテーマ名の「?」に、アークリアクターの「止める」の説明はその「?」に出し、「全て動かす」「全て止める」は「アニメーション」の右に置く。どのテーマの画面からでも開けるよう、欄の動きは欄の部品（`themes/ironman/components/animation-settings`）の JavaScript で行う。CSS だけで動くものは `css/accessibility.css`、JavaScript で動かすものは `js/script.js`（アークリアクターは Web Animations API で止める）と `js/dashboard/connectors.js` で止める。パソコンの「動きを減らす」設定にしている場合は、設定にかかわらず止まる。本番で「全て止める」にすると、何もしていないときの CPU は約0.1（瞬間的に3前後）になった（押した直後はポップアップの表示などの分が少し残る）。

**D-73-03 アークリアクターからの線は、マウスを乗せている間だけ** 線を、左右の状態のパネルだけでなく、トップページの全てのパネル（下の入口のパネルを含む）に引く。パネルの中身と数が変わる予定のため、普段は線を出さず、マウスを乗せている（キーボードで選んでいる）パネルの線だけ出して電気を流す（利用者の判断。アニメーションの設定で線の電気を止めているときは、線だけ出す）。入口のパネルへは、アークリアクターの外枠の下の縁から下へ出て、状態のパネルとお知らせの間の高さで横に折れ、パネルの上の縁へ下りる。線を引く範囲として、アークリアクター・状態のパネル・お知らせ・入口のパネルを1つの枠（`.hud-board`）にまとめた。パネルにマウスを乗せている間は知らせ（`blogos:panel-hover`）を出し、アークリアクターを「パネルにマウスを乗せている間」動かす設定に使う。iPad など指で触る機器では、触れている間だけ「乗せている」扱いになり、指を離すと線が消えていたため、指で触ったときは、触ったパネルを選んだ状態にして指を離しても保ち、ほかのパネルを触ると切り替え、パネルの外を触ると外すようにした（利用者の判断。マウスは今までどおり。アークリアクターの「パネルにマウスを乗せている間」も同じ判断）。

**D-73-04 各画面のパネルには電気を流さない** 全画面の各画面とトップページの横の画面のパネルの中で、パネル（`.panel`）の枠を流れる電気（D-72-06）が、表を含む大きなパネルで、iPad・Mac の Safari では著しく重くなった（Windows の Chrome と iPhone の Safari では問題なし）。アニメーションの設定にかかわらず、枠を流れる電気はトップページのパネル（`.hud-panel`）だけにした（利用者の判断。`js/script.js` の startPanelFlow）。マウスを乗せたときの背景の光も、各画面のパネルでは付けない（利用者の判断。`components/panel.css`）。

### 項目74：お知らせの画面（2026-10-08）

トップページの要対応・注意のお知らせ（OpenAI の残高・料金表・リンクの切り替えの編集案・定期実行・リンク切れ・WordPress の更新・アフィリエイトのリンク）は、画面を開くたびに今の状態から作って出していたため、確認したかどうかも、過去のお知らせも残らなかった。お知らせを記録し、専用の画面に移した（利用者の判断）。

**D-74-01 お知らせの記録** お知らせを1件ずつ記録する（`notices`。お知らせ日・種類・色（要対応／注意）・メッセージ・リンク・内容の印・変動した日時・解消した日時・確認済みにした日時と人）。記録を更新するのは、トップページを開いたときと、定期実行が終わったとき（`App\Services\Notices\NoticeService::refresh`。同時に動かないよう、ほかで更新中なら何もしない。ブログを選んでいないときは更新しない）。新しく起きた問題は記録する（未確認）。同じ種類の問題の内容（件数など）が変わったときは、良くなった・悪くなったにかかわらず、新しいお知らせを記録し、変わる前のお知らせに変動した日時を残す（解消ではない）。問題がなくなったときは、最新のお知らせに解消した日時を残す。どれも消さない。OpenAI の残高は、API を実行するたびに額が変わるため、段階（未登録・少ない・止まる）が変わったときだけ変動とする。ブログごとのお知らせは選択中のブログの分だけ作り、ほかのブログの記録は解消にしない。

**D-74-02 お知らせの画面** 画面「お知らせ履歴」（ヘッダーのお知らせのボタンと、メニューの「履歴 → お知らせ履歴」から開く）に、チェックボックス・お知らせ日・メッセージ（確認する画面へのリンク）・状態（未確認／確認済み。変動・解消したものは「変動」「解消」とその日時を添える）を、新しい順に1ページ最大50件で出す。行はお知らせの色で囲む。チェックを入れて「確認」を押すと確認済みにし、一覧からは消さない。画面とメニューの名前は「お知らせ履歴」（メニューは履歴の一番下）とした（利用者の判断）。「確認」のボタンはパネルの右端に置く。確認済みにした後は、数え直した数でヘッダーの数を直す（横の画面のパネルの中で開いているときは、トップページのヘッダーの数も直す）。題名の下には、最後に今の状態とお知らせの記録を照合した日時（「最後の照合」。トップページを開いたとき・定期実行が終わったとき。system_settings の `notices.checked_at`）を出す。

**D-74-06 一覧の色** 行をお知らせの色で囲むと、ほかの一覧と見た目がそろわず、要対応（赤）と注意（金）の見分けも付きにくかったため、行の色はほかの一覧と同じにし、チェックボックスの右に列を足して、アークリアクターの小さな絵（動かない。光の部分は一番明るいときの色。要対応は赤・注意は金）を出す（利用者の判断。`notices/reactor-icon`。メッセージが2行になったときの高さに収まる大きさ）。

**D-74-07 メッセージとリンクの行** お知らせ履歴の一覧のメッセージの欄は、メッセージで1行、確認する画面へのリンクで1行に分けて出す（利用者の判断）。

**D-74-08 一覧の行の色** お知らせ履歴の行を、要対応は薄い赤（`row-danger`）、注意は薄い黄（`row-attention`）にする（品質評価の画面の、○ でない項目の行と同じ行の色。利用者の要望）。D-74-06 の、行の色をほかの一覧と同じにした決めを改める。

**D-74-09 アークリアクターの絵の列** 行の色で重さを表せるようになったため、お知らせ履歴の一覧のアークリアクターの絵の列（D-74-06）をなくす（`notices/reactor-icon` と、その CSS も削除。利用者の判断）。行にマウスを乗せると「要対応」「注意」と出す（title）。

**D-74-03 ヘッダーのお知らせのボタン** ヘッダーのマイクの左に、ベルの形のボタンを置き、右上に、変動も解消もしていない未確認のお知らせの数を出す（なければ出さない）。形とマウスを乗せたときの電気の流れは、ほかのヘッダーのボタンと同じ。押すとお知らせの画面を開く（トップページでは、横の画面のパネルに開く）。

**D-74-04 未確認のお知らせのポップアップ** 変動も解消もしていない未確認のお知らせがあるとき、ログインして最初にトップページを開いたときと、その後に新しいお知らせが増えたときに、ポップアップを自動で開く（件数と新しいもの5件。「お知らせを開く」「閉じる」。このログインで見せた一番新しいお知らせをセッションに覚える）。見た目と動きは、ほかのポップアップと同じ。

**D-74-05 トップページ** 要対応・注意のお知らせの欄を外した。その場限りの表示（操作の結果・入力の誤り・ブログを選んでいないときの案内）は、トップページに残し、ironman では SYSTEM STATUS の帯の上に出す。入力の誤りを2回出していたのを1回にした。

### 項目75：画面のパネルのパンくずリスト（2026-10-08）

**D-75-01 パンくずリスト** トップページの横の画面のパネルの中で画面を移ったとき（例：お知らせ履歴 → WordPress情報）に前の画面へ戻れるよう、パネルの見出しの行の下に、パネルの中で開いた画面の順番（パンくずリスト）を出す（利用者の要望。`public/js/blogos.js`）。前の画面の名前を押すと、その画面に戻り、後ろの記録は消す。最初の画面から出し（利用者の判断）、長くなったら（5画面以上）、最初の画面は残し、その後ろを「…」で省いて最後の3画面を出す（利用者の判断）。見出しの行とパンくずリストは、ヘッダー（BlogOS とメニューバー）と同じく、背景と下の線を共にした1つのまとまり（`.screen-drawer-top`）に見せる。トップページのメニュー・リンク・声からパネルを開いたときと、パネルを閉じたときに始め直す。同じ画面の中の移動（絞り込み・ページ送り・確認済みにした後の読み込み直し）は記録を増やさず、戻ったときは最後に見ていた状態にする（同じパスを同じ画面とみなす）。前に開いた画面に、リンクで戻ったときは、その画面まで戻す。「戻る」のボタンは置かない。全画面で開いた画面には出さない（ブラウザの「戻る」を使う）。いずれも利用者の判断。

### 項目76：アークリアクターの状態ごとの動き（2026-10-09）

**D-76-01 画面「アークリアクターの動き」** 状態ごとの動きを並べて見比べる画面（`reactor.compare`。`resources/views/reactor/compare.blade.php`）を置き、テーマの選択（ポップアップ）の、ironman のアニメーションの設定から開く（利用者の要望）。アークリアクターは本番と同じ部品と CSS で描き（見比べ用の `data-preview`。画面の状態から写さず、アニメーションの設定でも止めない）、どのテーマを選んでいても見られるよう、アークリアクターの CSS をこの画面で読み込む。並びは、トップページの通常時・パネル（引き出し）の通常時・AI の実行中・音声（聞いている・考えている・話している）。色（青・黄・赤）を画面の上で選び、選んだ色がどういう状態かの説明と、各状態の「この動きになるとき」「通常時に戻るとき」を出す（利用者の判断）。

**D-76-02 AI の実行中** 以前の「同期の実行中」を、音声以外の全ての AI の実行中に広げる（利用者の判断）。BlogOS 全体で、選択中のブログの同期の実行中・開始待ち、裏の処理の待ち行列（Queue）の開始待ち・実行中（再試行の待ちで開始の時刻が先のものは除く）、定期実行の実行中（`ScheduledTaskRun::STALE_HOURS` を過ぎたものは除く）のどれかがあるとき（`DashboardStatusService::busy`）。処理の種類ごとに判定を足さずに済み、今後増えた処理も入る。queue:work が止まっていると、開始待ちが残り、この動きのままになる。動きは、HUD の円 12秒・18秒、外側の輪 4〜11秒で1周、コイルの電気 0.2秒、脈打ちなしで一番明るいまま光る（比較表で決めた）。アニメーションの設定の「同期の実行中」は「AIの実行中」に言い換えた（保存の名前 `reactor-sync` はそのまま）。

**D-76-03 パネル（引き出し）の通常時** トップページで画面のパネルを開いている間は、HUD の円 30秒・45秒、外側の輪 6〜17秒で1周（トップページの通常時の半分）、脈打ち 1.5秒、コイルの電気 0.4秒にする（利用者の判断。初めは HUD の円 12秒・18秒、外側の輪 4〜11秒で1周だったのを、見比べた上で変えた）。

**D-76-04 開いたままでの切り替え** トップページを開いている間（パネルを開いている間も）、10秒ごとに `api.reactor.status`（全体の状態の色・AI の実行中か・要対応と注意の数）を読み、アークリアクターと SYSTEM STATUS の帯を切り替える（`js/script.js`。タブを見ていない間は読まない）。下の状態のパネルの中身は、読み込み直したときに変わる。パネル（引き出し）と音声の状態は、body の class から .reactor の `data-scene`・`data-voice` に写し、すぐに切り替える。

**D-76-05 重なったときの優先** 音声 ＞ AI の実行中 ＞ パネルの通常時 ＞ トップページの通常時。速さは全て .reactor の属性で決め、強さ（詳細度）をそろえて書いた順で決める（`css/reactor/reactor.css`）。音声の動きは、変える値のほかをトップページの通常時の値にする（以前は、同期中に音声を使うと、回転だけ速いままの中間の動きになった）。色（青・黄・赤）は、どの動きとも重なる。赤のときは、トップページの通常時だけ脈打ち 1.5秒・コイルの電気 0.5秒（以前のまま）。使っていなかった `--reactor-spin-core` を外した。

**D-76-06 画面「アークリアクターの動き」の見せ方** 色（青・黄・赤）がどういう状態かの説明は、各選択肢のツールチップに出す（選ぶと切り替わる説明の欄はなくした）。色の確認の間隔と、重なったときの優先は、パネル「色」の名前のツールチップに出す。状態ごとの速さは、HUDの円・外側の輪・脈打ち・コイルの電気の表にする（赤のときだけ違う値は、色を選ぶと切り替わる）。「この動きになるとき」「通常時に戻るとき」は1行ずつ出し、押すと中身が開く（品質評価の採点項目と同じ動き。開く行の見た目は共通の `.expand-row`）。表はカードの幅いっぱいで、開いても大きさが変わらない。速さの表と2つの条件は、状態の名前（例：トップページの通常時）を押すと開く。部分の名前の列（最長「コイルの電気」）は改行しない（利用者の要望）。

### 項目77：アクティビティログ（2026-10-09）

**D-77-01 画面** BlogOS に残っている作業の記録の日時を、新しい順に並べる画面「アクティビティログ」（`activities.index`）を作り、メニューの「履歴」の一番上に置く（利用者の要望）。作りはほかの履歴の画面と同じ（D-72。1ページ50件・件数の行・日本時間）。列は日時・種類・内容（詳しく見る画面へのリンク）。絞り込みは D-77-06〜08。

**D-77-02 作り方** 記録用の表は作らず、開くたびに各表の日時を UNION ALL でまとめる（`App\Services\Activity\ActivityLogService`。今まで残っている作業もそのまま出す。DB の変更なし）。記録を残していない操作（テーマの切替・設定の保存など）・削除した記録・古い記録の削除で消えた記録は出ない。更新の日時だけを持つ記録は、最後の1回だけ出る。記録の表を新しく作ったときは、このサービスにも足す。

**D-77-03 行の単位** 始めと終わりがある作業（同期・定期実行・AI の実行・AI のまとめて実行・Google の取得）は、開始と終了を別の行にする（定期実行の開始 → 中の処理 → 定期実行の終了、のように時系列で追えるように。利用者の判断）。終了の行には、結果とかかった時間を出す。変更の記録（`*_histories`）は、1回の変更（`change_set_id`）を1行にまとめ、変えた項目と変更の元を出す（作成・削除の印は「作成」「削除」と書く）。WordPress の本体・プラグイン・テーマの更新の確認は、1回の確認を1行にする。

**D-77-04 出す記録** 同期（同期の記録・同期の問題）、定期実行、AI（AI の実行・まとめて実行・記事の評価・管理情報の案）、編集案・反映（編集案の変更の記録・反映の記録）、記事の管理情報の変更の記録、WordPress のデータの変更（投稿・固定ページ・メディア・カテゴリ・タグ・投稿者・カスタム投稿タイプ・定義の変更の記録）、企画（記事の企画の案・カテゴリの立ち上げ）、教材・提携（教材・教材の案・教材の見直し・アフィリエイトのプログラム）、画像、Google（取得・インデックスの状態の変化）、OpenAI（料金表の確認・料金の変更・残高と課金の登録）、WordPress情報、ブログ（ブログの情報・設定の変更の記録）、お知らせ（起きた・解消・確認）、ログイン、音声の会話。改修の指摘（revision_findings）は、AI の実行の結果の一部のため出さない。WordPress のデータの変更も、初めの「全て」に含める（D-77-08）。

**D-77-05 トップページ** トップページの「最近のアクティビティ」のパネルは、今回は作らない。トップページの並びの見直し（ウルトラワイドの調整）とまとめて考える。

**D-77-06 出すブログ** 選択中のブログの作業と、ブログに関係のない BlogOS の作業（定期実行・ログイン・OpenAI など。blog_id がないもの）を出す。ブログの選択の条件は置かない（BlogOS の機能は、選択中のブログへの処理が前提のため。利用者の判断）。そのため、表にブログの列は置かない。ブログを選んでいないときは、ブログに関係のない作業だけを出す。

**D-77-07 期間** 件数が多くなるため、期間（日本時間の日付）の初めの値は、今日を含めた直近7日間にする（利用者の判断）。

**D-77-08 種類** 初めの値は「全て」（WordPress のデータの変更を含む）。種類の候補は、同じブログ・期間に記録がある種類だけにする（期間を変えずに種類を選んで0件にならないように。利用者の判断）。期間を変えたとき、選んでいた種類の記録があれば、その種類で絞ったまま出し、記録がなくなったときは「全て」に戻す（利用者の判断）。条件は、取得条件（QUERY。期間と「取得」）と表示条件（FILTER。種類と「絞り込む」）のパネルに分ける（期間は記録を取得し直し、種類は取得した記録を絞り込むため。ボタンは右端。利用者の判断）。一覧の表示件数の上に、期間と種類を出す（どの条件の一覧か分かるように）。

**D-77-09 条件のパネルの並び** 取得条件と表示条件のパネルは横に並べる（高さをそろえ、ボタンはパネルの下の右端。狭い画面（768px 以下）では縦に並べる。`.panel-columns`。利用者の要望）。

### 項目78：PageSpeed Insights の測定（2026-10-10）

**D-78-01 目的と方針** 記事とサイト全体の表示の速さ・SEO の技術的な点検などを、PageSpeed Insights API（v5。無料）で測る（利用者の要望）。ほかの API と同じく、取得できる部分は取得して記録・履歴を残し、BlogOS に必要な部分だけを判定に使う（利用者の判断）。判定は、Google が携帯の表示で評価する（モバイルファーストインデックス）ため携帯で行い、パフォーマンス・SEO の点数と、実際の利用者の値（LCP・INP・CLS）を使う。ユーザー補助・おすすめの方法・デスクトップは参考として出す。

**D-78-02 APIキー** Google Cloud で作り、PageSpeed Insights API だけに制限する（アプリケーションの制限は「なし」。サーバーからだけ使い、手元の PC の IP は変わるため）。`.env` の `GOOGLE_PAGESPEED_API_KEY` に置き（`config/services.php` の pagespeed）、ログ・例外・画面に出さない。未設定なら測らない。API の上限は1日 25,000回・1分 30回（Google Cloud の画面で確認した）。

**D-78-03 取得の仕方** 1回の呼び出しで4つの区分（パフォーマンス・ユーザー補助・おすすめの方法・SEO）を、日本語で測る。携帯とデスクトップは別の呼び出し。1回に 10〜30秒かかるため、URL×携帯・デスクトップごとに Queue で1件ずつ測る（`MeasurePageSpeedJob`。測る前に3秒待つ。上限を超えた（HTTP 429）ときは60秒待って1回だけやり直す）。同期・AI の処理を待たせないよう、別の Queue（`pagespeed`。`config/blogos.php` の pagespeed.queue）に入れ、queue:work を `--queue=default,pagespeed` で動かす。

**D-78-04 定期実行** `pagespeed:measure`（メニューの名前は「PageSpeed Insightsとの同期」）。毎週月曜 07:00（毎日確かめる必要はないため。利用者の判断）。1回に、各ブログのトップページ（毎回）と、記事を最大100件（まだ測っていない記事 → 前回の測定の後に更新された記事 → 前回の測定が古い記事の順。全ブログ合わせて）を測る。即時実行もできる。

**D-78-05 保存** `pagespeed_runs`（測定の履歴。1回ごとに1行。4区分の点数・試しに開いた値（FCP・LCP・TBT・Speed Index・CLS）・実際の利用者の値（その URL とサイト全体）・合格しなかった診断の項目（点数 0.9 未満。対象外・参考の項目は除く）。1回あたり約4KB。1年で削除）と、`pagespeed_responses`（応答の全部。URL×携帯・デスクトップごとに最新の1回だけ。後で使いたい項目が出たときに読めるよう残す）。応答は1回あたり約660KB で、半分以上が画面の写真（画像のデータ。圧縮しても小さくならない）のため、写真と表示用の文言の表を除き、gzip で圧縮して残す（約66KB）。

**D-78-06 画面（第1段階）** メニューの「履歴」に「PageSpeed Insightsとの同期履歴」（`pagespeed.runs.index`。選択中のブログの測定の記録）を置く。アクティビティログに測定の開始と終了を出し（種類「PageSpeed」）、XServer情報の古い記録の削除の一覧に加える。記事の画面のパネルと「今すぐ測定」、サイト全体のまとめの画面（PageSpeed Insights情報）は第2段階で作る。サイトの SEO スコア（記事の評価・インデックス・Search Console・内部リンクと合わせた1つの点数）は、データがたまってから別に決める。

**D-78-07 日時の列** 測定の記録の日時の列（`started_at` など）は、ほかの記録と同じく nullable にする。空を許さない timestamp の列は、explicit_defaults_for_timestamp が OFF の DB（本番の XServer）では「行を書き換えるたびに今の時刻を自動で入れる」設定が付き、測り終えて結果を書き込むときに開始の日時が DB の接続の時刻（日本時間）で上書きされ、画面で9時間後になった（手元の MySQL 8 は ON のため起きなかった）。`2026_10_30_000001` で列を定義し直し、上書きされた記録の開始の日時は終了の日時にそろえた（元の開始の日時は戻せない）。同じ形の `ai_credit_entries.occurred_at` も直した（書き換える処理がないため、ずれは出ていなかった）。日時の列を新しく作るときは、空を許す形にするか、値の入れ方（`useCurrent` など）を決めておく。

**D-78-08 画面（第2段階）** 記事の画面に「ページの速さ（PageSpeed Insights）」のパネル（PAGESPEED）を置き、携帯・デスクトップの最新の結果（4区分の点数と判定・LCP・CLS・TBT・FCP・Speed Index・実際の利用者の値（このページ・サイト全体））、合格しなかった項目（区分ごとにたたむ）、測定の記録（最大10件）、「今すぐ測定」（携帯・デスクトップの2回を Queue に登録。`pagespeed.measure`）を出す。メニューの「情報」に「PageSpeed Insights情報」（`pagespeed.index`）を置き、端末を切り替えて（初めは携帯）、トップページの最新の結果（今すぐ測定できる）、記事のまとめ（記事ごとの最新の結果の、区分ごとの平均と判定の分布・実際の利用者の判定の分布）、多い問題（多くの記事で合格しなかった項目の上位20件。テーマ・プラグインで直す問題の目安）、記事ごとの最新の結果（選んだ区分の低い順、50件ずつ）を出す。点数の判定は Lighthouse と同じ区切り（90以上：良好・50以上：改善が必要・50未満：不良。`PageSpeedReportService::grade`）。記事ごとの最新の結果は、その記事・端末で最後に成功した測定。

**D-78-09 ページの速さの円グラフ** 記事の画面のページの速さのパネルで、結果の表の上に、パフォーマンス・ユーザー補助・おすすめの方法・SEO の4つ × 携帯・デスクトップの計8つの点数を、品質評価の点数と同じ円グラフ（D-79-06〜10）で出す（利用者の要望。端末ごとに1行。狭い画面では折り返す。`pagespeed/gauges`）。色と状態は、表と同じ Lighthouse の区切り（90以上：良好、50以上：改善が必要、50未満：不良）。点数は整数で出す（円の大きさは D-78-10）。円グラフの部品は、品質評価と共通にした（`partials/score-gauge`。区切り・小数の桁・大きさを渡せる）。PageSpeed Insights情報の画面は D-78-11。

**D-78-10 円グラフをパネルの幅いっぱいに** ページの速さの円グラフは、決まった大きさ（110px）をやめ、パネルの幅に合わせて大きさを変える（利用者の要望）。端末名の列の右を4つの同じ幅の列に分け、円グラフは列の幅いっぱいに広げ、中の文字も列の幅に合わせて大きさを変える（CSS の container query と cqi）。パネルが狭いとき（560px 以下）は、端末名を上の行にし、4つの円グラフで幅を分ける。部品は `partials/score-gauge` の size に fluid を渡す（品質評価は 150px のまま）。

**D-78-11 PageSpeed Insights情報の画面の円グラフ** PageSpeed Insights情報の画面のトップページのパネル（選んだ端末の最新の結果）と、記事のまとめのパネル（記事ごとの最新の結果の、区分ごとの平均。小数第1位まで）にも、表の上に4つの区分の円グラフを、記事の画面と同じ形（パネルの幅いっぱい。D-78-09・10）で出す（利用者の要望）。部品 `pagespeed/gauges` は、測定の記録（$runs）のほか、見出しと点数の行（$rows。記事の平均など）も受け取れるようにした。

### 項目79：品質評価の採点項目の表（2026-10-10）

**D-79-01 分類ごとの表と、開く行** 品質評価の詳細の画面の「採点項目と指摘」は、分類の列を持つ1つの表をやめ、分類（① 検索意図〜⑪ 収益化。今の品質基準にない項目は最後）ごとに、分類名と表に分ける（利用者の要望）。表の列は評価項目・判定・得点で、行を押す（Enter・スペースでも）と、すぐ下に判定の基準・理由・指摘の3行の表が開く。○ でない項目の行は、今までどおり目立たせる。開いても表の大きさが変わらないよう、表は開く前からパネルの幅いっぱいにし、列の幅を決めておく（判定・得点は全部が見える幅で折り返さない。中の表の見出しの列も幅を決める。利用者の要望）。

**D-79-02 判定の基準の表** 開いた中の「判定の基準」は、品質基準のファイルの「○ …… ／ △ ……」の文を、判定ごとに「判定の記号」「補足」の行の表にする（長いと「／」でつないだ1つの文では見にくいため。利用者の要望）。○・△・× の前の「／」で区切る（文の中のほかの「／」では区切らない）。記号で始まらない文は、記号なしの1行にする（`App\Support\QualityCriteria::split`）。

**D-79-03 得点と総得点** 採点項目の得点は「得点 / 配点」に「点」を付けて出す（例：1.5点 / 3点。要人間確認は「-」。利用者の判断）。分類名の横に「：総得点（得点の合計 / 配点の合計）」を出す（例：：総得点（12.5点 / 15点））。点数の計算と同じく、要人間確認の項目は得点・配点のどちらにも入れず、分類の中が全て要人間確認なら出さない。指摘の説明は判定の列の「?」に出す（パネルの先頭の文はなくした。開き方の説明は出さない。利用者の要望）。

**D-79-04 必須条件の表** 必須条件のパネルも、採点項目と同じ形にする（キーと条件の列を分けず、評価項目の列に条件とキーを出す。行を押すと、理由・指摘の表が開く。必須条件には配点・判定の基準がないため、列は評価項目・判定の2つで、開いた表に判定の基準の行はない。利用者の要望）。行の部品は共通（`quality/evaluations/item-row`）。判定の列には、採点項目と同じ指摘の説明の「?」を出す（必須条件も、○ でなければ品質診断で指摘を出し、記事改修に渡すため）。ただし、孤立記事でない（`req.not_orphan`）はその記事の改修では直せないため渡さないことを、1文加える。

**D-79-05 分類の順** 分類は、品質基準の見出しの順（①〜⑪）に並べる。② 記事の型の項目はブログ別の記事の型のファイルから読み、採点項目の一覧（`QualityStandard::allItems`）ではほかの項目の後ろに付くため、画面で並べ直す（以前は ② だけが最後に出ていた。理由のある並びではなかった）。今の品質基準にない項目は最後。

**D-79-06 点数の円グラフと一番上の表** 品質評価の詳細の一番上の表の左に、点数の円グラフ（100点満点のうち何点か。中に点数・/100・状態）を出す（利用者の要望。狭い画面では、円グラフの下に表）。色は判定の点数の境目に合わせ、95点以上（設定 `blogos.ai.acceptance_score`）は「基準以上」、90点以上は「あと少し」、90点未満は「要改善」で、観点の適合度のバーと同じ3色（ironman でも同じ色の変数）。必須条件などで公開できないかは、表の「判定」の行で見る（円グラフは点数だけ）。点数の欄の「（AIの点数：AIが判定できる項目だけで換算した参考値）」は、「点数」の「?」に移す。品質基準の欄は、1行目に品質基準のバージョン、2行目に記事種類を出す（`partials/score-gauge`。もとは quality/evaluations にあった）。

**D-79-07 円グラフの線** 点数の円グラフの線が素朴で安っぽく見えるため、アークリアクターのような電子的な見た目にする（利用者の要望。動きは付けない）。外輪（細い輪・60本の目盛り・10点ごとの長い目盛り）、区切りのある点数の線（暗い下地の区切りの輪の上に、点数の分だけ光る区切りの輪。ぼかした光を重ねる）、線の先端の光る点、内側の細い輪と点線の輪を重ねる。色は点数の境目の色（D-79-06）で、線は currentColor で引き、外輪・内側・下地は薄くする。ironman では ironman の色で、光をやや強くする。

**D-79-08 円グラフの色** 点数の分だけ光る線の色を、アークリアクターの光の色（通常 #4fd3ff・注意 #ffbf3c・要対応 #ff4a3d。reactor.css の --reactor-glow）にする（利用者の要望。以前の観点のバーの色 #d9534f では、光らせると赤がピンクに見えた）。光る線の中心に、アークリアクターの明るい色（--reactor-bright）の細い芯を重ね、蛍光色に見せる。どちらのテーマでも同じ色（ironman だけ光をやや強くする）。中の状態の文字の色は、観点のバーと同じまま。

**D-79-09 円グラフの点数の線は、コイルの見た目** D-79-08 の白っぽい芯は、利用者の意図（アークリアクターのコアではなく、コイルの見た目）と違ったためやめた。赤がピンクに見えたのは、太い明るい線全体に広いぼかしを重ねていたためで、これもやめた。点数の線は、アークリアクターのコイルと同じ作りにする：区切りの窓は深い色（--reactor-deep。線の幅の真ん中だけ蛍光色を半分重ねる）で塗り、その上を細い蛍光色（--reactor-glow）の線（窓の外側・真ん中・内側の3本）が走る。蛍光の線には、コイルの電気の線と同じく、少しぼかした光を重ねる（SVG の filter）。線の先端の点も蛍光色。色は通常 #4fd3ff／#0a5f94、注意 #ffbf3c／#8a5a00、要対応 #ff4a3d／#8e120c。ピンクに見えていたのは、白い背景で、点数の線の下地と外輪・内側の輪を、点数の色を薄くして描いていたため（薄い赤はピンクに見える）。白い背景では、下地と輪を色のない灰色にし、窓の色も透けさせない。ironman（暗い背景）では、下地と輪は点数の色を薄くしたまま（暗い赤などに見える）。画面の見た目は、ヘッドレスの Chrome で描いて確かめた。

**D-79-10 要対応の赤を、画面上のコイルの色に合わせる** 利用者のブラウザの画面（アークリアクターが要対応の赤）で、コイルの窓と円グラフの点数の線の色を画素で比べた。平均の色はほぼ同じ（#C63525 と #CE372D）だが、コイルの方がオレンジ寄り（色相 7〜8 と 3〜4）で、円グラフは少しピンク寄りに見えた。コイルは、--reactor-glow（#ff4a3d）に、電気の光の彩度を上げる（saturate 1.8 の脈打ち）・窓の重ねなどが加わり、定めた色よりオレンジ寄りに見える。円グラフに同じ彩度の上げ方を付けると濃くなりすぎたため、要対応の赤は、画面上のコイルの色に合うよう測って決めた値にする（光 #f8432a・深い色 #a8260e。明るい・中くらい・暗い画素が、コイルの #F74129・#D43922・#9E2820 に対して #F3402A・#D93820・#91291D）。通常の青・注意の黄は、まだ画面上で比べていないため、--reactor-glow・--reactor-deep の値のまま。

### 項目80：BlogOS の DB の全テーブルの一覧・詳細（2026-10-11）

**D-80-01 全テーブルの日本語名** XServer情報の DB（BlogOS）の「テーブルごとの件数と容量」で、取り込んだ WordPress のデータの11テーブル（D-71-07）に加え、全てのテーブルを「日本語名（テーブル名）」で出し、日本語名をそのテーブルの一覧へのリンクにする（利用者の要望）。日本語名は `App\Support\DatabaseTables::LABELS`（11テーブルは `WordPressRecordController` の名前）。テーブルを足したときは日本語名も足す（テストで確かめる）。WordPress の DB の欄は変えない。

**D-80-02 共通の一覧・詳細の画面** 11テーブル以外のテーブルは、1つの共通の画面（`/database/tables/{テーブル}`・`/database/tables/{テーブル}/{主キー}`。`Database\TableRecordController`）で、11テーブルと同じ形に出す（一覧：条件・レコード。詳細：詳細・関連・変更履歴）。列・主キー・外部キーは DB から読み、テーブルごとに画面を作らない。今ある画面（WordPressとの同期履歴・ブログ一覧・ログイン履歴など）は、ほかのテーブルの情報やリンクも出しているか、履歴の画面の形（D-72-01）にそろえたものなので、変えずに残す（利用者の判断。WordPressとの同期履歴は sync_runs と sync_run_resources の2つを出す）。閲覧だけで、変更はしない。

**D-80-03 一覧** 文字の列（varchar・char）で絞り込み、1ページ50件で、主キーの降順（新しい順）に並べる。11テーブルの一覧も、id の降順にした（以前は一覧の最初の列の昇順。新しいものから見るため。利用者の判断）。長い文章・JSON の列は一覧に出さず、詳細で出す。そのほかの値は80文字で切る。blog_id があるテーブルは、選択中のブログの行と、どのブログにも属さない行（blog_id が空）を出す。ブログとブログの情報のテーブル（blog_*）は、ブログの切り替え・登録の機能があるため、絞らずに全て出す（利用者の判断）。関連のパネルから開くときは、指定した列の値の行に絞り、ブログでは絞らない。

**D-80-04 詳細** 全ての列を出し、外部キーの列は値の横に「（リンク）」でつながる先を出す（名前などの列があれば「名前 #番号」、なければ「テーブルの日本語名 #番号」。行がなければ「（記録にない）」。値が空なら出さない。D-72-14 と同じ形）。関連のパネルには、このレコードを外部キーで指しているテーブルと件数を出し（1件以上のものだけ。なければパネルを出さない）、件数から、その行に絞った一覧を開く。変更履歴のテーブルを持つもの（編集案・記事の管理情報・ブログ・WordPressのサイト設定）は、11テーブルと同じ形で変更履歴を出す。列の説明（「?」）は `App\Support\DatabaseColumns` に書く。全ての列に付ける方針で、作業を分けて足していく（利用者の判断。共通の列と変更履歴のテーブルから始め、記事・AI・素材など・Google など・同期などの分類の順に足す。書き終えた分類のテーブルは、全ての列に説明があることをテストで確かめる）。2026-10-12 に全ての分類を書き終え、テストは全てのテーブルの全ての列を確かめる形にした（列を足したときは説明も足す）。取り込んだ WordPress のデータの11テーブルは `WordPressColumns`、変更履歴のテーブル（{テーブル}_histories）は `WordPressColumns::describeHistory` の説明を使う。

**D-80-05 秘密の値** パスワードのハッシュ・ログインを保つ値・Application Password・Google のトークン・セッションやキューの処理の中身・キャッシュの値・パスワード再設定の値は、一覧・詳細とも値を出さず、「****（○○を保存）」と出す（WordPress API情報の Authorization と同じ形。利用者の判断）。絞り込みの対象にもしない（`DatabaseTables::SECRETS`）。

**D-80-06 出す行の補足** BlogOS の DB のテーブルの一覧は、全ての画面で、条件のパネルにどの行を出しているかを補足する（利用者の要望。以前は、選択中のブログで絞るテーブルだけに出していた）。選択中のブログで絞るテーブルは「選択中のブログ（名前）の行と、どのブログにも属さない行」、ブログの情報のテーブル（blog_*）は「選択中のブログによらず、全てのブログの行」、blog_id を持たないテーブルは「選択中のブログによらず、全ての行」、取り込んだ WordPress のデータの11テーブルは「選択中のブログ（名前）の行（WordPress側で削除済みの行も含む）」。

### 項目81：WordPress の DB のテーブルの一覧・詳細（2026-10-12）

**D-81-01 WordPress の DB も、一覧・詳細で見る** XServer情報の DB（WordPress）の「テーブルごとの件数と容量」のテーブルも、BlogOS の DB（D-80）と同じ形（一覧：条件・レコード。詳細：詳細・関連）で見られるようにする（利用者の要望）。BlogOS の DB のユーザーには、WordPress の DB のアクセス権がある（D-71-04）。権限の上では書き換えられるが、読むだけ（select だけ）にする。開けるのは、XServer情報に出している DB（MySQL の管理用の DB と BlogOS の DB を除く）のテーブルだけ（`/database/wordpress-db/{DB}/{テーブル}`。`Database\WordPressDbController`・`App\Support\WordPressDatabaseTables`）。WordPress は変更の履歴を持たないため、変更履歴のパネルはない（投稿のリビジョンは、関連に出る）。ブログでは絞らない（DB がブログごとに分かれているため）。以前、WordPress の DB の欄のテーブルにも BlogOS の DB の一覧へのリンクが付き、開くと 404 になっていた（Blade の @include は画面の変数を引き継ぐため。WordPress の DB の欄には、BlogOS の DB のテーブルの情報を空で渡すようにした）。

**D-81-02 名前とつながり** WordPress 本体の12テーブル（posts・postmeta・options・users・usermeta・terms・term_taxonomy・term_relationships・termmeta・comments・commentmeta・links）に日本語名を付け、「日本語名（テーブル名）」で出す。接頭辞（wp_ など）は、options のテーブルから読む。プラグインのテーブルは、まずテーブル名だけ（付けたいものから足す）。WordPress の DB には外部キーの定義がないため、本体のテーブルのつながり（postmeta.post_id → posts、posts.post_author → users など）を決め、詳細の値の横に「（リンク）」で、逆向きを関連のパネルに件数で出す（値が 0 なら、つながる先はない）。投稿・固定ページ・メディア・カテゴリ・タグ・ユーザーは、BlogOS に取り込んだ同じデータ（投稿 #番号 など）へのリンクも出す。

**D-81-03 一覧と絞り込み** 並びは主キーの降順。WordPress はタイトル（post_title）なども text の型のため、text までは一覧に出し、絞り込みの対象にする。とても長い文章（mediumtext・longtext。本文・設定の値など）は、詳細だけで出す。_gmt の日時は日本時間にする（WordPress が「日時なし」で入れる 0000-00-00 00:00:00 は、そのまま出す）。

**D-81-04 秘密の値** ユーザーのパスワードのハッシュ（user_pass）・パスワード再設定の値（user_activation_key）、記事を読むためのパスワード（posts の post_password。パスワード保護の記事。そのままの文字で保存されている）、ユーザーのメタ情報のうちログイン中のセッション（session_tokens）・Application Password（_application_passwords）、サイトの設定のうち名前に key・secret・token・password を含むもの（プラグインの API キーなど）は、値を出さず「****（説明）」と出す。ほかに隠したいものがあれば足す。

**D-81-05 列の説明** WordPress 本体の12テーブルの全ての列に説明（「?」）を付ける（`WordPressDatabaseTables::COLUMNS`。列は WordPress の標準の構造（wp-admin/includes/schema.php）のとおりで、テストで確かめる）。値の種類（post_status・post_type・comment_approved など）は、取り得る値と意味を並べる。プラグインのテーブルの列は、日本語名と一緒に、必要なものから足す。

**D-81-06 プラグインのテーブル** 本番の si-note で使っているプラグイン（AIOSEO・Action Scheduler・EWWW Image Optimizer・WP QUADS）の23テーブルにも、日本語名（「AIOSEO：記事ごとのSEOの設定」のように、プラグインの名前を先に付ける）と列の説明を付ける（利用者の要望）。列は、本番の DB の information_schema から読んだ一覧のとおり（利用者が本番で読み、貼り付けた。プラグインの版で変わることがある）。つながり（aioseo_posts.post_id → posts、ewwwio_images.attachment_id → posts、actionscheduler_logs.action_id → actionscheduler_actions など）も足す。WP QUADS の ad_id は、広告の置き場所が版によって違うため、つなげない。WP QUADS の決済サービスの応答（payment_response）と、AIOSEO のキャッシュのうち名前に key・secret・token・password・license を含むものの値は、出さない。

### 項目82：記事の画面の内部リンクの表（2026-10-13）

**D-82-01 内部リンクを表にする** 記事の画面の「この記事からのリンク」は「リンクの文字 → リンク先の記事」、「この記事へのリンク」は「リンク元の記事（リンクの文字）」の1行ずつで出していたが、前後・括弧の中と外のどちらが何か分からないため、列名のある表にする（利用者の要望）。この記事からのリンクは「リンクの文字」「リンク先の記事」、この記事へのリンクは「リンク元の記事」「リンクの文字」の列で、列名の「?」に説明を出す。リンク先が BlogOS に取り込んだ記事に見つからないときは、今までどおり URL を赤で出す。リンクの文字が空なら「（テキストなし）」。

**D-82-02 本文中の画像を、画像の一覧と同じ形にする** 記事の画面の「本文中の画像」は、URL の一覧をやめ、画面「画像」の画像の一覧と同じく、画像を並べて下に情報を出す（利用者の要望）。画像は WordPress のサイトの URL から読み、押すと元の大きさの画像を別のタブで開く。下には、取り込んだメディアがあれば、メディアの名前（DB確認画面のメディアの詳細へのリンク）・幅×高さ・形式・メディアの代替テキスト（メディアライブラリの値。本文の img の alt とは違うことがあるため、そう書く）を出し、なければファイル名と「メディアが見つかりません（外部の画像など）」を出す。

**D-82-03 本文中の画像をパネルの幅に合わせる** 本文中の画像は、決まった幅（220px）の枠をやめ、パネルの幅を4等分した列に並べ、画像の枠（縦横 16:10。画像は縦横の比を保って収める）も列の幅に合わせて大きさを変える（利用者の要望）。パネルが狭いとき（480px 以下）は2列にする（CSS の grid と container query。`.media-grid`）。

**D-82-04 紹介している教材を表にする** 記事の画面の「紹介している教材」は、「書籍：○○」の1行ずつをやめ、種類・教材（教材の編集の画面へのリンク）・記録の元（本文から検出・人が登録）・見直し（見直しが要る理由。なければ「-」）の列の表にする（利用者の要望）。記録の元・見直しの列名の「?」に、意味を出す。

**D-82-05 記事の画面の表の見直し** 記事の画面を、次のとおり見やすくする（利用者の要望）。(1) 一番上の表：「公開日・更新日」「カテゴリ・タグ」は1行ずつに分ける。ステータスは日本語で出す（publish：公開済み、future：予約投稿、draft：下書き、pending：レビュー待ち、private：非公開、trash：ゴミ箱 など。`App\Support\PostStatus`。WordPress の値は、マウスを乗せると出る）。(2) Googleの指標：括弧の中に前の28日を出すのをやめ、「直近28日」「その前の28日」の2つの列に分け、列の見出しに期間を出す。「検索のクリック・表示回数」は1行ずつに分ける。(3) ページの速さ：4つの区分の点数は円グラフ（D-78-09）で出すため、結果の表から行を外す（PageSpeed Insights情報の画面のトップページの表も同じ。表の上に同じ円グラフがあるため）。(4) この記事からのリンク・この記事へのリンク：表をパネルの幅いっぱいにし、2つの列を同じ幅にする（長い URL は折り返す）。

**D-82-06 反映の後に内部リンクを照合する** 記事の画面の「この記事からのリンク」で、開ける記事（例：/js.html）が「記事が見つかりません」と出ていた（利用者の報告）。原因：BlogOS から反映した記事は、WordPress の返した本文で保存し直すときに、本文から内部リンクを抜き出し直し、全て未解決として登録し直す。未解決のリンクを記事と照合する処理（D-15-09）は同期の最後にしか行っておらず、反映の後には行っていなかったため、次の同期（毎朝）まで全てのリンクが「記事が見つかりません」と出ていた（パスの照合の規則に誤りはない）。反映・回復処理で記事を保存した後に、その場で照合するようにした（`ArticleSyncer::storeFromApi`）。あわせて、照合に使うパスと記事の対応は、照合のたびに読み直す（同じ処理の中で記事が保存・公開された後に、古い対応で照合しないように）。

### 項目83：収益記事の企画（2026-10-14）

**D-83-01 カテゴリごとの記事種類** 記事の企画の画面に、公開中の記事の数を、カテゴリ（親子の順。親の行は自分と子孫の記事を重ねずに数えた小計）× 記事種類（親ロードマップ・子ロードマップ・集客記事の細分類ごと・収益記事・未登録）で数えた表を出す（利用者の要望。どのカテゴリに何の記事が足りないかを見るため。`ArticleTypeMatrixService`）。投稿はカテゴリで、ロードマップの固定ページはカテゴリと同じスラッグで結び付ける（カテゴリ立ち上げと同じ）。2つのカテゴリに属する投稿は、それぞれで数える。件数から、そのカテゴリ（子を含む）・記事種類の記事の一覧を開く（記事の一覧に、カテゴリ・記事種類の絞り込みを足した。表の形とロードマップは D-83-03）。収益記事の割合（全体）を出し、目安の1割を超えたら注意を出す（止めはしない。割合で検索の評価が下がるわけではないが、初心者向けの学習ブログで収益記事が目立つと読者の信頼を落としやすいため）。

**D-83-02 収益記事の企画の方針** 収益記事の企画は、別の機能にせず、記事の企画を広げる（企画の単位に「収益記事」を足す。案の確認・採用・記事の作成の流れは同じ）。AI には、そのカテゴリの登録済みの教材（提携中のものを優先）・集客記事・今ある収益記事と作業中のものを渡し、テーマ・比べる教材・検索の語句・導線元の集客記事を出させる。1つのテーマは1記事（同じ検索意図の収益記事の案は出さない）。カテゴリ立ち上げでも、子カテゴリの集客記事の案と一緒に、必要に応じて収益記事の案を出し、集客記事とのリンクを含める（利用者の想定する運用。カテゴリ立ち上げで集客記事の案が5件以上できるため、「土台の集客記事が少ないカテゴリには収益記事の案を出さない」制御は付けない。利用者の判断）。収益記事の作成で、人の実体験（使った感想・つまずいた点）の入力は、まず必須にしない（編集案の検証のスクリーンショットと同じく、動かした結果を見て再検討する。利用者の判断）。実体験がなくても最大の成果を見込める記事を目指す：公式の情報などの根拠・客観的な比較表・選び方の基準・デメリット・読者の状況ごとのおすすめで価値を出す。

**D-83-03 カテゴリごとの記事種類の表の形** 列が多く、右の引き出しでは表として見られないため、カテゴリで1行（カテゴリ・合計）にし、行を押すと、すぐ下に記事種類ごとの件数の表を開く形にする（品質評価の採点項目と同じ形。利用者の要望）。開いた表の見出しは2段で、ロードマップ（親・子）と集客記事（Know・Do・Solve・Compare・実践・細分類なしは「-」）をまとめ、収益記事・未登録は2段を通して出す。開いた表は幅いっぱいで、10列を同じ幅にする（見出しの余白を詰め、文字を少し小さくして、途中で折り返さないようにする）。ロードマップの件数も、固定ページの一覧をカテゴリと同じスラッグで絞って開くリンクにする（以前は、記事の一覧のカテゴリの絞り込みが投稿だけだったため、件数だけだった）。

**D-83-04 記事種類を指定して企画する（収益記事の企画）** 記事の企画（子カテゴリの記事の案）に「記事種類の指定」を足す（利用者の要望）。選べるのは、集客記事の細分類（Know・Do・Solve・Compare・実践）と収益記事で、指定なしなら今までどおり AI が選ぶ。以前の企画は、今ある記事の一覧に記事種類を渡しておらず、記事種類の偏りを見ていなかった（利用者の認識のとおり）。今ある記事の一覧には、指定によらず記事種類を出す（例：［集客記事（Do記事）］）。指定すると、対象のカテゴリの記事種類の内訳を渡し、その記事種類の案だけを出させる（違う記事種類で返ってきても、指定の記事種類として保存する）。収益記事を指定すると、比べる教材の候補（新規記事の作成と同じ MaterialMatcher：対象の親カテゴリの下の分野で、提携中のリンクがあり、情報を調べた教材。最大20件）・今ある収益記事・企画済みの収益記事（確認待ち・採用済み）を渡し、1つのテーマは1記事にさせ、比べる教材（教材ID）と、収益記事へのリンクを置く集客記事（記事の番号。3〜8件）を出させる（`topic_suggestions.material_ids`・`link_post_ids`。このブログにある番号だけ残す）。比べる教材が2つ未満になるテーマは案にせず、先に登録・調査すると良い教材を summary に書かせる。人の実体験がなくても読者が選べる記事になるテーマにさせる（D-83-02）。確認待ちの案には、比べる教材とリンクを置く集客記事を出す。子カテゴリの案（親カテゴリの企画）と、カテゴリ立ち上げの子カテゴリの企画では、記事種類の指定は使わない（カテゴリ立ち上げの収益記事は、次の作業）。テンプレート topic_planning を 1.1.0 にした。

### 項目84：ページの速さ（PageSpeed Insights）の改善（2026-10-15）

**D-84-01 テーマで直し、本文で直せるものは品質基準に足す** 携帯の PageSpeed Insights（パフォーマンス平均70・ユーザー補助87、LCP 約6〜10秒）は改善する（利用者の判断）。保存した応答の中身を見ると、合格しなかった項目のほとんどは、測った全ページで同じで、テーマ（Theme-SI-Original・Theme-SI-Note）・広告・サーバーが原因だった（サイドバーの見出し・画像だけのリンク・パンくずと日付の色・アーカイブのリンクの大きさ・`<main>` がない・head で読む CSS と JS・Font Awesome・キャッシュ）。記事ごとの編集案に PageSpeed Insights の結果を渡しても直せないため、編集案には組み込まず、(1) テーマを直す（1-1 ユーザー補助、1-2 表示を止めている読み込みとフォント、1-3 画像・LCP）、(2) サーバーのキャッシュの設定、(3) 本文で起きうるもの（画像の width・height、表の見出しのセル、見出しの順番、文字のないリンク、遅延読み込み）は品質基準と BlogOS の仕上げ処理に足す、の順に進める。各段階を本番に反映した後に、今すぐ測定で確かめてから次へ進む。AdSense・Googleアナリティクスの読み込みそのものは、収益に響くため触らない（二重の読み込みだけ直す）。PageSpeed Insights の点数そのものは検索順位の決め手ではなく、si-note にはまだ実際の利用者の記録（Core Web Vitals）がないため、携帯の読者が離れないための改善と位置付ける。テーマは `C:\Develop\Theme` の2つのリポジトリで、コミットと本番への反映は利用者が行う。

**D-84-02 1-1 ユーザー補助（テーマ 1.2.0）** 記事・固定ページ・一覧の本文の枠（`.st-main`）を `<main>` にした（親・子の10のテンプレート）。サイドバーの「新着記事」の見出しを h4 から h2 にした（見た目は h4 のまま）。画像だけのリンク（新着記事・関連記事・一覧・トップページのサムネイル）の画像に、記事のタイトルを alt に入れた。パンくずリストと記事の日付の文字色を #ccc・#bdbdbd から #666 にした（コントラスト比：白で約5.7:1）。サイドバーのウィジェットの一覧のリンクの押せる高さを 24px 以上にした。

**D-84-03 1-1 の続き・1-2・1-3（テーマ 1.2.1〜1.2.3）** 1.2.0 の反映後、携帯のユーザー補助は 97 になり、残りは色のコントラストだけだった。1.2.1 で、文字と背景の色をコントラスト比 4.5:1 以上にした（リンク #376891、画像の説明文・投稿タグ・フッター #666、ページ番号のボタン、SNS のボタン、子テーマの Udemy のボタン・FAQ の Q と A・次に読む記事と関連記事のリンクと理由・情報の時点）。1.2.2 で、表示を止めている読み込みを減らした：jQuery をページの最後で読む（本文の中で jQuery を使っていないことを、本番のトップ・記事・お問い合わせの HTML で確かめた）、Font Awesome に font-display: swap、Prism はコードの枠のあるページだけ（コピーのボタンの CSS は表示を止めずに読む）、Contact Form 7 はお問い合わせのページだけ、WP QUADS が head に出す async のない adsbygoogle.js を直す。Font Awesome の CSS は、メニューのボタンや日付のアイコンが後から現れて表示がずれるため、表示を止めずに読む対象にしない。記事の携帯の点数は 60 → 96 になったが、トップページは 59 のままだった（測る回線をまねると、LCP のヘッダー画像が、カテゴリのカードの元の大きさの画像（210KB・160KB）と、二重の AdSense と回線を取り合っていた）。1.2.3 で、ヘッダー画像を the_header_image_tag（srcset・fetchpriority="high"）で出し、カテゴリのカードの画像を縮小版にし、Site Kit の AdSense の読み込みがあれば WP QUADS の分を消した。反映後は、トップページの携帯 81・デスクトップ 100、記事の携帯 78・デスクトップ 88（利用者の測定）。パフォーマンスは、本文の仕上げ（D-84-04）を先に進めてから考え直す（利用者の判断）。残りは、テーマの CSS 4つの読み込み（まとめる・最初の表示に要る部分を書き込む）、サーバーのキャッシュの設定、AdSense・Google のタグ（テーマでは減らせない）。

**D-84-04 本文の書き方を仕上げで直す（品質基準は変えない）** 保存した応答（41ページ）で、本文の要素が原因の項目は、画像の width・height がない（4ページ。メディアライブラリにない `/wp-content/img/…` の画像）、td に見出しがない（2）、リストに li 以外がある（1）、見出しの順番（1）だけだった（色のコントラストは、本文の部品の色が原因で、テーマで直した）。正しい書き方は品質基準（html-rules.md 1-1・3-9・3-14）にもうあるため、品質基準は変えない（変えると si-note のバージョンが上がり、全部の記事の評価がやり直しになる）。古い記事と AI が守らなかった場合のために、仕上げ（ArticleHtmlFinisher）の最後で直す（ArticleHtmlMarkupFixer。ブログによらず行う）：(1) width・height のない画像に、メディアの幅・高さを入れる（wp-image-ID か URL のパスで照合。縮小版は URL の -幅x高さ）。メディアライブラリにない画像は知らせる（メディアライブラリの画像に置き換える。3-9）。(2) 見出しのレベルが飛んでいたら詰める（本文の最初は h2。h2 の次の h4 は h3）。(3) th が1つもない表は、1行目を thead・th にして知らせる（1列目が項目名の表もあるため、反映の前に人が確かめる）。(4) ul・ol の中に直接ある ul・ol を、直前の li の中に入れる。(5) 文字も alt もないリンクは、名付け方が内容によるため、直さずに知らせる。遅延読み込み（loading）と先に読み込む指定（fetchpriority）は、WordPress が表示のときに付けるため、BlogOS では付けない。公開中の記事の一覧で、この問題のある記事を見つける機能は作らない（記事を改修すれば仕上げで直るため）。

### 項目85：品質基準のバージョンが変わっても、編集案のある記事が再評価されない（2026-10-16）

**D-85-01 編集案の診断が古いバージョンなら、編集案が変わっていなくても診断し直す** 自動の再評価で、品質基準のバージョン違いの記事が再評価されず、その日の実行は1件だけだった（利用者の指摘）。ローカルの DB でなぞると、公開中の181記事すべてが、評価のバージョン（1.0.1/1.0.0）が今（2.2.0、品質診断のテンプレート 2.3.0）と違うため対象（理由：バージョン）になっていたが、そのうち168記事は「作業中の編集案があり、最後に診断した後、編集案が変わっていない」ため除かれていた（D-65 の、費用をかけないための除外）。その編集案の最後の診断も古いバージョン（1.0.1/1.0.0、テンプレート 1.0.1）だった。除外が、診断のバージョンを見ていなかったのが原因。最後の診断の後に、品質基準（共通・ブログ）か品質診断のテンプレートのバージョンが変わった編集案は、変わっていなくても診断し直すようにした（ReevaluationDetector::isVersionOutdated。判定はバージョンの理由と同じ）。今のバージョンで診断し直した後は、編集案が変わらなければ、今までどおり診断し直さない。1日の上限（30件）の中で回すため、全部が今のバージョンになるまで数日かかる。AI が作ったままの編集案は、診断の後に、基準に満たなければ改修も続ける（D-65 のとおり）。

### 項目86：料金表の照合で、画像モデルとリアルタイム会話の料金を読み取れない（2026-10-21）

**D-86-01 表の列の並びを、表の見出しから読む** 2026-10-21 の料金表の照合で、gpt-image-2.5-flare は読み取れず、gpt-realtime-2.1・gpt-realtime-2.1-mini は「ありえない値」になった（今の料金表のまま計算していたため、費用の計算には響いていない）。公式の料金ページを読むと、料金は変わっておらず、表の列の並びが「Input・Cached input・Output」から「Input・Output（リアルタイム会話は Output / cost）・Cached input」に変わっていた。画像モデルの表は、Text の Output が「-」のため、決め打ちの並び（$ が5つ続く）に合わなかった。リアルタイム会話の表は、キャッシュと出力を取り違えていた（例：音声の出力を 0.40 と読んだ）。料金ページの Model・Modality の表は、モデルの行より前で一番近い見出し（Model・Modality・…）から列の並びを読み、「-」の欄も読めるようにした（AiPriceCheckService::modalityRows）。見出しが読めない・列が3つでない場合は、読み取れなかったとして今の料金表のままにする（読み違えた値上がりを自動で反映しないため）。直した後の照合（反映しない実行）では、料金表は公式のページと同じだった。

### 項目87：BlogOS の入口を Basic 認証で絞る（2026-10-24）

**D-87-01 PHP が動く前に Basic 認証で止め、検索に載せない** PHP の欠陥（php2shell。CVE-2026-109618・109619）への対応の後、BlogOS の守りを見直した（利用者の要望）。BlogOS（admin.si-note.com。si-note.com の public_html の admin が BlogOS/public へのシンボリックリンクのため、si-note.com/admin/ からも入れる）は誰でも開け、守りはログイン画面（メールアドレスと IP アドレスごとに5回失敗で60秒待ち）だけだった。ログインより手前で起きる欠陥（PHP・Laravel・Symfony）にはログインが効かず、IP アドレスを替えた総当たりも止めきれず、サブドメインは証明書の公開の記録から見つかる。BlogOS は WordPress のアプリケーションパスワード・OpenAI と Google の鍵を持つため、入られたときの被害が大きい。外から BlogOS を呼ぶものはない（BlogOS から WordPress・OpenAI・Google へ出ていく通信だけ。Google の連携の戻りもブラウザを通る。定期実行とキューはコマンド）ため、public/.htaccess で Basic 認証をかける。IP アドレスの制限は、自宅の IP アドレスが変わり、携帯（音声の操作）から使えなくなるため採らない。パスワードのファイルは Git に入れず、公開されないホームの直下（/home/snnsk0115/.blogos-htpasswd）に置き、ファイルがあるときだけ認証をかける（`<IfFile>`。XServer の Apache で使えることを、初期ドメインで確かめた）。手元の開発環境では今までどおり認証なしで動き、本番で問題があればファイルを消せば認証は外れる。あわせて、robots.txt を全部拒否にし、X-Robots-Tag: noindex, nofollow を返す。BlogOS のコード・データベースは変えない。

### 項目88：サーバー環境の点検（2026-10-27）

**D-88-01 版の扱いを3つに分け、知らせるのは2つだけ** PHP の欠陥（D-87）を受けて、PHP などの版を BlogOS で確かめる（利用者の要望）。「最新ではない」と出すだけでは、毎回の更新に追われる（利用者の懸念）。そこで更新を、① セキュリティの修正（同じ系列の小さな更新。互換性の問題はほとんどないため、すぐ入れる。Windows Update と同じ考え方）、② サポートの終わり（終わる前に計画して上げる。大きな版の変更はテストしてから）、③ ただの新しい版（追いかけない）に分け、① と ② のときだけ知らせる。① が出たら数日以内に対応する（PHP は XServer の対応を待つ。部品は手元で composer update をしてテストを通してから反映）。② が出たら、サポートが終わる前に計画して上げる。WordPress 本体・プラグインは、自動更新と「WordPress の更新の確認」（D-38）に任せる。

**D-88-02 点検の中身** 定期実行「サーバー環境の点検」（environment:check。毎日 04:50。AI は使わず料金はかからない。即時実行もできる）で、次を確かめ、対象ごとに最新の結果を environment_checks に1行で持つ。(1) PHP（Web 側・コマンド側）：PHP の公式の版の一覧（php.net の releases の JSON。版ごとに security の印と公開日がある）と比べ、同じ系列のセキュリティの修正版が、出てから7日（XServer が入れるのを待つ期間。config blogos.environment.security_grace_days）を過ぎても入っていなければ ①。系列のセキュリティの修正の終わり（endoflife.date の eolFrom）まで6か月（support_warn_months）以内なら ②。Web 側の版は、点検がコマンドで動くため、BlogOS のトップページと XServer情報の画面を開いたときに記録した版を使う（WordPress も同じドメインの PHP で動く）。(2) BlogOS の部品：composer audit（本番は BlogOS のフォルダの composer を、動いている PHP で実行）で脆弱性があれば ①。composer の設定の置き場所は、元からあればそのまま使い（手元の証明書の設定を読むため）、HOME もない環境（cron など）では storage を使う。(3) Laravel：大きな版のセキュリティの修正の終わりまで6か月以内なら ②（新しい版があるだけでは知らせない）。(4) DB：版とサポートの終わりを参考として出すだけ（XServer が管理していて、こちらでは上げられないため知らせない）。結果は「情報 → XServer情報」の画面のパネル「サーバー環境の点検」に出し（メニューは増やさない）、① はお知らせのエラー、② は注意（種類 environment）にする。読み取れない対象があれば、定期実行を失敗にする（定期実行の失敗のお知らせに出る）。

### 項目89：月1回のバックアップ（2026-10-28）

**D-89-01 サーバーの中に自動で作り、人がダウンロードして外に持ち出す** これまでのバックアップは、XServer の自動バックアップ（14日分。XServer の中だけ）と、毎月の手作業（サーバーパネルでの DB のダウンロード・SSH での tar・scp）だった。XServer のアカウントや契約に何かあると、XServer の中のバックアップも一緒に失うため、外に持ち出す手作業が命綱だが、手順が多く忘れやすく、.env が暗号化されないままパソコンに残っていた。そこで、定期実行「バックアップの作成」（backup:create。毎月1日 05:10。即時実行もできる。料金はかからない）で、サーバーの中（storage/app/backups/{日時}。ブラウザから直接は開けない場所）に、(1) WordPress の DB と (2) BlogOS の DB（mysqldump。BlogOS の DB のユーザーで読み出すだけ。パスワードはコマンドの引数に出さず、権限を絞った一時的な設定ファイルで渡す。最後まで書き出せたかを「Dump completed」で確かめる）、(3) WordPress のファイル（wp-content。作り直せる cache・upgrade は除く）、(4) 秘密の情報（BlogOS の .env・WordPress の wp-config.php・Basic 認証のパスワードのファイル）をパスワード付きの zip（AES-256。Windows でも 7-Zip で開ける）にしたもの、の4つを作る。zip は開き直して、全てが AES-256 で暗号化され、パスワードで読めることを確かめ、できていなければ消して失敗にする（平文の秘密の情報を残さない。XServer の PHP の zip が暗号化の対応を自分で答えられないため、作って確かめる）。パスワードは .env の BLOGOS_BACKUP_PASSPHRASE（12文字以上）で、.env 自体が zip に入るため、パスワード管理アプリにも控える。新しいものから3回分を残し、古いものはファイルと記録を消す。外への持ち出し（ダウンロード）は人が「情報 → XServer情報」のパネル「バックアップ」から行い（メニューは増やさない。ログインと Basic 認証を通った人だけ）、ダウンロードしたファイルに印を付ける。戻すのは人が行う（BLOGOS_DEPLOYMENT.md 6-2）。要件書の「メディアファイルのバックアップは対象外」は、このバックアップに限り wp-content を含める形に改めた（画像は作り直せないため）。

**D-89-02 作ったことを1回だけ緑で出し、問題はお知らせにする** 作ったら、トップページに1回だけ、保存の成功と同じ緑の文で「バックアップを作成しました（日時・合計の大きさ）。パソコンにダウンロードしてください」を出す（ダウンロードを忘れないよう。利用者の要望。出した印 announced_at を付け、2回目からは出さない）。お知らせ（種類 backup）は、最後の作成が失敗した（エラー。理由を出す。.env の設定が足りないときは、足りない項目を出す）、まだ一度も作っていない・最後に作れてから35日以上たった（注意）、最新のものを作ってから7日たっても全てのファイルをダウンロードしていない（注意）、のとき。定期実行を毎月の日で動かせるよう、定期実行の設定に毎月（monthday。1〜28日）を加えた。毎月の定期実行は、毎日・毎週には変えられない（毎日作ると、残す3回分が数日で入れ替わり、ダウンロードのお知らせも続くため）。

### 項目90：古い画像（/wp-content/img/）の移し替え（2026-10-31）

**D-90-01 記事の改修を待たずに、記事ごとに人が移し替える** 古い記事は、メディアライブラリにない /wp-content/img/ の画像（963ファイル・38MB。JavaScript の PNG は1枚 400〜880KB）を使っている。EWWW の一括最適化と WebP の配信（項目B2）はメディアライブラリの画像だけが対象で、これらは重いまま・WebP なし・幅と高さなしになっている。D-33-04・D-34-05 は「記事を改修するときに置き換える」としていたが、改修を待つと、改修しない記事はずっと重いままになる。EWWW にこのフォルダも最適化させる案は、移し替えた後は使わないフォルダに設定を入れることになるため採らない（利用者の判断）。そこで、記事の画面にパネル「古い画像の移し替え」を設け、記事ごとに、(1) 本文の古い画像（src と、画像を囲むリンクの href。このブログの絶対 URL と相対の URL。ほかのサイトの URL は除く）を一覧にし、ほかに使っている記事も出す、(2)「取り込む」で、サイトの URL から読み込み、BlogOS の画像（作り方 legacy。取り込み元のパスを images.legacy_path に残し、同じファイルは1回だけ取り込む。PNG・JPEG・WebP だけ）にする、(3) 名前・alt・ファイル名・種類をその行で入れて確認済みにし、人の承認で WordPress のメディアに登録する（1回に20件まで。登録すると EWWW が圧縮し WebP も作る）、(4) 置き換える（D-90-02）、(5) どこにも使われなくなった古いファイルを消すコマンドを出す（D-90-03）。品質基準（html-rules.md 3-9）の「画像はメディアライブラリの画像を使う」は変えない（AI は改修で既存の img をそのまま残す。D-34-05 のとおり。品質基準を変えると si-note の版が上がり、全ての記事の評価のやり直しになるため）。

**D-90-02 公開中の記事は URL だけをすぐに反映し、作業中の編集案も置き換える** 作業中の編集案の反映を待って置き換えると、全ての編集案を確認し終わるまで、古い画像とメディアの画像が混ざる（利用者の指摘）。そこで「置き換える」では、確認画面（置き換える画像と、置き換える作業中の編集案）で人が承認すると、(1) 公開中の記事（BlogOS に同期済みの本文）の、WordPress に登録した古い画像について、img の src・alt（入力した alt）・width・height（メディアの値）・class（wp-image-ID を加える）を直し、古いファイルの縮小版を指す srcset・sizes を外し、画像を囲むリンクなどの残りの古い URL もメディアの URL にする（タグは作り直さず、配置やほかの属性は保つ）。この本文だけを、BlogOS の内部の編集案（auto_reason が legacy_images）で作ってすぐに反映する（作業中の編集案とは別。1つの記事に作業中の編集案は1つだけの決まりのため、作業中の編集案が2つ並ぶ時間を作らない。反映できなければ破棄し、理由を出す。WordPress 側の記事が同期より新しければ、今の反映と同じく競合として止め、同期してからやり直す）。(2) 全ての作業中の編集案（ほかの記事・新しい記事の編集案も）の、WordPress に登録した古い画像の URL を、BlogOS の中で同じように置き換え、編集案の「BlogOS からのお知らせ」に残す（反映の結果待ちの編集案は変えない）。(3) 反映した記事の作業中の編集案が、反映の直前の版を元にしていたら、元の版を反映後の版に進める（同じ置き換えを編集案にも入れたため。進めないと、あとでその編集案を反映するときに競合で止まる）。もっと古い版を元にしていたら進めない（もともと競合になる状態のため、今までどおり競合の解消の画面で対応する）。

**D-90-03 消すのは人。どこにも使われていないことを確かめたファイルだけを出す** BlogOS は WordPress のファイルを消さない。画面「古い画像の移し替え」（画像の一覧から開く。メニューは増やさない）に、WordPress に登録済みで古いファイルが残っている画像のうち、BlogOS の記事・作業中の編集案、WordPress の DB（全てのテーブルの文字の列を読むだけ。投稿の版（revision）は除く。ウィジェット・メニュー・プラグインの設定での使用を見落とさないため）、テーマのファイル（wp-content/themes）のどこにも使われていないものだけを、SSH で実行する削除のコマンド（rm -f）として出す。まだ使われているものは、使っている場所を出す。WordPress の DB かフォルダ（.env の BLOGOS_BACKUP_WORDPRESS_PATH）を読めないときは、一覧を出さない。消した古い URL は 404 になるが、転送は設定しない（画像検索からの訪問は小さいため。利用者の判断）。元のファイルは、月1回のバックアップ（D-89）に残る。同じ画面に、古い画像が残っている記事（古い画像・取り込み済み・登録済みの数）を出し、次に移し替える記事を選べるようにする。

**D-90-04 縮小版も一緒に消す** 本番で削除のコマンドを実行した後、古いフォルダに、元のファイルの縮小版（名前-幅x高さ.拡張子。例：…-100x100.jpg・…-768x421.jpg。以前 WordPress のメディアだったときに作られたもの）が残っていた（利用者の指摘）。削除の一覧で、登録済みの画像の元のファイルと同じフォルダにある縮小版も、1つずつ同じ範囲（D-90-03）で使われていないかを調べ、使われていなければ削除のコマンドに含める。元のファイルを消した後も、縮小版が残っていれば出す。使われている縮小版は消さず、使っている場所を出す。

### 項目91：収益の見直し（2026-11-18）

**D-91-01 収益の見直しの範囲と順番** 収益の今（2026年11月）は、AdSense が月25円ほど、もしも（Amazon）が72円、Udemy が0円で、広告より書籍のアフィリエイトが稼いでいる。本番の集計（公開中の投稿・教材のない投稿・教材の候補が1件もない投稿）は、JavaScript 125・15・0、AWS 18・14・0、Excel 20・20・10、Salesforce 7・7・6で、収益記事は0件、使える状態の教材は書籍27・Udemy 8・スクール4・問題集1。教材が載らない主な原因は、候補がないことではなく、品質基準の「0件でもよい」で AI が載せないと判断していることだった。そこで、次の順に進める（利用者の判断）。C-1 全ての集客記事に教材を1件（D-91-02）、C-2 アフィリエイトのリンクが押された回数を、GA4 の外部リンクのクリック（拡張計測の「離脱クリック」。ON であることは利用者が確かめた）から記事ごとに取り込む、C-3 カテゴリの立ち上げで、絞った語句（「〇〇 入門書 初心者」など）の収益記事の案を出す、C-4 収益記事に比べる教材を渡し、収益記事を作ったら、同じカテゴリの集客記事に収益記事へのリンクを入れる編集案を用意する（作業中の編集案がある記事は、最新の編集案にリンクを足す）。広告のスクリプトと表示の速さの見直しは B4（テーマの CSS の整理）と一緒に判断する。提携先を増やすこと、足りないカテゴリ（Excel・Salesforce）の基礎の書籍の登録は、利用者の作業とする。

**D-91-02 集客記事は教材を必ず1件紹介する（合う教材がなければカテゴリの基礎の教材）** これまで集客記事の教材は「0件でもよい」「関係の薄い教材で数を埋めない」（tech-content.md 5-6）だった。si-note の読者の多くは技術を学んでいる途中で、基礎から体系的に学べる教材は、ほとんどの記事の読者にとって自然な次の一歩になり、記事の内容から大きく外れない（利用者の提案）。そこで、品質基準を si-note 2.3.0 に上げ、集客記事は1件以上（上限は今のまま合計3件）、記事に合う教材を先に選び、なければカテゴリ（親を含む）の基礎の教材（紹介する場面が「基礎から体系的に学びたい」）から1件、書籍を優先、紹介している記事の数が少ない教材を優先、紹介文は記事の内容につなげて書く、とした。2件目以降は今までどおり記事に合う教材だけとする。教材の候補が1件もない記事は紹介しない。共通基準 scoring.md の mon.fit「合う教材がなく紹介しないのも ○」は変えず（共通基準の版を上げない）、si-note の集客記事では「合う教材がない」を「候補が1件もない」場合だけとした（article-types.md 4-4）。品質診断は tech-content.md を読まないため、4-4 にも書き、記事の情報に「教材の候補」の数（BlogOS が選んだ候補の数と、そのうち基礎の教材の数）を渡す（品質診断のテンプレート 2.4.0）。候補があるのに1件も紹介していない集客記事は mon.fit を △ にし、改修で教材を入れる。

**D-91-03 候補に基礎の教材と紹介している記事の数を添える** 教材の候補（MaterialMatcher。一段目）は、点数の高い順に上限（8件）までのため、記事に合う教材で上限が埋まると、基礎の教材が候補から落ちることがある。そこで、基礎の教材（記事のカテゴリか親カテゴリに登録した、紹介する場面が「基礎から体系的に学びたい」の教材）が候補に2件より少なければ、残りから書籍を先に、紹介している記事の少ない順に、2件まで加える。AI に渡す候補には、基礎の教材であることと、紹介している記事の数（article_materials の数）を添え、同じ教材が多くの記事に並ばないようにする（記事改修 1.6.0・新規記事作成 1.3.0）。教材の画面の「カテゴリごとの、記事で紹介に使える教材の数」に「基礎の教材」の列を加え、記事があるのに0件のカテゴリを赤字にする（人が基礎の書籍を登録する）。

**D-91-04 収益記事への導線は、収益記事があるときだけ置く** 集客記事の教材の紹介の最後に、同じカテゴリの収益記事があれば、ほかの教材と比べて選びたい読者のための収益記事へのリンクを1つ置く（article-types.md 4-4・4-5。「必要に応じて」から改めた）。収益記事はまだないため、決まりだけを先に入れ（品質基準の版を2回上げないため）、リンクを入れる編集案は C-4 で作る。

**D-91-05 評価のやり直しは今の仕組みのまま** 品質基準の版が上がるため、全ての記事（約170件）の評価のやり直しが始まる。やり直しは今の仕組み（D-48・D-65。問題の大きい順・表示回数の多い順、1日30件まで）のまま進める（利用者の判断。1日の上限は今のまま）。書き直しの編集案は、今までどおり人が承認してから反映する。

**D-91-06 教材の紹介が △ の記事は、点数が基準以上でも改修する** 自動の再評価の後の改修は、点数が基準（95点）未満か、必須条件を満たさない記事だけが対象だった。教材の紹介（mon.fit）は1点のため、点数が基準以上の記事は、教材を紹介していなくても改修に回らず、D-91-02 が働かない。そこで、診断で mon.fit が △・× の記事も、点数に関係なく改修の対象にし、改修の繰り返し（D-65）でも、mon.fit が △・× のうちは止めない（点数が上がらない・上限の回数で止まるのは今までどおり）。

**D-91-07 アフィリエイトのリンクが押された回数を、GA4 から記事ごとに取り込む（C-2）** 記事ごとの収益は、AdSense のページ単位の集計が取れず（D-21-09）、アフィリエイトの成果も記事ごとには分からないため、どの記事・教材が効いているかが分からなかった。GA4 の拡張計測の「離脱クリック」（外部リンクが押されるとイベント click を記録する。ON であることは利用者が確かめた）を、毎日の GA4 の取り込みで、ページ×リンク（linkUrl・linkDomain）×日の数（eventCount）として `google_analytics_outbound_click_daily` に保存し、記事と結びつける（ほかのページ単位の表と同じ）。アフィリエイトかどうかは、リンクから読み取るプログラム（AffiliateLink::programKey。もしもは広告ごと、Udemy・楽天・Amazon）で決め、`program` に残す。GA4 はイベントの値を100文字で切るため、もしもの長いリンクでは遷移先の商品（ASIN など）が欠け、どの教材のリンクかは確実には分からない。プログラム（p_id はリンクの前の方にある）は分かるため、記事ごとの数はプログラム単位で数える（教材ごとの数は、必要になったら、BlogOS が入れるリンクに印を付ける方法で別に検討する）。画面は、記事の実績と次にやることに「アフィリエイトのクリック」の列（ページビューに対する割合も）と多い順の並び替え、記事の画面の Google の指標に「アフィリエイトのクリック」の行と押された外部リンクの一覧を加えた。費用はかからない。過去の分は、google:fetch --service=ga4 --from=日付 --now で取り込み直せる。

**D-91-08 教材ごとのクリックを、リンクの class で数える（C-2 の追加）** D-91-07 では、GA4 が URL を100文字で切るため、どの教材のリンクが押されたかが分からなかった。教材ごとの数は、押されない教材の置き換えや、編集案の対象から外す判断に使うため、C-2 と同時に入れる（利用者の判断）。リンクの URL（href）は変えない（変えると成果の計測が壊れるおそれがあり、ASP の規約上も、リンクの改変や別の URL の経由に当たるため。自分のサイトを経由させる方法も同じ理由で採らない）。代わりに、BlogOS が [[教材:ID]] を置き換えて作るリンクの `<a>` に、class `blogos-m{教材ID}` を足す（書籍のボタンは `amazon-btn blogos-m12` のように既存の class に足す）。GA4 の拡張計測の click イベントは、押されたリンクの class をパラメータ link_classes で記録するため、利用者が GA4 にイベント範囲のカスタムディメンション link_classes を登録し（2026-11-20 登録済み。登録した日より前の分はさかのぼれない）、BlogOS は `customEvent:link_classes` も取り込む。登録されていないディメンションを runReport に入れるとレポート全体が失敗するため、取り込みの前に getMetadata で登録を確かめ、なければ class なしで取り込み、取り込みの記録に注記する。`google_analytics_outbound_click_daily` に `link_classes`（一意キーに含める）と `material_id` を加える（C-2 の本番のマイグレーションの前のため、同じマイグレーションを直した）。教材は、記事と対応付けた後に、次の順で決める（OutboundClickMaterialResolver）：1. class の目印、2. URL の識別子（AffiliateLink::key）が記事の教材のリンクと同じ、3. 記事の教材のうち、そのプログラムのリンクを持つ教材が1件だけ（もしもの切れた URL でも p_id は残るため）、4. URL の識別子がブログの教材の1件だけと同じ。決められない行は NULL とし、次の取り込みで決め直す（記事の教材が変われば決まることがある）。2〜4 は、class を付ける前に公開した記事のリンクと、過去に取り込んだ日の分にも効く。公開中の記事のリンクに class が付くのは、次にその記事の編集案を反映したときとし、class を付けるだけの編集案をまとめて作ることはしない（反映の承認が大量に増えるため）。画面は、教材の一覧に「リンクのクリック（28日・90日）」の列、教材の編集画面の使っている記事に記事ごとの回数、記事の画面の押された外部リンクに教材の名前（決められないときは「教材不明」）を加えた。数えるのはクリックで、購入ではない。品質基準は変えない（class は BlogOS が付け、AI は目印だけを書くため）。

### 項目92：部品の更新と、料金表の照合の直し（2026-11-20）

**D-92-01 部品の脆弱性への対応** BlogOS の「サーバーの点検」が、laravel/framework（low）と symfony/http-foundation・http-kernel・mime・routing（medium・不明）の脆弱性8件を知らせたため、手元で composer update（依存も含めて更新。laravel/framework 13.33.0 → 13.43.0 など）をし、テストを通した（composer の監査で脆弱性なし）。composer.json は変えず、composer.lock だけを更新した。本番は反映の後に composer install --no-dev。

**D-92-02 料金表の照合を、OpenAI の料金ページの変更に合わせる** 朝の定期実行の料金表の照合が失敗していた。原因は公式のページの変更で、BlogOS の料金表の値は正しいままだった。(1) Web検索の行の見出しが「Web search (all models)」から「Web search (incl. images)」に変わった（「Web search preview」の行とは取り違えない）。(2) 料金ページの聞き取りの表から gpt-transcribe などが消えた。gpt-transcribe はモデルのページの「Transcription audio duration Per minute Price」で照合する。gpt-4o-transcribe・gpt-4o-mini-transcribe は非推奨（Deprecated）になり、公式のページに1分あたりの料金が載らなくなった（トークン単位の料金だけ）ため、照合せず、今の料金表の値を使い続ける（失敗にはせず、照合の記録に注記する）。(3) 料金ページの画像モデルの通常の処理の表が新しい版（gpt-image-2.6）だけになり、BlogOS が使う gpt-image-2.5-flare は Batch の表（半額）にだけ残った。BlogOS はその Batch の行を読み、半額への「値下がり」5件を確認待ちにしていた（誤り。モデルのページの通常の処理の料金は変わっていない）。料金ページの表は、Batch・Flex の表の行を読まないようにし、通常の表にないモデルはモデルのページの料金を読む。誤った確認待ちは、次の照合で値が同じになるため、自動で不要になる（反映しない）。リアルタイム会話の聞き取り（設定の既定は gpt-4o-mini-transcribe）が非推奨のモデルを使っている件は、音声の作業（D1）のときに見直す。

### 項目93：収益記事に教材を渡し、集客記事とつなぐ（C-4。2026-11-21）

**D-93-01 収益記事で比べる教材を、人が選んで渡す** 記事の企画の収益記事の案（D-83-04）は、比べる教材を持っていたが、「この案で新規記事を作る」では渡らず、記事の作成では BlogOS が教材の候補を選び直していた。新規記事の作成の画面に「比べる教材」の欄（チェック）を加え、記事種類が収益記事のときは、選んだ教材だけを AI に渡し、すべて比べさせる（比較表・選び方の基準・メリットとデメリット・読者の状況ごとのおすすめ。article-types.md 5章）。選べるのは、使う教材のうち、提携中のリンクがあり、情報を調べた教材（候補の条件と同じ）。目安は3〜5件（3件より少ないと比べる記事として弱いため、画面で知らせる。止めはしない）。選ばなければ、今までどおり BlogOS が候補を選ぶ。企画の案から開いたときは、案の教材を選んでおき、案の番号も渡して、作った編集案と案を結び付ける（D-93-02 のリンクを置く集客記事に使う）。新規記事作成のテンプレートを 1.4.0 にした。品質基準は変えない（再評価は起きない）。

**D-93-02 収益記事が公開されたら、集客記事にリンクを入れる編集案を作る** 品質基準（article-types.md 4-4）では、集客記事の教材の紹介の最後に、同じカテゴリの収益記事へのリンクを置く（D-91）。収益記事が公開されたとき（同期・反映の後。リンクの切り替え（D-39）と同じ時）に、収益記事と同じカテゴリの公開中の集客記事と、企画の案が「リンクを置く集客記事」に選んだ記事に、決まった1文（「ほかの教材と比べて選びたい人は、〈収益記事〉で比べています。」）を、最後の教材の紹介の枠の最後に入れる（AIは使わない）。作業中の編集案がある記事は、その最新の編集案に足す（利用者の指定）。ない記事は、この1文だけを足した編集案を作り（auto_reason は revenue_link）、リンクの切り替えの画面でまとめて反映する（人が確認する）。作るのは公開のときとした（利用者の判断。作成のときに作ると、収益記事より先に集客記事を反映した場合に、公開中の記事にリンクのない文が出るため）。教材の紹介の枠がない記事には入れず、記録だけ残す（次の改修で AI が入れる。枠ができたら、次の処理で入れ直す）。同じ組を二度処理しないよう、`revenue_article_links` に記録する。

**D-93-03 改修・新規記事の作成で、同じカテゴリの収益記事を AI に伝える** 以前は、記事の一覧のどれが同じカテゴリの収益記事かが AI に渡っておらず、4-4 のリンクを AI が置けなかった。記事改修と新規記事作成の指示文に「同じカテゴリの収益記事」（記事のカテゴリと、その親のカテゴリにある公開中の収益記事）を加え、集客記事の教材の紹介の最後にリンクを置かせる。記事改修のテンプレートを 1.7.0 にした。

### 項目94：広告まわりの JavaScript の見直し（C-7。2026-11-21）

**D-94-01 広告・計測のスクリプトは変えない** PageSpeed Insights の「使われていない JavaScript（約209 KiB）」は、AdSense の広告の本体（show_ads_impl。166 KiB のうち110 KiB）・Google タグ（Site Kit が入れる GA4。180 KiB のうち74 KiB）・AdSense の読み込み（adsbygoogle.js。56 KiB のうち25 KiB）だった（2026-11-21 の記事の測定。携帯 92点・LCP 1.7秒・TBT 240ミリ秒・CLS 0）。どれも Google が配るファイルで中身は削れず、できるのは読み込みを遅らせることだけだが、Google タグを遅らせると、すぐ離れた人のアクセスと、アフィリエイトのリンクのクリック（D-91-07・D-91-08）を数え漏らし、AdSense は広告のコードの動きを変えると規約に触れるおそれがあり、表示回数も減る。点数はすでに高く、得るものより失うもの（計測の正確さ・規約・収益）が大きいため、変えない（利用者の判断）。表示を止めている CSS（テーマの CSS・Font Awesome・Prism。約670ミリ秒）と、Font Awesome のフォント（70 KiB）、はてなブックマークのボタン（15 KiB）は、テーマの CSS の整理（B4）で扱う。AdSense を外してアフィリエイトに集中するかは、教材ごとのクリックのデータがたまってから、数字を見て判断する。

### 項目95：テーマの CSS の読み込みの整理（B4。2026-11-21）

**D-95-01 表示を止める CSS を減らす（テーマ 1.2.4）** 記事の表示を止めていた CSS は5つ（親テーマ・子テーマの style.css、Font Awesome、cdnjs の Prism、normalize.css。PageSpeed の見積もりで約670ミリ秒）だった。(1) Font Awesome（CSS 7KB・フォント 70KB）は、テーマで使うアイコンが十数個（日付・カテゴリ・タグ・メニュー・開閉の矢印・ページの上へ・共有ボタン・見出しの印）だけで、記事の本文では使っていなかったため、やめた。使うアイコンだけを SVG で描いた親テーマの `css/icons.css` を作り、書き方（`<i class="fa fa-tags">`）は変えない。(2) normalize.css とアイコンの CSS、Prism のコードの枠の色の CSS（prism-tomorrow。子テーマに置いた）は、小さいため、ファイルを読み込まずに `<head>` に直接書く（cdnjs への接続の待ちもなくなる）。(3) はてなブックマークのボタンのスクリプト（15KB）をやめ、ほかの共有ボタンと同じ、はてなの追加の画面を開くリンクにした。親・子テーマの style.css は残す（最初の表示に要る部分だけをページに書く方法は、見た目が崩れやすいのに得られる時間が小さく、同じサーバーのファイルで2ページ目からはブラウザに残るため）。テーマの詳細は各テーマの README。BlogOS 本体は変えていない。

**D-95-02 結果（2026-11-20 の測定）** 記事（js-window/318）の携帯の点数は 92 → 100、FCP 1.7秒 → 1.0秒、LCP 1.7秒 → 1.0秒、TBT 240ミリ秒 → 53ミリ秒になった（デスクトップは 96）。残る指摘は、広告・GA4 の使われていない JavaScript（D-94-01 で変えないと決めた）、残した親・子テーマの style.css の2つ（約520ミリ秒）、Google のスクリプトのキャッシュ期間、CSS の最小化（6KB。点数に影響が小さく、読みやすさを優先して残す）。あわせて、「ページの上へ」のボタンを見やすくした（背景をサイトの青、透明度 70%。マウスのある端末だけ、乗せたときに濃くする。スマホでは押した後に :hover のまま濃く残るため。親テーマ 1.2.6）。

### 項目96：アニメ調の声（D1。2026-11-21）

**D-96-01 対応しない** 音声の操作の声を、AivisSpeech・VOICEVOX などのアニメ調の声にすることを検討した。声を作るソフトは XServer では動かせず、クラウドの API（料金がかかる）か、利用者の PC のアプリ（起動している PC でしか使えない）になる。さらに、利用者がふだん使うリアルタイムの会話（画面の方式 B。gpt-realtime-2.1-mini）は、OpenAI のモデルが直接声を出すため、声だけを差し替えられない。制約が多いため、対応しない（利用者の判断。今後、機会があれば再検討する）。代わりに、音声操作の設定の「話し方の指示」で、話し方を近づける（リアルタイムの会話でも、指示は「・話し方：」として会話の指示に入る）。リアルタイムの会話の聞き取り（設定の既定 gpt-4o-mini-transcribe）が非推奨のモデルになった件（D-92-02）は、別に見直す。

**D-96-02 リアルタイム会話の文字起こしを gpt-transcribe にする** リアルタイム会話（方式 B・C）の会話の欄に出す文字起こしの既定のモデル（`blogos.voice.realtime.transcription_model`）を、非推奨になった gpt-4o-mini-transcribe から gpt-transcribe（方式 A の聞き取りと同じ。公式の説明では、ファイルとリアルタイムの入力の文字起こし用の高精度のモデル）にした（利用者の判断）。料金は1分 約$0.001（非推奨のモデルの、音声のトークンの料金からの見積もり。BlogOS の目安では以前の公式の値 $0.003 で数えていた）から $0.0045 になり、会話（mini）全体では1分 約$0.031 → 約$0.035（1ドル150円で約5円 → 約5.5円）。速さが売りの gpt-live-transcribe（1分 $0.017）は、会話の欄に文字を出すだけで速さが要らないため選ばない。非推奨の gpt-4o-mini-transcribe・gpt-4o-transcribe は、照合・料金表の聞き取りのモデルの一覧から外した（毎日の照合の注記が出続けないように。過去のやり取りの費用の記録はそのまま）。あわせて、画面の説明（AIの費用と残高の処理ごとの内訳の注記、料金表の照合先の説明、音声操作の設定の方式 B・C の説明）を直した。本番の `.env` に `BLOGOS_VOICE_REALTIME_TRANSCRIPTION_MODEL` を書いていれば、その値が優先される。

### 項目97：全画面の見直し（2026-11-21〜）

**D-97-01 進め方** 全画面を撮った確認画面（`C:\Develop\blogos-ui-review\report.html`。画像に利用者のデータが写るため、公開のリポジトリの外に置く）を利用者が見て、少しずつ指示を出し、開発がそれに基づいて、共通ルール（`docs/BLOGOS_UI.md`）の追記・画面の修正・確認画面の更新（前と後の比べ）を行う。これを繰り返し（分野ごとの見直し、カテゴリの立ち上げと記事の企画の見直し（C-5・C-3）もこの中で行う）、目途が立ったら最後のチェックをする。見直しが済んだら確認画面は残さず、画面設計書と画面遷移図を作り、BlogOS の上から見られるようにする（利用者の判断）。

**D-97-02 「トップページに戻る」を出さない** 画面の上の「トップページに戻る」のリンク（36画面）を外した。トップページへは、全画面に共通のヘッダーの「BlogOS」から戻れるため（利用者の判断）。同じ行にほかの画面へのリンクがある画面は、そのリンクだけを残した（区切りの「・」「／」も消した）。リンクがなくなった行は消した。

**D-97-03 投稿などのテーブルの画面に「XServer情報に戻る」を出さない** BlogOS の DB のテーブルの一覧の画面（全テーブル共通）は、上に「XServer情報に戻る」を出していた。取り込んだ WordPress のデータのテーブル（投稿など11テーブル）は、XServer情報の DB の一覧からは「取り込んだ WordPress のデータ」の画面へ行くため、この画面はレコードの詳細の「参照している行」からだけ開く。投稿の画面は XServer情報と直接の関係がないため、開いた元と関係なく出ていたこのリンクを、これらのテーブルでは出さない（利用者の判断）。XServer情報の DB の一覧から開くほかのテーブルは、これまでどおり出す。

### 項目98：表の一覧のページ送り（全画面の見直し。2026-11-21）

**D-98-01 表で出す一覧は、全て50件ずつのページ送り** 全画面の見直しの「気づいた点」4（長い一覧にページ送りがない画面が多い）への対応。表で出す一覧は、画面・種類を問わず、1ページ最大50件で、ページに分けて全件を出す（利用者の判断）。これまでの件数の上限（AI実行記録 200件・編集案 500件・反映記録 200件・分析の記事ごと 上位100件・記事の検索クエリ 50件・PageSpeed の測定の記録 10件・管理情報の変更履歴 300件・編集案の変更履歴 500件・管理情報の案 300件・記事の評価 50件・残高の登録の記録 50件・記事が合っていない検索語句 30件）は外し、ページを送れば全件を見られるようにした。部品は `App\Support\ListPage`（これまでの `HistoryPage` を改名。DB から読む一覧は `paginate(ListPage::PER_PAGE)`、画面のために集めた配列は `ListPage::of()`）。1つの画面に表が複数あるときは表ごとにページの名前を分け、ページを送ったときはその表の位置に戻る。絞り込み・並べ替えの条件は、ページを送っても保つ。
* チェック・入力をしてまとめて送る表（教材の一覧・既存の記事のリンクから登録する・リンクの切り替え・カテゴリごとのアイキャッチ・管理情報の案の確認）は、表示しているページの行だけを送る。見出しの「全部チェック」は、そのページの全部になる。保存は送られた行だけを変えるため、ほかのページの行は変わらない（カテゴリごとのアイキャッチは、保存の後に同じページに戻る）。
* まとめて実行を作る画面の対象の記事・古い画像の置き換えの確認は、表だけをページに分ける。件数・費用の目安・実行・置き換えは、これまでどおり全件が対象。
* 行の数が決まっていて50件に届かない表（1件の画面の項目の表、種類・区分ごとの表、設定の項目、品質基準の項目、ポップアップの中の表など）は、ページ送りの部品を付けない（ページが1つしかないため）。

**D-98-02 表示件数の行の形** ページ送りをする表の上に、表示件数の行を出す（`partials/history-count`。D-72-02 の行を全画面で共通にした）。全体が50件未満のときは「表示件数：○件（新しい順）」、50件以上のときは「表示件数：○件（新しい順、最大50件。全○件をページに分けて表示）」（利用者の判断）。括弧の中の並び順は、表ごとの並び（「新しい順」「取りこぼしの多い順」など）。投稿・固定ページの一覧の「○件（WordPress側で完全に削除されたものを除く）」も、この行にそろえた。

### 項目99：ポップアップの入力欄（全画面の見直し。2026-11-21）

**D-99-01 上にラベル、下に入力欄にそろえる** 全画面の見直しの確認の中で、利用者が気づいた点（気づいた点 11）への対応。ポップアップ（25個）の入力欄の並べ方が、表の形で左右に並べるもの（アフィリエイト提携先を登録）、上にラベル・下に入力欄（ブログを登録・認証情報）、表の形でなく左右に並べるもの（残高・課金の登録、Google の対応先）、1行にいくつも並べるもの（定期実行）、混ざるもの（音声操作）とばらばらだったため、次のとおりそろえた（利用者の判断）。
* 入力欄は、「ブログを登録」のように、ラベルを上・入力欄を下にした1組で縦に並べる。1つの項目で選ぶ欄をいくつも使うとき（定期実行の「いつ」：毎日・曜日・時刻）は、ラベルの下の1行に並べる。
* ツールチップ（?）は、ポップアップの題名の右か、各項目のラベルの右に出す（入力欄の後ろには出さない）。
* 複数行の入力欄は、3行が見える高さで出す。それより長いときは、欄の中でスクロールする。
* 1行の文字の入力欄は、ポップアップの幅いっぱいに出す（ポップアップからはみ出さない）。
* 文字の入力欄以外（選ぶ欄・日時の欄など）は、これまでどおり、値の全文が切れずに見える幅で出す（ポップアップの幅は超えない）。
* あわせて、ラベルの後ろの「：」（いつ：・声：・方式：）を外した。
* 見た目は `public/css/blogos.css` の `.site-modal .modal-field`（項目の1組）・`.modal-label`（ラベル）・`.modal-controls`（ラベルの下に並べる選ぶ欄）で、全テーマに共通。チェックボックス（有効など）と、選ぶ形の欄（方式・テーマ）は、これまでどおり。
* ポップアップがスマホの画面から見切れないよう、あわせて次を直した（どれも、これまでもスマホで起きていた）。ポップアップの幅に内側の余白を含める（`box-sizing: border-box`。これまでは幅＋余白で、画面の幅を超えていた）。ヘッダーの左（ブログ名）を縮めて、右のお知らせ・ログアウトを画面に収める。飾りの線などが右にはみ出しても画面全体の幅が広がらないよう、画面の横のはみ出しは切る（`html, body { overflow-x: clip; }`）。これまでは、ヘッダーと飾りの線のはみ出しで、スマホ（390px）の画面の幅が 430px に広がり、ポップアップの右が切れていた。

**D-99-02 ポップアップの幅を 720px にそろえる** 気づいた点 11 の対応を確認した利用者の判断。ポップアップの幅が、500px（ほとんど）と 720px（音声操作・記事の再評価）の2通りあったため、全てのポップアップ（お知らせ・ブログ切替・テーマ切替を含む）を 720px にそろえた。狭い画面では、これまでどおり画面の幅から左右 20px ずつ引いた幅になる。見た目は `public/css/blogos.css` の `.blog-switch-dialog` の1か所で決め、ポップアップごとに幅を書かない（音声操作・記事の再評価だけの幅の指定は外した）。

### 項目100：ポップアップのモード（全画面の見直し。2026-11-21）

**D-100-01 題名の左に、モードのアイコンを出す** 利用者の判断（確認用のイメージ図で確かめてから決めた）。ポップアップを、開くときのモード（新規・編集・切替・情報）で分け、題名の左にモードのアイコンを出す。新規は「＋」、編集は鉛筆、切替は回る矢印、情報は「i」（インフォメーション）。
* アイコンは、ヘッダーのお知らせ・ログアウトのアイコンと同じ枠で囲む（ironman のテーマでは、四隅を斜めに削った四角形）。押す部品ではないため、ヘッダーのアイコンのような動き（マウスを乗せたときの光・流れる電気）は付けない。
* アイコン・題名・「?」は、縦の中央でそろえる（アイコンで題名の行が高くなっても、題名と「?」が上に寄らないように）。
* 題名は `partials/modal-title` で出す。モードはポップアップの `data-modal-mode` に書く。
* 今のポップアップのモード：新規＝OpenAIの画面で見た残高を登録・課金額を登録・アフィリエイト提携先を登録・ブログを登録。編集＝音声操作・認証情報・Google の対応先（GA4・Search Console・AdSense）・定期実行（13個）。切替＝ブログ切替・画面のテーマ。情報＝Googleアカウント・未確認のお知らせ。

**D-100-02 送るボタンの名前は、モードで決める** 新規は「登録」、編集は「更新」、切替は「切替」（情報のモードは送るボタンを出さない）。これまでの「残高を登録する」「課金を登録する」「登録する」「確認して登録する」「保存」「接続を確認して保存する」を、これに置き換えた。ボタンの名前を変えただけで、押したときの動き（ブログの登録・認証情報の更新で、先に WordPress との接続を確かめるなど）は変えていない。名前は `App\Support\ModalMode::SUBMIT_LABELS` の1か所で決め、送るボタンは `partials/modal-submit` で出す。ほかのボタン（接続確認・候補を読み込む・解除・お知らせを開く・閉じる・キャンセル）は変えない。

**D-100-03 同じポップアップを、モードを変えて開けるようにする** 同じポップアップを、新規・編集・情報などに切り替えて出すことを考えているため（利用者の判断）、アイコンとボタンの名前は、開くときのモードで切り替わるようにした。開く要素に `data-modal-mode` を付けると、そのモードで開く（ほかの JavaScript からは `window.blogosSetModalMode(ポップアップ, モード)`）。アイコンは4つとも置いておき、CSS でモードに合うものだけを見せる。ボタンの名前は `layouts/header` の JavaScript が書き換える。
* 題名（「～を登録」を外す・「テーマ切替」・「未確認のお知らせ」）は、イメージ図では変えたが、今回は変えていない（利用者が「まずは」アイコンとボタンだけと指示）。

**D-100-04 ポップアップの題名を、モードに合わせて短くする** 利用者の判断（D-100-03 で残した題名を、続けて反映）。新規のポップアップは、題名の左の「＋」と送るボタン「登録」で登録と分かるため、題名から「～を登録」を外す（OpenAIの画面で見た残高・課金額・アフィリエイト提携先・ブログ）。画面のテーマのポップアップは、ブログ切替とそろえて「テーマ切替」。未確認のお知らせのポップアップは「未確認のお知らせ」。
* メニューの項目の名前（「OpenAIの画面で見た残高を登録」「課金額を登録」「アフィリエイト提携先を登録」「ブログを登録」「画面のテーマ」）は変えない。D-63-24 で、ポップアップの題名をメニューの名前と同じにしていたが、ポップアップの題名だけ、これに置き換える。

### 項目101：画面の見出し（全画面の見直し。2026-11-21）

**D-101-01 見出しに件数を出さない** 全画面の見直しの気づいた点 6（見出しの形が違う）への対応のうち、件数の部分（利用者の判断）。件数を見出しに入れる画面（「カテゴリ：44件」など）と、入れない一覧の画面（編集案の一覧・投稿の一覧）があったため、見出しには件数を出さないことにそろえた。件数は、表の上の表示件数の行（D-98-02）に出ているため。対象：管理情報の案の確認・画像・教材・アフィリエイトのプログラム・教材の案の確認・カテゴリ。

**D-101-02 一覧の画面の名前は「～一覧」** 一覧の画面の見出しは「～の一覧」ではなく「～一覧」にする（利用者の判断。「ブログ一覧」と同じ形）。対象：投稿一覧・固定ページ一覧・編集案一覧。その画面へのリンクの名前（「編集案の一覧」「投稿の一覧」）も、画面の名前に合わせた。
* 番号・状態・対象を見出しに入れるかどうか（「品質評価 #368」「反映記録 #6：完了」など。気づいた点 6 の残り）は、まだ決めていない。

### 項目102：一覧の画面の名前（続き）と、画像一覧のページ送り（全画面の見直し。2026-11-21）

**D-102-01 教材一覧** 画面「教材」の見出しを「教材一覧」にした（D-101-02 にそろえる。利用者の判断）。

**D-102-02 AI実行履歴一覧** 画面「AI実行記録」（一覧）の見出しを「AI実行履歴一覧」にした（利用者の判断）。

**D-102-03 AIまとめて実行履歴一覧** 画面「AIのまとめて実行」（一覧）の見出しを「AIまとめて実行履歴一覧」にした（利用者の判断）。

**D-102-04 WordPress反映履歴一覧** 画面「反映記録」（一覧）の見出しを「WordPress反映履歴一覧」にした（利用者の判断）。

**D-102-05 画像一覧と、そのページ送り** 画面「画像」の見出しを「画像一覧」にした（利用者の判断）。画像の一覧は、表ではなく画像を並べる形のため、これまで新しい順に300件までで切っていた。ほかの一覧とそろえ、1ページ最大50件のページ送りにし、上に表示件数の行を出す（D-98-01・D-98-02 を、表ではない一覧にも当てる）。
* D-102-01〜04 の画面へのリンクの名前も、画面の名前に合わせた（D-101-02）。メニュー（トップページの入口）の項目の名前は変えていない。
* 1件の画面の見出し（「AI実行記録 #12」「まとめて実行 #3」「反映記録 #6：完了」）は変えていない（気づいた点 6 の残りと合わせて決める）。

### 項目103：定期実行のポップアップ（全画面の見直し。2026-11-21）

**D-103-01 定期実行のアイコンと題名** 定期実行のポップアップ（メニューの「設定 → 定期実行」の13個。記事の再評価を含む）は、モードのアイコン（鉛筆）の右に、定期実行のアイコン（カレンダーと時計。BlogOS で作った絵）を同じ枠で出し、題名から「（定期実行）」を外す（利用者の判断。イメージ図で確かめた）。アイコンは partials/modal-title の $kindIcon（schedule）で出す。

**D-103-02 並びと文言** 並びは「有効 → 設定値（いつ・モデルなど） → 次回実行 → 前回実行」にする。「次の実行：」は「次回実行：」、「前回：」は「前回実行：」にする（利用者の判断）。

**D-103-03 有効を外すと設定値を押せない** 有効のチェックを外すと、その定期実行の設定値を押せなくし（薄く出す）、チェックを入れると押せるように戻す（利用者の判断）。ただし、有効をブログごとに決める定期実行（教材情報の同期・記事の再評価）の「いつ」は、全ブログ共通の時刻のため、選択中のブログの有効を外しても押せるままにする（利用者の判断。推奨案 A。ほかのブログで有効にしていても、ブログを選び直さずに時刻を変えられるように）。止められない定期実行（古い記録の削除など）は、これまでどおり押せる。
* 押せなくした欄の値は消さず、送るときに押せる状態に戻して送る（押せない欄は送られず、保存の確認で誤りになるため）。保存の処理は変えていない。
* 仕組み：チェックに data-enable-switch="名前"、押せなくする部分に data-enabled-by="名前" を付ける（layouts/header の JavaScript）。

**D-103-04 記事の再評価の、編集案の作成** 「診断の後の編集案の作成」は、記事の再評価が有効のブログでだけ使われる（AutoReevaluationService・AutoReevaluate）ため、有効が ON のときだけ押せるようにする。その下の設定（モデル・推論の深さ・改修範囲・改修の繰り返し）は、編集案の作成も ON のときだけ押せるようにする（利用者の判断）。品質診断のモデル・推論の深さも、有効が ON のときだけ押せる。

### 項目104：記事の再評価のポップアップの、横に並べる欄（全画面の見直し。2026-11-21）

**D-104-01 組になる2つの欄を左右に並べる** 記事の再評価のポップアップで、「モデル」と「推論の深さ」（品質診断の組と、編集案の作成の組の2組）、「改修範囲」と「改修の繰り返し（最大）」を、ポップアップの幅を左右に半分ずつ分けて並べる（利用者の判断）。狭い画面（幅 560px 以下）では、これまでどおり縦に並べる。部品は .modal-field-row（public/css/blogos.css）。D-99-01（上にラベル、下に入力欄）は、それぞれの欄の中で守る。

### 項目105：モデルと推論の深さの選ぶ欄の書き方（全画面の見直し。2026-11-22）

**D-105-01 品質診断と編集案の作成で、同じ書き方にする** 記事の再評価のポップアップで、品質診断の「モデル」は料金付き（「gpt-6-luna（入力 $0.1・出力 $0.5）」）、診断の後の編集案の作成の「モデル」は名前だけだった。決めた記録はなく、作ったとき（2026-09-26 の品質診断＋編集案の自動化）から書き方がそろっていなかっただけ（料金の単価はモデルごとで、どちらで使っても同じ）。編集案の作成の組も、品質診断の組と同じ書き方にした（利用者の判断。推奨案）。
* モデルに、料金（1Mトークンあたりの米ドル）を付ける。
* 推論の深さの none は「none（推論なし）」と書く。
* モデルで選べない推論の深さ（gpt-6-astra の none など）を、選べないようにする（これまでは選べてしまい、更新のときに誤りになった）。2つの組は、data-model と data-effort の値（diagnosis・revision）で組にする。
* ほかの画面にも、同じ違いが残っている（まだ直していない）：まとめて実行の「品質診断の後の改修」のモデル・推論の深さ（ai/batches/create。名前だけ・none・選べない推論の深さも選べる）、教材の AI 実行のモデル・推論の深さ（materials/partials/method。名前だけ・none）。

**D-105-02 全画面で同じ書き方にする** D-105-01 で残っていた画面も、同じ書き方にそろえた（利用者の判断）。モデルと推論の深さを選ぶ欄は、全て共通の部品で出す。
* 選択肢：partials/ai-model-options（「gpt-6-luna（入力 $0.1・出力 $0.5）」）・partials/ai-effort-options（「none（推論なし）」）。
* モデルで選べない推論の深さを選べなくする JavaScript は、layouts/header の1か所にまとめた（選ぶ欄に data-model="名前"、推論の深さの欄に同じ名前の data-effort。画面ごとにあった同じ処理は消した）。
* 対象：記事の再評価のポップアップ（2組）、まとめて実行（品質診断・記事改修の組と、品質診断の後の改修の組）、AI の実行、教材などの AI 実行の共通部品（materials/partials/method。教材の調査・候補探し・画像の図の作成・カテゴリの立ち上げなど）。
* 料金の「/ 1Mトークン」は、選択肢からは外した（記事の再評価のポップアップと同じ短い形。半分の幅に収めるため）。単位は、「モデル」のラベルの「?」の説明に書く。

### 項目106：残高・課金額・アフィリエイト提携先のポップアップの、横に並べる欄と並び（全画面の見直し。2026-11-22）

**D-106-01 組になる2つの欄を左右に並べる（D-104-01 と同じ形）** 次の組を、ポップアップの幅を左右に半分ずつ分けて並べる（利用者の判断）。狭い画面（幅 560px 以下）では縦に並べる。
* OpenAIの画面で見た残高：「残高（米ドル）」と「見た日時（日本時間）」。
* 課金額：「課金した額（米ドル）」と「課金した日時（日本時間）」。
* アフィリエイト提携先：「教材の種類」と「状態」。

**D-106-02 アフィリエイト提携先の欄の並び** ASP → 広告ID → 教材の種類・状態 → 名前 → メモ の順にする（これまでは ASP → 広告ID → 名前 → 教材の種類 → 状態 → メモ。利用者の判断）。

### 項目107：音声操作のポップアップの、有効のチェック（全画面の見直し。2026-11-22）

**D-107-01 定期実行のポップアップと同じ形にする** 音声操作のポップアップの一番上のチェック「音声の操作を使う」を「有効」にし、外すと、その下の設定値（方式・声・話し方の指示）を押せなくして薄く出す（D-103-03 と同じ。利用者の判断）。保存する値（voice.enabled）と、チェックの説明（「?」）は変えない。

**D-107-02 初めから押せない欄は、有効でも押せないまま** 有効のチェックで押せるように戻すとき、画面を出した時点で押せなかった欄（音声操作の、まだ使えない方式）は押せないままにし、送るときも戻さない（layouts/header の JavaScript。これまでは、有効を入れ直すと押せるようになってしまう作りだった）。

### 項目108：アイコンのツールチップ（全画面の見直し。2026-11-22）

**D-108-01 アイコンには、ツールチップで名前を出す（共通のルール）** 文字のないアイコンには、マウスを乗せるとツールチップ（title）で名前を出す（利用者の判断）。ポップアップの題名の、定期実行のアイコンには「定期実行」と出ていたが、モードのアイコン（新規・編集・切替・情報）には出ていなかった。モードのアイコンにも、モードの名前（App\Support\ModalMode::ICON_LABELS）を出すようにした。
* 作り：partials/modal-title の4つのアイコンを、title を付けた span で1つずつ包み、見せる1つを枠いっぱいに広げた（枠のどこに乗せても出る）。モードを変えて開いたときも、見えているアイコンの名前が出る。
* ほかのアイコン（ヘッダーのお知らせ・マイク・ログアウト）は、もとから title がある。音声のパネルの閉じる（×）にも、title を付けた。

### 項目109：ポップアップの入力欄のラベルの色（全画面の見直し。2026-11-22）

**D-109-01 ラベルは青、値は白（共通のルール）** ポップアップの入力欄のラベル（.modal-label）を青、値（入力欄・選んだ値）を白で出す（利用者の判断）。スマホの表のカード（table.data.stacked）の列の見出しが青・値が白なのと、同じ形にそろえる（ironman：色 var(--im-cyan)、HUD の字体・12px・太さ 600。public/themes/ironman/css/components/header.css）。
* 入力欄ではないが、ポップアップの中の「名前：値」の名前（定期実行の「次回実行：」「前回実行：」、Google の「現在：」「最後の取得：」、認証情報の「対象のブログ：」「最終確認日時：」など。.modal-info-label。Google の「最後の取得」は、値を薄い色から白にした）と、いくつかの欄をまとめる項目の名前（記事の再評価の「診断の後の編集案の作成」。.modal-label にした）も青にする。
* チェック・選ぶ欄の選択肢の文字（「有効」、方式の A・B・C など）は、選ぶ値なので白のまま。
* blank のテーマは装飾をしない作り（themes/blank/README.md）のため、色は付けない。

### 項目110：DB のテーブルの一覧・詳細と、XServer情報からの行き方（全画面の見直し。2026-11-22）

**D-110-01 テーブルを足す・変えるときは、一覧と詳細を用意し、XServer情報から行けるようにする（共通のルール）** BlogOS の DB にテーブルを新しく作る（または変える）ときは、他のテーブルと同じように、そのテーブルの一覧と詳細の画面を用意（更新）し、XServer情報の DB の一覧（テーブルごとの件数と容量）から行けるようにする（利用者の判断）。
* 2026-11-22 に本番の DB を読んで確かめた時点では、BlogOS の DB の102テーブルは全て、一覧と詳細があり、XServer情報から行ける（取り込んだ WordPress のデータの11テーブルは、その画面で開く。それ以外は DB確認の共通の画面。D-80）。
* 共通の画面は、テーブルを足すと自動で出る。ただし、詳細を開けるのは行を決める番号（主キー）が1列のテーブルだけのため、テーブルを足すときは主キーを1列にする。あわせて、日本語名（App\Support\DatabaseTables の LABELS）と列の説明（App\Support\DatabaseColumns）を足す。変更履歴のテーブル・選択中のブログで絞らないテーブル・秘密の値の列があれば、DatabaseTables の HISTORIES・UNSCOPED・SECRETS も直す。
* テストで見張る：tests/Feature/DatabaseTablesTest.php が、全てのテーブルの日本語名・列の説明・主キーが1列であること・XServer情報からのリンクを確かめる。
* WordPress の DB は BlogOS が作るテーブルではないため、このルールの外とする。本番の35テーブルのうち、wp_term_relationships（主キーが2列）だけは詳細を開けない。開けるようにするかは、気づいた点 12（一覧・詳細の画面の統一ルール）と一緒に決める。

### 項目111：表のセルの日時の出し方（全画面の見直し。2026-11-22）

**D-111-01 日時は日付で1行・時刻で1行の2行にし、折り返さない決まった幅で出す（共通のルール）** 表に出す項目が日時のときは、日付で1行・時刻で1行の2行にし、折り返されないよう幅を固定する。日付だけ・時刻だけでも、同じように折り返さない決まった幅で出す（利用者の判断）。これまでは、表のセルを「どこでも折り返す」（D-50）ため、列が細いと日時が途中で折れていた。
* 作り：全画面の表（table.data）に効かせるため、画面ごとではなく、共通の public/js/blogos.js で行う。中身が日時・日付・時刻だけのセル（リンクなど1つの要素で包んだものも含む）を見つけ、.cell-dt を付けて .dt で包み、日付（.dt-date）と時刻（.dt-time）を1行ずつにする。文章の中の日時（「2026-11-22 に変化」など）は変えない。DB確認画面のように値をそのまま出す表や、これから作る画面にも、自動で効く。
* 幅：一番長い行の文字数の幅に固定する（数字は同じ幅で出す。public/css/blogos.css の .dt）。列の幅は、表の自動の割り振りに任せる（列を最小にすると、他の列が広がって、カードの形に切り替える判定が働かなくなる）。
* カードの形（D-50）との関係：日時の列が細くならないため、スマホの幅では、日時のある表のうち8つが、表の形からカードの形に変わった（パソコンの幅で変わった表はない）。カードの形でも、日時は2行で出す。また、日時のある表は、20文字より長い文章のセルが、文字6つ分の幅より細くなったら、カードの形にする（見出しが短い列（「名前」など）は、見出しの判定では見つからず、文章が数文字ずつ縦に並んでいた。日時のない表は、この判定を使わず、今のまま）。
* テスト：tests/Feature/ListPageTest.php。

**D-111-02 2行にするのは一覧の表だけ。詳細画面の「項目名と値」の表の日時は1行** D-111-01 の2行は、一覧で多くの列を並べるときに、列の幅を節約するためのもの。詳細画面の「項目名と値」の2つの列の表は、幅を節約しなくても折れないため、日時を1行で出す（利用者の判断。D-111-01 では詳細の表も2行にしていた）。
* 見分け方：列の見出しの行がある表（thead、または th だけの最初の行）を一覧とし、2行にする。列の見出しの行がない表（各行が「th（項目名）＋ td（値）」）を詳細の表とし、1行にする。詳細画面の中の一覧の表（ブログ詳細のサイト設定など）は、列の見出しの行があるため2行。
* 詳細の表の1行の日時は、日付・時刻の途中では折らない。幅が足りないとき（スマホの幅で、項目名が長いときなど）だけ、日付と時刻の間の空白で折れる（間でも折らないと、スマホの幅で、詳細の表がカードの形に変わるため）。

### 項目112：画面のパネルの再読み込み（全画面の見直し。2026-11-23）

**D-112-01 パネルの中だけを読み込み直すアイコンを置く** 横から出る画面のパネル（D-59）の右上の「全画面で開く」と「×」の間に、再読み込みのアイコンを置き、パネルの中の画面だけを読み込み直せるようにする（利用者の判断）。ブラウザで再読み込みすると、トップページを開き直すため、パネルが消えてしまう。
* 動き：今パネルで開いている画面（絞り込み・ページ送りの状態も含めた URL）を、もう一度開く。フォームを送った後の画面でも、送り直さない（location.replace で開き直す）。同じ画面なので、パンくずリスト（D-75）は増えない。トップページと声の会話はそのまま。
* 見た目：「×」と同じ形のボタンに、回る矢印のアイコンを出す。アイコンには、ツールチップ「再読み込み」を出す（D-108-01）。「×」にも、ツールチップ「閉じる」を付けた。

### 項目113：URL の表示（全画面の見直し。2026-11-23）

**D-113-01 URL はリンクにし、別のタブで開く（共通のルール）** 画面に URL を出す項目は、どの画面でも、管理の画面のブログ一覧と同じように、リンクにして別のタブで開く（利用者の判断）。これまでは、ブログ一覧のホームURLだけがリンクで、DB確認の画面（ブログ（blogs）の一覧・詳細など）や、管理の画面のブログ詳細では、同じ URL が文字のままだった。
* 作り：共通の App\Support\UrlLink で出す。http:// または https:// で始まる1つの URL だけの値をリンク（target="_blank" rel="noopener"）にし、それ以外の値（パス、文章、秘密の値の「****（…）」など）は、文字のまま出す。一覧で縮めて見せる値（80文字）も、リンク先は元の URL のまま。
* 対象：DB確認の画面（BlogOS の全テーブルの一覧・詳細・変更履歴、WordPress の DB の一覧・詳細、取り込んだ WordPress のデータの一覧・詳細・変更履歴、ブログ詳細のサイト設定、ブログの変更履歴）と、URL を文字で出していた管理の画面（ブログ詳細のホームURL、認証情報のポップアップのブログの URL、記事詳細の外へのリンクと見つからない内部リンク、リンクの確認、記事に対応付けられなかったページ、教材の検出のリンク、WordPress API情報のリクエストの URL・詳細の項目・対象のブログの URL）。サイト内検索の結果のリンクにも rel="noopener" を足した。
* 対象にしないもの：入力欄の中の URL（編集する値のため）。ヘッダーのブログの切り替えの選択肢（押すとブログを選ぶ欄のため、リンクにすると選べなくなる）。文章の中に混ざる URL。
* これから URL を出す画面を作るときも、UrlLink で出す。
* テスト：tests/Feature/DatabaseTablesTest.php。

### 項目114：アコーディオンの題名の区切り（全画面の見直し。2026-11-23）

**D-114-01 アコーディオンの題名の項目は「 / 」でつなぐ（共通のルール）** アコーディオン（押すと開く一覧）の題名に複数の項目を並べるときは、「・」ではなく、「 / 」（半角スペース＋「/」＋半角スペース）でつなぐ（利用者の判断。確認画面のイメージ（mock-summary-separator）を見て決めた）。
* 対象：「・」でつないでいた3つ。WordPressとの同期履歴の「同期の記録」（#番号 / 種類 / 結果 / 開始〜終了 / メッセージ）、BlogOS の全テーブルの詳細の「変更履歴」と、取り込んだ WordPress のデータの詳細の「変更履歴」（変更日時 / 変更元 / 項目）。
* 項目の中の「・」（同期のメッセージの文章など）は、区切りではないため、変えない。
* これからアコーディオンの題名に項目を並べるときも、「 / 」でつなぐ。
* テスト：tests/Feature/Sync/SyncScreensTest.php、tests/Feature/DatabaseTablesTest.php。

### 項目115：サイト内検索の移設（全画面の見直し。2026-11-23）

**D-115-01 サイト内検索は、WordPress API情報の API確認画面の1つにする** サイト内検索の画面は、WordPress の検索の API（`/wp-json/wp/v2/search`）をその場で呼んで結果を出すだけの画面で、BlogOS の中の検索（取り込んだデータの絞り込み）とは別のもの（WORDPRESS_API 10-8）。開く入口は、トップ画面の管理パネルの「管理」だけだった（音声の「画面を開く」も、同じ入口の一覧を使っていた）。そのため、管理パネルから外し、WordPress API情報の一覧に移した（利用者の判断。確認画面のイメージ（mock-site-search）を見て決めた）。
* 入口：トップ画面の管理パネルの「サイト内検索」をなくした（音声の「画面を開く」からも開けなくなる）。WordPress API情報の一覧の最後に、ほかの API確認画面と同じ書き方（名前のリンクと、エンドポイント）で出す。
* 作り：ほかの API確認画面に揃えた（`ApiInspectionService::RESOURCES` の search）。URL は `/wordpress-api/search`、題名は「WordPress API情報：サイト内検索」、「WordPress API情報に戻る」、条件（context（view・embed。edit は使えない）・page・per_page・search・type・subtype）、リクエスト、レスポンス（HTTPステータス・X-WP-Total・X-WP-TotalPages・一覧・レスポンスヘッダー・レスポンス本文）。
* 取得のしかた：ほかと同じく、指定したページを1回だけ取得する（初めは20件）。以前は、全てのページを続けて取得し、BlogOS の中で20件ずつに分けていた。
* 一覧の列：ID・type・subtype・名前・タイトル・url。ID は、結果の種類（subtype）の API確認画面の詳細（投稿・固定ページ・カテゴリ・タグ）へのリンク（それ以外の種類はリンクにしない）。url は別のタブで開くリンク（D-113-01）。サイト内検索には詳細の画面はない。
* 前の画面（`/api/site-search`、`App\Http\Controllers\Api\SiteSearchController`、`resources/views/api/site-search.blade.php`）はなくした。
* 同期の対象（D-10-05）は変えない。検索の API は、API確認画面でその場で見るだけで、同期には使わない。
* 画面の中の作りは、まだ共通のルールになっていない部分もあるが、まずは今の API確認画面の作りに揃えた（細かい見直しは、あとで利用者と決める）。
* テスト：tests/Feature/WordPressApiListTest.php（サイト内検索）、tests/Feature/PagesSmokeTest.php、tests/Feature/ThemeTest.php。

### 項目116：一覧の表の ID・金額のセル（全画面の見直し。2026-11-23）

**D-116-01 一覧の表の ID・金額は、折り返さずに出す（共通のルール）** 表のセルは、どこでも折り返す作り（`overflow-wrap: anywhere`）のため、列が細いと、ID が「1／9／4」、金額が「$0.／1」のように縦に折れていた（右から出るパネルの幅で、DB確認の一覧の id、固定ページ一覧の編集案の #181、OpenAI API料金表情報の料金など）。日時（D-111-01）と同じく、一覧の表の ID・金額は折り返さないことにした（利用者の判断）。
* 対象：一覧の表（列の見出しの行がある `table.data`）の、中身が ID だけ（`194`・`#181`）、金額だけ（`$0.1`・`¥1,234`・`＋ $0.20`・`1,234円` など）のセル。リンクなど1つの要素で包んだものも含む。ID と件数などの数字は値だけでは見分けられないため、数字だけのセルは全て折り返さない。
* 作り：画面ごとに書かず、共通の `public/js/blogos.js`（`noWraps`）が `.cell-nowrap` を付け、`public/css/blogos.css` で折り返さない。折り返さない列のある表は、日時と同じく、長い文章の列が細くなりすぎたら、カードの形にする。
* 対象にしないもの：文章の中の ID・金額（「1回 $0.01」など）、詳細画面の「項目名と値」の表（列の見出しの行がない表。今のまま）。
* 決まりは BLOGOS_UI 3-5。
* テスト：tests/Feature/ListPageTest.php。

**D-116-02 一覧の表の数値（件数）・バージョン・容量・時間も、折り返さずに出す（共通のルール）** D-116-01 と同じく、右から出るパネルの幅などで、件数の「2,801」、バージョンの「13.43.0」（XServer情報のサーバー環境の点検）、容量の「717.8 KB」、時間の「6.7秒」「18ms」（PageSpeed Insights情報）・「84分24秒」が折れることがあったため、これらも一覧の表では折り返さないことにした（利用者の判断）。詳細画面の「項目名と値」の表は、今のまま。
* 数値：中身が数値だけのセル（`2,801`・`0.000` など）。件数は、今は「件」が付く画面と付かない画面があるが、どちらも対象にする（`12件`・`61`）。
* バージョン：`13.43.0`・`8.4.28`・`10.6.12-MariaDB` など（数字と「.」の組。数値と重なるものもあるが、別に決める）。
* 容量：`717.8 KB`・`3.2 MB`・`9MB` など（B・KB・MB・GB・TB・KiB などと、バイト）。
* 時間：`6.7秒`・`18ms`・`84分24秒`・`1時間2分` など（ms・秒・分・時間・日の組み合わせ）。
* 作り：D-116-01 の `noWraps` が見る値に足した（`public/js/blogos.js` の `NOWRAP_VALUES`）。文章の中の値（「12〜34秒で1周」など）は変えない。
* 件数の「件」の付け方の統一は、このルールには含めない（別に決める）。
* テスト：tests/Feature/ListPageTest.php。

### 項目117：パネルの題名（全画面の見直し。2026-11-23）

**D-117-01 パネルの題名の「英字＋日本語」は、トップページのパネル・右のパネル・ヘッダーのメニューだけ（共通のルール）** パネルの題名が、「FILTER 条件」のような英字＋日本語の形と、日本語だけの形とで揃っていなかった。英字＋日本語にするのは、トップページのパネル（`.hud-panel-code`）、右から出るパネルの「SCREEN」（`.screen-drawer-code`）、共通ヘッダーのメニュー（`.site-menu-code`）だけにし、それ以外の各画面の中のパネルは日本語だけにした（利用者の判断）。
* 直したもの：各画面の Blade の見出し・パネルに付けていた英字の札（`data-code`。FILTER・RECORD・HISTORY・RELATION・REQUEST・RESPONSE など。26の画面のファイル）をなくし、ironman の `components/panel.css` から、英字の札を出す決まり（`attr(data-code)`）を消した。AdSense の画面の、表ごとの英字（AD UNITS など）も消した。
* ログイン画面のパネル（LOGIN）とエラー画面のパネル（ERROR 404 など）も、日本語だけにした。エラー画面は、エラーの番号が見えなくならないよう、題名の後ろに出す（例：「ページが見つかりません（404）」）。ログイン画面の「SYSTEM ACCESS」は、パネルの題名ではない（画面の飾りの文字）ため変えない。
* 決まりは BLOGOS_UI 2-4。テーマの決まり（resources/views/themes/README.md）も合わせた。
* テスト：tests/Feature/ThemeTest.php（画面に英字の札がないこと、トップページのパネル・右のパネル・メニューは英字＋日本語のまま）。見出しを見ていたテストは、日本語だけの見出しに直した。

### 項目118：表の文字の揃え方（全画面の見直し。2026-11-24）

**D-118-01 表の文字の揃え方（共通のルール）** 表の項目名が、中央揃えの画面と左揃えの画面とで揃っていなかった（画面ごとの `style="text-align:…"` と、ブラウザの既定の揃え方が混ざっていた）。次のとおりにした（利用者の判断）。
* 一覧の表（列の見出しの行がある表）：列の見出しは中央揃え、値は左揃え。数値の列を右揃えにしていた画面（AI の残高と費用・検索の成績・DB の行数と容量・カテゴリの記事数など）も、値は左揃えにした。
* 「項目名と値」の2列の表（列の見出しの行がない表。詳細画面など）：項目名も値も左揃え。判定の基準の中の表（「○」「△」と補足。D-79-02）の記号も左揃えにした。
* 作り：共通の `public/css/blogos.css` で、`table.data` のセルを左揃え、列の見出しの行（thead の中の行と、`public/js/blogos.js` が `.table-header-row` を付ける、thead のない表の th だけの最初の行）を中央揃えにする。画面ごとの `style="text-align:…"`（24の画面のファイル）はなくし、画面ごとに書かない。
* カードの形（D-50）は、今までどおり全て左揃え。
* 決まりは BLOGOS_UI 3-6。
* テスト：tests/Feature/ListPageTest.php（共通の CSS・JS の決まりと、画面に `style="text-align:…"` がないこと）。

**D-118-02 数値の列は右揃え、判定の基準の記号は中央揃えのまま（D-118-01 の一部を戻す）** D-118-01 で左揃えにした、数値の列と、判定の基準の中の表の記号（「○」「△」）は、直す前の揃え方に戻した（利用者の判断）。
* 数値の列（AI の残高と費用・検索の成績・DB の行数と容量・カテゴリの記事数・記事の企画の記事種類の数など、直す前に右揃えだった列）は右揃え。画面ごとの `style="text-align:right"` には戻さず、セルに `.cell-num` を付け、共通の `public/css/blogos.css` で右揃えにする。
* 判定の基準の中の表（D-79-02）の記号は中央揃え（`table.data.evaluation-criteria`）。
* そのほか（一覧の列の見出しは中央、値は左。「項目名と値」の表は項目名も値も左）は D-118-01 のまま。
* テスト：tests/Feature/ListPageTest.php。

### 項目119：WordPress が決めている値の日本語（全画面の見直し。2026-11-24）

**D-119-01 WordPress が決めている値の日本語は、WordPress の名前に揃える（共通のルール）** DB に入る決まった値（ステータスなど）を全て並べた確認画面で、記事の公開の状態の3つの値が、出どころによって違う日本語になっていた（publish：「公開済み」「公開」、future：「予約済み」「予約投稿」「予約」、trash：「ゴミ箱内」「ゴミ箱」）。WordPress が持つ日本語の名前（同期した statuses.name）に揃えた（利用者の判断）。
* 直したもの：記事の画面の状態の名前（`App\Support\PostStatus`。future「予約投稿」→「予約済み」、trash「ゴミ箱」→「ゴミ箱内」）、編集案の反映するときの状態の選ぶ欄（`DraftController::STATUSES`。publish「公開」→「公開済み」）、DB確認画面・API確認画面の列の説明（「?」。publish：公開 → 公開済み、future：予約 → 予約済み。`DatabaseColumns`・`WordPressColumns`・`WordPressDatabaseTables`・`WordPressApiFields`・`wordpress-api/show.blade.php`）。
* 文章の中の「公開中の記事」などの言い方は、値の名前ではないため変えない。
* BlogOS で決めた値（AI の目的など）を一覧などで日本語で出すかは、別に決める（確認画面 mock-statuses で検討中）。
* 決まりは BLOGOS_UI 1-1。
* テスト：tests/Feature/WordPressValueLabelTest.php（状態の名前と、列の説明が WordPress の名前になっていること）。

### 項目120：ポップアップの削除のモード（全画面の見直し。2026-11-26）

**D-120-01 ポップアップのモードに「削除」を足す（共通のルール）** 新規・編集・削除の流れを全画面で比べた確認画面（mock-crud-flows）と、カテゴリの画面の削除をポップアップにした確認画面（mock-term-modal）から、削除の確認をポップアップで出すときのモードを、共通のルールとして先に決めた（利用者の判断）。
* モード `delete`：題名の左のアイコンはごみ箱、送るボタンは「削除」と「キャンセル」。送るボタンの見た目は、ほかのモード（登録・更新・切替）と同じにする（画面の中の削除のボタンのような赤枠の `btn-danger` にはしない。利用者の判断）。
* 作り：`App\Support\ModalMode`（`DELETE`・`SUBMIT_LABELS`・`ICON_LABELS`）、`partials/modal-title`（ごみ箱のアイコン）、`partials/modal-submit`（名前）、`layouts/header` の JavaScript（開く要素の `data-modal-mode="delete"` で、名前を切り替える。モードの一覧は `ModalMode::ALL` から）、`public/css/blogos.css`（アイコンの出し分け）。
* 今の削除（カテゴリ・タグ・メディアの「完全に削除する」パネル、ブラウザの確認ポップアップの削除など）は、まだ変えない。どの削除をこのモードのポップアップにするかは、別に決める。
* 決まりは BLOGOS_UI 4-2。
* テスト：tests/Feature/ModalModeTest.php（削除のモードのアイコン・ボタンの名前と見た目（赤枠にしない）・JavaScript のモードの一覧）。

### 項目121：ボタンの名前の左のアイコン（全画面の見直し。2026-11-26）

**D-121-01 押すと何が変わるかを、ボタンのアイコンで見分ける（共通のルール）** BlogOS に保存するボタンか、WordPress に反映するボタンかが、ぱっと見で分かりにくかった。ボタンの名前の左にアイコンを付けた確認画面（mock-button-icons）から、アイコンを付けることだけを先に決めた（利用者の判断）。
* WordPress のアイコン（外の輪と、W をくり抜いた円。WordPress のロゴの形を SVG で描いたもの）：押すと WordPress を変えるボタン（作る・更新する・公開する・ゴミ箱へ移す・削除する。13個）。WordPress への反映が成功すると、その結果で BlogOS の DB も更新する（反映の記録 → DB の更新。失敗しても次の同期の最初に回復する。WORDPRESS_API 24-2）ため、「WordPress と BlogOS の両方を変える」ボタンもこのアイコンにする。
* BlogOS のアイコン（アークリアクター：外の輪・内側の点線のリング・逆三角（▽）・中心の丸）：押すと BlogOS の中だけを変えるボタン（保存・登録・取り込み・AI の実行・測定・同期など。WordPress は変えない）。ポップアップの送るボタンも、今はどれも BlogOS の中だけを変えるため、このアイコン。
* 付けない：どちらも変えないボタン（絞り込み・取得などの GET のフォーム、ログイン、閉じる・キャンセル、確認の画面を開くだけのリンク）。
* 色はボタンの文字の色（主な操作は金、赤枠のボタンは赤）。アイコンにはツールチップで意味を出す（1-1）。blank・ironman のどちらでも出す。
* ボタンの名前は変えない（名前を短くする・「WordPress」の文字を外すかどうかは、保留）。確認画面「WordPress を変えるボタンの名前の一覧」（mock-push-buttons）の「A：『WordPress』を名前に入れるか」は、アイコンで見分けられるようにしたことで解消とした（利用者の判断）。
* 作り：`App\Support\ButtonIcon`（種類・ツールチップ・切り抜きの id）、`partials/button-icon`（ボタンの開始タグのすぐ後ろに `@include('partials.button-icon', ['to' => 'wordpress'])` などと書く）、`partials/modal-submit`（名前を `data-modal-submit-label` に入れ、`layouts/header` の JavaScript は名前だけを書き換える）、`public/css/blogos.css`（大きさは文字に合わせる）。
* 決まりは BLOGOS_UI 4-4。
* テスト：tests/Feature/ButtonIconTest.php（WordPress を変えるボタン・BlogOS のボタン・付けないボタン、全ての送るボタンが分けられていること）、tests/Feature/ModalModeTest.php（ポップアップの送るボタンのアイコンと名前）。

### 項目122：削除のボタンの見た目（全画面の見直し。2026-11-26）

**D-122-01 削除のボタンを、主な操作のボタンと同じ見た目にそろえる（共通のルール）** ポップアップの削除のモードの送るボタン（D-120-01）だけが、主な操作と同じ見た目（ironman：金の縁取りと赤）で、画面の中の削除のボタンは赤枠（`btn-danger`）のままだった。削除のボタンも、金の縁取りと赤にそろえた（利用者の判断）。
* 対象（6か所・7つのボタン）：AIの費用と残高の「削除」、記事の詳細の教材の「削除」、記事のゴミ箱へ移動・完全に削除の「ゴミ箱へ移動する」「完全に削除する」、画像の詳細の「この画像を削除する」、教材の編集の「この教材を削除する」、カテゴリ・タグ・メディアの編集の「完全に削除する」。
* 削除の重さは、押す前の確認（名前・スラッグの入力、チェック、ブラウザの確認）で伝える。確認は変えない。
* 削除ではない取り消せない操作（破棄する・取り消す・接続を解除・解除）の `btn-danger` は、まだ変えない（D-122-02 でそろえた）。記事の詳細の「ゴミ箱へ移動する」「完全に削除する」のリンク（確認の画面を開くだけ）も変えない。
* 決まりは BLOGOS_UI 4-5。
* テスト：tests/Feature/DeleteButtonStyleTest.php（名前に「削除」「ゴミ箱」を含む送るボタンに、`btn-danger` がない）。

**D-122-02 削除ではない取り消せない操作のボタンも、同じ見た目にそろえ、赤枠をなくす** D-122-01 の後に、残っていた赤枠（`btn-danger`）のボタンも、主な操作と同じ金の縁取りと赤にそろえた（利用者の判断）。
* 対象（6つ）：編集案の「破棄する」、編集案の競合の「編集案を破棄する」、AIの一括実行の「取り消す（実行中の記事は最後まで実行します）」、AIの実行の「この実行を取り消す」、Google の「接続を解除」「解除」（対応先）。押す前の確認は変えない。
* これで `btn-danger` を使う画面がなくなったため、ironman の CSS（`components/form.css`）の `btn-danger` の指定を消し、説明（`public/css/blogos.css`・`resources/views/themes/README.md`）を直した。
* 記事の詳細の赤字のリンク「ゴミ箱へ移動する」「完全に削除する」は、まだ変えない（このあと別に進める）。
* 決まりは BLOGOS_UI 4-5。
* テスト：tests/Feature/DeleteButtonStyleTest.php（画面・CSS のどこにも `btn-danger` がない）。

### 項目123：ポップアップのゴミ箱へ移動のモード（全画面の見直し。2026-11-26）

**D-123-01 ポップアップのモードに「ゴミ箱へ移動」を足し、削除のモードのアイコンに×を付ける（共通のルール）** 記事の詳細の「ゴミ箱へ移動する」「完全に削除する」を共通のポップアップにした確認画面（mock-article-delete）で、ゴミ箱へ移動（元に戻せる）と完全な削除（元に戻せない）を、モードで見分けられるようにした（利用者の判断）。
* モード `trash`：題名の左のアイコンは、ふたを開けたごみ箱に紙くずを入れる形（BlogOS で SVG を描いた）。送るボタンは「ゴミ箱へ移動」と「キャンセル」。送るボタンの見た目は、ほかのモードと同じ。
* 削除のモード `delete` のアイコンを、今のごみ箱を少し小さくして赤の×を重ねた形にした。×だけを赤にする（blank：`#b00`、ironman：`--im-red`）。ごみ箱は、ほかのアイコンと同じ色。
* 作り：`App\Support\ModalMode`（`TRASH`・`SUBMIT_LABELS`・`ICON_LABELS`）、`partials/modal-title`（2つのアイコン）、`public/css/blogos.css`（アイコンの出し分け・×の色）、ironman の `components/header.css`（×の色）。`partials/modal-submit` と `layouts/header` の JavaScript は、モードの一覧と名前を `ModalMode` から読むため、そのまま使える。
* 今は、削除のモード・ゴミ箱へ移動のモードを使うポップアップはない（モードを足しただけで、今の画面の見た目は変わらない）。記事の詳細の「ゴミ箱へ移動する」「完全に削除する」を共通のポップアップに移すこと（対象の表・ID の入力・押せない条件・今の確認の画面をなくすこと）は、別に進める。
* 決まりは BLOGOS_UI 4-2。
* テスト：tests/Feature/ModalModeTest.php（ゴミ箱へ移動のモードの名前・アイコン、削除のアイコンの×、アイコンの出し分けと×の色の CSS）。

### 項目124：BlogOS のゴミ箱へ移動の機能（全画面の見直し。2026-11-27）

**D-124-01 BlogOS からゴミ箱へ移動する機能をなくす（D-09-05 の「既定はゴミ箱へ移動」と、D-123-01 を改める）** ゴミ箱へ移動した後の制御（ゴミ箱にある記事の編集案・反映、保持期間の通知、復元）を調べた結果、ゴミ箱の機能はあまり使う予定がなく、これから制御を組み込むには大がかりなため、BlogOS 側のゴミ箱の機能をなくした（利用者の判断）。
* 記事の詳細の「ゴミ箱へ移動する」のリンクと、ゴミ箱へ移動の確認の画面をなくした。記事の削除は、「完全に削除する」（確認の画面でスラッグの入力とチェック）だけ。
* 確認の画面は、完全削除だけの画面にし、名前からゴミ箱を外した（`articles/delete`・`ArticleDeleteController`・ルート `articles.delete.confirm`／`articles.delete.destroy`。URL は `/articles/{type}/{id}/delete`。前の `/trash` は開けない）。送る値の `force` もなくし、常に `force=true` で送る。
* 反映の処理（`ArticlePushService::trash` → `delete`）と、反映の操作の種類 `trash`（`PushOperationType::Trash`）をなくした。本番の DB に `trash` の反映の記録はなかった（2026-11-27 に読むだけで確かめた：作成227件・更新52件だけ）。
* ポップアップのゴミ箱へ移動のモード（D-123-01）をなくし、削除のモードのアイコンを、×のない元のごみ箱に戻した（`ModalMode`・`partials/modal-title`・CSS・`layouts/header` を D-123-01 の前に戻した）。
* 残すもの：WordPress の管理画面からはゴミ箱へ移動できるため、同期でゴミ箱を含むステータスを取得し、ゴミ箱への移動をステータスの変更として受け取る処理（D-04-06・D-09-01）、ステータスの日本語「ゴミ箱内」、記事の一覧のステータスの絞り込みは残す。ゴミ箱にある記事も、BlogOS から完全削除できる。
* 作業中の編集案がある記事は完全削除できない、という制限（WORDPRESS_API 22章）は、今は変えない。
* 決まりは REQUIREMENTS 7-5・WORDPRESS_API 22章・DATABASE 10-4（`operation`）・13-3・BLOGOS_UI 4-2・4-4・4-5。
* テスト：tests/Feature/Articles/ArticleScreensTest.php（記事の詳細にゴミ箱へ移動のリンクがない・確認の画面は完全削除だけ・前の URL は開けない・常に完全削除になる）、tests/Feature/Push/ArticlePushServiceTest.php（常に `force=true` の完全削除）、tests/Feature/ModalModeTest.php（ゴミ箱へ移動のモードがない・削除のアイコンに×がない）、tests/Feature/ButtonIconTest.php。

### 項目125：記事の削除のポップアップと、残った編集案（全画面の見直し。2026-11-27）

**D-125-01 記事の完全削除の確認を、共通の削除のポップアップにする（共通のルール）** 記事の詳細の「完全に削除する」を、共通の削除のポップアップにした確認画面（mock-article-delete）の内容で決めた（利用者の判断）。
* 記事の詳細の赤字のリンク「完全に削除する」を、ボタン「削除」にした（押すとポップアップが開く。見た目は削除のボタン（BLOGOS_UI 4-5）。開くだけのため、ボタンのアイコンは付けない）。置き場所は今のリンクと同じ（「編集」パネル）。パネルの右端にアイコンで置く形（mock-term-modal）は、どのパネルに出すかを検討するため保留。
* ポップアップ（`partials/delete-modal`）：削除のモード（題名の左はごみ箱のアイコン。D-124-01 で元に戻したもの）。題名は「種類 #ID」（例：「投稿 #945」）で、ID は WordPress ID（記事の詳細にも出ている値で、消すのは WordPress の記事のため）。対象は2列の表（項目と値）で、行は開く元が決める（投稿は「カテゴリ」「タイトル」、固定ページは「タイトル」。カテゴリは「親カテゴリ名 -> 子カテゴリ名」。`Category::pathName()`）。送るボタンは「削除」（WordPress のアイコン）と「キャンセル」。
* 確認のための入力を、スラッグから WordPress ID に変えた（本番に、スラッグが空の下書きが25件あり、スラッグの入力では削除できなかったため。2026-11-26 に読むだけで確かめた）。「内容を確認しました」が入っていないとき、または入力が ID と違うときは、送るボタンを押せない（`layouts/header` の JavaScript）。サーバーでも確かめる。
* はじかれたとき（ID が違う・開いた後に WordPress 側で記事が変わった、など）は、記事の詳細に戻り、画面の上にエラーを出す。
* 確認の画面（`articles/delete`・ルート `articles.delete.confirm`・コントローラーの `confirm`）をなくした。送る先は `POST /articles/{type}/{id}/delete`（ルート `articles.delete`）。
* 共通のポップアップをカテゴリ・タグ・メディアの削除にも使うかは、カテゴリの画面の案（mock-term-modal）を進めるときに改めて確かめる。
* 決まりは BLOGOS_UI 4-6・WORDPRESS_API 22章・REQUIREMENTS 7-5。

**D-125-02 作業中の編集案があっても記事を削除でき、残った編集案は自動で破棄にする** これまでは、作業中・確認待ちの編集案がある記事は削除できなかった（WORDPRESS_API 22章。理由は書かれていなかった）。WordPress 上で記事を消すこと自体に問題はなく、困るのは消えた記事に編集案を作る・反映するときのため、編集案があっても削除できるようにした（利用者の判断）。
* 削除の制限（画面でボタンを出さない・サーバーではじく）をなくした。ポップアップには「作業中の編集案（#…）は、削除すると自動で破棄になります。」と出す。
* 削除が完了したら、その記事の作業中・確認待ちの編集案を、全て破棄にする（`PushOperationRunner::complete`。反映の直後と、結果が分からなかったときの回復の、どちらで完了しても同じ）。履歴は、反映の記録に結び付けて残す（変更元は System）。破棄した編集案の競合（sync_issues）は、解決済みにする。
* 完全に削除された記事には、これまでどおり編集案を作れない。
* 決まりは WORDPRESS_API 22章・REQUIREMENTS 7-5。
* テスト：tests/Feature/Articles/ArticleScreensTest.php（ポップアップの題名・表・ID の入力・注意、確認の画面がない、ID が違うと戻る、編集案があっても削除でき破棄になる）、tests/Feature/Push/ArticlePushServiceTest.php（削除で編集案が破棄になり、反映の記録に結び付いた履歴が残る）、tests/Feature/ButtonIconTest.php、tests/Feature/DeleteButtonStyleTest.php。

### 項目126：「詳細」パネルと、削除のごみ箱のアイコン（全画面の見直し。2026-11-27）

**D-126-01 詳細の画面の基本の情報は「詳細」パネルに入れ、消す操作はその題名の行の右端のごみ箱のアイコンにする（共通のルール。今は記事の詳細だけ）** D-125-01 で保留にした、パネルの右端にアイコンで置く形（カテゴリの画面の案。mock-term-modal）を、記事の詳細に入れた（利用者の判断）。
* 記事の詳細のページの一番上にあった表（種類・ステータス・スラッグ・公開日・更新日・カテゴリ・タグ・本文の文字数・メタディスクリプション）を、題名「詳細」のパネルに入れた。表の中身は変えていない。
* 「編集」パネルの「削除」のボタン（D-125-01）をなくし、「詳細」パネルの題名の行の右端の、ごみ箱のアイコンにした。押すと、これまでと同じ共通の削除のポップアップ（`partials/delete-modal`）が開く。WordPress 側で削除済みの記事には、アイコンを出さない。
* 題名の行は `partials/panel-title`（題名 `$title`、開く削除のポップアップ `$deleteModal`）。アイコンの形は、右のパネルの再読み込みのアイコンと同じ（`btn-secondary`）。色は D-126-02。マウスを乗せると「削除」のツールチップを出す。
* 「詳細」パネル＋ごみ箱のアイコンは共通のルールとするが、ほかの詳細の画面は作りが画面ごとに違うため、1つずつ確かめながら入れる。編集（鉛筆）のアイコンを並べるかも、そのときに決める。
* 決まりは BLOGOS_UI 2-5・4-6。
* テスト：tests/Feature/Articles/ArticleScreensTest.php（「詳細」パネルの中に表があり、題名の行の右端にごみ箱のアイコンがある・「編集」パネルの「削除」のボタンがない・削除した記事にはアイコンを出さない）。

**D-126-02 パネルの右端の削除のアイコンは、赤の枠と赤のアイコンにする** 最初は、赤枠の `btn-danger` をなくした（D-122-01）ことに合わせて青（補助の操作と同じ）にしたが、カテゴリの画面の案（mock-term-modal）のとおり赤にした（利用者の指示）。
* `btn-danger` は戻さず、パネルの右端のアイコンだけのクラス `panel-icon-delete` で、前の `btn-danger` と同じ色（赤い線と赤いアイコン。マウスを乗せると赤く光る）にした（ironman の `components/form.css`。blank では何もしない）。
* 削除の送るボタン（ポップアップの「削除」など）は、これまでどおり主な操作と同じ見た目（D-122-01・D-122-02）。パネルの右端のアイコンは、押してもポップアップを開くだけで何も変えないため、送るボタンとは分けて、目立つ赤にする。
* 決まりは BLOGOS_UI 2-5。
* テスト：tests/Feature/Articles/ArticleScreensTest.php（アイコンに `panel-icon-delete` が付いている）。

### 項目127：ポップアップの削除のモードのアイコンの色（全画面の見直し。2026-11-27）

**D-127-01 ポップアップの削除のモードの、題名の左のアイコン（ごみ箱）を赤にする（共通のルール）** パネルの右端の削除のアイコンを赤にした（D-126-02）のに合わせ、ポップアップの削除のモードの題名の左のアイコンも、赤い線と赤いアイコンにした（利用者の指示）。
* ironman の `components/header.css` で、`[data-modal-mode="delete"]` のときだけ、アイコンの色・枠の線・背景を赤にした（色は `panel-icon-delete` と同じ）。ほかのモード（新規・編集・切替・情報）は、これまでどおり青。blank では何もしない。
* 開くときにモードを削除に変えたポップアップ（`data-modal-mode` の書き換え）も、同じく赤になる。
* 送るボタン「削除」の見た目は変えない（主な操作と同じ。D-122-01・D-120-01）。
* 決まりは BLOGOS_UI 4-2。
* テスト：tests/Feature/ModalModeTest.php（削除のモードのアイコンの CSS が赤）。

### 項目128：カテゴリ・タグ・メディアの画面の「詳細」パネルと、編集・削除のポップアップ（全画面の見直し。2026-11-27）

確認画面（mock-term-modal）のとおりに、カテゴリの画面（カテゴリ・タグ・メディアで共通の `terms/edit`）を直した（利用者の判断）。確認画面の「決めるときに考えたい点」は、A：決定済み（D-120-01）、B〜E：下のとおり、F（タグ・メディアの編集の画面がどこから開けるか）：この対応の後に確かめる。

**D-128-01 「詳細」パネルの題名の行の右端に、編集（鉛筆）のアイコンを、削除（ごみ箱）のアイコンの左に置く（共通のルール）**（B）
* カテゴリ・タグ・メディアの画面の「情報を更新する」パネル（入力欄）を、「詳細」パネル（項目名と値の表）にした。カテゴリは親カテゴリ（「親 -> 子」の形）・名前・スラッグ（ページの URL のリンクを添える）・説明、タグは名前・スラッグ・説明、メディアはタイトル・代替テキスト・キャプション・説明。値が空なら「（なし）」。
* 題名の行の右端に、鉛筆（編集。青）と、その右にごみ箱（削除。赤。D-126-02）。`partials/panel-title` に `$editModal` を足した。WordPress 側で削除済みなら、アイコンもポップアップも出さない（「詳細」パネルは出す）。
* 鉛筆を左・ごみ箱を右に置くことは、共通のルールにする。押したときに何を開くかは保留：基本はポップアップで編集する形でそろえるが、項目が多く、ポップアップより画面の方がよいものがあるかもしれないため、画面ごとに決める。カテゴリ・タグ・メディアは、編集のポップアップを開く。
* 編集のポップアップ：題名は種類（「カテゴリ」など。編集のモード）。カテゴリは親カテゴリ・名前とスラッグ（左右に半分ずつ）・説明の順。送るボタンは、ポップアップの決まりのとおり「更新」（C。WordPress のアイコン付き）と「キャンセル」。
* 「完全に削除する」パネルは、なくした（D-128-04）。

**D-128-02 編集のポップアップは、確かめる部品が揃うまで「更新」を押せないようにし、送るときのブラウザの確認はなくす（共通のルール）**（D）
* スラッグを変えると URL が変わる、の警告と確認のチェック（D-53）は、スラッグの入力が今の値から変わったときだけ出す（元の値に戻すと消える。大文字と小文字・前後の空白の違いは、変わっていないとみなす）。新規のモード（今の値がない）では、スラッグを入れても出さない（今は、カテゴリなどの新規の入口はないが、同じポップアップを新規でも使う想定のため）。
* 「変更した項目をWordPressへ反映することを承認します」が入っていないとき、またはスラッグの確認のチェックが出ていて入っていないときは、「更新」を押せない。サーバーでも、これまでどおり確かめる。
* 送るときのブラウザの確認（「本当に変更して、WordPress へ反映しますか？」）と、チェックがないときのブラウザの知らせは、なくした。ポップアップの上で確かめたうえに、ブラウザでも確かめるのは二重の確認になるため。
* 決まりは BLOGOS_UI 4-7。

**D-128-03 編集のポップアップの誤りは、ポップアップを開いたままにして中に出す（共通のルール）**（E）
* ブログの登録のポップアップと同じ形：送るときに `_form`（`term-edit`）を付け、誤り（入力の誤り・スラッグの確認なし・反映できなかった、など）で戻ったら、`data-modal-autoopen` でポップアップを開いたままにし、ポップアップの中に誤りを出す。入力した値は残す。画面の上には同じ誤りを出さない。
* 削除のポップアップの誤り（ID が違う、など）は、記事の削除と同じく、画面の上に出す（D-125-01）。
* 決まりは BLOGOS_UI 4-7。

**D-128-04 カテゴリ・タグ・メディアの完全削除も、共通の削除のポップアップにする**
* 記事の削除と同じ `partials/delete-modal`。題名は「カテゴリ #WordPress ID」（タグ・メディアも同じ形）。表は、カテゴリは親カテゴリ・名前・スラッグ、タグは名前・スラッグ、メディアはタイトル。説明（赤字）の下に、関連している投稿の件数（カテゴリは、WordPress が投稿のカテゴリを付け替えること）を出す。
* 確認のための入力を、名前から WordPress ID に変えた（記事と同じ。前後の空白は無視）。チェックと ID が揃うまで「削除」を押せない。サーバーは `confirm_id` を確かめ、違えば画面に戻り、画面の上にエラーを出す。
* 決まりは BLOGOS_UI 4-6・WORDPRESS_API 22章。
* テスト：tests/Feature/Push/CategoryListTest.php（「詳細」パネルと鉛筆・ごみ箱のアイコン、編集のポップアップ（スラッグの警告は初めは隠す・押せる条件・ブラウザの確認がない）、削除のポップアップ（題名・表・ID）、ID が違うと戻る・合えば消す、削除済みはアイコンなし、誤りで戻るとポップアップを開いたまま）、tests/Feature/Push/TermPushServiceTest.php（名前の入力では消せない）、tests/Feature/ButtonIconTest.php、tests/Feature/DeleteButtonStyleTest.php。

### 項目129：WordPress の DB のテーブルの画面の上のリンクと、DB の注意（全画面の見直し。2026-11-27）

項目128 の F（タグ・メディアの編集の画面がどこから開けるか）を確かめるため、DB確認の画面（`/database/...`）を全て並べた確認画面（`mock-db-screens`）を作った。その中の WordPress の DB のテーブルの画面について、利用者が次のことを確かめ、上の部分の直しを決めた（利用者の判断）。

* F の結果：タグ・メディアには一覧の画面がなく、「取り込んだWordPressのデータ」の1件の画面（`/database/wordpress/{tags|media}/{id}`）の「情報の更新・削除（WordPressへ反映）」のリンクから開ける（本番も同じ）。同じデータを見る「BlogOS の DB のテーブル」の1件の画面（`/database/tables/...`）には、このリンクはない。DB確認の画面から編集の画面へのリンクは、投稿・固定ページ・カテゴリ・タグ・メディアの1件の5つの画面にある。DB確認の画面は確かめるための画面で、そこから直接編集する使い方は想定していないため、このリンクをどうするかは見直す（未決定）。確認画面 mock-term-modal は、BlogOS に入れ終えたため削除した。
* WordPress の DB のテーブルの画面の URL は、一覧が `/database/wordpress-db/{DB名}/{テーブル名}`、詳細が `/database/wordpress-db/{DB名}/{テーブル名}/{ID}` で、DB ごとに `/database/wordpress-db/{DB名}/` の下にまとまっている。本番の DB（`snnsk0115_wp2`）は35テーブルで、一覧35・詳細34画面（`wp_term_relationships` は主キーがないため詳細なし）。この URL の形には、BlogOS の DB のユーザーが見られる、BlogOS 以外の全ての DB が入る（WordPress かどうかは見ていない）が、DB ごとに URL が分かれるため問題にしない。

**D-129-01 WordPress の DB のテーブルの画面の上のリンクは「○○へ」にする**
* 一覧の画面：「XServer情報に戻る」を「XServer情報へ」にした。
* 詳細の画面：「一覧に戻る」を「（テーブルの日本語名）一覧へ」にした（例：「ユーザー一覧へ」。日本語名がなければテーブル名）。
* 今は WordPress の DB のテーブルの画面だけ。ほかの画面の「～に戻る」（BLOGOS_UI 2-2）は変えていない。

**D-129-02 詳細の画面の上のリンクは「 / 」でつなぐ**
* 「（テーブルの日本語名）一覧へ」と「BlogOS に取り込んだデータ：○○ #ID」（`wp_posts`・`wp_term_taxonomy`・`wp_users` で、BlogOS に同じデータがあるとき）を、「・」ではなく「 / 」でつなぐ（アコーディオンの題名のつなぎ方と同じ。D-114）。

**D-129-03 どの DB を見ているかは、上のリンクの下に黄色の注意で出す**
* 「DB：{DB名}（WordPress の DB。読むだけで、書き換えません）」を、上のリンクの行（灰色の文字）から外し、上のリンクと最初のパネルの間に、黄色の注意（`p.text-warn`。削除のポップアップの注意と同じ見た目）で出す。一覧・詳細の両方。
* 文は、WordPress でない DB でも「WordPress の DB」と出る（今の本番には WordPress の DB しかないため、変えていない）。
* 決まりは BLOGOS_UI 2-2。
* テスト：tests/Feature/WordPressDbTest.php（一覧は「XServer情報へ」だけ・詳細は「（日本語名）一覧へ / BlogOS（名前 #ID）」・両方とも黄色の注意）。

**D-129-04 詳細の画面の「BlogOS に取り込んだデータ」のリンクは「BlogOS（名前 #ID）」の形にする**
* 「BlogOS に取り込んだデータ：投稿者 #1」（種類の名前 #ID）を、DB確認の詳細の表のつながる先（例：「112（【Excel入門】列や行を… #112）」）と同じ形にそろえ、「BlogOS（管理人 #1）」のように、BlogOS のデータの名前（タイトル・名前など。`DatabaseTables::link` と同じ選び方）と ID を括弧の中のリンクで出す。
* 開く先は変えていない（BlogOS の DB のテーブルの1件の画面）。

**D-129-05 詳細の画面の投稿の状態（post_status）は「値 （日本語の名前）」で出す**（2026-11-28）
* `wp_posts` の詳細の「詳細」の表の `post_status` は、値（publish など）の横に、詳細の表のつながる先と同じ形の「（日本語の名前）」を出す（例：「inherit （親に従う）」）。つながる先がないため、リンクにはしない。
* 日本語の名前は、記事の画面と同じ `App\Support\PostStatus`（WordPress の名前。D-119-01）。知らない値は、値だけを出す。
* 今は投稿の状態だけ。一覧の画面の値は変えていない。
* テスト：tests/Feature/WordPressDbTest.php（「publish （公開済み）」）。

**D-129-06 列の説明（「?」）の中の投稿の状態の名前も、WordPress の名前にそろえる**（2026-11-28）
* D-129-05 で値の横に出した名前と、列の説明の中の名前が違っていた（trash：説明は「ゴミ箱」、値の横は「ゴミ箱内」）。D-119-01 の方針どおり、説明の方を WordPress の名前（`PostStatus`）にそろえた（利用者の判断）。
* 直したもの：WordPress の DB の `wp_posts` の `post_status` の説明（trash「ゴミ箱」→「ゴミ箱内」）、取り込んだWordPressのデータ（メディア）と WordPress API情報（メディア）の `status` の説明（inherit「添付先の投稿の状態に従う」→「親に従う（添付先の投稿の状態を使う）」）。
* コメントの承認の状態（`comment_approved` の trash「ゴミ箱」）は、投稿の状態ではないため変えていない。

### 項目130：DB確認の詳細の、外部キーの定義のない列のつながる先（全画面の見直し。2026-11-28）

「取り込んだWordPressのデータ」の23画面（`/database/wordpress/...`）と、同じ11テーブルを出す「BlogOS の DB のテーブル」の画面（`/database/tables/...`）を並べた確認画面（mock-db-overlap）で、2つは大きな違いはなく重なっているだけだが、細かな違いが多く、そろってもいないことが分かった。一度にはまとめず、1つずつそろえる（利用者の判断）。最初に、BlogOS の DB のテーブルの詳細で、「値 （名前 #ID）」が出ていない列をそろえた。

**D-130-01 DB確認の詳細で、ほかのテーブルの行を指す値は、外部キーの定義がなくても「値 （名前 #ID）」で出す（共通のルール）**
* BlogOS の DB のテーブルの詳細は、DB の外部キーの列だけに「（名前 #ID）」を出していた（D-80-04）。slug・WordPress の ID・JSON の一覧で指す列は、値だけだった（例：投稿の status「publish」。取り込んだWordPressのデータの詳細では「publish （公開済み #1）」）。
* 外部キーの定義のない列を `App\Support\DatabaseTables::LOGICAL_KEYS` に書き、外部キーと同じ形で出すようにした：投稿・固定ページ・メディア・カスタム投稿タイプの内容の status・type（投稿ステータス・投稿タイプの定義）、カスタムタクソノミーの項目の taxonomy、投稿タイプの定義の taxonomies・タクソノミーの定義の types（JSON）、編集案の wordpress_category_ids・wordpress_tag_ids（WordPress の ID の JSON）、記事の企画の material_ids・link_post_ids（JSON）、ブログ・WordPressのサイト設定の変更履歴の sync_run_id、sessions の user_id、AIの料金の変更の price_key と、AIの生成・AIの一括処理の model（AIの料金の price_key）。
* つながる先が blog_id を持つときは、元の行と同じブログの行を探す（slug・WordPress の ID はブログごとに決まるため）。値が一覧なら「・」でつなぐ。つながる先の行がなければ「値（記録にない）」でリンクなし（例：メディアの status「inherit」は、投稿ステータスの定義に行がないため「inherit（記録にない）」）。
* 変更履歴の変更前・変更後の値も、変わった項目がこれらの列なら、同じ形でつながる先を出す。
* 対象にしない列：WordPress 側の ID の列（wordpress_author_id など。同じ行に BlogOS の番号の列があり、そちらにつながる先を出している）、change_set_id（同じ変更のまとまりの印で、指す表がない）、定期実行の task_key・設定の key（表ではなく、コードの決まり）。
* 決まりは BLOGOS_UI 1-1。
* テスト：tests/Feature/DatabaseTablesTest.php（LOGICAL_KEYS の列とつながる先の列が DB にあり、外部キーと重ならない・投稿の status・type、JSON の一覧と「（記録にない）」、別のブログの同じ slug は使わない）。

**D-130-02 BlogOS の DB のテーブルの画面のパネルの中のリンクは、BlogOS の DB のテーブルの画面の中で移る**
* 取り込んだWordPressのデータの11テーブルの行へのリンク（詳細の「（名前 #ID）」・一覧の ID・変更履歴のつながる先）は、取り込んだWordPressのデータの画面（`/database/wordpress/…`）へ移っていた（`DatabaseTables::recordUrl`・`listUrl` が、11テーブルだけその画面を返していた。D-80-02 のころの、11テーブルはその画面で見る、という分け方）。確認画面 mock-db-overlap では、両方の画面のリンク先が同じ画面だったため、違いとして出ていなかった（利用者の指摘）。
* 取り込んだWordPressのデータの画面は、いずれ消し、BlogOS の DB のテーブルの画面だけにする想定のため、BlogOS の DB のテーブルの画面のパネルの中のリンクは、11テーブルの行も、BlogOS の DB のテーブルの画面（`/database/tables/…`）へ移るようにした（利用者の判断）。
* 変えていないもの：取り込んだWordPressのデータの画面（消す想定のため触らない。利用者の判断）、XServer情報の DB（BlogOS）のテーブルの一覧の11テーブルのリンク（パネルの中のリンクではないため。今も取り込んだWordPressのデータの一覧を開く）、11テーブルの一覧の上の「XServer情報に戻る」を出さないこと（D-97-03）。
* テスト：tests/Feature/DatabaseTablesTest.php（投稿の一覧・詳細・投稿ステータスの定義の詳細・投稿の変更履歴の詳細に、取り込んだWordPressのデータの画面へのリンクがない）。

### 項目131：XServer情報の DB（BlogOS）のテーブルの一覧のリンク（全画面の見直し。2026-11-28）

**D-131-01 XServer情報の「DB（BlogOS）」のテーブルの一覧の11テーブルも、BlogOS の DB のテーブルの一覧へつなぐ**
* D-130-02 では、パネルの中のリンクではないとして変えていなかったが、「DB（BlogOS）」のパネルの中の表のリンクのため、ほかのテーブルと同じく、BlogOS の DB のテーブルの一覧（`/database/tables/{テーブル}`）を開くようにした（利用者の判断）。名前と「うちWordPress側で削除済み」の件数は、これまでどおり出す。ブログを選んでいないときもリンクにする（ほかのテーブルと同じ）。
* 11テーブルの一覧も XServer情報から開くようになったため、ほかのテーブルと同じく「XServer情報に戻る」を出す（D-97-03。以前は、XServer情報から開かないとして出していなかった）。
* XServer情報の画面にも、取り込んだWordPressのデータの画面へのリンクはなくなった。BlogOS のほかの画面には、取り込んだWordPressのデータの画面へのリンクが残っている（記事の詳細の「DBの値と変更履歴」など。トップページの「管理」の「取り込んだWordPressのデータ（DB確認）」も、その入口）。どうするかは、取り込んだWordPressのデータの画面を消すときに決める。
* テスト：tests/Feature/DatabaseTablesTest.php（XServer情報から全てのテーブルの一覧へ行け、取り込んだWordPressのデータの画面へのリンクがない・投稿の一覧にも XServer情報へのリンク）、tests/Feature/ServerStatusTest.php。

**D-131-02 BlogOS の DB のテーブルの一覧の上のリンクも「XServer情報へ」にする**
* WordPress の DB のテーブルの一覧（D-129-01）とそろえ、BlogOS の DB のテーブルの一覧（`/database/tables/...`）の上のリンクを「XServer情報に戻る」から「XServer情報へ」にした（利用者の判断）。
* 決まりは BLOGOS_UI 2-2。
* テスト：tests/Feature/DatabaseTablesTest.php。

### 項目132：BlogOS の DB の画面の URL、並べてつなぐ記号、詳細の上のリンク（全画面の見直し。2026-11-28）

**D-132-01 BlogOS の DB のテーブルの画面の URL を /database/blogos-db/ にする（取り込んだ WordPress のデータの11テーブルも分けない）**
* WordPress の DB のテーブルの画面（`/database/wordpress-db/{DB名}/{テーブル名}`）とそろえ、`/database/tables/{テーブル名}`（一覧）・`/database/tables/{テーブル名}/{主キー}`（詳細）を、`/database/blogos-db/{テーブル名}`・`/database/blogos-db/{テーブル名}/{主キー}` にした（利用者の判断）。画面の中のリンクは、全て新しい URL になる（ルートの名前 `database.tables.*` から作るため）。古い URL は残していない（開くと「ページがない」）。ルートの名前は `database.tables.*` のまま。
* 取り込んだ WordPress のデータの11テーブルを、URL で分ける（`/database/blogos-db/wordpress/…` と `/database/blogos-db/blogos/…`）案もあったが、分けない案にした（利用者の判断）。理由：URL は「どの DB の、どのテーブルか」を表す（WordPress の DB と同じ考え方）、変更履歴・つなぐ表・同期の記録など、どちらとも言えないテーブルがあり、分け方を変えると URL が変わる、区別は画面とコード（`DatabaseTables::isWordPress`）でできる。BlogOS の DB は1つだけで、パソコンと本番で DB の名前が違うため、DB の名前は URL に入れない。

**D-132-02 リンクや値を並べてつなぐときは、全ての画面で「 / 」でつなぐ（共通のルール）**
* アコーディオンの題名（D-114-01）と WordPress の DB の詳細の上のリンク（D-129-02）は「 / 」、ほかの多くの画面は「・」と、混ざっていた（利用者の指摘）。全ての画面で「 / 」にそろえ、共通のルールにした（利用者の判断）。
* 直したもの：画面の上のリンクの行、表の値（モデル / 推論の深さ・件数など）、DB確認の詳細のつながる先（`DatabaseTables` と WordPress の DB の詳細）、絞り込みの欄の列の名前、絞り込みの「解除する」、件数・時間を並べた文、アクティビティログ・お知らせ・料金の読み取りの誤り・用語の反映の競合・タイトルの確かめなどの文の中で値を並べたところ（テンプレート 52 ファイルほか）。
* 変えていないもの：見出し・項目名・文章の中の言葉の「・」（例：「モデル・推論の深さ」）、AI への指示文（`PromptBuilder`・`VoiceService`・`TopicPlanningPromptValues`）、コマンドの出力、取り込んだWordPressのデータの画面（いずれ消すため）。
* 決まりは BLOGOS_UI 3-4。
* テスト：既存の画面のテスト 15 件の、表示の「・」を「 / 」に直した（ArticleScreensTest・DatabaseTablesTest・MaterialTest・PageSpeedTest・AiBatchTest・AiCreditTest・AiPriceTest・RevisionFindingsTest・ScheduledTaskTest・CategoryLaunchTest）。

**D-132-03 BlogOS の DB のテーブルの詳細の上のリンクを「（テーブルの日本語名）一覧へ」にする**
* WordPress の DB のテーブルの詳細（D-129-01）とそろえ、「一覧に戻る」を「（テーブルの日本語名）一覧へ」にした（例：「投稿一覧へ」。日本語名がなければテーブル名）（利用者の判断）。
* 決まりは BLOGOS_UI 2-2。
* テスト：tests/Feature/DatabaseTablesTest.php（URL が /database/blogos-db/…、投稿の詳細の上のリンクが「投稿一覧へ」）。

### 項目133：DB確認の画面の「?」の説明の、決まった値の書き方（全画面の見直し。2026-11-28）

**D-133-01 「?」の説明で決まった値を書くときは、「値：意味」で全ての値を挙げる（共通のルール）**
* 値の横に日本語の名前があるのは WordPress の DB の `post_status` などの一部の列だけで、ほかは「?」の説明の中にしか意味がなかった。説明の書き方も、「値：意味」で全て挙げるもの・一部だけ挙げて「など」とするもの・値だけを並べるもの（`ping_status` の「open／closed」）・0 と 1 の片方だけ書くものが混ざっていた（確認画面 mock-db-values。利用者の指摘）。全て「値：意味」で全ての値を挙げる形にそろえた（利用者の判断）。そろえれば、値の横に「（日本語の名前）」を出す形にもそろえられる（これから決める）。
* 直したもの（`App\Support\DatabaseColumns`・`WordPressColumns`・`WordPressDatabaseTables` の説明。52行）：
  * 「など」で省略していたものを全て挙げた：まとめて実行の目的、編集案の反映するときの状態、記事種類と集客記事の細分類（品質基準の値。parent_roadmap・child_roadmap・know・solve・compare・practice を足した）、投稿者の権限、公開の状態（trash・auto-draft・inherit を足した）、メディアの状態、投稿フォーマット、投稿タイプ、流入の経路（Google アナリティクスの標準のチャネルグループの全て。AI Assistant・Unassigned を含む）、お知らせの種類、同期の対象（settings を含む12）、WordPress の DB の投稿タイプ・分類・コメントの種類・リンクの開き方・SNS の画像の選び方・画像の置き場所・画像の大きさの種類。
  * 0 と 1 の片方だけだったものに、もう片方の意味を足した（Web 検索を使うか・評価を確定したか・選んでいるブログか・更新があるか、AIOSEO・EWWW Image Optimizer の列など）。
  * 値だけだった `ping_status` を「open：受け付ける、closed：受け付けない」にした。
  * 曜日を「0：日曜、1：月曜…6：土曜」と全て書き、音声の操作の方式（c・d・e）を1つずつ書いた（d の説明がなかった）。WordPress のサイト設定の `autoload` に、本番にある `auto` を足した。
* 値の決まりが WordPress やプラグインにあり、足すと値が増えるもの（投稿タイプ・分類・画像の大きさの種類）は、WordPress の標準の値と、本番にある値を全て挙げ、「プラグインを足すと、独自の種類が増える」などと書いた。本番の値は、本番の DB を読むだけで確かめた（2026-11-28）。
* 確認画面 mock-db-values で、166列全てが、本番にある値を全て「値：意味」で挙げていることを確かめた。
* 決まりは BLOGOS_UI 1-1。
* あわせて、最初の値の前が「（」か「、」でなかった3列（PageSpeed Insights の field_category・origin_category、収益記事へのリンクの status）の説明を、「（値：意味、…）」の形に直した（2026-11-28。D-133-02 で名前を読むため）。

**D-133-02 DB確認の画面の詳細で、決まった値は「値 （日本語の名前）」で出す（共通のルール）**
* 確認画面 mock-db-values の全ての列（BlogOS の DB 134列・WordPress の DB 32列）で、詳細の表の値の横に「（日本語の名前）」を出すようにした（利用者の判断。D-129-05 の post_status だけだったものを、全ての決まった値に広げた）。例：「closed （受け付けない）」「0 （しない）」「Organic Search （自然検索）」。リンクはない。
* 名前は、列の説明（「?」）に「値：意味」で書いた意味から読む（`App\Support\ValueLabels`）。説明と画面の名前を1か所で決めるため、名前の一覧を別に持たない。意味の中の括弧はそのまま出し、括弧の外の「。」より後ろ（補足）は出さない。値が JSON の一覧（投稿者の権限など）なら、1つずつの名前を「 / 」でつなぐ。説明にない値は、名前を出さない（値だけ）。
* つながる先のリンク（「（名前 #ID）」。D-80-04・D-130-01）がある列は、リンクを出し、名前は重ねない（例：BlogOS の DB の投稿の status は「publish （公開済み #1）」のまま）。
* BlogOS の DB の詳細の変更履歴でも、変更前・変更後の値は変わった項目の説明から、そのほかの列（変更の元など）は履歴の列の説明から、名前を出す。
* WordPress の DB の post_status の名前も、説明から読むようにした（「inherit （親に従う（リビジョン・メディア））」。以前は記事の画面の名前（PostStatus）で「親に従う」だった）。
* 変えていないもの：一覧の画面の値（詳細だけ）、取り込んだWordPressのデータの画面。
* 決まりは BLOGOS_UI 1-1。
* テスト：tests/Feature/DatabaseTablesTest.php（全ての説明で、読んだ名前に別の「値：」が混ざらない・読み方・投稿の詳細の「（受け付ける）」「（しない）」・status は名前を重ねない）、tests/Feature/WordPressDbTest.php（「post （投稿）」）。

### 項目134：BlogOS の DB のテーブルの詳細の変更履歴パネル（全画面の見直し。2026-11-29）

**D-134-01 取り込んだWordPressのデータの11テーブルの詳細にも、変更履歴パネルを出す**
* BlogOS の DB のテーブルの詳細（/database/blogos-db/{テーブル}/{ID}）で、変更履歴パネルは編集案・記事の管理情報・ブログ・WordPressのサイト設定の4つだけで、取り込んだWordPressのデータの11テーブル（投稿・固定ページ・メディア・カテゴリ・タグ・投稿者・カスタム投稿・カスタムタクソノミーのターム・投稿の状態・投稿タイプ・タクソノミー）は、関連パネルの「○○の変更履歴」の件数だけだった（取り込んだWordPressのデータの詳細にはパネルがある。確認画面 mock-db-overlap。利用者の指摘）。
* 11テーブルにも変更履歴パネルを出し、関連パネルから変更履歴の行をなくした（利用者の判断。`App\Support\DatabaseTables::HISTORIES` に足した）。パネルの中身は今の4つと同じ（日時 / 変更の元 / 項目 の行を押すと、その履歴の全ての項目を、変更履歴の詳細と同じく出す）。
* ログイン履歴（login_histories）は、変更の履歴ではなくログインの記録のため、対象にしていない（利用者の詳細の関連パネルに出す）。ログイン履歴の画面（/database/login-histories）は同じテーブルを別の URL で出しているため、同期履歴などのほかの URL の画面と合わせて、別に確かめる（利用者の判断）。
* 取り込んだWordPressのデータの画面（/database/wordpress/…）は、消す想定のため変えていない（利用者の判断）。

**D-134-02 変更履歴パネルの題名の行の右端に、DB のアイコンを置く**
* 押すと、そのレコードに絞った変更履歴一覧（/database/blogos-db/{履歴のテーブル}?column={元を指す列}&value={ID}。これまでの関連パネルの件数のリンクと同じ）を開く。変更履歴が0件でも出す。
* 形は円柱、ツールチップは「DB（変更履歴一覧）」（ほかの「～一覧」の形にそろえる）。置き場所は、「詳細」パネルの鉛筆・ごみ箱と同じ題名の行の右端（BLOGOS_UI 2-5）。枠も鉛筆と同じ（利用者の判断。確認画面 mock-history-panel）。
* 画面を開くリンクのため `<a>` で出す。テーマの枠はボタンにだけ付いていたため、`a.panel-icon-link` にもボタンと同じ見た目を付けた（`partials/panel-title` の `$dbUrl`・`$dbTitle`）。

**D-134-03 変更履歴のアコーディオンの題名の、変更の元を日本語の名前で出す**
* 「日時 / 変更の元 / 項目」の変更の元を、値（blogos_push など）ではなく日本語の名前（「BlogOS から反映した結果」など。「?」の説明の「値：意味」から読む。D-133-02 と同じ）で出す（利用者の判断）。説明にない値は、値のまま出す。開いた中の source の行は「値 （日本語の名前）」のまま。
* BlogOS の DB のテーブルの詳細だけ。取り込んだWordPressのデータの詳細は変えていない。
* 決まりは BLOGOS_UI 2-5。
* テスト：tests/Feature/DatabaseTablesTest.php（投稿の詳細の変更履歴パネル・DB のアイコンのリンクとツールチップ・全ての項目・関連に変更履歴の行がない・アイコンで開く一覧の絞り込み、ブログの詳細の変更の元の名前）。

### 項目135：DB確認の画面の見出しのアイコン（全画面の見直し。2026-11-29）

**D-135-01 BlogOS の DB・WordPress の DB のテーブルの画面の見出しの左に、どちらの DB の画面かのアイコンを置く**
* 2つの画面は同じ形のため、どちらの DB の画面かは、テーブルの名前（wp_ で始まるか）くらいでしかひと目で分からなかった（利用者の指摘）。
* BlogOS の DB のテーブルの画面（/database/blogos-db/…）の一覧・詳細の見出しの左にアークリアクター、WordPress の DB のテーブルの画面（/database/wordpress-db/…）の一覧・詳細の見出しの左に WordPress のアイコンを置く（利用者の判断。確認画面 mock-db-title-icons）。形は、送るボタンの名前の左のアイコン（D-121-01）と同じ。
* 色は見出しの文字の色、大きさは見出しの文字の 1.1 倍（まずは確認画面の通り）。マウスを乗せても、ツールチップは出さない（利用者の判断）。
* 付けるのは、この2つの URL の中の全ての一覧と詳細だけ。ほかの DB確認の画面（取り込んだWordPressのデータ・ログイン履歴・同期履歴など）には付けない（利用者の判断）。
* 部品は partials/db-title-icon。決まりは BLOGOS_UI 2-3。
* テスト：tests/Feature/DatabaseTablesTest.php（同期の記録の一覧・詳細）、tests/Feature/WordPressDbTest.php（wp_posts の一覧・詳細）。

### 項目136：/database/ の中の、テーブルの画面でない画面の置き場所（全画面の見直し。2026-11-29）

**D-136-01 URL は処理ごとの場所にまとめ、/database/ の中は DB のテーブルの画面だけにする**
* 全画面の URL を一覧にすると（確認画面 mock-all-screens）、置き場所と名前の付け方がそろっていなかった（例：履歴の画面が /database/ の中と外に分かれ、/database/blog-list・/database/blog-detail/{id} だけが「-list」「-detail」を付けていた）。少しずつ直す。まずは、/database/ の作業に影響があるところから（利用者の判断）。
* 移した画面（利用者の判断）：
  * ログイン履歴：/database/login-histories → /login/histories（ログインの処理）
  * ブログ一覧・ブログの詳細・ブログ情報の同期履歴：/database/blog-list・/database/blog-detail/{id}・/database/blog-history-list → /blogs・/blogs/{id}・/blogs/histories（ブログの処理。ブログの登録・認証情報の /blogs と同じ場所。/blog ではなく /blogs）
  * WordPressとの同期履歴：/database/sync-runs → /wordpress/sync-runs（WordPress の処理）
  * 取り込んだWordPressのデータ：/database/wordpress/… → /wordpress/records/…（WordPress の処理。最後は消す予定だが、まだ調整中のため、消さずに移す。/wordpress/{table} の形は /wordpress/sync-runs とぶつかるため、間に records を入れた）
* URL を変えても、プログラムのフォルダは変わらない（Laravel の URL はルートの定義で決まる）。プログラムを見ても整理された状態にするため、URL に合わせて、Controller（Database → Auth・Blogs・WordPress）・View（database → auth・blogs・wordpress）のフォルダと、ルートの名前（例：database.sync-runs.index → wordpress.sync-runs.index、database-blog-list → blogs.index）も移した（利用者の判断）。
* /database/ の中は、BlogOS の DB のテーブルの画面（/database/blogos-db/…）と WordPress の DB のテーブルの画面（/database/wordpress-db/…）だけになった。
* 画面の見た目・中身は変えていない。古い URL は残していない（ブックマークなどは開けなくなる）。
* 決まりは BLOGOS_UI 2-6、DEVELOPMENT_RULES 5-2。
* テスト：全てのテスト（ルートの名前・URL を使うテストを、新しいものにした）。

### 項目137：/database/ の中の画面のプログラムの名前（全画面の見直し。2026-11-29）

**D-137-01 BlogOS の DB のテーブルの画面の、プログラム・画面の部品・ルートの名前・テストを、URL と WordPress の DB の画面にそろえる**
* D-136 で、/database/ の中は BlogOS の DB と WordPress の DB のテーブルの画面だけになった。/database/ も同じ形で整理されているか確かめた（利用者の指示）。
* WordPress の DB の画面は、URL（/database/wordpress-db/…）・プログラム（WordPressDbController）・画面の部品（views/database/wordpress-db）・ルートの名前（database.wordpress-db.*）・テスト（WordPressDbTest）がそろっていた。
* BlogOS の DB の画面は、URL だけを /database/blogos-db/… にしていて（D-132-01。そのときはルートの名前を database.tables.* のままにした）、プログラムは TableRecordController、画面の部品は views/database/tables、ルートの名前は database.tables.*、テストは DatabaseTablesTest だった。WordPress の DB の画面にそろえて、BlogOsDbController・views/database/blogos-db・database.blogos-db.*・BlogOsDbTest にした。
* URL と画面は変えていない。テーブルの説明などの共通の部品（App\Support\DatabaseTables・DatabaseColumns・WordPressDatabaseTables）は、名前のまま（画面ではなく、DB のテーブルの扱いの部品のため）。
* 決まりは DEVELOPMENT_RULES 5-2。
* テスト：全てのテスト。

### 項目138：BlogOS の DB の詳細の、WordPress 側の値のリンク（全画面の見直し。2026-11-29）

**D-138-01 WordPress 側の値（WordPress の ID）は、WordPress の DB の画面のその行へのリンクにする**
* BlogOS の DB の詳細で、wordpress_author_id・wordpress_featured_media_id などの WordPress 側の値は、リンクになっていなかった（BlogOS 側の同じものは、対になる author_id・featured_media_id のリンクで開ける。利用者の指摘）。
* WordPress 側と紐づけるための値のため、押すと WordPress 側のデータ（WordPress の DB の画面。/database/wordpress-db/…）を開くのが、値と動きとして正しい（利用者の判断。BlogOS の行へのリンクにする案・何もしない案もあった）。
* 対象（BlogOS の DB の全ての列から、WordPress 側の値を持つ列を全て調べた。日時の列と、BlogOS の反映記録の番号 wordpress_push_operation_id は除く）：
  * 投稿・固定ページ・メディア・カスタム投稿の wordpress_id、wordpress_featured_media_id、wordpress_parent_id（固定ページ・カスタム投稿）、wordpress_post_id（メディアの添付先）→ WordPress の posts の行
  * 投稿者の wordpress_id、wordpress_author_id → WordPress の users の行
  * カテゴリ・タグ・カスタムタクソノミーの項目の wordpress_id、wordpress_parent_id（カテゴリ・カスタムタクソノミーの項目）→ WordPress の terms の行（term_id。WordPress の API のカテゴリ・タグの ID と同じ）
  * 編集案の wordpress_category_ids・wordpress_tag_ids（ID の一覧）→ WordPress の terms の行。これまでは BlogOS のカテゴリ・タグへのリンクだった（D-130-01）が、WordPress 側の値のため、WordPress の DB へ移した。wordpress_featured_media_id・wordpress_parent_id も同じ
  * 記事のメディアの wordpress_media_id → WordPress の posts の行
  * 反映記録の wordpress_id、同期の問題の resource_key（ID のとき）→ 行の resource_type（対象の種類）で決める（投稿・固定ページ・メディアは posts、カテゴリ・タグは terms、投稿者は users）。スラッグなど ID でない値は、リンクにしない
* 形は、ほかのつながる先と同じ「値 （名前 #ID）」（例：「5 （管理人 #5）」。名前は WordPress の DB の行の題名・名前など）。行がなければ「値（記録にない）」でリンクなし。値が 0（なし）のときは出さない。
* WordPress の DB は、行の blog_id のブログの DB（見える DB のうち、options の home がブログの URL と同じもの。WordPressDatabaseTables::schemaForBlog）。見えないとき（このパソコンなど）は、値だけを出す。
* 変更履歴の変更前・変更後の値も、変わった項目が WordPress 側の値なら、同じリンクを出す。
* 列は App\Support\DatabaseTables::WORDPRESS_KEYS に書く。決まりは BLOGOS_UI 1-1。

**D-138-02 BlogOS の DB の画面のパネルの中のリンクは、/database/ の中で移る（D-130-02 を広げる）**
* D-130-02 では、BlogOS の DB のテーブルの画面の中で移る、としていた。D-138-01 で WordPress の DB の画面へ移るため、/database/ の中（BlogOS の DB と WordPress の DB のテーブルの画面）で移る、に広げた（利用者の判断。D-136・D-137 で、/database/ の中はこの2つの画面だけになった）。
* 取り込んだWordPressのデータの画面（/wordpress/records/…）などの、/database/ の外へは移らない。
* テスト：tests/Feature/BlogOsDbTest.php（一時的な WordPress の DB を作り、投稿の詳細の3つのリンク・編集案のカテゴリの一覧・反映記録と同期の問題の種類ごとの行き先・行がないもの・0・WordPress の DB が見えないブログ）。

### 項目139：一覧表の列の並び（全画面の見直し。2026-11-29）

**D-139-01 一覧表は、左端に「ID」「名前」、右端に「作成日」「更新日」「同期日」の順に並べる（共通のルール）**
* 一覧表の列の並びが、画面によってばらばらだった（例：DB確認の一覧は DB の列の順のため、作成日・更新日・同期日が途中に出て、名前が後ろにある。教材の画面は「種類」の後に「名前」、ブログ情報の同期履歴は「変更日時」が左端。利用者の指摘）。
* 全画面の一覧表（見出しのある表）を、描いた画面から全て拾って調べた（442 個の表。確認画面 list-columns）。
* 意味が同じなら、見出しの言葉が違っても同じに扱う（利用者の判断）：名前には、タイトル（title・タイトル・名前・タイトル・title_raw）も含める。slug・ユーザー名は含めない。更新日には、変更日時（changed_at）と、WordPress 側の更新日時（wordpress_modified など）も含める。同期日には、fetched_at（Google・PageSpeed などから取得した日時）も含める。WordPress 側の作成日時（wordpress_date など）は、聞いていないため含めていない。
* 直したもの：
  * DB の列の名前で並べる一覧（BlogOS の DB のテーブルの一覧、WordPress の DB のテーブルの一覧、取り込んだWordPressのデータの一覧）：共通の部品 App\Support\ListColumns で並べる（DatabaseTables::listColumns・WordPressDatabaseTables::listColumns・WordPressRecordController）。
  * 画面ごとに見出しを書く一覧：ブログ情報の同期履歴（2つの表。変更日時を右端へ）、記事の詳細の管理情報の変更履歴（日時を右端へ）、XServer情報のバックアップ（作った日時を右端へ）、教材一覧・検知した教材・教材の案（名前を種類の前へ）、WordPress API情報の一覧とサイト内検索（名前・タイトルを ID の次へ。ApiInspectionService::COLUMNS）。
* 選ぶためのチェックボックスの列と、操作のリンクだけの列は、今の位置のまま（チェックボックスは左端、操作は右端）。
* 決まりは BLOGOS_UI 3-7。
* テスト：tests/Unit/ListColumnsTest.php（並べ方）と、全てのテスト。

### 項目140：DB確認の詳細の、URL 用の文字の値の読める形（全画面の見直し。2026-11-29）

**D-140-01 URL 用の文字（%E3… の形）で入っている値は、詳細の値の下に「（読める形：…）」を出す**
* 投稿の slug は、取り込んだWordPressのデータの詳細（/wordpress/records/posts/{id}）には「（読める形：…）」があり、BlogOS の DB の詳細（/database/blogos-db/posts/{id}）にはなかった（確認画面 mock-db-overlap。利用者の指摘）。BlogOS の DB の詳細にも出す（利用者の判断）。
* slug のほかにも、URL 用の文字で入っている値を、全ての列から調べた（このパソコンと本番の DB を読むだけで調べた。2026-11-29）：
  * BlogOS の DB：投稿・メディア・タグの slug、メディア・タグの link（URL）、GA4 の外へのクリックの link_url（URL の中の URL）。編集案の slug（このパソコンの古い記録。本番は読める形で入っている）
  * WordPress の DB：投稿の post_name（スラッグ）・guid（URL）、項目（wp_terms）の slug
  * AI の入出力・本文などの長い文章の中にも出てくるが、文章の中の一部のため対象にしない
* 列を決めず、値で決める：値が URL 用の文字を含み、読める形に戻すと違う文字になるものに出す（これから列が増えても同じに出る）。戻すと文字が壊れるもの・300字より長い文章には出さない。
* 対象の画面：BlogOS の DB のテーブルの詳細、WordPress の DB のテーブルの詳細、取り込んだWordPressのデータの詳細（これまでは slug だけ）。変更履歴の値（変更前・変更後など）にも出す。
* 部品は App\Support\Slug::readable。決まりは BLOGOS_UI 1-1。
* テスト：tests/Unit/SlugTest.php（読める形にするもの・しないもの）、tests/Feature/BlogOsDbTest.php（投稿の詳細の slug・link）。

### 項目141：カテゴリのポップアップの親カテゴリの選択肢と、カテゴリ一覧の新規（全画面の見直し。2026-11-29）

**D-141-01 親カテゴリの選択肢は、カテゴリの一覧と同じ親子の順に出す**
* カテゴリのポップアップの親カテゴリの選択肢が、親・子に関係なく名前の順に並んでいた（利用者の指摘）。カテゴリの一覧と同じく、親 → 子の順に並べ、子は字下げと「└」で出すようにした（利用者の判断）。
* 編集のときは、自分と、自分の子・孫を選択肢から除く（親子が輪にならないように。これまでは自分だけを除いていた）。
* 選択肢は App\Services\Terms\CategoryTreeService::parentOptions（一覧と同じ tree の並び）。使わなくなった TermRepository::parentCandidates は消した。部品は terms/partials/parent-options。決まりは BLOGOS_UI 4-1。

**D-141-02 カテゴリ一覧の表を「一覧」のパネルに入れ、題名の行の右端の新規（＋）のアイコンで、カテゴリのポップアップを新規のモードで開く**
* カテゴリ一覧（/categories）の表がパネルで囲われていなかった。「一覧」のパネルに入れ、題名の行の右端に新規（＋）のアイコンを置いた（利用者の判断）。共通の部品 partials/panel-title に $createModal を足した（編集・削除のアイコンと同じ枠。BLOGOS_UI 2-5）。
* 押すと、カテゴリのポップアップを新規のモードで開く（題名の左に＋、送るボタン「登録」に WordPress のアイコン。D-100・D-121）。項目は、編集のポップアップと同じ並び（親カテゴリ・名前・スラッグ・説明）。スラッグは空でもよい（WordPress が名前から決める）。
* 「このカテゴリをWordPressに作ることを承認します」を入れるまで「登録」は押せない（サーバーでも確かめる。人の承認なしに WordPress を変えない）。同じスラッグのカテゴリがあれば作らない。作れたら、そのカテゴリの画面へ移る。誤り・作れなかったときは、ポップアップを開いたままにして出す（D-128-03 と同じ）。
* WordPress に作る処理は、カテゴリの立ち上げと同じ TermPushService::createCategory（反映記録に残す）。説明も送れるようにし、スラッグを空にできるようにした（立ち上げの動きは変えていない）。送り先は POST /categories（categories.store）。
* 新しいカテゴリを記事の案と合わせて作るときは、これまでどおり「カテゴリの立ち上げ」から。
* テスト：tests/Feature/Push/CategoryListTest.php（親カテゴリの選択肢の並び・編集で自分と子を除く、一覧のパネルと新規のアイコン、承認なし・同じスラッグでは作らない、作ると WordPress に説明と親が送られ、そのカテゴリの画面へ移る）。

### 項目142：一覧のパネル（全画面の見直し。2026-11-29）

**D-142-01 一覧は、表示件数の行とページ送りと合わせて「一覧」のパネルに入れる**
* カテゴリ一覧と同じく、投稿一覧・固定ページ一覧・編集案一覧・WordPress反映履歴一覧・タイトル・メタディスクリプションの改善の候補・AIまとめて実行履歴一覧・AI実行履歴一覧・教材一覧・アフィリエイトのプログラム・カテゴリごとのアイキャッチ・記事の実績と次にやること・ブログ一覧の一覧がパネルで囲われていなかった（利用者の指摘）。12画面の一覧を、題名「一覧」のパネルに入れた（利用者の判断）。
* 今後のため、「一覧はパネルで囲む」を、ページ送り（3-1）・表示件数の行（3-2）と合わせて共通のルールにした（利用者の判断）。パネルの中に、題名の行・表示件数の行・一覧・ページ送りのリンクを置く。決まりは BLOGOS_UI 3-8。
* パネルの題名の行の右端のアイコンは、今回は出さない。出す画面と出さない画面があるため、アイコンのルールにするのは保留（利用者の判断。BLOGOS_UI 5章）。
* 上の12画面のほかに、パネルに入っていない一覧が8か所ある（管理情報の案の確認、編集案の画面の画像の一覧、リンクの切り替え、古い画像の置き換え、カテゴリの立ち上げの画面、既存の記事のリンクから教材を登録する、教材一覧の「カテゴリごとの、記事で紹介に使える教材の数」、XServer情報の「テーブルごとの件数と容量」）。利用者が確かめてから直す。
* テスト：tests/Feature/ListPanelTest.php（表示件数の行を出す一覧は、パネルの中にある。まだの8か所は、決めるまでの例外として名前を挙げる。12画面の一覧が「一覧」のパネルの中に出る）。

### 項目143：カテゴリの画面の整理（全画面の見直し。2026-11-29）

**D-143-01 カテゴリの詳細を、タグ・メディアの画面から切り分け、/categories/{id} にする**
* カテゴリ一覧は /categories、カテゴリの詳細は /terms/categories/{id}/edit で、管理の URL が合っていなかった。カテゴリとメディアでは出す項目が違うため、カテゴリは /categories の下でまとめて管理する（利用者の判断）。
* カテゴリの詳細を /categories/{id}（categories.show）にし、タグ・メディアと同じ画面（terms/edit）から切り分けた。プログラムは app/Http/Controllers/Categories/CategoryController（一覧・詳細・新規の登録。以前は Terms/CategoryController）、画面の部品は resources/views/categories/（index・show・partials/parent-options。以前は terms/categories・terms/partials/parent-options）。
* terms/edit（/terms/{type}/{id}/edit）は、タグ・メディアだけにした。以前の URL（/terms/categories/{id}/edit）は開けない（404）。
* 一覧と詳細のほかの、カテゴリの処理（更新・削除の送り先の terms.update・terms.destroy、カテゴリの立ち上げ など）は、利用者が別に検討する。今は、カテゴリの詳細の編集・削除のポップアップは、これまでどおり terms.update・terms.destroy へ送る。

**D-143-02 カテゴリの詳細の上のリンク「DBの値と変更履歴」をなくし、「詳細」パネルの DB のアイコンにする。上のリンクは「カテゴリ一覧へ」**
* 「DBの値と変更履歴」は取り込んだWordPressのデータの詳細を開いていた。これをなくし、「詳細」パネルの題名の行の右端（編集のアイコンの左）に DB のアイコンを置いて、BlogOS の DB のカテゴリ（categories）の詳細を開くようにした（利用者の判断。BLOGOS_UI 2-5）。
* 上のリンク「カテゴリの一覧に戻る」を「カテゴリ一覧へ」にした（利用者の判断。D-132-03 と同じ形）。

**D-143-03 カテゴリ一覧の上のリンク「DBの値と変更履歴」をなくし、「一覧」パネルの DB のアイコンにする。アイコンの並びは DB・新規・編集・削除**
* 「一覧」パネルの題名の行の右端（新規のアイコンの左）に DB のアイコンを置き、BlogOS の DB のカテゴリ（categories）の一覧を開くようにした（利用者の判断）。
* これに合わせて、partials/panel-title のアイコンの並びを、DB（円柱）・新規（＋）・編集（鉛筆）・削除（ごみ箱）にした（以前は新規が DB の左）。

**D-143-04 カテゴリ一覧の列を「名前」「スラッグ」「記事」にし、表の上の説明をなくす**
* 「説明」の列と「編集」のリンクの列をなくした（利用者の判断）。表の上の説明の文（名前・説明・スラッグ・親カテゴリは「編集」から変える、スラッグの影響、説明の使われ方）は全て消した（利用者の判断）。

**D-143-05 カテゴリ一覧の名前から、カテゴリの詳細を開く**
* 名前はカテゴリのページ（WordPress）を開いていた。以前の「編集」のリンクと同じく、カテゴリの詳細を開くようにした（利用者の判断）。カテゴリのページは、スラッグの下の URL から開ける（D-143-06）。

**D-143-06 カテゴリ一覧のスラッグは、カテゴリの詳細と同じ形（読める形と、その下にカテゴリのページの URL）で出す**
* 利用者の判断。URL は、どの画面でもリンクにして別のタブで開く（D-113）。
* テスト：tests/Feature/Push/CategoryListTest.php（一覧の列・名前のリンク・スラッグの URL・上のリンクと説明・DB のアイコンが新規の左、詳細の上のリンク・DB のアイコンが編集の左、以前の URL は 404）、tests/Feature/ButtonIconTest.php（編集の「更新」が categories/show と terms/edit に分かれて13個）。

### 項目144：カテゴリ詳細の DB のツールチップと、カテゴリの更新・削除の置き場所（全画面の見直し。2026-11-29）

**D-144-01 カテゴリ詳細の「詳細」パネルの DB のアイコンのツールチップは「DB（カテゴリ詳細）」**
* D-143-02 で「DB（カテゴリの詳細）」にしたものを、「DB（カテゴリ詳細）」にした（利用者の判断。一覧の「DB（カテゴリ一覧）」と同じ形）。

**D-144-02 カテゴリの更新・削除も /categories の下に切り分ける**
* D-143-01 では、カテゴリの詳細の編集・削除のポップアップを、タグ・メディアと同じ送り先（PUT・DELETE /terms/{type}/{id}。TermController）に残していた。これも /categories の下に切り分けた（利用者の判断）。
* 更新は PUT /categories/{id}（categories.update）、削除は DELETE /categories/{id}（categories.destroy）。どちらも Categories\CategoryController。処理の中身（承認・スラッグの変更の確認・競合の確認・WordPress ID の入力・反映記録）は変えていない。
* /terms/{type}/{id} の更新・削除は、タグ・メディアだけにした。以前の /terms/categories/{id} には送れない（404）。
* カテゴリの立ち上げ（/launches）と、カテゴリを使っているほかの画面（カテゴリごとのアイキャッチ・記事の企画・教材一覧・投稿一覧の絞り込み・取り込んだWordPressのデータ・DB確認の画面）は、今はそのまま（利用者の判断）。
* テスト：tests/Feature/Push/CategoryListTest.php（ツールチップ、更新・削除の URL、以前の URL は 404）、tests/Feature/Push/TermPushServiceTest.php（カテゴリの更新・削除を categories.update・categories.destroy で送る）。

### 項目145：カテゴリ一覧の親カテゴリの絞り込み・カテゴリ詳細の関連記事・カテゴリの立ち上げの親カテゴリの作成（全画面の見直し。2026-11-29）

**D-145-01 カテゴリ一覧に「条件」パネルを足し、親カテゴリで絞り込む。絞り込んだときは、一覧のパネルの一番上に「絞り込み条件」の表を出す**
* 指定した親カテゴリと、その子・孫だけを出す（利用者の判断）。初めて開いたときは指定なし（全てのカテゴリ）。URL は /categories?parent={カテゴリの ID}。
* 選択肢は、子カテゴリを持つカテゴリ（一覧と同じ親子の順。子は字下げと「└」）。子カテゴリを持たないカテゴリや、ない ID を指定したときは、指定なしと同じ。
* 絞り込んだときは、「一覧」パネルの一番上に「絞り込み条件」の文言と、項目名と値の2列の表（親カテゴリ / 親からたどった名前）を出す（利用者の判断。BLOGOS_UI 3-8）。

**D-145-02 カテゴリ詳細に「関連記事」パネルを足し、このカテゴリの記事の一覧を出す**
* カテゴリ一覧の「記事」の数の記事が、どれか分からなかった（利用者の指摘）。カテゴリ詳細の「詳細」パネルの下に「関連記事」パネルを置き、このカテゴリが付いた投稿の一覧を出す（利用者の判断）。
* 出す記事は、一覧の「記事」の数と同じ（このカテゴリが直接付いた投稿。子カテゴリの投稿は含めない。WordPress 側で削除されたものは除く）。並びは公開日の新しい順。
* 列は「タイトル」「ステータス」「記事種類」（利用者の判断）。タイトルは投稿一覧のタイトルと同じく記事の詳細へのリンク。ステータス（公開済み など）と記事種類（集客記事 など）は日本語で出す（名前は DB の列の説明から読む。D-133-01）。記事種類のない記事は「（未設定）」。
* 一覧の共通ルール（50件ずつのページ送り・表示件数の行・パネル。BLOGOS_UI 3-1・3-2・3-8）に従う。

**D-145-03 カテゴリの立ち上げの「新しい技術（親カテゴリ）を始める」をなくす**
* カテゴリ一覧の「一覧」パネルの新規のアイコンから、親カテゴリを作れるため（D-141-02。利用者の判断）。
* 使わなくなった送り先（POST /launches/parents。launches.parents.store・CategoryLaunchController::storeParent）も消した。
* テスト：tests/Feature/Push/CategoryListTest.php（親カテゴリの絞り込み・絞り込み条件の表、関連記事のパネル）、tests/Feature/Topics/CategoryLaunchPublishTest.php（「新しい技術（親カテゴリ）を始める」がない）、tests/Feature/ButtonIconTest.php（WordPress を変える送るボタンが12個）。

### 項目146：DB確認の一覧の絞り込み条件と、カテゴリ一覧の絞り込みを DB確認の一覧に引き継ぐこと（全画面の見直し。2026-11-29）

**D-146-01 カテゴリ一覧で絞り込んだときの DB のアイコンは、同じ絞り込みで DB確認の一覧を開く。DB確認の一覧にも「絞り込み条件」の表を出す**
* カテゴリ一覧で親カテゴリを絞り込んだ後に、「一覧」パネルの DB のアイコンから BlogOS の DB のカテゴリの一覧を開くと、絞り込みが効いていなかった（利用者の指摘）。絞り込みを引き継ぐようにした（利用者の判断）。
* BlogOS の DB の一覧に、指定した行と、その子・孫に絞る branch（?branch=主キー）を足した。使えるのは、同じテーブルの行を外部キーで指す列（categories の parent_id など。DatabaseTables::treeColumn）のあるテーブル。子・孫は、その列でたどる（DatabaseTables::branchIds。輪になっているときは止める）。ない行を指定したときや、その列のないテーブルでは使わない。
* /database/ の中の一覧（BlogOS の DB・WordPress の DB のテーブルの一覧）にも、カテゴリ一覧と同じ「絞り込み条件」の表を、一覧のパネルの一番上に出す（利用者の判断）。部品は partials/filter-conditions（カテゴリ一覧も同じ部品にした）。
* 表に出すもの：選択中のブログで絞ること（以前は「条件」パネルの「選択中のブログ（…）の行と、どのブログにも属さない行を出します。」の説明。表に移した。利用者の判断）、関連のパネルからの絞り込み（column=value。以前は「条件」パネルの「○○ が △△ の行」）、branch、文字での絞り込み。値がほかの行を指すときは「値 （名前 #ID）」（D-130 と同じ）。
* 関連のパネル・branch で絞り込んでいるときは、「条件」パネルに「絞り込みを解除する」のリンクを出す（以前の「解除する」）。ブログで絞らないテーブルの補足（「ブログの情報のテーブルのため…」「ブログの列（blog_id）を持たないテーブルのため…」）は、絞り込みではないため「条件」パネルに残した。

**D-146-02 DB確認の一覧のパネルの題名を「レコード」から「一覧」にそろえる**
* 利用者の判断（BLOGOS_UI 3-8）。「条件」パネルの題名も、共通の部品 partials/panel-title で出すようにした。
* /database/ の外の、取り込んだWordPressのデータの一覧（/wordpress/records/{table}）とWordPress API情報の画面は、まだ「レコード」のまま（今回の対象外）。
* テスト：tests/Feature/BlogOsDbTest.php（「一覧」パネル・絞り込み条件の表（ブログ・関連のパネルからの絞り込み・文字）、branch の絞り込み）、tests/Feature/WordPressDbTest.php（絞り込み条件の表）、tests/Feature/Push/CategoryListTest.php（絞り込んだときの DB のアイコンのリンク）、tests/Feature/ListPanelTest.php（DB確認の一覧も「一覧」のパネル）。

### 項目147：絞り込み条件の「解除」と、BlogOS の DB のカテゴリの一覧の並びと列（全画面の見直し。2026-11-29）

**D-147-01 「絞り込み条件」の表の3列目に「解除」ボタンを置き、条件ごとに外す。選択中のブログの項目名は blog_id**
* DB確認の一覧の「条件」パネルの「絞り込みを解除する」のリンク（全ての条件を外す）を、「絞り込み条件」の表の各条件の右（3列目）の「解除」ボタン（「絞り込む」と同じ見た目）にし、1つの条件ずつ外せるようにした（利用者の判断）。外すと、その条件だけを外した一覧を開く（ほかの条件は残し、ページは1ページ目に戻す）。共通の部品 partials/filter-conditions にしたため、カテゴリ一覧の「親カテゴリ」にも「解除」を出す。「解除」は何も変えない GET のため、取り消せない操作のボタンの見た目（D-122-01。主な操作と同じ）にはしない。
* 選択中のブログで絞ることは外せないため、「解除」を出さない。
* 選択中のブログで絞ることの項目名を「ブログ」から「blog_id」にし、値を「1（現役システムエンジニアの備忘録）の行と、どのブログにも属さない行」の形（ブログの ID（名前））にした（利用者の判断。ほかの条件と同じく、項目名は列名）。

**D-147-02 BlogOS の DB のカテゴリの一覧を、カテゴリ一覧（/categories）と同じ親子の順に並べる**
* 利用者の判断。親 → 子・孫の順で、兄弟は名前の順（カテゴリ一覧と同じく DB の名前の並び）。name の列を深さで字下げし、子には「└」を付ける（カテゴリ一覧と同じ形）。表示件数の行の括弧は「親子の順」。
* 並べるのは、決めたテーブル（DatabaseTables の TREE_ORDER。今は categories だけ）。親子の列を持つほかのテーブル（固定ページ・カスタムタームなど）は、これまでどおり主キーの降順。
* 親が一覧の中にない行（branch の一番上・親が別のブログの行など）は、上の階層として扱う。

**D-147-03 BlogOS の DB のカテゴリの一覧の列は id・name・slug・synced_at だけにする**
* 利用者の判断。ほかの列（blog_id・wordpress_id・parent_id など）は、詳細で見る。列を決めたテーブルは DatabaseTables の LIST_COLUMNS（今は categories だけ）。並びは一覧表の列の共通のルール（D-139-01）。
* テスト：tests/Feature/BlogOsDbTest.php（blog_id の条件、条件ごとの「解除」と残す条件、カテゴリの親子の順・字下げ・列）、tests/Feature/WordPressDbTest.php・tests/Feature/Push/CategoryListTest.php（「解除」）、tests/Feature/DeleteButtonStyleTest.php（絞り込みの「解除」は対象外）。

### 項目148：カテゴリ詳細の関連記事の折り返しと、DB確認のカテゴリ・カテゴリの変更履歴の一覧の絞り込みと列（全画面の見直し。2026-11-30）

**D-148-01 カテゴリ詳細の「関連記事」の表の「ステータス」「記事種類」は折り返さない**
* 利用者の判断。見出しと値のセルに `.cell-nowrap`（3-5 と同じ、折り返さないセル）を付ける。タイトルは、これまでどおり折り返す。

**D-148-02 カテゴリの変更履歴（category_histories）の一覧の列は id・category_id・source・field・changed_at。category_id はカテゴリの名前、source は日本語の名前で出す**
* 利用者の判断（依頼の「chaged_at」は列名の changed_at）。列を決めたテーブル（DatabaseTables の LIST_COLUMNS。D-147-03）に足した。
* category_id の値は、カテゴリの名前（BlogOS の DB のカテゴリの詳細へのリンク）で出す。名前で出す列は DatabaseTables の LIST_NAMES（今は category_histories の category_id だけ）。表示する行の分のカテゴリを、まとめて読む。
* source の値は、列の説明の「値：名前」（D-133-01 の「?」の説明と同じ）の日本語の名前で出す（例：wp_sync →「同期で取り込んだ WordPress 側の変更」）。日本語の名前で出す列は DatabaseTables の LIST_VALUE_LABELS（今は category_histories の source だけ）。

**D-148-03 カテゴリの変更履歴の一覧の「条件」パネルに、category_id の選ぶ欄を置く**
* 利用者の判断。項目名は「category_id」。選択肢は、全てのカテゴリ（選択中のブログの分。WordPress 側で削除されたものも含む。DB確認の画面のため）を、カテゴリのポップアップの親カテゴリの選ぶ欄（D-141-01）と同じ親子の順に並べ、子は字下げと「└」で出す。選択肢の文字は「ID（名前）」（D-148-05）。初めは「（指定なし）」。
* 選ぶと、関連のパネルからの絞り込みと同じ column=category_id&value=ID で開く（カテゴリの詳細の変更履歴パネルの DB のアイコンから開いたときも、選んだ状態で出る）。値が空（指定なし）なら絞り込まない。文字の絞り込みと同じフォームで送る。
* ほかの列で絞り込んでいる（関連のパネルからの sync_run_id など）ときは、その条件を残すため、この欄を出さない。

**D-148-04 BlogOS の DB のカテゴリの一覧の「条件」パネルに、親カテゴリの選ぶ欄を置く**
* 利用者の判断。カテゴリ一覧（/categories）の「親カテゴリ」と同じく、選んだカテゴリと、その子・孫だけを出す（branch。D-146-01）。選択肢は、子カテゴリを持つカテゴリ（カテゴリ一覧と同じ）。DB確認の画面のため、項目名は列名の「id」、選択肢の文字は「ID（名前）」。
* 選ぶ欄を置くテーブルは DatabaseTables の SELECT_FILTERS（今は categories と category_histories）。選ぶ先が同じテーブルなら branch、違うテーブルなら column=value で絞る。

**D-148-05 「絞り込み条件」の表の値の、つながる先の行は「ID（名前）」で出す**
* 選択中のブログの値（「1（現役システムエンジニアの備忘録）の行と、…」。D-147-01）と、選ぶ欄の選択肢の文字にそろえた（利用者の「id＋カテゴリ名の形」の指示から）。以前は「ID （名前 #ID）」。
* 関連のパネルからの絞り込み（例：「category_id / 2（JavaScript）」）、branch（例：「id / 2（JavaScript）と、その子・孫（parent_id でたどる）」）、WordPress の DB の一覧の関連の絞り込みも同じ形。つながる先の行がなければ ID だけ。
* 詳細の画面の値の横の「（名前 #ID）」（D-80-04・D-130-01）は、今のまま。
* テスト：tests/Feature/BlogOsDbTest.php（カテゴリの選ぶ欄・カテゴリの変更履歴の列と値・category_id の選ぶ欄と絞り込み・「ID（名前）」）、tests/Feature/WordPressDbTest.php（「ID（名前）」）、tests/Feature/Push/CategoryListTest.php（関連記事の折り返さないセル）。

### 項目149：子カテゴリの案の出し方と、子カテゴリ案の画面（カテゴリの作り方の見直し。2026-11-30）

確認画面「カテゴリの作り方の見直し」（proposal-category-flow）の ① 案を出す のうち、AIへの指示の部分と、確認画面「記事の企画の分け方」（mock-topics）の「カテゴリの企画」の確認待ちの子カテゴリの案の部分を、先に作った（利用者の指示）。

**D-149-01 子カテゴリの案は、1つのテーマだけにし、今の子カテゴリと範囲を重ねない。最初に書く記事の案（first_articles）は出させない**
* AIへの指示（resources/ai/templates/topic_planning.md。テンプレート 1.2.0）の「守ること」に足した：1つの子カテゴリには1つのテーマだけにする（「・」や「と」でつないだ、2つ以上の機能・概念をまとめない。迷ったら分ける）。今の子カテゴリ（「カテゴリの構成」）と範囲が重ならないようにする。
* 出力の形式から first_articles を外し、「それぞれ最初に書く記事の案を5〜10件付ける」をやめた（D-40-01 の「最初に書く記事の案」を変える）。子カテゴリの案の数（3〜8件）は今のまま。
* 結果の取り込み（AiOutputParser・TopicPlanningResultService）は変えていない：出力に first_articles がなければ、記事の案を作らない。以前の出力（first_articles あり）を取り込んだときは、これまでどおり記事の案を作る。今ある最初の記事の案（本番の確認待ち90件など）の扱いは、確認画面の「決めてほしいこと C」で決める。

**D-149-02 画面「子カテゴリ案」（/categories/suggestions）を作り、確認待ちの子カテゴリの案を並べる**
* カテゴリの管理（/categories。D-143-01）の下に置いた：URL /categories/suggestions、ルート categories.suggestions.index、Controllers/Categories/CategorySuggestionController、views/categories/suggestions/index。カテゴリ一覧の上のリンク「子カテゴリ案」から開き、上のリンクは「カテゴリ一覧へ」。メニューには足さない。
* 今は「確認待ちの子カテゴリの案」パネルだけ（確認画面 mock-topics の「カテゴリの企画（全体）」のその部分。確認画面のままは使わない）。AIで企画する欄・採用した子カテゴリの案は、まだ置かない（今は「記事の企画」の画面にある）。
* 列：親カテゴリ（カテゴリの詳細へのリンク）・子カテゴリの案（名前・スラッグ・範囲・位置）・優先度・理由・重複（重複の可能性と根拠の URL）・採用／見送りのボタン。並びは、親カテゴリはカテゴリ一覧と同じ順、その中は優先度（高・中・低）→ 作った順。一覧の共通ルール（パネル・表示件数の行・ページ送り。BLOGOS_UI 3-8）。
* 採用・見送りは、記事の企画と同じ送り先（POST /topics/{id}/review。BlogOS の中の案の状態だけを変え、WordPress は変えない）。送った後は、この画面に戻る。「採用」を「登録」のポップアップにするのは、確認画面の ②③ で別に作る。
* 子カテゴリの案に付いている最初の記事の案は出さない（D-149-01）。記事の企画の画面の確認待ちの表は、今のまま（子カテゴリの案とその記事の案も出る）。
* テスト：tests/Feature/Categories/CategorySuggestionTest.php（出す案・出さない案・並び・列・採用／見送り・カテゴリ一覧のリンク）、tests/Feature/Topics/TopicPlanningTest.php（AIへの指示）。

### 項目150：ポップアップの AI のモードと、共通の AI のポップアップ（子カテゴリ案の「企画」。2026-11-30）

**D-150-01 ポップアップのモードに「AI」を足し、AI の作業の指示を送るポップアップを共通にする**
* 利用者の判断。今までのモード（新規・編集・切替・情報・削除）とは別のモード「AI」（`data-modal-mode="ai"`。`App\Support\ModalMode::AI`）。
* 題名の左のアイコンは OpenAI のアイコン（BlogOS の中に持つ SVG。`partials/openai-icon`。ツールチップは「AI」）。送るボタンは「実行」と「キャンセル」。「実行」は結果を BlogOS の DB に残すため、アークリアクターのアイコン（4-4）。
* 共通の部品 `partials/ai-modal`：上から、画面ごとの項目（部品の名前を渡す）→「実行方式」の枠（手動実行・API実行の選択。モデルと推論の深さは左右に半分ずつ1行、Web検索を使うはその下の1行）→ 補足の文 → 実行・キャンセル。入力の誤りで戻ったときは、ポップアップを開いたままにして中に誤りを出す（_form。D-128-03 と同じ）。
* 実行方式の文言は、AI の実行の画面（ai/generations/create）の「実行方式」の枠と同じ（「手動実行（指示文をChatGPT等に貼り付けて実行し、回答を貼り付けます。追加の料金はかかりません）」「API実行（BlogOSがOpenAI APIで実行し、結果を取り込みます。料金がかかります）」）。
* ほかの AI の作業の画面（記事の企画・教材など）は、まだ今のまま（1つずつ移す）。

**D-150-02 子カテゴリ案の「確認待ちの子カテゴリの案」パネルの右端に、AI（OpenAI）のアイコン「企画」を置き、子カテゴリの企画のポップアップを開く**
* 利用者の判断。確認画面 mock-topics の「カテゴリの企画（全体）」の「AIで企画する」の部分を、AI のモードのポップアップ（題名「子カテゴリの企画」）にした。
* パネルの題名の行のアイコン（`partials/panel-title` の `$aiModal`・`$aiTitle`）。並びは右端（DB・新規・編集・削除の右）。ツールチップは「企画」。ポップアップを開くだけのため、ボタンのアイコン（4-4）は付けない。
* 項目：親カテゴリ（子カテゴリを持たないものも含む全ての親カテゴリ。カテゴリ一覧と同じ順で「名前（子カテゴリ N個）」）・説明の文「選んだ親カテゴリの下に、足りない子カテゴリ（名前・スラッグ・範囲・ロードマップの中の位置）の案を出します。」・補足・実行方式（Web検索あり）・費用の目安「Web検索ありの API 実行で、1回あたり約 $0.05 です。」。
* 確認画面にあった「記事の案は出しません（記事は、採用した子カテゴリを「カテゴリの立ち上げ」に加えてから、子カテゴリごとに企画します）。」「結果は下の「確認待ちの子カテゴリの案」に届きます。」は消した（利用者の指示）。
* 送り先は記事の企画と同じ（POST /topics。単位は「親カテゴリの、足りない子カテゴリ」。AI の実行の画面へ移る）。
* テスト：tests/Feature/ModalModeTest.php（AI のモード・アイコン・実行とキャンセル・実行方式の枠）、tests/Feature/Categories/CategorySuggestionTest.php（企画のアイコン・ポップアップの項目・実行・誤りで戻ったとき）。

### 項目151：カテゴリ一覧の上のリンクと、AI のポップアップの費用の目安の位置、部品の脆弱性への対応（2026-11-30）

**D-151-01 カテゴリ一覧の上のリンクから「カテゴリの立ち上げ（新しいカテゴリを作る）」を外す**
* 利用者の指示。カテゴリ一覧（/categories）の上のリンクは「子カテゴリ案」だけにした。
* カテゴリの立ち上げの画面（/launches）は残す。ダッシュボードと、記事の企画の画面の上のリンクから開く。
* テスト：tests/Feature/Categories/CategorySuggestionTest.php（カテゴリ一覧の上のリンク）。

**D-151-02 共通の AI のポップアップの補足の文（費用の目安）は、「実行方式」の枠の中の一番下に出す**
* 利用者の指示。子カテゴリの企画の「Web検索ありの API 実行で、1回あたり約 $0.05 です。」を、実行方式の枠の外の下から、枠の中の「Web検索を使う」の下に移した（partials/ai-modal の $note。D-150-01 の並びを変える）。
* テスト：tests/Feature/ModalModeTest.php（実行方式の枠の中の並び）。

**D-151-03 部品の脆弱性への対応（symfony/http-kernel・mailer・routing）**
* BlogOS の「サーバーの点検」が、symfony/http-kernel（1件）・symfony/mailer（2件）・symfony/routing（2件）の脆弱性5件（危険度：不明）を知らせた。直った版は 8.1.12 以上。
* D-92-01 と同じく、手元で composer update（依存も含めて更新）をし、テストを通した（406件。composer の監査で脆弱性なし）。composer.json は変えず、composer.lock だけを更新した。
* 主な更新：symfony の部品 8.1 系 → 8.2.0、laravel/framework 13.43.0 → 13.44.1、guzzlehttp/guzzle 8.5.2 → 8.6.0 など。symfony/polyfill-uuid が外れ、symfony/polyfill-deepclone が入った。
* 本番は反映の後に composer install --no-dev。

### 項目152：子カテゴリ案の「登録」（カテゴリの作り方の見直し ②③。2026-12-01）

確認画面「カテゴリの作り方の見直し」（proposal-category-flow）の ②③ 案を見て、登録する、を、利用者の指示で次の形にして作った（確認画面の案の「元の案を読むだけで出す」「行を足して分ける」「カテゴリの表に元の案の列」は、この形では作らない）。

**D-152-01 確認待ちの子カテゴリの案の「採用」を「登録」にし、カテゴリ一覧の＋と同じカテゴリのポップアップを、案の値を入れて開く**
* 利用者の判断。子カテゴリ案（/categories/suggestions）の表の行の「採用」を「登録」に変えた。「見送り」はそのまま。
* 「登録」は、カテゴリ一覧の「一覧」パネルの新規（＋）のアイコンから開くカテゴリのポップアップ（新規のモード。D-141-02）と同じものを開く。ポップアップは部品にした（resources/views/categories/partials/create-modal.blade.php。カテゴリ一覧と子カテゴリ案の両方で使う）。
* 開くときに、案の親カテゴリ・名前・スラッグ・範囲（D-152-02）を入れる（開く要素の data-category-prefill。値は入れた後も直せる）。ボタンは「登録」（WordPress のアイコン）とキャンセル。承認のチェックは、開くたびに外す。
* 「登録」のボタンは、ポップアップを開くだけのため、ボタンのアイコンを付けない（D-121-01）。
* ポップアップの「登録」で WordPress にカテゴリを作り（今の新規の登録と同じ処理。人が承認して押すため、人の承認の決まりを守る）、その案を「採用」にして、子カテゴリ案の画面に戻る。確認待ちでない案（ほかの画面で採用・見送りにしたもの）からは作らない。
* 誤り・作れなかったときは、ポップアップを開いたままにして中に誤りを出す（D-128-03 と同じ。入れた値と案の ID は残す）。＋から登録したときは、今までどおりカテゴリの詳細へ移る。

**D-152-02 案の「範囲」は、カテゴリの「説明」に入れて登録し、後の「説明の案を作る」（④）で整える**
* 利用者の案。確認画面の案では、範囲を AI の材料に使うため、登録したカテゴリに元の案を記録する（カテゴリの表に列を足す）としていたが、範囲を説明の欄に入れて登録する形にした。マイグレーションは要らない。
* 本番の子カテゴリの案の範囲は 65〜117文字の、HTML のない文で、説明の欄にそのまま入る。
* 説明は WordPress に入る。記事が0件のカテゴリは、ブログに出ず、検索エンジンに載せない指示が入るため、整える前の説明が読者の目に触れることは少ない。ただし、記事を公開した後は、テーマによってはカテゴリのページに出る。
* ④（説明の案を作る）を作るときは、対象を「説明が空のもの」だけにしない（範囲が入っているため）。今の説明（＝範囲）を材料にして、説明の決まりに合わせて整える。どのカテゴリを対象にするか（例：子カテゴリ案から登録したもの）は、④ を作るときに決める。
* テスト：tests/Feature/Push/CategoryListTest.php（登録のボタンと値・WordPress に作る・案を採用にする・確認待ちでない案・＋から登録したとき）。

### 項目153：一覧の表示項目の設定（条件パネル・一覧パネルの共通の仕様。2026-12-05）

確認画面「一覧の表示項目の設定」（mock-list-columns-setting。1〜6回目の A〜Z・AA・AB）と「対象の画面と対象外の画面」（mock-list-target-screens。①〜⑦）で決めた形を、利用者の指示で作った。各種の一覧の条件パネルと一覧パネルを全画面で共通の仕様にし、画面ごとに BlogOS から表示項目・検索の項目を決められるようにする。最初はカテゴリ一覧に入れ、ほかの対象の一覧（A の26・BlogOS の DB の一覧・WordPress の DB の一覧）は、順に移す。

**D-153-01 一覧のパネルの題名の行の右端に、設定（歯車）のアイコンを置き、アイコンの並びを「モード → DB → 設定」にする**
* 利用者の判断（A・Z）。歯車のツールチップは「表示項目」。押すと、表示項目のポップアップを編集のモードで開く（更新・キャンセル。送るボタンはアークリアクターのアイコン）。
* 題名の行のアイコンの並びを、左からモード（新規・編集・削除・AI）→ DB → 設定にした（D-143-03 の「DB・新規・編集・削除」と D-150-02 の AI の位置を変えた）。`partials/panel-title` で出すため、全てのパネルが新しい並びになる（例：カテゴリ詳細の「詳細」パネルは、編集・削除・DB の順）。

**D-153-02 表示項目のポップアップ：左に「テーブル」と項目、右に表示項目。→←↑↓ で決める**
* 利用者の判断（A〜L・Q・F・H・K）。幅は 1100px（ほかのポップアップは 720px のまま。L）。
* 左：「テーブル」の選ぶ欄と、そのテーブルの全ての項目（項目名・日本語名。F）。テーブルは、一覧の対象・1対1（この行の列が指す行、この行を1つの行だけが指すテーブル、その先の1対1。2つ先まで。来た道を戻るつながりとブログは2つ目に出さない。Q）・1対多（項目は「集計」（件数）だけ。H）・計算した項目（その一覧が用意する値。④）。つながりは外部キーと、外部キーの定義のない列（D-130-01 の LOGICAL_KEYS。つながる先が1つの行に決まるものだけ）から作る。
* 右：表示項目（テーブル名.項目名・日本語名・表示ラベル（入力。空なら日本語名）・検索可）。上から順に、表の左から並べる。同じテーブルを2回以上選べるときは、テーブル名の後ろに「（日本語名）」を付けて見分ける。
* → で左から右（右の一番下に入り、選んだ状態）、← で右から左（そのテーブルの左の表に戻る）。↑↓ で並べ替える。左右の表は、それぞれ1件だけ選べる。スマホは → ← を ↓ ↑ にし、左右の表を縦に並べる（K）。
* ID（一覧の対象の主キー）は外せない。鍵のアイコンを名前の左に出し、一番上から動かさない（B・P）。リセットのボタンは置かない（J）。開くたびに、保存してある設定から始める（キャンセルで閉じると、変えた分は捨てる）。
* 秘密の値の列（DatabaseTables::SECRETS）は、左に出さない。

**D-153-03 表の列の並びは、設定の順にする。列の日本語名を決める**
* 利用者の判断（I）。表示項目の設定をする一覧は、設定の順で列を並べる。一覧表の列の並びの共通のルール（D-139-01）は、全ての対象の一覧を設定に移したらなくす。
* 列の日本語名（ポップアップの「日本語名」と、表示ラベルが空のときの見出し）は `App\Support\ListSettings\ColumnNames`：テーブルごとの名前 → 共通の名前（id は「ID」、created_at は「作成日時」など）→ 列の説明（DatabaseColumns の「?」の文）の最初の部分（「（」「。」「：」の前。「どの〜か」など名前に向かない形は使わない）→ ほかのテーブルを指す列ならそのテーブルの日本語名 → 列の名前。1対1のテーブルの項目は「テーブルの日本語名の項目の日本語名」（例：親カテゴリの名前）、1対多は「テーブルの日本語名の数」。
* 名前の字下げ（親子の階層）はなくし、親の名前は別の列で出す（B。カテゴリ一覧は「親カテゴリ」の列）。

**D-153-04 セルの出し方：ID と、1対1のテーブルの名前の項目は詳細へのリンク**
* ID（左端・外せない）は、行の詳細の画面へのリンク（カテゴリ一覧はカテゴリの詳細。ほかは一覧ごとに決め、決めていないテーブルは DB確認の画面の詳細）。
* 1対1のテーブルの「名前の項目」（行の名前に使う列。DatabaseTables::nameColumn。display_name・name・title など）は、つながる先の詳細へのリンク。
* 決まった値の列（説明の「値：意味」。D-133-01）は意味を出す。はい・いいえの列は「はい」「いいえ」。日時は日本時間（_at・_gmt）。URL はリンク（D-113-01）。スラッグは読める形。長い文章は100文字まで。数・件数は右揃え（D-118-02）。

**D-153-05 設定は、画面の一覧ごとに1つ。BlogOS 全体の設定（system_settings）に入れる**
* 利用者の判断（C）。ブログごとではない。キーは「list_columns.{一覧のキー}」（カテゴリ一覧は list_columns.categories）、値は JSON（[{key, label, search}, …]）。テーブルは足さない（migrate は要らない）。
* 送り先は PUT /list-settings/{一覧のキー}（`ListSettingController`。開いていた画面に戻る）。知らない項目・重なった項目は除き、ID を一番上に置き、検索できない項目の検索可は外し、表示ラベルは50文字まで（`ListSettingStore::normalize`）。
* 設定を保存していない一覧は、今の画面と同じ列・今の条件の項目を検索可にした設定から始める（⑦）。カテゴリ一覧は ID・親カテゴリ（検索可）・名前（検索可）・スラッグ・記事（計算した項目「記事の数」）。

**D-153-06 条件パネルと一覧パネルの形**
* 利用者の判断（M・N・R・S・T・V・AA ほか）。
* 条件パネル：検索可にした項目だけを、表示項目の順に出す。1つもなければ、パネルを出さない。今までの画面ごとの条件（カテゴリ一覧の「親カテゴリ」の選ぶ欄。D-145-01）はなくす（M）。項目は「上にラベル、下に値」。パソコンは4つに分けて並べ、文字・日時の範囲は2つ分、数の範囲・選ぶ欄は1つ分（AA）。入りきらない項目は次の行へ（S）。スマホは1列。「検索」は右端（GET。並べ替えは残し、ページは1ページ目）。
* 欄の形：文字は「含む」（ほかのテーブルの長い文章も同じ。R）、数・日時は範囲（日時は日付で、日本時間の0時〜23時59分59秒）、決まった値は選ぶ欄（複数選べる。空になりうる項目は「（空）」も）、1対1のテーブルの名前の項目は、押せない入力欄と虫眼鏡のボタン（選択のポップアップ。D-153-07）。選んだ値は「 / 」でつなぐ（D-132-02）。
* 一覧パネル：上から「検索条件」（検索した項目と値の2列の表。解除はなし。T）→「全○件」→ 表 → 「全○件を表示」（ページが複数なら「全○件中 a〜b件を表示」。同じ行の右端にページ送り）。表は20行を超える分を表の中でスクロールし、見出しは上に残す。1ページは50件のまま（V）。
* 見出しを押すと、昇順（↑）→ 降順（↓）→ 解除。空の値は、どちらの向きでも下。覚えない（開き直すと一覧の決まった並び。O）。並べ替えていないときは、一覧の決まった並び（カテゴリ一覧は親子の順）。
* 行ごとの操作の列（子カテゴリ案の「登録」「見送り」など）は、表示項目の外にし、いつも右端に出す（③）。
* URL の引数：f[項目のキー]（含む）、f[項目のキー][from|to]（範囲）、f[項目のキー][]（選んだ値）、sort・dir、page。1つの画面に一覧が2つあるときは、一覧ごとに引数の頭を分け、条件パネルも一覧ごとに分ける（②）。
* 部品：`partials/list/filter-panel`・`partials/list/list-panel`・`partials/list/settings-modal`・`partials/list/pick-modal`・`partials/list/pager`、`App\Support\ListSettings\*`（ListTable・ListDefinition・BlogosCatalog など）、`public/js/list-settings.js`。

**D-153-07 ポップアップのモードに「選択」を足し、条件パネルの選択のポップアップに使う**
* 利用者の判断（U・W・X・Y・AB）。モード「選択」（`data-modal-mode="select"`。`App\Support\ModalMode::SELECT`）。題名の左は虫眼鏡のアイコン、ボタンは「選択」「キャンセル」（何も変えないため、ボタンのアイコンは付けない。D-121-01）。題名は項目の見出し。
* 中身：「名称で絞る」（含む）と、チェックの列と名称の列の表。見出しのチェックで、出ている行だけを全てチェック／全て外す（隠れた行のチェックは変えない。一部だけなら「―」。AB）。行のどこを押してもチェックを入れ外しする。
* 選択肢は、一覧の行がつながっている行だけ（名前の順）と「（なし）」。前に選んだものは、チェックした状態で開く。「選択」はいつも押せる（何もチェックしていなければ、指定なしに戻す。W）。選んだものは条件パネルの押せない入力欄に「 / 」でつないで出し、検索は「検索」を押したとき。
* 選択のポップアップにするのは、1対1のテーブルの「名前の項目」だけ（X）。ほかの項目は「含む」・範囲・選ぶ欄。

**D-153-08 対象の一覧と、対象外の一覧**
* 利用者の判断（mock-list-target-screens の ①〜⑦）。対象：画面の主の一覧（A の26）と、DB確認の一覧のうち BlogOS の DB の一覧（テーブルごとに設定）と WordPress の DB の一覧（WordPress の DB のつながりの定義 WordPressDatabaseTables::RELATIONS から、BlogOS の DB と同じように1対1・1対多を出す。⑥）。DB確認の詳細の画面は対象外（D）。
* 対象外：詳細の画面の中の一覧・画面の一部のパネル（①）、集計・計算した表、作業の中で選ぶ・確かめる一覧、取り込んだWordPressのデータの画面（削除する方針のため。⑤）。同じテーブルを出す画面でも、設定は画面ごとに分ける（⑤）。
* 対象外の一覧は、今の表示件数の行（partials/history-count）・絞り込み条件（partials/filter-conditions）のまま。
* カテゴリ一覧の DB のアイコンは、画面の検索を DB確認の一覧に引き継がない（以前の親カテゴリの branch。D-146-01 は、以前の条件がなくなったため使わない）。
* テスト：tests/Feature/ListSettingsTest.php（ポップアップ・保存と整え方・並べ替え・選択のモード・ページ送り・日本語名）、tests/Feature/Push/CategoryListTest.php（カテゴリ一覧の列・リンク・アイコンの並び・条件パネルと検索条件）、tests/Feature/ListPanelTest.php（共通の一覧のパネルを使うこと）。

**D-153-09 表示項目のポップアップの題名を「○○一覧表示項目」にする**
* 利用者の判断（2026-12-05）。設定（歯車）のアイコンで開くポップアップの題名を「表示項目」から「○○一覧表示項目」（例：カテゴリ一覧表示項目。一覧の名前 + 表示項目）にそろえる。題名でどの一覧の設定かが分かるため、題名の下の説明の文（「カテゴリ一覧（この画面の「一覧」の表）に出す項目と…」）はなくす。アイコンのツールチップは「表示項目」のまま。
* 一覧の表と、このポップアップの左右の表は、表の中でスクロールしても見出しを上に残し、見出しの背景を不透明にして、下の行が透けて重ならないようにする。

**D-153-10 DB確認の一覧（BlogOS の DB・WordPress の DB）を、表示項目の設定に移す**
* 利用者の指示（2026-12-05。D-153-08 の B）。設定はテーブルごと（キー：`database.blogos-db.{テーブル}`・`database.wordpress-db.{DB}.{テーブル}`）。一覧の名前は「日本語名（テーブル名）一覧」（ポップアップの題名は「…一覧表示項目」。D-153-09）。
* 最初の設定（⑦）：今の一覧の列。見出しは列名のまま（DB確認の画面のため）。以前の文字の絞り込み（q。対象の列を「または」で探す）は、その列を検索可にした（項目ごとに「含む」。決まった値の列は選ぶ欄）。表に出していない列は、検索可にしない。
* 一覧で名前を出していた列（LIST_NAMES）は、つながる先の名前の項目にし、つながる先を選ぶ欄で絞っていた列（SELECT_FILTERS。カテゴリの変更履歴の category_id）は、検索可（選択のポップアップ）にした。カテゴリの一覧の「id」の選ぶ欄（子・孫で絞る）はなくした（URL の branch は残す）。名前の字下げはしない（カテゴリ一覧と同じ）。
* 選択中のブログで絞ること・関連のパネルからの column=value・branch は、URL で開けるまま残し、一覧パネルの「検索条件」の表に、いつもの条件として出す（解除のボタンはない。D-153-06 の T）。ブログで絞らないテーブルは、どの行を出しているかも、この表に出す（以前は「条件」パネルの文）。共通の部品 partials/filter-conditions（解除のボタンのある表。D-147-01）は、使う画面がなくなったため消した。
* WordPress の DB：1対1・1対多のテーブルは、つながりの定義（WordPressDatabaseTables::RELATIONS）から出す（⑥。WordPressCatalog）。値を出さない列（パスワードのハッシュなど）と、行によって値を隠す列（ユーザーのメタ情報の値・サイトの設定の値・AIOSEO のキャッシュの値）、バイナリの列は、項目に選べない（行ごとに隠せないため）。どの DB かは、これまでどおり画面の上の黄色の注意に出す。
* 秘密の値の列は、BlogOS の DB でも項目に選べない（以前の一覧は「****（説明）」と出していた）。

**D-153-11 履歴の画面の一覧（12）を、表示項目の設定に移す**
* 利用者の指示（2026-12-05。D-153-08 の A のうち、履歴の画面）。ログイン履歴・WordPressとの同期履歴・Googleとの同期履歴・PageSpeed Insightsとの同期履歴・定期実行履歴・お知らせ履歴・AI実行履歴一覧・AIまとめて実行履歴一覧・OpenAI API料金表との同期履歴・ブログ一覧・ブログ情報の同期履歴（BlogOS側の情報・WordPressのサイト設定の2つ。②）。
* 最初の設定（⑦）は、今の画面と同じ列・見出し。ID はいつも左端（以前、ID を出していなかった画面にも出す）。
* 1つのセルに、いくつかの値・折りたたみ・リンクをまとめて出していた列は、計算した項目にした（④。例：同期の「対象ごとの結果」、PageSpeed の「対象」「問題」（以前は行の下の行）、定期実行の「きっかけ」「状態」「結果」、お知らせの「メッセージ」「状態」、AI実行の「実行モード」「対象」、まとめて実行の「進み具合」「費用の目安」）。計算した項目は、並べ替え・検索ができない（SQL で読めるものを除く）。
* 定期実行履歴の「定期実行」の絞り込み（task）は、検索可の項目「内容」（選ぶ欄。メニューと同じ順）に置き換えた。お知らせの確認のチェックは、行ごとの操作の列（右端。③）にし、「このページを全て選ぶ」と「確認」は一覧の下に置いた。行の色（お知らせの要対応・注意）は、定義ごとに決める（rowClasses）。
* 決まった値の名前は、列の説明（「値：意味」）か、画面で使っていた名前（列挙型の label など。定義の choices）を使う。

**D-153-12 一覧の画面は「条件パネル＋一覧パネル＋変更履歴パネル」にそろえ、DB のアイコンは検索条件を引き継ぐ**
* 利用者の指示（2026-12-05）。これから一覧の画面を用意するときも、共通のルールとして、条件パネル → 一覧パネル → 変更履歴パネル（表示項目は設定のアイコンで画面ごとに決める）の形にする。
* 一覧パネル・変更履歴パネルの DB のアイコンは、一覧の検索条件（いつもの条件と、検索した条件）を引き継いで、DB確認の一覧を開く（D-153-08 の「引き継がない」を改める）。開いた先は、元の一覧の検索条件に合う行（変更履歴のテーブルなら、その行の履歴）だけを出し、「検索条件」の表に「対象」と元の一覧の検索条件を出す。
  * URL の引数は `src`（元の一覧のキー）と `src_q`（元の一覧の検索の条件と、定義が残す引数）。開いた先で、元の一覧の定義と保存した設定から、同じ条件で行を決める（項目の作りが画面ごとに違っても、同じ行になる）。元の一覧のテーブルとも、その変更履歴のテーブルとも違うテーブルを開くときは、使わない。
* 変更履歴パネル：題名「変更履歴」、一覧パネルの下。一覧パネルと同じく「検索条件」（一覧パネルと同じもの）→「全○件」→ 表（並べ替え・ページ送り）。アイコンは DB と設定の2つだけ。行は、一覧の検索条件に合う行の変更履歴。外せない項目は ID（移るための項目）と更新日時。並べ替えていないときは、更新日時の降順。
  * 一覧の対象のテーブルに変更履歴のテーブル（DatabaseTables::history の15テーブル）があるときに出す。今は、カテゴリ一覧・ブログ一覧と、DB確認の一覧のうち、その15テーブルの一覧。履歴・記録そのものの一覧（ログイン履歴など）には、変更履歴のテーブルがないため出さない。
  * 設定は一覧ごと（キー：「一覧のキー.histories」）。変更履歴パネルには条件パネルがないため、表示項目のポップアップに検索可の列を出さない。
* 一覧の表の高さを、20行から15行にする（15行を超える分は、表の中でスクロール。D-153-06 の V を改める）。
* テスト：tests/Feature/ListHistoryPanelTest.php。

**D-153-13 表の値がないセルに、薄い「-」を出す**
* 利用者の指示（2026-12-05）。全ての表（一覧パネル・変更履歴パネル・ポップアップの中の表・「項目名と値」の表。見出しの行のあるなしによらない）で、値がないセルには、入力欄の薄い文字（placeholder）のような薄い「-」を出す。
* 表の見た目だけで、値は変えない。表の外で「（指定なし）」などと出している部分（「検索条件」・条件パネルなど）は変えない。
* 画面ごとに書かず、共通の CSS（td:empty）と JavaScript（空白だけのセルに cell-empty。public/js/blogos.js）で出す。入力欄・画像・アイコンなど、文字のない中身があるセルは、空にしない。

**D-153-14 変更履歴パネル・条件の引き継ぎ・日時の直し**
* 利用者の指示（2026-12-05。D-153-12 を確かめて）。
* 条件を引き継いで開いた DB確認の一覧の「検索条件」に、どの画面から開いたか（「対象：○○一覧の検索条件に合う行」）を出さない。引き継いだ項目と値は出すため（D-153-12 の「対象」を改める）。
* 変更履歴パネルの更新日時は、リンクにしない（以前は外せない項目として ID と同じリンクになり、開くと見つからなかった）。リンクは ID（主キー）だけ。
* 表の日時は、全ての表で1行にし、折り返さない（日付だけ・日時のどちらも）。一覧の表は日付と時刻の2行にする D-111-01（と、詳細の表は空白で折れてよい D-111-02）は、やめる。
* 最初の並び（並べ替えていないとき）が1つの項目の並びのときは、最初からその見出しに ↑・↓ を出す（変更履歴パネル：更新日時の降順）。その項目は、押すと昇順 ↔ 降順（解除は最初の並びと同じため）。
* 表示項目のポップアップの題名は「画面の名前＋パネルの名前＋表示項目」にそろえる（例：カテゴリ一覧表示項目・カテゴリ変更履歴表示項目。以前の変更履歴は「カテゴリの変更履歴一覧表示項目」）。

**D-153-15 投稿一覧・固定ページ一覧・編集案一覧・WordPress反映履歴一覧を、表示項目の設定に移す**
* 利用者の指示（2026-12-05。D-153-08 の A のうち4画面。アフィリエイトのプログラム・管理情報の案の確認・画像一覧・教材一覧は、利用者が検討中）。条件パネル＋一覧パネル＋変更履歴パネル（D-153-12）。
* 投稿一覧・固定ページ一覧（設定は別）：最初の設定はタイトル（記事の詳細へのリンク）・ステータス・記事種類・作業状態・編集案（計算した項目：作業中の編集案へのリンク）・公開日。以前の絞り込み（タイトル・スラッグの文字、ステータス、作業状態）は、タイトル・ステータス・作業状態の検索可にした（スラッグの文字の検索は、スラッグを表示項目に足して検索可にする）。作業状態のない記事は「未着手」。最初は公開日の降順（↓）。WordPress側で完全に削除されたものは含めない（一覧パネルの説明に出す）。記事の企画から開いたときの category_id・kind は URL で開けるまま残し、「検索条件」の表に出す（以前の「解除する」のリンクはない。D-153-06 の T）。
* 編集案一覧：最初の設定はタイトル・対象・状態（検索可）・改修範囲・作成元（計算した項目）・更新。最初は作業中のものだけで、上のリンク（all=1）で反映済み・破棄したものも出す（どちらかを「検索条件」の表に出す）。最初は更新の降順（↓）。ID から編集案の画面を開く。
* WordPress反映履歴一覧：最初の設定は対象（計算した項目：種類と名前）・操作・状態（検索可）・承認・日時・メッセージ。最初は ID の降順（↓）。結果が確定していない記録の行は赤。変更履歴のテーブルがないため、変更履歴パネルは出さない。
* テスト：tests/Feature/ArticleListsTest.php。

**D-153-16 「検索条件」の表は、いつも実在する項目の名前と値にし、最初に開いたときも条件パネルと合わせる**
* 利用者の指示（2026-12-05。編集案一覧で、「検索条件」の表に「表示する編集案：作業中のもの（編集中・確認待ち）だけ」と出ているのに、条件パネルの状態の欄が選ばれていなかった）。共通のルールを適用した全画面の最初の表示を確かめて直した。
* 「検索条件」の表は、いつも実在する項目の名前と値にする（条件パネルにその項目があるかどうかによらない）。値をつなぐときは「 / 」（D-132-02）。決まった値は名前だけ（条件パネルの「名前（値）」の値は付けない）。画面ごとの説明の文は出さない。
* 最初に開いたときの条件は、項目の条件として持つ（ListDefinition::presetFilters）。条件パネルにその項目があれば、欄を選んだ状態で出す。最初に開いたときに、「検索条件」の表と条件パネルは食い違わない（条件パネルで変えて、まだ「検索」を押していないときだけ違う）。
  * 編集案一覧：状態が「作業中 / 確認待ち」（以前の all=1 の代わりに、上のリンクは searched=1：状態の条件なし）。
  * 投稿一覧・固定ページ一覧：記事の企画から開いたときの category_id・kind は、カテゴリ（計算した項目。投稿はカテゴリのつながり、固定ページは同じスラッグ。選ぶ欄の名前は「名前（親の名前）」）・記事種類・細分類の条件にする（カテゴリは、子・孫のカテゴリも選んだ状態）。
  * DB確認の一覧：関連のパネルからの column=value は、その列の項目の条件（つながる先の主キーを指す列で、つながる先に名前の項目があれば、その名前の項目（選択のポップアップ）。なければ列の値。同じ値の範囲は1つの値で出す）。
* 選択中のブログで絞ること（DB確認の一覧の、どのブログにも属さない行を含めることも）・削除されたものを除くことなど、いつも決まっている絞り方は、ほかの画面と同じく「検索条件」の表に出さない。DB確認の一覧の、ブログで絞らないテーブルの補足の文もなくした（D-153-10 を改める）。
* DB確認の一覧の branch（指定した行と子・孫）は、項目の条件で表せず、画面から開くリンクもないため、なくした（D-146-01 を改める）。DatabaseTables::branchIds・idWithName も消した。
* 条件パネルにない項目の条件も、URL にあれば使い、「検索条件」の表に項目の名前で出し、「検索」でも残す（hidden の欄）。何も選ばずに「検索」したときは、最初の条件に戻さない（URL の引数 searched）。
* DB のアイコンの条件の引き継ぎ（D-153-12）は、元の一覧の行で絞る src・src_q をやめ、開く先の同じ項目の条件（f）にする（開く先の「検索条件」の表と条件パネルに、開く先の項目として出る）。変更履歴パネルからは、変更履歴のテーブルから見た項目にし、元の一覧の対象のテーブルの列の文字などの条件は、つながる先を選ぶ条件（その条件に合う行）にする。開く先に同じ項目がない条件（計算した項目・1対多の数など）は引き継がない。
* テスト：tests/Feature/ArticleListsTest.php・ListHistoryPanelTest.php・BlogOsDbTest.php・WordPressDbTest.php。

### 項目154：取り込んだWordPressのデータの画面の削除、カテゴリ詳細の関連記事、子カテゴリ案の一覧と詳細（2026-12-06）

**D-154-01 取り込んだWordPressのデータの画面（/wordpress/records/…）をなくす**
* 利用者の指示（2026-12-06。後回しにしていた画面。最後は消す予定だった。D-136-01）。一覧の入口・テーブルごとの一覧・詳細の3画面（WordPressRecordController・views/wordpress/records）と、メニューの「管理 → 取り込んだWordPressのデータ（DB確認）」をなくした。
* 取り込んだ WordPress のデータは、BlogOS の DB の画面（/database/blogos-db/…）で見る。ほかの画面のリンク（記事の詳細の「DBの値と変更履歴」・メディアの名前、画像の詳細の「DB確認」、反映記録の「対象のDBの値と変更履歴」、同期の問題の「投稿を見る」「固定ページを見る」、タグ・メディアの画面の「DBの値と変更履歴」、アクティビティログの WordPress のデータの変更の行）は、BlogOS の DB のその行の詳細へ向けた。
* 11テーブルの日本語名・モデル（XServer情報の DB（BlogOS）の表で使う。D-71-07）は、DatabaseTables::wordpress() に移した。同期・反映で使う WordPressRecordRepository とモデル（WordPressRecord）は残す。
* 確認画面 mock-db-overlap（この画面と BlogOS の DB の画面の違いの確認）も消した。
* テスト：tests/Feature/Sync/SyncScreensTest.php（取り込んだデータは BlogOS の DB の画面で開ける）・WordPressColumnsTest.php（列の説明。詳細の画面のテストは消した）・BlogOsDbTest.php・ActivityLogTest.php・ArticleScreensTest.php。

**D-154-02 カテゴリ詳細の「関連記事」パネルを、一覧パネルと同じ部品で出す**
* 利用者の指示（2026-12-06）。一覧パネルと同じく、「検索条件」の表・ページ送り・設定（歯車）のアイコン（表示項目のポップアップ）・見出しでの並べ替えを出す（以前は決まった列の表と表示件数の行。D-145-02）。
* 一覧の定義は CategoryArticleList（キー category-articles。中身は投稿一覧と同じ ArticleList。設定は投稿一覧と分ける）。行は今までどおり、このカテゴリが付いた投稿（子・孫のカテゴリの投稿は含まない。WordPress 側で削除されたものは除く）。
* 「検索条件」の表は「カテゴリ：このカテゴリの名前」（実在する項目「カテゴリ」（計算した項目）の名前と値。D-153-16。条件パネルがないため、ListDefinition::fixedConditions で出す）。
* 条件パネル・DB のアイコン・変更履歴パネルは出さない（指示のあった4つだけ。詳細の画面の中のパネルのため）。表示項目のポップアップの題名は「カテゴリ詳細関連記事表示項目」（画面名＋パネル名＋表示項目。D-153-14）。
* 最初の設定：ID・タイトル（記事の詳細へのリンク）・ステータス・記事種類（以前の表と同じ列）・公開日（並べ替えていないときの並び「公開日の新しい順」を、見出しの ↓ で見せるために足した）。記事種類のない記事は、以前の「（未設定）」ではなく、空のセルの「-」（3-6）。
* 使わなくなった ArticleRepository::paginate を消した。
* テスト：tests/Feature/Push/CategoryListTest.php（test_related_posts_panel）・ListSettingsTest.php（表示項目のポップアップの題名は、詳細の画面の中の一覧はパネル名で終わる）。

**D-154-03 子カテゴリ案を、一覧（子カテゴリ案一覧）と詳細（子カテゴリ案詳細）の2画面に分ける**
* 利用者の指示（2026-12-06）。
* 子カテゴリ案一覧（/categories/suggestions。見出しは「子カテゴリ案一覧」。カテゴリ一覧の上のリンクの文言も合わせた）：一覧の共通ルール（条件パネル＋一覧パネル。D-153）。一覧の定義は CategorySuggestionList（キー category-suggestions）。
  * 行は、選択中のブログの子カテゴリの案（topic_suggestions の type=category）。最初は、状態が確認待ちのものだけ（状態の条件として持ち、条件パネルの欄を選んだ状態にする。D-153-16。以前の画面は確認待ちだけ）。
  * 最初の設定：ID（子カテゴリ案詳細へ）・親カテゴリ（検索可。カテゴリ詳細へのリンク）・名前（検索可）・スラッグ・優先度（検索可）・状態（検索可）・作成日時。並べ替えていないときは、以前と同じく、親カテゴリはカテゴリ一覧と同じ順 → 優先度（高・中・低）→ 作った順（見出しに ↑・↓ は出さない）。
  * 「登録」「見送り」は出さない。一覧パネルの題名の行に、DB（記事の題材の提案の DB確認の一覧）・AI「企画」（D-150-02）・設定のアイコン。
  * 案の表（topic_suggestions）には変更履歴のテーブルがないため、変更履歴パネルは出ない（変更履歴のテーブルを作るかは未決定）。
* 子カテゴリ案詳細（/categories/suggestions/{id}。見出しは「子カテゴリ案：名前」）：「詳細」パネルに、案の内容を項目名と値の2列の表で出す（カテゴリ詳細の「詳細」パネルと同じ形）。
  * 項目：ID・親カテゴリ・名前・スラッグ・範囲・ロードマップの中の位置・優先度・理由・重複の可能性・根拠・状態・AI の生成・登録・見送りにした人・登録・見送りにした日時・作成日時・更新日時（子カテゴリの案で使う列の全て。記事の案だけで使う列（キーワード・検索意図・記事種類・教材など）は、子カテゴリの案では空のため出さない）。
  * 題名の行の右端は DB のアイコンだけ（編集・削除のアイコンは出さない）。
  * パネルの中の、表の下の右端に「登録」「見送り」（確認待ちの案のときだけ。.panel-actions）。「登録」は今までどおりカテゴリのポップアップ（新規のモード）を案の値を入れて開き、作った後はこの詳細に戻る（以前は子カテゴリ案の画面に戻った。D-152-01）。「見送り」は topics.review で、送った後はこの詳細に戻る。
  * ほかのブログの案・記事の案は開けない（404）。
* テスト：tests/Feature/Categories/CategorySuggestionTest.php・Push/CategoryListTest.php（test_register_category_from_suggestion）・ListPanelTest.php。

### 項目155：文字を切らずに全部出す、カテゴリ一覧の「企画」、記事の企画から子カテゴリの部分を外す（2026-12-06）

**D-155-01 文字を「...」で切らずに全部出す（全画面）**
* 利用者の指示（2026-12-06）。一覧・詳細を問わず、画面に出す文字の末尾を切って「...」にしていたところを、全部出すようにした（長いときは折り返す）。後で、切るときのルールを決めることがある。
* 直したところ：一覧の表の長い文章の列（表示項目の設定の一覧。以前は100文字まで）、変更履歴パネルの変更前・変更後（以前は100文字まで）、PageSpeed Insightsとの同期履歴の一覧の URL（80文字）、子カテゴリ案詳細の根拠の URL（80文字）、記事の企画の根拠の URL（50文字）、DB確認のつながる先の名前（BlogOS の DB・WordPress の DB。60文字）、アクティビティログの行のタイトル・メモ・音声の会話（60・80文字）、記事の詳細・編集案の自動の説明（160・120文字）と変更履歴の値（200・150文字）、編集案の競合・反映の確認の値（200文字）、編集案の画像の説明（120文字）、Google のインデックスの状態の誤り（120文字）、画面のドロワーの題名（CSS で1行に切っていた）。
* 今のままにしたもの：
  * 長文を入れたアコーディオンの題名（DB確認の詳細の長い値・WordPress APIの項目。100文字で「...」。全文は開いて見る）。利用者の指示どおり。
  * 入力欄・選ぶ欄の中の表示（条件パネルの「1対1のテーブルの名前」の欄・決まった値を選ぶ欄。欄の幅に収める）と、ドロワーのパンくずで間の画面を「…」にまとめる表示（D-75）。どちらも文字を出す欄ではなく、操作の部品のため。
  * 切る部品の UrlLink::html の $limit は残した（使う画面はなくなった）。
* テスト：tests/Feature/Categories/CategorySuggestionTest.php（根拠の長い URL）・Topics/TopicPlanningTest.php（test_planning_screen_handles_only_article_suggestions）。

**D-155-02 カテゴリ一覧の一覧パネルに、AI「企画」のアイコンを置く**
* 利用者の指示（2026-12-06）。子カテゴリ案一覧の一覧パネルと同じ AI（OpenAI）のアイコン（ツールチップ「企画」）を、カテゴリ一覧の一覧パネルにも置いた。押すと、同じ「子カテゴリの企画」のポップアップを開く（送り先・誤りのときの出し方も同じ）。
* 題名の行の右端の並びは、新規（＋）→ AI → DB → 設定（2-5 の「モード → DB → 設定」）。
* ポップアップの部品（categories/suggestions/partials/planning-modal）と、渡す値（親カテゴリ・実行方式。App\Http\Controllers\Concerns\BuildsCategoryPlanningModal）を2つの画面で共通にした。
* テスト：tests/Feature/Push/CategoryListTest.php（test_category_planning_popup_from_list_panel・test_new_category_from_list_panel）・Categories/CategorySuggestionTest.php。

**D-155-03 記事の企画の画面から、子カテゴリの部分を外す**
* 利用者の指示（2026-12-06）。足りない子カテゴリの案は、子カテゴリ案一覧（D-154-03）に切り出したため、記事の企画の画面は記事の案だけを扱う。形は確認画面 mock-topics の「案：記事の企画」のとおり。後で、子カテゴリ案のように整える予定。
  * 「AIで企画する」：単位の選択（子カテゴリの、まだ記事にしていない内容／親カテゴリの、足りない子カテゴリ）をなくし、いつも記事の案で送る。カテゴリの選ぶ欄は、子カテゴリを親カテゴリの名前ごとにまとめ（親カテゴリそのものは選べない）、子カテゴリのないカテゴリはそのまま選べる。記事種類の指定の「?」から「足りない子カテゴリの案では、使いません。」を外した。
  * 確認待ちの表は「確認待ちの記事の案」にし、記事の案だけを出す（子カテゴリの案の行と、その下の最初に書く記事の案の行は出さない）。案の列の名前は「記事の案」。
  * 上のリンクに「子カテゴリ案一覧」を足した（確認画面の「カテゴリの企画」にあたる）。
* 送り先（topics.store）の単位「親カテゴリの、足りない子カテゴリ」は、子カテゴリ案一覧・カテゴリ一覧の「企画」が使うため残す。見送り（topics.review）も子カテゴリ案詳細で使う。
* 合わせて直したリンク（子カテゴリの案が記事の企画の画面に出なくなったため）：AI の実行の結果の案内（子カテゴリの案のときは「子カテゴリ案一覧」へ）、アクティビティログの子カテゴリの案の行（「子カテゴリの案を作成」など。子カテゴリ案詳細へ）、カテゴリの立ち上げの「足りない子カテゴリを企画する」と、加えられる子カテゴリがないときの案内（子カテゴリ案一覧へ）。
* 確認画面で「あとで検討する」とした点（最初に書く記事の案の扱い・AI の実行モードを分けるか など）は、まだ決めていない。本番に残っている、子カテゴリの案の下の最初に書く記事の案（確認待ち）は、どの画面にも出ない（D-149-01 から、AI は出さなくなった）。
* テスト：tests/Feature/Topics/TopicPlanningTest.php（test_planning_screen_handles_only_article_suggestions）。

### 項目156：記事の企画に記事の案の一覧を足し、「AIで企画する」をポップアップにする（2026-12-06）

**D-156-01 記事の企画に、記事の案の条件パネル＋一覧パネルを足す**
* 利用者の指示（2026-12-06）。D-155-03 で、本番の記事の案（子カテゴリの案の下の、最初に書く記事の案。確認待ち95件。単独の記事の案は0件）がどの画面にも出なくなったため、「確認待ちの記事の案」パネルの上に、一覧の共通ルール（3-9）の条件パネルと一覧パネルを置いた。案の表（topic_suggestions）には変更履歴のテーブルがないため、変更履歴パネルは出ない。
* 行：選択中のブログの記事の案（type=article）。子カテゴリの案に付いている最初の記事の案も出す（どの子カテゴリの案のものかは、表示項目「子カテゴリの案」で出せる）。最初は、状態が確認待ちだけ。並べ替えていないときは、確認待ちの表と同じく、カテゴリ → 優先度 → 作った順。
* 最初の設定：ID・カテゴリ（検索可）・記事の案（検索可）・キーワード・記事種類・優先度（検索可）・状態（検索可）・作成日時。一覧の定義は App\Support\ListSettings\Definitions\TopicSuggestionList（キー topic-suggestions）。
* 一覧パネルのアイコンは、AI（企画。D-156-02）→ DB → 表示項目。
* 「確認待ちの記事の案」「採用した記事の案」のパネルは、残す。利用者は、条件の指定で確認待ち・採用を見られるため2つのパネルをなくす案を出したが、
  記事の案は、今は親カテゴリ（category_id）と子カテゴリの案（parent_suggestion_id）を持ち、WordPress に作った子カテゴリを持たない。
  今後、記事の案は WordPress に反映済みの子カテゴリに対して出す形に変わるため、扱いを検討してから決める（利用者の判断。2026-12-06）。
  「採用」「見送り」・「この案で新規記事を作る」は、それまで2つのパネルに残す。パネルをなくすときは、子カテゴリ案詳細と同じ形の記事案詳細を作り、そこに置く（利用者の判断）。
  それまで、一覧の ID は DB確認の詳細を開く。

**D-156-02 記事の企画の「AIで企画する」を、子カテゴリの企画と同じ形のポップアップにする**
* 利用者の指示（2026-12-06）。AI の作業の指示は、共通のポップアップ（partials/ai-modal。D-150-01）を使う。画面の上の「AIで企画する」の欄をなくし、一覧パネルの AI のアイコン（ツールチップ「企画」）から開くポップアップ「記事の企画」にした。
* 「実行方式」の枠から下（手動実行・API実行・モデル・推論の深さ・Web検索・補足の文・実行／キャンセル）は、子カテゴリの企画と同じ部品のまま。画面ごとの項目（topics/partials/planning-fields）だけを、カテゴリ（子カテゴリを親の名前ごとにまとめる）・記事種類の指定・補足にした。子カテゴリの企画のポップアップは変えていない。
* 補足の文は「Web検索ありの API 実行で、1回あたり約 $0.05 です。結果は「確認待ちの記事の案」に届きます。」。
* 入力の誤りのときは、ポップアップを開いて中に誤りを出す（_form は topic-planning）。
* 「AIを使わない手がかり」の「このカテゴリを企画する」（topics.index の category_id）から開いたときは、そのカテゴリを選んでポップアップを開く（partials/ai-modal の $autoOpen を足した）。

**D-156-03 DB のアイコンは、案の種類（type）も開く先の条件にする**
* 利用者の指示（2026-12-06）。子カテゴリの案と記事の案は、同じ表（topic_suggestions）で type（category：子カテゴリの案、article：記事の案）を分けている。子カテゴリ案一覧の DB のアイコンは、種類が子カテゴリの案、記事の企画の一覧パネルの DB のアイコンは、種類が記事の案で、DB確認の一覧を開く。
* 一覧の定義に carriedFilters（scope で決まった値に絞っている列を、開く先の条件にする）を足し、ListTable::carryUrl で、検索条件の引き継ぎ（D-153-16）に加える。開く先に、その項目がない・検索できないときは付けない。変更履歴パネルからは付けない。
* テスト：tests/Feature/Topics/TopicPlanningTest.php（test_article_suggestion_list_and_planning_popup・test_planning_screen_handles_only_article_suggestions）。

**D-156-04 記事の企画の画面の名前を「記事案一覧」にし、説明の文と上のリンクの名前を整える**
* 利用者の指示（2026-12-06）。/topics の画面の見出しを「記事の企画」から「記事案一覧」にした（ドロワーの題名も見出しから取るため同じになる）。一覧の定義の名前も「記事案一覧」にし、表示項目のポップアップの題名は「記事案一覧表示項目」。
  * ほかの画面からこの画面を開くリンクの名前も「記事案一覧」にした（カテゴリの立ち上げの2画面・AI の実行の結果の案内）。メニュー（ダッシュボードのリンク）の名前「記事の企画」と、「企画」のポップアップの題名「記事の企画」は変えていない。
* 「記事の企画」のポップアップから、カテゴリの説明の「（子カテゴリを選びます。子カテゴリのないカテゴリは、そのまま選べます）」と、補足の文の「結果は「確認待ちの記事の案」に届きます。」を外した。
* 上のリンクの名前から「へ」を外した：子カテゴリ案一覧の「カテゴリ一覧」、子カテゴリ案詳細の「子カテゴリ案一覧」。
* テスト：tests/Feature/Topics/TopicPlanningTest.php・Categories/CategorySuggestionTest.php。

### 項目157：子カテゴリの案の最初の記事の案と、カテゴリの立ち上げをなくす（2026-12-06）

**D-157-01 子カテゴリの案に付けていた最初の記事の案を見送りにし、案を結ぶ列をなくす**
* 利用者の判断（2026-12-06）。記事の案は、今後、WordPress に反映済みの子カテゴリ（BlogOS のカテゴリ）に対して出す。その記事の案は category_id にその子カテゴリが入るため、「どの子カテゴリの記事の案か」は category_id で分かり、子カテゴリの案と記事の案を結ぶ parent_suggestion_id は値が入らなくなる。
* 本番で parent_suggestion_id に値があったのは、以前の AI の出力（D-149-01 で出さなくなった）の、子カテゴリの案の下の最初の記事の案（確認待ち95件。category_id は親カテゴリ）だけだった。子カテゴリがまだない前提の案のため、生かさず、全て見送りにする（子カテゴリを登録した後、記事の企画をし直す）。
* 合わせて、「登録」（D-152-01。2026-12-01）より前の「採用」で採用にしていた子カテゴリの案（本番は「ピボットテーブル」の1件。カテゴリは作られていない）を、確認待ちに戻す（確認した人・日時も空にする）。今は「登録」でカテゴリを作ったときだけ採用になる。
* データの直しは、マイグレーション（2026_12_06_000001_remove_category_launches）の最初に行う（利用者が実行する）。
* 消した処理：子カテゴリの案を見送ると最初の記事の案も見送る処理、AI の出力の first_articles の読み取りと記事の案の作成、確認待ちの表・置き換えの条件の parent_suggestion_id。

**D-157-02 カテゴリの立ち上げ（D-41）をなくす**
* 利用者の判断（2026-12-06）。子カテゴリは、子カテゴリ案一覧の「企画」→ 子カテゴリ案詳細の「登録」で WordPress に作る（記事が0件のカテゴリはブログに出さないため、記事の準備の前に作ってよい）。カテゴリの立ち上げ（親カテゴリの下に子カテゴリを立ち上げ、記事の企画 → 記事・子ロードマップの編集案 → 公開 → 親ロードマップまでを進める）は使わない。
* 本番の立ち上げのデータは0件（立ち上げ・子カテゴリ・結び付いた案・編集案・AI の実行のどれも0件）で、失うデータはない。
* なくしたもの：
  * 画面：カテゴリの立ち上げ（/launches・/launches/{id}）と送り先（9本）、メニューの「カテゴリの立ち上げ」、記事案一覧の上のリンク。
  * 処理：CategoryLaunchController・CategoryLaunchService・CategoryLaunchPublishService・CategoryLaunch・CategoryLaunchChild、AI の実行の「立ち上げの子の値」（記事の企画の指示文・結果の保存・編集案との結び付け）、アクティビティログの「カテゴリの立ち上げを開始」、DB確認の説明。
  * テーブル：category_launches・category_launch_children。
  * 列：topic_suggestions の launch_child_id・article_generation_id、article_drafts の category_launch_child_id・wordpress_parent_id（固定ページの編集案の親のページ。立ち上げの子ロードマップだけが値を入れていた。利用者の判断で一緒に消す。反映の処理の、この列を見る分岐も消した）。
* 残したもの：topic_suggestions.article_draft_id（「この案で新規記事を作る」で作った編集案。収益記事のリンクの処理でも使う）。
* 内部リンクの確認の画面の「カテゴリのロードマップのページがありません。カテゴリの立ち上げで作ってください」は「（カテゴリのロードマップのページがありません）」にした（ロードマップのページの作り方は、まだ決めていない）。
* 品質基準（resources/quality/blogs/si-note/article-types.md の nav.child）の「ロードマップを作るのは、カテゴリの立ち上げで行う」は、記事の品質の文書のため、ここでは変えていない（要確認）。
* テスト：tests/Feature/Topics/TopicPlanningTest.php（test_category_planning_creates_only_category_suggestions など）。CategoryLaunchTest・CategoryLaunchPublishTest は消した。マイグレーションは、テスト用の DB で、1つ戻して古い形のデータを入れ、流し直して確かめた。

### 項目158：記事案詳細（2026-12-06）

**D-158-01 記事案詳細を作り、記事案一覧の ID から開く**
* 利用者の指示（2026-12-06）。記事案一覧の一覧パネルの ID は、DB確認の詳細を開いていた（D-156-01 で、記事案詳細を作るのを、確認待ち・採用のパネルをなくすときまで見送っていたため）。子カテゴリ案詳細（D-154-03）と同じ形の記事案詳細（/topics/{id}。topics.show）を作り、ID からそこを開くようにした。
* 「詳細」パネルに、記事の案の項目を項目名と値の表で出す（ID・カテゴリ・記事の案・スラッグ・メインキーワード・サブキーワード・検索意図・記事種類・細分類・ロードマップのステップ・（収益記事の案のときだけ）比べる教材・リンクを置く集客記事・優先度・理由・重複の可能性・根拠・状態・作った編集案・AI の生成・採用・見送りにした人と日時・作成日時・更新日時）。題名の行の右端は DB のアイコンだけ（編集・削除はなし）。
* 表の下の右端（.panel-actions）に、「この案で新規記事を作る」（確認待ち・採用の案。開くだけのため、アイコンなし）と、「採用」「見送り」（確認待ちの案だけ。記事案一覧の確認待ちの表と同じ送り先 topics.review。送った後は、この画面に戻る）。
* 記事案一覧の「確認待ちの記事の案」「採用した記事の案」のパネルは、D-156-01 のとおり、まだ残す。
* アクティビティログの記事の案の行も、記事案詳細を開くようにした。子カテゴリの案・ほかのブログの案は開けない（404）。
* テスト：tests/Feature/Topics/TopicPlanningTest.php（test_article_suggestion_detail）。

### 項目159：記事案一覧のパネルの整理と、画面・リンクの名前（2026-12-06）

**D-159-01 記事案一覧の「確認待ちの記事の案」「採用した記事の案」のパネルをなくす**
* 利用者の指示（2026-12-06）。記事案詳細（D-158-01）に「採用」「見送り」・「この案で新規記事を作る」を置いたため、D-156-01 で残していた2つのパネルをなくした。確認待ち・採用の案は、一覧パネルの状態の条件で見る。
* 確認待ちのパネルの1行の部品（topics/partials/row）は、使うところがなくなったため消した。
* 確認待ちのパネルで、収益記事の案に比べる教材がないときに出していた赤の「なし（先に教材を登録・調査してください）」は、記事案詳細の「比べる教材」の行に移した。

**D-159-02 画面のパネルの「全画面で開く」をアイコンにする**
* 利用者の指示（2026-12-06）。右から出る画面のパネルの右上の文字のリンク「全画面で開く」を、四隅に向く矢印のアイコン（BlogOS で描いた SVG）にし、再読み込みのアイコンと閉じる（×）の間に置いた（以前は左端。D-112-01）。
* 形は再読み込みと同じ枠（btn-secondary・panel-icon-button。リンクのため panel-icon-link）。ツールチップは「全画面で開く」。

**D-159-03 投稿詳細・固定ページ詳細の上のリンク**
* 利用者の指示（2026-12-06）。上のリンク「一覧に戻る」を「投稿一覧」「固定ページ一覧」にし、「DBの値と変更履歴」をなくして、「詳細」パネルの題名の行の DB のアイコン（BlogOS の DB の投稿・固定ページの詳細。ツールチップ「DB（投稿詳細）」「DB（固定ページ詳細）」）にした（カテゴリ詳細と同じ。D-143-02）。
* アイコンは削除（ごみ箱）の右（モード → DB の順。D-153-01）。WordPress 側で削除済みでごみ箱を出さないときも、DB のアイコンは出す（BLOGOS_UI 2-5）。

**D-159-04 上のリンクの末尾の「へ」「に戻る」を外す**
* 利用者の指示（2026-12-06）。次のリンクの名前を変えた。
  * 「XServer情報へ」→「XServer情報」（BlogOS の DB・WordPress の DB のテーブルの一覧。D-131-02）
  * BlogOS の DB のテーブルの詳細の「（テーブルの日本語名）一覧へ」→「（テーブルの日本語名）一覧」（全てのテーブル。利用者が挙げた「編集案の変更履歴一覧へ」「編集案一覧へ」「ブログ一覧へ」「アフィリエイトのプログラム一覧へ」は、この1つの部品から出しているため。D-132-03）
  * 「教材一覧に戻る」→「教材一覧」（教材の6画面）、「画像一覧に戻る」→「画像一覧」（画像詳細・カテゴリごとのアイキャッチ）
* WordPress の DB のテーブルの詳細の「（テーブルの日本語名）一覧へ」も、「（テーブルの日本語名）一覧」にした（D-159-07）。

**D-159-05 トップページのリンクと、教材・提携の画面の名前**
* 利用者の指示（2026-12-06）。トップページの記事のパネルの「反映記録」を「WordPress反映履歴」、「記事の企画」を「記事案」にした。収益のパネルの「教材の案の確認」を「教材案」、「アフィリエイトのプログラム」を「アフィリエイト提携先」にし、状態の「教材・提携」パネルのリンクも「アフィリエイト提携先」にした。
* 画面の名前（見出し）：「教材の案の確認」を「教材案一覧」、「アフィリエイトのプログラム」を「アフィリエイト提携先一覧」にした。
* トップページのリンクの名前は、音声で開ける画面の名前（VoiceTools）にも使う。

**D-159-06 履歴の7画面の名前と、一覧のパネルの題名**
* 利用者の指示（2026-12-06）。次の画面の名前（見出し）に「一覧」を付け、一覧のパネルの題名を「一覧」にした（ほかの一覧の画面と同じ。BLOGOS_UI 3-9）。表示項目のポップアップの題名（「○○一覧表示項目」）は、もとから「○○一覧」だったため変わらない。
  * ログイン履歴（ログインの記録）・Googleとの同期履歴（取得の記録）・PageSpeed Insightsとの同期履歴（測定の記録）・OpenAI API料金表との同期履歴（料金表の変更の記録）・定期実行履歴（実行の記録）・お知らせ履歴（お知らせの記録）・WordPressとの同期履歴（同期の記録）
* ヘッダーのメニューの「履歴」の項目の名前は、指示の対象外のため変えていない（要確認）。
* テスト：tests/Feature/Topics/TopicPlanningTest.php、Articles/ArticleScreensTest.php、VoiceTest.php、BlogOsDbTest.php、WordPressDbTest.php、履歴の各画面のテスト。

**D-159-07 残っていた上のリンクの名前と、古い画面の名前のリンク**
* 利用者の指示（2026-12-06）。リンクの名前を、開く画面の名前にした。
  * 末尾の「へ」「に戻る」を外した：WordPress の DB のテーブルの詳細の「（テーブルの日本語名）一覧」、投稿一覧・固定ページ一覧の「固定ページ一覧」「投稿一覧」、カテゴリ詳細の「カテゴリ一覧」、ブログ詳細の「ブログ一覧」、教材の案の詳細の「教材案一覧」（以前は「教材の案の一覧に戻る」）。
  * 古い画面の名前：「教材の案の確認」（教材一覧・教材の画面・教材を探す画面・AI の生成の結果のリンクと、画面の案内・メッセージ）を「教材案一覧」に、教材一覧の「アフィリエイトのプログラム（提携の状態）」と、お知らせの「アフィリエイトのプログラムを確認する」を「アフィリエイト提携先一覧」にした。アフィリエイト提携先の登録ポップアップの説明の画面の名前も変えた。
* 「編集案に戻る」「記事に戻る」「WordPress API情報に戻る」「（種類）の一覧に戻る」（WordPress API情報の詳細）は、指示の対象外のため変えていない（要確認）。
* テスト：tests/Feature/Articles/ArticleScreensTest.php、Push/CategoryListTest.php、WordPressDbTest.php。

### 項目160：アフィリエイト提携先の一覧と詳細（2026-12-07）

**D-160-01 アフィリエイト提携先一覧を、表示するだけの一覧と詳細に分ける（確認画面で確かめる段階）**
* 利用者の指示（2026-12-07）。アフィリエイト提携先一覧は、一覧パネルの行ごとに名前・教材の種類・状態・メモを書き換えて「保存」していた（D-33-08）。カテゴリ一覧・カテゴリ詳細（D-143・D-153）と同じ形にし、一覧は表示するだけにした。
* 一覧（/materials/programs）：条件パネルと一覧パネルを、表示項目の設定をする共通の部品（partials/list/filter-panel・list-panel）で出す。一覧の定義は App\Support\ListSettings\Definitions\AffiliateProgramList（一覧のキー affiliate-programs）。
  * 行：選択中のブログのプログラム。並べ替えていないときは、ASP・名前の順（以前の並び）。
  * 最初の設定：ID・名前（検索可）・識別子・教材の種類・状態（検索可）・教材（教材の数）・記事（記事の数）・リンクの確認・確かめた日時。ASP（識別子の頭でわかる）とメモは最初の設定から外した（表示項目のポップアップで足せる）。
  * 教材・記事の数は、教材のリンクと記事の本文のリンクを読んで数えるため（SQL では数えられない）、表に出す行の分だけ読む。並べ替え・検索はできない。
  * 提携中でない（申請中・否認・提携終了の）プログラムで、記事にリンクが残っている行は赤（row-error）。
  * 題名の行の右端は、新規（＋。メニューの「設定 → アフィリエイト提携先を登録」と同じポップアップ）→ DB（BlogOS の DB の affiliate_programs の一覧）→ 設定（歯車）。
  * 一覧の上の「提携終了の疑いがあるプログラム」「提携中でないプログラムのリンクがある記事」・未登録のプログラムの知らせ・2つのボタン（記事のリンクから登録・リンクを今すぐ確かめる）は、以前のまま。プログラムの名前から詳細を開けるようにした。
* 詳細（/materials/programs/{id}。materials.programs.show）：上のリンクは「アフィリエイト提携先一覧」。
  * 「詳細」パネル：名前・ASP・識別子・教材の種類・状態（変えた日）・メモ・リンクの確認（結果・日時・説明・確かめたリンク）。題名の行の右端に、編集・DB（affiliate_programs の詳細）のアイコン。プログラムを消す機能はないため、削除のアイコンはない。
  * 編集のアイコンで、アフィリエイト提携先のポップアップ（materials/programs/modal）を編集のモードで開く。送る項目は以前の行の「保存」と同じ（名前・教材の種類・状態・メモ・教材の種類もそろえる）。ASP・識別子は、記事のリンクとつなぐ印のため変えられない（値だけ出す）。メモは、今のメモを全部見られるよう複数行の欄にした（新規のモードは1行のまま）。更新の後は詳細に戻る。入力の誤りは、ポップアップを開いたままにして中に出す（_form は affiliate-program-edit）。
  * 「詳細」パネルの下に「教材」パネル（このプログラムのリンクを持つ教材。ID から教材の編集）と「記事」パネル（本文にこのプログラムのリンクがある記事。ID から投稿詳細・固定ページ詳細）。以前の一覧の「教材」「記事」の数の中身。共通の一覧パネルで出す（D-160-03）。
  * 提携中でないプログラムのリンクが記事に残っているときは、上に赤の文を出す。
* 操作の記録（ActivityLogService）の、プログラムの登録・リンクの確認の行から開く画面を、一覧から詳細にした。
* テスト：tests/Feature/Materials/AffiliateProgramTest.php、ListPanelTest.php。

**D-160-02 トップページの「教材・提携」パネルの「問題なし」の判定（現状の確認。要確認）**
* 利用者の質問（2026-12-07）。本番でトップページの「教材・提携」パネルが「問題なし」なのに、アフィリエイト提携先一覧には「提携中でないプログラムのリンクがある記事」が出ている。
* 今の判定（DashboardDataService の affiliateSuspects → DashboardStatusService::affiliate）：状態が提携中・未確認のプログラムのうち、週1回のリンクの確認（D-33-09）の結果が「提携終了の疑い」の数だけを見る。1件以上なら要対応、0件なら「問題なし」。トップページのお知らせ（NoticeService）も同じ数を使う。
  * 提携終了・否認・申請中にしたプログラムは、リンクの確認の対象から外れ、数えない。そのため、人が提携終了にしたプログラムのリンクが記事に残っていても「問題なし」になる。
* 本番の状態（2026-12-07 に読み取りだけで確認）：提携終了の DMM WEBCAMP（moshimo:1000）のリンクが、公開中の投稿 106件・固定ページ 8件・下書き 1件に残っている。教材の #20・#23（スクール。状態は使用中）がこのプログラムのリンクだけを持ち、紹介に使えない。リンクの確認は毎週動いていて（最後は 2026-11-30 06:45、4件）、提携終了の疑いは0件。
* 判定を変えるか、別の画面を用意するかは、利用者が決める（要確認）。今回はトップページの判定を変えていない。

**D-160-03 ページ送りのある表は、共通の一覧パネルにそろえる**
* 利用者の指示（2026-12-07）。アフィリエイト提携先詳細の「教材」「記事」のパネルが、一覧パネルと違う形（表示件数の行・ListPage のページ送り・アイコンなし）だった。一覧パネルと同じ形にそろえ、今後、新しくページ送りのある表を出すときも、この形にする（BLOGOS_UI 3-8）。
  * 15行分の高さで出し、超える分は表の中でスクロール（ページ送りは50件ずつ）。表の上に「全○件」、表の下の左端に「全○件中 a〜b件を表示」、同じ行の右端にページ送り。題名の行の右端に設定（歯車）と DB のアイコン。
* アフィリエイト提携先詳細の「教材」「記事（投稿）」「記事（固定ページ）」のパネルを、共通の一覧パネル（partials/list/list-panel）にした。一覧の定義は ProgramMaterialList・ProgramPostList・ProgramPageList（キー program-materials・program-posts・program-pages）。
  * 行の集まりは、教材のリンク・記事の本文のリンクを読んで決めるため（SQL の条件で表せない）、コントローラーで ID を集めて一覧の定義に渡す。
  * 一覧は1つのテーブルだけを扱うため、記事は投稿と固定ページの2つのパネルに分けた（以前は1つの「記事」パネル）。
  * 「検索条件」の表は「アフィリエイト提携先：名前」。条件パネル・変更履歴パネルは出さない（カテゴリ詳細の関連記事と同じ。D-154-02）。
  * DB のアイコンは、BlogOS の DB の素材（materials）・投稿・固定ページの一覧を、そのパネルの行の ID の集まりを条件にして開く。そのため、一覧の主キーの項目の条件に、範囲のほかに ID の並び（f[base.id][]）を受け取れるようにした（ListTable::idSetFilter。「検索条件」の表には ID を全部並べる）。
* カテゴリ詳細の関連記事は、DB のアイコンを出さないまま（D-154-02。そろえるかは要確認）。以前の表示件数の行（partials/history-count）の表（タイトル・メタディスクリプションの改善の候補・教材一覧・カテゴリごとのアイキャッチ・記事の実績と次にやることなど）は、今回は移していない。
* テスト：tests/Feature/Materials/AffiliateProgramTest.php、ListPanelTest.php、ListSettingsTest.php。

### 項目161：タグ一覧とタグ詳細（2026-12-07）

**D-161-01 タグ一覧・タグ詳細を、カテゴリ一覧・カテゴリ詳細と同じ形で作る**
* 利用者の指示（2026-12-07）。カテゴリ一覧（/categories）・カテゴリ詳細（/categories/{id}）と同じ作りで、タグ一覧・タグ詳細を作った。タグの企画の機能はまだないため、企画（AI）のアイコンは出さない。
* 以前のタグの画面は、詳細と更新・削除だけ（/terms/tags/{id}/edit。メディアと同じ TermController・terms/edit。一覧はなく、ほかの画面からのリンクもなかった）。カテゴリと同じく /tags の下にまとめ（Tags\TagController）、/terms はメディアだけにした。
  * 一覧 GET /tags（tags.index）、詳細 GET /tags/{id}（tags.show）、新規の登録 POST /tags、更新 PUT /tags/{id}、削除 DELETE /tags/{id}。以前の /terms/tags/… は、もうない。
* タグ一覧：見出しは「タグ」（カテゴリ一覧の見出し「カテゴリ」と同じ形）。上のリンクはない。条件パネルと一覧パネル（表示項目の設定。一覧の定義は TagList、キー tags）。
  * 最初の設定は ID・名前（検索可）・スラッグ・記事（記事の数。WordPress で削除された投稿を除く）。並べ替えていないときは名前の順（タグには親子がない）。ID からタグ詳細を開く。
  * 一覧パネルの右端は 新規（＋）→ DB（BlogOS の DB のタグの一覧。検索条件を引き継ぐ）→ 設定。下に変更履歴パネル（tag_histories）。
  * 新規（＋）で、タグのポップアップを新規のモードで開く（名前・スラッグ・説明。カテゴリのポップアップから親カテゴリを除いた形）。承認すると WordPress にタグを作り（反映記録に残す。TermPushService::createTag）、タグ詳細へ移る。同じスラッグのタグがあれば作らない。
* タグ詳細：見出しは「タグ：名前」、上のリンクは「タグ一覧」。
  * 「詳細」パネル（名前・スラッグ（タグのページの URL）・説明）。右端は 編集 → 削除 → DB（BlogOS の DB のタグの詳細。「DB（タグ詳細）」）。WordPress 側で削除済みなら、編集・削除のアイコンは出さない。
  * 編集のポップアップ：カテゴリと同じ（画面を開いた時点の値で競合を確かめる。スラッグを変えるときは警告と確認のチェック。タグのスラッグは記事の URL に入らないため、記事の URL の件数は出さない）。更新すると反映記録へ移る。
  * 削除のポップアップ：共通の削除のポップアップ（題名「タグ #WordPress ID」、名前・スラッグ、関連している投稿の数。WordPress ID を入れて確かめる）。
  * 「関連記事」パネル：このタグが付いた投稿（一覧の定義は TagArticleList、キー tag-articles。カテゴリ詳細の関連記事と同じ）。ページ送りのある表のため、設定に加えて DB のアイコンも出す（D-160-03。BlogOS の DB の投稿の一覧を、この投稿の ID の集まりで開く）。カテゴリ詳細の関連記事には DB のアイコンがない（D-154-02。そろえるかは要確認）。
* トップページの入口の「記事」に「タグ」を足した（「カテゴリ」の次。DashboardLinks。新しい画面の入口はここに足す決まり）。メニューには足していない。
* WordPress を変える送るボタンは、タグのポップアップの「登録」とタグ詳細の編集の「更新」を足して11個（ButtonIconTest）。
* テスト：tests/Feature/Push/TagScreensTest.php（新規）、ListPanelTest.php、ListSettingsTest.php、PagesSmokeTest.php、ButtonIconTest.php。

### 項目162：変更履歴パネルは直近7日（2026-12-07）

**D-162-01 DB確認の画面でない画面の変更履歴パネルは、更新日時が直近7日の行だけを出す**
* 利用者の指示（2026-12-07）。条件パネル・一覧パネル・変更履歴パネルの形の画面（D-153-12）のうち、DB確認の画面（/database/ の中）でない画面の変更履歴パネルは、更新日時が直近7日の行だけを出す。直近の履歴はその画面で、全ての履歴は DB確認の画面で見る、という形にそろえる。
* 直近7日：今日を含む7日（日本時間の日付。例：今日が 2026-12-07 なら 2026-12-01〜2026-12-07）。日本時間の始めの日の0時〜今日の23時59分59秒を、UTC で保存している更新日時（changed_at）の範囲にする（一覧の日時の範囲の条件と同じ扱い）。
* 「検索条件」の表：元の一覧の検索条件（今まで通り）の最後に「更新日時：a〜b」を出す（この変更履歴パネルの中だけ。一覧パネルには出さない）。
* DB のアイコン：開く先の DB確認の変更履歴のテーブルの一覧に、元の一覧の条件に加えて、更新日時（changed_at）の範囲の条件を引き継ぐ（開く先の「検索条件」の表に changed_at として出る。開く先の条件パネルに changed_at の欄がないときは、欄にない項目の条件として残る）。
* DB確認の画面（BlogOS の DB の一覧の下の変更履歴パネル）は、日数で絞らず、全ての履歴を出す（今まで通り）。
* 対象は、変更履歴パネルを出す今の画面（ブログ一覧・投稿一覧・固定ページ一覧・編集案一覧・カテゴリ一覧・タグ一覧）。共通の部品（HistoryList・ListTable::carryUrl）で決めるため、画面ごとの書き換えはない。共通の形への移行を保留にしている画面は、今回も対象外。
* 実装：App\Support\ListSettings\Definitions\HistoryList（RECENT_DAYS・recent()・scope・fixedConditions）、App\Support\ListSettings\ListTable::carryUrl。BLOGOS_UI 3-9。
* テスト：tests/Feature/ListHistoryPanelTest.php（今の時刻を 2026-12-05 に固定。直近7日の境目・検索条件・DB のアイコンの引き継ぎ・DB確認の画面は全て）、tests/Feature/Push/CategoryListTest.php（一覧パネルに「検索条件」を出さないことを、一覧パネルの中だけで確かめる）。

### 項目163：画面を移るときのロード中の表示（2026-12-07）

**D-163-01 リンクを押す・フォームを送ると、画面全体を薄くし、青のロード中の動きを出す**
* 利用者の指示（2026-12-07）。一覧の表示項目の設定などで画面が開くまでに数秒かかり、押しても反応がないように見えるため。リンクを押して別の画面へ移るときに、画面全体を薄くし、ロード中の動きを青で出し、移る先の画面が開いたら消す。見本（確認画面の loading-preview.html）で見た目を確かめてもらい、「薄く」は黒で暗くする形でよいとなった。
* フォームの送信も対象にした：送ったあとは、処理が終わると同じ画面（または移る先の画面）にメッセージを出す作り（画面を読み込み直す）で、終わるまで画面が反応しないように見えるのは同じため（利用者の指示）。検索（GET）も、form.submit() で送るもの（メニューの即時実行・選ぶ欄を変えたら送るものなど）も出す。
* 見た目：画面全体を rgba(0,0,0,0.6) で覆い、真ん中に青（#4fd3ff・光をにじませる）の動き（逆向きに回る2つの輪と、脈打つ中心の点。BlogOS のアイコンのアークリアクターに合わせた形）。文字は出さない。パソコンは 76px、スマホの幅は 56px。ポップアップ・ツールチップより上に出す。動きを減らす設定の利用者には、ゆっくり回す。
* 出すとき：押してすぐ（すぐに開く画面で一瞬暗くなるのが気になる場合は、少し待ってから出す形にする。利用者が使ってみて決める）。
* 出さないとき：別のタブで開くリンク・ダウンロード・同じ画面の中の移動・ほかのサイト・Ctrl などを押しながら・中ボタン・ほかの処理が止めたもの（トップページのリンクを画面のパネルで開く・ポップアップを開く・送る前の確認で「キャンセル」）・data-no-loading の中。ほかの処理が止めたかを見てから決めるため、window で受ける。
* 消すとき：移る先の画面が開いたとき（画面が置き換わる）。「戻る」で戻ったとき（pageshow。ブラウザが覚えている前の画面が薄いまま出るのを防ぐ）。画面が移らないまま2分たったとき（念のため。AI の実行など時間のかかる処理の途中では消さないよう長めにした。見本では10秒と書いていたが、フォームの送信も対象にしたため変えた）。
* バックアップのファイルのダウンロードのリンク（サーバー情報）に download を付けた（画面を移らないため）。
* 実装：public/js/blogos.js（initPageLoading）、public/css/blogos.css（.page-loading）、resources/views/server/index.blade.php。BLOGOS_UI 1-1。
* テスト：tests/Feature/PageLoadingTest.php（新規）。出す・出さないの動きは、ブラウザで確かめた（確認画面 r89）。

**D-163-02 画面のパネルを開くとき・パネルのパンくずリストで戻るときも、ロード中の表示を出す**
* 利用者の指示（2026-12-07）。D-163-01 では、トップページのリンク（画面を移らず、右の画面のパネルに開く。D-59）と、パネルのパンくずリスト（D-75）は、ほかの処理がリンクの動きを止めて、パネルの中の画面（iframe）を開くため、ロード中の表示を出していなかった。どちらも、パネルの中の画面が開くまで反応がないように見えるため、出すようにした。
* 出すとき：BlogOS.openScreen（トップページのリンク・音声の操作から画面を開く）と、パンくずリストの前の画面のリンクを押したとき。D-163-01 と同じ表示（画面全体を薄くし、真ん中に青の動き）。
* 消すとき：パネルの中の画面が開いたとき（frame の load）・パネルを閉じたとき。念のため2分で消すのは D-163-01 と同じ。
* パネルの中の画面でリンクを押したとき・フォームを送ったときは、今まで通り、パネルの中の画面の中に出る（パネルの中の画面も同じ blogos.js で動く）。パネルの「読み込み直す」アイコンは、今回の対象外（変えていない）。
* 実装：public/js/blogos.js（BlogOS.openScreen・BlogOS.closeScreen・パンくずリストのリンク・frame の load）。BLOGOS_UI 1-1。
* テスト：tests/Feature/PageLoadingTest.php。動きは、ブラウザで確かめた（確認画面 r90。トップページのリンク・パネルの中の画面が開いたあと・パンくずリスト・パネルを閉じたあとを足して21の場合）。

**D-163-03 画面のパネルのロード中の表示は、パネルの中の画面の部分だけに出す。「読み込み直す」アイコンにも出す**
* 利用者の指示（2026-12-07）。D-163-02 では、トップページのリンク・パンくずリストのロード中の表示を、画面全体（左のアークリアクターと右のパネルの両方）に出していた。パネルの中の画面でリンクを押したとき（D-163-01）は、パネルの中の画面の部分だけに出るため、そちらに合わせて、パネルの中の画面の部分だけに出すようにした。
* 出す範囲：パネルの中の画面（iframe）の上だけ（パネルの見出しの行・パンくずリストの下）。パネル（.screen-drawer）の中に、ロード中の表示（.page-loading-inner）を置き、上の端を iframe の位置に合わせる。見た目（薄くする黒・青の動き）は D-163-01 と同じ。左のアークリアクターの側・ヘッダーは薄くしない。
* パネルの「読み込み直す」アイコン（D-112-01）も、読み込み直した画面が開くまで、同じ範囲に出すようにした（D-163-02 では対象外にしていた）。
* 消すとき：D-163-02 と同じ（パネルの中の画面が開いたとき・パネルを閉じたとき・念のため2分）。
* 実装：public/js/blogos.js（showDrawerLoading。出す先ごとに表示の要素を持つ）、public/css/blogos.css（.page-loading-inner）。BLOGOS_UI 1-1。
* テスト：tests/Feature/PageLoadingTest.php。動きは、ブラウザで確かめた（確認画面 r91。パネルの中にだけ出ること・パネルの中の画面とぴったり重なること・読み込み直すアイコンを足して30の場合）。

### 項目164：AI を2本で動かす・送る前の見積もり・稼働状況のパネル・検閲（2026-12-08）

トップページに、AI の役ごとの稼働状況（立案・執筆・検閲・採点・調査・作図・同期・会話）を出し、AI を同時に2本（音声を入れて3本）動かす、という利用者の方針（2026-12-08）。見た目は確認画面（ai-crew-preview.html）で確かめてもらった。進めるための3つ（列を分ける・送る前の見積もり・検閲）は、提案した推奨案のとおりに決まった。AI への指示の見直し（検閲を含めて質を高める）は、この実装の後に利用者と行う。

**D-164-01 AI の処理は、Queue「ai」に入れ、2本で動かす。同期などは別の1本**
* 今までは、裏の処理を1本（queue-worker.sh）で、AI・同期・Google の取得・定期実行・PageSpeed の順に処理していた。AI の記事改修（1件 約76秒）が続くと、同期も後ろで待たされていた。
* AI の API 実行の Job（RunAiApiJob・RunAiBatchItemJob・GenerateImageJob）は、Queue「ai」（config/blogos.php の ai.queue。.env の BLOGOS_AI_QUEUE）に入れる。scripts/xserver/queue-worker-ai.sh を2本（引数 1・2。flock の鍵はそれぞれ別）で動かし、空いている方が次の処理を取る（役ごとに列を固定すると、片方が空いているのに順番待ちが起きるため）。同期・Google・定期実行・PageSpeed は、今までどおり queue-worker.sh（default・pagespeed）が処理する。音声は Queue を使わない（今のまま）。合わせて最大3本（本番のプロセス数の上限 2000 を、読むだけで確かめた）。
* 本番の Cron に、queue-worker-ai.sh 1・2 の2つを足す（利用者の作業。BLOGOS_DEPLOYMENT.md 5章）。足すまでは、AI の実行が始まらない。ローカルは queue:work --queue=default,ai,pagespeed（composer dev も同じにした）。
* 同じ記事の改修を2本で同時に動かさない：記事改修の Job は、記事（新規記事の編集案は編集案）ごとの lock（App\Services\Ai\AiTargetLock）を取ってから動き、取れなければ1分後に回す（Job の tries は 30、例外は1回で失敗＝maxExceptions 1、時間切れは送り直さずに失敗＝failOnTimeout。料金がかかるため自動で再実行しない、は変えない）。まとめて実行では、lock は記事の処理の間だけ持ち、まとめて実行の完了・次の回の登録の前に外す（次の回の同じ記事が待たずに動けるように）。改修以外（品質診断・教材の調査など）は記録を足すだけのため lock を取らない。
* まとめて実行の記事を「終わった」にするのは、改修の後の検閲・診断まで終えてから（今までは改修が成功した時点で終わったにしていた。2本で動かすと、もう1本がまとめて実行を完了にし、次の回の対象を選ぶときに診断の前の記事が漏れるため）。まとめて実行の完了は、今までどおり条件付きの更新で1回だけ通る。
* 実装：app/Jobs/RunAiApiJob.php・RunAiBatchItemJob.php・GenerateImageJob.php、App\Services\Ai\AiTargetLock・AiBatchService（runItem・runClaimedItem）、scripts/xserver/queue-worker-ai.sh、config/blogos.php（ai.queue）、composer.json、画面の「ローカルでは queue:work」の案内。
* テスト：tests/Feature/Quality/AiConcurrencyTest.php（Queue の名前・同じ記事の改修は後に回す・診断の前は「実行中」のまま）。

**D-164-02 出力の上限を実行モードごとにし、送る前に1分あたりのトークン数を見積もって待つ**
* OpenAI は、1分あたりのトークン数の上限（TPM）の判定に「入力＋出力の上限の設定値」を見込む。出力の上限を一律 48,000 にしていたため、記事改修は1件で約11万と数えられ、2本で同時に動かすと上限（gpt-6-luna は 20万）を超える。
* 出力の上限は、実行モードごと（ai.api.max_output_tokens_by_mode）にした。本番の実績の最大（2026-12-08 に読むだけで確かめた）の約1.5倍：記事改修 30,000（実績 19,338）・品質診断 16,000（10,908）・管理情報の案 4,000（960）・教材の調査 8,000（4,103）・教材の候補探し 12,000（7,346）・図の作成 16,000（11,026）・記事の企画 24,000（14,061）・新規記事作成 32,000・検閲 12,000・SEO分析・構成作成 16,000。ないモードは今までの共通の上限（BLOGOS_AI_MAX_OUTPUT_TOKENS）。費用の上限の判定（今回の最大の費用）も、この上限で計算する。
* 送る前の見積もり（App\Services\Ai\AiTokenBudget）：見込み＝入力の文字数×0.65（本番の実績は1文字あたり約0.6トークン）＋出力の上限（＋Web検索を使う場合は 50,000。教材の調査の実績の入力は、指示文の約4倍）。直近1分に送った見込みの合計と足して、上限の80%を超えるなら、最も古い記録が1分を過ぎるまで待ってから送る。記録はモデルごと（上限がモデルごとのため）に cache に置き、2本が同時に記録しないよう cache の lock で守る。何も送っていなければ、1回で上限を超える見込みでも送る。待つ時間の合計は300秒まで（超えたら送る。上限に当たれば、今までどおり OpenAiClient が待って送り直す）。
* 上限は、OpenAI の応答の見出し（x-ratelimit-limit-tokens）を毎回記録して使う（利用の段階が上がっても、設定を変えずに済む）。まだ記録がなければ設定の値（ai.api.rate_limit.tokens_per_minute。.env の BLOGOS_AI_TOKENS_PER_MINUTE。既定 200,000）。
* 待っている間は、実行記録の始めた日時（started_at）を入れない（稼働状況のパネルで「順番待ち」と数える。二重の課金を防ぐ印は、待った後に付ける）。
* 実装：App\Services\Ai\AiTokenBudget・AiApiPolicy（maxOutputTokens・maxCost・assertCanRun）・AiRunService::runApi、App\Clients\OpenAi\OpenAiClient（tokenLimit）、config/blogos.php（ai.api.max_output_tokens_by_mode・ai.api.rate_limit）。テストは BLOGOS_AI_TOKENS_PER_MINUTE を大きくして待たないようにしている（phpunit.xml）。
* テスト：tests/Feature/Quality/AiConcurrencyTest.php（見込み・待つ秒数・待つ時間の上限・モデルごと・応答の見出しの上限・待ってから始めた日時を入れる）、AiApiTest・AiBatchTest・AiCreditTest（出力の上限が変わったため、費用の上限の値を直した）。

**D-164-03 トップページ（ironman）に、AI の稼働状況のパネルを出す**
* アークリアクターと状態のパネルの下に、役ごとのパネル（画像・状態・実行中と待ちの数）を左から 立案 → 執筆 → 検閲 → 採点 → 調査 → 作図 → 同期 → 会話 の順に並べる（記事を作る順）。見出しの行に「同時に動く数：AI x/2・会話 y/1」。
* 役と実行モード：立案＝記事の企画・構成作成・SEO分析・管理情報の案、執筆＝新規記事作成・記事改修、検閲＝検閲、採点＝品質診断、調査＝教材の調査・候補探し・見直し、作図＝図の作成・画像の生成、同期＝AI 以外の裏の処理（同期・Google・定期実行・PageSpeed。AI の同時に動く数には入れない）、会話＝音声の操作（ブラウザで分かるため、画面で切り替える）。
* 数え方（App\Services\Dashboard\AiCrewService）：実行中＝API 実行で OpenAI に送り始めたもの（started_at がある。Job の時間切れを過ぎたものは止まったとみなして数えない）、待ち＝まだ送っていないもの（Queue の順番待ち・1分あたりの上限での待ち）と、実行中のまとめて実行の待機中の記事。同期は jobs の Queue「ai」以外の処理中・開始待ち。
* 見た目：動いているパネルは、マウスを乗せたときと同じ見た目（背景の光・枠を流れる電気）をいつも出し、アークリアクターの外枠の下の縁からパネルの上の縁へ線を引いて電気を流す（パソコンの幅だけ）。休憩中・順番待ちのパネルは、ロード中の表示と同じ黒（rgba(0,0,0,0.6)）で暗くし、動かさない。休憩中は休憩の画像、順番待ちは役の画像のまま、文字「順番待ち」を金色で出す。8列 → 4列（1024px 以下）→ 2列（640px 以下）。ワイドモニターでの大きさの調整は、後で行う（利用者の指示）。
* 開いている間は、アークリアクターと同じ10秒ごとの読み直し（api.reactor.status に crew を足した）で切り替える。
* 画像は、利用者が用意した9枚（立案・執筆・検閲・採点・調査・作図・同期・会話・休憩）を 320px にしたもの（public/themes/ironman/images/crew/）。
* 実装：App\Services\Dashboard\AiCrewService、DashboardController・ReactorController、resources/views/themes/ironman/components/ai-crew.blade.php・dashboard/index.blade.php、public/themes/ironman/css/components/crew.css・js/dashboard/crew.js・js/script.js（blogos:reactor-status を知らせる）。
* テスト：tests/Feature/AiCrewTest.php（新規）。

**D-164-04 検閲：執筆の後に、書き方の決まりと文章の誤りを確かめ、指摘があれば執筆に戻す**
* 利用者の示した流れ（2026-12-08）：立案 → 執筆 → 検閲 → 採点。検閲か採点で NG なら執筆に戻す。検閲で見ること：文章としておかしな点がないか、表記の順番（この記事で分かること → 内容 → FAQ など）が合っているか、補足の位置が正しいか、など。
* 採点との分け方：採点（品質診断）＝内容の質、検閲＝書き方の決まりと文章の誤り。品質診断の項目（記事の型・用語の説明など）と重ならないようにした。
* 検閲は2段階。1）BlogOS の確認（App\Services\Quality\ArticleStructureChecker。料金なし。html-rules.md）：部品の並び（この記事で分かること → 情報の時点 → FAQ → まとめ → 次に読む記事 → 関連記事）・必ず置く枠（この記事で分かること・情報の時点・まとめ）・情報の時点がこの記事で分かることの直後か・補足が見出しの直後や本文の先頭にないか・同じ用語の補足が2つないか・h1・書きかけの印（TODO など。コードの中は除く）。投稿だけ（固定ページ・ロードマップは並びが違う）、HTML のルールのあるブログだけ。指摘があれば AI を使わずに戻す。2）AI の検閲（新しい実行モード proofreading・テンプレート proofreading.md 1.0.0。役割は「記事を校閲する編集者」）：誤字・脱字・不自然な文・表記の揺れ・文体の混在・部品の中身と位置（この記事で分かることと見出しの一致、補足が初めて出た箇所の直後か、FAQ の回答が結論から、まとめが本文の内容だけか）・見出しと本文のずれ。指摘ごとに重さ（高・中・低）を付けさせ、「高」「中」が1つでもあれば NG（AI の result ではなく指摘の重さで決める）。
* 戻すとき：指摘を、記事改修の「直すべき指摘」に差し替えて渡す（パラメータ「検閲の指摘」。人が提供した情報には出さない。評価の指摘ではないため、改修の指摘の記録 revision_findings には残さない）。改修範囲は軽微な改善。戻すのは、1回の執筆につき2回まで（ai.proofreading.max_returns）。上限まで直しても残った場合は、そのまま採点に進み、人が確認するようメッセージに残す。
* 行う場面：まとめて実行の記事改修の後（記事の再評価の繰り返しを含む。改修 → 検閲 → 採点）と、新規記事作成の API 実行の後。どちらも、その記事の処理の Job の中で続けて行う。AI 実行の画面からも、記事・編集案を選んで単発で検閲でき（編集案の画面に「AIで検閲する」）、結果の画面に指摘の表と「検閲の指摘で記事改修する」ボタンを出す。検閲は .env の BLOGOS_AI_PROOFREADING_ENABLED で止められる（テストでは、今までのテストの流れを変えないよう止めている）。
* 検閲の指摘で改修し直すと、編集案の AI 実行記録（ai_generation_id）は新しい改修に変わるため、まとめて実行では、改修した編集案を最初の改修の直後に決めて検閲・診断に渡し、次の回の対象を選ぶときは診断した編集案からも探す。
* 1つの Job で API を続けて呼ぶ（改修・検閲・改修のやり直し・診断）ため、AI の Job の時間切れを最大1時間（App\Support\AiJobTimeout。Queue の retry_after より短く）にし、retry_after の既定を 3900秒にした（D-24-04 の「最も長い Job より長く」に合わせる）。本番の .env で DB_QUEUE_RETRY_AFTER を決めている場合は、その値から100秒引いた長さになる。
* 実装：App\Enums\AiMode（Proofreading）、resources/ai/templates/proofreading.md、App\Services\Ai\ProofreadingService・AiOutputParser::proofreading・AiRunService（start・process・runApi）・PromptBuilder・AiBatchService（proofreadDraft）、App\Services\Quality\ArticleStructureChecker、AiGenerationController（reviseWithProofreading）・routes/web.php、resources/views/ai/generations/create・show、drafts/edit、config/blogos.php（ai.methods・ai.api.defaults・ai.proofreading）、config/queue.php、App\Support\AiJobTimeout。
* テスト：tests/Feature/Quality/ProofreadingTest.php（新規。BlogOS の確認・重さでの判定・改修 → 検閲 NG → 指摘での改修 → 検閲 OK → 採点・BlogOS の確認で戻す・戻すのは2回まで・止めたとき・新規記事作成の後・画面からの単発の検閲と改修）。

### 項目165：メニューとトップページの入口から、ほかの画面で開けるリンクを外す（2026-12-09）

**D-165-01 メニュー「設定」から「アフィリエイト提携先を登録」を外す。トップページの入口から「編集案」「教材案」を外す**
* 利用者の指示（2026-12-09）：同じ画面を開ける場所が、ほかにあるため。
* 「アフィリエイト提携先を登録」：アフィリエイト提携先一覧の一覧パネルの新規（＋）のアイコンで、同じ登録のポップアップを開ける（D-160-01）。D-63-20 のメニューの項目をなくす。ポップアップ（materials/programs/modal）は、今までどおり layouts/header から読み込む。
* 「編集案」（記事のパネル）：投稿一覧・固定ページ一覧の上のリンクから開ける。
* 「教材案」（収益のパネル）：教材一覧の上のリンクから開ける。
* 音声操作の「開ける画面」は、トップページの入口から作っているため、外した「編集案」「教材案」は App\Services\Voice\VoiceTools::EXTRA_SCREENS に置き、今までどおり声で開けるようにした。
* 実装：App\Support\MenuItems・DashboardLinks、resources/views/materials/programs/index・modal、layouts/header（説明の文だけ）、App\Services\Voice\VoiceTools。
* テスト：tests/Feature/ThemeTest.php（設定の中の順）・Materials/AffiliateProgramTest.php（メニューに出さない・一覧の新規のアイコン）・DashboardStatusTest.php。

### 項目166：ページ送りをいつも出す・履歴の画面の名前・アクティビティログの形・メニューのお知らせ履歴（2026-12-09）

**D-166-01 共通の一覧パネルのページ送りは、1ページに収まるときも「« 前へ 1 次へ »」で出す**
* 利用者の指示（2026-12-09）。今までは、50件より少ない（1ページに収まる）と「全○件を表示」だけで、ページ送りを出していなかった。
* 1ページのとき（0件を含む）は、「全○件を表示」と同じ行の右端に「« 前へ 1 次へ »」を出す。前へ・次へは押せない形（今の最初・最後のページと同じ）。
* 実装：resources/views/partials/list/pager.blade.php（共通の一覧パネルの全ての表に効く）。
* テスト：tests/Feature/Push/CategoryListTest.php（3件の一覧のページ送り）・ActivityLogTest.php。

**D-166-02 履歴の画面とブログの画面の名前から「一覧」を外す**
* 利用者の指示（2026-12-09）。D-159-06 で「○○一覧」にした履歴の画面などの名前を、次のとおりにする（D-101-02 の「一覧の画面は～一覧」の例外）。
  * ログイン履歴一覧 → ログイン履歴、WordPressとの同期履歴一覧 → WordPressとの同期履歴、Googleとの同期履歴一覧 → Googleとの同期履歴、PageSpeed Insightsとの同期履歴一覧 → PageSpeed Insightsとの同期履歴、OpenAI API料金表との同期履歴一覧 → OpenAI API料金表との同期履歴、定期実行履歴一覧 → 定期実行履歴、お知らせ履歴一覧 → お知らせ、WordPress反映履歴一覧 → WordPress反映履歴、ブログ一覧 → ブログ（トップページの管理のパネルのリンクの名前も「ブログ」）。
* 画面へのリンクの名前も合わせる（編集案一覧・編集案の画面の「WordPress反映履歴」、ブログの詳細の上のリンク「ブログ」）。メニューの項目の名前は変えない（すでに「一覧」を付けていない。お知らせはメニューでは「お知らせ履歴」のまま）。
* 表示項目のポップアップの題名は「画面の名前＋パネルの名前（一覧）＋表示項目」（D-153-14）のため、「ログイン履歴一覧表示項目」などは今のまま。お知らせだけ「お知らせ一覧表示項目」になる（App\Support\ListSettings\Definitions\NoticeList::title）。
* 実装：各画面の見出し（auth/login-histories・wordpress/sync-runs・google/fetch-runs・pagespeed/runs・ai/prices/history・scheduled-tasks/runs・notices・push-operations・blogs の index）、drafts/index・edit、blogs/show、App\Support\DashboardLinks。
* テスト：見出しを確かめている各テスト（LoginHistoryTest・ThemeTest・GoogleIntegrationTest・PageSpeedTest・AiPriceTest・ScheduledTaskTest・NoticeTest）。

**D-166-03 アクティビティログを「条件」パネル＋「一覧」パネルの形にする**
* 利用者の指示（2026-12-09）。ほかの一覧の画面（D-153-12）とそろえる。今までは「取得条件」（期間）・「表示条件」（種類）・「作業の記録」の3つのパネルだった（D-77-09）。
* 「条件」パネル：期間（日本時間の日付。初めは直近7日間）と種類を1つのフォームにし、「検索」で送る。種類の候補は、期間の中に記録がある種類だけ。期間を変えて、選んでいた種類の記録がなくなったときは「全て」に戻す（D-77-08 のまま）。見た目は共通の条件パネル（partials/list/filter-panel）と同じ。
* 「一覧」パネル：検索条件（期間・種類の2列の表）→ 全○件 → 表（15行を超える分は表の中でスクロール）→「全○件を表示」とページ送り。見た目は共通の一覧パネルと同じ。いくつものテーブルの記録をまとめて出すため、表示項目の設定（歯車）と DB のアイコンは置かない（利用者の判断）。
* 表は、共通の一覧パネルと同じく15行を超える分を表の中でスクロールする（public/js/list-settings.js。表示項目のポップアップがない画面のため、画面で読み込む。2026-12-09 利用者の指摘で追加）。
* 実装：resources/views/activities/index.blade.php（Controller・Service は変えない）。
* テスト：tests/Feature/ActivityLogTest.php。

**D-166-04 メニュー「履歴」から「お知らせ履歴」を外す**
* 利用者の指示（2026-12-09）。お知らせの画面は、ヘッダーのお知らせのアイコンから開けるため。D-74 のメニューの項目をなくす。
* 実装：App\Support\MenuItems。
* テスト：tests/Feature/ThemeTest.php（履歴の中の順）。

### 項目167：トップページの入口のパネルをメニューバーへ・メニューバーの横スクロール・下の階層は1つだけ開く（2026-12-09）

**D-167-01 トップページの種類ごとの入口のパネル（記事・AI・収益・画像・分析・管理）を、ヘッダーのメニューバーに移す**
* 利用者の指示（2026-12-09）。メニューバーの種類の並びは「記事」「AI」「収益」「画像」「分析」「管理」「履歴」「設定」「情報」。D-49-07 の入口のパネル（ironman）と「種類：リンク / リンク」の行（blank）は、トップページから外す。
* 入口の一覧は App\Support\DashboardLinks のまま（声で開ける画面にも使う）。MenuItems::groups() が、その後ろに履歴・設定・情報を並べる。ブログを選んでいないときは、ブログが要らない項目だけを出し、項目のない種類は出さない（D-49-07 のまま）。
* トップページでは、メニューの項目は今までどおり右の画面のパネルに開く（D-59）。アークリアクターからの線は、左右の状態のパネルだけに引く（D-73-03 の入口のパネルへの線はなくなる）。
* 実装：App\Support\MenuItems・DashboardLinks、App\Http\Controllers\DashboardController（入口を渡さない）、resources/views/layouts/header・themes/ironman/dashboard/index・dashboard/content（dashboard/links は削除）、public/themes/ironman/css/components/dashboard.css・drawer.css、public/themes/ironman/js/dashboard/connectors.js。

**D-167-02 メニューバーの種類の並びは、画面の幅に収まらないときは横にスクロールする**
* 利用者の指示（2026-12-09）。種類が9つになり、スマホでは押せない種類が出るため。
* 並びをスクロールの枠（.site-menu-scroll）に入れる。開いた項目はスクロールの枠で切れないよう nav を基準に置き、押した種類の下に横の位置を合わせる（画面の右からはみ出すときは左へ寄せる。並びをスクロールしたとき・画面の大きさが変わったときも合わせ直す）。
* 実装：resources/views/layouts/header、public/css/blogos.css、public/themes/ironman/css/components/menu.css、public/js/blogos.js（initMenu）。

**D-167-03 同じ種類の中の下の階層は、1つだけ開く**
* 利用者の指摘（2026-12-09）。今までは、例えば「設定」で「ブログ」と「Google」を続けて押すと、両方の下の階層が開いたままで重なっていた。下の階層を開いたら、同じ種類の中のほかの下の階層を閉じる（種類どうしは D-56 のとおり1つだけ開く）。
* 実装：public/js/blogos.js（initMenu）。
* テスト：tests/Feature/ThemeTest.php（種類の並び・トップページに入口のパネルがないこと）・DashboardStatusTest.php。下の階層の開き方は、確認画面の撮影（blogos-ui-review の履歴 r98）で確かめた。

### 項目168：トップページのパネルの中のリンクの色・同期のパネルの「今すぐ同期」（2026-12-09）

**D-168-01 トップページのパネルの中のリンクは、各画面の上のリンクと同じ青にする**
* 利用者の指示（2026-12-09）。今までは、パネルの中のリンクだけ文字の基本の白（マウスを乗せると青白く光る）で、各画面の上のリンク（青）と色が違っていた。パネルの中だけの白の指定をなくし、全画面のリンクと同じ青（ironman の base.css の a）にする。
* 実装：public/themes/ironman/css/components/panel.css。

**D-168-02 トップページの同期のパネルに「今すぐ同期」のボタンを置かない**
* 利用者の指示（2026-12-09）。メニューの「設定 → 即時実行 → WordPressとの同期」から同期できるため。D-01-03 のボタンをトップページから外す（blank の同期の欄も同じ）。同期の状態の表示と、実行中の表示の更新（partials/sync-poll）は今までどおり。
* 同期を始める送り先（sync.runs.store・SyncRunController）は残す（画面からは使わなくなる）。
* 実装：resources/views/themes/ironman/components/status-panel・partials/sync-status（partials/sync-run-form は削除）、public/themes/ironman/css/components/dashboard.css。
* テスト：tests/Feature/DashboardStatusTest.php・Sync/SyncScreensTest.php。

**D-168-03 メニューバーの開いた項目は、画面に対して置く（スマホで開かなかった不具合）**
* 利用者の指摘（2026-12-09）。D-167-02 で種類の並びを横にスクロールするようにした後、スマホで種類を押しても項目が開かなかった。開いた項目を、スクロールの外の nav を基準に置いていた（position: absolute）ため、スマホのブラウザ（iPhone の Safari など）では、スクロールの枠に切られて見えなかったと考えられる（パソコンの Chrome のスマホの幅では開いていた）。
* 種類のすぐ下の項目は、画面に対して置き（position: fixed）、メニューバーの下・押した種類の左に合わせる（画面の右からはみ出すときは左へ寄せる。並びのスクロール・ページのスクロール・画面の大きさの変化で合わせ直す）。スマホでは、画面の下に収まらない分を項目の中でスクロールする。下の階層の置き方は今までどおり（パソコンは横、スマホは下に開く）。
* 実装：public/css/blogos.css、public/js/blogos.js（initMenu）。
* 確かめ方：blogos-ui-review の menu-tap-check.mjs（スマホの幅で、指で押す操作で「記事」と「設定 → ブログ」を開く）。実機での確認は利用者が行う。

### 項目169：AI の稼働状況の8つの状態を確かめる画面（2026-12-09）

**D-169-01 画面「AI稼働状況」（一覧）・「AI稼働状況：○○」・「AI稼働状況：○○：詳細仕様」を足し、メニューの「管理」から開く**
* 利用者の指示（2026-12-09）。トップページの AI の稼働状況（D-164）の画像は、ふだんは全て休憩中のため、8つの状態（AiCrewService::MEMBERS の役：立案中・執筆中・校正中・採点中・調査中・デザイン中・同期中・会話中）の画像と、それぞれの状態がどこから動くかを確かめる画面を用意する。
* 「AI稼働状況」（/ai/crew）：条件パネル・変更履歴パネル・アイコンはなし。「一覧」パネルだけを置き、共通の一覧パネル（D-160-03）の形で「全○件」＋画像と状態を1組にした並び（画像一覧と同じ形）＋「全○件を表示」＋ページ送り（« 前へ 1 次へ »）を出す。画像・状態を押すと「AI稼働状況：○○」を開く。
* 「AI稼働状況：○○」（/ai/crew/{役}）：○○は状態の名前（例：立案中）。「画像」パネルにその状態の画像を出し、「実行元」パネルに、共通の一覧パネルの形で「実行モード」（リンク）・「どこから実行するか」・「詳細」ボタンの表を出す。実行モードのリンクと「詳細」ボタンは、どちらも「詳細仕様」の画面を開く。
* 「AI稼働状況：○○：詳細仕様」（/ai/crew/{役}/{実行元}）：「詳細」パネルに項目名と値の2列の表を出す。実行モード・どこから実行するかに加え、AI への指示の役割一覧（確認画面 ai-roles.html。2026-12-07）と、AI への指示の見直し（確認画面 ai-prompts-review.html。2026-12-09）の内容（テンプレート・品質基準のファイル・役割の文・続けて指示していること・今の問題・改修の案・優先）を出す。テンプレートは、その場でファイル（resources/ai/templates）を読んで版と中身を出し、中身は開いて読めるようにする。
* 同期中（WordPress の同期・Google の取得など）と会話中（音声の操作）の実行元は、AI の指示のテンプレートを使わないため、「テンプレート：なし」とし、役割の指示と補足を出す。
* 改修の案は、まだ決めていない案として出す（AI への指示の改修は、利用者の指示があるまで行わない）。
* 実装：app/Support/AiCrewCatalog.php（実行元の説明を持つ）、app/Http/Controllers/Ai/AiCrewController.php、resources/views/ai/crew/（index・show・source）、routes/web.php（ai.crew.index・ai.crew.show・ai.crew.source）、app/Support/DashboardLinks.php（メニューの「管理」の「ブログ」の下）、public/css/blogos.css。
* テスト：tests/Feature/Ai/AiCrewCatalogTest.php。

**D-169-02 「AI稼働状況」の一覧の最後に「休憩中」を出す**
* 利用者の指示（2026-12-09）。休憩中は役ではなく、どの役も動いていないときの共通の画像（rest.png）のため、8つの状態の後ろに9件目として出す（全9件）。押すと「AI稼働状況：休憩中」を開き、画像パネルに休憩中の画像を出す。実行元はないため、実行元パネルは全0件で「ありません（どの役も、動いていないときはこの画像になります）。」と出す。
* 順番待ち（役の画像を暗くしたもの）は、画像が役と同じため出さない。
* 実装：app/Support/AiCrewCatalog.php（REST）、resources/views/ai/crew/（index・show）。
* テスト：tests/Feature/Ai/AiCrewCatalogTest.php。

**D-169-03 「AI稼働状況：○○」の実行元の表の「詳細」ボタンを、折り返さない1行のボタンにする（表示の崩れ）**
* 利用者の指摘（2026-12-10）。表の幅が足りないとき（スマホの幅など）、「詳細」の列が狭くなり、ボタンの文字が「詳／細」と折り返して、ボタンの形（八角形の枠）が縦長に崩れていた。ボタンに使った a.panel-icon-link は、パネルの題名の行のアイコンの形で、箱（inline-block）にしていなかったため。
* 表の中のボタンは、箱にして折り返さないようにし（.crew-source-detail）、「詳細」の列も折り返さないようにした。
* 実装：resources/views/ai/crew/show.blade.php、public/css/blogos.css。
* テスト：tests/Feature/Ai/AiCrewCatalogTest.php。

### 項目170：AI実行履歴・AIまとめて実行履歴・WordPress反映履歴をメニューの「履歴」に移す（2026-12-10）

**D-170-01 メニューの「AI → AI実行記録」を「履歴 → AI実行履歴」に移す**
* 利用者の指示（2026-12-10）。項目の名前は画面の名前と同じにする（D-63-15）。
* 画面は選択中のブログの記録を出す（ブログを選んでいないと開けない）ため、「履歴」の中でこの項目だけは、ブログを選んでいるときだけ出す（「履歴」の項目にも、入口と同じ blog の指定を使えるようにした）。
* 「履歴」の中の並びは、OpenAI API料金表との同期履歴の後・定期実行履歴の前（AIまとめて実行履歴と並べる）。
* 声の操作では、今までどおり開ける（キーは ai.generations.index のまま）。

**D-170-02 画面「AI実行履歴一覧」の名前を「AI実行履歴」にし、画面の上の4つのリンクを外す**
* 利用者の指示（2026-12-10）。外したのは「AIで新規記事の案を作る」「AIで記事の構成を作る」「AIまとめて実行履歴一覧」「AIの設定（自動の再評価）」。
* ほかの画面の上のリンク（AI実行記録の詳細・AI 実行の画面・AIの費用と残高・AIまとめて実行の詳細）も「AI実行履歴」にそろえる。一覧の表示項目のポップアップの題名は、ほかの履歴の画面と同じく「AI実行履歴一覧表示項目」のまま（D-153-09）。

**D-170-03 メニューの「AI → AIのまとめて実行」を「履歴 → AIまとめて実行履歴」に移す**
* 利用者の指示（2026-12-10）。D-170-01 と同じく、ブログを選んでいるときだけ出す。声の操作では今までどおり開ける。

**D-170-04 画面「AIまとめて実行履歴一覧」の名前を「AIまとめて実行履歴」にし、画面の上の5つのリンクを外す**
* 利用者の指示（2026-12-10）。外したのは「品質診断をまとめて実行する」「記事改修をまとめて実行する」「管理情報の案をまとめて作る」「AIの設定（自動の再評価）」「AI実行履歴一覧」。
* まとめて実行を始める画面は、ほかの画面から今までどおり開ける（AIの設定・管理情報の案の確認・内部リンクの確認・インデックスの登録状態・記事の教材の見直し）。「品質診断をまとめて実行する」（対象を選ばない形）だけは、AIの設定の「まとめて実行」のリンク（再評価が必要な記事）からになる。
* ほかの画面の上のリンク（AIの設定・まとめて実行の画面と詳細・記事の実績と次にやること・内部リンクの確認）も「AIまとめて実行履歴」にそろえる。一覧の表示項目のポップアップの題名は「AIまとめて実行履歴一覧表示項目」のまま（D-153-09）。

**D-170-05 メニューの「記事 → WordPress反映履歴」を「履歴 → WordPress反映履歴」に移し、画面の上の「編集案一覧」のリンクを外す**
* 利用者の指示（2026-12-10）。D-170-01 と同じく、ブログを選んでいるときだけ出す。「履歴」の中の並びは、WordPressとの同期履歴の後。声の操作では今までどおり開ける。
* 実装（項目170）：app/Support/MenuItems.php・DashboardLinks.php、app/Services/Voice/VoiceTools.php（EXTRA_SCREENS）、resources/views/ai/generations・ai/batches・push-operations の index と、上のリンクの名前を変えた画面。
* テスト：tests/Feature/HistoryMenuMoveTest.php・ThemeTest.php。

### 項目171：教材一覧の上のリンクと、絞り込みの形（2026-12-10）

**D-171-01 教材一覧の上の「登録する：書籍／Udemy／スクール／問題集・オンライン教材」を、1つのリンク「教材を登録する」にする**
* 利用者の指示（2026-12-10）。4つのリンクは、どれも同じ画面「教材を登録する」を開き、違いは「基本」の種類の最初の選択（と、それに合わせて最初に出す欄）だけだった（登録の画面で種類を選び直すと、欄もその場で切り替わる）。
* リンクの名前は、開く画面の名前（D-159-07）。種類を指定せずに開き、書籍を選んだ状態で開く（今までも、種類を指定しないときは書籍）。

**D-171-02 教材一覧の絞り込みを「条件」パネル＋「検索」にまとめ、「一覧」パネルに「検索条件」を出す**
* 利用者の指示（2026-12-10）。今までは、種類はリンク（すべて／書籍／…）、カテゴリは選ぶとすぐ送る欄で、絞り込みの方法がばらばらだった。ほかの一覧の画面と同じく、「条件」パネル（種類・カテゴリ。最初は「全て」）にまとめ、「検索」で送る。
* 「一覧」パネルは、共通の一覧パネル（D-160-03）と同じ並び：検索条件（種類・カテゴリ）→ 全○件 → 表（15行を超える分は表の中でスクロール）→「全○件を表示」とページ送り。条件に合う教材がないときも、一覧パネルを出す。
* 表の左端のチェック（チェックした教材を AI でまとめて調べる）があるため、表示項目の設定（歯車）と DB のアイコンは置かない（アクティビティログと同じ形。D-166-03）。
* カテゴリの「絞り込みを外す」のリンクはなくした（条件パネルで「全て」を選んで検索する）。「カテゴリごとの、記事で紹介に使える教材の数」の表のカテゴリのリンク（そのカテゴリの教材の一覧を開く）は残す。
* あわせて、表の種類・状態・使っている記事の列を折り返さないようにした（今までは「種／類」のように1文字ずつ折り返していた。D-116）。
* 実装：resources/views/materials/index.blade.php。
* テスト：tests/Feature/Materials/MaterialListTest.php・ListPageTest.php・ListPanelTest.php。

### 項目172：教材の企画のポップアップ・投稿一覧の「企画」（2026-12-10）

**D-172-01 画面「AIで新しい教材の候補を探す」を、記事の企画・子カテゴリの企画と同じ形のポップアップ「教材の企画」にする**
* 利用者の指示（2026-12-10）。共通の AI のポップアップ（partials/ai-modal。D-150-01）で、上から画面ごとの項目（説明の文・カテゴリ・教材の種類と探す数（左右に並べる）・書籍を探す語句・補足）→「実行方式」の枠 → 「実行」「キャンセル」。項目と送り先（materials.discover.store）・AI に渡す値は、今までの画面と同じ。
* 題名は「教材の企画」（記事の企画・子カテゴリの企画にそろえた）。題名の右の「?」で、新しい教材の候補を探すことと、候補が入る先を出す。
* 画面（GET /materials/discover・materials.discover.create・views/materials/discover）はなくした。誤り（カテゴリを選んでいない・実行できなかった）は、送った画面に戻り、ポップアップを開いたまま中に出す（D-128-03 と同じ）。

**D-172-02 教材の企画は、教材一覧の「一覧」パネルと、教材案一覧の「新しい教材の候補」パネルの「企画」のアイコンから開く**
* 利用者の指示（2026-12-10）。パネルの題名の行の AI（OpenAI）のアイコン（ツールチップ「企画」。D-150-02）。
* 教材一覧をカテゴリで絞り込んでいるときは、そのカテゴリを選んで開く。カテゴリの枠の「このカテゴリで、AIで新しい教材の候補を探す」も、同じポップアップを開く。
* 教材案一覧の「新しい教材の候補」パネルは、候補が0件でもいつも出す（「企画」のアイコンを押せるように。表は「ありません。」）。教材の情報の案のパネルは、今までどおりあるときだけ出す。
* 教材一覧・教材案一覧の上の「AIで新しい教材の候補を探す」のリンクはなくした。

**D-172-03 投稿一覧の「一覧」パネルにも「企画」のアイコンを置き、記事案一覧と同じ「記事の企画」のポップアップを開く**
* 利用者の指示（2026-12-10）。ポップアップは記事案一覧と共通の部品（topics/partials/planning-modal）。最初のカテゴリは選ばない（一覧の先頭のカテゴリ）。固定ページ一覧には置かない。
* 実装（項目172）：app/Http/Controllers/Concerns/BuildsMaterialDiscoveryModal.php・BuildsTopicPlanningModal.php（新規）、Materials/MaterialController・MaterialSuggestionController・MaterialAiController、Topics/TopicPlanningController、Articles/ArticleController、resources/views/materials/partials/discovery-modal・discovery-fields（新規）、materials/index・suggestions/index、topics/partials/planning-modal（新規）・topics/index、articles/index、routes/web.php、app/Support/AiCrewCatalog.php（どこから実行するか）。
* テスト：tests/Feature/PlanningPopupTest.php・Materials/MaterialCoverageTest.php・MaterialTest.php・PagesSmokeTest.php。

**D-172-04 本文の中のポップアップが、ヘッダーの下に隠れないようにする（不具合の修正）**
* 項目172の確認で判明。本文（.site-main）を開いたときの短い表示の動き（D-49-04）が `both`（終わった後も効果を残す）だったため、本文が独立した重なりの層になり、本文の中のポップアップ（z-index 9999）がヘッダー（z-index 100）の下に描かれていた。背の高いポップアップ（記事の企画・教材の企画など）で、題名の行がヘッダーに隠れていた。全てのポップアップに共通。
* 動きを `backwards`（始まる前だけ効く）にした。見た目の動きは同じ。
* 実装：public/themes/ironman/css/animation/page.css。

### 項目173：記事案一覧を投稿一覧・固定ページ一覧の上のリンクから開く（2026-12-10）

**D-173-01 投稿一覧・固定ページ一覧の上のリンクに「記事案一覧」を足し、メニューの「記事 → 記事案」を外す**
* 利用者の指示（2026-12-10）。上のリンクは「固定ページ一覧（投稿一覧）/ 記事案一覧 / 編集案一覧」（記事案 → 編集案 → 記事の作業の順）。リンクの名前は、上のリンクを画面の名前にそろえるルール（D-159-07）で「記事案一覧」にした。
* 声では、今までどおり「記事：記事案」で開ける（App\Services\Voice\VoiceTools::EXTRA_SCREENS。D-165-01・D-170 と同じ）。
* 実装：app/Support/DashboardLinks.php、app/Services/Voice/VoiceTools.php、resources/views/articles/index.blade.php。テスト：tests/Feature/TopicsLinkMoveTest.php。

### 項目174：画面「画像」（アップロードのポップアップ・アップロードのアイコン・条件パネル）（2026-12-10）

**D-174-01 画像の画面の「画像をアップロードする」の枠を、画像のポップアップ（新規のモード）にする**
* 利用者の指示（2026-12-10）。題名は「画像」（新規のポップアップの題名に「～を登録」を付けない。BLOGOS_UI 4-2）、題名の左は新規（＋）のアイコン、送るボタンは「登録」（BlogOS のアイコン）と「キャンセル」。題名の右の「?」で、何を登録するかと、登録した後の作業（alt とファイル名を入れて確認済みにする）を出す。
* 項目（種類・画像の名前・説明・ファイル）と送り先（images.store）は今までと同じ。送る前に横幅の上限を超える画像を縮める動きも同じ。
* 誤り（ファイルがない・形式が違うなど）は、画面に戻り、ポップアップを開いたまま中に出す（D-128-03 と同じ。ファイル以外の入れた値は残し、「AI で図を作る」の欄には入れない）。

**D-174-02 アップロードのアイコンを用意し、画面「画像」の「一覧」パネルの題名の行に置く**
* 利用者の指示（2026-12-10。雲と上向きの矢印の参考の画像）。参考の画像はそのまま使わず、BlogOS で同じ意味の形（雲と、下から雲に入る上向きの矢印）を、ほかの操作のアイコンと同じ線だけの形で作った（resources/views/partials/upload-icon.blade.php）。
* 共通のパネルの題名の行（partials/panel-title）に `$uploadModal` を足した。押すと、ポップアップを新規のモードで開く。ツールチップは「アップロード」。並びは新規（＋）の右（BLOGOS_UI 2-5）。

**D-174-03 画像の種類・状態の絞り込みを「条件」パネル＋「検索」にまとめ、「一覧」パネルに「検索条件」を出す**
* 利用者の指示（2026-12-10）。ほかの一覧と同じ共通のルール（D-153-12・D-171-02 と同じ形）。種類・状態の選ぶ欄（どちらも「全て」から選ぶ）と「検索」。
* 一覧パネルの題名を「画像の一覧」から「一覧」にし（D-159-06 と同じ）、一番上に「検索条件」（種類・状態）、全○件、画像を並べた一覧、「全○件を表示」とページ送り（D-166-01）の並びにした。画像を並べる一覧のため、15行のスクロール・表示項目の設定・DB のアイコンは置かない。

**D-174-04 画面「画像一覧」の名前を「画像」にする**
* 利用者の指示（2026-12-10）。画像詳細・カテゴリごとのアイキャッチ・古い画像の移し替えの上のリンクも「画像」にした（D-159-07）。メニューの「画像 → 画像（図解・イラスト・アイキャッチ・スクリーンショット）」は変えない。
* 実装（項目174）：resources/views/images/index.blade.php・images/partials/upload-modal.blade.php（新規）・images/show・eyecatches・legacy、resources/views/partials/panel-title.blade.php・partials/upload-icon.blade.php（新規）、app/Support/AiCrewCatalog.php（どこから実行するか）。
* テスト：tests/Feature/Images/ImageListScreenTest.php（新規）・ImageTest.php・ListPageTest.php・ListPanelTest.php。

### 項目175：図の企画のポップアップ（2026-12-10）

**D-175-01 画面「画像」の「AI で図を作る」の枠を、記事の企画・子カテゴリの企画・教材の企画と同じ形のポップアップ「図の企画」にする**
* 利用者の指示（2026-12-10）。共通の AI のポップアップ（partials/ai-modal。D-150-01）で、上から画面ごとの項目（図の名前・どんな図か・形式と図を載せる記事（左右に並べる）・補足）→「実行方式」の枠（一番下に、イラストのときの画像モデルの補足）→「実行」「キャンセル」。項目と送り先（images.design）・AI に渡す値は、今までの枠と同じ。
* 題名は「図の企画」（ほかの企画のポップアップにそろえた）。題名の右の「?」で、図解とイラストの作り方と、作った後の流れを出す。形式は、ラジオボタンから選ぶ欄にした（ポップアップの項目の形。BLOGOS_UI 4-1）。
* 今月の費用の目安と残高の行（partials/ai-cost-line）は、ほかの企画のポップアップと同じく出さない（画面の上の AI の残高の知らせは今までどおり）。
* 誤り（入力の誤り・実行できなかった）は、画面に戻り、ポップアップを開いたまま中に出す（D-128-03 と同じ）。`?target=` で開いたときは、図を載せる記事を入れて、ポップアップを開いた状態にする（D-156-02 の autoOpen と同じ）。

**D-175-02 図の企画は、画面「画像」の「一覧」パネルの「企画」のアイコンから開く。アイコンの並びは「企画」→「アップロード」**
* 利用者の指示（2026-12-10）。パネルの題名の行の AI（OpenAI）のアイコン（ツールチップ「企画」。D-150-02）。
* 共通のパネルの題名の行（partials/panel-title）で、アップロードのアイコンを AI のアイコンの右に移した（D-174-02 では新規（＋）の右だった。今アップロードのアイコンがあるのは画面「画像」だけ）。
* 実装（項目175）：resources/views/images/index.blade.php・images/partials/design-modal・design-fields（新規）、resources/views/partials/panel-title.blade.php、app/Support/AiCrewCatalog.php（どこから実行するか）。
* テスト：tests/Feature/Images/ImageListScreenTest.php。

### 項目176：WordPress情報のパネル「API」（2026-12-11）

**D-176-01 画面「WordPress API情報」の中身を、画面「WordPress情報」の一番下のパネル「API」に移し、画面「WordPress API情報」とメニューの「情報 → WordPress API情報」はなくす**
* 利用者の指示（2026-12-11）。D-63-12 の画面「WordPress API情報」（`wp-api.home`・/wordpress-api）を置き換える。
* パネル「API」の中は、先頭に「対象のブログ：{ブログ名}（{URL}）」（以前のパネルの題名）、その下に2列の表（名前・パス）。名前は今までどおり API確認画面へのリンク（API Root・Settings・投稿 … サイト内検索）で、WordPress情報から開く。パスは以前の（）の中（/wp-json/ など）。
* API確認画面（一覧・詳細）はそのまま残す。上のリンクの「WordPress API情報に戻る」は、「WordPress情報に戻る」（パネル「API」の位置 #api へ）にした。画面の題名の「WordPress API情報：○○」は、指示の対象外のため変えていない（要確認）。
* メニューの「情報」の並びは、XServer情報・WordPress情報・OpenAI API料金表情報・PageSpeed Insights情報になる（D-71-06 の並びから WordPress API情報を除いたもの）。
* 実装（項目176）：resources/views/wordpress-updates/index.blade.php、app/Http/Controllers/WordPressUpdateController.php、app/Http/Controllers/WordPressApi/ResourceController.php（home をなくした）、resources/views/wordpress-api/home.blade.php（削除）・show.blade.php、routes/web.php、app/Support/MenuItems.php・DashboardLinks.php（コメント）。
* テスト：tests/Feature/ThemeTest.php・WordPressApiListTest.php・PagesSmokeTest.php・Quality/AiPriceTest.php。

### 項目177：画面で集めた行の表を、共通の一覧パネルの見た目にする（2026-12-11）

**D-177-01 WordPress情報・XServer情報・PageSpeed Insights情報のパネルの表を、共通の一覧パネルと同じ見た目にし、見出しで並べ替える**
* 利用者の指示（2026-12-11）。対象：WordPress情報の「WordPress 本体」「プラグイン」「テーマ」「API」、XServer情報の「サーバー環境の点検」「バックアップ」「古い記録の削除」「ファイル」、PageSpeed Insights情報の「多い問題」「記事ごとの最新の結果」。
* 「表示件数：○件（○の順）」の行をやめ、表の上に「全○件」、表は15行分の高さで、15行を超える分は表の中でスクロール（見出しは上に残る）、表の下に「全○件を表示」（ページが複数なら「全○件中 a〜b件を表示」）とページ送り（BLOGOS_UI 3-8 と同じ。1ページ50件）。
* 見出しを押すと、昇順 → 降順 → 解除（BLOGOS_UI 3-9 と同じ）。最初の並びは、見出しに ↑・↓ を出す：本体・プラグイン・テーマは「名前」↑、バックアップは「作った日時」↓（新しい順）、多い問題は「記事の数」↓、記事ごとの最新の結果は「パフォーマンス」↑（低い順）。
* 並べ替えの項目のない決まった順（サーバー環境の点検の対象、古い記録の削除の記録、ファイルのフォルダ、API の並び）は、最初の列（「対象」「記録」「フォルダ」「名前」）の見出しに ↑ を出し、その順を並べ替えの値にした（↓ はその逆）（Claude の判断。要確認）。
* 中身が文章・いくつもの値のまとまりの列（お知らせ・すること・説明・バックアップのファイル）は、並べ替えない。
* 行は、1つの DB のテーブルの一覧ではない（設定の値・集計・ファイルなど）ため、表示項目の設定（ListDefinition）は使わず、設定（歯車）と DB のアイコンは置かない（アクティビティログと同じ。D-166-03）。部品は App\Support\SortableList と partials/list/sortable-table（新規）。
* PageSpeed Insights情報の「記事ごとの最新の結果」の「並び：パフォーマンス / ユーザー補助 / …」のリンク（URL の sort）は、見出しの並べ替えに置き換えてなくした。
* XServer情報の DB の「テーブルごとの件数と容量」（閉じた欄の中）は、指示の対象外のため、今のまま（表示件数の行）。
* 実装（項目177）：app/Support/SortableList.php・resources/views/partials/list/sortable-table.blade.php（新規）、resources/views/wordpress-updates/index.blade.php・partials（新規）、resources/views/server/index.blade.php・partials（新規）、resources/views/pagespeed/index.blade.php・partials（新規）、app/Http/Controllers/WordPressUpdateController.php・ServerStatusController.php・PageSpeedController.php、app/Services/PageSpeed/PageSpeedReportService.php（articles は全件を返す）。
* テスト：tests/Unit/SortableListTest.php・tests/Feature/SortableTablesTest.php（新規）、PageSpeedTest.php・ThemeTest.php・WordPressApiListTest.php・PageLoadingTest.php（バックアップのダウンロードのリンクは行の部品に移った）。

### 項目178：XServer情報のパネルの名前と、DB の欄（2026-12-11）

**D-178-01 XServer情報のパネルの名前・次回の作成・DB の欄の形**
* 利用者の指示（2026-12-11）。
* パネルの名前：「サーバーの基本情報」→「基本情報」、「サーバー環境の点検」→「環境点検」。バックアップのパネルの「次の作成：」→「次回の作成：」。
* DB の欄（DB（BlogOS）・DB（WordPress：○○））：
  * 表の上の「{DB名}（{版}） / {数}テーブル」の行をなくし、2列の表（使用率・データと索引など）の先頭に「データベース」の行（{DB名}（{版}））を足した（「/ ○テーブル」は出さない。テーブルの数は、下の表の「全○件」で分かる）。項目名「データベース」は Claude の判断（要確認）。
  * WordPress の DB は、表の上の「サイトの URL：…」の文をなくし、2列の表の一番上に「サイトの URL」の行を足した（その下が「データベース」）。URL はリンク（別のタブ。BLOGOS_UI 1-1）。BlogOS に登録していないサイトは、今までどおり「（BlogOS に登録していないサイト）」を付ける。
  * 「テーブルごとの件数と容量（容量の大きい順）」の閉じた欄（アコーディオン）をなくし、表を2列の表の下に出した。表は D-177-01 と同じ見た目（全○件・15行でスクロール・見出しで並べ替え・全○件を表示とページ送り）で、最初は容量の大きい順（見出し「容量（データと索引）」に ↓）。ページの引数は「tables_{DB名}_page」（以前は「tables_{DB名}」）。
  * 列は、どちらの DB も「テーブル」「件数」「容量（データと索引）」の3つ。BlogOS の DB の「うちWordPress側で削除済み」（D-71-07）と、ブログごとの「件数／容量」の列（D-71-08）はなくした（利用者の指示で「一旦」3つ。ブログごとの内訳は、2列の表の「ブログごとの内訳」の行に残る）。削除済みの件数は数えなくした。
* 実装（項目178）：resources/views/server/index.blade.php・database.blade.php・partials/table-row.blade.php（新規）・partials/environment-row.blade.php（コメント）、app/Http/Controllers/ServerStatusController.php。
* テスト：tests/Feature/ServerStatusTest.php・SortableTablesTest.php・EnvironmentCheckTest.php・ListPanelTest.php（閉じた欄の例外をなくした）、tests/TestCase.php（ページの引数）。

### 項目179：WordPress情報の対象のブログ・音声の操作のモデルの列・PageSpeed Insights情報のメニュー（2026-12-11）

**D-179-01 WordPress情報のパネル「API」の対象のブログは、2列の表で出す**
* 利用者の指示（2026-12-11）。「対象のブログ：{ブログ名}（{URL}）」の文を、項目名「対象のブログ」と値「{ブログ名}（{URL}）」の2列の表にした（URL はリンク）。

**D-179-02 OpenAI API料金表情報の「音声の操作のモデル」の表の「モデル」の列は折り返さない**
* 利用者の指示（2026-12-11）。「文章・画像のモデルと Web 検索」の表と同じく、モデル名を1行で出す。見出しと値のセルに `.cell-nowrap` を付けた（BLOGOS_UI 3-5 の「短い決まった値の列で、折り返さないと決めたもの」）。

**D-179-03 「PageSpeed Insights情報」は、メニューの「情報」から「管理」の「AI稼働状況」の下に移す**
* 利用者の指示（2026-12-11）。D-71-06・D-78 の「情報」の最後の項目を、「管理」（App\Support\DashboardLinks）の「AI稼働状況」の下に移した。メニューの「情報」は、XServer情報・WordPress情報・OpenAI API料金表情報になる。
* 「管理」の項目はトップページの入口（管理のパネル）と音声の「画面を開く」にも使うため、そこからも PageSpeed Insights情報を開けるようになった（以前は、どちらにもなかった）。ブログを選んでいなくても出す（以前のメニューと同じ。画面は「ブログが選択されていません」を出す）。
* 実装（項目179）：resources/views/wordpress-updates/index.blade.php、resources/views/ai/prices/index.blade.php、app/Support/MenuItems.php・DashboardLinks.php。
* テスト：tests/Feature/ThemeTest.php・Quality/AiPriceTest.php。

### 項目180：定期実行の一覧・詳細の画面と、即時実行の確認のポップアップ（2026-12-12）

**D-180-01 画面「定期実行」（一覧）と詳細の画面を作り、メニューの「設定 → 定期実行」は一覧を開く**
* 利用者の指示（2026-12-11。確認画面 mock-schedule-screens で決めた）。D-63-10 でなくした画面「定期実行」を、一覧と詳細の2画面で戻した。メニューの「設定 → 定期実行」の下の階層（定期実行ごとの設定のポップアップ。D-63）はなくし、押すと一覧（/scheduled-tasks）を開く。
* 一覧：13個の定期実行を、共通の一覧の表（partials/list/sortable-table。全○件・15行でスクロール・見出しで並べ替え・ページ送り。D-177-01）で出す。列は 定期実行（詳細へのリンク）・有効・いつ・次回実行・前回実行・即時実行。最初は以前のメニューと同じ順（ScheduledTasks::MENU。見出し「定期実行」に ↑）。無効の行は、「即時実行」の列のほかを薄くする。一覧には編集のアイコンを出さない。画面の名前は「定期実行」（「一覧」を付けない。利用者の指定）。
* 詳細（/scheduled-tasks/{key}。名前は「定期実行：{名前}」。上のリンクは「定期実行 / 定期実行履歴」）：「詳細」パネルに、定期実行・内容・有効・いつ・次回実行・前回実行・数える件数・即時実行の2列の表を、パネルの幅いっぱいで出す。題名の行の右端の編集のアイコンで、今の設定のポップアップ（scheduled-tasks/modal・記事の再評価は ai/settings/reevaluation-modal）を開く。
* 有効：教材情報の同期・記事の再評価は選択中のブログの設定で、ブログの名前を添える。古い記録の削除は「（止められません）」を添える。無効のものの次回実行は「無効」。

**D-180-02 即時実行は、一覧・詳細の「即時実行」ボタンから、BlogOS の確認のポップアップを出してから送る。メニューの「設定 → 即時実行」はなくす**
* 利用者の指示（2026-12-11）。D-63-09 のメニューの「即時実行」（ブラウザの確認（window.confirm）を出してから送る）をなくし、メニューの、押すと処理を送る項目（MenuItems の post・confirm、layouts/header の data-menu-post）もなくした。
* 一覧の表の右端と、詳細の「詳細」パネルの表の下の右端に「即時実行」ボタンを置く。料金がかかるため今すぐ実行できないもの（教材情報の同期・記事の再評価）は、一覧では「-」、詳細ではボタンを出さない（表の「即時実行」は「できない（料金がかかるため。定期実行だけで動きます）」）。
* 確認のポップアップ（scheduled-tasks/run-modal）：題名「即時実行」、「今すぐ実行しますか？」、定期実行・内容の2列の表、「Queue に登録して、順番に実行します（画面を閉じても動きます）。」、送るボタン「即時実行」（BlogOS のアイコン。BLOGOS_UI 4-4）とキャンセル。送り先は今までと同じ scheduled-tasks.run（開いていた画面に戻る）。
* 「設定 → 即時実行」を案内していた説明（?）や文は、「メニューの「設定 → 定期実行」の「○○」の「即時実行」」などに書き換えた。

**D-180-03 即時実行の確認のポップアップは、題名の左にアイコンを付けない**
* 利用者の指示（2026-12-11）。BLOGOS_UI 4-2 のモードのアイコン（情報：i）と種類のアイコン（定期実行：カレンダーと時計）を付けない。ポップアップに data-modal-mode を付けない（モードのないポップアップは、アイコンを出さない）。BLOGOS_UI 4-2 の例外として書いた。
* 実装（項目180）：app/Http/Controllers/ScheduledTaskController.php（index・show）、routes/web.php、app/Support/ScheduledTasks.php（runModalId。runNowKeys はなくした）・MenuItems.php、resources/views/scheduled-tasks/index・show・run-modal・partials/*、resources/views/layouts/header.blade.php、public/css/blogos.css。
* テスト：tests/Feature/ScheduledTaskTest.php・ThemeTest.php。

### 項目181：残高・課金額のポップアップを「残高の見込み」パネルのアイコンから開く（2026-12-12）

**D-181-01 課金額のポップアップは、「残高の見込み」パネルの新規のアイコンで開き、メニューの「設定 → OpenAI → 課金額を登録」はなくす**
* 利用者の指示（2026-12-12）。画面「AIの費用と残高（OpenAI）」の「残高の見込み」パネルの題名の行の右端に新規（＋）のアイコンを置き（partials/panel-title の createModal。BLOGOS_UI 2-5）、押すと課金額のポップアップ（credit-purchase-modal。新規のモード）を開く。D-62・D-63-24 のメニューの項目をなくした。

**D-181-02 OpenAIの画面で見た残高のポップアップは、「残高の見込み」パネルの編集のアイコンで開き、メニューの「設定 → OpenAI → OpenAIの画面で見た残高を登録」はなくす**
* 利用者の指示（2026-12-12）。同じ題名の行の新規のアイコンの右に編集（鉛筆）のアイコンを置き（editModal）、押すと OpenAIの画面で見た残高のポップアップ（credit-balance-modal）を開く。
* 編集のアイコンで開くため、ポップアップのモードを新規（＋・登録）から編集（鉛筆・更新）にした（BLOGOS_UI 4-2。開発支援AIの判断。登録する中身（残高の記録を1行足す）は変えていない）。
* メニューの「設定 → OpenAI」には「音声操作」だけが残る。お知らせ（partials/ai-credit-notice）・画面の説明の文のリンクからも、今までどおり2つのポップアップを開ける（ポップアップは全画面に置いたまま）。

**D-181-03 残高のポップアップの残高の欄には、初めから今の「残高の見込み」を入れる**
* 利用者の指示（2026-12-12）。AiCreditService::status() の balance を小数2桁で入れる（マイナスのときは 0。欄は 0 以上しか送れないため）。まだ残高を登録していないときは空。入力の誤りで戻ったときは、入力した値。
* 実装（項目181）：resources/views/ai/credits/index.blade.php・modals.blade.php、app/Support/MenuItems.php、resources/views/partials/ai-credit-notice.blade.php、app/Services/Ai/AiApiPolicy.php（止めたときの文の案内）。
* テスト：tests/Feature/Quality/AiCreditTest.php・ModalModeTest.php。

### 項目182：AIの費用と残高（OpenAI）の「登録の記録」を共通の一覧パネルに（2026-12-12）

**D-182-01 「登録の記録」の表は、共通の一覧パネル（表示項目の設定）で出す**
* 利用者の指示（2026-12-12）。一覧の表の共通のルール（全○件・見出しで並べ替え・最初の並びの見出しに ↑・↓・ページ送り・15行を超えたら表の中でスクロール）に合わせた。1つの DB のテーブル（ai_credit_entries）の一覧のため、D-177-01 の画面で集めた行の表（SortableList）ではなく、BLOGOS_UI 3-8 の D-160-03 のとおり共通の一覧パネル（partials/list/list-panel ＋ App\Support\ListSettings\Definitions\AiCreditEntryList）にした（DB のアイコンと表示項目（歯車）のアイコンも付く。条件パネルは置かない）。
* 最初の並びは日時の新しい順（見出し「日時」に ↓）。列は ID・日時・種類・金額・その時点の BlogOS の見込み・差（計算した項目。並べ替えはできない）・メモ・登録した人。行ごとの「削除」は右端の「操作」の列（今までと同じ確認）。
* 金額の「＋」（課金の印）は付けない（種類の列で分かるため。金額で並べ替えられるよう、数の項目のまま出す）。以前の表の AiCreditService::history() はなくした。
* 表示項目のポップアップの題名は「AIの費用と残高（OpenAI）登録の記録表示項目」（画面名＋パネル名。D-153-14。詳細の画面の中の一覧と同じく「一覧」を付けない）。

**D-182-02 パネルの名前から「（新しい順）」を外す**
* 利用者の指示（2026-12-12）。並びは見出しの ↓ で分かるため、パネルの名前は「登録の記録」にした。
* 実装（項目182）：app/Support/ListSettings/Definitions/AiCreditEntryList.php・ListDefinitions.php、app/Http/Controllers/Ai/AiCreditController.php、app/Services/Ai/AiCreditService.php、resources/views/ai/credits/index.blade.php・partials/entry-actions.blade.php。
* テスト：tests/Feature/Quality/AiCreditTest.php・ListSettingsTest.php。

### 項目183：分析の「記事ごと」「記事に対応付けられなかったページ」を共通の一覧の表に（2026-12-12）

**D-183-01 「記事ごと」の表は、見出しで並べ替える共通の一覧の表にする**
* 利用者の指示（2026-12-12）。パネルの中の「並べ替え：表示回数（GA4） クリック（Search Console） 検索での表示回数 収益（AdSense）」のリンクと sort の引数をなくし、表の見出しで並べ替えるようにした。表は一覧の表の共通のルール（全○件・15行を超えたら表の中でスクロール・「全○件中 a〜b件を表示」とページ送り）にした。
* GA4・Search Console・AdSense の数字を記事ごとに集計した表（1つの DB のテーブルの一覧ではない）のため、D-177-01 の画面で集めた行の表（partials/list/sortable-table・App\Support\SortableList）にした（設定と DB のアイコンは置かない）。
* 最初の並びは表示回数の多い順（見出し「表示回数」に ↓）。全ての列（記事・表示回数・クリック・検索での表示回数・CTR・平均掲載順位・収益）で並べ替えられる。記事の列はタイトルで並べるため、全件の記事を先に読むようにした。値がない行（CTR・平均掲載順位がない記事）は、昇順・降順のどちらでも後ろ。
* 期間（7日・28日・90日・365日）のリンクは、表の並べ替えをそのままにし、ページを1ページ目に戻す。

**D-183-02 「記事に対応付けられなかったページ」を、箇条書きから共通の一覧の表にする**
* 利用者の指示（2026-12-12）。D-183-01 と同じ表（全○件・15行でスクロール・ページ送り・見出しで並べ替え）にした。列は「ページ」（URL。リンク）と「表示回数（GA4）」。最初の並びは表示回数の多い順（見出し「表示回数（GA4）」に ↓）。
* 以前の上位30件の上限をなくし、全件を出す（ページ送りがあるため）。
* 並びは見出しの ↓ で分かるため、パネルの名前から「（GA4の表示回数の多い順）」を外した（D-182-02 と同じ考え。GA4 の数字であることは列の見出しに書いた。開発支援AIの判断）。

**D-183-03 SortableList の並べ替えの項目の文字列は、いつも行の項目の名前として読む**
* 開発支援AIの判断（2026-12-12。D-183-02 の確かめで見つけた不具合）。以前は文字列が PHP の関数の名前と同じだと関数として呼んでいたため、「ページ」（url）で並べ替えると画面がエラーになった。同じ理由で、PageSpeed Insights情報の「多い問題」の「記事の数」（count）の並べ替えも、記事の数で並んでいなかった（D-177-01 からの不具合）。行から値を取り出す関数は fn（Closure）で渡す。
* 実装（項目183）：app/Http/Controllers/Analytics/AnalyticsController.php、app/Repositories/GoogleMetricRepository.php（unresolvedUrls() の件数の上限をなくした）、app/Support/SortableList.php、resources/views/analytics/index.blade.php・partials/article-row.blade.php・partials/unresolved-row.blade.php。
* テスト：tests/Feature/Google/GoogleIntegrationTest.php、tests/Unit/SortableListTest.php。

### 項目184：一覧の画面の共通の形を「条件」＋「一覧」＋「履歴」パネルに（2026-12-13）

**D-184-01 一覧パネルの下のパネルの題名を「変更履歴」から「履歴」にする**
* 利用者の指示（2026-12-13）。一覧の画面の共通の形（D-153-12）を、「条件」パネル＋「一覧」パネル＋「履歴」パネルにする。対応済みの画面（共通の一覧パネル partials/list/list-panel が一覧パネルの下に出すパネル。カテゴリ一覧・タグ一覧・投稿一覧・固定ページ一覧・編集案一覧・ブログ一覧・DB確認の一覧など）は、共通の部品を直して全て変える。
* 表示項目のポップアップの題名も、「画面の名前＋パネルの名前＋表示項目」（D-153-14）に合わせて「○○履歴表示項目」にする（例：カテゴリ履歴表示項目。以前はカテゴリ変更履歴表示項目）。行がないときの文も「履歴はありません。」にする（以前は「変更履歴はありません。」）。
* 変えないもの（開発支援AIの判断。共通の形のパネルではないため）：DB確認の詳細の「変更履歴」パネル（D-134）、編集案の画面の「変更履歴」、投稿詳細・固定ページ詳細の「管理情報の変更履歴」。DB のアイコンのツールチップ「DB（変更履歴一覧）」と、表示項目のポップアップのテーブルの名前（例：カテゴリの変更履歴）は、DB のテーブルの名前のため、そのまま。
* 実装（項目184）：resources/views/partials/list/history-panel.blade.php、app/Support/ListSettings/Definitions/HistoryList.php（title()・emptyText()）、resources/views/partials/list/list-panel.blade.php（説明の文だけ）。
* テスト：tests/Feature/ListHistoryPanelTest.php、tests/Feature/ArticleListsTest.php、tests/Feature/Push/CategoryListTest.php、tests/Feature/Push/TagScreensTest.php、tests/Feature/Categories/CategorySuggestionTest.php。

**D-184-02 BlogOS の DB のテーブルの詳細の「変更履歴」パネルも「履歴」にする**
* 利用者の指示（2026-12-13）。D-184-01 で変えないとしたもののうち、DB確認の詳細の「変更履歴」パネル（D-134）の題名も「履歴」にする。中身（日時・変更の元・項目の行を押すと全ての項目を開く形）と DB のアイコンは今のまま。
* DB のアイコンのツールチップ「DB（変更履歴一覧）」は、開く先（DB確認の変更履歴のテーブルの一覧）の名前のため、そのまま（開発支援AIの判断）。

**D-184-03 編集案の画面の「変更履歴」を、共通の一覧パネルの「履歴」パネルにする**
* 利用者の指示（2026-12-13。共通のルールに従った表示になっていなかったため）。以前は、パネルの外の見出し「変更履歴」と、表示件数の行・全件の表・ページ送り（ListPage）だった。
* 一覧の画面の履歴パネル（D-153-12・D-162-01）と同じ形にする：題名「履歴」、「検索条件」（編集案：#ID・更新日時：a〜b）→「全○件」→ 表（15行を超える分はスクロール）→ ページ送り、題名の行の右端に DB と設定（歯車）のアイコン。条件パネルはない（詳細の画面の中のパネルのため）。
* 行は、この編集案の変更履歴のうち、更新日時が直近7日の行（DB確認の画面でない画面の履歴パネルと同じ。D-162-01）。全ての履歴は、DB のアイコンで開く DB確認の一覧（この編集案と更新日時の条件を引き継ぐ）で見る。以前は全ての履歴を出していた。
* 項目・並び・変更前／変更後の出し方は、編集案一覧の履歴パネルと同じ。最初の設定は ID・更新日時・項目・変更前・変更後・変更元・反映（反映の記録）・利用者（この編集案の行だけのため、編集案の名前の列は置かない。以前の「変更元」の「（反映 #ID）」は反映の列にした）。表示項目の設定は編集案一覧の履歴パネルと分け（キー draft-histories）、ポップアップの題名は「編集案詳細履歴表示項目」（タグ詳細の関連記事と同じ付け方。開発支援AIの判断）。

**D-184-04 コードの中の呼び名も「履歴パネル」にそろえる**
* 利用者の指示（2026-12-13。画面のパネルの名前とコードの説明の呼び名を合わせるため）。D-184-01 で変えないとしたコードの説明（コメント・テストの説明）の「変更履歴パネル」「変更履歴のパネル」を「履歴パネル」「履歴のパネル」にする。DB のテーブル（変更履歴のテーブル・変更履歴一覧）を指す「変更履歴」は、そのまま。
* 投稿詳細・固定ページ詳細の「管理情報の変更履歴」は、今回の指示の対象外のため、今のまま（開発支援AIの判断）。
* 実装（D-184-02〜04）：resources/views/database/blogos-db/show.blade.php、app/Support/ListSettings/Definitions/DraftHistoryList.php（新規）、app/Support/ListSettings/ListDefinitions.php、app/Http/Controllers/Articles/DraftController.php、resources/views/drafts/edit.blade.php、app/Repositories/ArticleDraftRepository.php（使わなくなった histories() を外した）、コメントの呼び名（app・resources・tests の32ファイル）。
* テスト：tests/Feature/BlogOsDbTest.php、tests/Feature/ListHistoryPanelTest.php（編集案の画面の履歴パネル）、tests/Feature/ListSettingsTest.php（表示項目の題名）。

### 項目185：管理情報一覧・管理情報詳細を作り、記事の詳細の管理情報のパネルを移す（2026-12-14）

**D-185-01 管理情報一覧・管理情報詳細を、共通の形で作る**
* 利用者の指示（2026-12-14）。以前は、記事の管理情報（article_managements。記事1件につき1行。D-08-02）の一覧・詳細の画面がなく、投稿詳細・固定ページ詳細の「管理情報」パネルのフォームで更新していた。
* 管理情報一覧（/articles/managements）：一覧の画面の共通の形（「条件」＋「一覧」＋「履歴」パネル。D-153-12・D-184-01）。行は選択中のブログの管理情報（WordPress で削除された記事の行は除く。投稿一覧・固定ページ一覧と同じ）。並べ替えていないときは更新日時の新しい順。
  最初の設定は ID・種類（投稿／固定ページ）・記事（タイトル。記事の詳細へのリンク）・記事種類・細分類・作業状態・メインキーワード・更新日時。種類・記事・記事種類・作業状態・メインキーワードを検索可（開発支援AIの判断）。一覧パネルのアイコンは DB（記事の管理情報一覧）と設定（歯車）。新規（＋）は置かない（管理情報の行は、記事の詳細の「管理情報を作る」か、管理情報の案の確認の「登録」で作る。D-185-04）。
* 管理情報詳細（/articles/managements/{id}）：アフィリエイト提携先詳細と同じ形。「詳細」パネル（記事・記事種類・細分類・作業状態・主の検索意図・副の検索意図・対象のバージョン・メインキーワード・サブキーワード・メモ・更新日時）の題名の行の右端に、編集（鉛筆）と DB（記事の管理情報詳細）のアイコン。削除のアイコンはない（管理情報を消す機能はない）。上のリンクは「管理情報一覧」。
* 一覧のキーは managements（ListDefinitions::FIXED）。URL は記事の場所（/articles/…）に置き、ルートの名前は managements.index・managements.show・managements.update。

**D-185-02 管理情報一覧の履歴パネルの元の行は、記事のタイトルにする**
* 管理情報には名前の列がないため、一覧の履歴パネルの最初の設定の「元の行の名前」（D-153-12）は、記事のタイトル（投稿・固定ページで列を分ける。変更履歴のテーブルから見た2つ先の1対1の項目）にする（開発支援AIの判断）。
* 一覧の定義に、履歴パネルの元の行の項目を決める ListDefinition::historyNameItems() を足した（決めない一覧は今のまま）。

**D-185-03 管理情報詳細の「履歴」パネルで、以前の「管理情報の変更履歴」パネルを置き換える**
* 利用者の指示（2026-12-14）。管理情報詳細の「詳細」パネルの下に、編集案の画面の「履歴」パネル（D-184-03）と同じ形の「履歴」パネルを置く。この管理情報の変更履歴（キーワード・記事同士の関係の変更も入る）のうち、更新日時が直近7日の行（D-162-01）。全ての履歴は、DB のアイコンで開く DB確認の一覧（この管理情報と更新日時の条件を引き継ぐ）で見る。以前の投稿詳細・固定ページ詳細の「管理情報の変更履歴」パネルは全件を出していた。
* 投稿詳細・固定ページ詳細の「管理情報の変更履歴」パネルは、なくした。
* 最初の設定は ID・更新日時・項目・変更前・変更後・変更元・利用者。表示項目の設定は管理情報一覧の履歴パネルと分け（キー management-histories）、ポップアップの題名は「管理情報詳細履歴表示項目」（D-184-03 と同じ付け方）。
* 詳細の画面の履歴パネルの共通の部分を App\Support\ListSettings\Definitions\DetailHistoryList にまとめ、編集案の画面の履歴パネル（DraftHistoryList）もこれを使う（出し方は変えない）。

**D-185-04 投稿詳細・固定ページ詳細の「管理情報」パネルを、管理情報詳細の編集のポップアップとリンクにする**
* 利用者の指示（2026-12-14）。以前の「管理情報」パネルのフォームの項目（記事種類・細分類・作業状態・主の検索意図・副の検索意図・対象のバージョン・メインキーワード・サブキーワード・メモ）を、管理情報詳細の「詳細」パネルの編集のアイコンで開く管理情報のポップアップ（編集のモード。送るボタン「更新」は BlogOS の中だけを変えるため BlogOS のアイコン）にする。入力の誤りは、ポップアップを開いたままにして中に出す（D-128-03）。
* 投稿詳細・固定ページ詳細の「管理情報」パネルは、なくした。代わりに、画面の上のリンク（「投稿一覧」「固定ページ一覧」の右）に「管理情報」（管理情報詳細へのリンク）を置く（開発支援AIの判断。上のリンクは、DB確認の画面以外の関係の画面へのリンクの置き場所のため。D-159-03）。
* 管理情報の行がない記事（本番で 208件中 27件。2026-12-14 時点）は、リンクの代わりに「管理情報を作る」のボタンを出す。押すと、空の管理情報の行を作って（履歴に作成を記録する）管理情報詳細を開く（開発支援AIの判断。以前のフォームでは、最初の保存で行を作っていた）。送り先は POST /articles/{type}/{id}/management（articles.management.store）。以前の更新の送り先 PUT /articles/{type}/{id}/management（articles.management.update）は、なくした。
* 記事同士の関係のパネルは、記事の詳細に残す（今回の指示の対象外。関係の変更は、今までどおり管理情報の履歴に relations として残る）。
* アクティビティログの「記事の管理情報を変更」の「詳しく見る」は、管理情報詳細を開く（以前は記事の詳細）。

**D-185-05 メニューの「記事 → 管理情報」を足し、「管理情報の案の確認」を管理情報一覧の上のリンクにする**
* 利用者の指示（2026-12-14）。メニューの「記事」の「固定ページ」と「カテゴリ」の間に「管理情報」（管理情報一覧）を足す。メニューの「記事 → 管理情報の案の確認」は外し、管理情報一覧の上のリンク「管理情報の案の確認」から開く。
* 管理情報の案の確認の上のリンクに、開く元の「管理情報一覧」を足す（2-2。以前は「管理情報の案をまとめて作る」だけ）。
* 実装（項目185）：app/Http/Controllers/Articles/ManagementController.php（新規）、app/Http/Controllers/Articles/ArticleManagementController.php（更新を外した）、app/Http/Controllers/Articles/ArticleController.php、app/Repositories/ArticleManagementRepository.php（findInBlog・createFor を足し、使わなくなった historiesFor を外した）、app/Support/ListSettings/Definitions/ManagementList.php・ManagementHistoryList.php・DetailHistoryList.php（新規）・DraftHistoryList.php・HistoryList.php、app/Support/ListSettings/ListDefinition.php・ListDefinitions.php、app/Support/DashboardLinks.php、app/Services/Activity/ActivityLogService.php、resources/views/articles/managements/index.blade.php・show.blade.php（新規）、resources/views/articles/show.blade.php、resources/views/articles/management-suggestions/index.blade.php、routes/web.php。
* テスト：tests/Feature/Articles/ManagementScreensTest.php（新規）、tests/Feature/Articles/ArticleScreensTest.php、tests/Feature/ListSettingsTest.php（表示項目の題名）。

### 項目186：カテゴリごとのアイキャッチを共通の一覧にし、行の「編集」のポップアップで1カテゴリずつ更新する（2026-12-14）

**D-186-01 カテゴリごとのアイキャッチの画面を、共通の一覧の形にする**
* 利用者の指示（2026-12-14。確認画面 mock-eyecatches の3回目で決めた形）。以前は「一覧」パネルの中の表全体が1つのフォームで、行ごとの選ぶ欄で画像を選び、表の下の「保存する」で今のページのカテゴリをまとめて保存していた。
* 画面（/images/eyecatches）を、一覧の画面の共通の形（「条件」パネル＋「一覧」パネル。D-153-12）にする。行は選択中のブログのカテゴリ（WordPress で削除されたものを除く。アイキャッチの設定がないカテゴリも出す）。並べ替えていないときは、カテゴリ一覧と同じ親子の順（字下げはなし）。
  最初の設定は ID（カテゴリ詳細へのリンク）・親カテゴリ（検索可）・名前（検索可）・記事（記事の数）・今の記事で多い画像・アイキャッチ（今の設定）。一覧のキーは eyecatches（ListDefinitions::FIXED。一覧の定義は App\Support\ListSettings\Definitions\EyecatchList）。
* 見出しの並べ替えは、共通のルール（昇順 → 降順 → 解除）で、全ての項目に付ける（利用者の指示。使うかどうかは別）。「今の記事で多い画像」は、その画像を使っている記事の数で、「アイキャッチ」は設定した画像の WordPress の番号で並べる。この2つは画像を出す項目のため、検索可にはできない（開発支援AIの判断）。
* 「アイキャッチ」の列は、設定した画像と、その名前・大きさ。設定がないときは「親のカテゴリの設定を使う」と出し、実際に使う親の画像を薄く出す（親にもないときは「アイキャッチは付きません」）。
* 一覧パネルのアイコンは DB と設定（歯車）。DB のアイコンは、アイキャッチの設定（category_eyecatches）の一覧を開く（ツールチップ「DB（カテゴリのアイキャッチ一覧）」。利用者の指示）。一覧の対象（カテゴリ）と別のテーブルのため、カテゴリの検索条件は引き継がない（共通の一覧パネルに、条件を引き継がない指定 $dbCarry を足した。開発支援AIの判断）。
* 「履歴」パネルは出さない（アイキャッチの設定には変更履歴のテーブルがないため。一覧の対象のカテゴリの変更履歴は、カテゴリ一覧の「履歴」パネルで見る）。
* 「今の記事で多い画像」の横の「これにする」のボタンは、なくした（ポップアップの画像の並びの1つ目に、記事で多い画像を出すため。表の中の操作を「編集」の1つにそろえる。確認画面の2回目で決めた形）。

**D-186-02 行の「編集」で開くアイキャッチのポップアップで、1カテゴリずつ更新する**
* 利用者の指示（2026-12-14）。表の右端（行ごとの操作の列。D-153-06）の「編集」で、アイキャッチのポップアップ（編集のモード。題名「アイキャッチ」）を開き、画像を1つ選んで「更新」すると、そのカテゴリだけをすぐ保存する。画面を開き直し（今の検索条件・並び・ページのまま）、上に「「名前」のアイキャッチを更新しました。」と出す。送るボタンは「更新」で、BlogOS の中だけを変えるため BlogOS のアイコン（4-4）。「編集」は開くだけのため、アイコンは付けない。
* 表の下の「保存する」（まとめて保存）は、なくした。送り先 PUT /images/eyecatches（images.eyecatches.update）は、カテゴリ1つ（category_id）と画像（media_id。空なら設定を外す）を受け取る形にした。
* ポップアップの画像は、以前の選ぶ欄の上限（新しい順に500枚）をなくして全部を出す（利用者の指示。本番は248枚）。WordPress のメディアの全ての画像を出し、アイキャッチらしい画像に絞らない（利用者の指示）。
  画像の画面と同じく、「全○件」→ 小さな画像の並び（パソコンは4列、スマホは2列）→「全○件を表示」（ページが複数なら「全○件中 a〜b件を表示」）とページ送り（1ページ50枚。ListPage::PER_PAGE）で出す。開いたときは、今の設定の画像があるページを出す。選んだ画像は、ページを移っても覚えておく。
* 並びは、先頭に「親のカテゴリの設定を使う」（設定を外す。ページ送りの外で、いつも出す。全○件には数えない）、画像の並びの1つ目に、そのカテゴリの記事で多い画像（「記事で多い（N記事）」の印）、その後は WordPress の番号の新しい順（以前の選ぶ欄と同じ）。
* 「全○件」からページ送りまでの部分だけがスクロールし、「更新」「キャンセル」はいつも見える。
* 確認画面で「今の記事で多い画像」が出ない行があった件は、本番で確かめた（2026-12-14）：記事で多い画像は25カテゴリ・12枚で、全て WordPress のメディアに残り、全てのアドレスが開けた。出なかったのは、確認画面の画像を撮るときに、遅れて読む指定の画像が読み込まれていなかったため（画面の不具合ではない）。
* 実装（項目186）：app/Http/Controllers/Images/EyecatchController.php、app/Repositories/ImageRepository.php（selectableMedia の上限を外した）、app/Support/ListSettings/Definitions/EyecatchList.php（新規）、app/Support/ListSettings/ListDefinitions.php、resources/views/images/eyecatches.blade.php、resources/views/images/partials/eyecatch-edit-button.blade.php（新規）、resources/views/partials/list/list-panel.blade.php（$dbCarry）、public/css/blogos.css。
* テスト：tests/Feature/Images/ImageTest.php（test_category_eyecatches）、tests/Feature/ListPanelTest.php（共通の一覧パネルを使う画面に移した）。

### 項目187：カテゴリごとのアイキャッチの一覧から「今の記事で多い画像」の列をなくす（2026-12-14）

**D-187-01 一覧の表から「今の記事で多い画像」の列をなくす**
* 利用者の指示（2026-12-14）。カテゴリごとのアイキャッチの一覧（D-186-01）の表から、「今の記事で多い画像」の列をなくす。表の列は ID・親カテゴリ・名前・記事・アイキャッチ・操作（「編集」）になる。
* 表示項目のポップアップでも選べないようにした（一覧の定義の計算した項目から外した。開発支援AIの判断）。
* 記事で多い画像は、今までどおり「編集」のポップアップの画像の並びの1つ目に「記事で多い（N記事）」の印を付けて出す（D-186-02）。画面の上の説明の文も、ポップアップの「記事で多い」の説明にした。
* 実装（項目187）：app/Support/ListSettings/Definitions/EyecatchList.php、resources/views/images/eyecatches.blade.php、public/css/blogos.css（使わなくなった .eyecatch-used を外した）。
* テスト：tests/Feature/Images/ImageTest.php（test_category_eyecatches）。

### 項目188：記事の詳細のアイキャッチ・カテゴリ一覧のリンク・再評価の対象と古い記録の削除のパネルの移設（2026-12-14）

**D-188-01 投稿詳細・固定ページ詳細の題名の左に、アイキャッチを出す**
* 利用者の指示（2026-12-14）。画面の題名（記事のタイトル）の左に、記事のアイキャッチの画像（WordPress のメディアから同期した画像。パソコンは 96px、スマホは 64px の正方形で切り取って出す）を出す。
* 画像は、記事のメディアの ID（featured_media_id）の画像。なければ、WordPress のアイキャッチの番号（wordpress_featured_media_id）で同じブログのメディアを探す。アイキャッチのない記事・WordPress で削除された画像は、画像を出さない（開発支援AIの判断）。
* 実装：ArticleRepository::featuredMedia を足した。

**D-188-02 カテゴリ一覧の上のリンクに「カテゴリごとのアイキャッチ」を足す**
* 利用者の指示（2026-12-14）。上のリンクを「子カテゴリ案一覧 / カテゴリごとのアイキャッチ」にする（以前は「子カテゴリ案一覧」だけ。D-151-01）。

**D-188-03 AIの設定の「今日の時点で対象になる記事」を、定期実行「記事の再評価」の詳細に移す**
* 利用者の指示（2026-12-14）。画面「AIの設定」の「今日の時点で対象になる記事」パネルは、記事の再評価の対象（まとめて実行の「再評価が必要な記事」と同じ。D-25）を出していたため、定期実行「記事の再評価」の詳細（/scheduled-tasks/ai:auto-reevaluate）の「詳細」パネルの下に移す。説明の文（次の実行で再評価する件数・今日の残り・まとめて実行へのリンク）も一緒に移した。画面「AIの設定」は、API実行の料金表の値下がりだけになる。
* 表は共通のルールの一覧の表（1つの DB のテーブルの一覧ではないため、App\Support\SortableList と partials/list/sortable-table。D-177-01）にした：「全○件」→ 15行でスクロールする表 →「全○件中 a〜b件を表示」とページ送り。見出しで並べ替える。
  パネルの題名は「今日の時点で対象になる記事」（件数は「全○件」で出すため、題名から外した）。列は、再評価する順（「順」。新しく足した。最初の並びで見出しに ↑）・理由・記事・最新の評価・評価日（開発支援AIの判断）。
* 選択中のブログの記事を出す（定期実行の詳細の画面はブログに関係しないため、ブログを選んでいないときは、選ぶように出す）。
* 実装：ScheduledTaskController::show（reevaluationTargets）、resources/views/scheduled-tasks/partials/target-row.blade.php（新規）。

**D-188-04 XServer情報の「古い記録の削除」を、定期実行「古い記録の削除」の詳細に移す**
* 利用者の指示（2026-12-14）。画面「XServer情報」の「古い記録の削除」パネルは、定期実行「古い記録の削除」が消す記録（記録ごとの件数・一番古い記録・今削除の対象）を出していたため、定期実行「古い記録の削除」の詳細（/scheduled-tasks/model:prune）の「詳細」パネルの下に、そのまま移す（題名・「?」の説明・共通の一覧の表。D-177-01）。
* 実装：ScheduledTaskController::show（prunableTargets）、resources/views/server/partials/prunable-row.blade.php を resources/views/scheduled-tasks/partials/prunable-row.blade.php に移した。
* 実装（項目188）：app/Http/Controllers/Articles/ArticleController.php、app/Repositories/ArticleRepository.php、app/Http/Controllers/ScheduledTaskController.php、app/Http/Controllers/Ai/AiSettingsController.php、app/Http/Controllers/ServerStatusController.php、resources/views/articles/show.blade.php、resources/views/categories/index.blade.php、resources/views/scheduled-tasks/show.blade.php、resources/views/ai/settings/edit.blade.php、resources/views/server/index.blade.php、public/css/blogos.css。
* テスト：tests/Feature/Articles/ArticleScreensTest.php（test_article_title_shows_featured_image を足した）、tests/Feature/Quality/AiBatchTest.php、tests/Feature/SortableTablesTest.php、tests/Feature/ServerStatusTest.php、tests/Feature/Categories/CategorySuggestionTest.php。

### 項目189：メニューの「AI」と画面「AIの設定」をなくす・反映記録と定期実行の履歴を共通の一覧にする（2026-12-14）

**D-189-01 投稿一覧・固定ページ一覧の新規のボタンは、画面「AIの実行：新規記事作成」を開く**
* 利用者の指示（2026-12-14）。投稿一覧の「新しい投稿の編集案を作る」・固定ページ一覧の「新しい固定ページの編集案を作る」は、押すとすぐに空の編集案を作っていた（drafts.store）。これを、画面「AIの実行：新規記事作成」（/ai/create?mode=new_article）を開くだけにする。
* 開いたときは、記事の種類（投稿・固定ページ）を、押した一覧に合わせて選んでおく（URL の target_type。開発支援AIの判断）。画面を開くだけで、WordPress も BlogOS の DB も変えないため、ボタンにアイコンは付けない（D-121-01 の「この案で新規記事を作る」と同じ）。
* メニューの「AI → AIで新規記事の案を作る」はなくす。声で開ける画面には残す（キーは今までと同じ）。
* 記事の詳細の「この記事の編集案を作る」は今のまま（drafts.store を使う）。

**D-189-02 投稿詳細・固定ページ詳細の「反映記録」を、共通の一覧パネルにする**
* 利用者の指示（2026-12-14）。「反映記録」パネルの中身（以前は「#ID 操作 / 状態 / 日時（承認）」の列挙。新しい50件）を、共通の一覧パネル（D-160-03）にする：「検索条件」（投稿（固定ページ）：#ID）→「全○件」→ 15行でスクロールする表 → ページ送り。見出しで並べ替え、題名の行の右端に DB と設定（歯車）のアイコン。
* 行は、開いている記事の WordPress への反映の記録だけ。最初の並びは新しい順（ID の見出しに ↓）。条件パネル・その下の履歴パネルは出さない（詳細の画面の中のパネルのため。D-154-02 と同じ）。
* 項目・リンク・行の色は、WordPress反映履歴一覧（D-153-15）と同じ。最初の設定は ID・操作・状態・承認・日時・メッセージ（この記事だけのため「対象」の列を外し、メッセージを足した。表示項目のポップアップの題名は「記事詳細反映記録表示項目」。投稿と固定ページで同じ設定。開発支援AIの判断）。
* DB のアイコンは、BlogOS の DB の反映の記録の一覧を、この記事の反映の記録の ID の条件で開く。
* 実装：App\Support\ListSettings\Definitions\ArticlePushOperationList（新規。PushOperationList を元にする）。ArticleRepository::pushOperations は使わなくなったため消した。

**D-189-03 画面「AIの設定」をなくし、料金表の値下がりを画面「AIの費用と残高」に移す**
* 利用者の指示（2026-12-14）。画面「AIの設定」に残っていた「API実行の料金表の値下がり（確認待ち）」パネルを、画面「AIの費用と残高（OpenAI）」の「残高の見込み」パネルの下に、そのまま移す。これで画面「AIの設定」に出すものがなくなるため、画面（GET /ai/settings）と、メニューの「AI → AIの設定」をなくす。
* 記事の再評価の設定の保存（PUT /ai/settings。ai.settings.update）は、定期実行「記事の再評価」の設定のポップアップが使うため残す（GET /ai/settings を開くと 405）。
* 値下がりの「反映する」「反映しない」の後と、お知らせの「値下がりを確認する」は、画面「AIの費用と残高」（#prices）を開く。まとめて実行の画面の上のリンク「AIの設定（自動の再評価）」は「記事の再評価（自動の再評価）」（定期実行「記事の再評価」の詳細）にした。画面「AIの設定」を案内していた文も直した（開発支援AIの判断）。

**D-189-04 「AIの費用と残高」をメニューの「設定 → OpenAI」に移し、メニューの「AI」をなくす**
* 利用者の指示（2026-12-14）。メニューの「AI → AIの費用と残高」を「設定 → OpenAI」の「音声操作」の上に移す。これでメニューの「AI」の中の項目がなくなるため、ヘッダーのメニューから「AI」をなくす（種類の並びは「記事・収益・画像・分析・管理・履歴・設定・情報」。D-167-01 の並びから「AI」を外した）。
* 「AIの費用と残高」は、以前と同じく、ブログを選んでいるときだけ出す（残高・課金の登録が選択中のブログの画面の処理のため）。メニューの下の階層の項目も、ブログを選んでいるときだけ出せるようにした（MenuItems::links）。

**D-189-05 定期実行の詳細の一番下に「履歴」パネルを足し、「前回実行」の欄の「定期実行履歴」のリンクをなくす**
* 利用者の指示（2026-12-14）。定期実行の各詳細の画面（/scheduled-tasks/{key}）の一番下に「履歴」パネルを置き、その定期実行の記録（定期実行・即時実行）だけを共通の一覧パネル（「検索条件」（定期実行：名前）・全○件・15行でスクロール・ページ送り・DB と設定のアイコン）で出す。
* 項目・出し方は定期実行履歴一覧（D-153-11）と同じ。最初の設定から「内容」の列を外した（この定期実行だけのため）。最初の並びは開始の新しい順。表示項目のポップアップの題名は「定期実行詳細履歴表示項目」（全ての定期実行で同じ設定。開発支援AIの判断）。DB のアイコンは、BlogOS の DB の定期実行の記録の一覧を、この定期実行のキーの条件で開く。
* 「詳細」パネルの「前回実行」の欄の「定期実行履歴」のリンクは、画面の上のリンクと同じため、なくす。
* 実装：App\Support\ListSettings\Definitions\ScheduledTaskDetailRunList（新規。ScheduledTaskRunList を元にする）。
* 実装（項目189）：app/Support/DashboardLinks.php、app/Support/MenuItems.php、app/Services/Voice/VoiceTools.php、app/Http/Controllers/Articles/ArticleController.php、app/Repositories/ArticleRepository.php、app/Http/Controllers/Ai/AiSettingsController.php、app/Http/Controllers/Ai/AiCreditController.php、app/Http/Controllers/Ai/AiPriceController.php、app/Http/Controllers/ScheduledTaskController.php、app/Services/Notices/NoticeService.php、app/Support/ListSettings/ListDefinitions.php、app/Support/ListSettings/Definitions/PushOperationList.php・ScheduledTaskRunList.php（final を外した）、routes/web.php、resources/views/articles/index.blade.php、resources/views/articles/show.blade.php、resources/views/ai/generations/create.blade.php、resources/views/ai/credits/index.blade.php、resources/views/ai/batches/create.blade.php、resources/views/ai/prices/index.blade.php・history.blade.php、resources/views/ai/settings/reevaluation-modal.blade.php、resources/views/scheduled-tasks/show.blade.php・modal.blade.php。resources/views/ai/settings/edit.blade.php は消した。
* テスト：tests/Feature/Articles/ArticleScreensTest.php（test_new_article_buttons_open_ai_new_article_screen・test_article_push_operations_panel_is_common_list を足した）、tests/Feature/ScheduledTaskTest.php（test_detail_shows_history_of_the_task_only を足した）、tests/Feature/ThemeTest.php、tests/Feature/ListSettingsTest.php、tests/Feature/Quality/AiPriceTest.php、tests/Feature/Quality/AiCreditTest.php、tests/Feature/Quality/AiBatchTest.php、tests/Feature/HistoryMenuMoveTest.php、tests/Feature/PagesSmokeTest.php、tests/Feature/VoiceTest.php。

### 項目190：古い画像の移し替えの画面をなくす（2026-12-15）

**D-190-01 画面「古い画像の移し替え」（/images/legacy）をなくす**
* 利用者の指示（2026-12-15）。移し替え（D-90）のために用意した画面で、移し替えが済んだため不要になった。
* 本番で確かめた事実（2026-12-15。読むだけ）：WordPress の /wp-content/ の下に img のフォルダはない。BlogOS の記事（投稿・固定ページ）の本文に /wp-content/img/ を含むものは0件。
* なくしたもの：画面（GET /images/legacy。images.legacy）と、その画面だけが使っていた、削除できる古いファイルの一覧・削除のコマンド（D-90-03）・古い画像が残っている記事の一覧。画面「画像」の上のリンク「古い画像（/wp-content/img/）の移し替え」と、投稿詳細・固定ページ詳細の「古い画像の移し替え」パネルの、この画面へのリンクと「?」の手順5も外した。
* 残したもの：投稿詳細・固定ページ詳細の「古い画像の移し替え」パネル（本文に古い画像があるときだけ出る。今は出ない）と、その取り込み・確認・登録・置き換えの処理、取り込んだ画像の記録（images.legacy_path・作り方 legacy）。これらは今回の指示の対象外のため、今のまま残す（開発支援AIの判断）。
* 実装：app/Services/Images/LegacyImageService.php（remaining・deletion と、それだけが使う関数を外した）、app/Http/Controllers/Images/LegacyImageController.php（index を外した）、routes/web.php、resources/views/images/index.blade.php、resources/views/articles/show.blade.php。resources/views/images/legacy.blade.php は消した。
* テスト：tests/Feature/Images/LegacyImageTest.php（test_deletion_list_excludes_files_still_used_anywhere を外し、test_legacy_list_screen_is_removed を足した）、tests/Feature/Images/ImageListScreenTest.php（test_other_screens_link_with_new_name から画面を外した）。

### 項目191：画面「画像」に WordPress のメディアにだけある画像も出す（2026-12-16）

**D-191-01 画面「画像」の一覧に、BlogOS の画像とつながっていない WordPress のメディアの画像も出し、条件に「出どころ」を足す**
* 利用者の指示（2026-12-16）。画面「画像」は BlogOS の画像（images）だけを出していたため、BlogOS を通さずに WordPress で入れた画像（本番で 21件。メディア 248件のうち 227件は BlogOS の画像とつながっている。2026-12-16 に読むだけで確かめた）が出ていなかった。BlogOS から登録したもの・BlogOS で作って未登録のもの・元から WordPress にあるもの、全てを出す。
* 出し方は、1つの一覧に並べる（利用者の判断。同期で BlogOS の画像の記録を作る案は採らない）。DB には書かず、同期のたびに自然に合う。
* 出すメディア：このブログのメディアのうち、画像（mime_type が image/…）で、WordPress で削除していないもので、どの BlogOS の画像ともつながっていないもの。
* 並びは新しい順（画像は作った日時、メディアは WordPress にアップロードした日時）。メディアの行は、縮小版（medium。なければ元の画像）・タイトル・「WordPress のメディア #ID / WordPress にだけある」を出し、押すとメディアの詳細（/terms/media/{id}/edit）を開く。
* 条件パネルに「出どころ」（全て／BlogOS（WordPress に未登録）／BlogOS（WordPress に登録済み）／WordPress にだけある）を足し、検索条件にも出す。メディアには種類・状態がないため、種類か状態で絞り込んだときはメディアを出さない。
* 実装：app/Enums/ImageOrigin.php（新規。DB の列ではなく絞り込みの値）、app/Repositories/ImageRepository.php（listForBlog）、app/Http/Controllers/Images/ImageController.php（index）、resources/views/images/index.blade.php。
* テスト：tests/Feature/Images/ImageListScreenTest.php（test_wordpress_only_media_are_listed_with_images を足した）。

### 項目192：一覧の表の高さを、折り返しのない1行×15行に固定する（2026-12-16）

**D-192-01 一覧の表の高さは、どの表も「見出し1行＋折り返しのない1行×15行」に固定し、超える分は表の中でスクロールする**
* 利用者の指示（2026-12-16）。D-153-12 の「15行を超える分は表の中でスクロール」は、表の1〜15行目の実際の高さを表の高さにしていたため、行に折り返しがある表ほど高くなり、表ごとに高さが違っていた（スマホの幅では、行ごとのカードの形になるため、手元で 610〜6258px）。全ての表で高さをそろえる。
* 1行の高さは、表と同じ class の見えない表（見出し1行・折り返しのない1行）をその場に置いて測る（テーマ・画面の幅による違いも入る）。行が少ない表は、行の分の高さのまま（固定するのは上限の高さ。開発支援AIの判断）。
* 対象：共通の一覧パネル（partials/list/list-panel）、画面で集めた行の表（partials/list/sortable-table）、同じ形の表（アクティビティログ・AI稼働状況の詳細・教材一覧。data-list-scroll）。
* 実装：public/js/list-settings.js（fitTables）、public/css/blogos.css・resources/views/partials/list/list-panel.blade.php・sortable-table.blade.php（説明だけ）。
* テスト：JavaScript の動きのため、PHPUnit のテストはない。確認画面の履歴 r127 で、表の高さを測って確かめた。

### 項目193：記事の詳細のパネルと5つの画面の表を、表の共通ルールにそろえる（2026-12-16）

利用者の指示：表の共通ルール（全○件・見出しでの並べ替え・最初の並びの ↑↓・ページ送り・15行分の高さ）に従い、投稿詳細・固定ページ詳細の「品質評価」「Googleの指標」の検索クエリ・「紹介している教材」「記事同士の関係」の表と、タイトル・メタディスクリプションの改善の候補・内部リンクの確認・記事の教材の見直し・記事の実績と次にやること・インデックスの登録状態の表を直す。
1つの DB のテーブルの行の表は共通の一覧パネル（D-160-03）、画面で集めた行の表は共通の表（D-177-01）にする（開発支援AIの判断）。

**D-193-01 投稿詳細・固定ページ詳細の「品質評価」「紹介している教材」「記事同士の関係」パネルは、共通の一覧パネルにする**
* 一覧の定義：ArticleEvaluationList（article-evaluations。最初は ID の降順）・ArticleMaterialList（article-materials。ID の昇順＝本文の順）・ArticleRelationList（article-relations。関係の昇順、同じ関係は並び順）。土台は ArticleDetailList（この記事の行・「検索条件」に「投稿（固定ページ）：#ID」・DB のアイコンはこの記事の行の ID の集まり・URL の引数の頭を一覧ごとに分ける）。
* パネルの中の一覧以外の部分（人が確定した最新の評価と AI・人の評価のリンク・AI実行記録、最新の見直しと AIで教材を見直すフォーム、関係を追加する記事を探すフォーム）は、一覧の上・下にそのまま置く。記事同士の関係の削除のボタンは、行ごとの操作の列（右端）。
* 紹介している教材の見出しの「?」（記録の元・見直しの説明）は、共通の一覧パネルの見出しに「?」を置けないため、なくなった。

**D-193-02 「Googleの指標」の検索クエリの表は、共通の表にする（最初はクリックの降順）**

**D-193-03 インデックスの登録状態の記事の一覧は、共通の一覧パネルにする**
* 一覧の定義：IndexStatusList（index-statuses）。行は公開中の記事の登録状態のうち、登録済み以外（分類ごとの件数のリンクで分類を選んだときは、その分類。「検索条件」に分類）。最初は分類の昇順（同じ分類は記事のタイトルの順）。「AIで改修案を作る」は行ごとの操作の列。

**D-193-04 タイトル・メタディスクリプションの改善の候補の「一覧」は、共通の表にする（最初は取りこぼしの降順）**

**D-193-05 内部リンクの確認のリンク切れ・古い URL・カテゴリの一覧へのリンクの表は、種類ごとの共通の表にする（最初はリンク元の記事の昇順）**
* 孤立記事・ロードマップに載っていない記事・ほかの記事へのリンクがない記事は、表ではない（箇条書き）ため変えない。

**D-193-06 記事の教材の見直しの「見直しが必要な記事」の表は、共通の表にする（最初は記事の昇順。「AIで見直す」「このままでよい」は右端の列）**

**D-193-07 記事の実績と次にやることの「一覧」は、共通の表にする（最初は次にやることの昇順＝次にやることがある記事が先）**
* 以前の「並び順」のリンク（?sort=affiliate。アフィリエイトのクリックの多い順。D-91-07）は、「アフィリエイトのクリック」の見出しでの並べ替えに置き換えた。期間・次にやることの絞り込みのリンクは、表の並べ替えを引き継ぐ。
* 並べ替えの見出しは折り返さないため、長い見出しのままでは表が幅に収まらず、パソコンの幅でも行ごとのカードの形になった。見出しを「クリック率」（以前は「クリック率（目安）」）・「平均順位」（「平均掲載順位」）・「アフィリエイト」（「アフィリエイトのクリック」）・「品質評価」（「品質評価（検索結果で選ばれるか・検索意図）」）に短くし、説明は表の上の文に移した。

* 実装：app/Support/ListSettings/Definitions/ArticleDetailList.php・ArticleEvaluationList.php・ArticleMaterialList.php・ArticleRelationList.php・IndexStatusList.php（新規）、ListDefinitions.php、ArticleController・ArticleTitleController・InternalLinkCheckController・MaterialReviewController・PerformanceController・GoogleIndexController、articles/show・titles・link-check、materials/reviews/index、analytics/performance、google/index-status の各画面と、行・パネルの部品（articles/partials・materials/reviews/partials・analytics/partials・google/partials）。
* テスト：ArticleScreensTest（記事同士の関係のパネル）・MaterialTest（紹介している教材・教材の見直し）・GoogleIntegrationTest（記事の実績の並べ替え）・GoogleIndexTest・ArticleTitleTest・InternalLinkCheckTest・ListSettingsTest・ListPanelTest。

### 項目194：記事の詳細と編集案の画面のパネルの見直し、条件パネルの「指定なし」の統一（2026-12-17）

利用者の指示：投稿詳細・固定ページ詳細の「古い画像の移し替え」パネルとその処理をなくす。「品質評価」パネルの中の AI実行記録のリンク、「ページの速さ（PageSpeed Insights）」パネルの中のたたんだ「測定の記録」と「携帯／デスクトップ：合格しなかった項目」を、それぞれのパネルにして表の共通ルールにそろえる。編集案の画面の「指摘と対応」の表も、表の共通ルールにそろえる。条件パネルの欄は「（指定なし）」にそろえ、指定なしの項目は一覧パネルの検索条件に出さない。

**D-194-01 投稿詳細・固定ページ詳細の「古い画像の移し替え」パネルと、その処理（取り込み・確認・WordPress への登録・置き換え。D-90）をなくす**
* 移し替えが済んだため（本番に /wp-content/img/ のフォルダがなく、本文に /wp-content/img/ を含む記事が0件。D-190-01 で確かめた）。画面「古い画像の移し替え」は D-190-01 でなくした。
* 取り込んだ画像（images の source が legacy、legacy_path）と、編集案の auto_reason の legacy_images は、データとして残す（意味は DB確認の説明のまま）。
* なくしたもの：LegacyImageService・LegacyImageController・画面 images/legacy-replace・5つのルート（articles.legacy-images.*）。

**D-194-02 投稿詳細・固定ページ詳細に「AI実行履歴」パネルを足し、この記事を対象にした AI の実行を共通の一覧パネルで出す**
* 一覧の定義：ArticleAiGenerationList（article-ai-generations。「品質評価」パネルの下。最初は ID の降順）。項目は AI実行履歴一覧と同じ。以前の「品質評価」パネルの中の「AI実行記録：」のリンクの列挙（新しい30件）はなくした。

**D-194-03 投稿詳細・固定ページ詳細に「PageSpeed Insights測定履歴」パネルを足し、この記事の測定の記録を共通の一覧パネルで出す**
* 一覧の定義：ArticlePageSpeedRunList（article-pagespeed-runs。「ページの速さ」パネルの下。最初は日時の降順）。項目は PageSpeed Insightsとの同期履歴一覧と同じ。以前の「ページの速さ」パネルの中のたたんだ「測定の記録」の表はなくした。

**D-194-04 投稿詳細・固定ページ詳細に「携帯：合格しなかった項目」「デスクトップ：合格しなかった項目」パネルを足し、端末ごとの最新の測定の合格しなかった項目を共通の表で出す**
* 1つの DB のテーブルの行ではない（最新の測定の結果の中の項目）ため、共通の表（SortableList）にする（D-177-01）。列は区分・項目・値・点数（0〜100）。最初は区分の順（パフォーマンス・ユーザー補助・おすすめの方法・SEO）。
* 測っていない端末も、パネルを出す（「まだ測っていません。」と0件の表）。PageSpeed Insights情報の画面のトップページの結果は、今のまま（たたんだ列挙）。

**D-194-05 編集案の画面の「指摘と対応」の表を、共通の一覧パネルにする**
* 一覧の定義：DraftRevisionFindingList（draft-revision-findings）。行は、この編集案の最新の記事改修に渡した指摘。最初は番号の昇順。未解消の行は赤、一部解消の行は黄（以前と同じ）。
* 説明・観点ごとの適合度・解消の件数は一覧の上に、もう一度改修する案内は一覧の下に置く（同じパネルの中）。

**D-194-06 条件パネルの欄の指定なしは「（指定なし）」にそろえ、一覧パネルの「検索条件」には指定した項目だけを出す**
* 共通の条件パネル（partials/list/filter-panel）はもともと「（指定なし）」で、指定なしの項目を検索条件に出していなかった。画面で書いた条件パネル（画像・教材一覧・アクティビティログ）の「全て」を「（指定なし）」にし、検索条件に「全て」と出すのをやめた（どれも指定なしなら「検索条件」の表も出さない。アクティビティログの期間は、いつも指定があるため出す）。
* AI の教材の企画のポップアップの「全て」は、条件パネルではないため変えない。

* 実装：app/Support/ListSettings/Definitions/ArticleAiGenerationList.php・ArticlePageSpeedRunList.php・DraftRevisionFindingList.php（新規）、ListDefinitions.php、ArticleController・DraftController、articles/show・drafts/edit・pagespeed/scores・images/index・materials/index・activities/index と部品（articles/partials/audit-row・drafts/partials/findings-summary・findings-retry）、routes/web.php。
* テスト：ArticleScreensTest（AI実行履歴のパネル）・PageSpeedTest・RevisionFindingsTest・LegacyImageTest・ActivityLogTest・ImageListScreenTest・MaterialListTest・ListSettingsTest・ButtonIconTest・ListPanelTest。

### 項目195：記事ごとの PageSpeed Insights詳細の画面を作る（2026-12-17）

利用者の指示：投稿詳細・固定ページ詳細の「ページの速さ（PageSpeed Insights）」「PageSpeed Insights測定履歴」「携帯：合格しなかった項目」「デスクトップ：合格しなかった項目」の4つのパネルを、そのまま新しい画面「PageSpeed Insights詳細」に移す。投稿詳細・固定ページ詳細には「ページの速さ（PageSpeed Insights）」パネルだけを残し、中身は円グラフ8つと、その下の右端の「詳細」ボタン（押すと新しい画面を開く）にする。

**D-195-01 記事ごとの PageSpeed Insights詳細の画面を作り、投稿詳細・固定ページ詳細の「ページの速さ」パネルは円グラフと「詳細」ボタンだけにする**
* 画面：PageSpeed Insights詳細（URL は /articles/{posts|pages}/{id}/pagespeed、ルート名 articles.pagespeed）。題名は「PageSpeed Insights：記事のタイトル」、上のリンクは開く元の投稿詳細・固定ページ詳細（BLOGOS_UI 2-2）。
* 中身は、以前の投稿詳細・固定ページ詳細の4つのパネルのまま（ページの速さ：円グラフ・表・PageSpeed Insights情報へのリンク・今すぐ測定。PageSpeed Insights測定履歴：D-194-03。合格しなかった項目：D-194-04）。今すぐ測定の後は、この画面に戻る。
* 投稿詳細・固定ページ詳細の「ページの速さ（PageSpeed Insights）」パネル：携帯・デスクトップ × 4つの区分の円グラフ8つと、その下の右端の「詳細」ボタンだけ。まだ測っていない記事は「まだ測っていません。」と「詳細」ボタン。
* 一覧の定義 ArticlePageSpeedRunList（article-pagespeed-runs）の題名（表示項目のポップアップの題名）は、「記事詳細PageSpeed Insights測定履歴」から「PageSpeed Insights詳細測定履歴」に変えた。キーは変えない（表示項目の設定は引き継ぐ）。
* PageSpeed Insights情報の画面の記事へのリンクは、今のまま記事の詳細に向ける。

* 実装：app/Http/Controllers/Articles/ArticlePageSpeedController.php（新規）、ArticleController、routes/web.php、articles/pagespeed（新規）・articles/show、ArticlePageSpeedRunList。
* テスト：PageSpeedTest（投稿詳細の円グラフと「詳細」ボタン・PageSpeed Insights詳細の4つのパネル・今すぐ測定の戻り先・固定ページ・ない記事）・ListSettingsTest。

### 項目196：PageSpeed Insights情報のトップページの「合格しなかった項目」をパネルにする（2026-12-17）

利用者の指示：PageSpeed Insights情報の画面の「トップページ」パネルの中のたたんだ「合格しなかった項目」を、PageSpeed Insights詳細（D-194-04・D-195-01）と同じく、パネルに分けて一覧表で出す。

**D-196-01 PageSpeed Insights情報の「トップページ」パネルの下に「トップページ（携帯／デスクトップ）：合格しなかった項目」パネルを足し、トップページの最新の測定の合格しなかった項目を共通の表で出す**
* 表は PageSpeed Insights詳細の「携帯：合格しなかった項目」「デスクトップ：合格しなかった項目」と同じ（共通の表。列は区分・項目・値・点数。最初は区分の順）。パネルの部品（pagespeed/audit-panel）と表の作り方（PageSpeedReportService::auditList）を、2つの画面で共通にした。
* 端末は、画面の「表示条件」で選んだ方だけ（以前のたたんだ列挙と同じ）。測っていないときも、パネルを出す（「まだ測っていません。」と0件の表）。
* 以前の「トップページ」パネルの中のたたんだ列挙はなくした。結果の表の部品（pagespeed/scores）から、たたんだ列挙を出す部分をなくした（使う画面がなくなったため）。

* 実装：PageSpeedReportService（auditList）、PageSpeedController・ArticlePageSpeedController、pagespeed/index・pagespeed/scores・articles/pagespeed、pagespeed/audit-panel・pagespeed/partials/audit-row（新規。articles/partials/audit-row から移した）。
* テスト：PageSpeedTest。

### 項目197：教材案一覧の「新しい教材の候補」と、内部リンクの確認の記事の列挙を共通の形にし、「詳細」ボタンを青にする（2026-12-18）

利用者の指示：教材案一覧の「新しい教材の候補」パネルの表に、共通ルールを当てる。内部リンクの確認の「孤立記事」「内部リンクがない記事」などのたたんだ列挙を、共通ルールの一覧表にする。投稿詳細・固定ページ詳細の「ページの速さ」パネルの「詳細」ボタンを、赤ではなく青のボタンにする。

**D-197-01 教材案一覧の「新しい教材の候補」パネルを、共通の一覧パネルにする**
* 1つの DB のテーブル（material_suggestions）の行のため、共通の一覧パネル（D-160-03）。一覧の定義：MaterialCandidateList（material-candidates。題名「教材案一覧新しい教材の候補」）。行は、選択中のブログの確認待ちの新しい教材の候補。最初は ID の昇順（作った順）。
* 項目：名前・種類・版・出版日・新しい版の元の教材・AIの理由・作成日時（以前の表と同じ中身。新しい版の元の教材は、以前は名前の下の注記）。以前の「確認する」のリンクは、ID のリンク（候補の確認の画面）にした。
* 題名の行は「企画」（AI）→ DB → 設定（歯車）のアイコン。候補が0件でもパネルを出す（D-172-02 のまま）。条件パネル・履歴パネルは出さない。
* 「教材の情報の案」パネルは、指示の対象外のため、今の表のまま。

**D-197-02 内部リンクの確認の「孤立記事」「ロードマップに載っていない記事」「内部リンクがない記事」を、種類ごとの共通の表にする**
* 画面で集めた行のため、共通の表（SortableList。D-177-01）。列は記事・内容。最初は記事の順（↑）。上の3つ（リンク切れ・古い URL・カテゴリの一覧へのリンク。D-193-05）と同じ形。
* 以前の題名の件数（「孤立記事（69件）」など）と、たたんだ列挙（20件より多いときは閉じていた）はなくした。件数は「全○件」で出す。

**D-197-03 投稿詳細・固定ページ詳細の「ページの速さ」パネルの「詳細」ボタンを、補助の操作の見た目（青）にする**
* 画面を開くリンクをボタンの形にする a.button-link は主な操作の見た目（赤と金）のため、補助の操作のリンクの形 a.button-link.btn-secondary（補助の操作のボタンと同じ青白い線）を ironman のテーマに足した。blank のテーマの見た目は変わらない。

* 実装：app/Support/ListSettings/Definitions/MaterialCandidateList.php（新規）、ListDefinitions.php、MaterialSuggestionController・InternalLinkCheckController、materials/suggestions/index・articles/link-check・articles/show、articles/partials/link-check-article-row（新規）、public/themes/ironman/css/components/form.css。
* テスト：MaterialTest・PlanningPopupTest・InternalLinkCheckTest・PageSpeedTest・ListSettingsTest。

### 項目198：ironman のアニメーションの設定を専用の画面に移し、右パネル・ポップアップ・AI稼働状況の画像の動きの種類を選べるようにする（2026-12-20）

利用者の指示：右パネル（画面のパネル）の開き方・右パネルを開いたときのアークリアクター・右パネルの中で画面を移るときの動き・ポップアップの開き方・AI稼働状況の画像の動きについて、確認画面で見比べた動きを、どれも設定で選べるようにして BlogOS に入れる。「テーマ切替」のポップアップは「blank」「ironman」の切り替えだけにし、アニメーションの設定は専用の画面に移す。

**D-198-01 画面「アニメーション」を作り、設定を移す**
* メニューの「設定」の「画面のテーマ」の下に「アニメーション」を置く。ironman を適用しているときだけ出す（ほかのテーマで URL を開いたときは、使えないことだけを出す）。「テーマ切替」のポップアップの中の設定の欄（D-73-02）はなくした。
* 一覧は、アニメーション・適用範囲（共通／トップページ／パネル展開）・有効・種類・負荷・編集の列で14項目。「編集」のポップアップで有効・種類を変える。「全て動かす」「全て止める」は、確かめてから変える。
* 設定は、今までどおりブラウザごとに保存する（localStorage の `blogos.animations`。利用者の判断）。種類は `{名前}-type` として足した。前に選んだ設定はそのまま使える。
* サーバーは値を知らないため、並べ替え・保存は画面の JavaScript（`public/js/animations.js`）で行い、共通の表（SortableList。D-177-01）は使わない（見た目は同じにした。開発支援AIの判断）。
* 項目・種類・説明・負荷・初めの値は `App\Support\Animations`。反映する側（ironman の `js/script.js` の ANIMATION_DEFAULTS・ANIMATION_VALUES）と同じことを、テストで確かめる。

**D-198-02 種類を選べる5つの動き**
* 右パネルの開き方：スライド（以前の動き。初めの値）・HUD展開・ホログラム投影・スキャン・起動シーケンス。
* 右パネルを開いたときのアークリアクター：フェード（初めの値）・回転しながら・移動・点火・衝撃波・中心から展開。
* 右パネルの中で画面を移るときの動き：フェード（初めの値）・右パネルに合わせる・ワイプ・ホログラム・スキャン・起動。パンくずリスト・ブラウザの「戻る」で戻るときは、逆向きに動く。
* ポップアップの開き方：HUD展開・ホログラム投影・スキャン・起動シーケンス。初めの値は無効（以前と同じく、動きなしで出る）。
* AI稼働状況の画像：上下（初めの値）・浮遊・鼓動・ホログラム・スキャン・作業中・グリッチ。
* 閉じるときも、選んだ種類の動きで閉じる（開く動きを逆にたどる。利用者の指示）。初めの値は全て以前の動きのため、設定を変えなければ見え方は変わらない。
* 右パネルを開いている間に「右パネルの開き方」「右パネルを開いたときのアークリアクター」を変えたときは、閉じた後の次に開くときから変わる（開いたままのパネルで、開く動きが始まらないように。開発支援AIの判断）。
* パソコンの「動きを減らす」設定のときは、全て止める（D-49-04 のまま）。

**D-198-03 右パネルを開くときのロード中の表示は、必ず開き終わってから出す**
* 開く動きの間は輪を出さず、開き終わっても中の画面がまだ読み込み中のときだけ出す。中の画面は、読み込めたらふわっと出す。設定にはせず、一覧にも出さない（利用者の判断）。ironman だけの動きで、blank は変わらない。

**D-198-04 動きを見比べる画面を、項目ごとに作る**
* 5つの項目の編集のポップアップのリンクから、別のタブで開く（`/animations/{crew・drawer・drawer-reactor・drawer-nav・modal}`）。アークリアクターは、今までの画面「アークリアクターの動き」（D-76）に、編集のポップアップから行く。
* 右パネル・ポップアップの画面は、縮めたトップページの見本を種類ごとに並べ、本番と同じ CSS・JavaScript・速さで、そろえて繰り返し動かす。見本の中身は作った値で、DB のデータは使わない。軽くするため、見比べる動きのほかは止め、アークリアクターは止まった画像（`images/reactor-still.webp`）にした。タブを見ていない間は止まる。

**D-198-05 負荷の目安**
* 新しい5項目の負荷を、Chrome の CPU（1コアを使い切って100。3440×1440 の大きさ・画面を出さない Chrome）で測った。同じ測り方で、アークリアクターは約63（大）、背景の格子の光は約9（中）。
* AI稼働状況の画像（動いている役が7つのとき、動いている間ずっと）：約8〜9、ホログラムだけ約23 → 中。
* 動いている1秒足らずの間だけ増える分：右パネルの開き方 約1〜18 → 小、右パネルの中で画面を移るときの動き 約0〜20 → 小、ポップアップの開き方 約2〜14 → 小、右パネルを開いたときのアークリアクター 測り方のばらつきの中 → ごく小。

**D-198-06 ポップアップを出す・消す処理を1つにまとめる**
* 閉じる動きを付けるため、ポップアップを出す・消す場所を、全て共通の `BlogOS.openModal`・`BlogOS.closeModal`（`public/js/blogos.js`）にした。画面のパネルとポップアップは、開く・閉じる・中の画面を移るときに知らせ（`blogos:screen-*`・`blogos:modal-*`）を出し、動きはテーマの JavaScript が付ける（テーマは見た目だけを担当する。D-16-01）。

* 実装：app/Support/Animations.php・app/Http/Controllers/AnimationController.php・resources/views/animations/（新規）、public/js/animations.js・animation-compare.js（新規）、public/themes/ironman/css/animation/transitions.css（新規）・css/components/crew.css・js/script.js、public/js/blogos.js、MenuItems、layouts/header・head・app、partials/screen-drawer（新規。画面のパネルの枠を分けた）。themes/ironman/components/animation-settings はなくした。
* テスト：AnimationTest（新規）・ThemeTest・DashboardStatusTest・AiCreditTest。

### 項目199：右パネルを開くときも、閉じるときと同じく、トップページを残したままパネルを重ねる（2026-12-20）

利用者の指示：右パネルを開くときと閉じるときで、背景（トップページ）の見え方が違うため、閉じるときの見え方にそろえる。

**D-199-01 開く動きの間は、トップページの中身を残す**（D-59 の「開いている間は、左にアークリアクターだけを出す」を、開き終わってからにする）
* 以前は、開き始めた時にトップページの中身を消していたため、開く間の背景が真っ暗だった。開き終わるまで残し、その後0.2秒で左に残った中身を消す。開き終わった後の見え方は変わらない。
* アークリアクターは、「フェード」「無効」では開き終わるまで真ん中に残し、開き終わってから左に出す（閉じるときは、真ん中に先に戻っているため）。ほかの種類は、今までどおり開き始めから左で動く。どちらも、並びがずれないよう、もとの場所に同じ大きさの空きを置く。
* ironman の、パソコン・タブレットの幅（769px 以上）だけ。右パネルの開き方が無効のときは、今までどおりすぐに切り替わる。

* 実装：public/themes/ironman/js/script.js（startCovering・endCovering）、css/components/drawer.css・css/animation/transitions.css。
* テスト：画面の動きのため、Chrome で確かめた（右パネル6種 × アークリアクター7種、幅 1440・900・390px、開く途中で閉じた場合）。

### 項目200：ironman の日付・日時・時刻の欄に、HUD のカレンダーを出す（2026-12-21）

利用者の指示：日付の欄を押すと出るカレンダー（ブラウザ標準の白いもの）を、ironman の世界観に合う見た目にする。確認画面で3つの案（HUD パネル・リアクター・照準）を見比べ、日時・時刻の欄も合わせた形を見たうえで、案C（照準）に決めた。

**D-200-01 ironman では、日付・日時・時刻の欄に BlogOS のカレンダーを出す**
* ブラウザ標準のカレンダーは CSS で見た目を変えられないため、標準のボタンを隠し、欄の右端に自前のボタン（日付・日時はカレンダー、時刻は時計の形）を置く。押すとカレンダーを開く。
* 欄の種類（`type="date"`・`"datetime-local"`・`"time"`）と送る値は変えない。欄に直接打つこともできる。blank のテーマは、ブラウザ標準のまま。
* 対象は全ての画面の、全ての日付・日時・時刻の欄（今は、一覧の条件パネルの日時の範囲・アクティビティログの期間・教材の出版日と確認した日・教材案の出版日・AIクレジットの日時・定期実行と記事の再評価の時刻）。画面ごとに書かず、テーマの JavaScript が全ての欄に付ける。
* パソコンとスマホの両方で、同じカレンダーを出す（スマホの幅では、日時の時刻の列をカレンダーの下に置く）。

**D-200-02 カレンダーの形（照準）**
* 細い線の格子に日にちを並べ、選んだ日は照準の角の印で囲み、今日は点線で囲む。日曜は赤、土曜は青白い文字。前後の月の日は薄く出す。
* 英字と日本語は、上に英字・下に日本語（または値）の形にそろえる：曜日（SUN／日）、上の年月（DATE／2026/12）、月の表（JAN／1月）、時と分の列（HOUR／時・MIN／分）、時刻（TIME／20:48）。
* 上の行は、左右の端に前の月・次の月のボタン、真ん中に年月。年月を押すと月の表（前の年・次の年のボタン）に変わる。
* 「〜」で並んだ2つの日付の欄（一覧の条件パネルの範囲）は、選んでいる期間を両方のカレンダーで薄く色付けする。
* 下の行：「削除」（欄を空にする）、「今日」（日付）・「現在」（日時・時刻。今の日時を入れる）、「決定」（日時・時刻だけ）。

**D-200-03 動き**
* 日付：日を押すと欄に入れて閉じる。
* 日時：カレンダーの右に時と分の列を並べ、日・時・分を押すたびに欄に入れる（まだ入っていない方は、今日・今の時刻で補う）。「決定」で閉じる。外を押して閉じても、選んだ値は残る。
* 時刻：時と分の列だけを出す。押すたびに欄に入れ、「決定」で閉じる。今の時刻は点線で囲む。
* キーボード：矢印で日を移動、Enter で決定、PageUp・PageDown で月を移動、時と分の列は上下の矢印、Esc で閉じる（Esc では、ポップアップ・右パネルは閉じない）。欄で Alt＋↓ を押しても開く。
* 開くときは、上から下へ0.18秒で見えていく（OS の「動きを減らす」では止まる）。画面「アニメーション」の項目には入れない（開発支援AIの判断）。
* 欄が押せないとき（定期実行の「有効」を外したときなど）は、右端のボタンも押せない。

* 実装：public/themes/ironman/css/components/date-picker.css（新規）・css/style.css、js/script.js（startDatePicker）。
* テスト：ThemeTest（ironman だけでカレンダーを読み込む）。動きは Chrome で確かめた（日付・日時・時刻の欄、幅 1440・390px）。

### 項目201：ironman のロード中の表示を、画面「アニメーション」で6種類から選べるようにする（2026-12-22）

利用者の指示：ロード中の表示（D-163-01 の回る輪）について、確認画面でいくつかの案を見比べたうえで、6種類（今の形・アークリアクター・照準・レーダー・起動の文字・ヘルメットの目）から選べるようにする。アークリアクターの芯は、確認画面で △ から ▽ に変えた。今までの動きと同じく、画面「アニメーション」に組み込む。

**D-201-01 画面「アニメーション」に「ロード中の表示」を足す**
* 適用範囲は「共通」、負荷は「ごく小」（読み込んでいる間だけ動くため）。項目の順は「画面を開いたときの動き」の次。
* 種類：二重の輪（今の形。初めの値）・アークリアクター・照準・レーダー・起動の文字・ヘルメットの目。初めの値は今の形のままにする（設定を変えない限り、見た目は変わらない）。
* 止めたとき（無効）は、二重の輪を止めたまま出す（開発支援AIの判断。読み込み中であることは、暗い膜と輪で分かるようにする）。OS の「動きを減らす」設定のときも同じ（ほかの種類のある動きと同じく、無効として扱う）。
* 見比べる画面（/animations/loading）を足す。カードの中は、縮めたトップページで、ロード中の表示を出す・消すを繰り返す（真ん中のあたりを映す。表示が見やすいよう、真ん中のアークリアクターは隠す）。

**D-201-02 見た目**
* どれも、今と同じく画面を黒で薄くし（右パネルの中の画面を読み込むときは、パネルの中の画面の部分だけ）、真ん中に出す。暗い膜・出す時と消す時は変えない（D-163-01〜03・D-198-03）。
* 新しい5種類は、上に英字・下に「読み込み中」を、真ん中にそろえて出す（レーダーの英字は SCANNING、ほかは LOADING。起動の文字だけ、枠の中で左にそろえる）。二重の輪は今のまま文字を出さない。
* 右パネルの中で画面を移るときの、読み込みを待つ間の輪（D-198）も、選んだ種類で出す。

* 実装：public/themes/ironman/css/animation/loading.css（新規）・css/style.css・css/accessibility.css（止めたとき）、js/script.js（BlogOS.loadingMarkup・設定の項目）、public/js/blogos.js（出すたびに、テーマの中身を入れる。BlogOS.showPageLoading・hidePageLoading）、public/js/animation-compare.js（loading の繰り返し）、app/Support/Animations.php、resources/views/animations/compare・stage。BLOGOS_UI 1-1。
* テスト：AnimationTest（項目の数・見比べる画面・テーマの JavaScript の初めの値と種類）、PageLoadingTest（テーマの中身を入れる処理）。見た目は Chrome で確かめた（6種類、幅 1440・390px）。

### 項目202：ironman のスコアの円グラフを、画面「アニメーション」で6種類から選べるようにする（2026-12-22）

利用者の指示：点数の円グラフ（D-79-06〜10）について、BlogOS の世界観に合うよう電子感を出した案を確認画面で見比べたうえで、出した案を全て選べるようにする。ロード中の表示（D-201）と同じく、画面「アニメーション」に組み込む。

**D-202-01 画面「アニメーション」に「スコアの円グラフ」を足す**
* 適用範囲は「共通」、負荷は「小」。項目の順は「ロード中の表示」の次。
* 種類：標準（今の形。初めの値）・回路・ホログラム・照準・LED・データの輪。初めの値は今の形のままにする（設定を変えない限り、見た目は変わらない）。
* D-79-07 の「動きは付けない」は、ironman で標準のほかの種類を選んだときに限り、この決定で置き換える。標準は今までどおり動きを付けない。ironman 以外のテーマは今のまま。
* 止めたとき（無効）は、選んだ種類の形のまま、動きだけを止める（開発支援AIの判断。LED のランプは点いたまま、数字は初めから点数を出す）。OS の「動きを減らす」設定のときも動きを止める。
* 見比べる画面（/animations/score）を足す。カードの中は、4つの区分の円グラフの見本（点数は見本の値 100・92・72・38。DB のデータは使わない）。

**D-202-02 見た目**
* 回路：外の輪から回路の線が伸び、先の点が明滅する。点数の線の上を光の粒が走る。
* ホログラム：走査線と、上から下へ流れる光の帯。外の輪が回り、ときどきちらつく。数字は色ずれのある光の字。
* 照準：四隅のかぎで囲み、点数の線の上をレーダーのような光が回る。外の目盛りがゆっくり回る。
* LED：点数の線を40個のランプにし、開いたときに順に点く（数字も 0 から数え上がる）。最後のランプは点滅する。下に点数の16進の数字を出す。
* データの輪：内側で、区分の名前と点数の英字が輪になって回る。外に、逆向きに回る弧を2つ置く。
* 標準のほかの種類では、数字を HUD の字体で光らせ、状態を上に英字（GOOD・FAIR・POOR・NO DATA）・下に日本語で出す。PageSpeed Insights の区分の名前も、上に英字（PERFORMANCE・ACCESSIBILITY・BEST PRACTICES・SEO）・下に日本語で出す。円グラフが小さいとき（携帯の幅など）は、円の中の英字・16進の数字は出さない。
* 色と状態の区切り（D-79-06・D-78-09）、大きさ（D-78-10）は変えない。

* 実装：resources/views/partials/score-gauge（ironman のときだけ、種類ごとの部品を置く）・pagespeed/gauges（区分の英字）・animations/stage-score（新規）、public/themes/ironman/css/components/score-gauge.css（新規）・css/style.css・css/accessibility.css（止めたとき）、js/script.js（設定の項目・LED の数え上げ）、public/css/blogos.css（英字を隠す）、public/js/animation-compare.js（none）、app/Support/Animations.php、app/Http/Controllers/AnimationController.php、app/Services/PageSpeed/PageSpeedReportService.php（CATEGORY_ENGLISH）。BLOGOS_UI 1-1。
* テスト：AnimationTest（項目の数・見比べる画面・見本の設定）、ScoreGaugeTest（新規。種類ごとの部品・ほかのテーマ・点数がないとき）。見た目と動きは Chrome で確かめた（6種類、幅 1440・390px。止めたとき動きが止まる・LED の数え上げ）。


### 項目203：ironman のアークリアクターを、8つの固定フレームで留める機械的な形にする（2026-12-23）

利用者の指示：アークリアクターに、参考のイメージ（アークリアクターの完成イメージ）のような機械感を出す。今のアークリアクターを前提にした形を確認画面（blogos-ui-review/top-design）で何度か直したうえで、その形を BlogOS に入れる。パネルの見た目は、まだ入れない。

**D-203-01 アークリアクターの形（D-49-06 の形を置き換える）**
* コイルは10個から8個にする（45°ごと。22.5°ずらし、固定フレームの間に置く）。コイルの間の支えも8つ。
* 8つの固定フレームを、真上から45°ごと（時計の目盛りのように）に置く。フレームは、一番外の金属の輪 → 3層目の光る線の間 → 3層目の内の金属の輪 → 2層目との間の光る線 → 2層目の金属の輪 → コイルの輪 → コアを囲む金属の輪 までを留める（ねじ・溝・光の線つき。頭に小さなランプを置き、ゆっくり明滅させる）。
* 鋼の外枠の金属の輪は、2層目（コイルの輪のすぐ外）に2本、3層目（一番外）に2本にする。光る線（HUD の輪）は、2層目と3層目の間に2本、3層目の2本の金属の輪の間に3本通す。さらに外の光る線（HUD の輪）は今のまま回す。
* ▽のコアは、外の金属・光る帯・内の金属の三層にし、大きくする（形 2 の細い三角の枠は、外の金属にまとめた）。各辺に、光る帯をまたいで外と内の金属をつなぐ細い機械を2つずつ等間隔に置く（計6つ）。
* 中心の光を囲む金属の輪の幅を半分にする（内の縁の位置は変えない）。
* 動き（光の脈打ち・コイルの電気の流れ・HUD の輪の回転）・色（状態ごと）・形の切り替え（reactor_variant）は変えない。新しいランプの明滅は、画面「アニメーション」でアークリアクターを止めたとき・OS の「動きを減らす」設定のときに一緒に止まる。
* トップページ・ログイン画面・画面「アークリアクターの動き」の全てに効く（同じ部品を使うため）。

* 実装：resources/views/themes/ironman/components/reactor（形）・reactor-coils（8個）、public/themes/ironman/css/animation/reactor.css（ランプの明滅）、themes/ironman/README.md。BLOGOS_UI 主な変更。
* テスト：今のテスト（ThemeTest のリアクターの層）のまま通ることを確かめた。見た目は Chrome で確かめた（トップページ・ログイン画面・アークリアクターの動き。幅 1440・390px）。

### 項目204：AI の稼働状況のパネルの題名を、上に英字・下に日本語の2行にする（2026-12-23）

利用者の指示：トップページのパネル・メニュー・「WELCOME TO」の英字と日本語を上下（上が英字・下が日本語）にした案を確認画面（blogos-ui-review/label-stack）で見比べたうえで、まず AI の稼働状況のパネルの分だけ、中央揃えの案（案B）を BlogOS に入れる。

**D-204-01 AI の稼働状況のパネルの題名**
* 役ごとのパネル（PLAN 立案・WRITE 執筆 など）の題名を、上に英字・下に日本語の2行にし、パネルの中央に揃える（D-164-03 の横並びを置き換える）。文字の大きさ・色は変えない。
* ほかの「英字＋日本語」の題名（状態のパネル・メニュー・右のパネル・「WELCOME TO」）は、今の横並びのまま（BLOGOS_UI 2-4）。

* 実装：public/themes/ironman/css/components/crew.css。BLOGOS_UI 2-4。
* テスト：CSS だけの変更のため、今のテストのまま通ることを確かめた。見た目は Chrome で確かめた（幅 1440・390px）。

### 項目205：メニュー・トップページの状態のパネル・「WELCOME TO」・今の日時の札の並べ方（2026-12-23）

利用者の指示：確認画面（blogos-ui-review/label-stack）で見比べた、英字と日本語を上下（上が英字・下が日本語）にする案と、メニューにアイコンを付ける案を BlogOS に入れる。トップページの状態のパネルは、中央揃えではなく左揃えにする。

**D-205-01 メニューの種類**
* 共通ヘッダーのメニューの種類（記事・収益・画像・分析・管理・履歴・設定・情報）を、左にアイコン、右に上に英字・下に日本語の2行（中央揃え）にする（以前は英字と日本語の横並び）。全ての画面で同じ。
* アイコンは BlogOS で用意した線だけの形（partials/menu-icon）。記事：書類、収益：円のコイン、画像：写真、分析：折れ線グラフ、管理：電子回路のチップ、履歴：戻る矢印つきの時計、設定：歯車、情報：i の印。大きさは英字と日本語の2行分の高さ（31px）。色は英字の札と同じ青で、マウスを乗せたとき・開いているときは明るくする。
* blank のテーマは、今までどおり日本語だけ（アイコンも出さない）。

**D-205-02 トップページの状態のパネルの題名**
* 状態のパネル（SYNC 同期 など）の題名を、上に英字・下に日本語の2行にし、左に揃える（以前は横並び）。状態の札（NORMAL など）は右に、2行の真ん中の高さで置く。AI の稼働状況のパネルは中央揃えのまま（D-204-01）。

**D-205-03 「WELCOME TO」**
* 「WELCOME TO」を、ブログ名のボタンの左から、ボタンの上の真ん中に移す。狭い画面で出さないのは今のまま。

**D-205-04 今の日時の札**
* 右上の今の日時の札（SYSTEM TIME・日付と曜日・時刻）の3行を、札の中で中央に揃える（以前は左揃え）。

* 実装：resources/views/partials/menu-icon（新規）・layouts/header・animations/stage（見比べる画面の見本のヘッダー）、public/themes/ironman/css/components/menu.css・dashboard.css・header.css、public/css/blogos.css（アイコンを出さない）。BLOGOS_UI 2-4。
* テスト：MenuIconTest（新規。種類ごとのアイコン・blank では出さない）。今のテスト（メニューの英字の札など）のまま通ることも確かめた。見た目は Chrome で確かめた（トップページ・メニューを開いたところ。幅 1440・390px）。

### 項目206：トップページのパネルの並び（案E）・DBの使用率・リアクターのコイルのガラス（2026-12-24）

利用者の指示：確認画面（blogos-ui-review/top-panels）の案Eを BlogOS に入れる。SEOスコアと DBの使用率の円グラフは、画面「アニメーション」の「スコアの円グラフ」の設定で動きを変える。

**D-206-01 パネルの並び**
* ironman のトップページを、左に記事ステータス・SEOスコア・アフィリエイト、真ん中にアークリアクター、右にアクセス解析・収益サマリー・AIの費用と残高・DBの使用率にする。幅 1280px 以上では、AI の稼働状況の8つのパネルをアークリアクターの周りに輪のように置き（16角形の輪で切った形）、その下に定期実行のパネルを置く。左右の列の上と下の端を揃える。狭い画面では、今までどおり上から順に並べる。
* 同期・WordPress・定期実行の3つの状態のパネルは、定期実行のパネル1つにまとめる（同期の状態・WordPress・止めた・失敗の行。全○件）。内部リンクの状態は記事ステータスのパネルに入れる。
* 下の SYSTEM STATUS の帯と、AI の稼働状況の「AI CREW」の帯はなくす。
* パネルとアークリアクターをつなぐ線は、薄く常に出し、動いている AI のパネルや選んだパネルの線だけ明るくして流す。
* パネルの下のリンクは中央揃え。記事ステータスのリンクは「投稿一覧」だけ（「内部リンクを確認する」はなくす）。
* 収益サマリーの行の左に、AdSense・A8.net・Amazon・もしもアフィリエイトのアイコンを出す。アイコンは BlogOS で用意した形で、各社の公式のロゴではない（public/themes/ironman/images/revenue）。
* SEOスコアのパネルは、点数の円グラフ（4つの項目の平均）と、内部リンク・品質評価・PSI の SEO・PSI のパフォーマンスの横棒の4つ。横棒の色は状態に合わせて青・黄・赤。
* DBの使用率のパネルは、BlogOS の DB と、選んでいるブログ（WordPress）の DB の使用率の円グラフの2つ。使用率は information_schema のテーブルの大きさの合計を、config blogos.server.db_capacity_mb（XServer の DB の容量）で割る。WordPress の DB が見つからないときは「不明」。リンクは置かない。

**D-206-02 アークリアクターのコイルのガラス**
* アークリアクターの8つのコイルに、ガラスの管の中を光と泡が流れる形を重ねる。動きは画面「アニメーション」の「アークリアクター」の設定に従い、動きを減らす設定では止める。

**D-206-03 状態の札の決め方**
* SEOスコア：90点以上 NORMAL、50点以上 CAUTION、50点未満 ALERT、値がないとき STANDBY。
* アクセス解析（30日の PV）・収益サマリー（今月の AdSense）：前の期間（前の30日・前の月の同じ日まで）より20%以上減ったとき CAUTION、それ以外は NORMAL、値がないとき STANDBY。
* DBの使用率：2つのうち高い方で決める。80%以上 ALERT、50%以上 CAUTION、それ未満 NORMAL、どちらも分からないとき STANDBY。
* アークリアクターの全体の色は、今までどおり以前の6つの状態のパネルから決める。

* 実装：app/Services/Dashboard/DashboardOverviewService（新規）・ServerStatusService（usage・wordPressSchemaFor）・DashboardController、resources/views/themes/ironman/components/dashboard/*（新規）・dashboard/index・ai-crew・reactor・reactor-coils、partials/score-gauge（unit percent）、public/themes/ironman/css/components/dashboard-panels.css（新規）・dashboard.css・drawer.css・animation/reactor.css、js/script.js・dashboard/crew.js・dashboard/connectors.js。BLOGOS_UI 2-4。
* テスト：DashboardStatusTest（パネルの並び・状態の札の決め方）・AiCrewTest。見た目は Chrome で確かめた（幅 1440・1180・390px）。

### 項目207：iPad の横向きの幅のトップページの並び（2026-12-24）

利用者の指示：iPad で開くと、AI の稼働状況が横一列に並び、その下に定期実行が出る。iPad でも PC と同じ見え方にし、AI の稼働状況はアークリアクターの上下に4つずつ、縦長のパネルにして、アークリアクターの形に合わせて角を削る。確認画面（blogos-ui-review/ipad-crew）で PC と iPad を並べて確かめてから入れた。

**D-207-01 iPad の横向きの幅（1025〜1279px）の並び**
* PC の幅（1280px 以上。D-206-01）と同じく、左の列・真ん中（アークリアクター＋AI の稼働状況）・右の列の3列にし、真ん中の下に定期実行を置く。左右の列は2段の高さいっぱいに伸ばし、上と下の縁をそろえる。
* 真ん中の列の幅は画面の幅の 39%（420〜500px）。アークリアクター・役のパネルの大きさと位置は、この幅から決める。
* AI の稼働状況の役のパネルは、アークリアクターの上に4つ（左から立案・執筆・検閲・採点）・下に4つ（左から調査・作図・同期・会話）。並びは BlogOS の役の順で、PC の時計回りの順とは違う。
* 役のパネルは縦長にし、アークリアクターの外の輪にかかる角を、PC と同じく輪を囲む16角形に沿って削る（8つとも）。真ん中の2つは輪に近いので高く、外の2つは低く置き、アークリアクターの丸みに沿わせる。
* 線：役のパネルへは、アークリアクターの縁からまっすぐ。左右の列のパネルへは、上の4つと下の4つの間（アークリアクターの横）を横に進み、輪と列の間を縦に進んで、パネルの縁に横から届く。定期実行へは、アークリアクターの真下からまっすぐ下りる。
* 左右の列が細くなるため、行の文字を少し小さくし（12px）、DB の使用率は円グラフの下に名前を出す。幅 1080px では、収益サマリーの長い名前などが2行になる。
* 幅 1024px 以下（古い iPad の横向き・iPad の縦向き・スマホ）は、今までどおり上から順に並べる。

* 実装：public/themes/ironman/css/components/dashboard-panels.css、js/dashboard/crew.js・connectors.js。BLOGOS_UI 2-4。
* テスト：CSS と JavaScript だけの変更のため、今のテストのまま通ることを確かめた。見た目は Chrome で確かめた（幅 1440・1180・1080px）。


### 項目208：ワイドモニターの幅のトップページと、詳細のパネル（2026-12-25）

利用者の指示：ワイドモニターで開いたとき、PC の表示の大きさのまま真ん中に置き、左右に空いた所に、もとのパネルの詳しい内容を出すパネルを置いて、もとのパネルと線でつなぐ。詳細のパネルはワイドモニターのときだけ出し、PC・iPad・スマホでは出さない。確認画面（blogos-ui-review/wide-category）で、PC の幅 1440px・画面の幅 2560px（利用者の 3440px のモニターでの見え方に一番近いもの）として確かめてから入れた。

**D-208-01 ワイドモニターの幅（2000px 以上）の並び**
* 盤（アークリアクター・左右の列・AI の稼働状況・定期実行）と上のお知らせは、PC の幅 1440px のときの大きさ（1376px）のまま、画面の真ん中に置く。
* 盤の外の左右の余白（280〜440px）に、詳細のパネルを出す。左はカテゴリ別（高さ 580px。記事ステータスと上の縁をそろえる）の下に検索での結果。右は流入元と人気の記事と収益の推移を、同じ高さで上下に並べる（上の縁はアクセス解析の上）。どれも下の縁は、教材・提携・定期実行・DB の使用率の下の縁にそろえる。
* 2000px は、余白に詳細のパネル（280px 以上）が入る幅。それより狭い幅（PC・iPad・スマホ）は今までどおりで、詳細のパネルは出さない。右のパネル（D-198）を開いている間は、ほかのパネルと同じく隠す。
* 詳細のパネルの見出し（英字が上・日本語が下、右に状態の札）と状態の色は、ほかの状態のパネルと同じ。

**D-208-02 カテゴリ別（記事ステータスの詳しい版）**
* 一番上のカテゴリごとに、記事ステータスと同じ5つ（公開済み・下書き・予約投稿・リライト待ち・内部リンク切れ）の数を1行ずつ出す。列の見出しは記事ステータスと同じアイコン。文字の大きさは記事ステータスの行と同じ。0 は「–」で薄く出す。
* 行を押すと下のカテゴリを開く。パネルの高さは変えず、入りきらない分は表の部分をスクロールする（列の見出しは上に残す）。
* 列の見出しの行の色は、一覧の表の見出しと同じ作り（不透明な濃い色の上に状態の色を薄く重ねる）で、パネルの状態に合わせる（青は一覧と同じ、金・赤は同じ濃さの金・赤）。
* 数え方：1つの記事が2つのカテゴリにあれば両方で数え、上のカテゴリは下のカテゴリの記事も1回ずつ数える（足しても記事ステータスの数とは同じにならない）。リライト待ちは作業中の編集案（もとの記事のカテゴリ。新しい記事の編集案は編集案のカテゴリ）。内部リンク切れは投稿から出ているリンクだけ（固定ページにはカテゴリがない）。
* 判定は記事ステータスと同じ（内部リンク切れがあれば、内部リンクの状態の色）。

**D-208-03 検索での結果（SEOスコアの詳しい版）**
* SEOスコアの4つの項目（内部リンク・コンテンツ品質・検索エンジン向け・ページの速さ）は「やったこと」の点数なので、その結果として Google の検索での2つを、SEOスコアと同じ部品の円グラフで並べる。
* インデックス率：公開中の記事のうち、Google の登録の確認（URL 検査）で「登録済み」の割合（確認した記事のうち）。80% 以上 良好・50% 以上 改善が必要・それ未満 不良。下に登録済み・未登録の数。
* 1ページ目の割合：Search Console の最後の日までの28日で検索に出た公開中の記事のうち、平均掲載順位（表示回数で重みづけ）が10位以内の割合。50% 以上 良好・20% 以上 改善が必要・それ未満 不良。下に平均順位とクリック率。
* パネルの判定は、2つのうち悪い方（良好 NORMAL・改善が必要 CAUTION・不良 ALERT・値なし STANDBY）。

**D-208-04 流入元と人気の記事（アクセス解析の詳しい版）・収益の推移（収益サマリーの詳しい版）**
* 流入元と人気の記事：アクセス解析と同じ30日の、流入元（GA4 のチャネル。上位3つとその他）の PV の割合の横棒と、よく読まれた記事 TOP5。流入元の日本語は、BlogOS の DB の画面の列の説明と同じ。判定はアクセス解析と同じ。
* 収益の推移：AdSense の月ごとの収益（6か月の棒。今月は月末の見込みまでを点線の枠）と、今月の指標（月末の見込み＝1日あたりの収益 × 月の日数・ページ RPM・広告のクリック率・クリック単価）。ほかの ASP はまだつないでいないため AdSense だけ。判定は収益サマリーと同じ。

**D-208-05 もとのパネルとつなぐ線**
* 詳細のパネルは、もとのパネル（記事ステータス・SEOスコア・アクセス解析・収益サマリー）と線でつなぐ。線の形はアークリアクターからの線と同じで、普段は薄く出す。アークリアクターからは線を引かない。
* 詳細のパネルにマウスを乗せている（指で触った）間は、つなぐ線を明るくして電気を流し、もとのパネルも乗せたときと同じにする（背景の光・枠を流れる電気・アークリアクターからもとのパネルへの線）。
* もとのパネルに乗せたときは、つなぐ線は流さない（アークリアクターからの線だけ）。

* 実装：app/Services/Dashboard/DashboardDetailService（新規）・DashboardDataService（linkChecker）・DashboardController、resources/views/themes/ironman/components/dashboard/category-panel・category-counts・search-panel・access-detail-panel・revenue-detail-panel（新規）・dashboard/index、public/themes/ironman/css/components/dashboard-wide.css（新規）・style.css・drawer.css、js/dashboard/details.js（新規）・connectors.js。BLOGOS_UI 2-4。
* テスト：DashboardStatusTest（詳細のパネルを出すこと・出す幅・数え方）。見た目は Chrome で確かめた（幅 2560・1440・1180・390px）。

### 項目209：同期の失敗の記録が残せなかったときの扱いと、定期実行のパネルの表示の崩れ（2026-12-25）

起きたこと：2026-12-25 3:00 の定期の同期で、画像（メディア）の取得に WordPress のサーバーが「アクセスが多すぎる」（HTTP 429）を返した。応答の本文（サーバーのエラーページ）が EUC-JP で、問題の一覧（sync_issues）に保存しようとして DB が受け付けず、失敗の記録そのものが失敗した。そのため同期の記録（sync_runs）と定期実行の記録（scheduled_task_runs）が「実行中」のまま残り、トップページの定期実行のパネルが「同期を実行中です…」、アークリアクターが AI の実行中の動きのままになった（AI の稼働状況の同期は、裏の処理の待ち行列を見るため「休憩中」で、こちらが実際の状態）。利用者の指示で、次の3つを入れた。あわせて、ワイドモニターで定期実行のパネルにマウスを乗せて離すと表示が崩れる件を直した。

**D-209-01 外から受け取った文字列は、UTF-8 に直してから保存する**
* WordPress の応答の本文・失敗の文言は、UTF-8 とは限らない。保存の前に UTF-8 に直す（日本語の文字コード EUC-JP・Shift_JIS と分かれば変換し、分からなければ読めない部分を「?」に置き換える）。
* 対象：WordPress API の失敗（WordPressApiException の文言・本文）、問題の一覧の文言・本文、同期の記録・リソースの記録の文言、定期実行の記録の失敗の文言・出力。
* UTF-8 の日本語と別の文字コードが混ざったものは確実には見分けられないため、文字化けしても保存できる形にすることを優先する。

**D-209-02 失敗の記録を残せなくても、同期の記録は失敗で閉じる**
* リソースの同期の失敗を問題の一覧に残せなかった場合も、リソースの記録は失敗で閉じて、次のリソースの同期に進む（残せなかったことはログに出す）。
* 同期の途中で思わぬ失敗があった場合は、同期の記録を「同期の途中で問題が起きたため、失敗として扱いました。」で閉じてから、失敗を上に伝える（定期実行の記録も失敗で閉じる）。
* すでに「実行中」のまま残った同期の記録は、今までどおり次の同期の始めに失敗として片付ける。

**D-209-03 定期実行のパネルの表示の崩れ**
* 定期実行のパネルは、アークリアクターの線・AI の稼働状況の箱と重なる位置にあり、Chrome では、マウスを乗せて離した後に枠の線（::after）の切り抜きが外れて、パネル全体が状態の色で塗られることがあった（赤の状態で目立つ。ほかのパネルでは起きない）。
* 枠を流れる電気（.hud-panel-flow）を、定期実行のパネルだけ、はじめから別の層で描く（will-change: opacity）。見た目・動きは変えない。ほかのパネルに広げないのは、層が増えて重くなるのを避けるため。

* 実装：app/Support/Utf8Text（新規）、app/Clients/WordPress/WordPressApiException、app/Repositories/SyncIssueRepository・SyncRunRepository、app/Services/Sync/SyncService、app/Services/Schedule/ScheduledTaskService、public/themes/ironman/css/components/dashboard-panels.css。
* テスト：SyncServiceTest（EUC-JP のエラーページ・問題の一覧に残せない場合・思わぬ失敗）、ScheduledTaskTest（失敗の文言が UTF-8 でない場合）。表示の崩れは Chrome で、マウスを乗せて離した後を撮って確かめた（幅 2560・1440px）。
* 本番に「実行中」のまま残っている記録（同期の記録 94・定期実行の記録 863）は、本番の DB を書き換えないため、この変更では直していない。

### 項目210：定期実行のパネルと AI の稼働状況の「同期」の判定をそろえる（2026-12-25）

利用者の指摘：定期実行のパネルが「同期を実行中です…」なのに、AI の稼働状況の同期のパネルは動いていない表示になり、2つの表示が食い違う。そろえたい。

食い違いの理由：定期実行のパネル（とアークリアクターの AI の実行中の動き）は同期の記録（sync_runs）が「実行中」かを見ていて、AI の稼働状況の同期は裏の処理の待ち行列（jobs）を見ていた。項目209 の件のように、記録だけが「実行中」のまま残ると、前者だけが実行中になる。

**D-210-01 同期が動いているかの判定を、2つで同じにする**
* 同期の記録が「実行中」でも、同期のロックの時間（1時間）を過ぎたものは、止まったとみなして実行中にしない（定期実行のパネル・アークリアクター・AI の稼働状況のどれも）。
* AI の稼働状況の同期の「実行中」の数は、裏の処理の待ち行列の処理中の数と、実行中の同期の記録の数の、大きい方にする（Queue を通さずに動いた同期も、動いているとする）。

**D-210-02 開いた後に始まった同期も、定期実行のパネルに出す**
* 以前は、トップページを開いたときに同期が動いていた場合だけ、定期実行のパネルの同期の行を読み直していた（開いた後に始まった同期は、読み込み直すまで出なかった）。
* ironman のトップページの10秒ごとの読み直し（アークリアクター・AI の稼働状況と同じもの）で同期の状態も読み、開始待ち・実行中になったら、定期実行のパネルの同期の行を切り替えて、5秒ごとの読み直しを始める（終わったら今までどおり読み込み直す）。
* 数秒で終わる同期は、読み直しの間に終わって、どちらにも出ないことがある。

* 実装：app/Repositories/SyncRunRepository（countRunning）、app/Services/Sync/SyncStatusService、app/Services/Dashboard/AiCrewService、app/Http/Controllers/ReactorController（sync）、resources/views/partials/sync-poll。
* テスト：AiCrewTest（実行中の同期の記録と、止まったとみなす記録・10秒ごとの読み直しの sync）。

### 項目211：定期実行のパネルの中身を、AI の稼働状況の「同期」が数えている処理の内訳にする（2026-12-30）

利用者の指摘：定期実行の画面で今すぐ実行してトップページを開くと、AI の稼働状況の同期のパネルは「待機中→実行中→休憩中」と移るが、定期実行のパネルは何も変わらない。

食い違いの理由：AI の稼働状況の同期は、裏の処理の待ち行列（jobs）のうち AI を使わない処理（同期・Google のデータの取得・インデックスの確認・PageSpeed の測定など）と、実行中の同期の記録を数えている。定期実行のパネルは、定期実行の13件の前回の結果だけを出していた。2つは同じものを数えていない（cron の中で直接動く定期実行は jobs に入らず、画面から始めた処理は jobs に入る）。

**D-211-01 定期実行のパネルの中身と読み直し**
* 定期実行のパネルには、同期の役が数えている処理の内訳を、定期実行の13件の行として出す（同期の役の数え方は変えない）。
  * 処理中の jobs と、止まったとみなさない実行中の同期の記録は「実行中」、待っている jobs は「待機中」にする。
  * 終わった結果は、定期実行の記録（scheduled_task_runs）の最新を見る（実行中のまま止まった記録は失敗）。WordPress との同期は、選んでいるブログの同期の記録（sync_runs）の方が新しければ、そちらを使う。
* 出すのは3行で、並びは 実行中 → 待機中 → 失敗 → 要対応 → それ以外（新しい順）。行の状態は、行の右端（今までの値の位置）に出す。
  * 失敗は必ず出す。次に成功すれば成功に戻り、失敗が出続けることはない。
  * 「WordPress の更新の確認」で公開停止のプラグインが見つかったときは「要対応」のままにし、失敗と同じく必ず出す（失敗の次）。
* パネルの下の線は、左右の列のパネルとそろえたままにする。
* 10秒ごとの読み直し（アークリアクター・AI の稼働状況と同じもの）で定期実行のパネルの中身も読み直し、同期が動いている状態から休みに戻ったら、画面を読み込み直す（使っていないときだけ）。
* これにより、項目210 の D-210-02（同期の行だけを切り替える読み直し）は、この読み直しに置き換えた。sync-poll は、ironman のトップページでは使わない。

**D-211-02 AI の稼働状況のパネルの並びと、同期と定期実行の線**
* PC とワイドモニター：アークリアクターの上から時計回りに、立案→執筆→検閲→採点→作図（下）→同期（左下）→調査（左）→会話。
* iPad：アークリアクターの下の段を、左から 同期→調査→作図→会話 にする。
* 同期のパネルと定期実行のパネルを線でつなぐ。同期が動いているときは、その線を流し、定期実行のパネルも、マウスを乗せたときと同じ流れの表示にする。
  * 同期のパネルにマウスを乗せても流れは出さない（今までどおり）。定期実行のパネルにマウスを乗せたときの流れと、アークリアクターと定期実行のパネルの線は今までどおり。

* 実装：app/Services/Dashboard/ScheduleRowsService（新規）、app/Http/Controllers/DashboardController・ReactorController（schedule）、resources/views/themes/ironman/components/dashboard/schedule-panel・schedule-panel-body（新規）、resources/views/themes/ironman/dashboard/index、resources/views/partials/sync-poll（D-210 の前に戻した）、public/themes/ironman/js/dashboard/schedule.js（新規）・crew.js・connectors.js、public/themes/ironman/css/components/dashboard-panels.css。
* テスト：ScheduleRowsTest（新規。並び・失敗から成功に戻ること・10秒ごとの読み直しの schedule・並びの CSS）、DashboardStatusTest、AiCrewTest。

### 項目212：DB の使用率のパネルの名前と容量の行をそろえ、iPad では円グラフを大きくする（2026-12-30）

利用者の指示：DB の使用率のパネルは、iPad では円グラフと文字を縦に、PC・ワイドモニターでは横に並べている（並べ方はこのまま）。「ブログ」の下の「WordPress」を消して、BlogOS とブログを2行にそろえる。縦に並べる iPad では、それで空く分だけ、パネルの大きさを変えずに円グラフを大きくする。

**D-212-01 名前と容量の2行にそろえる**
* BlogOS とブログのどちらも、円グラフの横（iPad は下）は「名前・容量」の2行にする（全ての幅）。
* ブログの「WordPress」は、マウスを乗せたときの説明（「ブログ（WordPress） の DB：…」）にだけ出す。

**D-212-02 iPad の横向きの幅では円グラフを大きくする**
* iPad の横向きの幅（1025〜1279px）では、パネルの大きさは今のまま、円グラフを 75px から 112px にし、中の状態の文字（余裕など）も少し大きくする。PC・ワイドモニター・スマホの円グラフの大きさは変えない。

* 実装：resources/views/themes/ironman/components/dashboard/database-panel、public/themes/ironman/css/components/dashboard-panels.css。
* テスト：DashboardStatusTest（「WordPress」の行を出さないこと）。

### 項目213：時計の日付・収益サマリー・よく読まれた記事の PV の色と、数字と単位の大きさ（2026-12-30）

利用者の指示。

**D-213-01 ヘッダーの時計の日付の色**
* ironman のヘッダーの時計（SYSTEM TIME）の日付は、時刻と同じ色と光にする（以前は薄い灰色）。

**D-213-02 収益サマリーの「合計」と増減の色**
* 収益サマリーの大きな金額の「合計」は、金額の左に出す。
* サービスごとの行の「先月の同じ日まで比」は、増えた（0 以上）ときは今までどおり青、減ったときは赤にする（大きな金額の右の増減と同じ）。

**D-213-03 よく読まれた記事の「PV」の色**
* 流入元と人気の記事のパネルの、よく読まれた記事 TOP5 の「PV」は、アクセス解析のパネルの「PV」と同じ青にする。流入元の「%」は今のまま（灰色）。

**D-213-04 数字と単位の大きさ（全ての画面）**
* 数字と単位を組にして出す値（例：143.3 MB・¥87・$2.17・45件・11位・1.72%）は、流入元と人気の記事のパネルの「%」と同じく、単位を数字より少し小さく（0.75倍）する。全ての画面・どのテーマでも。
  * 対象の単位：%・¥・$・件・位・KB・MB・GB（全角の ％・￥・＄ も）。
  * 対象にするのは、文字の全体が「数字と単位」の値（表のセル・パネルの値など）だけにする。文の中の数字（例：「全13件」「（143.3 MB ／ 上限 5,000 MB）」）は変えない。
* 画面ごとには書かず、共通の部品（public/js/blogos.js の initUnits が単位を span.num-unit に入れ、public/css/blogos.css が小さくする）で行う。後から差し込まれた部分（パネルの読み直しなど）も同じ。文字そのもの（textContent）は変えない。

* 実装：public/themes/ironman/css/components/header.css・dashboard-panels.css・dashboard-wide.css、resources/views/themes/ironman/components/dashboard/revenue-panel・access-detail-panel、public/js/blogos.js、public/css/blogos.css。
* テスト：DashboardStatusTest（「合計」の位置・減ったときの赤・色と単位の指定）。

### 項目214：右パネルを開く・閉じるとき、トップページの中身をフェードアウト・フェードインする（2026-12-30）

利用者の指示：右パネルを開くとき、トップページが残ったまま左にアークリアクターと右パネルが出るため、トップページはフェードアウトさせる。閉じてトップページに戻るときはフェードインさせる。確認画面で速さ（0.2〜1.0秒）を見比べ、ひとまず1.0秒にした（実際の画面で見て、変えることがある）。

**D-214-01 開き始めと同時に、トップページの中身をフェードアウトする**（D-199-01 の「開き終わってから0.2秒で消す」を変える）
* 右パネルを開き始めると同時に、トップページの中身（アークリアクター以外：AI の稼働状況・左右のパネル・定期実行・ワイドモニターの左右の詳細のパネル・パネルへの線）を1.0秒でフェードアウトする。以前は定期実行とワイドモニターの詳細のパネルがフェードの対象になく、開いている間は残り、最後にすぐ消えていた。
* トップページの上にパネルを重ねるのは、パネルが開き終わり、中身が消え終わるまで（長い方）。アークリアクターの動きは D-199-01 のまま。

**D-214-02 閉じたら、トップページの中身をフェードインする**
* 右パネルを閉じたら、トップページの中身（D-214-01 と同じ部分）を1.0秒でフェードインする（以前は、すぐに出ていた）。アークリアクターの戻る動きは今のまま。
* どちらも、ironman の、パソコン・タブレットの幅（769px 以上）だけ。右パネルの開き方が無効のとき（パソコンの「動きを減らす」設定のときも）は、今までどおりすぐに切り替わる。

* 実装：public/themes/ironman/js/script.js（DRAWER_HOME_FADE_SECONDS・startCovering・home-fading-in）、css/animation/transitions.css（drawerHomeOut・drawerHomeIn）。
* テスト：画面の動きのため、Chrome で確かめた（開く・閉じる途中と後の画面。確認画面 drawer-fade で、開き方5種）。

### 項目215：一覧のページ送りで、画面全体ではなく一覧の表だけを入れ替える（2026-12-30）

利用者の指示：一覧のページ送りを押すと、画面全体が読み込み直しになる。一覧の表の中だけを更新したい。確認画面（list-paging）で今の形と見比べたうえで、共通のルールとして全ての一覧に入れることにした。

**D-215-01 共通の一覧のページ送りは、一覧の「全○件」・表・ページ送りだけを入れ替える**（docs/BLOGOS_UI.md 3-1）
* 共通の一覧のページ送り（partials/list/pager。一覧パネル・画面で集めた行の表・アクティビティログ・AI稼働状況など）のリンクを押すと、次のページの画面をサーバーから読み、その一覧の「全○件」からページ送りまで（表・カードの並び）だけを入れ替える。ヘッダー・検索条件・ほかのパネルはそのまま、画面のスクロールの位置も動かさない。表の中のスクロールは1行目に戻す。
* 読む間は、入れ替える部分の上にだけロード中の表示を出す（中身は画面を移るときと同じ。見えている所の真ん中に置く）。画面全体のロード中の表示は出さない。
* 開いている画面の URL を次のページの URL に変える（読み込み直す・右パネルの「読み込み直す」でも同じページを開く）。ブラウザの履歴は増やさない（「戻る」は、今までどおり前の画面に戻る。開発支援AIの判断）。
* 読めないとき・読んだ画面に同じ一覧がないとき（ログインが切れた・エラーなど）は、今までどおり画面ごと開く。
* ページの行のデータを画面のスクリプトが持つ一覧（今はカテゴリごとのアイキャッチ：行の「編集」で開くポップアップの値を、このページの行の分だけ持つ）は、画面ごと読み込み直す（一覧パネルの pageReload → data-list-reload）。
* 入れ替えた後は、表の形（日時・ID などを折り返さない・スマホのカード）と表の高さ（15行）を整え直す。知らせ blogos:list-replaced を出す（list-settings.js・お知らせの「このページを全て選ぶ」が受ける）。
* 対象外：共通の部品ではない古いページ送り（partials/pagination。Laravel の links() の既定）を使う表は、今までどおり画面ごと読み込み直す（今は15か所：AI のまとめて実行の作成・詳細、AI の費用と残高の確認待ちの料金と API 実行の費用、記事管理の提案、記事の詳細の出ていくリンク・入ってくるリンク、DB確認の詳細、編集案の編集・リンクの切り替え、教材の検出・網羅・教材案、話題の一覧と種類の表。共通の部品に移すかは、別に決める）。

**D-215-02 ポップアップを開く要素は、画面全体で受ける**
* data-modal-open（押すとポップアップを開く要素）は、以前は画面を開いたときに要素ごとに動きを付けていたため、入れ替えた行の中の要素では開かなくなる。画面全体で受ける形にした（ほかの処理より先に開くため、捕まえる段階で受ける）。動きは今までと同じ。

* 実装：public/js/blogos.js（initListPaging・loadListPage）、public/css/blogos.css（.list-loading）、public/js/list-settings.js、resources/views/layouts/header.blade.php、partials/list/list-panel（pageReload）、images/eyecatches、notices/index。
* テスト：ListPagingTest（並び・アイキャッチの画面ごとの読み込み直し・ポップアップを画面全体で受ける・スクリプトと CSS）。画面の動きは Chrome で確かめた（投稿の一覧で、押した後のロード中の表示・入れ替わった後の URL とスクロールの位置）。

### 項目216：古いページ送りの表も、共通の一覧の形にして、表だけを入れ替える（2026-12-30）

利用者の指示：D-215-01 の対象外だった古いページ送り（partials/pagination）の15か所も、共通の部品に移し、ページを送るときは表だけを更新する。

**D-216-01 古いページ送りと表示件数の行の表を、共通の一覧の形にする**（docs/BLOGOS_UI.md 3-1・3-2・3-8）
* 対象（15か所）：AIのまとめて実行の作成（対象の記事）・詳細（記事ごとの結果）、AIの費用と残高（API実行の料金表の値下がり（確認待ち）・OpenAI の画面と比べる）、管理情報の案の確認、記事の詳細（この記事からのリンク・この記事へのリンク）、DB確認の詳細（履歴）、編集案の画面（画像）、リンクの切り替え、既存の記事のリンクから登録する、教材一覧（カテゴリごとの、記事で紹介に使える教材の数）、教材案一覧（教材の情報の案）、記事案一覧（記事が合っていない検索語句・カテゴリごとの記事種類）。
* 表示件数の行「表示件数：○件（○の順、最大50件。…）」をやめ、表の上に「全○件」、表の下に「全○件を表示」（ページが複数なら「全○件中 a〜b件を表示」）と共通のページ送り（partials/list/pager）にした。表は15行分の高さで、超える分は表の中でスクロール（見出しは上に残る。D-192-01）。D-177-01 の画面で集めた行の表と同じ見た目。ページを送ると、D-215-01 のとおり、表の部分だけを入れ替える。
* 並び順の説明（「実行する順」など）は、表示件数の行と一緒になくした（共通の形に並び順の行はないため。開発支援AIの判断）。表示項目の設定（歯車）・DB のアイコン・見出しでの並べ替えは、指示の対象外のため付けていない。
* 高さを決めない（15行で切らない）表：管理情報の案の確認（1件が2行で、入力欄が並ぶ）、DB確認の詳細の履歴（表ではなく、押して開く行の並び）、カテゴリごとの記事種類（行を押すと下に表を開く）（開発支援AIの判断）。
* カテゴリごとの記事種類の行を押して開く動きは、入れ替えた行でも開けるよう、画面全体で受ける形にした（D-215-02 と同じ考え）。
* list-settings.js（15行の高さ）を、一覧パネルと表だけの画面の部品（partials/list/fit-script。新規）の両方で読んでも、動きを1回だけ付けるようにした。
* パネルにまだ入れていない一覧（管理情報の案の確認・編集案の画面の画像・リンクの切り替え・既存の記事のリンクから登録する・教材一覧のカテゴリごとの数）は、D-142-01 の例外のまま（指示の対象外）。
* partials/history-count と partials/pagination は、どの画面からも使わなくなった（部品は残す）。

* 実装：resources/views の15か所（ai/batches/create・show、ai/credits/index、articles/management-suggestions/index、articles/show、database/blogos-db/show、drafts/edit・link-switch、materials/detected・index・suggestions/index、topics/index・partials/type-matrix）、partials/list/fit-script（新規）、public/js/list-settings.js、app/Support/ListPage.php（コメント）。
* テスト：ListPagingTest（古いページ送り・表示件数の行が残っていない・移した表の並び・記事種類の行を画面全体で受ける）、ListPanelTest（「全○件」もパネルの中か見る）、BlogOsDbTest（DB確認の詳細の履歴の件数の行）。画面の動きは Chrome で確かめた（AIのまとめて実行の作成で、押した後のロード中の表示・入れ替わった後の URL とスクロールの位置）。

### 項目217：数字と単位の書き方をそろえる（AdSense・XServer情報・共通の一覧の件数）（2026-12-30）

利用者の指示：D-213-04 で小さくした単位（¥・%・MB など）が、小さいものと小さくないものが混ざっている。小さい方にそろえ、容量は値と単位の間の空白をなくす。共通の一覧の件数の書き方も変える。

**D-217-01 文の中の単位も小さくする**（docs/BLOGOS_UI.md 3-2）
* D-213-04 は、文字の全体が「数字と単位」の値だけを小さくしていた（文の中の数字は変えない）。そのため、AdSense の増減（「▲ +¥12（+5%）」）・広告ユニットなどの行の値（「¥123（12.3%）」）・前回の支払い、XServer情報の DB の使用率の括弧の中などは、単位が小さくなっていなかった。
* 出す画面で App\Support\NumUnit::html を通し、文の中でも数字のすぐ前後の単位（¥・$・%・件・位・B・KB・MB・GB。全角の ￥・＄・％ も）を小さくする。時間の単位（秒など）は変えない（利用者の指示）。
* 対象：AdSense（推定収益額・増減・残高・前回の支払い・パフォーマンスの値・広告ユニット／国／入札方法／トラフィックソースの行の値）、XServer情報（バックアップ・DB・ファイル）。

**D-217-02 容量は「値＋単位」（間に空白を入れない）**
* XServer情報の容量（バックアップの合計とファイルごとの容量、DB の使用率・データと索引・ブログごとの内訳・テーブルの容量、ファイルの容量）を「143.3MB」の形にした（以前は「143.3 MB」）。単位は小さくする（D-217-01）。
* 使用率は「2.9%（143.3MB ／ 上限 5,000MB）」（「／」の前後と「上限」の後の空白は残す）。ブログごとの内訳の割合は「（使用率 1.2% / 全体の 3.4%）」で、% を小さくする。
* 部品は App\Support\NumUnit::bytes（XServer情報の画面の $size が使う）。トップページの DB のパネル・使用率の「?」の説明の文は、指示の対象外のため変えていない。

**D-217-03 XServer情報の DB のテーブル名は、括弧を付けず薄い色で**
* テーブルの表の「テーブル」の列は、「日本語名（テーブル名）」を「日本語名 テーブル名」にし、テーブル名はファイルの表のフォルダのパス（storage/logs など）と同じ薄い色（text-muted）にした。2行にはしない（同じ行）。

**D-217-04 共通の一覧の件数の書き方**
* 表の上：「全 ○件」（「全」と数字の間に半角の空白）。部品 partials/list/count（以前は画面ごとに書いていた）。
* 表の下：「全 ○件 を表示」、ページが複数なら「全 ○件 中 a〜b件 を表示」（partials/list/pager）。
* 「件」は数字より少し小さくする（num-unit。D-213-04 と同じ大きさ）。一覧パネル・画面で集めた行の表・アクティビティログ・D-216 で移した表など、共通の一覧の形の全ての表。

* 実装：app/Support/NumUnit.php（新規）、resources/views/partials/list/count.blade.php（新規）・pager.blade.php、件数の行を出していた20の画面・部品（partials/list/list-panel・sortable-table、activities、ai/batches・credits・crew、animations、articles、database/blogos-db/show、drafts、images/index、materials、topics）、analytics/adsense、server/index・database・partials/table-row。
* テスト：tests/Unit/NumUnitTest.php（新規）、ServerStatusTest（テーブル名）、件数の行・ページ送りの文を見ていたテスト（ListPageTest・ListPagingTest・ListPanelTest など26ファイル）。

### 項目218：共通の一覧の「件」を元の大きさに戻し、画像の一覧も15行分の高さに固定する（2026-12-31）

利用者の指示：共通の一覧の表の上・表の下の「件」を小さくしたが、実際の画面では違和感があるため、その「件」だけ元に戻す。画像の画面の一覧パネルも、ほかの一覧と同じ大きさで固定し、スクロールで見られるようにそろえる。

**D-218-01 共通の一覧の件数の行の「件」は、数字と同じ大きさにする**（D-217-04 の「件」を小さくする部分だけを取り消す）
* 表の上「全 ○件」と、表の下「全 ○件 を表示」「全 ○件 中 a〜b件 を表示」の「件」を、数字と同じ大きさに戻した。空白の位置（D-217-04）は変えない。
* 文の中の単位を小さくする部品（App\Support\NumUnit。D-217-01）の「件」は、そのまま（今は件数の行では使っていない）。

**D-218-02 画像を並べた一覧も、一覧の表と同じ高さに固定する**（docs/BLOGOS_UI.md 3-1）
* 画像の画面の一覧パネルの、画像を並べた部分を、ほかの一覧の表と同じ高さ（見出し1行＋折り返しのない1行×15行。D-192-01）に固定し、超える分は中でスクロールする（以前は高さを決めず、1ページの画像が全部並んでいた）。
* 高さは public/js/list-settings.js が、一覧の表（data list-table）と同じ測り方で決める。表ではない一覧は data-list-scroll-grid で示す。

* 実装：resources/views/partials/list/count.blade.php・pager.blade.php、resources/views/images/index.blade.php、public/js/list-settings.js。
* テスト：件数の行・ページ送りの文を見ていたテスト（D-217-04 で変えたもの）、ImageListScreenTest（画像の一覧のスクロールの枠）。

### 項目219：有効・無効をトグルボタンで出し、一覧の「有効 / 無効」「操作」の列をそろえる（2026-12-31）

利用者の指示：確認画面（トグルボタンの案）を BlogOS に入れる。一覧の列の名前「有効」は「有効 / 無効」に、ボタンの列の名前（「編集」「即時実行」）は「操作」にそろえ、この2列は折り返さない最小の幅に固定し、操作の列は中央揃えにする。定期実行の一覧のブログの名前は、横に並べず2行目に括弧なしで出す。

**D-219-01 有効・無効はトグルボタンで出す**（docs/BLOGOS_UI.md 4-3）
* ポップアップの「有効」のチェックを、トグルボタン（ボタンの中に「有効」「無効」。有効はつまみが右・色付き、無効はつまみが左・灰色）にした。隣の「有効」の文字は出さない。ブログごとに決めるもの（教材情報の同期・記事の再評価）は、隣にブログの名前を括弧なしで出す。記事の再評価の「基準（○点）未満の記事の編集案を作る」も同じトグルボタンにし、その文を隣に出す。
* 中身はチェックボックスのまま（送る値・有効で設定を押せる・押せないにする動き D-103-03・D-103-04 は変えない）。押せないとき（止められない定期実行、上の有効が無効のときの下の有効）は薄く出す。
* 一覧・詳細の値（定期実行の一覧・詳細、アニメーションの一覧）も、同じ見た目のトグルボタンで出す（見るだけで、押して切り替えはしない。切り替えはポップアップで）。添え書き（ブログの名前・止められません）は、括弧を付けずに下の行に薄く出す（以前は「有効（現役システムエンジニアの備忘録）」と横に並べていた）。
* 部品：resources/views/partials/toggle（押せる）・partials/toggle-state（見るだけ）。値は配列（toggle・toggleState）で渡す（Blade の部品は呼び出し元の変数を受け継ぐため、同じ名前の変数と混ざらないように）。色はテーマで決める（public/css/blogos.css。ironman は components/form.css）。
* 対象：定期実行のポップアップ（3つの形）、記事の再評価のポップアップ（有効・編集案の作成）、音声操作の設定、アニメーションの編集。WordPress のプラグインの「状態」（有効・無効は WordPress の値）と、WordPress側の拡張の有効・無効（文の中の説明）は対象外。

**D-219-02 一覧の「有効 / 無効」「操作」の列**（docs/BLOGOS_UI.md 3-6）
* 一覧の表の、有効・無効の列の見出しは「有効 / 無効」（以前は「有効」）、行ごとのボタンの列の見出しは「操作」（以前は定期実行の「即時実行」、アニメーションの「編集」）にそろえた。定期実行の詳細の表の項目名も「有効 / 無効」にした。
* この2列は、折り返さない一番狭い幅に固定する（残りの幅はほかの列に回る）。「操作」の列のボタンと「-」は中央揃え。スマホの幅のカードの形では、幅と揃え方は決めない。
* 部品：見出し・セルの class（list-col-toggle・list-col-actions）。partials/list/sortable-table は列の 'class' で付ける。共通の一覧パネル（partials/list/list-panel）の行ごとの操作の列（rowActions。もとから「操作」）と、教材の見直しの「操作」の列にも同じ class を付けた（AIの費用と残高・記事の詳細・インデックスの状態・カテゴリごとのアイキャッチ・教材の見直し）。

* 実装：resources/views/partials/toggle.blade.php・toggle-state.blade.php（新規）、partials/list/sortable-table・list-panel、scheduled-tasks（index・modal・show・partials/task-row・partials/enabled）、ai/settings/reevaluation-modal、voice/settings-modal、animations/index、materials/reviews（index・partials/article-row）、public/js/animations.js、public/css/blogos.css、public/themes/ironman/css/components/form.css。
* テスト：ScheduledTaskTest（列の名前・トグルボタン・止められません）、AnimationTest（列の名前・トグルボタン）、VoiceTest、AiBatchTest（トグルボタンの中のチェック）。

### 項目220：WordPress情報の有効・無効のトグル、単位を小さくする範囲、条件パネルの選択肢の出し方（2026-12-31）

利用者の指示：WordPress情報のプラグイン・テーマの「状態」を「有効 / 無効」にしてトグルボタンで出す。金額の全角の「＋」を半角の「+」にする。$・MB・KB・%・ms・KiB・￥ の単位が小さくなっていない箇所を直す。PageSpeed Insights情報・教材一覧の数値の列を右揃えにする。AI稼働状況の詳細の「詳細」の列を「操作」にする。条件パネルの決まった値の選択肢を、XServer情報の DB のテーブル名と同じ出し方にする。画像一覧の条件パネルの「種類」「状態」を、4つに分けた1つ分の幅いっぱいにする。

**D-220-01 WordPress情報のプラグイン・テーマの有効・無効もトグルボタンで出す**（docs/BLOGOS_UI.md 4-3。D-219-01 の対象外を取り消す）
* プラグイン・テーマの表の「状態」の列を「有効 / 無効」にし、値を一覧の値と同じトグルボタン（partials/toggle-state。見るだけ）で出す。列の幅は D-219-02 と同じ（折り返さない一番狭い幅）。WordPress 本体の表は状態がないため、今までどおり。
* WordPress側の拡張の有効・無効（文の中の説明）は、今までどおり対象外。

**D-220-02 単位を小さくする範囲を広げる・金額の符号は半角**（docs/BLOGOS_UI.md 3-2。D-213-04・D-217-01 を広げる）
* 小さくする単位に KiB・MiB・GiB・ms を足した（PageSpeed Insights の TBT・削減サイズなど）。D-217-01 の「時間の単位は変えない」のうち、ms だけを取り消す（秒・分などは変えない）。
* 数字と単位の間の空白1つ（改行しない空白も）があっても小さくする（App\Support\NumUnit::html。PageSpeed Insights の値は「18 KiB」の形のため）。数字と単位だけの値（public/js/blogos.js）は、符号と金額の間に空白があっても小さくする（「+ $0.20」「− $0.2693」）。
* 文の中の金額・割合も小さくした：AIの費用と残高（最後に登録した残高・説明の文・今月の費用の目安）、AIの料金表、費用の目安と残高の見込みの行（AIの実行の画面・ポップアップ）、残高の知らせ、Web検索の費用、まとめて実行の費用の目安、AIの生成・画像の費用、編集案の修正の量、採点項目の見出し、記事の種類の表の収益記事の割合、記事の実績のクリック率の目安、画像のアップロードの上限、PageSpeed Insights（実際の利用者の判定の INP・合格しなかった項目の値）。選ぶ欄の選択肢（option）の中は小さくできないため、そのまま。
* 金額の符号の全角の「＋」を半角の「+」にした（AIの費用と残高の「その後の課金」、月の支出の上限を超えるときのメッセージ）。
* 探し方：レビュー画面の全画面の html を開き、数字の前後の単位のうち小さくなっていない文字を書き出して直した（取り込んだWordPressのデータの画面・URL の中は対象外）。

**D-220-03 条件パネルの決まった値の選択肢は「名前 値」、選ぶ欄は1つ分の幅いっぱい**（docs/BLOGOS_UI.md 3-9。D-153-06・D-217-03 と同じ出し方）
* 決まった値の選択肢を「公開済み（publish）」から「公開済み publish」にし、値（英語の名前）は括弧を付けず薄い色（text-muted）で出す。選んだものを出す欄（「作業中 editing / 確認待ち review」）も同じ形。名前と値が同じものは名前だけ。
* 条件パネルの選ぶ欄（select）は、4つに分けた1つ分の幅いっぱいに広げる（画像一覧の種類・状態・出どころ。以前は中の文字の幅）。

* そのほか（今のルールに合わせた修正）：PageSpeed Insights情報のトップページの表（LCP・CLS・TBT・FCP・Speed Index）、記事のまとめ（平均・良好・改善が必要・不良）、多い問題（記事の数）、記事ごとの最新の結果（パフォーマンス・ユーザー補助・おすすめの方法・SEO・LCP・CLS・TBT）、教材一覧の使っている記事を右揃え（D-118-02）。AI稼働状況の詳細の実行元の「詳細」の列を「操作」にし、操作の列の幅と揃え方にした（D-219-02）。トップページの表（pagespeed/scores）は記事の画面のパネルでも使うため、そちらも右揃えになる。
* 実装：App\Support\NumUnit、ListSettings\ListTable（choiceOptions）、ListSettings\Definitions\PageSpeedRunList、Services\Ai\AiApiPolicy、resources/views（wordpress-updates、ai/credits・prices・batches・generations・crew/show、partials/ai-cost-line・ai-credit-notice・ai-modal・list/filter-panel、materials（index・partials/method）、pagespeed（index・scores・partials）、images（show・partials/upload-modal）、drafts/edit、quality/evaluations/create、topics/partials/type-matrix、analytics（performance・partials/performance-row））、public/js/blogos.js・list-settings.js、public/css/blogos.css。
* テスト：NumUnitTest（ms・KiB・空白）ほか、表示の変わったテスト。

### 項目221：画面に出す日付・日時の形（2026-12-31）

利用者の指示：日付の項目の表示に統一感がない。全画面で、日付（年なし）は MM/dd、日付（年あり）は yyyy/MM/dd、日時は yyyy/MM/dd HH:mm:ss の形にそろえる。日本時間で出す。

**D-221-01 日付・日時は MM/dd・yyyy/MM/dd・yyyy/MM/dd HH:mm:ss にそろえる**（docs/BLOGOS_UI.md 3-3。D-19-03 の日本時間はそのまま）
* 以前は、yyyy-MM-dd HH:mm:ss・yyyy-MM-dd HH:mm・MM-dd HH:mm・MM/dd HH:mm・n/j（例：8/27）・yyyy年n月j日 が混ざっていた。
* 日時は、全て秒まで出し、年を省く形（MM/dd HH:mm・MM-dd HH:mm）をやめる（トップページのパネルの「最後：」・知らせのポップアップ・定期実行の「開始」なども）。
* 日付（年なし）は、トップページのアクセス・収益のパネル（グラフの目盛り・期間）だけに使い、0 を付けて2桁にする（8/27 → 08/27）。
* 期間は yyyy/MM/dd〜yyyy/MM/dd（操作履歴の期間の「 〜 」の空白もなくした）。一覧の「検索条件」の表の日付・日時の範囲も、この形にする。
* DB確認・取り込んだデータの値の画面の日付・日時の値も、この形にする（_at・_gmt の UTC の値は日本時間にする。WordPress の date・modified など、サイトのタイムゾーンのまま保存した値は時刻を変えずに形だけ。D-72-04。「日時なし」の 0000-00-00 00:00:00 はそのまま）。
* 対象外：入力欄の値（type="date" などはブラウザの決まりで yyyy-MM-dd）、URL・保存する値、AI に渡す文（品質評価の指摘・教材の説明など）、WordPress API の応答の本文（WordPress API情報の画面の生の値）、利用者が入れた文の中の日付、月だけ（「12月」）・時刻だけの値。
* 定期実行の環境の確認のメッセージ（サポートの終わりの日など）は、確認したときに作って保存するため、次の確認から新しい形になる。
* 探し方：レビュー画面の全画面の html を開き、決めた形でない日付・日時を書き出して直した（blogos-ui-review/date-scan.mjs）。
* 実装：App\Support\DisplayTime（DATE_TIME・DATE・MONTH_DAY の形、date・monthDay・dateRange・dates、value の形をそろえる）、Services（EnvironmentCheckService・Dashboard\DashboardStatusService・Dashboard\ScheduleRowsService）、ScheduledTaskController・Materials\MaterialSuggestionController、ListSettings（ListTable の検索条件、Definitions の ArticleList・IndexStatusList・GoogleFetchRunList・MaterialCandidateList・HistoryList・DetailHistoryList）、resources/views（analytics・articles・google/modals・activities・layouts/header・materials・notices/popup・pagespeed・partials/sync-status・scheduled-tasks・server・wordpress-updates・themes/ironman/components/dashboard）、public/themes/ironman/js/script.js（ヘッダーの時計）。
* テスト：DisplayTimeTest ほか、表示の変わったテスト。

### 項目222：トップページの単位の色と大きさ・アクセス解析の行の分け方、XServer情報の表の出し方（2026-12-31）

利用者の指示：トップページの DB の使用率の「○○ MB」の空白をなくす。収益の推移のグラフの上の「¥」を小さくする。アクセス解析の「PV」、流入元の「%」、よく読まれた記事の「PV」を値と同じ白にする。iPad で見たときだけ、アクセス解析の「ユーザー ○人 / 1日平均 ○ PV（期間）」が途中で折り返されるため、「ユーザー ○人」と「1日平均 ○ PV（期間）」の2行にする。XServer情報の DB のテーブルの列を、ファイルのフォルダの列のように日本語の行と英語の行の2行にする。バックアップの最後の作成と次回の作成の間を、表のセルの中の行の間隔にする。環境点検の「サポートの終わり」を「サポート終了」にし、対象の括弧の中の説明を「?」のツールチップにする。

**D-222-01 トップページの「PV」「%」は値と同じ白**（docs/BLOGOS_UI.md 2-4。D-213-03 を変える）
* アクセス解析のパネルの「PV」（以前は青）、流入元と人気の記事のパネルの流入元の「%」（以前は灰色）とよく読まれた記事の「PV」（以前は青）を、値と同じ白にする。収益サマリーの「合計」は今までどおり青。

**D-222-02 グラフ（SVG）の中の単位も小さくする**（docs/BLOGOS_UI.md 3-2。D-213-04 の対象のうち、直していなかったもの）
* トップページの収益の推移の棒の上の金額の「¥」を、数字より少し小さくする。SVG の中は共通のスクリプト（public/js/blogos.js の initUnits）が変えないため、ビューで `<tspan class="num-unit">` に入れる。
* DB の使用率のパネルの容量（「143.3 MB」）の空白は、今のルール（容量は値と単位の間に空白を入れない。D-217-02）に合わせてなくした。

**D-222-03 iPad の横向きの幅では、アクセス解析の補足を2行に分ける**（docs/BLOGOS_UI.md 2-4）
* 幅 1025〜1279px（iPad の横向き。D-207-01）では、「ユーザー ○人」と「1日平均 ○ PV（期間）」を、それぞれ折り返さない1行にし、「 / 」は出さない。ほかの幅は今までどおり1行で「 / 」でつなぐ。

**D-222-04 XServer情報の DB のテーブルは、日本語名とテーブル名の2行**（docs/BLOGOS_UI.md 3-2。D-217-03 を変える）
* 「テーブル」の列を、ファイルの表の「フォルダ」の列と同じく、日本語名（リンク）の行と、テーブル名（括弧なし・薄い色）の行の2行にする（BlogOS の DB・WordPress の DB とも）。

**D-222-05 バックアップの最後の作成・次回の作成は、1つの段落の2行**（docs/BLOGOS_UI.md 3-2）
* 以前は2つの段落で、間が広かった。表のセルの中の行（状態・ファイルの列）と同じ間隔にする。最後の作成がなければ、次回の作成だけ。

**D-222-06 環境点検の対象は短い名前と「?」、列の名前は「サポート終了」**（docs/BLOGOS_UI.md 3-2）
* 対象の名前の括弧の中の説明を「?」のツールチップにする：PHP（Web 側）＝BlogOS の画面・WordPress、PHP（コマンド側）＝定期実行・キュー、BlogOS の部品＝Laravel など、Laravel＝BlogOS の土台、DB＝MySQL・MariaDB。名前と説明は App\Models\EnvironmentCheck::TARGET_NAMES に置き、画面で対象（target）から引く。保存する名前（environment_checks.label。知らせの文などに使う）は今までどおり。
* 「サポートの終わり」の列の名前を「サポート終了」にする。

* 実装：resources/views/themes/ironman/components/dashboard（database-panel・revenue-detail-panel・access-panel・access-detail-panel）、public/themes/ironman/css/components（dashboard-panels.css・dashboard-wide.css）、resources/views/server（index・partials/table-row・partials/environment-row）、App\Models\EnvironmentCheck。
* テスト：表示の変わったテスト（BlogOsDbTest・ServerStatusTest・DashboardStatusTest）。

### 項目223：右のパネルの幅と、表の形（カードの形・折り返し・文字の区切り・横スクロール）（2026-12-31）

利用者の指示：iPad で操作すると、表がカードの形で出たり、条件パネルの選ぶ欄が見づらかったりするため、機種ごとの比較の確認画面を見たうえで、右のパネルの幅を機種ごとに固定する（ワイドモニター 3440×1440・2560×1440 と PC 1920×1080 は 1100px、PC 1440×900・iPad の横向き・縦向きは 820px、iPhone 17 Pro Max の縦向き・横向きは 440px）。iPhone 17 Pro Max の右のパネル（440px）の中では表をカードの形で出し、それ以外はカードの形にしない。表の形で出すときは、1行の中で折り返さない（元から2行のものはそのまま）、25文字を超えるときは25文字で区切る（トップページの「よく読まれた記事」の出し方）、表はパネルの中に収め、横スクロールで全列を見られるようにする（ページ送り・縦のスクロール・列の見出しとの連動など、今ある処理とのずれに注意する）。これらを共通のルールにする。
確認した事項（利用者の選択）：間の画面の幅は「幅で3段階＋スマホの横向き」、25文字で区切るのは「一覧の表だけ」、iPad・iPhone の全文は「押すとツールチップ」、カードの形は「表を置く画面の幅が 480px 以下は全て」。

**D-223-01 右のパネルの幅は、画面の幅ごとに決まった幅**（docs/BLOGOS_UI.md 2-1。D-59 の幅〈パソコン 62%〈上限 1100px〉・タブレット 75%・スマホは全体〉を変える）
* 画面の幅 1920px 以上は 1100px、821〜1919px は 820px、820px 以下は画面の幅の全体。スマホの横向き（高さ 500px 以下で、指で操作する画面）は 440px。
* 指定の機種：3440×1440・2560×1440・1920×1080 → 1100px、1440×900・iPad の横向き（1180×820）→ 820px、iPad の縦向き（820×1180）→ 820px（画面の全体）、iPhone 17 Pro Max の縦向き（440×956）→ 440px（画面の全体）、横向き（956×440）→ 440px。
* iPhone の大きさは、iPhone 17 Pro Max の画面の大きさ（440×956。以前の確認画面の 393×852 は 6.1 インチ級の iPhone の大きさ）で確かめた。

**D-223-02 表を置く画面の幅が 480px 以下なら全ての表をカードの形、それより広いときはカードの形にしない**（docs/BLOGOS_UI.md 3-10。D-50 の「収まらない表と、列が細くなりすぎる表をカードの形にする」決め方をやめる）
* iPhone の縦向きの画面と、iPhone の右のパネル（440px）の中。パネルを使わずに開いた画面も同じ。iPhone の横向きの画面そのもの（956px）は、表の形。

**D-223-03 一覧の表は、表の形のとき折り返さない**（docs/BLOGOS_UI.md 3-10）
* 列の見出しの行がある表のセルを折り返さない。`<br>` などで元から2行のものはそのまま。1つのセルが行の全体にまたがる行（開くと出る詳しい行など）は折り返す。
* 「項目名と値」の表（列の見出しの行がない表）と、列の幅を決めておく表（table-layout: fixed。品質評価の項目の表など）は、今までどおり。

**D-223-04 一覧の表の25文字を超える文字は、25文字で区切って「…」、全文はツールチップ**（docs/BLOGOS_UI.md 1-1・3-10。D-155-01 の「末尾を切らない」の例外にする）
* 1つの文字のかたまりが25文字を超えるとき、25文字で区切って「…」を付け、全文はマウスを乗せる・押すとツールチップに出す（説明の「?」と同じツールチップ）。リンクの文字は、押すと今までどおりリンク先を開く（全文はマウスを乗せたときに出す）。
* カードの形のときは全文を出す。見出しの行・入力欄・選ぶ欄・ボタン・日時・「?」の説明は区切らない。

**D-223-05 表はパネルの中に収め、収まらない列は表の中の横スクロール**（docs/BLOGOS_UI.md 3-8・3-10）
* 一覧のパネルの表は、元からある表の中のスクロール（.list-table-scroll。高さは15行。見出しは上に残る）で横にもスクロールする。横のスクロールバーが出るときは、その分だけ表の高さを足す（15行が隠れないように）。
* 元からスクロールする場所にない表は、表を包む枠（.table-scroll）の中でスクロールする。元からスクロールする場所（選ぶポップアップの表など）の表は包まない（見出しを上に残す動きを壊さない）。
* ページ送りで表を入れ替えたとき・画面の大きさが変わったとき・折りたたみを開いたときも、整え直す。

* 実装：public/css/blogos.css（--drawer-width・表の形）、public/js/blogos.js（layout・cutTexts・applyCuts・scrollBox、ツールチップの押したときの扱い）、public/js/list-settings.js（横のスクロールバーの分の高さ）。
* テスト：ListPageTest（カードの形の決め方を、幅 480px 以下に変えたことを確かめる）。表の形は画面の見た目のため、確認画面と履歴の画像で、前と後の形を確かめた。

### 項目224：XServer情報のバックアップの表の、ファイルの出し方（2027-01-01）

利用者の指示：XServer情報のバックアップのパネルで、ファイル（WordPress の DB・BlogOS の DB・WordPress のファイル・秘密の情報）のダウンロードのリンクを、4つそれぞれ「アイコン＋容量＋ダウンロード済み」などの情報を縦に3つ出す形で並べる。確認画面（server-backup。案A：アイコン・容量・状態の3行、案B：A のアイコンの横に短い名前）を見たうえで、案Bにした。

**D-224-01 バックアップのファイルは横に並べ、1つのファイルは「アイコン＋短い名前・容量・ダウンロードの状態」の3行の枠**（docs/BLOGOS_UI.md 3-2）
* 1回分のバックアップの「ファイル」のセルに、4つのファイルの枠を横に並べる（以前は、名前のリンク・容量・「ダウンロード済み」の1行を縦の箇条書きにしていた）。
* 1行目：ファイルの種類のアイコンと短い名前。WordPress の DB は DB の形＋WordPress の印と「WP の DB」、BlogOS の DB は DB の形＋アークリアクターの印と「BlogOS の DB」、WordPress のファイルはフォルダの形＋WordPress の印と「WP のファイル」、秘密の情報は鍵の形と「秘密の情報」。印の形は、送るボタンのアイコン（D-121-01）と同じ。
* 2行目：容量（値＋単位。D-213-04）。3行目：「ダウンロード済み」または「未ダウンロード」。まだダウンロードしていないものは、枠と状態の文字を注意の色（ironman は金色）にする。
* 枠の全体がダウンロードのリンク。元の名前（例：「WordPress のファイル（wp-content）」）は、マウスを乗せる・押すとツールチップに出す（押すとダウンロードもする。D-223-04 のリンクの扱いと同じ）。
* カードの形（D-223-02）のときは、2つずつ2段に並べる。
* 実装：app/Services/BackupService.php（FILES の short）、app/Models/Backup.php（shortLabel）、resources/views/server/partials/backup-row.blade.php、resources/views/server/partials/backup-file-icon.blade.php（新規）、public/css/blogos.css、public/themes/ironman/css/components/table.css。
* テスト：BackupTest（短い名前・「未ダウンロード」・元の名前のツールチップ）、PageLoadingTest（枠の全体が download 付きのリンク）。

| 事項 | 決める時期 |
| --- | --- |
| OpenAI APIの契約と、作業ごとの標準モデルの最終決定（3モデルでの比較試験を含む） | AI実行の切り替え処理の実装時 |
| 画像生成の料金と運用 | 同上 |
| 複数ユーザーと権限 | 必要になった時点 |
| 通知機能のうち、画面表示以外の手段（メール等） | 必要になった時点 |
| WordPressの対応最低バージョン | 実装・検証時 |
| WordPressマルチサイトへの対応 | 別途の要件定義時 |
| カスタム投稿タイプの編集・反映への対応 | 必要になった時点 |
| 保存期間の見直し、削除判定の割合（初期値10%）の調整 | 運用開始後 |
| XServerのcron間隔、PHPの実行時間の上限、DBエンジンのバージョン（CHECK制約の対応を含む） | 実装前に確認 |
| 設定値の保存先（config / DB）| 実装時 |
| 履歴と評価結果の保存期間 | 運用開始後 |

---

## 4. 現在の実装との差異として把握している事項

以下は監査の過程で判明したもので、`BLOGOS_CURRENT_STATUS.md` で正式に記録・分類する。

* WordPressの認証情報を `WordPressApiClient.php`・`config/services.php`・`.env` で管理している（D-03-02 との差異）。
* API確認画面のControllerが `Controllers/Api` にある（D-11-02 との差異）。
* `.env.example` の `DB_CONNECTION` が `sqlite`（D-12-05 との差異）。
* ログイン機能（`AdminUserSeeder`、`LoginController`、`login.blade.php`）は実装中（D-03-01 と同じ方針）。
