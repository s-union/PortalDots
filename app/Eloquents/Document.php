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
     * 保存はトランザクションの中で行われるため、コミット前に別のリクエストが
     * 変更前の内容を読んでキャッシュし直すことがある。そのため、コミット後にも消す
     */
    private static function forgetPublicCache(int $documentId): void
    {
        $key = self::publicCacheKey($documentId);
        Cache::forget($key);
        // トランザクション外ではすぐに実行される
        DB::afterCommit(function () use ($key) {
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
