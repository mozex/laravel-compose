---
title: Health Check
weight: 2
---

If the app uses [spatie/laravel-health](https://github.com/spatie/laravel-health), one check covers every stack:

```php
use Mozex\Compose\Health\StacksCheck;
use Spatie\Health\Facades\Health;

Health::checks([
    StacksCheck::new(),
]);
```

The check asks each enabled stack for its status and reports:

| Result | When |
|---|---|
| ok | Every enabled stack is running, including one whose healthcheck is still `starting` on a container created in the last five minutes. Also when no stack is registered, or Compose is disabled on the host. |
| warning | Every stack is running, but one has a healthcheck that reports `unhealthy`, or is still `starting` on an older container. |
| failed | An enabled stack has a stopped container, or was never created. Also when a container runs without any of the ports its compose file publishes. |

The meta carries one entry per stack (`healthy`, `starting`, `unhealthy`, `no ports`, `down`, `not created`, or `disabled`), so a dashboard or an Oh Dear health page shows which one. Disabled stacks are never asked, so the check passes on hosts without Docker.

A `starting` healthcheck passes on a young container because every redeploy creates new containers, and a warning there would fire on every deploy. On an older container it warns: Docker resets the health to `starting` each time it restarts a container, so one that crashes every minute or two can read `starting` for good, and it restarts in the same container, created long ago. Change the five minutes when a healthcheck takes longer to pass:

```php
StacksCheck::new()->startingGraceSeconds(600),
```

A container with no ports is alive and can even report healthy, since its healthcheck runs inside it, but nothing on the host can reach it. It happens when Docker couldn't bind a publish at start, typically an address that wasn't on the host yet at boot (see [Publish on loopback](../stacks/compose-files.md#publish-on-loopback)), and the container was then started by hand. A `docker start` or `docker restart` may not bring the ports back. Recreating the container does:

```bash
php artisan compose:down meilisearch
php artisan compose:redeploy meilisearch
```

Pair it with `wait()` on the stack: `--wait` catches a container that never comes up during the deploy, and the health check catches one that dies later.
