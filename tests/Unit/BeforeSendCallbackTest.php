<?php

namespace Tests\Unit;

use App\Application\Sentry\BeforeSendCallback;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;
use Sentry\Tracing\Span;

class BeforeSendCallbackTest extends TestCase
{
    public function testBreadcrumbDropsTheOutgoingQueryString(): void
    {
        $breadcrumb = new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_HTTP, 'http', null, [
            'url' => 'https://webapi.aspsms.com/ASPSMSSendSMS',
            'http.query' => 'Userkey=user&Password=secret',
            'url.full' => 'https://webapi.aspsms.com/ASPSMSSendSMS?Userkey=user&Password=secret',
        ]);

        $this->assertSame(
            ['url' => 'https://webapi.aspsms.com/ASPSMSSendSMS'],
            BeforeSendCallback::beforeBreadcrumb($breadcrumb)->getMetadata(),
        );
    }

    public function testTransactionSpansDropTheOutgoingQueryString(): void
    {
        $span = new Span();
        $span->setData(['http.query' => 'Userkey=user&Password=secret']);
        $event = Event::createTransaction();
        $event->setSpans([$span]);

        BeforeSendCallback::beforeSendTransaction($event);

        $this->assertSame('[Filtered]', $span->getData('http.query'));
    }

    public function testStackFrameArgumentsAreSanitized(): void
    {
        $frame = new Frame('updateParams', 'AspsmsBusiness.php', 1, null, null, ['data' => ['origin' => 'SIS', 'password' => 'secret']]);
        $exception = new ExceptionDataBag(new \RuntimeException('erreur'), new Stacktrace([$frame]));
        $event = Event::createEvent();
        $event->setExceptions([$exception]);

        BeforeSendCallback::beforeSend($event);

        $this->assertSame(['data' => ['origin' => 'SIS', 'password' => '[Filtered]']], $frame->getVars());
    }
}
