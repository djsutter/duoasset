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