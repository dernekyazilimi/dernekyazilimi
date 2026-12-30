<?php

namespace App\Support\Messaging;

use App\Contracts\Messaging\SmsSender;
use BahriCanli\Corvass\ShortMessage;
use NotificationChannels\Corvass\Corvass;
use RuntimeException;

class CorvassSmsSender implements SmsSender
{
    public function send(string $phone, string $text): void
    {
        $response = Corvass::sendShortMessage(new ShortMessage($phone, $text));

        if (! $response->isSuccessful()) {
            throw new RuntimeException('Corvass SMS gönderilemedi ('.$response->statusCode().'): '.$response->status());
        }
    }
}
