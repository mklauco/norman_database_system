<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Backend\QueryLog;
use App\Models\List\Country;
use Illuminate\Console\Command;
use Laravel\Telescope\Telescope;
use Stevebauman\Location\Facades\Location;
use Throwable;

class ResolveSearchCountries extends Command
{
    /**
     * @var string
     */
    protected $signature = 'searches:resolve-countries
                            {--days=7 : Only searches from the last N days}';

    /**
     * @var string
     */
    protected $description = 'Fill query_logs.country_id from the IP address of recent searches, one geolocation lookup per IP';

    /**
     * The free geolocation service allows 45 lookups per minute.
     */
    private const PAUSE_MICROSECONDS = 1_500_000;

    public function handle(): int
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }

        $since = now()->subDays(max(1, (int) $this->option('days')));

        $ips = QueryLog::query()
            ->whereNull('country_id')
            ->whereNotNull('ip_address')
            ->where('created_at', '>=', $since)
            ->distinct()
            ->pluck('ip_address');

        $countryIds = Country::query()->pluck('id', 'code');
        $resolved = 0;
        $unresolved = 0;

        foreach ($ips as $ip) {
            $countryId = QueryLog::query()
                ->where('ip_address', $ip)
                ->whereNotNull('country_id')
                ->latest('id')
                ->value('country_id');

            if ($countryId === null) {
                $countryId = $this->lookUp((string) $ip, $countryIds->all());
                usleep(self::PAUSE_MICROSECONDS);
            }

            if ($countryId === null) {
                $unresolved++;

                continue;
            }

            QueryLog::query()
                ->where('ip_address', $ip)
                ->whereNull('country_id')
                ->update(['country_id' => $countryId]);

            $resolved++;
        }

        $this->info("IPs: {$ips->count()}, resolved: {$resolved}, unresolved: {$unresolved}");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $countryIds  list_countries.id by ISO code
     */
    private function lookUp(string $ip, array $countryIds): ?int
    {
        try {
            $code = Location::get($ip)?->countryCode;
        } catch (Throwable) {
            return null;
        }

        return $code === null ? null : ($countryIds[strtoupper($code)] ?? null);
    }
}
