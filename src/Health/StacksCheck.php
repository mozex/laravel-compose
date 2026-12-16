<?php

declare(strict_types=1);

namespace Mozex\Compose\Health;

use Illuminate\Container\Container;
use Illuminate\Support\Carbon;
use Mozex\Compose\Compose;
use Mozex\Compose\Exceptions\ComposeException;
use Mozex\Compose\Stack;
use Mozex\Compose\Support\ContainerStatus;
use Mozex\Compose\Support\StackStatus;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;

/**
 * A spatie/laravel-health check: fails when an enabled stack is not running,
 * or runs without the ports its compose file publishes; warns when one runs
 * but reports unhealthy. Register it like any other check:
 * `Health::checks([StacksCheck::new()])`.
 *
 * A healthcheck still `starting` passes while its container is young: every
 * redeploy creates new containers, so a warning on it would fire on every
 * deploy. Only while young, because Docker resets the health to `starting` on
 * every automatic restart, so a container in a crash loop can read `starting`
 * for good; it keeps its old container, which ages past the grace.
 */
class StacksCheck extends Check
{
    protected int $startingGraceSeconds = 300;

    /**
     * How long after its container was created a `starting` healthcheck still
     * passes. A container whose creation time compose doesn't print never does.
     */
    public function startingGraceSeconds(int $seconds): static
    {
        $this->startingGraceSeconds = max(0, $seconds);

        return $this;
    }

    public function run(): Result
    {
        $compose = Container::getInstance()->make(Compose::class);
        $result = Result::make();
        $now = Carbon::now()->getTimestamp();

        if (! $compose->enabled()) {
            return $result->ok('Compose is disabled on this host.');
        }

        $meta = [];
        $down = [];
        $unpublished = [];
        $unhealthy = [];

        foreach ($compose->stacks() as $name => $stack) {
            if (! $stack->enabled()) {
                $meta[$name] = 'disabled';

                continue;
            }

            $status = $stack->status();
            $withoutPorts = $status->isRunning() ? $status->withoutPorts($this->publishingServices($stack)) : [];

            $meta[$name] = match (true) {
                $status->isEmpty() => 'not created',
                ! $status->isRunning() => 'down',
                $withoutPorts !== [] => 'no ports',
                $this->isUnhealthy($status, $now) => 'unhealthy',
                ! $status->isHealthy() => 'starting',
                default => 'healthy',
            };

            if (! $status->isRunning()) {
                $down[] = $name;

                continue;
            }

            if ($withoutPorts !== []) {
                $unpublished[] = $name.' ('.implode(', ', $withoutPorts).')';

                continue;
            }

            if ($this->isUnhealthy($status, $now)) {
                $unhealthy[] = $name;
            }
        }

        $result->meta($meta);

        $failures = array_filter([
            $down === [] ? null : 'Stacks not running: '.implode(', ', $down).'.',
            $unpublished === [] ? null : 'Stacks running without their published ports: '.implode(', ', $unpublished).'.',
        ]);

        if ($failures !== []) {
            return $result->failed(implode(' ', $failures));
        }

        if ($unhealthy !== []) {
            return $result->warning('Stacks unhealthy: '.implode(', ', $unhealthy).'.');
        }

        return $result->ok($meta === [] ? 'No stacks are registered.' : 'Every enabled stack is running.');
    }

    protected function isUnhealthy(StackStatus $status, int $now): bool
    {
        foreach ($status->containers as $container) {
            if ($container->isHealthy() || ($container->health === 'starting' && $this->isFresh($container, $now))) {
                continue;
            }

            return true;
        }

        return false;
    }

    protected function isFresh(ContainerStatus $container, int $now): bool
    {
        return $container->createdAt !== null && $now - $container->createdAt <= $this->startingGraceSeconds;
    }

    /**
     * A compose file that cannot be read declares nothing here; the doctor
     * and the redeploy both report it themselves.
     *
     * @return list<string>
     */
    protected function publishingServices(Stack $stack): array
    {
        try {
            return $stack->compose()->publishingServices();
        } catch (ComposeException) {
            return [];
        }
    }
}
