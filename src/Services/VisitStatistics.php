<?php

namespace Creopse\Creopse\Services;

use Creopse\Creopse\Enums\ProfileType;
use Creopse\Creopse\Models\UserSession;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Figures on the visits of the site, counted by the database: the visits
 * themselves hold the addresses of the visitors, and there can be a lot.
 */
class VisitStatistics
{
    public const PERIOD_DAYS = 30;

    /**
     * @return array{total: int, period: int, previousPeriod: int, days: list<array{date: string, count: int}>, countries: list<array{iso: string, count: int}>}
     */
    public function summary(): array
    {
        $start = Carbon::today()->subDays(self::PERIOD_DAYS - 1);
        $days = $this->days($start);

        return [
            'total' => $this->visits()->count(),
            'period' => array_sum(array_column($days, 'count')),
            'previousPeriod' => $this->visits()
                ->where('created_at', '>=', $start->copy()->subDays(self::PERIOD_DAYS))
                ->where('created_at', '<', $start)
                ->count(),
            'days' => $days,
            'countries' => $this->countries($start),
        ];
    }

    public function visitors(): int
    {
        return $this->visits()->distinct()->count('ip_address');
    }

    /**
     * Those who manage the site are not its visitors, and the panel records
     * them too.
     */
    private function visits(): Builder
    {
        return UserSession::query()
            ->whereDoesntHave('user', fn ($user) => $user->where('profile_type', ProfileType::ADMIN->value))
            ->toBase();
    }

    /**
     * @return list<array{date: string, count: int}>
     */
    private function days(Carbon $start): array
    {
        $counts = $this->visits()
            ->selectRaw('date(created_at) as day, count(*) as total')
            ->where('created_at', '>=', $start)
            ->groupByRaw('date(created_at)')
            ->pluck('total', 'day');

        // The days without a visit count too
        return array_map(function (int $offset) use ($start, $counts) {
            $date = $start->copy()->addDays($offset)->toDateString();

            return ['date' => $date, 'count' => (int) ($counts[$date] ?? 0)];
        }, range(0, self::PERIOD_DAYS - 1));
    }

    /**
     * @return list<array{iso: string, count: int}>
     */
    private function countries(Carbon $start): array
    {
        return $this->visits()
            ->select('location_data->iso as iso')
            ->selectRaw('count(*) as total')
            ->where('created_at', '>=', $start)
            ->whereNotNull('location_data->iso')
            ->groupBy('location_data->iso')
            ->get()
            // The services that locate do not all write it the same way
            ->groupBy(fn ($country) => strtoupper((string) $country->iso))
            ->forget('')
            ->map(fn ($rows) => (int) $rows->sum('total'))
            ->map(fn (int $count, string $iso) => ['iso' => $iso, 'count' => $count])
            ->sortByDesc('count')
            ->values()
            ->all();
    }
}
