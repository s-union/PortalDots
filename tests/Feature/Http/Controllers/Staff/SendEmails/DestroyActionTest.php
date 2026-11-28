<?php

namespace Tests\Feature\Http\Controllers\Staff\SendEmails;

use App\Eloquents\Email;
use App\Eloquents\Permission;
use App\Eloquents\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DestroyActionTest extends TestCase
{
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\Test]
    public function 未送信のメールだけを取り消し送信済みの記録は残す()
    {
        $staff = factory(User::class)->states('staff')->create();
        Permission::create(['name' => 'staff.pages.send_emails']);
        $staff->syncPermissions(['staff.pages.send_emails']);

        $sent = factory(Email::class)->create(['sent_at' => now()]);
        $pending = factory(Email::class)->create();

        $response = $this->actingAs($staff)
            ->withSession(['staff_authorized' => true])
            ->delete(route('staff.send_emails'));

        $response->assertRedirect(route('staff.send_emails'));
        $this->assertDatabaseHas('emails', ['id' => $sent->id]);
        $this->assertDatabaseMissing('emails', ['id' => $pending->id]);
    }
}
