<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Fuel prices in Moers

The Fuel module serves `/spritpreise` and the station detail pages. Prices are integer thousandths of a euro per litre. A missing price is `null`. Only open stations with a price for the selected grade contribute to the current average.

```mermaid
flowchart LR
    U["User opens prices"] -->|On demand| C["Shared cache"]
    C -->|Expired or empty| T["Tankerkönig list.php"]
    S["Approved five-minute job"] --> T
    T --> G["PostGIS checks the Moers boundary"]
    G --> C
    G -->|Scheduled mode| D["PostgreSQL observations"]
    A["Authorised daily CSV files"] --> I["Match station and date"]
    I --> G2["Check historical coordinates"]
    G2 --> D
    C -->|On demand| W["Web views"]
    D -->|Latest scheduled measurement| W
    D --> H["Time-weighted history and weekly comparisons"]
    H --> W
    C -->|Mobile API enabled| M["App endpoints"]
    H -->|Mobile API enabled| M
```

### Current prices

1. Run the migrations on PostgreSQL 14 or later with PostGIS. Set `TANKERKOENIG_API_KEY` in the server environment. Use the same persistent cache for the web processes and scheduler. Keep the key and request URLs out of client code, logs and traces.
2. Keep `TANKERKOENIG_SCHEDULED=false` for on-demand use. One request fetches E5, E10 and diesel for a 10 km radius around 51.4516, 6.6261. The backend reuses the result for five minutes and retains it for up to 24 hours on failure. Requests with `Purpose: prefetch` only read existing data. The time shown is the retrieval time.
3. Set `APP_URL` to the public site URL. Supply a domain-restricted `APPLE_MAPS_WEB_TOKEN` or configure `APPLE_DEVELOPER_TEAM`, `APPLE_MAPS_KEY_ID` and `APPLE_MAPS_KEY` for a short-lived MapKit JS token. Check the map on that domain. The list also works without a map.
4. Check the [provider guidance](https://creativecommons.tankerkoenig.de/) and [terms](https://onboarding.tankerkoenig.de/geschaeftsbedingungen) before release. Credit Tankerkönig and CC BY 4.0, including in app store descriptions. Confirm permitted use for the web and mobile views. Do not redistribute raw datasets. The backend allows one attempt per minute. Direct requests from installed apps share the key and are outside this limit control.

For production, update the ignored `.env.production` and upload its Base64 contents to the GitHub Actions secret `PRODUCTION_ENV_FILE_BASE64` before deployment. The deployment mounts that file read-only for the four Laravel services. Keep the environment file out of Git and Docker images.

Leave `TANKERKOENIG_MOBILE_API=false` for the web launch. After confirmation of the distribution terms, set it to `true` for the iOS and Android clients. This enables `GET /api/v1/fuel` and `GET /api/v1/fuel/{station}/history?grade=e10&period=7d`. Both endpoints return HTTP 404 while disabled. The web pages remain available.

The boundary in `Modules/Fuel/resources/geo/moers.geojson` is the [GeoBasis NRW DVG1 municipal polygon](https://www.bezreg-koeln.nrw.de/geobasis-nrw/produkte-und-dienste/verwaltungskarten-und-grenzen/digitale-verwaltungsgrenzen) for Moers, code `05170024`, dated 2025-11-12, DL-DE/Zero-2.0. The [WFS query](https://www.wfs.nrw.de/geobasis/wfs_nw_dvg?service=WFS&version=2.0.0&request=GetFeature&typeNames=dvg%3Anw_dvg1_gem&bbox=51.450,6.625,51.452,6.627,EPSG:4326&srsName=EPSG:4326&count=1) returns latitude and longitude. Store the GeoJSON pairs in longitude, latitude order and update both mobile copies together. Points on the boundary count as inside.

### Scheduled measurements

After Tankerkönig confirms periodic retrieval and storage, set `TANKERKOENIG_SCHEDULED=true` and refresh the Laravel configuration cache. Run the Laravel scheduler once a minute. Check `php artisan schedule:list` for `fuel:refresh` at minutes 02, 07, …, 57. Check two consecutive measurements. Web requests now read the last successful measurement from the database. A failed request leaves a gap. A rejected key pauses provider requests. Resolve the cause with Tankerkönig before running `php artisan fuel:refresh --resume`. Set the flag back to `false` to stop collection and retain the history.

### Historical prices

The [Tankerkönig archive](https://creativecommons.tankerkoenig.de/#history) starts in June 2014. It requires separate access to the private Git repository. Existing account holders can contact [Tankerkönig](mailto:info@tankerkoenig.de). Verify the archive licence (CC BY-NC-SA 4.0), permitted publication, and any commercial agreement before import.

Use a local checkout outside the web root. First compare one day with the archive README. The importer expects comma-separated files in these locations.

| File under the archive root | Columns |
| --- | --- |
| `stations/YYYY/MM/YYYY-MM-DD-stations.csv` | `uuid,name,brand,street,house_number,post_code,city,latitude,longitude` |
| `prices/YYYY/MM/YYYY-MM-DD-prices.csv` | `date,station_uuid,diesel,e5,e10,dieselchange,e5change,e10change` |

```sh
php artisan fuel:import /data/tankerkoenig --from=2026-12-01 --to=2026-12-01
php artisan fuel:import /data/tankerkoenig
```

The second command processes all available days in date order. Run it again to resume. Each complete day has a transaction and a checkpoint in `fuel_import_days`. The output lists missing files, unknown station IDs and the imported date range. If a day is missing, restore the files and use `--from=YYYY-MM-DD --rebuild` from that date through the subsequent days. This updates prices carried across midnight. A change code of 2 removes a price. The importer uses each day's station coordinates and keeps newer station details.

The database stores UTC times. The history uses the more precise archive changes where they overlap with live observations. The API supports `24h`, `7d`, `30d`, `1y` and `all`. It marks breaks with `gap_before`. Hourly, daily and monthly averages use the duration of known prices. Weekly comparisons use up to eight complete weeks in Europe/Berlin, starting with the week of 4 January 2027. Each station needs 45 minutes of price data per hour. The calculation weights stations equally within each hour, then weeks equally. A weekday and hour need at least four weeks of data. Earlier prices remain in station history.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
