<?php

namespace App\Mail;

use App\Models\QuizInvitation;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The email that gives a candidate their quiz access code. Sent directly
 * from SendQuizAccessCode (already on the queue), never queued itself.
 */
class QuizAccessCodeMail extends Mailable
{
    public function __construct(
        public QuizInvitation $invitation,
        public string $code,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your access code for {$this->invitation->quiz->title}");
    }

    public function content(): Content
    {
        $quiz = $this->invitation->quiz;
        $hours = intdiv($quiz->duration_minutes, 60);
        $minutes = $quiz->duration_minutes % 60;

        return new Content(
            view: 'mail.quiz-access-code',
            text: 'mail.quiz-access-code-text',
            with: [
                'name' => $this->invitation->candidate->name,
                'email' => $this->invitation->candidate->email,
                'code' => $this->code,
                'quizTitle' => $quiz->title,
                'jobRole' => $quiz->jobRole?->name,
                'opens' => $quiz->opens_at->format('l j F Y, H:i'),
                'closes' => $quiz->closes_at->isSameDay($quiz->opens_at)
                    ? $quiz->closes_at->format('H:i')
                    : $quiz->closes_at->format('l j F Y, H:i'),
                'duration' => trim(($hours ? $hours . ' ' . ($hours === 1 ? 'hour' : 'hours') : '')
                    . ($minutes ? ' ' . $minutes . ' ' . ($minutes === 1 ? 'minute' : 'minutes') : '')),
                'instructions' => $quiz->instructions,
                'link' => config('app.frontend_url') . '/quiz',
            ],
        );
    }
}
