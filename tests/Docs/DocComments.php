<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

/** The comments of the public classes and methods in src/, which editors and the site show. */
final class DocComments
{
    /** @return array<string, string> The text of each comment, by class or method */
    public static function all(): array
    {
        $comments = [];
        foreach (PublicApi::classes() as $class) {
            $name = substr($class->name, \strlen('Permit\\'));
            $comments[$name] = $class->getDocComment();
            foreach (PublicApi::methods($class) as $method) {
                $comments["{$name}::{$method->name}()"] = $method->getDocComment();
            }
        }

        return array_map(
            static fn(string|false $comment): string
                => (string) preg_replace('~^ *(?:/\*\*|\*/|\*) ?~m', '', (string) $comment),
            $comments,
        );
    }

    /** @return array<string, string> The example of each comment that has one */
    public static function samples(): array
    {
        $samples = [];
        foreach (self::all() as $name => $text) {
            if (preg_match('/^```php\n(.*?)^```$/ms', $text, $code) === 1) {
                $samples[$name] = $code[1];
            }
        }

        return $samples;
    }
}
