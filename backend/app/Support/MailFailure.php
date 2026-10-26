<?php

namespace App\Support;

use Throwable;

/**
 * Turns a mail server error into a short reason a moderator can act on.
 * The raw error is logged separately for whoever looks after the server.
 */
class MailFailure
{
    public static function explain(Throwable $e): string
    {
        $raw = strtolower($e->getMessage());

        return match (true) {
            str_contains($raw, 'sandbox') || str_contains($raw, 'authorized recipients') => 'Mailgun\'s test (sandbox) domain only sends to approved addresses. Add this address in Mailgun, or set up ECG\'s own mail domain.',
            str_contains($raw, '535') || str_contains($raw, 'authentication') || str_contains($raw, 'username and password') => 'The mail server refused the login. Check the mail settings (MAIL_USERNAME and MAIL_PASSWORD).',
            str_contains($raw, 'connection') || str_contains($raw, 'timed out') || str_contains($raw, 'could not be established') || str_contains($raw, 'getaddrinfo') => 'Couldn\'t reach the mail server. Check the internet connection and the mail settings, then resend.',
            str_contains($raw, '550') || str_contains($raw, 'mailbox') || str_contains($raw, 'does not exist') || str_contains($raw, 'invalid recipient') => 'The email address was refused. Check it is spelled correctly.',
            str_contains($raw, '421') || str_contains($raw, '451') || str_contains($raw, 'try again later') || str_contains($raw, 'rate limit') || str_contains($raw, 'too many') => 'The mail server is busy or limiting sending. Resend in a few minutes.',
            default => 'The email couldn\'t be sent. Resend, and if it keeps failing, ask IT to check the mail settings.',
        };
    }
}
