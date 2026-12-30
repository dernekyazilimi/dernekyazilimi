<?php

namespace App\Support\Messaging;

use App\Contracts\Messaging\SmsSender;
use BahriCanli\JetSms\ShortMessage;
use NotificationChannels\JetSms\JetSms;
use RuntimeException;

class JetSmsSmsSender implements SmsSender
{
    public function send(string $phone, string $text): void
    {
        $response = JetSms::sendShortMessage(new ShortMessage($phone, $text));

        if (! $response->isSuccessful()) {
            throw new RuntimeException('JetSms SMS gönderilemedi ('.$response->statusCode().'): '.$response->status());
        }
    }
}
