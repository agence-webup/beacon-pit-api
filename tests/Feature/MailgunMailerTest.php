<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Bridge\Mailgun\Transport\MailgunHttpTransport;
use Tests\TestCase;

class MailgunMailerTest extends TestCase
{
    private const Domain = 'mg.example.test';

    #[Test]
    public function the_mailgun_mailer_sends_through_the_api_of_the_eu_region_by_default(): void
    {
        config(['services.mailgun.domain' => self::Domain, 'services.mailgun.secret' => 'key-test']);

        $transport = Mail::mailer('mailgun')->getSymfonyTransport();

        $this->assertInstanceOf(MailgunHttpTransport::class, $transport);
        $this->assertSame('mailgun+https://api.eu.mailgun.net?domain='.self::Domain, (string) $transport);
    }

    #[Test]
    public function the_endpoint_can_point_to_the_us_region(): void
    {
        config([
            'services.mailgun.domain' => self::Domain,
            'services.mailgun.secret' => 'key-test',
            'services.mailgun.endpoint' => 'api.mailgun.net',
        ]);

        $this->assertSame(
            'mailgun+https://api.mailgun.net?domain='.self::Domain,
            (string) Mail::mailer('mailgun')->getSymfonyTransport(),
        );
    }
}
