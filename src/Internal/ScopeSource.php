<?php

declare(strict_types=1);

namespace Permit\Internal;

use Permit\Internal\Http\Call;
use Permit\Internal\Http\Deadline;
use Permit\Internal\Http\Route;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Read;
use Permit\Scope;

/** @internal The scope of a client: a given one, or that of its API key, which it looks up once. */
final class ScopeSource
{
    public function __construct(private ?Scope $known) {}

    /**
     * Returns the scope. A lookup that fails is not kept, so the next call tries again.
     *
     * @param Caller $api Sends the lookup
     * @throws \Permit\Exception\PermitException If the lookup fails
     */
    public function get(Caller $api, Deadline $deadline): Scope
    {
        return $this->known ??= $api->until($deadline)->call(
            Call::of(Route::get('get_api_key_scope', '/v2/api-key/scope')),
            self::read(...),
        );
    }

    private static function read(#[\SensitiveParameter] mixed $value, string $path): Scope
    {
        $in = Read::fields($value, $path);
        $in->required('organization_id', Read::string(...));
        $project = $in->optional('project_id', Read::string(...));
        $environment = $in->optional('environment_id', Read::string(...));
        if ($project === null && $environment !== null) {
            throw InvalidReply::at($path, 'has an environment and no project');
        }
        try {
            return new Scope($project, $environment);
        } catch (\InvalidArgumentException) {
            throw InvalidReply::at($path, 'has a key that cannot be a part of a URL');
        }
    }
}
