ECG Training Centre: {{ $quizTitle }}

Hello {{ $name }},

You have been invited to take this quiz{{ $jobRole ? ' for the '.$jobRole.' role' : '' }}.

Opens:        {{ $opens }}
Closes:       {{ $closes }}
Time allowed: {{ $duration }}, from when you start

Your access code: {{ $code }}

To start, go to {{ $link }} and enter your email ({{ $email }}) and the access code above.
@if ($instructions)

Instructions:
{{ $instructions }}
@endif

The code only works while the quiz is open, and only for you. Keep it private. If you get more than one of these emails, use the code in the latest one.
