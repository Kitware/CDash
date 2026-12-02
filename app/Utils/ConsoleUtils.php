<?php

declare(strict_types=1);

namespace App\Utils;

use Throwable;

class ConsoleUtils
{
    /**
     * Text that can be shown on a terminal without acting on it: line breaks become "\n", and control characters other
     * than tabs, including the C1 controls U+0080 to U+009F, are shown as \xNN.
     */
    public static function printable(string $text): string
    {
        return (string) preg_replace_callback(
            '/[\x00-\x08\x0B-\x1F\x7F]|\xC2[\x80-\x9F]/',
            fn (array $match): string => sprintf('\x%02X', ord($match[0][-1])),
            str_replace(["\r\n", "\r"], "\n", $text),
        );
    }

    /**
     * The cause of an error on one line.  Storage errors such as the AWS SDK's spread it over several lines.
     */
    public static function errorCause(Throwable $e): string
    {
        $message = trim($e->getPrevious()?->getMessage() ?? '');
        if ($message === '') {
            $message = trim($e->getMessage());
        }
        return rtrim((string) preg_replace('/\s+/', ' ', $message), '. ');
    }
}
