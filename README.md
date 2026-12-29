# Laravel eSignature

A unified electronic signature API for Laravel. **Work in progress: nothing is released yet.**

Documentation: the site in `docs/`, in English and Portuguese, not published yet.

## Development

Everything runs in Docker, so no PHP or Node is needed on the machine.

```sh
docker compose run --rm php composer install
docker compose run --rm php composer gate
docker compose run --rm docs sh -c 'npm ci && npm run build'
```
