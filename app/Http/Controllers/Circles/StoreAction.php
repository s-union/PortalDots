<?php

namespace App\Http\Controllers\Circles;

use App\Http\Controllers\Controller;
use App\Http\Requests\Circles\CircleRequest;
use App\Services\Circles\CirclesService;
use App\Services\Forms\AnswersService;
use App\Eloquents\ParticipationType;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class StoreAction extends Controller
{
    /**
     * @var CirclesService
     */
    private $circlesService;

    /**
     * @var AnswersService
     */
    private $answersService;

    public function __construct(CirclesService $circlesService, AnswersService $answersService)
    {
        $this->circlesService = $circlesService;
        $this->answersService = $answersService;
    }

    public function __invoke(CircleRequest $request)
    {
        activity()->disableLogging();

        $participationType = ParticipationType::findOrFail($request->participation_type);

        $this->authorize('circle.create', $participationType);

        // 団体名・メンバーの引き継ぎ元。CreateAction と同じく、企画責任者として最初に登録した企画
        $prev_circle = Auth::user()->firstLeadingCircle();

        try {
            $result = DB::transaction(function () use ($request, $participationType, $prev_circle) {
                $circle = $this->circlesService->create(
                    participationType: $participationType,
                    leader: Auth::user(),
                    name: $request->name,
                    name_yomi: $request->name_yomi,
                    // 団体名の入力欄は readonly なだけなので、送信された値ではなく引き継ぎ元の団体名を使う
                    group_name: $prev_circle->group_name ?? $request->group_name,
                    group_name_yomi: $prev_circle->group_name_yomi ?? $request->group_name_yomi,
                    can_change_group_name: empty($prev_circle)
                );

                $this->answersService->createAnswer(
                    $participationType->form,
                    $circle,
                    $request
                );

                // 2つ目以降の企画は、最初の企画のメンバーを引き継ぎ、メンバー招待を飛ばして確認画面へ進む
                if (!empty($prev_circle)) {
                    foreach ($prev_circle->users as $user) {
                        if (!$user->pivot->is_leader) {
                            $circle->users()->save($user, ['is_leader' => false]);
                        }
                    }
                    return redirect()
                        ->route('circles.confirm', ['circle' => $circle]);
                }

                return redirect()
                    ->route('circles.users.index', ['circle' => $circle]);
            });
        } catch (Throwable $e) {
            $this->answersService->discardPendingUploads();
            throw $e;
        }

        activity()->enableLogging();

        return $result;
    }
}
