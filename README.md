# AlertOnDown PHP & Laravel SDK (`alertondown/alertondown-php`)

Zero-dependency PHP 8.1+ & Laravel SDK for [AlertOnDown.com](https://alertondown.com) — cron dead-man's-switch heartbeats, deploy markers, monitors, and free edge diagnostics.

## Install

```bash
composer config repositories.alertondown vcs https://github.com/dubeychandan996/alertondown-php
composer require alertondown/alertondown-php:^1.0
```

## Laravel Scheduler Native Ping

```php
Schedule::command('billing:sync')
    ->hourly()
    ->pingBefore('https://alertondown.com/hb/hb_your_token/start')
    ->pingOnSuccess('https://alertondown.com/hb/hb_your_token')
    ->pingOnFailure('https://alertondown.com/hb/hb_your_token/fail');
```

## Programmatic Heartbeat Wrapper & API Client

```php
use AlertOnDown\Client;
use AlertOnDown\Heartbeat;

$hb = new Heartbeat('hb_your_token');
$hb->wrap(fn () => runNightlyInvoiceSync());

$client = new Client(getenv('ALERTONDOWN_API_KEY'));
$client->recordDeploy('Release v3.3.0', 'v3.3.0', 'production');
```

## Links

- Free Plan (25 Monitors): [alertondown.com](https://alertondown.com)
- Laravel Template: [alertondown.com/templates/laravel-php-stack](https://alertondown.com/templates/laravel-php-stack)
- REST API v1 & OAuth 2.1 MCP Docs: [alertondown.com/docs/api](https://alertondown.com/docs/api)
