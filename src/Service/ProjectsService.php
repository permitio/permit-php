<?php

declare(strict_types=1);

namespace Permit\Service;

use Permit\Exception\ConflictException;
use Permit\Exception\ForbiddenException;
use Permit\Exception\NotFoundException;
use Permit\Exception\PermitException;
use Permit\Internal\Caller;
use Permit\Internal\Http\Call;
use Permit\Internal\Http\Route;
use Permit\Model\ProjectCreate;
use Permit\Model\ProjectRead;
use Permit\Model\ProjectUpdate;
use Permit\Page;
use Permit\Paged;

/**
 * The projects of the organization that the API key belongs to. The scope of the client does not
 * matter here: each method takes the project that it acts on.
 *
 * An API key of the organization works for every project. The key of a project or an environment
 * reads only its own project, and cannot create one. A change needs a key with write or admin
 * access to the project.
 */
final readonly class ProjectsService
{
    private const string PROJECTS = '/v2/projects';
    private const string PROJECT = self::PROJECTS . '/{proj_id}';

    /** @internal */
    public function __construct(private Caller $api) {}

    /**
     * Reads one page of the projects that the API key may read.
     *
     * @param int $page The number of the page, from 1
     * @param int|null $perPage How many projects a page has, up to 100. Null leaves it to the API,
     *     which then gives 30.
     * @return Page<ProjectRead> The page, without a total count
     * @throws PermitException If the call fails
     */
    public function list(int $page = 1, ?int $perPage = null): Page
    {
        return $this->api->list(self::listing(), ProjectRead::read(...), $page, $perPage);
    }

    /**
     * Returns all projects that the API key may read. Only reading them sends requests, one for
     * each page.
     *
     * @param int $page The page to start at, from 1
     * @param int|null $perPage How many projects a request reads. Null and any number above 100
     *     mean 100.
     * @return Paged<ProjectRead> A loop over it throws a PermitException if a request fails.
     */
    public function all(int $page = 1, ?int $perPage = null): Paged
    {
        return $this->api->all(self::listing(), ProjectRead::read(...), $page, $perPage);
    }

    /**
     * Returns a project.
     *
     * @param string $project The key or ID of the project
     * @throws NotFoundException If there is no such project
     * @throws PermitException If the call fails
     */
    public function get(string $project): ProjectRead
    {
        $call = Call::of(Route::get('get_project', self::PROJECT), $project);

        return $this->api->call($call, ProjectRead::read(...));
    }

    /**
     * Creates a project. This needs an API key of the organization.
     *
     * @param ProjectCreate $project The project to create
     * @return ProjectRead The new project
     * @throws ConflictException If there is already a project with this key
     * @throws ForbiddenException If the API key may not create projects
     * @throws PermitException If the call fails
     */
    public function create(ProjectCreate $project): ProjectRead
    {
        $call = Call::of(Route::post('create_project', self::PROJECTS))
            ->withBody('project', $project);

        return $this->api->call($call, ProjectRead::read(...));
    }

    /**
     * Changes a project. What the changes leave out stays as it is.
     *
     * @param string $project The key or ID of the project
     * @param ProjectUpdate $changes The new values of the fields to change
     * @return ProjectRead The project after the changes
     * @throws NotFoundException If there is no such project
     * @throws PermitException If the call fails
     */
    public function update(string $project, ProjectUpdate $changes): ProjectRead
    {
        $call = Call::of(Route::patch('update_project', self::PROJECT), $project)
            ->withBody('changes', $changes);

        return $this->api->call($call, ProjectRead::read(...));
    }

    /**
     * Deletes a project with its environments and all their data.
     *
     * @param string $project The key or ID of the project
     * @throws NotFoundException If there is no such project, unless an earlier attempt of this call
     *     may have deleted it
     * @throws ForbiddenException If the API key may not delete it, or a policy guard protects one
     *     of its environments
     * @throws PermitException If the call fails
     */
    public function delete(string $project): void
    {
        $this->api->run(Call::of(Route::delete('delete_project', self::PROJECT), $project));
    }

    private static function listing(): Call
    {
        return Call::of(Route::get('list_projects', self::PROJECTS));
    }
}
