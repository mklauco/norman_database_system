<?php

namespace App\Providers;

use App\Support\Telescope\ContainsTagEntriesRepository;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\Contracts\EntriesRepository;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    /**
     * User agents of known crawlers, tagged "bot" on request entries.
     */
    private const BOT_USER_AGENT_PATTERN = '/Googlebot|bingbot|GPTBot|ChatGPT-User|OAI-SearchBot|ClaudeBot|Claude-User|anthropic-ai|PerplexityBot|Applebot|YandexBot|Baiduspider|DuckDuckBot|Slurp|AhrefsBot|SemrushBot|MJ12bot|DotBot|PetalBot|Bytespider|Amazonbot|CCBot|facebookexternalhit|meta-externalagent|DataForSeoBot|BLEXBot|SeznamBot|Qwantbot/i';

    /**
     * Request attribute set when a login attempt fails, read when tagging the request entry.
     */
    private const LOGIN_FAILED_ATTRIBUTE = 'telescope_login_failed';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope::night();

        $this->app->singleton(EntriesRepository::class, ContainsTagEntriesRepository::class);

        $this->app->when(ContainsTagEntriesRepository::class)
            ->needs('$connection')
            ->give(config('telescope.storage.database.connection'));

        $this->app->when(ContainsTagEntriesRepository::class)
            ->needs('$chunkSize')
            ->give(config('telescope.storage.database.chunk'));

        $this->hideSensitiveRequestDetails();

        Telescope::filter(function (IncomingEntry $entry): bool {
            return $entry->type !== EntryType::QUERY || ($entry->content['slow'] ?? false);
        });

        Event::listen(Failed::class, function (): void {
            request()->attributes->set(self::LOGIN_FAILED_ATTRIBUTE, true);
        });

        Telescope::tag(fn (IncomingEntry $entry): array => $this->requestTags($entry));

        // $isLocal = $this->app->environment('local');

        // Telescope::filter(function (IncomingEntry $entry) use ($isLocal) {
        //     return $isLocal ||
        //            $entry->isReportableException() ||
        //            $entry->isFailedRequest() ||
        //            $entry->isFailedJob() ||
        //            $entry->isScheduledTask() ||
        //            $entry->hasMonitoredTag();
        // });
    }

    /**
     * Tags that make request entries searchable in the Telescope "Search Tag" box.
     *
     * @return list<string>
     */
    protected function requestTags(IncomingEntry $entry): array
    {
        if ($entry->type !== EntryType::REQUEST) {
            return [];
        }

        $tags = [];

        if (($entry->content['duration'] ?? 0) >= 500) {
            $tags[] = 'slow';
        }

        if ($entry->user === null) {
            $tags[] = 'guest';
        }

        if (! empty($entry->content['ip_address'])) {
            $tags[] = 'ip:'.$entry->content['ip_address'];
        }

        $routeName = request()->route()?->getName();

        if ($routeName !== null) {
            $tags[] = 'route:'.$routeName;
        }

        $status = (int) ($entry->content['response_status'] ?? 0);

        if ($status > 0) {
            $tags[] = 'status:'.$status;
        }

        if ($status >= 500) {
            $tags[] = 'error';
        }

        if (preg_match(self::BOT_USER_AGENT_PATTERN, (string) request()->userAgent()) === 1) {
            $tags[] = 'bot';
        }

        if (request()->attributes->get(self::LOGIN_FAILED_ATTRIBUTE) === true) {
            $tags[] = 'login:failed';
        }

        return $tags;
    }

    /**
     * Prevent sensitive request details from being logged by Telescope.
     */
    protected function hideSensitiveRequestDetails(): void
    {
        if ($this->app->environment('local')) {
            return;
        }

        Telescope::hideRequestParameters([
            '_token',
            'password',
            'password_confirmation',
            'current_password',
            'token',
        ]);

        Telescope::hideRequestHeaders([
            'cookie',
            'x-csrf-token',
            'x-xsrf-token',
        ]);
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     */
    protected function gate(): void
    {
        Gate::define('viewTelescope', function ($user) {
            return $user->hasRole('super_admin') ? true : false;
        });
    }
}
