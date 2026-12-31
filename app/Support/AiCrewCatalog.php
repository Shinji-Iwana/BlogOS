<?php

namespace App\Support;

use App\Enums\AiMode;
use App\Services\Ai\AiTemplate;
use App\Services\Dashboard\AiCrewService;

/**
 * 画面「AI稼働状況」（D-169-01）の中身：トップページの AI の稼働状況の役（AiCrewService::MEMBERS）ごとの、
 * 動いているときの画像と、その役が受け持つ実行元（実行モード・どこから実行するか）と、実行元ごとの詳細仕様。
 *
 * 実行元の説明は、AI への指示の役割一覧（2026-12-07）と、AI への指示の見直し（2026-12-09。改修の案はまだ決めていない）
 * の確認画面の内容から。テンプレートのファイル名・バージョン・役割の文（指示文の先頭の1文）・中身は、
 * resources/ai/templates のファイルを、開いたときに読む（指示文を変えると、画面もそのまま変わる）。
 */
class AiCrewCatalog
{
    /**
     * 役ごとの実行元（並びが表の順）。mode は、テンプレートを使う実行モード（AiMode）。
     * テンプレートを使わない実行元は、role（役割の指示）と note（補足）を書く。
     * problem・proposal_role・proposal_body・priority は、AI への指示の見直しの「今の問題」「改修の案」（2026-12-09。まだ決めていない）
     *
     * @var array<string, list<array<string, string>>>
     */
    public const SOURCES = [
        'plan' => [
            ['key' => 'topic_planning', 'mode' => 'topic_planning',
                'from' => '記事案一覧 / 投稿一覧の「企画」アイコン・カテゴリ一覧 / 子カテゴリ案一覧の「企画」アイコン',
                'instructs' => '「企画すること」について、ブログの読者（品質基準の想定読者）に必要な記事・カテゴリの案を出す。記事は書かない',
                'problem' => '大きな問題はない。',
                'proposal_role' => '技術ブログのコンテンツ戦略を担う編集長（学習ロードマップの設計者）',
                'proposal_body' => '役割の書き方を揃える。カテゴリ・タグの説明文の企画は、ここではなく新しい実行モードで行う。',
                'priority' => '低'],
            ['key' => 'seo_analysis', 'mode' => 'seo_analysis',
                'from' => '記事詳細の AI 実行',
                'instructs' => '対象の記事と人が提供した情報をもとに、SEO の観点で分析し、改善を提案する。記事は書き換えない',
                'problem' => '出力が文章だけで、記事改修に渡せない。Search Console の数字の読み方の指示が少ない。',
                'proposal_role' => '技術ブログの SEO コンサルタント（Search Console の実データから打ち手を出す）',
                'proposal_body' => '表示回数が多いのにクリックが少ない語、順位が8〜20位の語など、数字の見方を指示する。「直すべき指摘」の形でも出させ、記事改修に渡せるようにする。',
                'priority' => '中'],
            ['key' => 'structure', 'mode' => 'structure',
                'from' => '記事の AI 実行の画面',
                'instructs' => '品質基準と人が提供した情報に従って、記事の構成を作る。本文は書かない',
                'problem' => '指示が短く、補足・試してみよう・図の位置を考えない。',
                'proposal_role' => '初心者向け技術書の目次を設計する編集者',
                'proposal_body' => '「用語が一度に出すぎない順番」「試してみよう・図の位置」を構成に入れる。',
                'priority' => '中'],
            ['key' => 'management_suggestion', 'mode' => 'management_suggestion',
                'from' => '記事詳細・管理情報の案の確認の画面・まとめて実行',
                'instructs' => '対象の記事を読み、管理情報（記事種類・細分類・キーワード・検索意図）の案を作る。記事は書き換えない',
                'problem' => '大きな問題はない。',
                'proposal_role' => '検索キーワードを設計する SEO 編集者',
                'proposal_body' => '役割を揃えるだけ。',
                'priority' => '低'],
        ],
        'write' => [
            ['key' => 'new_article', 'mode' => 'new_article',
                'from' => '新しい記事の AI 実行の画面（記事案詳細などから）',
                'instructs' => '品質基準と人が提供した情報に従って、新しい記事の案を作る',
                'problem' => '補足（用語の説明）の質。「試してみよう」の節がない。記事改修と同じ指示が2か所にあり、直し漏れが起きやすい。',
                'proposal_role' => 'IT に触れたことがない読者向けの、技術入門記事のテクニカルライター',
                'proposal_body' => '補足の基準と良い例・悪い例、例えの書き方。「試してみよう」の節。出す前の自己点検（補足・部品の順・教材）。記事改修と共通の指示を1つにまとめる。',
                'priority' => '高'],
            ['key' => 'revision', 'mode' => 'revision',
                'from' => '記事詳細・編集案・まとめて実行・自動の再評価（診断の後の編集案）・記事の実績・内部リンクの確認・インデックスの状況の画面',
                'instructs' => '品質基準に従い、指定された改修範囲で、対象の記事の改修案を作る',
                'problem' => '「改修範囲にかかわらず、説明していない用語にすべて補足を加える」が、補足を増やしすぎる原因になっている。今ある補足の見直し（減らす・動かす）の指示がない。',
                'proposal_role' => '既存の技術記事を、読みやすさと検索の両方で立て直すリライトの編集者',
                'proposal_body' => '補足は「足す」だけでなく「日常の言葉の補足を消す・位置を直す・本文の言い換えにする」も行う。「試してみよう」がなければ足す（改修範囲が「部分」以上）。',
                'priority' => '高'],
        ],
        'review' => [
            ['key' => 'proofreading', 'mode' => 'proofreading',
                'from' => '記事改修の後（まとめて実行・自動の再評価で、執筆の後に自動で）・AI 実行の画面',
                'instructs' => '品質基準に照らして、対象の記事の書き方の決まりと文章の誤りを確かめ、直すべき点を指摘する。記事は書き換えない',
                'problem' => '補足の中身（本文の繰り返し・日常の言葉・リンクの文字）を見る観点が弱い。',
                'proposal_role' => '初心者向け技術書の最終校正者（内容を書き足さず、誤り・ねじれ・決まり違反だけを見つける）',
                'proposal_body' => '補足の点検（本文との重複・説明の分かりやすさ）を足す。位置・連続・重複・付けない語は、BlogOS のプログラムの確認に足す（料金なし）。',
                'priority' => '高'],
        ],
        'score' => [
            ['key' => 'quality_diagnosis', 'mode' => 'quality_diagnosis',
                'from' => '記事詳細・編集案・まとめて実行・自動の再評価（定期実行）・音声（ジャービス）',
                'instructs' => '品質基準に従って、対象の記事を評価する。記事は書き換えない',
                'problem' => 'Google の観点の見込みが分からない。reader.terms が「補足が足りない」方向にしか判定しない（多すぎる・日常の言葉の補足は減点しない）。',
                'proposal_role' => 'このブログの品質基準と、Google の検索品質の考え方を理解した品質評価者。根拠のない ○ を付けない',
                'proposal_body' => 'Google の観点の点検（独自の価値・量産らしさ・アフィリエイトの薄さ・誰が／なぜ書いたか・検索した人の満足）を、100点とは別の欄で出す。補足の多すぎ・重複を reader.terms の △ にする（品質基準の変更が要る）。',
                'priority' => '高'],
        ],
        'research' => [
            ['key' => 'material_research', 'mode' => 'material_research',
                'from' => '教材一覧・教材詳細・定期実行「教材情報の同期」',
                'instructs' => '調べる教材について、記事に合う教材を選ぶための情報を調べる。新しい版や、同じ著者・講師の新しい教材も調べる',
                'problem' => '大きな問題はない。',
                'proposal_role' => 'IT 学習教材のリサーチャー（確かめられたことだけを書く）',
                'proposal_body' => '役割を揃えるだけ。',
                'priority' => '低'],
            ['key' => 'material_discovery', 'mode' => 'material_discovery',
                'from' => '教材一覧 / 教材案一覧（新しい教材の候補）の「企画」アイコン',
                'instructs' => '探す対象のカテゴリの記事を読む読者に、紹介できそうな教材を探し、候補の一覧を作る',
                'problem' => '大きな問題はない。',
                'proposal_role' => 'IT 学習教材のキュレーター',
                'proposal_body' => '役割を揃えるだけ。',
                'priority' => '低'],
            ['key' => 'material_review', 'mode' => 'material_review',
                'from' => '記事の教材の見直しの画面・まとめて実行',
                'instructs' => '対象の記事で紹介している教材が今のままでよいか、差し替えた方がよいかを判断する。記事は書き換えない',
                'problem' => '「紹介しない方がよい記事もある」と書いてあり、D-91（集客記事は教材を1件以上）と食い違う。',
                'proposal_role' => '読者の次の一歩として教材を選ぶ、押し売りしない編集者',
                'proposal_body' => 'D-91 に合わせ、集客記事では「外す」だけにしない（外すなら代わりを選ぶ）。',
                'priority' => '中'],
        ],
        'design' => [
            ['key' => 'image_design', 'mode' => 'image_design',
                'from' => '画像（一覧パネルの「企画」アイコン）・画像詳細',
                'instructs' => '依頼について、読者の理解を助ける図（SVG か、イラストの指示文）を作る。図は人が確認してから使う',
                'problem' => '補足の例えと図の例えがずれることがある。',
                'proposal_role' => '初心者向け技術書の図解を担当するデザイナー',
                'proposal_body' => '記事の補足・本文の例えを、図にも使う（同じ例えで揃える）。',
                'priority' => '低'],
            ['key' => 'image_generation', 'label' => '画像の生成',
                'from' => '画像詳細',
                'role' => 'なし',
                'note' => '図の作成で AI が作った英語の指示文（illustration_prompt。人が直せる）を、そのまま画像モデルに渡す。指示文の決まり（文字を入れない・IT の初心者向けのシンプルで明るいフラットなイラスト・実在の人物やロゴは描かない）は、図の作成のテンプレートで指示している。'],
        ],
        'sync' => [
            ['key' => 'wordpress_sync', 'label' => 'WordPressとの同期',
                'from' => '定期実行「WordPress との同期」・メニューの「設定 → 定期実行」の「即時実行」',
                'role' => 'なし（AI を使わない）',
                'note' => 'WordPress の記事・カテゴリ・メディアなどを取り込む裏の処理（SyncBlogJob）。AI の同時に動く数には入れない。'],
            ['key' => 'google_fetch', 'label' => 'Google のデータの取得',
                'from' => '定期実行「Google のデータの取得」・メニューの「設定 → 定期実行」の「即時実行」',
                'role' => 'なし（AI を使わない）',
                'note' => 'Google Analytics 4・Search Console・AdSense の値を取り込む裏の処理（GoogleFetchJob）。'],
            ['key' => 'google_index', 'label' => 'インデックスの登録状態の確認',
                'from' => '定期実行「インデックスの登録状態の確認」・メニューの「設定 → 定期実行」の「即時実行」・インデックスの登録状態の画面',
                'role' => 'なし（AI を使わない）',
                'note' => 'Search Console の URL 検査で、記事がインデックスに登録されているかを確かめる裏の処理（InspectGoogleIndexJob）。'],
            ['key' => 'pagespeed', 'label' => 'PageSpeed Insights の測定',
                'from' => '定期実行「PageSpeed Insights の測定」・メニューの「設定 → 定期実行」の「即時実行」・PageSpeed Insights情報の画面',
                'role' => 'なし（AI を使わない）',
                'note' => '記事の表示の速さを PageSpeed Insights で測る裏の処理（MeasurePageSpeedJob）。'],
            ['key' => 'scheduled_task', 'label' => 'そのほかの定期実行',
                'from' => '定期実行・メニューの「設定 → 定期実行」の「即時実行」',
                'role' => 'なし（AI を使わない）',
                'note' => '上のほかの定期実行（古い記録の削除・バックアップの作成など）を、裏の処理として動かす（RunScheduledTaskJob）。'],
        ],
        'talk' => [
            ['key' => 'voice_chat', 'label' => '音声の会話（判断）',
                'from' => 'ヘッダーのマイク（ジャービス）',
                'role' => 'あなたは、ブログ運営の管理システム「BlogOS」の音声アシスタント「ジャービス」です。利用者は BlogOS の管理者です。',
                'note' => '日本語で丁寧に短く（2文以内）・道具（画面を開く・件数を調べるなど）を使う・確認が必要な操作の決まり・選択中のブログ、などを続けて指示する。ブログ名ではなく、BlogOS のアシスタントとしての役割（VoiceService::instructions）。'],
            ['key' => 'voice_realtime', 'label' => '音声の会話（リアルタイム）',
                'from' => 'ヘッダーのマイク（リアルタイムの会話のとき）',
                'role' => '音声の会話（判断）と同じ文に、「話し方：…」を足したもの',
                'note' => 'VoiceRealtimeService。話し方は、音声操作の設定の値。'],
            ['key' => 'voice_speech', 'label' => '読み上げ',
                'from' => 'ヘッダーのマイク（返事を声にするとき）',
                'role' => '役割ではなく話し方だけ：「落ち着いた英国の執事のように、丁寧に、少し低めの声で、ゆっくり話してください。」',
                'note' => '既定値（音声操作の設定で変えられる）。読み上げのモデルへの指示。'],
            ['key' => 'voice_transcribe', 'label' => '聞き取り（文字起こし）',
                'from' => 'ヘッダーのマイク',
                'role' => 'なし',
                'note' => 'BlogOS の言葉と、選択中のブログのカテゴリの名前を、聞き取りのヒントとして渡すだけ。'],
        ],
    ];

    /**
     * 役の一覧（並びは、トップページの稼働状況と同じ）
     *
     * @return list<array{key: string, code: string, label: string, doing: string, image: string}>
     */
    public static function members(): array
    {
        return array_map(fn (string $key) => self::member($key), [...array_keys(AiCrewService::MEMBERS), self::REST]);
    }

    /**
     * 休憩中（どの役も、動いていないときの共通の画像 rest.png。役ではないため、実行元はない）。一覧の最後に出す
     */
    public const REST = 'rest';

    /**
     * @return array{key: string, code: string, label: string, doing: string, image: string}|null
     */
    public static function member(string $key): ?array
    {
        $member = $key === self::REST
            ? ['code' => 'REST', 'label' => '休憩', 'doing' => '休憩中']
            : (AiCrewService::MEMBERS[$key] ?? null);
        if ($member === null) {
            return null;
        }

        return [
            'key'   => $key,
            'code'  => $member['code'],
            'label' => $member['label'],
            'doing' => $member['doing'],
            // 動いているときの画像（ironman テーマの画像。D-164-03）
            'image' => asset("themes/ironman/images/crew/{$key}.png"),
        ];
    }

    /**
     * 役の実行元（実行モード・どこから実行するか。テンプレートを使うものは、ファイルから読んだ値も）
     *
     * @return list<array<string, mixed>>
     */
    public static function sources(string $memberKey): array
    {
        return array_map(fn (array $source) => self::withTemplate($source), self::SOURCES[$memberKey] ?? []);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function source(string $memberKey, string $sourceKey): ?array
    {
        foreach (self::SOURCES[$memberKey] ?? [] as $source) {
            if ($source['key'] === $sourceKey) {
                return self::withTemplate($source, true);
            }
        }

        return null;
    }

    /**
     * テンプレートを使う実行元に、実行モードの名前・テンプレートのファイル名・バージョン・役割の文（と中身）を足す
     *
     * @param array<string, string> $source
     * @return array<string, mixed>
     */
    protected static function withTemplate(array $source, bool $withBody = false): array
    {
        $mode = isset($source['mode']) ? AiMode::from($source['mode']) : null;
        $source['label'] ??= $mode?->label();
        $source['template'] = null;

        if ($mode !== null) {
            $path = resource_path("ai/templates/{$mode->value}.md");
            $template = AiTemplate::load($mode);
            // 役割の文：指示文の先頭の1文（「〜です。」まで）
            $firstLine = strtok($template->body, "\n");
            $role = mb_strpos((string) $firstLine, '。') !== false ? mb_substr((string) $firstLine, 0, mb_strpos((string) $firstLine, '。') + 1) : (string) $firstLine;
            $source['template'] = [
                'file'          => "resources/ai/templates/{$mode->value}.md",
                'version'       => $template->version,
                'quality_files' => $template->qualityFiles,
                'role'          => $role,
                'content'       => $withBody ? str_replace("\r\n", "\n", (string) file_get_contents($path)) : null,
            ];
        }

        return $source;
    }
}
