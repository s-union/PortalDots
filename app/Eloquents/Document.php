<?php

namespace App\Eloquents;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Eloquents\Concerns\HasAudienceTrait;
use App\Eloquents\Concerns\IsNewTrait;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Document extends Model
{
    use HasAudienceTrait;
    use IsNewTrait;
    use LogsActivity;

    protected $casts = [
        'is_public' => 'bool',
        'is_important' => 'bool',
    ];

    protected $fillable = [
        'name',
        'description',
        'path',
        'size',
        'extension',
        'is_public',
        'is_important',
        'audience',
        'notes',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('document')
            ->logOnly([
                'id',
                'name',
                'description',
                'path',
                'size',
                'extension',
                'is_public',
                'is_important',
                'audience',
                'notes',
            ])
            ->logOnlyDirty();
    }

    /**
     * モデルの「初期起動」メソッド
     *
     * @return void
     */
    protected static function boot()
    {
        parent::boot();

        static::addGlobalScope('updated_at', function (Builder $builder) {
            $builder->orderBy('updated_at', 'desc');
        });

        // 公開範囲・公開状態・ファイルが変わったときに古いキャッシュを使わないよう、保存・削除時に消す
        static::saved(function (Document $document) {
            self::forgetPublicCache($document->id);
        });

        static::deleted(function (Document $document) {
            self::forgetPublicCache($document->id);
        });
    }

    /**
     * 閲覧者向けの資料ダウンロードのキャッシュを消す
     *
     * 保存はトランザクションの中で行われるため、コミット前に別のリクエストが変更前の内容を読み、
     * コミット後に消した後でキャッシュし直すことがある。そのため、コミット後に世代を新しくして、
     * それより前の世代で作られたキャッシュを使わないようにする（ShowAction を参照）
     */
    private static function forgetPublicCache(int $documentId): void
    {
        $key = self::publicCacheKey($documentId);
        Cache::forget($key);
        // トランザクション外ではすぐに実行される
        DB::afterCommit(function () use ($documentId, $key) {
            Cache::forever(self::publicCacheGenerationKey($documentId), bin2hex(random_bytes(8)));
            Cache::forget($key);
        });
    }

    /**
     * 閲覧者向けの資料ダウンロードで使うキャッシュのキー
     */
    public static function publicCacheKey(int $documentId): string
    {
        return 'document.public.' . $documentId;
    }

    /**
     * 閲覧者向けの資料ダウンロードのキャッシュの世代を保存するキー
     */
    public static function publicCacheGenerationKey(int $documentId): string
    {
        return 'document.public.generation.' . $documentId;
    }

    /**
     * 閲覧者向けの資料ダウンロードのキャッシュの現在の世代。一度も保存・削除していなければ null
     */
    public static function publicCacheGeneration(int $documentId): ?string
    {
        $generation = Cache::get(self::publicCacheGenerationKey($documentId));

        return is_string($generation) ? $generation : null;
    }

    public function pages()
    {
        return $this->belongsToMany(Page::class);
    }

    public function viewableTags()
    {
        return $this->belongsToMany(Tag::class, 'document_viewable_tags')
            ->using(DocumentViewableTag::class);
    }

    public function viewableCircles()
    {
        return $this->belongsToMany(Circle::class, 'document_viewable_circles')
            ->using(DocumentViewableCircle::class);
    }

    public function versions()
    {
        return $this->hasMany(DocumentVersion::class)->orderBy('version', 'desc');
    }

    public function approvals()
    {
        return $this->hasMany(DocumentApproval::class);
    }

    /**
     * 公開されている配布資料に限定するクエリスコープ
     *
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopePublic($query)
    {
        return $query->where('is_public', true);
    }
}
