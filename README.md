# Universal Track Manager for Laravel

Visitor and campaign tracking stored in your own database: UTM parameters, IP
address, browser and referrer. It keeps the UTMs from a visitor's first page, so
they are still known when that visitor signs up several pages later.

This is a PHP port of the
[universal_track_manager](https://github.com/jasonfb/universal_track_manager)
Ruby gem, and can take over the gem's tables.

## Requirements

- PHP 8.2 or later, with `mbstring`
- Laravel 12 (PHP 8.2 or later) or Laravel 13 (PHP 8.3 or later)
- MySQL, Postgres or SQLite
- A session driver

## Installation

The package is not on Packagist yet. Until it is, point Composer at this
repository in your application:

```sh
composer config repositories.utm vcs https://github.com/jasonfb/universal-track-manager-php
composer require jasonfb/universal-track-manager:dev-main
```

Publish the config file and the migration:

```sh
php artisan vendor:publish --tag=utm-config --tag=utm-migrations
```

Edit `config/universal-track-manager.php`, then migrate:

```sh
php artisan migrate
```

Add the middleware to the `web` group in `bootstrap/app.php`:

```php
use UniversalTrackManager\Laravel\TrackVisitor;

->withMiddleware(function (Middleware $middleware): void {
    $middleware->web(append: [TrackVisitor::class]);
})
```

To track only some routes, use the `track-visitor` alias on routes that are in
the `web` group.

## Reading the current visit

```php
$visit = $request->currentTrack();   // null if the request was not tracked

$visit?->campaign?->utm_source;
$visit?->browser?->name;
$visit?->originalVisit;              // the session's first visit, if this replaced it
```

To attribute a sign-up, store the ID with your own record:

```php
$user->campaign_id = $request->currentTrack()?->campaign_id;
```

## Configuration

| Key | Default | Meaning |
|---|---|---|
| `track_ips` | `true` | Store the IP address |
| `track_utms` | `true` | Store campaigns |
| `track_user_agent` | `true` | Store the browser's user agent |
| `track_http_referrer` | `false` | Store external referrers |
| `track_gclid_present` | `false` | Record whether a `gclid` arrived (also list `gclid` in `campaign_columns`) |
| `campaign_columns` | the five `utm_*` | Query parameters that identify a campaign |
| `visit_columns` | `[]` | Your own columns on `visits` |
| `table_prefix` | `''` | `utm` gives `utm_visits` and so on |
| `connection` | `null` | Database connection |
| `hash_format` | `'3.4'` | Ruby hash format for new campaigns |

After adding to `campaign_columns` or `visit_columns`, create a new migration
whose `up` method calls the installer, which adds whatever is missing:

```php
app(\UniversalTrackManager\Database\SchemaInstaller::class)->install();
```

Adding a campaign column does not change the hashes of existing campaigns.

## Your own visit columns

List the column in `visit_columns`, and say how to fill it in a service
provider's `boot` method:

```php
use Illuminate\Http\Request;
use UniversalTrackManager\VisitColumns;

app(VisitColumns::class)->fillUsing(
    fn (Request $request) => ['hmid' => $request->query('hmid')],
);
```

Missing and empty values leave the stored one alone.

## When a visit is replaced

A session keeps one visit until one of these changes:

- campaign parameters (only when the request has some)
- IP address
- user agent
- external referrer (when referrers are tracked)

The new visit links to the session's first one through `original_visit_id`, and
`count` goes up by one. It keeps the previous campaign unless the request brings
campaign parameters of its own.

## Switching from the Ruby gem

1. Copy your settings from `config/initializers/universal_track_manager.rb`.
   `campaign_columns` becomes an array. Use the same `table_prefix`.
2. List any columns you added to `visits`, such as the `hmid` column from
   helios-tracker, in `visit_columns`.
3. Point Laravel at the same database, **or** run the migration on the new
   database first and then copy the rows across, keeping their IDs. This package
   does not copy data between databases.
4. Back up, then run `php artisan migrate`. On existing tables it adds missing
   columns and indexes and widens `ip_v4_address` to 45 characters. It deletes
   nothing, and rolling back drops nothing.

What to expect:

- **Campaigns carry over.** Lookups reproduce the gem's SHA1 for Ruby 3.0 to
  3.4. If the same parameters were stored under two Ruby versions, the older row
  is used. Existing duplicates are not merged.
- **Visitors start new visits.** Laravel cannot read the Rails session, so new
  visits do not link to old ones.
- **Set `hash_format`** only if a Ruby app will go on reading the same tables.

### Differences from the gem

- A request replaces the visit at most once.
- `count` keeps increasing along a chain of visits.
- Reloading a `gclid` landing page does not replace the visit.
- A replacement visit keeps its campaign and records its external referrer.
- A referrer is external when its hostname differs, so subdomains are external.
- IPv6 addresses fit.
- Over-long values are cut to fit; the campaign hash still covers them in full.
- A tracking error is reported to your error handler and the page still loads.
- A malformed query string loses only the unreadable parameter.

## Limitations

- Two simultaneous first requests with the same new parameters can create two
  campaign (or browser) rows. Later lookups use the older one.
- Form bodies are read only when URL-encoded, not JSON or multipart.
- Query strings are read as Rails 8.1 reads them. Older Rails versions may treat
  unusual bracketed names differently.
- Full-page caches that answer before Laravel runs are not tracked.

## Proxies

Behind Cloudflare, a load balancer or any other proxy, configure Laravel's
[trusted proxies](https://laravel.com/docs/requests#configuring-trusted-proxies),
or every visit records the proxy's address.

## Privacy

IP addresses, user agents and referrers can be personal data. You are
responsible for your privacy policy, consent, retention and compliance with the
laws that apply to you. Each of these can be turned off in the config.

## Development

```sh
composer install
composer test
```

`tests/run.php` checks the Ruby compatibility code with no dependencies, so it
can be run on a server by itself: `php tests/run.php`.

PHPUnit uses in-memory SQLite. To use MySQL or Postgres, set `UTM_TEST_DRIVER`
(`mysql` or `pgsql`), `UTM_TEST_DATABASE`, and as needed `UTM_TEST_HOST`,
`UTM_TEST_PORT`, `UTM_TEST_USERNAME` and `UTM_TEST_PASSWORD`. **The tests drop
the tracking tables in that database**, so use an empty one.

The fixtures are recorded from real Ruby and Rails:

```sh
rvm 3.4.7 do ruby tools/generate_ruby_compat.rb 3.4
rvm 3.2.11 do ruby tools/generate_ruby_compat.rb 3.2
rvm 3.1.5 do ruby tools/generate_ruby_compat.rb 3.0
rvm 3.4.7 do ruby tools/generate_rails_params.rb
```

## License

MIT. See [LICENSE.md](LICENSE.md).
