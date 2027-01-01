[![Actions Status](https://github.com/philhil/DienstplanDLRG/workflows/Unit-Tests/badge.svg)](https://github.com/philhil/DienstplanDLRG/actions)
[![Docker images](https://github.com/Philhil/DienstplanDLRG/actions/workflows/docker.yml/badge.svg?branch=master)](https://github.com/Philhil/DienstplanDLRG/actions/workflows/docker.yml)

# DienstplanDLRG
This Project is a Laravel based web application to manage volunteer services at the German Life Saving Society (DLRG) of Stuttgart.
A production version could be found here https://dlrgdienstplan.de. If you want to register a new Client (Gliederung), just contact me.

## Demo 
A Demo Application is provided here: https://demo.dlrgdienstplan.de. 

Login as a User with 
>user: user.demodienstplan@philhil.de 
>password: user 

or as an Admin with 

>user: admin.demodienstplan@philhil.de 
>password: admin

## Issues & Feature requests

Before opening an issue, make sure to check whether any existing issues
(open or closed) match. If you're suggesting a new feature, text me first or talk direktly to me.

## Use a release!

Please refrain from using the `master` branch for anything else but development purposes!
Use the most recent release instead. You can list all releases by running `git tag`
and switch to one by running `git checkout *name*`.

## Upgrade

If you run a old version follow the upgrade Guide: [https://github.com/Philhil/DienstplanDLRG/wiki#upgrade-guide](https://github.com/Philhil/DienstplanDLRG/wiki#upgrade-guide)

## Development Setup with Docker

Use Docker Compose for a local test/development instance. The stack consists of:

| Service   | Purpose                                                        | URL / Port              |
|-----------|----------------------------------------------------------------|-------------------------|
| `app`     | nginx + php-fpm + queue worker + scheduler (via supervisord)   | http://localhost:8080   |
| `mariadb` | Database                                                       | `127.0.0.1:3306`        |
| `redis`   | Cache, sessions, queue                                         | internal only           |
| `mailpit` | Catches all outgoing mails                                     | http://localhost:8025   |

The image only contains the runtime (PHP, nginx, Composer), your working copy is mounted into the container. Settings in
`docker-compose.yaml` win over your `.env`. The first start installs the Composer packages and, if missing, creates `.env` with an `APP_KEY`.
On start the container runs the migrations and (with `IS_DEMO=true` and `DEMO_DATA_ON_START=true`) creates the demo client if the database is empty.

### Requirements

* Docker Engine + Compose plugin (or Docker Desktop)
* Free local ports `8080`, `8025` and `3306` (override with `APP_PORT`, `MAILPIT_PORT`, `DB_FORWARD_PORT`)

### Start

```bash
docker compose up -d
```

If your user id is not 1000, run `export APP_UID=$(id -u) APP_GID=$(id -g)` first. On ARM machines add `--build`.

Login with the demo accounts:

* Admin: `admin.demodienstplan@philhil.de` / `admin`
* User: `user.demodienstplan@philhil.de` / `user`

### Useful commands

```bash
docker compose logs -f app                          # logs of nginx, php-fpm, queue, scheduler
docker compose exec app php artisan migrate:status
docker compose exec app php artisan demo:createDemoClient   # reset demo data
docker compose exec app composer install            # after changes of composer.lock
docker compose exec app vendor/bin/phpunit          # tests, they reset the development database
docker compose pull && docker compose up -d         # update PHP and nginx
docker compose down                                 # stop
docker compose down -v                              # stop and delete the database
```

### Browser tests

The tests in `tests/Browser` open the most important pages in Chrome. Some of them imitate a phone. They fail if a page does not work or has a JavaScript error. GitHub runs them for every push, `vendor/bin/phpunit` alone does not.

To run them on your computer you need PHP, the database of the tests, Chrome or Chromium, and the ChromeDriver of the same version (Debian: `chromium` and `chromium-driver`):

```bash
DB_HOST=127.0.0.1 vendor/bin/phpunit -c phpunit.browser.xml
```

The tests start their own web server, but they **delete all data of the database** `dlrgdienstplan-dev`. Set `DB_DATABASE` to use another one. If ChromeDriver is not in the `PATH`, set `CHROMEWEBDRIVER` to its folder. After a failure look at `tests/Browser/screenshots` and `tests/Browser/console`.

### Update plugins

The JavaScript and CSS plugins are part of the repository in `public/plugins`, nothing has to be built. `package.json` lists them with exactly the version that is in that folder, so that Dependabot can warn about known vulnerabilities. It does not change the files, so always update both together:

1. Update the files:
   - **FullCalendar** (calendar): `npm install --save-exact fullcalendar@5 && npm run calendar` downloads the newest 5.x version, enters it in `package.json` and copies its files
   - **All other plugins**, e.g. TinyMCE (editor), Chart.js (statistics) or bootstrap-table (lists): `npm install --save-exact <package>@<version>` downloads the version to `node_modules` and enters it in `package.json`, then copy its files to the folder of the plugin
2. Raise `CACHE_VERSION` in `public/sw.js`, otherwise browsers may keep old images, fonts and files which a plugin loads itself. Links to CSS and JavaScript files in the views get a version automatically (`app/Assets.php`).
3. Run the browser tests (see above) and check the pages that use the plugin.

Please note:

- `js-year-calendar` and `multi-select` differ slightly from the npm version. Compare the files before replacing them.
- jQuery stays at 3.x, Bootstrap at 3.x and Chart.js at 2.x: the pages and the theme are written for them. The versions after that need changes in the pages.
- TinyMCE is used under the GPL (version 2 or later), see `public/plugins/tinymce/license.md`. All forms use the settings in `resources/views/_layouts/editor.blade.php`. Keep the folder `plugins/emoticons/img`, older news show smileys from it.
- If you add or remove a plugin, add it to or remove it from `package.json` too.

### Corporate proxy / TLS interception (Composer curl error 60)

If the start fails with an SSL certificate error while Composer downloads packages from GitHub, your network likely uses a company proxy with TLS interception.

1. Export your company root certificate (for example to `C:\cert\mycert.crt`).
2. In the same Windows PowerShell shell where you run Docker, set proxy and certificate variables:

```powershell
$env:HTTPS_PROXY = "http://proxy.company.local:8080"
$env:CUSTOM_CA_CERT_B64 = [Convert]::ToBase64String([IO.File]::ReadAllBytes("C:\cert\mycert.crt"))
```

3. Rebuild the image from that same shell:

```bash
docker compose build --no-cache --progress=plain app
docker compose up -d
```

Important: variables must be set in the same shell session as `docker compose build`. If not, Compose resolves `CUSTOM_CA_CERT_B64` as empty and the certificate is not imported.

The Dockerfile imports this certificate into the container trust store.

## Production with Docker

See [docs/docker.md](docs/docker.md) (German): first start with an existing database, updates, rollback and how the images are built. The development setup above is not suitable for production.

## Run it natively on your machine (Debian based Linux)

* <code>apt-get install mariadb-server nginx php phpunit php-mysql php-mbstring php-zip php-mcrypt supervisor</code>

* Clone this Project in your web dir like <code>/var/www/</code>

* File Permissons:
```bash
  sudo chown -R www-data:www-data /path/to/your/root/directory
  sudo find /path/to/your/root/directory -type f -exec chmod 644 {} \;  
  sudo find /path/to/your/root/directory -type d -exec chmod 755 {} \;
```

**If you run this in production please make sure to use TLS ( [LetsEncrypt for Ubuntu Fanboys](https://www.digitalocean.com/community/tutorials/how-to-secure-nginx-with-let-s-encrypt-on-ubuntu-16-04) )**

### Mysql (mariadb) and Laravel

 <code>mysql_secure_installation</code>

 <code>mysql -u root -p</code>

```sql
CREATE DATABASE IF NOT EXISTS dlrgdienstplan;
CREATE USER 'dlrgdienstplan'@'localhost' IDENTIFIED BY 'password';
GRANT ALL PRIVILEGES ON dlrgdienstplan.* To 'dlrgdienstplan'@'localhost';
```

#### .env File
<code>cp .env.example .env</code>

Set the parameters in .env
```bash
DB_HOST=localhost
DB_DATABASE=dlrgdienstplan
DB_USERNAME=dlrgdienstplan
DB_PASSWORD=password

MAIL_DRIVER=smtp
MAIL_HOST=smtp.mailtrap.io
MAIL_PORT=465
MAIL_USERNAME=mailuser
MAIL_PASSWORD=pass
MAIL_ENCRYPTION=tls

```


#### Setup Laravel Environment
<code>php composer.phar install</code>

<code>php artisan key:generate</code>

<code>php artisan migrate</code>

<code>php artisan passport:keys</code> (only for the AI assistant, see below)

#### Create Superadmin
<code>php artisan tinker</code>

```bash
$client = \App\Client::create(['name' => "InstanceName",'seasonStart' => "2000-01-01", 'isMailinglistCommunication' => false, 'weeklyServiceviewEmail' => false, 'mailinglistAddress' => null, 'mailSenderName' => "Dienstplan", 'mailReplyAddress' => "dienstplan@yourdomain.de", 'module_training' => true, 'module_training_credit' => false, 'module_statistic' => true, 'module_survey' => true]);
$user = \App\User::create(['name' => 'LastName','first_name' => 'FirstName','email' => 'email@domain.de', 'password' => Hash::make('test'), 'role' => 'admin', 'approved' => '1', 'currentclient_id' => $client->id]);
\App\Client_user::create(['client_id' => $client->id, 'user_id' => $user->id, 'isAdmin' => 1,'isTrainingEditor' => 1]);
```

#### AI assistant (MCP server, optional)
Admins can create and change services with an AI assistant. It is off by default, setup see [docs/mcp.md](docs/mcp.md) (German).
It needs the keys created by <code>php artisan passport:keys</code>, otherwise <code>/mcp</code> answers with error 500. They must belong to the user of the web server:
```bash
chown www-data:www-data storage/oauth-*.key
chmod 600 storage/oauth-*.key
```

#### Cron and Autostart
<code>crontab -e</code> and paste:
<pre>* * * * * php /path-to-your-project/artisan schedule:run >> /dev/null 2>&1</pre>

 Supervisor: create /etc/supervisor/conf.d/laravel-worker.conf		
 <pre>		
 [program:laravel-worker]		
 process_name=%(program_name)s_%(process_num)02d		
 command=php /var/www/DienstplanDLRG/artisan queue:work --tries=3		
 autostart=true		
 autorestart=true		
 numprocs=1		
 redirect_stderr=true		
 stdout_logfile=/var/log/supervisor/laravel-worker.log		
 </pre>
