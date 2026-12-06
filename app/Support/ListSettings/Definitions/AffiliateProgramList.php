<?php

namespace App\Support\ListSettings\Definitions;

use App\Enums\AffiliateProgramStatus;
use App\Models\AffiliateProgram;
use App\Models\Blog;
use App\Repositories\MaterialRepository;
use App\Services\Materials\AffiliateProgramService;
use App\Support\ListSettings\ListDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\HtmlString;

/**
 * アフィリエイト提携先一覧（/materials/programs）の一覧（D-160-01）。
 *
 * 行：選択中のブログのプログラム。並べ替えていないときは、ASP・名前の順（以前の一覧と同じ）。
 * 一覧は表示するだけ。名前・教材の種類・状態・メモの更新は、詳細（/materials/programs/{id}）の編集のアイコンから。
 * 最初の設定：ID・名前（検索可）・識別子・教材の種類・状態（検索可）・教材（教材の数）・記事（記事の数）・リンクの確認・確かめた日時。
 * 教材・記事の数は、教材のリンク・記事の本文のリンクを読んで数えるため（SQL では数えられない）、表に出す行の分だけ読む（並べ替え・検索はできない）。
 */
final class AffiliateProgramList extends ListDefinition
{
    public function __construct(
        protected AffiliateProgramService $programs,
        protected MaterialRepository $materials,
    ) {
    }

    public function key(): string
    {
        return 'affiliate-programs';
    }

    public function title(): string
    {
        return 'アフィリエイト提携先一覧';
    }

    public function table(): string
    {
        return 'affiliate_programs';
    }

    public function defaults(): array
    {
        return [
            ['key' => 'base.id'],
            ['key' => 'base.name', 'search' => true],
            // ASP は識別子の頭（moshimo:… など）でわかるため、最初の設定には入れない（表示項目のポップアップで足せる）
            ['key' => 'base.program_key', 'label' => '識別子'],
            ['key' => 'base.material_kind', 'label' => '教材の種類'],
            ['key' => 'base.status', 'search' => true],
            ['key' => 'computed.materials', 'label' => '教材'],
            ['key' => 'computed.articles', 'label' => '記事'],
            ['key' => 'base.check_result', 'label' => 'リンクの確認'],
            ['key' => 'base.checked_at'],
        ];
    }

    public function scope(Builder $query, string $alias): void
    {
        $this->scopeSelectedBlog($query, $alias);
    }

    /**
     * ASP・名前の順（以前の一覧の並び。AffiliateProgramService::programs と同じ）
     */
    public function defaultOrder(Builder $query, string $alias): void
    {
        $query->orderBy("{$alias}.asp")->orderBy("{$alias}.name")->orderBy("{$alias}.id");
    }

    public function computed(): array
    {
        return [
            // 教材の数：リンクのどれかがこのプログラムの教材（以前の一覧の「教材」と同じ）
            'materials' => [
                'name' => '教材の数',
                'type' => 'number',
                'load' => fn (array $ids) => $this->counts($ids, function (AffiliateProgram $program) {
                    $this->blogMaterials[$program->blog_id] ??= $this->materials->allForBlog($program->blog_id);

                    return $this->programs->materialsOf($program, $this->blogMaterials[$program->blog_id])->count();
                }),
            ],
            // 記事の数：本文にこのプログラムのリンクがある記事（WordPress で削除されたものを除く。以前の一覧の「記事」と同じ）
            'articles' => [
                'name' => '記事の数',
                'type' => 'number',
                'load' => fn (array $ids) => $this->counts($ids, function (AffiliateProgram $program) {
                    return count($this->usage($program->blog_id)[$program->program_key] ?? []);
                }),
            ],
        ];
    }

    /**
     * 識別子（moshimo:1000 など）と状態は、途中で折り返さない（数字の途中で切れると読みにくいため）
     */
    public function formats(): array
    {
        $nowrap = fn ($value) => $value !== null && $value !== '' ? new HtmlString('<span style="white-space:nowrap;">' . e((string) $value) . '</span>') : null;

        return [
            'base.program_key' => $nowrap,
            'base.status'      => fn ($value) => $value !== null ? $nowrap(AffiliateProgramStatus::tryFrom((string) $value)?->label() ?? $value) : null,
        ];
    }

    /**
     * 提携中でない（申請中・否認・提携終了の）プログラムで、記事にリンクが残っている行は赤（一覧の上の「提携中でないプログラムのリンクがある記事」と同じ条件）
     */
    public function rowClasses(array $ids): array
    {
        return $this->models(AffiliateProgram::class, $ids)
            ->filter(fn (AffiliateProgram $program) => ! $program->isUsable() && ! empty($this->usage($program->blog_id)[$program->program_key]))
            ->map(fn () => 'row-error')->all();
    }

    public function recordUrl(string $table, mixed $id): ?string
    {
        return $table === 'affiliate_programs' ? route('materials.programs.show', ['id' => $id]) : parent::recordUrl($table, $id);
    }

    public function emptyText(): string
    {
        return '条件に合うプログラムがありません（上のボタンで、記事のリンクから登録できます）。';
    }

    /**
     * @param  list<int|string>  $ids
     * @param  \Closure(AffiliateProgram): int  $count
     * @return array<int|string, int>
     */
    protected function counts(array $ids, \Closure $count): array
    {
        return $this->models(AffiliateProgram::class, $ids)->map(fn (AffiliateProgram $program) => $count($program))->all();
    }

    /** @var array<int, \Illuminate\Support\Collection<int, \App\Models\Material>> ブログごとの教材（1回の表示の中で使い回す） */
    private array $blogMaterials = [];

    /** @var array<int, array<string, list<mixed>>> ブログごとの、プログラムの識別子 => 使っている記事（1回の表示の中で使い回す） */
    private array $usage = [];

    /**
     * @return array<string, list<mixed>>
     */
    protected function usage(int $blogId): array
    {
        if (! isset($this->usage[$blogId])) {
            $blog = Blog::find($blogId);
            $this->usage[$blogId] = $blog !== null ? $this->programs->usage($blog) : [];
        }

        return $this->usage[$blogId];
    }
}
