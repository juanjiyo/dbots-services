<?php

declare(strict_types=1);

namespace Dbots\Irc\Application;

use function preg_replace;

/** Hides secrets from protocol lines before they reach a log. */
final class LogRedactor
{
    private const string SECRET_COMMAND = '/^((?::\S+ )?PRIVMSG \S+ :\s*(?:REGISTER|REGISTRA|IDENTIFY|IDENTIFICA|DROP|ROOT|SET|VALIDAR)\b).*$/i';

    public static function redact(string $line): string
    {
        $line = preg_replace(self::SECRET_COMMAND, '$1 ***', $line) ?? '***';

        return preg_replace('/^(PASS )\S.*$/i', '$1***', $line) ?? '***';
    }
}
