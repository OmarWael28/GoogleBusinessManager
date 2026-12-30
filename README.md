# Google Business Manager
Reviews, replies, posts, performance metrics, search keywords and Google Analytics (GA4) for your Google Business Profiles.

## Install on Windows (PowerShell)
Needs PHP 8.4.1+ (required by the locked dependencies), Composer and MySQL 8. Extract to C:\Projects\GoogleBusinessManager, then create the database `google_business_manager`.
1. `composer install`
2. `copy .env.example .env`, then fill in DB_PASSWORD, the Google values and PUBLIC_MEDIA_URL
3. `php artisan key:generate`, `php artisan migrate`, `php artisan storage:link`
4. `php artisan test` (needs the pdo_sqlite and gd extensions)
5. In separate windows: `php artisan serve`, `php artisan queue:work`, `php artisan schedule:work`

## Google Cloud
Create an OAuth "Web application" client, configure the consent screen, and add the redirect URI exactly.
The business.manage scope and Business Profile APIs need Google's access approval.

## Posts and scheduling
Run `php artisan storage:link`, set PUBLIC_MEDIA_URL (public HTTPS host or tunnel to this app), and keep
`php artisan queue:work` and `php artisan schedule:work` running. Enable the Google My Business API (v4).
"Publish now" goes straight to the queue worker. A post marked `unknown` may be live: check Google before recreating it.
A post stuck in `publishing` (worker crashed) needs the same check.

## Current setup notes
- Keep `CACHE_STORE=database`: token refresh locks must be shared by all workers. Never use `array`.
- Run `php artisan migrate` after updating. Queue worker: `php artisan queue:work`. Scheduler: `php artisan schedule:work`.
- Serve only the `public` folder. Everything under `storage/app/public` is readable by anyone with the link.

## Images and native scheduling
Enable the `gd` and `exif` extensions in php.ini. Uploads are re-encoded and originals discarded.
`GOOGLE_NATIVE_SCHEDULING=true` sends `scheduledTime` to Google. Before relying on it, schedule one test post far ahead and
confirm Google lists it as SCHEDULED. To cancel it, delete it under "On Google". The default (false) uses the app's scheduler.

## Updating an existing install
Copy the files over your folder (your `.env` is not in the package), then run `php artisan migrate` and
`php artisan view:clear`, and restart `queue:work` and `schedule:work`.

## Performance metrics and search keywords
Enable the *Business Profile Performance API* (`businessprofileperformance.googleapis.com`) in Google Cloud. It uses the
same `business.manage` OAuth scope, so existing users do not need to reconnect. Google retains up to 18 months of daily
metrics and monthly search keyword impressions, with a 2–3 day lag on recent daily figures. Results are cached for 15 minutes
(use the Refresh button on either page to fetch fresh data immediately).

## Google Analytics (GA4)
Enable the *Google Analytics Admin API* (`analyticsadmin.googleapis.com`) and *Google Analytics Data API*
(`analyticsdata.googleapis.com`) in Google Cloud. These use the `analytics.readonly` OAuth scope — existing users should
click **Reconnect Google** in Settings once to grant Analytics access. Sync properties from the **Analytics** tab, and
optionally link a GA4 property to any location on the **Locations** page.

## Troubleshooting
- **Quota exceeded (429).** Check the quota of the API named in the failing page in Google Cloud. A limit of 0 means
  access has not been granted to the project yet.
- **Reviews fail with 403.** Enable the *Business Profile Reviews API* (`businessprofilereviews.googleapis.com`).
  It is separate from the other APIs, has its own quota and is an alpha release.
- **Performance or Keywords fail with 403.** Enable the *Business Profile Performance API* (`businessprofileperformance.googleapis.com`)
  in Google Cloud and confirm the location is verified.
- **Analytics fails with 403.** Enable both the *Google Analytics Admin API* (`analyticsadmin.googleapis.com`) and
  *Google Analytics Data API* (`analyticsdata.googleapis.com`) in Google Cloud, and ensure your Google account has Viewer
  access to the GA4 property.
- **"This server could not reach Google" on Windows.** See the reason in `storage/logs/laravel.log`. For `cURL error 60`,
  download `cacert.pem` from https://curl.se/ca/cacert.pem and set `curl.cainfo` and `openssl.cafile` to it in php.ini.
- **Image "did not upload".** Set `upload_max_filesize=6M` and `post_max_size=8M` in php.ini.
- **Posts stay pending or queued.** `schedule:work` and `queue:work` must both be running.
