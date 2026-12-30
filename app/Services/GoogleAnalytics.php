<?php
namespace App\Services;

use App\Contracts\AnalyticsProvider;
use App\Models\GoogleConnection;

class GoogleAnalytics extends GoogleBusiness implements AnalyticsProvider
{
    private const ADMIN = 'https://analyticsadmin.googleapis.com/v1beta/';
    private const DATA = 'https://analyticsdata.googleapis.com/v1beta/';

    public function accountSummaries(GoogleConnection $c): array
    {
        return $this->all($c, self::ADMIN.'accountSummaries', 'accountSummaries', ['pageSize' => 200]);
    }

    public function batchReport(GoogleConnection $c, string $property, array $requests): array
    {
        return $this->client($c)
            ->post(self::DATA."{$property}:batchRunReports", ['requests' => array_values($requests)])
            ->throw()
            ->json() ?? [];
    }

    public function realtime(GoogleConnection $c, string $property): array
    {
        return $this->client($c)
            ->post(self::DATA."{$property}:runRealtimeReport", ['metrics' => [['name' => 'activeUsers']]])
            ->throw()
            ->json() ?? [];
    }
}
