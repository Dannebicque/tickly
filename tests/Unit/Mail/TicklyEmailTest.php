<?php

declare(strict_types=1);

namespace App\Tests\Unit\Mail;

use App\Mail\MailEnvelopeSubscriber;
use App\Mail\MailIdentity;
use App\Mail\TicklyEmail;
use App\Twig\EmailCssExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mime\Address;

final class TicklyEmailTest extends TestCase
{
    public function testTransactionalEmailHasNoUnsubscribeLink(): void
    {
        $email = TicklyEmail::transactional(new Address('prof@exemple.fr'), 'Objet', 'password_reset', ['token' => 'x']);

        self::assertSame('email/password_reset.html.twig', $email->getHtmlTemplate());
        self::assertSame('email/password_reset.txt.twig', $email->getTextTemplate());
        self::assertSame(['token' => 'x', 'category' => TicklyEmail::CATEGORY_TRANSACTIONAL], $email->getContext());
        self::assertSame('auto-generated', $email->getHeaders()->getHeaderBody('Auto-Submitted'));
        self::assertFalse($email->getHeaders()->has('List-Unsubscribe'));
    }

    public function testInformationEmailCanBeLeftInOneClick(): void
    {
        $email = TicklyEmail::information(new Address('prof@exemple.fr'), 'Nouveautés', 'news', 'https://tickly.exemple/desinscription/abc');

        self::assertSame('<https://tickly.exemple/desinscription/abc>', $email->getHeaders()->getHeaderBody('List-Unsubscribe'));
        self::assertSame('List-Unsubscribe=One-Click', $email->getHeaders()->getHeaderBody('List-Unsubscribe-Post'));
        self::assertSame('https://tickly.exemple/desinscription/abc', $email->getContext()['unsubscribe_url']);
    }

    public function testInformationEmailWithoutUnsubscribeLinkIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TicklyEmail::information(new Address('prof@exemple.fr'), 'Nouveautés', 'news', '/desinscription');
    }

    public function testIdentityLeavesOutEmptyMentions(): void
    {
        $identity = new MailIdentity('Tickly <ne-pas-repondre@exemple.fr>', '  ', 'Collège exemple', null, 'aide@exemple.fr');

        self::assertNull($identity->replyTo());
        self::assertSame('Collège exemple', $identity->publisherName());
        self::assertSame(['MAILER_REPLY_TO', 'TICKLY_PUBLISHER_ADDRESS', 'TICKLY_PRIVACY_URL', 'TICKLY_LEGAL_URL'], $identity->missing());
    }

    public function testEnvelopeAddsSenderAndReplyTo(): void
    {
        $email = TicklyEmail::transactional(new Address('prof@exemple.fr'), 'Objet', 'password_reset');
        MailEnvelopeSubscriber::apply($email, new MailIdentity('Tickly <ne-pas-repondre@exemple.fr>', 'support@exemple.fr'));

        self::assertSame(['ne-pas-repondre@exemple.fr', 'Tickly'], [$email->getFrom()[0]->getAddress(), $email->getFrom()[0]->getName()]);
        self::assertSame('support@exemple.fr', $email->getReplyTo()[0]->getAddress());
    }

    public function testEmailCssIsCompact(): void
    {
        self::assertSame('a{color:#5b2fc9;}@media (prefers-color-scheme:dark){a{color:#b9a3ff !important;}}', EmailCssExtension::compact("/* accentué : é */\na {\n  color: #5b2fc9;\n}\n@media (prefers-color-scheme: dark) {\n  a { color: #b9a3ff !important; }\n}\n"));
    }
}
