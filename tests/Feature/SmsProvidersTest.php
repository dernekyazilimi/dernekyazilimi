<?php

namespace Tests\Feature;

use App\Contracts\Messaging\SmsSender;
use BahriCanli\Corvass\Http\Responses\CorvassHttpResponse;
use BahriCanli\JetSms\Http\Responses\JetSmsHttpResponse;
use RuntimeException;
use Tests\TestCase;
use UnexpectedValueException;

class SmsProvidersTest extends TestCase
{
    public function test_unknown_sms_driver_is_rejected(): void
    {
        config(['messaging.sms' => 'carrier-pigeon']);

        $this->expectException(UnexpectedValueException::class);

        app(SmsSender::class);
    }

    public function test_corvass_driver_sends_through_corvass(): void
    {
        config(['messaging.sms' => 'corvass']);
        // Bind the "corvass-sms" container key directly: the package's own
        // deferred service provider only loads (and overwrites any client
        // binding) the first time it is resolved, so this must replace the
        // facade's whole target rather than the underlying HTTP client.
        $this->app->instance('corvass-sms', new class
        {
            public function sendShortMessage($shortMessage)
            {
                return new CorvassHttpResponse("0");
            }
        });

        app(SmsSender::class)->send('905551112233', 'Test');

        $this->addToAssertionCount(1);
    }

    public function test_corvass_failure_is_reported(): void
    {
        config(['messaging.sms' => 'corvass']);
        $this->app->instance('corvass-sms', new class
        {
            public function sendShortMessage($shortMessage)
            {
                return new CorvassHttpResponse("1");
            }
        });

        $this->expectException(RuntimeException::class);

        app(SmsSender::class)->send('905551112233', 'Test');
    }

    public function test_jetsms_driver_sends_through_jetsms(): void
    {
        config(['messaging.sms' => 'jetsms']);
        $this->app->instance('jet-sms', new class
        {
            public function sendShortMessage($shortMessage)
            {
                return new JetSmsHttpResponse("status=0\n");
            }
        });

        app(SmsSender::class)->send('905551112233', 'Test');

        $this->addToAssertionCount(1);
    }

    public function test_jetsms_failure_is_reported(): void
    {
        config(['messaging.sms' => 'jetsms']);
        $this->app->instance('jet-sms', new class
        {
            public function sendShortMessage($shortMessage)
            {
                return new JetSmsHttpResponse("status=-1\n");
            }
        });

        $this->expectException(RuntimeException::class);

        app(SmsSender::class)->send('905551112233', 'Test');
    }
}
