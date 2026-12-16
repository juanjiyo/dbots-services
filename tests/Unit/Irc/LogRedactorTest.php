<?php

declare(strict_types=1);

namespace Dbots\Tests\Unit\Irc;

use Dbots\Irc\Application\LogRedactor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LogRedactorTest extends TestCase
{
    #[Test]
    public function itHidesPasswordsAndKeepsOtherLines(): void
    {
        self::assertSame(':001AAAAAA PRIVMSG 003A00001 :IDENTIFY ***', LogRedactor::redact(':001AAAAAA PRIVMSG 003A00001 :IDENTIFY hunter2'));
        self::assertSame(':001AAAAAA PRIVMSG 003A00001 :set ***', LogRedactor::redact(':001AAAAAA PRIVMSG 003A00001 :set password a b'));
        self::assertSame('PASS ***', LogRedactor::redact('PASS :linksecret'));
        self::assertSame(':001AAAAAA PRIVMSG #chan :hola', LogRedactor::redact(':001AAAAAA PRIVMSG #chan :hola'));
    }
}
