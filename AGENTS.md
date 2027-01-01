# Notes for agents

## Docker images and the runtime version

The Docker images contain only the runtime (Debian, PHP and its extensions, nginx, Composer). The application is mounted. Images are rebuilt whenever there are package updates, independently of the code, and servers may still have an old one. Therefore the code states the minimum it needs.

`docker/runtime-version` holds that number. It is the only place to change it:

- The build copies it into the image as `/etc/runtime-version`.
- In the checkout it is the minimum for this state of the code, so it belongs to every git tag.
- `docker/check-runtime.php`, called at the top of `artisan`, compares both in a container and stops if the image is older. Installations without Docker are not checked.

### When you change something

Ask for every change: **does the code now need something that the images published so far do not have?** Examples: a new PHP extension (also one required by a Composer package), a higher PHP version, a new system package, or a changed file in `docker/` that the application depends on.

- **Yes:** change the `Dockerfile` or `docker/` and raise `docker/runtime-version` in the same pull request as the code. Say in the description that `docker compose pull` is needed.
- **No:** leave the number alone. This includes package updates, nightly builds, changes to the application only, and a new release as such.

### Which number

- Use the number of the next release, for example `2027.2`. The current release is shown in `resources/views/_layouts/menu.blade.php`. Ask if the next one is not known.
- If the number was already raised for that release and the image changes again before it, add a counter: `2027.2.1`. Otherwise servers that follow `master` would not notice.
- Never lower it. It is compared as a version, so `2026.10` is newer than `2026.2`.

### Rules

- The newest image has to work with older releases too. Do not remove anything from the image that they still need. Ask first if it cannot be avoided.
- Keep the check in the code. Moved into the image or its entrypoint, it would not recognise old images.
- Do not pin a release to one image tag, it would no longer get security updates.

### Release

1. Merge everything that belongs to the release.
2. If the `Dockerfile` or `docker/` changed, wait until the workflow "Docker images" on `master` has finished. Only then the image with the new number is published, also as `runtime-<number>`.
3. Create the git tag.

The guide for administrators is `docs/docker.md`. Update it when this procedure changes.
