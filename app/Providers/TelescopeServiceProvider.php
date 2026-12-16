<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope::night();

        $this->hideSensitiveRequestDetails();

        Telescope::filter(function (IncomingEntry $entry): bool {
            return $entry->type !== EntryType::QUERY || ($entry->content['slow'] ?? false);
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

        if (($entry->content['response_status'] ?? 0) >= 500) {
            $tags[] = 'error';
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
