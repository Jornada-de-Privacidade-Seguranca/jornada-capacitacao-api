<?php

use App\Mail\UserInvitationMail;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Mail;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$apiUrl = rtrim((string) getenv('MAILPIT_API_URL'), '/');
if ($apiUrl === '' || config('mail.default') !== 'smtp' || config('mail.mailers.smtp.transport') !== 'smtp') {
    throw new RuntimeException('Configure SMTP and MAILPIT_API_URL before running the smoke test.');
}

$recipient = 'smtp-smoke-'.bin2hex(random_bytes(8)).'@example.invalid';
$invitationUrl = 'https://example.invalid/definir-senha-inicial/smoke-test';
Mail::to($recipient)->send(new UserInvitationMail($recipient, $invitationUrl, 60));

$context = stream_context_create(['http' => ['timeout' => 3]]);
$fetch = static function (string $url) use ($context): array {
    $response = file_get_contents($url, false, $context);
    if ($response === false) {
        throw new RuntimeException('Could not read the Mailpit API.');
    }

    return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
};

$searchUrl = $apiUrl.'/api/v1/search?'.http_build_query(['query' => 'to:'.$recipient]);
for ($attempt = 0; $attempt < 20; $attempt++) {
    $messages = $fetch($searchUrl)['messages'] ?? [];
    if ($messages !== []) {
        $message = $fetch($apiUrl.'/api/v1/message/'.rawurlencode($messages[0]['ID']));
        if (($message['Subject'] ?? '') !== 'Defina sua senha inicial'
            || ! str_contains((string) ($message['HTML'] ?? ''), $invitationUrl)) {
            throw new RuntimeException('The received invitation has unexpected content.');
        }

        fwrite(STDOUT, "SMTP invitation delivery verified in Mailpit.\n");
        exit(0);
    }

    usleep(500000);
}

throw new RuntimeException('Mailpit did not receive the invitation.');
