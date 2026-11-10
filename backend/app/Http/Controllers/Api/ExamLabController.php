<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Directorate;
use App\Models\Quiz;
use App\Models\QuizInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The invigilator's Exam lab: how many quizzes are open, coming up and
 * finished today (the sidebar), and anyone blocked by wrong codes in an open
 * quiz (the alert at the top). The lists themselves come from the quiz index
 * with ?status=open|scheduled|closed_today.
 */
class ExamLabController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        abort_unless($request->user()->isInvigilator(), 403, 'The exam lab is for invigilators.');

        $now = now();
        $open = fn () => Quiz::query()->where('opens_at', '<=', $now)->where('closes_at', '>=', $now);

        $blocked = QuizInvitation::query()
            ->whereIn('quiz_id', $open()->select('id'))
            ->where('blocked_until', '>', $now)
            ->with(['candidate:id,name', 'quiz:id,title'])
            ->orderBy('quiz_id')
            ->get()
            ->map(fn (QuizInvitation $invitation) => [
                'invitation_id' => $invitation->id,
                'quiz_id' => $invitation->quiz_id,
                'quiz_title' => $invitation->quiz->title,
                'name' => $invitation->candidate->name,
            ]);

        return $this->success([
            'counts' => [
                'open' => $open()->count(),
                'scheduled' => Quiz::query()->where('opens_at', '>', $now)->count(),
                'closed_today' => Quiz::query()->where('closes_at', '<', $now)->where('closes_at', '>=', $now->copy()->startOfDay())->count(),
                'closed' => Quiz::query()->where('closes_at', '<', $now)->count(),
                'all' => Quiz::query()->count(),
            ],
            'blocked' => $blocked,
            'directorates' => Directorate::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
