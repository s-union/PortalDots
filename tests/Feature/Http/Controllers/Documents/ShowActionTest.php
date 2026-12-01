<?php

namespace Tests\Feature\Http\Controllers\Documents;

use App\Eloquents\Circle;
use App\Eloquents\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use App\Services\Circles\SelectorService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
use App\Eloquents\Document;
use App\Eloquents\User;

class ShowActionTest extends TestCase
{
    use RefreshDatabase;

    private $document;
    private $user;

    /**
     * @var SelectorService
     */
    private $selectorService;

    private $tag;
    private $circleWithTag;
    private $circleWithTagUser;
    private $circleSelected;
    private $circleSelectedUser;
    private $circleUnrelated;
    private $circleUnrelatedUser;
    private $userWithoutCircle;

    public function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        // 配布資料
        $file = UploadedFile::fake()->create('ファイル.pdf', 1);
        $this->document = factory(Document::class)->create([
            'path' => $file->store('documents'),
            'size' => $file->getSize(),
            'extension' => $file->getClientOriginalExtension(),
        ]);

        // ユーザー
        $this->user = factory(User::class)->create();

        $this->selectorService = App::make(SelectorService::class);

        $this->tag = factory(Tag::class)->create();

        $this->circleWithTag = factory(Circle::class)->create();
        $this->circleWithTag->tags()->attach($this->tag->id);
        $this->circleWithTagUser = factory(User::class)->create();
        $this->circleWithTagUser->circles()->attach($this->circleWithTag->id, ['is_leader' => true]);

        $this->circleSelected = factory(Circle::class)->create();
        $this->circleSelectedUser = factory(User::class)->create();
        $this->circleSelectedUser->circles()->attach($this->circleSelected->id, ['is_leader' => true]);

        $this->circleUnrelated = factory(Circle::class)->create();
        $this->circleUnrelatedUser = factory(User::class)->create();
        $this->circleUnrelatedUser->circles()->attach($this->circleUnrelated->id, ['is_leader' => true]);

        $this->userWithoutCircle = factory(User::class)->create();
    }

    /**
     * @param string $viewerType
     * @return $this
     */
    private function actingAsViewer(string $viewerType)
    {
        switch ($viewerType) {
            case 'guest':
                return $this;
            case 'no_circle':
                return $this->actingAs($this->userWithoutCircle);
            case 'matching_tag':
                $this->selectorService->setCircle($this->circleWithTag);
                return $this->actingAs($this->circleWithTagUser);
            case 'selected_circle':
                $this->selectorService->setCircle($this->circleSelected);
                return $this->actingAs($this->circleSelectedUser);
            case 'unrelated_circle':
                $this->selectorService->setCircle($this->circleUnrelated);
                return $this->actingAs($this->circleUnrelatedUser);
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function ダウンロードできる()
    {
        $response = $this->actingAs($this->user)
            ->get(route('documents.show', [
                'document' => $this->document
            ]));

        $response->assertOk();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 非公開の場合はダウンロードできない()
    {
        $this->document->is_public = false;
        $this->document->save();

        $response = $this->actingAs($this->user)
            ->get(route('documents.show', [
                'document' => $this->document
            ]));

        $response->assertStatus(404);
    }

    /**
     * @return array 公開範囲・閲覧者の組み合わせと、ダウンロードできるかどうか
     */
    public static function 公開範囲による表示切り替え_provider()
    {
        return [
            'everyone・ゲスト' => ['everyone', 'guest', true],
            'everyone・企画未選択のユーザー' => ['everyone', 'no_circle', true],
            'everyone・該当タグの企画' => ['everyone', 'matching_tag', true],
            'everyone・選択された企画' => ['everyone', 'selected_circle', true],
            'everyone・関係ない企画' => ['everyone', 'unrelated_circle', true],
            'signed_in・ゲスト' => ['signed_in', 'guest', false],
            'signed_in・企画未選択のユーザー' => ['signed_in', 'no_circle', true],
            'signed_in・該当タグの企画' => ['signed_in', 'matching_tag', true],
            'signed_in・選択された企画' => ['signed_in', 'selected_circle', true],
            'signed_in・関係ない企画' => ['signed_in', 'unrelated_circle', true],
            'selected・ゲスト' => ['selected', 'guest', false],
            'selected・企画未選択のユーザー' => ['selected', 'no_circle', false],
            'selected・該当タグの企画' => ['selected', 'matching_tag', true],
            'selected・選択された企画' => ['selected', 'selected_circle', true],
            'selected・関係ない企画' => ['selected', 'unrelated_circle', false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\Test]
    #[\PHPUnit\Framework\Attributes\DataProvider("公開範囲による表示切り替え_provider")]
    public function 公開範囲による表示切り替え(string $audience, string $viewerType, bool $canDownload)
    {
        $this->document->audience = $audience;
        $this->document->save();

        if ($audience === 'selected') {
            $this->document->viewableTags()->attach($this->tag->id);
            $this->document->viewableCircles()->attach($this->circleSelected->id);
        }

        $response = $this->actingAsViewer($viewerType)
            ->get(route('documents.show', ['document' => $this->document]));

        if ($canDownload) {
            $response->assertOk();
        } else {
            $response->assertStatus(404);
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 公開範囲を変更するとアクセスできなくなったユーザーはすぐにダウンロードできなくなる()
    {
        $this->actingAsViewer('unrelated_circle')
            ->get(route('documents.show', ['document' => $this->document]))
            ->assertOk();

        $this->document->audience = 'selected';
        $this->document->save();
        $this->document->viewableCircles()->attach($this->circleSelected->id);

        $this->actingAsViewer('unrelated_circle')
            ->get(route('documents.show', ['document' => $this->document]))
            ->assertStatus(404);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 全員に公開している資料はキャッシュされ_保存するとキャッシュが消える()
    {
        $key = Document::publicCacheKey($this->document->id);

        $this->get(route('documents.show', ['document' => $this->document]))->assertOk();
        $this->assertTrue(Cache::has($key));

        $this->document->save();
        $this->assertFalse(Cache::has($key));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 保存と同時に読んだリクエストが古い内容をキャッシュしても使われない()
    {
        // 保存のコミット前に、閲覧リクエストが世代と変更前の内容を読んだ状態
        $generation = Document::publicCacheGeneration($this->document->id);

        // スタッフが非公開にしてコミットした（世代が新しくなる）
        $this->document->is_public = false;
        $this->document->save();
        $this->assertNotSame($generation, Document::publicCacheGeneration($this->document->id));

        // その後で、閲覧リクエストが変更前の内容をキャッシュした
        Cache::put(Document::publicCacheKey($this->document->id), [
            'path' => $this->document->path,
            'audience' => 'everyone',
            'generation' => $generation,
        ], 600);

        $this->get(route('documents.show', ['document' => $this->document]))
            ->assertStatus(404);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 世代を持たない古い形式のキャッシュは使わない()
    {
        $this->document->is_public = false;
        $this->document->save();
        Cache::put(Document::publicCacheKey($this->document->id), [
            'path' => $this->document->path,
            'audience' => 'everyone',
        ], 600);

        $this->get(route('documents.show', ['document' => $this->document]))
            ->assertStatus(404);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 公開先を選んだ資料はキャッシュされない()
    {
        $this->document->audience = 'selected';
        $this->document->save();
        $this->document->viewableCircles()->attach($this->circleSelected->id);

        $this->actingAsViewer('selected_circle')
            ->get(route('documents.show', ['document' => $this->document]))
            ->assertOk();

        $this->assertFalse(Cache::has(Document::publicCacheKey($this->document->id)));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function ログインユーザー向けの資料はキャッシュ済みでもゲストはダウンロードできない()
    {
        $this->document->audience = 'signed_in';
        $this->document->save();

        $this->actingAs($this->user)
            ->get(route('documents.show', ['document' => $this->document]))
            ->assertOk();
        $this->assertTrue(Cache::has(Document::publicCacheKey($this->document->id)));

        $this->app["auth"]->forgetGuards();

        $this->get(route('documents.show', ['document' => $this->document]))
            ->assertStatus(404);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('不正な資料ID_provider')]
    public function 不正な資料IDは404になる(string $id)
    {
        $this->get('/documents/' . $id)->assertStatus(404);
    }

    public static function 不正な資料ID_provider()
    {
        return [
            '数字以外' => ['abc'],
            '0' => ['0'],
            'INT UNSIGNED の上限を超える' => ['4294967296'],
            '桁が多すぎる' => ['99999999999999999999'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function ファイルが無い場合は404になる()
    {
        Storage::delete($this->document->path);

        $this->get(route('documents.show', ['document' => $this->document]))
            ->assertStatus(404);
    }
}
