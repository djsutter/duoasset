# Management Quality Score processing

The management score command evaluates symbols using financial data already stored locally. It does not fetch missing financial statements. Enable **Enable management score processing** under `/admin/configuration` → **Management Quality Scoring** before running it.

## Run once

Run the script as the same server account used by the existing cron jobs:

```bash
cd /var/www/clients/client1/web29/home/joduoasset/web && ./scripts/duoasset-management-scores.sh
```

The script resolves the application directory relative to itself, calls `/usr/bin/php artisan stocks:score-management`, and appends command output and errors to `storage/logs/duoasset-management-scores.log`.

## Schedule twice monthly

Append this single entry to the same user's crontab, keeping the six existing jobs unchanged. It starts at 00:15 in cron's time zone, before the existing 02:45 weekend and 05:45 weekday setup scans.

```cron
15 0 1,15 * * /var/www/clients/client1/web29/home/joduoasset/web/scripts/duoasset-management-scores.sh
```

The script handles logging, so the cron entry does not need an additional redirection. No queue worker or Laravel scheduler entry is needed for this command.

## Verify a run

From the application directory, inspect the latest output:

```bash
tail -n 10 storage/logs/duoasset-management-scores.log
```

Look for `Processed N stock(s); refreshed M due score(s).` after the manual run and again after the first scheduled run. The script also records start and successful completion timestamps.

`Processed` counts distinct symbols from `stocks` and `company_financials`. Twice-monthly runs check which scores are due; they do not force refreshes. The command shares `ManagementScoreService::getOrRefresh()` with the setup scans and honors the configured rolling refresh interval (30 days by default), so zero refreshed scores can be normal. Check **Next eligible refresh** on a stock's **Management Quality Score** panel.

`Refreshed` includes completed evaluations with insufficient coverage, even when no numeric score is available. Review **Insufficient coverage** and **Failed refreshes** in Admin Configuration separately if expected scores are unavailable or a run reports failures.

## Partial scores and earnings history

The stock page shows a score calculated from available weighted metrics when a snapshot is below the configured coverage threshold. Missing metrics are excluded, not treated as zero; the stored score and coverage status remain unchanged, so automated buy-setup eligibility is not relaxed. The panel lists the available component count and the saved reason each unavailable component was excluded. A real score of `0` is distinct from a snapshot with no available points.

### Backfill historical earnings observations

After deploying the `earnings_observations` migration, run the backfill as the application account:

```bash
cd /var/www/clients/client1/web29/home/joduoasset/web
/usr/bin/php artisan earnings:backfill-observations
```

By default, this imports up to the last three years of earnings calendar/surprise rows already retained in `market_data_payloads`. It does not contact the provider. The observation table is separate from earnings alerts, so ordinary beats, misses, in-line results, revenue-only reports, and rows without actuals can inform scoring without creating alerts or digests. Existing non-null observations are preserved when the archive is imported.

If local payloads do not contain enough history, opt into provider requests explicitly. Requests are limited to 90-day calendar windows; provider subscription coverage may return less than twelve quarters:

```bash
/usr/bin/php artisan earnings:backfill-observations --from=2023-12-29 --to=2026-12-29 --fetch-provider
```

The regular earnings scan stores observations for each scan window before applying alert thresholds. A backfill does not force management-score recalculation: existing snapshots remain in place until their normal refresh is due. The score command reports `partial` for a displayable score below the coverage threshold, but that score does not replace the stored eligibility status used by automated setup scoring.