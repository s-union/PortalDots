<?php

declare(strict_types=1);

namespace Tests\Feature\Services\Forms;

use App\Eloquents\Form;
use App\Eloquents\Question;
use App\Services\Forms\ValidationRulesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ValidationRulesServiceTest extends TestCase
{
    use RefreshDatabase;

    public static function singleChoiceTypes(): array
    {
        return [
            'radio' => ['radio'],
            'select' => ['select'],
        ];
    }

    #[Test]
    #[DataProvider('singleChoiceTypes')]
    public function 単一選択の設問では選択肢にない値を受け付けない(string $type): void
    {
        [$form, $question] = $this->makeQuestion($type);

        $this->assertTrue($this->validate($form, [$question->id => '選択肢にない値'])->fails());
    }

    #[Test]
    #[DataProvider('singleChoiceTypes')]
    public function 単一選択の設問では配列の回答を受け付けない(string $type): void
    {
        [$form, $question] = $this->makeQuestion($type);

        $this->assertTrue($this->validate($form, [$question->id => ['選択肢A']])->fails());
    }

    #[Test]
    #[DataProvider('singleChoiceTypes')]
    public function 単一選択の設問では選択肢の値を受け付ける(string $type): void
    {
        [$form, $question] = $this->makeQuestion($type);

        $validator = $this->validate($form, [$question->id => '選択肢B']);

        $this->assertFalse($validator->fails(), json_encode($validator->errors()->toArray()));
    }

    #[Test]
    public function チェックボックスの設問では選択肢にない値を受け付けない(): void
    {
        [$form, $question] = $this->makeQuestion('checkbox');

        $this->assertTrue($this->validate($form, [$question->id => ['選択肢A', '選択肢にない値']])->fails());

        $validator = $this->validate($form, [$question->id => ['選択肢A', '選択肢B']]);
        $this->assertFalse($validator->fails(), json_encode($validator->errors()->toArray()));
    }

    private function makeQuestion(string $type): array
    {
        $form = factory(Form::class)->create();
        $question = factory(Question::class)->create([
            'form_id' => $form->id,
            'type' => $type,
            'is_required' => true,
            'number_min' => null,
            'number_max' => null,
            'options' => "選択肢A\n選択肢B\n選択肢C",
        ]);

        return [$form->fresh(), $question];
    }

    private function validate(Form $form, array $answers): \Illuminate\Validation\Validator
    {
        $request = Request::create('/', 'POST', ['answers' => $answers]);
        $rules = app(ValidationRulesService::class)->getRulesFromForm($form, $request);

        return Validator::make(['answers' => $answers], $rules);
    }
}
