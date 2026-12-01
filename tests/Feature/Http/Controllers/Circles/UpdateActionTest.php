<?php

namespace Tests\Feature\Http\Controllers\Circles;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Http\Controllers\Circles\BaseTestCase;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use App\Eloquents\User;
use App\Eloquents\Circle;
use App\Eloquents\Answer;
use App\Eloquents\AnswerDetail;
use App\Eloquents\Form;
use App\Eloquents\ParticipationType;
use App\Eloquents\Question;

class UpdateActionTest extends BaseTestCase
{
    use RefreshDatabase;

    private $user;
    private $circle;
    private $answer;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = factory(User::class)->create();
        $this->circle = factory(Circle::class)->states('notSubmitted')->create([
            'participation_type_id' => $this->participationType->id
        ]);
        $this->answer = factory(Answer::class)->create([
            'form_id' => $this->participationForm->id,
            'circle_id' => $this->circle->id,
        ]);

        $this->user->circles()->attach($this->circle->id, ['is_leader' => true]);

        // 受付期間内
        Carbon::setTestNowAndTimezone(new CarbonImmutable('2020-02-16 02:25:15'));
        CarbonImmutable::setTestNowAndTimezone(new CarbonImmutable('2020-02-16 02:25:15'));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 責任者は企画の情報を更新できる()
    {
        $this->assertDatabaseHas('circles', [
            'name' => $this->circle->name,
            'name_yomi' => $this->circle->name_yomi,
        ]);

        $data = [
            'name' => '新しい名前の企画',
            'name_yomi' => 'あたらしいなまえのきかく',
            'group_name' => '新しい団体の名前',
            'group_name_yomi' => 'あたらしいだんたいのなまえ',
        ];

        $response = $this
            ->actingAs($this->user)
            ->patch(
                route('circles.update', [
                    'circle' => $this->circle,
                ]),
                array_merge(
                    ['participation_type' => $this->participationType->id],
                    $data
                )
            );

        $this->assertDatabaseHas('circles', $data);

        $response->assertStatus(302);
        $response->assertRedirect(route('circles.users.index', ['circle' => $this->circle]));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 副責任者は企画の情報を更新できない()
    {
        $member = factory(User::class)->create();
        $member->circles()->attach($this->circle->id, ['is_leader' => false]);

        $data = [
            'name' => '変更されない名前の企画',
            'name_yomi' => 'へんこうされないなまえのきかく',
            'group_name' => '変更されない団体の名前',
            'group_name_yomi' => 'へんこうされないだんたいのなまえ',
        ];

        $response = $this
            ->actingAs($member)
            ->patch(
                route('circles.update', [
                    'circle' => $this->circle,
                ]),
                array_merge(
                    ['participation_type' => $this->participationType->id],
                    $data
                )
            );

        $this->assertDatabaseMissing('circles', $data);

        $response->assertStatus(403);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 部外者は企画の情報を更新できない()
    {
        $anotherUser = factory(User::class)->create();

        $data = [
            'name' => '新しい名前の企画',
            'name_yomi' => 'あたらしいなまえのきかく',
            'group_name' => '新しい団体の名前',
            'group_name_yomi' => 'あたらしいだんたいのなまえ',
        ];

        $response = $this
            ->actingAs($anotherUser)
            ->patch(
                route('circles.update', [
                    'circle' => $this->circle,
                ]),
                array_merge(
                    ['participation_type' => $this->participationType->id],
                    $data
                )
            );

        $this->assertDatabaseMissing('circles', $data);

        $response->assertStatus(403);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 提出済みの企画の情報は更新できない()
    {
        $this->circle->submitted_at = now();
        $this->circle->save();

        $data = [
            'name' => '新しい名前の企画',
            'name_yomi' => 'あたらしいなまえのきかく',
            'group_name' => '新しい団体の名前',
            'group_name_yomi' => 'あたらしいだんたいのなまえ',
        ];

        $response = $this
            ->actingAs($this->user)
            ->patch(
                route('circles.update', [
                    'circle' => $this->circle,
                ]),
                array_merge(
                    ['participation_type' => $this->participationType->id],
                    $data
                )
            );

        $this->assertDatabaseMissing('circles', $data);

        $response->assertStatus(403);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 団体名を変更できない企画では送信された団体名を使わない()
    {
        $this->circle->can_change_group_name = false;
        $this->circle->save();

        $response = $this
            ->actingAs($this->user)
            ->patch(
                route('circles.update', [
                    'circle' => $this->circle,
                ]),
                [
                    'participation_type' => $this->participationType->id,
                    'name' => '新しい名前の企画',
                    'name_yomi' => 'あたらしいなまえのきかく',
                    'group_name' => '勝手に変えた団体の名前',
                    'group_name_yomi' => 'かってにかえただんたいのなまえ',
                ]
            );

        $this->assertDatabaseHas('circles', [
            'id' => $this->circle->id,
            'name' => '新しい名前の企画',
            'group_name' => $this->circle->group_name,
            'group_name_yomi' => $this->circle->group_name_yomi,
        ]);

        $response->assertRedirect(route('circles.confirm', ['circle' => $this->circle]));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 別の参加種別を送っても企画の参加登録フォームで検証する()
    {
        $required = factory(Question::class)->create([
            'form_id' => $this->participationForm->id,
            'type' => 'radio',
            'is_required' => true,
            'options' => "A\nB",
            'number_min' => null,
            'number_max' => null,
        ]);
        // 設問のない別の参加種別
        $otherType = ParticipationType::factory()->create([
            'form_id' => factory(Form::class)->create()->id,
        ]);

        $response = $this
            ->actingAs($this->user)
            ->patch(route('circles.update', ['circle' => $this->circle]), [
                'participation_type' => $otherType->id,
                'name' => '新しい名前の企画',
                'name_yomi' => 'あたらしいなまえのきかく',
                'group_name' => $this->circle->group_name,
                'group_name_yomi' => $this->circle->group_name_yomi,
                'answers' => [$required->id => '選択肢にない値'],
            ]);

        // 送信された参加種別は使わず、企画の参加登録フォームの設問で検証する
        $response->assertSessionHasErrors(['answers.' . $required->id]);
        $response->assertSessionDoesntHaveErrors(['participation_type']);
        $this->assertSame(
            0,
            AnswerDetail::where('answer_id', $this->answer->id)->where('question_id', $required->id)->count()
        );
        $this->assertNotSame('新しい名前の企画', $this->circle->fresh()->name);
    }
}
