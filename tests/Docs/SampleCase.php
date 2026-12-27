<?php

declare(strict_types=1);

namespace Permit\Tests\Docs;

/** What a code sample needs around it, and what it does. */
final readonly class SampleCase
{
    /** A client whose calls don't have to look up the project and the environment. */
    public const string CLIENT = '$permit = new \Permit\Permit(options: new \Permit\ClientOptions('
        . 'scope: new \Permit\Scope("p", "e")));';

    /**
     * @param list<Exchange> $exchanges The requests that it sends, and the replies to them
     * @param string $output What it prints
     * @param string $before Code that makes the variables which the sample uses
     * @param string $after Code that uses what the sample left
     * @param string $imports The start of the file of the sample, if the sample leaves it out
     * @param bool $https Whether the server has a certificate of its own, in certificates.pem
     */
    public function __construct(
        public array $exchanges = [],
        public string $output = '',
        public string $before = self::CLIENT,
        public string $after = '',
        public string $imports = '',
        public bool $https = false,
    ) {}
}
