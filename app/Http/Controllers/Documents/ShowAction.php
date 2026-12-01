<?php

namespace App\Http\Controllers\Documents;

use App\Contracts\AudiencePolicy;
use App\Eloquents\Document;
use App\Http\Controllers\Controller;
use App\Services\Circles\SelectorService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ShowAction extends Controller
{
    // documents.id（MySQL の INT UNSIGNED）がとりうる最大値
    private const MAX_DOCUMENT_ID = 4294967295;

    // 閲覧者によって見える・見えないが変わらないため、キャッシュしてよい公開範囲
    private const CACHEABLE_AUDIENCES = [AudiencePolicy::EVERYONE, AudiencePolicy::SIGNED_IN];

    // キャッシュの有効期限（秒）
    private const CACHE_TTL_SECONDS = 600;

    /**
     * @var SelectorService
     */
    private $selectorService;

    public function __construct(SelectorService $selectorService)
    {
        $this->selectorService = $selectorService;
    }

    public function __invoke(string $document)
    {
        $documentId = $this->parseDocumentId($document);
        if ($documentId === null) {
            abort(404);
        }

        // 説明会などで多くの人が同時に開く資料のために、全員・ログインユーザー全員に公開している資料は
        // パスと公開範囲をキャッシュし、DB を引かずに返す。キャッシュは資料の保存・削除時に消える。
        // 世代は DB を引く前に読む。保存と同時に読んだリクエストが古い内容をキャッシュしても、
        // 保存後の世代と一致しないため使われない
        $generation = Document::publicCacheGeneration($documentId);
        $cached = Cache::get(Document::publicCacheKey($documentId));
        if (is_array($cached) && array_key_exists('generation', $cached) && $cached['generation'] === $generation) {
            if ($cached['audience'] === AudiencePolicy::SIGNED_IN && !Auth::check()) {
                abort(404);
            }
            $path = $cached['path'];
        } else {
            $path = $this->findVisiblePath($documentId, $generation);
        }

        if (empty($path) || !Storage::exists($path)) {
            abort(404);
        }

        // ファイルの送信中は DB を使わないので、送信前に接続を返す（同時接続数の上限対策）。
        // トランザクション中（テストなど）に切ると内容が失われるため、その場合は切らない
        if (DB::transactionLevel() === 0) {
            DB::disconnect();
        }

        return response()->file(Storage::path($path));
    }

    /**
     * 閲覧できる資料のパスを DB から取得する。キャッシュしてよい資料はキャッシュする
     */
    private function findVisiblePath(int $documentId, ?string $generation): ?string
    {
        $document = Document::query()
            ->whereKey($documentId)
            ->visibleTo(Auth::user(), $this->selectorService->getCircle())
            ->first(['id', 'path', 'audience']);

        if (empty($document)) {
            return null;
        }

        if (in_array($document->audience, self::CACHEABLE_AUDIENCES, true)) {
            // 保存・削除時に消えるが、SQL での直接変更などで消し漏れても残り続けないよう期限を付ける
            Cache::put(Document::publicCacheKey($document->id), [
                'path' => $document->path,
                'audience' => $document->audience,
                'generation' => $generation,
            ], self::CACHE_TTL_SECONDS);
        }

        return $document->path;
    }

    /**
     * URL の資料 ID を検証して整数にする。数字以外や、ありえないほど大きい ID は null
     */
    private function parseDocumentId(string $document): ?int
    {
        if (!ctype_digit($document)) {
            return null;
        }

        $normalized = ltrim($document, '0');
        if ($normalized === '') {
            return null;
        }

        $max = (string) self::MAX_DOCUMENT_ID;
        if (
            strlen($normalized) > strlen($max) ||
            (strlen($normalized) === strlen($max) && strcmp($normalized, $max) > 0)
        ) {
            return null;
        }

        return (int) $normalized;
    }
}
