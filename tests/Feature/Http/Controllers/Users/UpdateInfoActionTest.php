<?php

namespace Tests\Feature\Http\Controllers\Users;

use App\Eloquents\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateInfoActionTest extends TestCase
{
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\Test]
    public function student_idとunivemailが無効な場合それらを入力しなくても保存できる()
    {
        config([
            'portal.auth.student_id' => false,
            'portal.auth.univemail' => false,
        ]);

        /** @var User */
        $user = factory(User::class)->create([
            'student_id' => null,
            'univemail_local_part' => '',
            'univemail_domain_part' => '',
        ]);

        $response = $this->actingAs($user)->patch(route('user.update'), [
            'name_family' => '変更',
            'name_given' => '太郎',
            'name_family_yomi' => 'ヘンコウ',
            'name_given_yomi' => 'タロウ',
            'email' => $user->email,
            'tel' => '000-0000-0000',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('user.edit'));
        $response->assertSessionDoesntHaveErrors();

        $user->refresh();
        $this->assertNull($user->student_id);
        $this->assertEquals('変更 太郎', $user->name);
        $this->assertEquals('000-0000-0000', $user->tel);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 氏名を分割入力してユーザー情報を更新できる()
    {
        config([
            'portal.univemail_local_part' => 'student_id',
            'portal.univemail_domain_part' => ['example.ac.jp'],
            'portal.student_id_name' => 'student ID',
            'portal.univemail_name' => 'univemail',
        ]);

        /** @var User */
        $user = factory(User::class)->create([
            'student_id' => 'ABC00001',
            'univemail_local_part' => 'ABC00001',
            'univemail_domain_part' => 'example.ac.jp',
        ]);

        $response = $this->actingAs($user)
            ->from(route('user.edit'))
            ->patch(route('user.update'), [
                'student_id' => $user->student_id,
                'name_family' => '佐藤',
                'name_given' => '花子',
                'name_family_yomi' => 'さとう',
                'name_given_yomi' => 'はなこ',
                'email' => $user->email,
                'univemail_local_part' => $user->univemail_local_part,
                'univemail_domain_part' => $user->univemail_domain_part,
                'tel' => '09000000000',
                'password' => 'password',
            ]);

        $response->assertRedirect(route('user.edit'));
        $response->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('佐藤 花子', $user->name);
        $this->assertSame('さとう はなこ', $user->name_yomi);
        $this->assertSame('09000000000', $user->tel);
    }
}
