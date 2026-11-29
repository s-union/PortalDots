<?php

namespace Tests\Feature\Http\Controllers\Circles;

use App\Eloquents\Circle;
use App\Eloquents\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

class StoreActionTest extends BaseTestCase
{
    use RefreshDatabase;

    private $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->user = factory(User::class)->create();

        // 受付期間内
        Carbon::setTestNowAndTimezone(new CarbonImmutable('2020-02-16 02:25:15'));
        CarbonImmutable::setTestNowAndTimezone(new CarbonImmutable('2020-02-16 02:25:15'));
    }

    private function postCircle(): \Illuminate\Testing\TestResponse
    {
        return $this
            ->actingAs($this->user)
            ->post(route('circles.store'), [
                'participation_type' => $this->participationType->id,
                'name' => '新しい企画',
                'name_yomi' => 'あたらしいきかく',
                'group_name' => '送信された団体',
                'group_name_yomi' => 'そうしんされただんたい',
            ]);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 最初の企画は送信された団体名で登録される()
    {
        $response = $this->postCircle();

        $circle = Circle::where('name', '新しい企画')->firstOrFail();
        $this->assertSame('送信された団体', $circle->group_name);
        $this->assertTrue((bool) $circle->can_change_group_name);
        $response->assertRedirect(route('circles.users.index', ['circle' => $circle]));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function ２つ目以降の企画は最初の企画の団体名とメンバーを引き継ぐ()
    {
        $prevCircle = factory(Circle::class)->create();
        $this->user->circles()->attach($prevCircle->id, ['is_leader' => true]);
        $member = factory(User::class)->create();
        $member->circles()->attach($prevCircle->id, ['is_leader' => false]);

        $response = $this->postCircle();

        $circle = Circle::where('name', '新しい企画')->firstOrFail();
        $this->assertSame($prevCircle->group_name, $circle->group_name);
        $this->assertSame($prevCircle->group_name_yomi, $circle->group_name_yomi);
        $this->assertFalse((bool) $circle->can_change_group_name);

        $this->assertSame(2, $circle->users()->count());
        $this->assertTrue($circle->users()->where('users.id', $member->id)->wherePivot('is_leader', false)->exists());
        $this->assertTrue(
            $circle->users()->where('users.id', $this->user->id)->wherePivot('is_leader', true)->exists()
        );

        $response->assertRedirect(route('circles.confirm', ['circle' => $circle]));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function メンバーとして所属しているだけの企画の団体名とメンバーは引き継がない()
    {
        $otherLeader = factory(User::class)->create();
        $otherCircle = factory(Circle::class)->create();
        $otherLeader->circles()->attach($otherCircle->id, ['is_leader' => true]);
        $this->user->circles()->attach($otherCircle->id, ['is_leader' => false]);

        $response = $this->postCircle();

        $circle = Circle::where('name', '新しい企画')->firstOrFail();
        $this->assertSame('送信された団体', $circle->group_name);
        $this->assertTrue((bool) $circle->can_change_group_name);
        $this->assertSame(1, $circle->users()->count());
        $response->assertRedirect(route('circles.users.index', ['circle' => $circle]));
    }
}
