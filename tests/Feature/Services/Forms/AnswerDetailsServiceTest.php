<?php

namespace Tests\Feature\Services\Forms;

use App\Eloquents\Answer;
use App\Eloquents\AnswerDetail;
use App\Eloquents\Circle;
use App\Eloquents\Form;
use App\Eloquents\Question;
use App\Eloquents\User;
use App\Services\Forms\AnswerDetailsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AnswerDetailsServiceTest extends TestCase
{
    use RefreshDatabase;

    /** @var AnswerDetailsService */
    private $answerDetailsService;

    /** @var User */
    private $user;

    /** @var Circle */
    private $circle;

    public function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->answerDetailsService = App::make(AnswerDetailsService::class);

        $this->user = factory(User::class)->create();
        $this->circle = factory(Circle::class)->create();

        $this->circle->users()->save($this->user);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function updateAnswerDetails_ファイルの更新した時に古いファイルが削除される()
    {
        $form = factory(Form::class)->create();

        $file_upload = factory(Question::class)->create([
            'form_id' => $form->id,
            'type' => 'upload'
        ]);

        $answer = factory(Answer::class)->create([
            'form_id' => $form->id,
            'circle_id' => $this->circle->id
        ]);

        Auth::login($this->user);

        $old_file = UploadedFile::fake()->create('file.jpeg', 0, 'image/jpeg')->store('answer_details');

        $this->answerDetailsService->updateAnswerDetails($form, $answer, [$file_upload->id => $old_file]);

        // ファイルの存在を確認
        Storage::disk('local')->assertExists($old_file);

        $new_file = UploadedFile::fake()->create('update.png', 0, 'image/png')->store('answer_details');

        $this->answerDetailsService->updateAnswerDetails($form, $answer, [$file_upload->id => $new_file]);

        Storage::disk('local')->assertExists($new_file);
        Storage::disk('local')->assertMissing($old_file);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function updateAnswerDetails_ファイルの削除した時に古いファイルが削除される()
    {
        $form = factory(Form::class)->create();

        $file_upload = factory(Question::class)->create([
            'form_id' => $form->id,
            'type' => 'upload'
        ]);

        $answer = factory(Answer::class)->create([
            'form_id' => $form->id,
            'circle_id' => $this->circle->id
        ]);

        Auth::login($this->user);

        $file = UploadedFile::fake()->create('file.jpeg', 0, 'image/jpeg')->store('answer_details');

        $this->answerDetailsService->updateAnswerDetails($form, $answer, [$file_upload->id => $file]);

        // ファイルの存在を確認
        Storage::disk('local')->assertExists($file);

        $this->answerDetailsService->updateAnswerDetails($form, $answer, []);

        Storage::disk('local')->assertMissing($file);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function updateAnswerDetails_ファイルの更新をしていない時はアップロードされたファイルを削除しない()
    {
        $form = factory(Form::class)->create();

        $file_upload = factory(Question::class)->create([
            'form_id' => $form->id,
            'type' => 'upload'
        ]);

        $answer = factory(Answer::class)->create([
            'form_id' => $form->id,
            'circle_id' => $this->circle->id
        ]);

        Auth::login($this->user);

        $file = UploadedFile::fake()->create('file.jpeg', 0, 'image/jpeg')->store('answer_details');

        $this->answerDetailsService->updateAnswerDetails($form, $answer, [$file_upload->id => $file]);

        // ファイルの存在を確認
        Storage::disk('local')->assertExists($file);

        $this->answerDetailsService->updateAnswerDetails($form, $answer, [$file_upload->id => '__KEEP__']);

        Storage::disk('local')->assertExists($file);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function updateAnswerDetails_keepAllFileVersionsがtrueの場合差し替えられた古いファイルを削除しない()
    {
        $form = factory(Form::class)->create(['requires_review' => true]);

        $file_upload = factory(Question::class)->create([
            'form_id' => $form->id,
            'type' => 'upload'
        ]);

        $answer = factory(Answer::class)->create([
            'form_id' => $form->id,
            'circle_id' => $this->circle->id
        ]);

        Auth::login($this->user);

        $old_file = UploadedFile::fake()->create('file.jpeg', 0, 'image/jpeg')->store('answer_details');
        $this->answerDetailsService->updateAnswerDetails($form, $answer, [$file_upload->id => $old_file], true);

        $new_file = UploadedFile::fake()->create('update.png', 0, 'image/png')->store('answer_details');
        $this->answerDetailsService->updateAnswerDetails($form, $answer, [$file_upload->id => $new_file], true);

        // 新しいファイルはもちろん、過去のリビジョンから参照される旧ファイルも削除されない
        Storage::disk('local')->assertExists($new_file);
        Storage::disk('local')->assertExists($old_file);
    }

    /**
     * 行が無くても DELETE はインデックスの隙間にロックをかけ、同時に新しい回答を保存した
     * 他のトランザクションとデッドロックする。作成したばかりの回答では削除しないことを確認する
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function updateAnswerDetails_作成したばかりの回答では明細を削除しない()
    {
        $form = factory(Form::class)->create();
        $text = factory(Question::class)->create(['form_id' => $form->id, 'type' => 'text']);
        $checkbox = factory(Question::class)->create([
            'form_id' => $form->id,
            'type' => 'checkbox',
            'options' => "A\nB",
        ]);
        $answer = factory(Answer::class)->create(['form_id' => $form->id, 'circle_id' => $this->circle->id]);
        Auth::login($this->user);

        $deletes = 0;
        DB::listen(function ($query) use (&$deletes) {
            if (str_starts_with(strtolower($query->sql), 'delete from `answer_details`')) {
                $deletes++;
            }
        });

        $this->answerDetailsService->updateAnswerDetails($form, $answer, [
            $text->id => '1回目',
            $checkbox->id => ['A', 'B'],
        ], isNewAnswer: true);
        $this->assertSame(0, $deletes);

        // 既存の回答は、これまでどおり明細を入れ替える（チェックボックスの複数行も残さない）
        $this->answerDetailsService->updateAnswerDetails($form, $answer, [
            $text->id => '2回目',
            $checkbox->id => ['B'],
        ]);
        $this->assertSame(1, $deletes);

        $this->assertSame(
            ['2回目', 'B'],
            AnswerDetail::where('answer_id', $answer->id)->orderBy('question_id')->pluck('answer')->all()
        );
    }
}
