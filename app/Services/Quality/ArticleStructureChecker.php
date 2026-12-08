<?php

namespace App\Services\Quality;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * 検閲のうち、BlogOS がプログラムで確かめる書き方の決まり（html-rules.md。D-164-04）。料金はかからない。
 *
 * AI の検閲の前に確かめ、指摘があれば AI を使わずに記事改修へ戻す。確かめること：
 * ・部品の並び（2章）：この記事で分かること → 情報の時点 → FAQ → まとめ → 次に読む記事 → 関連記事
 * ・必ず置く枠：この記事で分かること（point-box）・情報の時点（info-as-of）・まとめ（summary-box）
 * ・情報の時点は、この記事で分かることの直後（3-16）
 * ・用語の補足（supplement-box）：見出しの直後・本文の先頭に置いていないか、同じ用語を2回補足していないか（3-4）
 * ・h1 を書いていないか（1-1）
 * ・書きかけの印（TODO・XXX・「（ここに」など）が残っていないか
 *
 * 投稿だけを確かめる（固定ページ・ロードマップは並びが違う。2-1・2-2）。html-rules.md のないブログ（品質の定義がないブログ）では確かめない。
 */
class ArticleStructureChecker
{
    /**
     * 部品の並び（html-rules.md 2章）。[class, 名前]
     */
    protected const ORDER = [
        ['point-box', 'この記事で分かること'],
        ['info-as-of', '情報の時点'],
        ['faq-box', 'FAQ'],
        ['summary-box', 'まとめ'],
        ['next-article-box', '次に読む記事'],
        ['related-box', '関連記事'],
    ];

    /**
     * 必ず置く枠
     */
    protected const REQUIRED = ['point-box', 'info-as-of', 'summary-box'];

    /**
     * 書きかけの印
     */
    protected const LEFTOVERS = ['TODO', 'XXX', '（ここに', '（記事タイトル）', '（この記事を読んだ後に'];

    /**
     * @return list<array{location: string, problem: string, fix: string, severity: string}>
     */
    public function check(string $content): array
    {
        $root = $this->load($content);
        if ($root === null) {
            return [];
        }

        $findings = [];
        $top = $this->topLevel($root);

        // 必ず置く枠と、部品の並び
        $positions = [];
        foreach ($top as $index => $element) {
            foreach (self::ORDER as [$class]) {
                if (! isset($positions[$class]) && $this->hasClass($element, $class)) {
                    $positions[$class] = $index;
                }
            }
        }
        $names = array_column(self::ORDER, 1, 0);
        foreach (self::REQUIRED as $class) {
            if (! isset($positions[$class])) {
                $findings[] = $this->finding('記事全体', "「{$names[$class]}」（{$class}）の枠がありません", "html-rules.md の書き方どおりに「{$names[$class]}」の枠を置く");
            }
        }
        $present = array_values(array_filter(self::ORDER, fn ($part) => isset($positions[$part[0]])));
        for ($i = 1; $i < count($present); $i++) {
            [$before, $beforeName] = $present[$i - 1];
            [$after, $afterName] = $present[$i];
            if ($positions[$after] < $positions[$before]) {
                $findings[] = $this->finding("「{$afterName}」と「{$beforeName}」", "「{$afterName}」が「{$beforeName}」より前にあります（記事の全体の並び：html-rules.md 2章）",
                    "「{$beforeName}」→「{$afterName}」の順に並べ替える");
            }
        }

        // 情報の時点は、この記事で分かることの直後
        if (isset($positions['point-box'], $positions['info-as-of']) && $positions['info-as-of'] !== $positions['point-box'] + 1) {
            $findings[] = $this->finding('「情報の時点」（info-as-of）', '「この記事で分かること」の直後にありません（html-rules.md 3-16）', '「この記事で分かること」の枠のすぐ後に移す');
        }

        // 用語の補足
        $terms = [];
        foreach ((new DOMXPath($root->ownerDocument))->query('.//div[contains(concat(" ", normalize-space(@class), " "), " supplement-box ")]', $root) as $box) {
            /** @var DOMElement $box */
            $title = trim((string) ($box->getElementsByTagName('strong')->item(0)?->textContent ?? ''));
            $label = $title !== '' ? "「{$title}」" : '用語の補足';
            $previous = $this->previousElement($box);
            if ($previous === null && $box->parentNode === $root) {
                $findings[] = $this->finding($label, '用語の補足が、本文の先頭にあります', 'その用語が本文で初めて出た段落・リストの項目の直後に移す');
            } elseif ($previous instanceof DOMElement && preg_match('/^h[1-6]$/', $previous->nodeName)) {
                $findings[] = $this->finding($label, "用語の補足が、見出し「" . trim($previous->textContent) . "」の直後にあります（html-rules.md 3-4）", '見出しの直後ではなく、その用語が本文で初めて出た段落・リストの項目の直後に移す');
            }
            if (preg_match('/補足[:：]\s*(.+?)\s*とは[？?]?$/u', $title, $match)) {
                $term = $match[1];
                if (isset($terms[$term])) {
                    $findings[] = $this->finding($label, "同じ用語「{$term}」の補足が2つあります（html-rules.md 3-4：同じ用語の補足は1回だけ）", '最初に出た箇所の補足だけを残し、ほかは消す');
                }
                $terms[$term] = true;
            }
        }

        // h1
        if ($root->getElementsByTagName('h1')->length > 0) {
            $findings[] = $this->finding('記事全体', '本文に h1 があります（記事のタイトルはテーマが出す。html-rules.md 1-1）', '本文の見出しは h2 から始める');
        }

        // 書きかけの印（コードの中は除く）
        $text = $this->textWithoutCode($root);
        foreach (self::LEFTOVERS as $mark) {
            if (mb_strpos($text, $mark) !== false) {
                $findings[] = $this->finding("「{$mark}」", '書きかけの印が残っています', '印を消し、本来の内容を書く');
            }
        }

        return $findings;
    }

    /**
     * 指摘を、記事改修の「直すべき指摘」の形の文章にする
     *
     * @param  list<array{location: string|null, problem: string|null, fix: string|null, severity?: string}>  $findings
     */
    public static function describe(array $findings, string $source): string
    {
        $lines = ["（{$source}の指摘。記事の内容の質ではなく、書き方の決まりと文章の誤りです。指摘の箇所だけを直してください）"];
        foreach (array_values($findings) as $index => $finding) {
            $number = $index + 1;
            $lines[] = "- 指摘{$number}：" . ($finding['problem'] ?? '') . (isset($finding['severity']) ? "（重さ：{$finding['severity']}）" : '');
            foreach (['location' => 'どこが', 'fix' => 'どう直すか'] as $field => $name) {
                if (filled($finding[$field] ?? null)) {
                    $lines[] = "  - {$name}：{$finding[$field]}";
                }
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return array{location: string, problem: string, fix: string, severity: string}
     */
    protected function finding(string $location, string $problem, string $fix): array
    {
        return ['location' => $location, 'problem' => $problem, 'fix' => $fix, 'severity' => '高'];
    }

    protected function load(string $content): ?DOMElement
    {
        if (trim($content) === '') {
            return null;
        }
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="UTF-8"><div id="blogos-structure-root">' . $content . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $document->getElementById('blogos-structure-root');
    }

    /**
     * 一番外側の要素（コメント・空白は除く）
     *
     * @return list<DOMElement>
     */
    protected function topLevel(DOMElement $root): array
    {
        $elements = [];
        foreach ($root->childNodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    protected function hasClass(DOMElement $element, string $class): bool
    {
        return in_array($class, preg_split('/\s+/', trim($element->getAttribute('class'))), true);
    }

    /**
     * 直前のもの（コメント・空白は飛ばす）：要素、文字（リストの項目の中で、文の直後に置いた補足など）なら 'text'、何もなければ null
     */
    protected function previousElement(DOMNode $node): DOMElement|string|null
    {
        for ($sibling = $node->previousSibling; $sibling !== null; $sibling = $sibling->previousSibling) {
            if ($sibling instanceof DOMElement) {
                return $sibling;
            }
            if ($sibling->nodeType === XML_TEXT_NODE && trim($sibling->textContent) !== '') {
                return 'text';
            }
        }

        return null;
    }

    protected function textWithoutCode(DOMElement $root): string
    {
        $clone = $root->cloneNode(true);
        foreach (['pre', 'code'] as $tag) {
            $nodes = iterator_to_array($clone->getElementsByTagName($tag));
            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        return (string) $clone->textContent;
    }
}
