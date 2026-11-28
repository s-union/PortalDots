<?php

namespace Tests\Feature\Http\Controllers\Auth;

use App\Eloquents\User;
use App\Mail\Auth\EmailVerificationMailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegisterControllerTest extends TestCase
{
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\Test]
    public function デフォルトではユーザー登録フォームが表示される()
    {
        $response = $this->get(route('register'));

        $response->assertStatus(200);
        $response->assertViewIs('users.register');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function デフォルトではログイン画面にユーザー登録への導線がある()
    {
        $response = $this->get(route('login'));

        $response->assertSee(route('register'), false);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function registration_enabledがfalseの場合ユーザー登録ルートは404になる()
    {
        config(['portal.registration.enabled' => false]);

        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function registration_enabledがfalseの場合ログイン画面にユーザー登録への導線がない()
    {
        config(['portal.registration.enabled' => false]);

        $response = $this->get(route('login'));

        $response->assertDontSee('新規ユーザー登録');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function 氏名を分割入力してユーザー登録できる()
    {
        config([
            'portal.univemail_local_part' => 'student_id',
            'portal.univemail_domain_part' => ['example.ac.jp'],
            'portal.student_id_name' => 'student ID',
            'portal.univemail_name' => 'univemail',
        ]);
        Mail::fake();

        $response = $this->post(route('register'), [
            'student_id' => 'abc12345',
            'name_family' => '山田',
            'name_given' => '太郎',
            'name_family_yomi' => 'やまだ',
            'name_given_yomi' => 'たろう',
            'email' => 'contact@example.com',
            'univemail_local_part' => 'abc12345',
            'univemail_domain_part' => 'example.ac.jp',
            'tel' => '09012345678',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect(route('verification.notice'));

        /** @var User $user */
        $user = User::query()->where('student_id', 'ABC12345')->firstOrFail();

        $this->assertSame('山田 太郎', $user->name);
        $this->assertSame('やまだ たろう', $user->name_yomi);
        $this->assertAuthenticatedAs($user);

        Mail::assertSent(EmailVerificationMailable::class, 2);
    }
}
