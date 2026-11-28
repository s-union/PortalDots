<?php

namespace App\Http\Controllers\Staff\SendEmails;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Eloquents\Email;

class DestroyAction extends Controller
{
    public function __invoke()
    {
        // 送信済みの記録は残し、未送信のものだけ取り消す
        Email::whereNull('sent_at')->delete();

        return redirect()
            ->route('staff.send_emails')
            ->with('topAlert.title', '一斉メール送信をキャンセルしました');
    }
}
