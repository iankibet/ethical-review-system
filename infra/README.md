# Busara ISERC production

GitHub Actions deploys pushes to `main` and allows manual runs from `main`.
It builds and tests the app before uploading a release to
`/home/sdp/web/busara.sm.ke/releases`. Each release shares the production `.env`,
SQLite database, and storage. The deploy script applies migrations, caches the
Laravel configuration, and switches `current`. Actions then checks
`https://busara.sm.ke/up`.

## First deployment

1. Point `busara.sm.ke` to the production origin and authorize the Busara Actions
   public key for `sdp`. Set `DEPLOY_HOST` to the SSH destination and
   `DEPLOY_SSH_KEY` to the matching private key in GitHub's `production`
   environment. The workflow uses the pinned SSH host key in `known_hosts`.
2. Install the Caddy site as root.

   ```bash
   install -m 0644 infra/Caddyfile /etc/caddy/sites/busara.sm.ke
   caddy validate --config /etc/caddy/Caddyfile && systemctl reload caddy
   ```

3. Run **Deploy production** on `main`. The first release creates an empty
   SQLite database and generates an application key. PHP-FPM runs as `sdp`
   and needs write access to the shared database and storage directory.
4. Install the worker and scheduler as root after `current` exists.

   ```bash
   install -m 0644 infra/worker.conf /etc/supervisor/conf.d/busara.conf
   supervisorctl reread && supervisorctl update
   supervisorctl status busara-worker
   install -m 0644 infra/scheduler.cron /etc/cron.d/busara
   ```

5. Configure SMTP in `shared/.env` for email verification and notifications.
   For Google login or reCAPTCHA, set the corresponding values in `shared/.env`
   and set `VITE_GOOGLE_CLIENT_ID` or `VITE_RECAPTCHA_KEY` in the GitHub
   environment. Redeploy to refresh cached configuration and rebuild the SPA.
   From `current`, run `/usr/bin/php8.5 artisan sh:add-admin` as `sdp` to create
   the first administrator.
