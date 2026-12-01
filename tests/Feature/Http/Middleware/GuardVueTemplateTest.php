<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Middleware;

use App\Eloquents\Answer;
use App\Eloquents\AnswerDetail;
use App\Eloquents\Circle;
use App\Eloquents\Form;
use App\Eloquents\Permission;
use App\Eloquents\Question;
use App\Eloquents\Tag;
use App\Eloquents\Thread;
use App\Eloquents\ThreadEntry;
use App\Eloquents\User;
use App\Http\Middleware\GuardVueTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class GuardVueTemplateTest extends TestCase
{
    use RefreshDatabase;

    private const ZWSP = "\u{200B}";

    private User $staff;

    public function setUp(): void
    {
        parent::setUp();

        $this->staff = factory(User::class)->states('staff')->create();
    }

    private function asStaff(array $permissions)
    {
        foreach ($permissions as $permission) {
            Permission::create(['name' => $permission]);
        }
        $this->staff->syncPermissions($permissions);

        return $this->actingAs($this->staff)->withSession(['staff_authorized' => true]);
    }

    #[Test]
    public function webグループの先頭で保護し専用のディレクトリにビューをコンパイルする()
    {
        $this->assertSame(GuardVueTemplate::class, app('router')->getMiddlewareGroups()['web'][0]);
        $this->assertSame('vue-guard', basename((string) config('view.compiled')));
    }

    #[Test]
    public function 参加者のお問い合わせ本文はスタッフ画面でVueの式として扱われない()
    {
        $leader = factory(User::class)->create();
        $circle = factory(Circle::class)->create();
        $leader->circles()->attach($circle->id, ['is_leader' => true]);

        $this->actingAs($leader)->selectCircle($circle)->post(route('contacts.post'), [
            'circle_id' => $circle->id,
            'contact_body' => '{{ 7*7 }}',
            'category' => '0',
        ])->assertSessionHasNoErrors();

        $thread = Thread::firstOrFail();
        $html = $this->asStaff(['staff.threads.read'])
            ->get(route('staff.threads.show', ['thread' => $thread]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('{{ 7*7 }}', $html);
        $this->assertStringContainsString('{' . self::ZWSP . '{ 7*7 }}', $html);
    }

    #[Test]
    public function ページタイトルに入る企画名は無害化し入力欄やタグ候補の属性値は変えない()
    {
        $circle = factory(Circle::class)->create(['name' => '{{ 1+1 }}']);
        factory(Tag::class)->create(['name' => 'Tag{{A']);

        $html = $this->asStaff(['staff.circles.edit'])
            ->get(route('staff.circles.edit', ['circle' => $circle]))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression('/<title>[^<]*\{' . self::ZWSP . '\{ 1\+1 \}\}/s', $html);
        $this->assertStringContainsString('value="{{ 1+1 }}"', $html);
        $this->assertStringContainsString('&quot;Tag{{A&quot;', $html);
        $this->assertStringNotContainsString('Tag{' . self::ZWSP . '{A', $html);
    }

    #[Test]
    public function Bladeに書かれたVueの式はそのまま動く()
    {
        $html = $this->asStaff(['staff.tags.read'])
            ->get(route('staff.tags.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('{{ row[keyName] }}', $html);
    }

    #[Test]
    public function JSONの応答は変更しない()
    {
        factory(Circle::class)->create(['name' => '{{ 1+1 }}']);

        $json = $this->asStaff(['staff.circles.read'])
            ->get(route('staff.circles.api'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('{{ 1+1 }}', json_decode($json, true)['paginator']['data'][0]['name']);
    }

    #[Test]
    public function 画面から送り返された値は無害化する前の文字列に戻して保存する()
    {
        $leader = factory(User::class)->create();
        $circle = factory(Circle::class)->create();
        $leader->circles()->attach($circle->id, ['is_leader' => true]);

        $this->actingAs($leader)->selectCircle($circle)->post(route('contacts.post'), [
            'circle_id' => $circle->id,
            'contact_body' => '{' . self::ZWSP . '{ a }}',
            'category' => '0',
        ])->assertSessionHasNoErrors();

        $this->assertSame('{{ a }}', ThreadEntry::where('kind', ThreadEntry::KIND_MESSAGE)->value('body'));
    }

    #[Test]
    public function 回答の編集画面では入力欄と選択肢に渡す値を変えない()
    {
        $leader = factory(User::class)->create();
        $circle = factory(Circle::class)->create();
        $leader->circles()->attach($circle->id, ['is_leader' => true]);
        $form = factory(Form::class)->create([
            'open_at' => now()->subDay(),
            'close_at' => now()->addDay(),
        ]);
        $text = factory(Question::class)->create(['form_id' => $form->id, 'type' => 'text']);
        $radio = factory(Question::class)->create([
            'form_id' => $form->id,
            'type' => 'radio',
            'options' => "A{{B\nC",
        ]);
        $answer = factory(Answer::class)->create(['form_id' => $form->id, 'circle_id' => $circle->id]);
        AnswerDetail::insert([
            ['answer_id' => $answer->id, 'question_id' => $text->id, 'answer' => 'X{{Y'],
            ['answer_id' => $answer->id, 'question_id' => $radio->id, 'answer' => 'A{{B'],
        ]);

        $html = $this->actingAs($leader)
            ->get(route('forms.answers.edit', ['form' => $form, 'answer' => $answer]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('v-bind:value="&quot;X{{Y&quot;"', $html);
        $this->assertStringContainsString('v-bind:value="&quot;A{{B&quot;"', $html);
        $this->assertStringContainsString('v-bind:options="[&quot;A{{B&quot;,&quot;C&quot;]"', $html);
        $this->assertStringNotContainsString('X{' . self::ZWSP . '{Y', $html);
    }
}
